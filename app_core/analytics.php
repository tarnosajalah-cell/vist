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
                page_path VARCHAR(190) NOT NULL,
                page_type VARCHAR(32) NOT NULL DEFAULT 'home',
                referrer_domain VARCHAR(120) NOT NULL DEFAULT '',
                traffic_source ENUM('organic','social','direct','referral') NOT NULL DEFAULT 'direct',
                device_type ENUM('mobile','tablet','desktop') NOT NULL DEFAULT 'mobile',
                is_bot TINYINT(1) NOT NULL DEFAULT 0,
                bot_name VARCHAR(40) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_visits_time_bot (created_at, is_bot),
                INDEX idx_visits_visitor_time (visitor_hash, created_at),
                INDEX idx_visits_source (traffic_source, created_at),
                INDEX idx_visits_path (page_path, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $ready = true;
    } catch (Throwable $e) {
    }
}

function detect_search_bot(string $ua): string {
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
    ];
    $low = strtolower($ua);
    foreach ($bots as $needle => $label) {
        if (str_contains($low, $needle)) {
            return $label;
        }
    }
    if (preg_match('/(bot|crawl|spider|slurp|mediapartners|lighthouse|pagespeed)/i', $low)) {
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

function track_page_visit(string $pageType = 'home', string $customPath = ''): void {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        return;
    }
    try {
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
        $visitorHash = substr(hash_hmac('sha512', client_ip() . '|' . $ua . '|' . date('Y-m-d'), $key), 0, 64);

        $stmt = $pdo->prepare(
            'INSERT INTO site_visits (visitor_hash, page_path, page_type, referrer_domain, traffic_source, device_type, is_bot, bot_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$visitorHash, $cleanPath, substr($pageType, 0, 32), $refDomain, $source, $device, $isBot, substr($botName, 0, 40)]);
    } catch (Throwable $e) {
    }
}

function analytics_summary(PDO $pdo, int $publishedProps, int $waClicks, int $totalPropViews): array {
    ensure_analytics_table($pdo);
    $out = [
        'online_now' => 0,
        'today_uv' => 0,
        'today_pv' => 0,
        'uv_30d' => 0,
        'pv_30d' => 0,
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
        $out['online_now'] = (int)$pdo->query("SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 5 MINUTE)")->fetchColumn();
        $out['today_uv'] = (int)$pdo->query("SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND DATE(created_at) = CURDATE()")->fetchColumn();
        $out['today_pv'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 0 AND DATE(created_at) = CURDATE()")->fetchColumn();
        $out['uv_30d'] = (int)$pdo->query("SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();
        $out['pv_30d'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();
        $out['crawler_30d'] = (int)$pdo->query("SELECT COUNT(*) FROM site_visits WHERE is_bot = 1 AND created_at >= (NOW() - INTERVAL 30 DAY)")->fetchColumn();

        foreach ($pdo->query("SELECT traffic_source, COUNT(*) AS total FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY traffic_source")->fetchAll() as $r) {
            $k = (string)$r['traffic_source'];
            if (isset($out['sources'][$k])) {
                $out['sources'][$k] = (int)$r['total'];
            }
        }

        foreach ($pdo->query("SELECT device_type, COUNT(*) AS total FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY device_type")->fetchAll() as $r) {
            $k = (string)$r['device_type'];
            if (isset($out['devices'][$k])) {
                $out['devices'][$k] = (int)$r['total'];
            }
        }

        $out['crawlers'] = $pdo->query("SELECT bot_name, COUNT(*) AS hits, MAX(created_at) AS last_seen FROM site_visits WHERE is_bot = 1 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY bot_name ORDER BY hits DESC LIMIT 10")->fetchAll();
        $out['top_pages'] = $pdo->query("SELECT page_path, COUNT(*) AS pv, COUNT(DISTINCT visitor_hash) AS uv FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY page_path ORDER BY pv DESC LIMIT 10")->fetchAll();
        $out['top_referrers'] = $pdo->query("SELECT referrer_domain, traffic_source, COUNT(*) AS hits FROM site_visits WHERE is_bot = 0 AND referrer_domain <> '' AND created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY referrer_domain, traffic_source ORDER BY hits DESC LIMIT 8")->fetchAll();

        $dayMap = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $dayMap[$d] = ['label' => date('d/m', strtotime($d)), 'pv' => 0, 'uv' => 0];
        }
        $dailyRows = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS pv, COUNT(DISTINCT visitor_hash) AS uv FROM site_visits WHERE is_bot = 0 AND created_at >= (NOW() - INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY d ASC")->fetchAll();
        foreach ($dailyRows as $dr) {
            $dk = (string)$dr['d'];
            if (isset($dayMap[$dk])) {
                $dayMap[$dk]['pv'] = (int)$dr['pv'];
                $dayMap[$dk]['uv'] = (int)$dr['uv'];
            }
        }
        $out['daily_14d'] = array_values($dayMap);

        $trafficScore = min(35, (int)round(log10(max(1, $out['uv_30d'] + 1)) * 14));
        $organicRatio = $out['pv_30d'] > 0 ? ($out['sources']['organic'] / $out['pv_30d']) : 0.0;
        $organicScore = min(25, (int)round($organicRatio * 45));
        $crawlerScore = min(20, (int)round(min(20, $out['crawler_30d'] * 2)));
        $contentScore = min(20, ($publishedProps > 0 ? min(12, $publishedProps * 2) : 0) + ($totalPropViews > 0 ? min(4, (int)ceil($totalPropViews / 25)) : 0) + ($waClicks > 0 ? min(4, $waClicks) : 0));
        $out['popularity_score'] = min(100, $trafficScore + $organicScore + $crawlerScore + $contentScore);
    } catch (Throwable $e) {
    }

    return $out;
}
