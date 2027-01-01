<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_core/security.php';
verify_host_header(app_config());
waf_inspect_request();
require_once dirname(__DIR__) . '/app_core/cms.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/interactions.php';
require_once dirname(__DIR__) . '/app_core/editorial_commerce.php';
require_once dirname(__DIR__) . '/app_core/totp.php';
if (is_file(dirname(__DIR__) . '/app_core/verification.php')) {
    require_once dirname(__DIR__) . '/app_core/verification.php';
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function native_out(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ensure_native_tokens_table(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS owner_native_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            device_label VARCHAR(100) NOT NULL DEFAULT 'Android',
            expires_at DATETIME NOT NULL,
            last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ont_user (user_id, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function ensure_blocked_ips_table(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS blocked_ips (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL UNIQUE,
            reason VARCHAR(200) NOT NULL DEFAULT '',
            expires_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_blocked_exp (ip_address, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function native_safe_count(PDO $pdo, string $sql): int {
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function native_nav_badges(PDO $pdo): array {
    return [
        'properti' => native_safe_count($pdo, 'SELECT COUNT(*) FROM properties'),
        'konten' => native_safe_count($pdo, 'SELECT COUNT(*) FROM cms_items'),
        'interaksi' => native_safe_count($pdo, 'SELECT COUNT(*) FROM card_comments'),
        'analitik' => native_safe_count($pdo, 'SELECT COUNT(*) FROM locations'),
        'partner' => native_safe_count($pdo, 'SELECT COUNT(*) FROM affiliate_offers'),
        'pengguna' => native_safe_count($pdo, 'SELECT COUNT(*) FROM users'),
        'laporan' => native_safe_count($pdo, 'SELECT COUNT(*) FROM legal_reports'),
        'keamanan' => native_safe_count($pdo, 'SELECT COUNT(*) FROM blocked_ips'),
    ];
}

try {
    $pdo = db();
    ensure_cms_table($pdo);
    ensure_site_settings_table($pdo);
    ensure_affiliates_table($pdo);
    ensure_interactions_tables($pdo);
    ensure_2fa_schema();
    ensure_native_tokens_table($pdo);
    ensure_blocked_ips_table($pdo);

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $ip = client_ip();

    $input = [];
    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && strlen($raw) > 3145728) {
            native_out(['ok' => false, 'error' => 'Ukuran data terlalu besar.'], 413);
        }
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $input = is_array($decoded) ? $decoded : $_POST;
    }

    $action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($method === 'POST' ? ($input['action'] ?? $_GET['action'] ?? '') : ($_GET['action'] ?? ''))))) ?? '';

    if ($method === 'POST' && $action === 'login') {
        if (!check_rate_limit('native_login', $ip, 12, 900)) {
            native_out(['ok' => false, 'error' => 'Terlalu banyak percobaan login. Tunggu 15 menit.'], 429);
        }
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $pass = (string)($input['password'] ?? '');
        $totpCode = preg_replace('/[^0-9A-Za-z]/', '', (string)($input['totp'] ?? '')) ?? '';
        $device = mb_substr(trim((string)($input['device'] ?? 'VIST Owner Android')), 0, 90);

        if ($email === '' || $pass === '') {
            native_out(['ok' => false, 'error' => 'Email dan kata sandi wajib diisi.'], 400);
        }
        $st = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $u = $st->fetch();
        if (!is_array($u) || !password_verify($pass, (string)$u['password_hash']) || (string)$u['role'] !== 'admin') {
            log_security_event(null, 'native_login_fail', 'email=' . $email);
            native_out(['ok' => false, 'error' => 'Email, kata sandi, atau hak akses Owner tidak valid.'], 401);
        }

        $uid = (int)$u['id'];
        $twoFa = get_or_init_user_2fa($uid);
        if (is_array($twoFa) && !empty($twoFa['enabled'])) {
            if ($totpCode === '') {
                native_out(['ok' => false, 'need_2fa' => true, 'error' => 'Masukkan kode 2FA 6 digit.'], 401);
            }
            if (!verify_user_2fa_code($uid, $totpCode)) {
                log_security_event($uid, 'native_2fa_fail', 'ip=' . $ip);
                native_out(['ok' => false, 'need_2fa' => true, 'error' => 'Kode 2FA tidak valid.'], 401);
            }
        }

        $plainToken = bin2hex(random_bytes(32));
        $hash = hash('sha256', $plainToken);
        $pdo->prepare('DELETE FROM owner_native_tokens WHERE expires_at < NOW()')->execute();
        $pdo->prepare('INSERT INTO owner_native_tokens (user_id, token_hash, device_label, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))')
            ->execute([$uid, $hash, $device]);

        $widgetToken = trim(cms_get_setting($pdo, 'owner_widget_token', ''));
        if ($widgetToken === '') {
            $widgetToken = bin2hex(random_bytes(32));
            cms_set_setting($pdo, 'owner_widget_token', $widgetToken, $uid);
        }

        log_security_event($uid, 'native_login_ok', 'device=' . $device);
        native_out([
            'ok' => true,
            'token' => $plainToken,
            'widget_token' => $widgetToken,
            'admin' => ['id' => $uid, 'name' => (string)$u['name'], 'email' => (string)$u['email']],
        ]);
    }

    $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $bearer = '';
    if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authHeader), $m)) {
        $bearer = strtolower($m[1]);
    } elseif (!empty($_SERVER['HTTP_X_VIST_OWNER_TOKEN'])) {
        $bearer = strtolower(trim((string)$_SERVER['HTTP_X_VIST_OWNER_TOKEN']));
    }
    if ($bearer === '' || strlen($bearer) !== 64) {
        native_out(['ok' => false, 'error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }

    $tokHash = hash('sha256', $bearer);
    $tStmt = $pdo->prepare(
        "SELECT t.id AS tok_id, u.id, u.name, u.email, u.role
         FROM owner_native_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW() AND u.role = 'admin'
         LIMIT 1"
    );
    $tStmt->execute([$tokHash]);
    $admin = $tStmt->fetch();
    if (!is_array($admin)) {
        native_out(['ok' => false, 'error' => 'Sesi tidak valid atau kedaluwarsa.'], 401);
    }
    $adminId = (int)$admin['id'];
    $pdo->prepare('UPDATE owner_native_tokens SET last_used_at = NOW() WHERE id = ?')->execute([(int)$admin['tok_id']]);

    if (!check_rate_limit('native_api', $ip, 240, 300)) {
        native_out(['ok' => false, 'error' => 'Terlalu banyak permintaan.'], 429);
    }

    if ($method === 'POST' && $action === 'logout') {
        $pdo->prepare('DELETE FROM owner_native_tokens WHERE id = ?')->execute([(int)$admin['tok_id']]);
        log_security_event($adminId, 'native_logout', 'ip=' . $ip);
        native_out(['ok' => true]);
    }

    $dtNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $updatedAt = $dtNow->format('H:i') . ' WIB';

    if ($method === 'GET' && $action === 'dashboard') {
        $views24h = native_safe_count($pdo, "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type = 'view' AND created_at >= (NOW() - INTERVAL 24 HOUR)");
        $interactions24h = native_safe_count($pdo, "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type IN ('like','comment_add','comment_edit','share','bot_ask') AND created_at >= (NOW() - INTERVAL 24 HOUR)");
        $pendingProps = native_safe_count($pdo, "SELECT COUNT(*) FROM properties WHERE status = 'pending'");
        $publishedProps = native_safe_count($pdo, "SELECT COUNT(*) FROM properties WHERE status = 'published'");
        $totalProps = native_safe_count($pdo, "SELECT COUNT(*) FROM properties");
        $totalViews = native_safe_count($pdo, "SELECT COALESCE(SUM(views_count), 0) FROM properties");
        $totalWa = native_safe_count($pdo, "SELECT COALESCE(SUM(wa_clicks), 0) FROM properties");
        $activePartners = native_safe_count($pdo, "SELECT COUNT(*) FROM affiliate_offers WHERE is_active = 1");
        $partnerClicks = native_safe_count($pdo, "SELECT COALESCE(SUM(clicks_count), 0) FROM affiliate_offers");
        $wafBlocks24h = native_safe_count($pdo, "SELECT COUNT(*) FROM security_logs WHERE (event_type LIKE 'waf_%' OR event_type LIKE '%ban%' OR event_type LIKE '%blocked%') AND created_at >= (NOW() - INTERVAL 24 HOUR)");

        $sparkMap = [];
        try {
            $spRows = $pdo->query(
                "SELECT DATE(created_at) AS d, COUNT(*) AS cnt
                 FROM card_interaction_logs
                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                 GROUP BY DATE(created_at)"
            )->fetchAll();
            foreach ($spRows as $sr) {
                $sparkMap[(string)$sr['d']] = (int)$sr['cnt'];
            }
        } catch (Throwable $e) {
        }
        $spark7 = [];
        for ($d = 6; $d >= 0; $d--) {
            $day = $dtNow->modify("-{$d} days");
            $key = $day->format('Y-m-d');
            $spark7[] = ['label' => $day->format('d/m'), 'count' => $sparkMap[$key] ?? 0];
        }

        $categories = [];
        try {
            $categories = $pdo->query(
                "SELECT category, COUNT(*) AS total, COALESCE(SUM(views_count), 0) AS views, COALESCE(SUM(wa_clicks), 0) AS wa_clicks
                 FROM properties
                 GROUP BY category
                 ORDER BY total DESC"
            )->fetchAll();
        } catch (Throwable $e) {
        }

        $topProps = [];
        try {
            $topProps = $pdo->query(
                "SELECT id, title, city, category, views_count, wa_clicks, status
                 FROM properties
                 ORDER BY wa_clicks DESC, views_count DESC
                 LIMIT 5"
            )->fetchAll();
        } catch (Throwable $e) {
        }

        $recent = [];
        try {
            $recent = $pdo->query(
                "SELECT event_type, actor_name, card_key, COALESCE(NULLIF(excerpt, ''), detail) AS note, created_at
                 FROM card_interaction_logs
                 ORDER BY id DESC
                 LIMIT 12"
            )->fetchAll();
        } catch (Throwable $e) {
        }

        native_out([
            'ok' => true,
            'admin_name' => (string)$admin['name'],
            'updated_at' => $updatedAt,
            'badges' => native_nav_badges($pdo),
            'stats' => [
                'views_24h' => $views24h,
                'interactions_24h' => $interactions24h,
                'pending_props' => $pendingProps,
                'published_props' => $publishedProps,
                'total_props' => $totalProps,
                'total_views' => $totalViews,
                'total_wa' => $totalWa,
                'active_partners' => $activePartners,
                'partner_clicks' => $partnerClicks,
                'waf_blocks_24h' => $wafBlocks24h,
            ],
            'spark7' => $spark7,
            'categories' => $categories,
            'top_props' => $topProps,
            'recent' => $recent,
        ]);
    }

    if ($method === 'GET' && $action === 'properties') {
        $rows = $pdo->query(
            "SELECT id, title, category, city, province, price_amount, price_unit, status, is_verified, is_featured, views_count, wa_clicks, created_at
             FROM properties
             ORDER BY FIELD(status, 'pending', 'published', 'rejected'), id DESC
             LIMIT 60"
        )->fetchAll();
        native_out(['ok' => true, 'badges' => native_nav_badges($pdo), 'items' => $rows]);
    }

    if ($method === 'POST' && $action === 'property_status') {
        $pid = (int)($input['id'] ?? 0);
        $mode = strtolower(trim((string)($input['mode'] ?? '')));
        if ($pid <= 0 || !in_array($mode, ['published', 'rejected', 'delete', 'toggle_verified', 'toggle_featured'], true)) {
            native_out(['ok' => false, 'error' => 'Parameter tidak valid.'], 400);
        }
        if ($mode === 'delete') {
            $pdo->prepare('DELETE FROM properties WHERE id = ?')->execute([$pid]);
        } elseif ($mode === 'toggle_verified') {
            $pdo->prepare('UPDATE properties SET is_verified = IF(is_verified = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        } elseif ($mode === 'toggle_featured') {
            $pdo->prepare('UPDATE properties SET is_featured = IF(is_featured = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        } else {
            $pdo->prepare('UPDATE properties SET status = ? WHERE id = ?')->execute([$mode, $pid]);
        }
        log_security_event($adminId, 'native_prop_' . $mode, 'pid=' . $pid);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'konten') {
        $uiSettings = get_ui_card_settings($pdo);
        $holiday = get_holiday_card_theme($pdo);
        $styles = [];
        foreach (site_card_styles() as $k => $v) {
            $styles[] = ['key' => (string)$k, 'label' => (string)($v['label'] ?? $k), 'desc' => (string)($v['desc'] ?? '')];
        }
        $holidays = [];
        foreach (holiday_card_themes() as $k => $v) {
            $holidays[] = ['key' => (string)$k, 'label' => (string)($v['label'] ?? $k)];
        }
        $sections = [];
        foreach (cms_section_labels() as $k => $lbl) {
            $sections[] = ['key' => (string)$k, 'label' => (string)$lbl];
        }
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'ui_settings' => $uiSettings,
            'card_styles' => $styles,
            'holiday_active' => (string)($holiday['key'] ?? 'none'),
            'holiday_themes' => $holidays,
            'sections' => $sections,
            'items' => cms_list_items($pdo),
            'audit' => cms_recent_audit_logs($pdo, 10),
        ]);
    }

    if ($method === 'POST' && $action === 'cms_save_style') {
        $styleKey = trim((string)($input['card_style'] ?? 'auto-daily'));
        $gpsRaw = $input['live_gps_enabled'] ?? ($input['gps_wisata_enabled'] ?? '1');
        $gpsOn = (!empty($gpsRaw) && (string)$gpsRaw !== '0' && strtolower((string)$gpsRaw) !== 'false') ? '1' : '0';
        $res = save_ui_card_settings($pdo, ['card_style' => $styleKey, 'live_gps_enabled' => $gpsOn], $adminId);
        native_out(['ok' => is_array($res), 'ui_settings' => is_array($res) ? $res : []]);
    }

    if ($method === 'POST' && $action === 'cms_save_holiday') {
        $hKey = trim((string)($input['holiday_card_theme'] ?? 'none'));
        $customGreeting = trim((string)($input['custom_greeting'] ?? ''));
        $res = save_holiday_card_theme($pdo, ['holiday_card_theme' => $hKey, 'custom_greeting' => $customGreeting], $adminId);
        native_out(['ok' => is_array($res), 'holiday' => is_array($res) ? $res : []]);
    }

    if ($method === 'POST' && $action === 'cms_save') {
        $res = cms_save_item($pdo, $input, $adminId, null);
        native_out(['ok' => !empty($res['ok']), 'error' => (string)($res['error'] ?? ($res['message'] ?? ''))]);
    }

    if ($method === 'POST' && $action === 'cms_toggle') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) native_out(['ok' => false, 'error' => 'ID konten tidak valid.'], 400);
        cms_toggle_status($pdo, $id, $adminId);
        native_out(['ok' => true]);
    }

    if ($method === 'POST' && $action === 'cms_delete') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) native_out(['ok' => false, 'error' => 'ID konten tidak valid.'], 400);
        cms_delete_item($pdo, $id, $adminId);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'interactions') {
        $stats = [
            'likes' => native_safe_count($pdo, 'SELECT COUNT(*) FROM card_likes'),
            'comments' => native_safe_count($pdo, 'SELECT COUNT(*) FROM card_comments'),
            'shares' => native_safe_count($pdo, "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type = 'share'"),
            'bot_asks' => native_safe_count($pdo, "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type = 'bot_ask'"),
        ];
        $topCards = [];
        try {
            $topCards = $pdo->query(
                "SELECT card_key, COUNT(*) AS total
                 FROM card_interaction_logs
                 GROUP BY card_key
                 ORDER BY total DESC
                 LIMIT 8"
            )->fetchAll();
        } catch (Throwable $e) {
        }
        $comments = $pdo->query(
            "SELECT id, card_key, author_name, body, ip_address, created_at
             FROM card_comments
             ORDER BY id DESC
             LIMIT 50"
        )->fetchAll();
        $logs = $pdo->query(
            "SELECT event_type, actor_name, card_key, COALESCE(NULLIF(excerpt, ''), detail) AS note, created_at
             FROM card_interaction_logs
             ORDER BY id DESC
             LIMIT 25"
        )->fetchAll();
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'stats' => $stats,
            'top_cards' => $topCards,
            'items' => $comments,
            'logs' => $logs,
        ]);
    }

    if ($method === 'POST' && ($action === 'comment_delete' || $action === 'comment_delete_ban')) {
        $cid = (int)($input['id'] ?? 0);
        if ($cid <= 0) native_out(['ok' => false, 'error' => 'ID komentar tidak valid.'], 400);
        $st = $pdo->prepare('SELECT id, card_key, ip_address FROM card_comments WHERE id = ? LIMIT 1');
        $st->execute([$cid]);
        $cm = $st->fetch();
        if (!is_array($cm)) native_out(['ok' => false, 'error' => 'Komentar tidak ditemukan.'], 404);
        $pdo->prepare('DELETE FROM card_comments WHERE id = ?')->execute([$cid]);
        if ($action === 'comment_delete_ban' && !empty($cm['ip_address'])) {
            interaction_enforce_permanent_ban($pdo, (string)$cm['ip_address'], 'owner_ban', 'Diblokir dari VIST Owner Native');
        }
        log_security_event($adminId, 'native_' . $action, 'cid=' . $cid);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'pantau_artikel') {
        $ecDays = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 180], true) ? (int)$_GET['days'] : 30;
        $summary = ec_admin_analytics_summary($pdo, ['days' => $ecDays]);
        json_out(['ok' => true, 'data' => $summary]);
    }

    if ($method === 'GET' && $action === 'analitik') {
        $topCities = [];
        try {
            $topCities = $pdo->query(
                "SELECT city, province, COUNT(*) AS props, COALESCE(SUM(views_count), 0) AS views, COALESCE(SUM(wa_clicks), 0) AS wa_clicks
                 FROM properties
                 GROUP BY city, province
                 ORDER BY views DESC, props DESC
                 LIMIT 6"
            )->fetchAll();
        } catch (Throwable $e) {
        }
        $locations = [];
        try {
            $locations = $pdo->query('SELECT id, province, city, landmark, slug FROM locations ORDER BY id DESC LIMIT 40')->fetchAll();
        } catch (Throwable $e) {
        }
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'total_locations' => count($locations),
            'total_views' => native_safe_count($pdo, 'SELECT COALESCE(SUM(views_count), 0) FROM properties'),
            'total_wa' => native_safe_count($pdo, 'SELECT COALESCE(SUM(wa_clicks), 0) FROM properties'),
            'top_cities' => $topCities,
            'locations' => $locations,
        ]);
    }

    if ($method === 'POST' && $action === 'location_add') {
        $prov = mb_substr(trim((string)($input['province'] ?? '')), 0, 80);
        $city = mb_substr(trim((string)($input['city'] ?? '')), 0, 80);
        $land = mb_substr(trim((string)($input['landmark'] ?? '')), 0, 120);
        if ($prov === '' || $city === '' || $land === '') {
            native_out(['ok' => false, 'error' => 'Provinsi, kota, dan landmark wajib diisi.'], 400);
        }
        $citySlug = make_slug($city);
        $slug = make_slug($prov . ' ' . $city . ' ' . $land);
        $pdo->prepare('INSERT IGNORE INTO locations (province, city, city_slug, landmark, slug) VALUES (?, ?, ?, ?, ?)')
            ->execute([$prov, $city, $citySlug, $land, $slug]);
        log_security_event($adminId, 'native_location_add', 'slug=' . $slug);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'partners') {
        $rows = $pdo->query(
            "SELECT id, partner_name, category, title, subtitle, cta_label, affiliate_url, image_url, target_city, clicks_count, is_active
             FROM affiliate_offers
             ORDER BY is_active DESC, id DESC
             LIMIT 60"
        )->fetchAll();
        native_out(['ok' => true, 'badges' => native_nav_badges($pdo), 'items' => $rows]);
    }

    if ($method === 'POST' && $action === 'partner_ai_fill') {
        $rawUrl = trim((string)($input['affiliate_url'] ?? ''));
        $validUrl = validate_affiliate_url($rawUrl);
        if ($validUrl === null) {
            native_out(['ok' => false, 'error' => 'Masukkan tautan HTTPS partner yang valid dulu.'], 400);
        }
        $cat = trim((string)($input['category'] ?? ''));
        $pName = trim((string)($input['partner_name'] ?? ''));
        $hint = trim((string)($input['hint'] ?? ''));
        $gen = gemini_generate_affiliate_copy($validUrl, $cat, $pName, $hint);
        if (!is_array($gen) || empty($gen['ok'])) {
            native_out(['ok' => false, 'error' => (string)($gen['error'] ?? 'Pengisian otomatis gagal.')], 422);
        }
        $titleVal = (string)($gen['title'] ?? ($gen['title_id'] ?? ''));
        $subVal = (string)($gen['subtitle'] ?? ($gen['subtitle_id'] ?? ''));
        $ctaVal = (string)($gen['cta_label'] ?? ($gen['cta_id'] ?? 'Cek Promo'));
        native_out([
            'ok' => true,
            'partner_name' => (string)($gen['detected_partner'] ?? ($gen['partner_name'] ?? detect_affiliate_partner($validUrl, $pName))),
            'category' => (string)($gen['detected_category'] ?? ($gen['category'] ?? ($cat !== '' ? $cat : 'hotel'))),
            'title' => $titleVal,
            'subtitle' => $subVal,
            'cta_label' => $ctaVal,
            'title_id' => (string)($gen['title_id'] ?? $titleVal),
            'title_en' => (string)($gen['title_en'] ?? ''),
            'subtitle_id' => (string)($gen['subtitle_id'] ?? $subVal),
            'subtitle_en' => (string)($gen['subtitle_en'] ?? ''),
            'badge_id' => (string)($gen['badge_id'] ?? ''),
            'badge_en' => (string)($gen['badge_en'] ?? ''),
            'cta_id' => (string)($gen['cta_id'] ?? $ctaVal),
            'cta_en' => (string)($gen['cta_en'] ?? ''),
            'promo_note' => (string)($gen['promo_note'] ?? ''),
        ]);
    }

    if ($method === 'POST' && $action === 'partner_save') {
        $partnerName = mb_substr(trim((string)($input['partner_name'] ?? 'Partner Resmi')), 0, 80);
        if ($partnerName === '') $partnerName = 'Partner Resmi';
        $category = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim((string)($input['category'] ?? 'pesawat')))) ?: 'pesawat';
        $title = mb_substr(trim((string)($input['title'] ?? '')), 0, 160);
        $subtitle = mb_substr(trim((string)($input['subtitle'] ?? '')), 0, 260);
        $ctaLabel = mb_substr(trim((string)($input['cta_label'] ?? 'Cek Promo')), 0, 60) ?: 'Cek Promo';
        $targetCity = mb_substr(trim((string)($input['target_city'] ?? '')), 0, 80);
        $rawUrl = trim((string)($input['affiliate_url'] ?? ''));
        $validUrl = validate_affiliate_url($rawUrl);
        if ($validUrl === null) {
            native_out(['ok' => false, 'error' => 'Tautan partner wajib HTTPS yang valid.'], 400);
        }
        if ($title === '') {
            $title = $ctaLabel . ' ' . $partnerName;
        }

        $imagePath = '';
        $imgB64 = trim((string)($input['image_base64'] ?? ''));
        if ($imgB64 !== '') {
            $imgBytes = base64_decode($imgB64, true);
            if (is_string($imgBytes) && strlen($imgBytes) > 0 && strlen($imgBytes) <= 2097152) {
                $fi = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string)$fi->buffer($imgBytes);
                $ext = match ($mime) {
                    'image/webp' => 'webp',
                    'image/png' => 'png',
                    'image/jpeg' => 'jpg',
                    default => '',
                };
                if ($ext !== '') {
                    $dir = __DIR__ . '/uploads/partners';
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                    $fname = 'partner_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (@file_put_contents($dir . '/' . $fname, $imgBytes) !== false) {
                        $imagePath = '/uploads/partners/' . $fname;
                    }
                }
            }
        }

        $stmt = $pdo->prepare(
            "INSERT INTO affiliate_offers (partner_name, category, title, subtitle, badge_text, cta_label, affiliate_url, image_url, target_city, is_active)
             VALUES (?, ?, ?, ?, 'Partner Resmi', ?, ?, ?, ?, 1)"
        );
        $stmt->execute([$partnerName, $category, $title, $subtitle, $ctaLabel, $validUrl, $imagePath, $targetCity]);
        $newId = (int)$pdo->lastInsertId();
        log_security_event($adminId, 'native_partner_add', 'id=' . $newId);
        native_out(['ok' => true, 'id' => $newId, 'image_url' => $imagePath]);
    }

    if ($method === 'POST' && $action === 'partner_toggle') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) native_out(['ok' => false, 'error' => 'ID tidak valid.'], 400);
        $pdo->prepare('UPDATE affiliate_offers SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
        native_out(['ok' => true]);
    }

    if ($method === 'POST' && $action === 'partner_delete') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) native_out(['ok' => false, 'error' => 'ID tidak valid.'], 400);
        $pdo->prepare('DELETE FROM affiliate_offers WHERE id = ?')->execute([$id]);
        log_security_event($adminId, 'native_partner_del', 'id=' . $id);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'pengguna') {
        $rows = $pdo->query(
            "SELECT u.id, u.name, u.email, u.whatsapp, u.role, u.created_at,
                    (SELECT COUNT(*) FROM properties p WHERE p.owner_id = u.id) AS prop_count,
                    COALESCE((SELECT t.enabled FROM user_2fa t WHERE t.user_id = u.id LIMIT 1), 0) AS has_2fa
             FROM users u
             ORDER BY u.id DESC
             LIMIT 60"
        )->fetchAll();
        native_out(['ok' => true, 'badges' => native_nav_badges($pdo), 'items' => $rows]);
    }

    if ($method === 'POST' && $action === 'user_reset_2fa') {
        $uid = (int)($input['id'] ?? 0);
        if ($uid <= 0) native_out(['ok' => false, 'error' => 'ID pengguna tidak valid.'], 400);
        admin_reset_user_2fa($uid);
        log_security_event($adminId, 'native_reset_2fa', 'uid=' . $uid);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'laporan') {
        $verifs = [];
        if (function_exists('get_pending_verifications')) {
            try {
                $verifs = get_pending_verifications();
            } catch (Throwable $e) {
            }
        }
        $reports = [];
        try {
            $reports = $pdo->query('SELECT id, target_type, target_id, reason, reporter_contact, status, created_at FROM legal_reports ORDER BY id DESC LIMIT 30')->fetchAll();
        } catch (Throwable $e) {
        }
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'verifications' => $verifs,
            'reports' => $reports,
        ]);
    }

    if ($method === 'GET' && $action === 'security') {
        $blocked = [];
        try {
            $blocked = $pdo->query('SELECT id, ip_address, reason, expires_at, created_at FROM blocked_ips ORDER BY id DESC LIMIT 30')->fetchAll();
        } catch (Throwable $e) {
        }
        $logs = $pdo->query(
            "SELECT id, event_type, ip_address, detail, created_at
             FROM security_logs
             ORDER BY id DESC
             LIMIT 50"
        )->fetchAll();
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'blocked_ips' => $blocked,
            'items' => $logs,
        ]);
    }

    if ($method === 'POST' && $action === 'ip_block') {
        $targetIp = trim((string)($input['ip_address'] ?? ''));
        $reason = mb_substr(trim((string)($input['reason'] ?? 'Diblokir manual dari VIST Owner')), 0, 180);
        if (!filter_var($targetIp, FILTER_VALIDATE_IP)) {
            native_out(['ok' => false, 'error' => 'Format alamat IP tidak valid.'], 400);
        }
        $pdo->prepare('INSERT INTO blocked_ips (ip_address, reason) VALUES (?, ?) ON DUPLICATE KEY UPDATE reason = VALUES(reason)')
            ->execute([$targetIp, $reason]);
        log_security_event($adminId, 'native_ip_block', 'ip=' . $targetIp);
        native_out(['ok' => true]);
    }

    if ($method === 'POST' && $action === 'ip_unblock') {
        $bid = (int)($input['id'] ?? 0);
        if ($bid <= 0) native_out(['ok' => false, 'error' => 'ID blokir tidak valid.'], 400);
        $pdo->prepare('DELETE FROM blocked_ips WHERE id = ?')->execute([$bid]);
        log_security_event($adminId, 'native_ip_unblock', 'id=' . $bid);
        native_out(['ok' => true]);
    }

    if ($method === 'GET' && $action === 'sistem') {
        $mysqlVer = '';
        try {
            $mysqlVer = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        } catch (Throwable $e) {
        }
        $twoFa = get_or_init_user_2fa($adminId);
        $wTok = trim(cms_get_setting($pdo, 'owner_widget_token', ''));
        native_out([
            'ok' => true,
            'badges' => native_nav_badges($pdo),
            'system' => [
                'domain' => 'vist.my.id',
                'php_version' => PHP_VERSION,
                'mysql_version' => $mysqlVer ?: 'MySQL/MariaDB',
                'server_time' => $dtNow->format('d-m-Y H:i:s') . ' WIB',
                'twofa_enabled' => !empty($twoFa['enabled']),
                'waf_active' => true,
                'widget_ready' => $wTok !== '',
                'admin_email' => (string)$admin['email'],
            ],
        ]);
    }

    native_out(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
} catch (Throwable $e) {
    native_out(['ok' => false, 'error' => 'Terjadi kendala server internal. Silakan coba lagi.'], 500);
}
