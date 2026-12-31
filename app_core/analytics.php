<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_analytics_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS site_visits (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                visitor_hash CHAR(64) NOT NULL,
                ip_hash CHAR(64) NOT NULL DEFAULT '',
                session_id CHAR(32) NOT NULL DEFAULT '',
                page_path VARCHAR(190) NOT NULL,
                page_type VARCHAR(32) NOT NULL DEFAULT 'home',
                referrer_domain VARCHAR(120) NOT NULL DEFAULT '',
                traffic_source ENUM('organic','social','direct','referral') NOT NULL DEFAULT 'direct',
                device_type ENUM('mobile','tablet','desktop') NOT NULL DEFAULT 'mobile',
                is_bot TINYINT(1) NOT NULL DEFAULT 0,
                bot_name VARCHAR(40) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                last_seen_at TIMESTAMP NULL DEFAULT NULL,
                INDEX idx_visits_time_bot (created_at, is_bot),
                INDEX idx_visits_visitor_time (visitor_hash, created_at),
                INDEX idx_visits_ip_time (ip_hash, created_at),
                INDEX idx_visits_session (session_id, created_at),
                INDEX idx_visits_source (traffic_source, created_at),
                INDEX idx_visits_path (page_path, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM site_visits')->fetchAll() as $c) {
            $cols[(string)($c['Field'] ?? '')] = true;
        }
        if (empty($cols['ip_hash'])) {
            $pdo->exec("ALTER TABLE site_visits ADD COLUMN ip_hash CHAR(64) NOT NULL DEFAULT '' AFTER visitor_hash");
            $pdo->exec("ALTER TABLE site_visits ADD INDEX idx_visits_ip_time (ip_hash, created_at)");
        }
        if (empty($cols['session_id'])) {
            $pdo->exec("ALTER TABLE site_visits ADD COLUMN session_id CHAR(32) NOT NULL DEFAULT '' AFTER ip_hash");
            $pdo->exec("ALTER TABLE site_visits ADD INDEX idx_visits_session (session_id, created_at)");
        }
        if (empty($cols['last_seen_at'])) {
            $pdo->exec("ALTER TABLE site_visits ADD COLUMN last_seen_at TIMESTAMP NULL DEFAULT NULL AFTER created_at");
        }
        $ready = true;
    } catch (Throwable $e) {
    }
}

function detect_search_bot(string $ua): string {
    $trimmed = trim($ua);
    if ($trimmed === '' || strlen($trimmed) < 12) {
        return 'Empty/Script UA';
    }
    $bots = [
        'googlebot' => 'Googlebot',
        'bingbot' => 'Bingbot',
        'yandexbot' => 'YandexBot',
        'duckduckbot' => 'DuckDuckBot',
        'applebot' => 'Applebot',
        'baiduspider' => 'Baiduspider',
        'slurp' => 'Yahoo Slurp',
        'facebookexternalhit' => 'Meta Crawler',
        'whatsapp' => 'WhatsApp Preview',
        'twitterbot' => 'X Crawler',
        'ahrefsbot' => 'AhrefsBot',
        'semrushbot' => 'SemrushBot',
        'mj12bot' => 'MJ12bot',
        'dotbot' => 'DotBot',
        'petalbot' => 'PetalBot',
        'bytespider' => 'Bytespider',
        'gptbot' => 'GPTBot',
        'claudebot' => 'ClaudeBot',
        'uptimerobot' => 'UptimeRobot',
        'pingdom' => 'Pingdom',
    ];
    $low = strtolower($trimmed);
    foreach ($bots as $needle => $label) {
        if (str_contains($low, $needle)) {
            return $label;
        }
    }
    if (preg_match('/(bot|crawl|spider|slurp|mediapartners|lighthouse|pagespeed|headless|phantom|selenium|puppeteer|playwright|curl\/|wget\/|python-requests|python-urllib|okhttp|go-http-client|postman|insomnia|statuscake|monitor)/i', $low)) {
        return 'Other Bot';
    }
    return '';
}

function detect_device_type(string $ua): string {
    $low = strtolower($ua);
    if (preg_match('/(ipad|tablet|playbook|silk)|(android(?!.*mobi))/i', $low)) {
        return 'tablet';
    }
    if (preg_match('/(mobi|iphone|ipod|android|blackberry|opera mini|iemobile)/i', $low)) {
        return 'mobile';
    }
    return 'desktop';
}

