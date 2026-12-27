<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_core/security.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/interactions.php';
require_once dirname(__DIR__) . '/app_core/totp.php';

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

$pdo = db();
ensure_cms_table($pdo); ensure_site_settings_table($pdo);
ensure_affiliates_table($pdo);
ensure_interactions_tables($pdo);
ensure_2fa_schema();
ensure_native_tokens_table($pdo);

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

// Public native login endpoint
if ($method === 'POST' && $action === 'login') {
    if (!check_rate_limit('native_login', $ip, 12, 900)) {
        native_out(['ok' => false, 'error' => 'Terlalu banyak percobaan login. Tunggu 15 menit.'], 429);
    }
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $pass = (string)($input['password'] ?? '');
    $totpCode = preg_replace('/[^0-9]/', '', (string)($input['totp'] ?? '')) ?? '';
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
        $ok2fa = verify_user_2fa_code($uid, $totpCode);
        if (!$ok2fa) {
            log_security_event($uid, 'native_2fa_fail', 'ip=' . $ip);
            native_out(['ok' => false, 'need_2fa' => true, 'error' => 'Kode 2FA tidak valid.'], 401);
        }
    }

    $plainToken = bin2hex(random_bytes(32));
    $hash = hash('sha256', $plainToken);
    $pdo->prepare('DELETE FROM owner_native_tokens WHERE expires_at < NOW()')->execute();
    $pdo->prepare('INSERT INTO owner_native_tokens (user_id, token_hash, device_label, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))')
        ->execute([$uid, $hash, $device]);

    $widgetToken = trim((string)cms_get_setting($pdo, 'owner_widget_token', ''));
    if ($widgetToken === '') {
        $widgetToken = bin2hex(random_bytes(32));
        cms_set_setting($pdo, 'owner_widget_token', $widgetToken);
    }

    log_security_event($uid, 'native_login_ok', 'device=' . $device);
    native_out([
        'ok' => true,
        'token' => $plainToken,
        'widget_token' => $widgetToken,
        'admin' => ['id' => $uid, 'name' => (string)$u['name'], 'email' => (string)$u['email']],
    ]);
}

// Authenticated endpoints require Bearer token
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

if (!check_rate_limit('native_api', $ip, 180, 300)) {
    native_out(['ok' => false, 'error' => 'Terlalu banyak permintaan.'], 429);
}

if ($method === 'POST' && $action === 'logout') {
    $pdo->prepare('DELETE FROM owner_native_tokens WHERE id = ?')->execute([(int)$admin['tok_id']]);
    log_security_event($adminId, 'native_logout', 'ip=' . $ip);
    native_out(['ok' => true]);
}

if ($method === 'GET' && $action === 'dashboard') {
    $views24h = (int)$pdo->query("SELECT COUNT(*) FROM card_interaction_logs WHERE event_type = 'view' AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
    $interactions24h = (int)$pdo->query("SELECT COUNT(*) FROM card_interaction_logs WHERE event_type IN ('like','comment_add','comment_edit','share','bot_ask') AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
    $pendingProps = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status = 'pending'")->fetchColumn();
    $publishedProps = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status = 'published'")->fetchColumn();
    $activePartners = (int)$pdo->query("SELECT COUNT(*) FROM affiliate_offers WHERE is_active = 1")->fetchColumn();
    $partnerClicks = (int)$pdo->query("SELECT COALESCE(SUM(clicks_count), 0) FROM affiliate_offers")->fetchColumn();
    $wafBlocks24h = (int)$pdo->query("SELECT COUNT(*) FROM security_logs WHERE (event_type LIKE 'waf_%' OR event_type LIKE '%ban%' OR event_type LIKE '%blocked%') AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
    $recent = $pdo->query("SELECT event_type, actor_name, card_key, note, created_at FROM card_interaction_logs ORDER BY id DESC LIMIT 12")->fetchAll();
    $dt = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    native_out([
        'ok' => true,
        'admin_name' => (string)$admin['name'],
        'updated_at' => $dt->format('H:i') . ' WIB',
        'stats' => [
            'views_24h' => $views24h,
            'interactions_24h' => $interactions24h,
            'pending_props' => $pendingProps,
            'published_props' => $publishedProps,
            'active_partners' => $activePartners,
            'partner_clicks' => $partnerClicks,
            'waf_blocks_24h' => $wafBlocks24h,
        ],
        'recent' => $recent,
    ]);
}

if ($method === 'GET' && $action === 'properties') {
    $rows = $pdo->query(
        "SELECT id, title, category, city, province, price_amount, price_unit, status, views_count, wa_clicks, created_at
         FROM properties
         ORDER BY FIELD(status, 'pending', 'published', 'rejected'), id DESC
         LIMIT 40"
    )->fetchAll();
    native_out(['ok' => true, 'items' => $rows]);
}

if ($method === 'POST' && $action === 'property_status') {
    $pid = (int)($input['id'] ?? 0);
    $mode = strtolower(trim((string)($input['mode'] ?? '')));
    if ($pid <= 0 || !in_array($mode, ['published', 'rejected', 'delete'], true)) {
        native_out(['ok' => false, 'error' => 'Parameter tidak valid.'], 400);
    }
    if ($mode === 'delete') {
        $pdo->prepare('DELETE FROM properties WHERE id = ?')->execute([$pid]);
        log_security_event($adminId, 'native_prop_delete', 'pid=' . $pid);
    } else {
        $pdo->prepare('UPDATE properties SET status = ? WHERE id = ?')->execute([$mode, $pid]);
        log_security_event($adminId, 'native_prop_' . $mode, 'pid=' . $pid);
    }
    native_out(['ok' => true]);
}

if ($method === 'GET' && $action === 'partners') {
    $rows = $pdo->query(
        "SELECT id, partner_name, category, title, subtitle, cta_label, affiliate_url, image_url, target_city, clicks_count, is_active
         FROM affiliate_offers
         ORDER BY is_active DESC, id DESC
         LIMIT 50"
    )->fetchAll();
    native_out(['ok' => true, 'items' => $rows]);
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

if ($method === 'GET' && $action === 'interactions') {
    $comments = $pdo->query(
        "SELECT id, card_key, author_name, body, ip_address, created_at
         FROM card_comments
         ORDER BY id DESC
         LIMIT 30"
    )->fetchAll();
    native_out(['ok' => true, 'items' => $comments]);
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

if ($method === 'GET' && $action === 'security') {
    $logs = $pdo->query(
        "SELECT id, event_type, ip_address, detail, created_at
         FROM security_logs
         ORDER BY id DESC
         LIMIT 35"
    )->fetchAll();
    native_out(['ok' => true, 'items' => $logs]);
}

native_out(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