function classify_traffic_source(string $referrer, string $ownHost): array {
    $ref = trim($referrer);
    if ($ref === '') {
        return ['direct', ''];
    }
    $host = strtolower((string)(parse_url($ref, PHP_URL_HOST) ?? ''));
    $host = preg_replace('/^www\./', '', $host) ?? $host;
    $own = preg_replace('/^www\./', '', strtolower($ownHost)) ?? strtolower($ownHost);
    if ($host === '' || $host === $own) {
        return ['direct', ''];
    }
    $organicHosts = ['google.', 'bing.com', 'yahoo.com', 'duckduckgo.com', 'yandex.', 'baidu.com', 'ecosia.org', 'ask.com', 'search.brave.com'];
    foreach ($organicHosts as $oh) {
        if (str_contains($host, $oh)) {
            return ['organic', substr($host, 0, 120)];
        }
    }
    $socialHosts = ['instagram.com', 'facebook.com', 'fb.com', 'm.facebook.com', 'l.facebook.com', 'tiktok.com', 't.co', 'twitter.com', 'x.com', 'youtube.com', 'youtu.be', 'linkedin.com', 'threads.net', 'pinterest.', 'wa.me', 'whatsapp.com'];
    foreach ($socialHosts as $sh) {
        if (str_contains($host, $sh)) {
            return ['social', substr($host, 0, 120)];
        }
    }
    return ['referral', substr($host, 0, 120)];
}

function analytics_is_prefetch_request(): bool {
    $secPurpose = strtolower((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? ''));
    $purpose = strtolower((string)($_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_PURPOSE'] ?? $_SERVER['HTTP_X_MOZ'] ?? ''));
    if (str_contains($secPurpose, 'prefetch') || str_contains($secPurpose, 'prerender') || str_contains($purpose, 'prefetch') || str_contains($purpose, 'preview')) {
        return true;
    }
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    if ($accept !== '' && !str_contains($accept, 'text/html') && !str_contains($accept, '*/*')) {
        return true;
    }
    return false;
}

function analytics_set_cookie_safe(string $name, string $val, int $ttl): void {
    if (headers_sent()) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    @setcookie($name, $val, [
        'expires' => time() + $ttl,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function track_page_visit(string $pageType = 'home', string $customPath = ''): void {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        return;
    }
    if (analytics_is_prefetch_request()) {
        return;
    }
    try {
        if (function_exists('current_user')) {
            $u = current_user();
            if (is_array($u) && (($u['role'] ?? '') === 'admin')) {
                return;
            }
        }
        $pdo = db();
        ensure_analytics_table($pdo);
        $cfg = app_config();
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $botName = detect_search_bot($ua);
        $isBot = $botName !== '' ? 1 : 0;
        $device = detect_device_type($ua);
        $ownHost = (string)(parse_url((string)($cfg['app_url'] ?? ''), PHP_URL_HOST) ?? '');
        [$source, $refDomain] = classify_traffic_source((string)($_SERVER['HTTP_REFERER'] ?? ''), $ownHost);

        $rawPath = $customPath !== '' ? $customPath : (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
        $cleanPath = substr(preg_replace('/[^a-zA-Z0-9\/_\-]/', '', $rawPath) ?? '/', 0, 190);
        if ($cleanPath === '') {
            $cleanPath = '/';
        }

        $key = (string)($cfg['app_key'] ?? 'vist_key');
        $ip = client_ip();
        $ipHash = substr(hash_hmac('sha512', 'ip:' . $ip, $key), 0, 64);

        if ($isBot === 1) {
            $botHash = substr(hash_hmac('sha512', 'bot:' . $botName . '|' . $ip, $key), 0, 64);
            $dupBot = $pdo->prepare('SELECT id FROM site_visits WHERE is_bot = 1 AND visitor_hash = ? AND page_path = ? AND created_at >= (NOW() - INTERVAL 10 MINUTE) ORDER BY id DESC LIMIT 1');
            $dupBot->execute([$botHash, $cleanPath]);
            $botRowId = (int)($dupBot->fetchColumn() ?: 0);
            if ($botRowId > 0) {
                $pdo->prepare('UPDATE site_visits SET last_seen_at = NOW() WHERE id = ?')->execute([$botRowId]);
                return;
            }
            $pdo->prepare(
                'INSERT INTO site_visits (visitor_hash, ip_hash, session_id, page_path, page_type, referrer_domain, traffic_source, device_type, is_bot, bot_name, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())'
            )->execute([$botHash, $ipHash, '', $cleanPath, substr($pageType, 0, 32), $refDomain, $source, $device, substr($botName, 0, 40)]);
            return;
        }

        $cid = trim((string)($_COOKIE['_vist_cid'] ?? ''));
        if (!preg_match('/^[a-f0-9]{32}$/', $cid)) {
            $cid = bin2hex(random_bytes(16));
        }
        analytics_set_cookie_safe('_vist_cid', $cid, 365 * 86400);
        $visitorHash = substr(hash_hmac('sha512', 'cid:' . $cid, $key), 0, 64);

        $sid = trim((string)($_COOKIE['_vist_sid'] ?? ''));
        if (!preg_match('/^[a-f0-9]{32}$/', $sid)) {
            $sid = '';
        }

        $activeSessStmt = $pdo->prepare(
            'SELECT id, session_id, page_path, traffic_source, referrer_domain
             FROM site_visits
             WHERE is_bot = 0
               AND (ip_hash = ? OR visitor_hash = ?)
               AND COALESCE(last_seen_at, created_at) >= (NOW() - INTERVAL 30 MINUTE)
             ORDER BY id DESC
             LIMIT 1'
        );
        $activeSessStmt->execute([$ipHash, $visitorHash]);
        $activeSess = $activeSessStmt->fetch();

        if (is_array($activeSess) && !empty($activeSess['session_id'])) {
            $sid = (string)$activeSess['session_id'];
            if ($source === 'direct' && !empty($activeSess['traffic_source'])) {
                $source = (string)$activeSess['traffic_source'];
                $refDomain = (string)($activeSess['referrer_domain'] ?? '');
            }
        } elseif ($sid === '') {
            $sid = bin2hex(random_bytes(16));
        }
        analytics_set_cookie_safe('_vist_sid', $sid, 1800);

        $dupPageStmt = $pdo->prepare(
            'SELECT id
             FROM site_visits
             WHERE is_bot = 0
               AND (ip_hash = ? OR visitor_hash = ?)
               AND page_path = ?
               AND COALESCE(last_seen_at, created_at) >= (NOW() - INTERVAL 30 MINUTE)
             ORDER BY id DESC
             LIMIT 1'
        );
        $dupPageStmt->execute([$ipHash, $visitorHash, $cleanPath]);
        $dupId = (int)($dupPageStmt->fetchColumn() ?: 0);

        if ($dupId > 0) {
            $pdo->prepare('UPDATE site_visits SET last_seen_at = NOW(), session_id = IF(session_id = "", ?, session_id) WHERE id = ?')->execute([$sid, $dupId]);
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO site_visits (visitor_hash, ip_hash, session_id, page_path, page_type, referrer_domain, traffic_source, device_type, is_bot, bot_name, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, "", NOW())'
        );
        $stmt->execute([$visitorHash, $ipHash, $sid, $cleanPath, substr($pageType, 0, 32), $refDomain, $source, $device]);
    } catch (Throwable $e) {
    }
}

function analytics_summary(PDO $pdo, int $publishedProps, int $waClicks, int $totalPropViews): array {
    ensure_analytics_table($pdo);
    $out = [
        'online_now' => 0,
        'today_uv' => 0,
        'today_sessions' => 0,
        'today_pv' => 0,
        'uv_30d' => 0,
        'sessions_30d' => 0,
        'pv_30d' => 0,
        'pages_per_session' => 0.0,
        'engagement_rate' => 0,
        'crawler_30d' => 0,
        'sources' => ['organic' => 0, 'direct' => 0, 'social' => 0, 'referral' => 0],
        'devices' => ['mobile' => 0, 'desktop' => 0, 'tablet' => 0],
        'crawlers' => [],
        'top_pages' => [],
        'top_referrers' => [],
        'daily_14d' => [],
        'popularity_score' => 0,
    ];

    try {
        $uidExpr = "COALESCE(NULLIF(ip_hash, ''), visitor_hash)";
        $sidExpr = "COALESCE(NULLIF(session_id, ''), CONCAT(visitor_hash, '-', DATE(created_at)))";

        $out['online_now'] = (int)$pdo->query("SELECT COUNT(DISTINCT {$uidExpr}) FROM site_visits WHERE is_bot = 0 AND COALESCE(last_seen_at, created_at) >= (NOW() - INTERVAL 5 MINUTE)")->fetchColumn();
        $out['today_uv'] = (int)$pdo->query("SELECT COUNT(DISTINCT {$uidExpr}) FROM site_visits WHERE is_bot = 0 AND DATE(created_at) = CURDATE()")->fetchColumn();
        $out['today_sessions'] = (int)$pdo->query("SELECT COUNT(DISTINCT {$sidExpr}) FROM site_visits WHERE is_bot = 0 AND DATE(created_at) = CURDATE()")->fetchColumn();
        $out['today_pv'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 0 AND DATE(created_at) = CURDATE()")->fetchColumn();
        $out['uv_30d'] = (int)$pdo->query("SELECT COUNT(DISTINCT {$uidExpr}) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();
        $out['sessions_30d'] = (int)$pdo->query("SELECT COUNT(DISTINCT {$sidExpr}) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();
        $out['pv_30d'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();
        $out['crawler_30d'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 1 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();

        if ($out['sessions_30d'] > 0) {
            $out['pages_per_session'] = round($out['pv_30d'] / $out['sessions_30d'], 2);
            $engaged = (int)$pdo->query(
                "SELECT COUNT(*) FROM (
                    SELECT {$sidExpr} AS sk, COUNT(*) AS pvs,
                           TIMESTAMPDIFF(SECOND, MIN(created_at), MAX(COALESCE(last_seen_at, created_at))) AS dur
                    FROM site_visits
                    WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)
                    GROUP BY sk
                    HAVING pvs >= 2 OR dur >= 10
                ) AS eng"
            )->fetchColumn();
            $out['engagement_rate'] = min(100, (int)round(($engaged / $out['sessions_30d']) * 100));
        }

        foreach ($pdo->query("SELECT traffic_source, COUNT(DISTINCT {$sidExpr}) AS total FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY traffic_source")->fetchAll() as $r) {
            $k = (string)$r['traffic_source'];
            if (isset($out['sources'][$k])) {
                $out['sources'][$k] = (int)$r['total'];
            }
        }

        foreach ($pdo->query("SELECT device_type, COUNT(DISTINCT {$uidExpr}) AS total FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY device_type")->fetchAll() as $r) {
            $k = (string)$r['device_type'];
            if (isset($out['devices'][$k])) {
                $out['devices'][$k] = (int)$r['total'];
            }
        }

        $out['crawlers'] = $pdo->query("SELECT bot_name, COUNT(*) AS hits, MAX(COALESCE(last_seen_at, created_at)) AS last_seen FROM site_visits WHERE is_bot = 1 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY bot_name ORDER BY hits DESC LIMIT 10")->fetchAll();
        $out['top_pages'] = $pdo->query("SELECT page_path, COUNT(*) AS pv, COUNT(DISTINCT {$uidExpr}) AS uv FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY page_path ORDER BY uv DESC, pv DESC LIMIT 10")->fetchAll();
        $out['top_referrers'] = $pdo->query("SELECT referrer_domain, traffic_source, COUNT(DISTINCT {$sidExpr}) AS hits FROM site_visits WHERE is_bot = 0 AND referrer_domain <> '' AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY referrer_domain, traffic_source ORDER BY hits DESC LIMIT 8")->fetchAll();

        $dayMap = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $dayMap[$d] = ['label' => date('d/m', strtotime($d)), 'pv' => 0, 'uv' => 0];
        }
        $dailyRows = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS pv, COUNT(DISTINCT {$uidExpr}) AS uv FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY d ASC")->fetchAll();
        foreach ($dailyRows as $dr) {
            $dk = (string)$dr['d'];
            if (isset($dayMap[$dk])) {
                $dayMap[$dk]['pv'] = (int)$dr['pv'];
                $dayMap[$dk]['uv'] = (int)$dr['uv'];
            }
        }
        $out['daily_14d'] = array_values($dayMap);

        $srcSum = max(1, array_sum($out['sources']));
        $trafficScore = min(35, (int)round(log10(max(1, $out['uv_30d'] + 1)) * 14));
        $organicRatio = $out['sources']['organic'] / $srcSum;
        $organicScore = min(25, (int)round($organicRatio * 45));
        $crawlerScore = min(20, (int)round(min(20, $out['crawler_30d'] * 2)));
        $contentScore = min(20, ($publishedProps > 0 ? min(12, $publishedProps * 2) : 0) + ($totalPropViews > 0 ? min(4, (int)ceil($totalPropViews / 25)) : 0) + ($waClicks > 0 ? min(4, $waClicks) : 0));
        $out['popularity_score'] = min(100, $trafficScore + $organicScore + $crawlerScore + $contentScore);
    } catch (Throwable $e) {
    }

    return $out;
}


function ensure_device_telemetry_table(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $chk = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'telemetry_schema_ver' LIMIT 1");
        $chk->execute();
        if ((string)$chk->fetchColumn() === 'v10_43_0') {
            return;
        }
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS device_telemetry (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                session_hash CHAR(64) NOT NULL,
                day_key CHAR(10) NOT NULL,
                device_type VARCHAR(20) NOT NULL DEFAULT 'Desktop',
                os_name VARCHAR(32) NOT NULL DEFAULT 'Lainnya',
                browser_name VARCHAR(32) NOT NULL DEFAULT 'Lainnya',
                cpu_arch VARCHAR(32) NOT NULL DEFAULT 'Lainnya',
                cpu_cores TINYINT UNSIGNED NOT NULL DEFAULT 0,
                ram_gb TINYINT UNSIGNED NOT NULL DEFAULT 0,
                gpu_hint VARCHAR(48) NOT NULL DEFAULT 'Standar',
                country_code CHAR(2) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_tel_sess_day (session_hash, day_key),
                INDEX idx_tel_created (created_at),
                INDEX idx_tel_device (device_type, os_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $up = $pdo->prepare("INSERT INTO cms_settings (setting_key, setting_value) VALUES ('telemetry_schema_ver', 'v10_43_0') ON DUPLICATE KEY UPDATE setting_value = 'v10_43_0'");
        $up->execute();
    } catch (Throwable $e) {
    }
}

function sanitize_telemetry_enum(string $raw, array $allowed, string $fallback): string {
    $v = trim($raw);
    foreach ($allowed as $a) {
        if (strcasecmp($v, $a) === 0) {
            return $a;
        }
    }
    return $fallback;
}

function detect_ua_telemetry_fallback(string $ua): array {
    $u = strtolower($ua);
    $dev = 'Desktop';
    if (preg_match('/ipad|tablet|playbook|silk/i', $u)) {
        $dev = 'Tablet';
    } elseif (preg_match('/mobile|android|iphone|ipod|blackberry|iemobile/i', $u)) {
        $dev = 'Mobile';
    }
    $os = 'Lainnya';
    if (str_contains($u, 'android')) $os = 'Android';
    elseif (preg_match('/iphone|ipad|ipod/', $u)) $os = 'iOS';
    elseif (str_contains($u, 'windows')) $os = 'Windows';
    elseif (str_contains($u, 'mac os') || str_contains($u, 'macintosh')) $os = 'macOS';
    elseif (str_contains($u, 'linux')) $os = 'Linux';

    $br = 'Lainnya';
    if (str_contains($u, 'samsungbrowser')) $br = 'Samsung Internet';
    elseif (str_contains($u, 'edg/') || str_contains($u, 'edga/')) $br = 'Edge';
    elseif (str_contains($u, 'opr/') || str_contains($u, 'opera')) $br = 'Opera';
    elseif (str_contains($u, 'firefox/') || str_contains($u, 'fxios')) $br = 'Firefox';
    elseif (str_contains($u, 'chrome/') || str_contains($u, 'crios')) $br = 'Chrome';
    elseif (str_contains($u, 'safari/')) $br = 'Safari';

    $arch = 'Lainnya';
    if (preg_match('/arm64|aarch64/', $u)) $arch = 'ARM64';
    elseif (preg_match('/x86_64|win64|wow64|amd64/', $u)) $arch = 'x86_64';
    elseif (str_contains($u, 'arm')) $arch = 'ARM';
    elseif ($os === 'iOS') $arch = 'Apple Silicon (ARM64)';

    return ['device_type' => $dev, 'os_name' => $os, 'browser_name' => $br, 'cpu_arch' => $arch];
}

function record_device_telemetry(PDO $pdo, array $input): void {
    ensure_device_telemetry_table($pdo);
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $fb = detect_ua_telemetry_fallback($ua);

    $dev = sanitize_telemetry_enum((string)($input['device_type'] ?? ''), ['Mobile', 'Tablet', 'Desktop'], $fb['device_type']);
    $os = sanitize_telemetry_enum((string)($input['os_name'] ?? ''), ['Android', 'iOS', 'Windows', 'macOS', 'Linux', 'ChromeOS', 'Lainnya'], $fb['os_name']);
    $br = sanitize_telemetry_enum((string)($input['browser_name'] ?? ''), ['Chrome', 'Safari', 'Firefox', 'Edge', 'Samsung Internet', 'Opera', 'Lainnya'], $fb['browser_name']);
    $arch = sanitize_telemetry_enum((string)($input['cpu_arch'] ?? ''), ['ARM64', 'Apple Silicon (ARM64)', 'x86_64', 'x86', 'ARM', 'Lainnya'], $fb['cpu_arch']);
    $gpu = sanitize_telemetry_enum((string)($input['gpu_hint'] ?? ''), ['Qualcomm Adreno', 'ARM Mali', 'Apple GPU', 'PowerVR', 'Intel', 'NVIDIA', 'AMD Radeon', 'Standar'], 'Standar');
    if ($gpu === 'Apple GPU' && $os === 'macOS') {
        $arch = 'Apple Silicon (ARM64)';
    }

    $cores = max(0, min(128, (int)($input['cpu_cores'] ?? 0)));
    $ram = max(0, min(128, (int)($input['ram_gb'] ?? 0)));
    $country = function_exists('client_country') ? client_country() : '';
    if (!preg_match('/^[A-Z]{2}$/', $country)) {
        $country = '';
    }

    $dayKey = date('Y-m-d');
    $sid = session_id() !== '' ? session_id() : (client_ip() . '|' . $ua);
    $key = function_exists('pq_derive_subkey') ? pq_derive_subkey('telemetry_day') : 'vist-tel';
    $sessHash = substr(hash_hmac('sha512', $dayKey . '|' . $sid, $key), 0, 64);

    try {
        $stmt = $pdo->prepare(
            "INSERT IGNORE INTO device_telemetry (session_hash, day_key, device_type, os_name, browser_name, cpu_arch, cpu_cores, ram_gb, gpu_hint, country_code)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$sessHash, $dayKey, $dev, $os, $br, $arch, $cores, $ram, $gpu, $country]);
    } catch (Throwable $e) {
    }
}

function get_device_telemetry_summary(PDO $pdo, int $days = 30): array {
    ensure_device_telemetry_table($pdo);
    $days = max(1, min(90, $days));
    $out = [
        'total' => 0,
        'avg_cores' => 0.0,
        'avg_ram' => 0.0,
        'top_device' => '-',
        'by_device_os' => [],
        'by_cpu_gpu' => [],
        'by_browser_country' => [],
    ];
    try {
        $row = $pdo->query(
            "SELECT COUNT(*) AS c,
                    ROUND(AVG(NULLIF(cpu_cores, 0)), 1) AS ac,
                    ROUND(AVG(NULLIF(ram_gb, 0)), 1) AS ar
             FROM device_telemetry
             WHERE created_at >= (NOW() - INTERVAL {$days} DAY)"
        )->fetch();
        $out['total'] = (int)($row['c'] ?? 0);
        $out['avg_cores'] = (float)($row['ac'] ?? 0);
        $out['avg_ram'] = (float)($row['ar'] ?? 0);

        $out['by_device_os'] = $pdo->query(
            "SELECT device_type, os_name, COUNT(*) AS cnt
             FROM device_telemetry
             WHERE created_at >= (NOW() - INTERVAL {$days} DAY)
             GROUP BY device_type, os_name
             ORDER BY cnt DESC
             LIMIT 10"
        )->fetchAll() ?: [];
        if (!empty($out['by_device_os'])) {
            $out['top_device'] = (string)$out['by_device_os'][0]['device_type'] . ' · ' . (string)$out['by_device_os'][0]['os_name'];
        }

        $out['by_cpu_gpu'] = $pdo->query(
            "SELECT cpu_arch, cpu_cores, ram_gb, gpu_hint, COUNT(*) AS cnt
             FROM device_telemetry
             WHERE created_at >= (NOW() - INTERVAL {$days} DAY)
             GROUP BY cpu_arch, cpu_cores, ram_gb, gpu_hint
             ORDER BY cnt DESC
             LIMIT 12"
        )->fetchAll() ?: [];

        $out['by_browser_country'] = $pdo->query(
            "SELECT browser_name, COALESCE(NULLIF(country_code, ''), 'ID/Langsung') AS country_label, COUNT(*) AS cnt
             FROM device_telemetry
             WHERE created_at >= (NOW() - INTERVAL {$days} DAY)
             GROUP BY browser_name, country_label
             ORDER BY cnt DESC
             LIMIT 10"
        )->fetchAll() ?: [];
    } catch (Throwable $e) {
    }
    return $out;
}
