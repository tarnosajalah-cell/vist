<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/waf.php';

function csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(32));
    }
    return $nonce;
}

function is_https_request(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function verify_host_header(array $cfg): void {
    $rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($rawHost === '') {
        return;
    }
    $hostOnly = explode(':', $rawHost)[0];
    if (!preg_match('/^[a-z0-9.-]+$/', $hostOnly)) {
        http_response_code(400);
        exit('Host tidak valid.');
    }
    $appHost = strtolower((string)(parse_url((string)($cfg['app_url'] ?? ''), PHP_URL_HOST) ?? ''));
    if ($appHost !== '' && ($cfg['env'] ?? 'production') === 'production') {
        $allowedHosts = [$appHost, 'www.' . ltrim($appHost, 'www.'), 'localhost', '127.0.0.1'];
        if (!in_array($hostOnly, $allowedHosts, true)) {
            http_response_code(400);
            exit('Host tidak diizinkan.');
        }
        $fwdHost = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '')));
        if ($fwdHost !== '' && !in_array(explode(':', $fwdHost)[0], $allowedHosts, true)) {
            http_response_code(400);
            exit('Header host tidak diizinkan.');
        }
        if (!empty($_SERVER['HTTP_X_ORIGINAL_URL']) || !empty($_SERVER['HTTP_X_REWRITE_URL'])) {
            http_response_code(400);
            exit('Header override URL tidak diizinkan.');
        }
    }
}

function send_no_cache_headers(): void {
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function verify_entrypoint_integrity(): void {
    $script = basename((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $allowedScripts = [
        'index.php', 'properti.php', 'auth.php', 'dashboard.php', 'admin.php',
        'logout.php', 'legal.php', 'upload_photo.php', 'delete_photo.php', 'track.php',
        'sitemap.php', 'robots.php', 'manifest.php', 'feed.php', 'indexnow_key.php', 'go.php',
    ];
    if ($script !== '' && !in_array($script, $allowedScripts, true)) {
        http_response_code(403);
        exit('Skrip tidak diizinkan.');
    }
}

function boot_security(): void {
    @umask(0022);
    @ini_set('allow_url_include', '0');
    verify_entrypoint_integrity();
    $cfg = app_config();
    if ($cfg['env'] === 'production') {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
    }

    verify_host_header($cfg);

    $nonce = csp_nonce();
    $isHttps = is_https_request();
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Origin-Agent-Cluster: ?1');
    header('X-DNS-Prefetch-Control: off');

    $gaId = trim((string)($cfg['ga4_measurement_id'] ?? ''));
    $gaScript = $gaId !== '' ? ' https://www.googletagmanager.com' : '';
    $gaConnect = $gaId !== '' ? ' https://www.google-analytics.com https://region1.google-analytics.com' : '';
    $csp = "default-src 'self'; " .
        "script-src 'self' 'nonce-" . $nonce . "'" . $gaScript . "; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
        "font-src 'self' https://fonts.gstatic.com; " .
        "img-src 'self' data: blob:; " .
        "connect-src 'self'" . $gaConnect . "; " .
        "worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
    if ($isHttps) {
        $csp .= '; upgrade-insecure-requests';
        header('Strict-Transport-Security: max-age=63072000; includeSubDomains; preload');
    }
    header('Content-Security-Policy: ' . $csp);

    waf_inspect_request();

    if (session_status() === PHP_SESSION_NONE) {
        session_name($isHttps ? '__Host-vist_sid' : 'vist_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.sid_length', '64');
        ini_set('session.sid_bits_per_character', '6');
        session_start();
    }

    $uaHash = hash('sha512', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown') . '|' . (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    $now = time();
    $idleMax = (int)($cfg['session_idle_seconds'] ?? 7200);
    $absMax = 43200;

    if (!empty($_SESSION['user_id'])) {
        $prevUa = (string)($_SESSION['_ua_hash'] ?? '');
        $lastSeen = (int)($_SESSION['_last_seen'] ?? $now);
        $createdAt = (int)($_SESSION['_created_at'] ?? $now);
        $rotatedAt = (int)($_SESSION['_rotated_at'] ?? $now);

        if (($prevUa !== '' && !hash_equals($prevUa, $uaHash)) || ($now - $lastSeen) > $idleMax || ($now - $createdAt) > $absMax) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['_last_seen'] = $now;
            if (($now - $rotatedAt) > 900) {
                session_regenerate_id(true);
                $_SESSION['_rotated_at'] = $now;
            }
        }
    }
    $_SESSION['_ua_hash'] = $uaHash;
}

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(48));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_fetch_metadata(): void {
    $fetchSite = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true)) {
        log_security_event(null, 'fetch_metadata_blocked', $fetchSite);
        http_response_code(403);
        exit('Permintaan lintas-situs ditolak.');
    }
}

function verify_same_origin(): void {
    verify_fetch_metadata();
    $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
    if ($host === '') {
        return;
    }
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') {
        $originHost = strtolower((string)(parse_url($origin, PHP_URL_HOST) ?? ''));
        if ($originHost !== '' && $originHost !== $host) {
            http_response_code(403);
            exit('Origin permintaan tidak sah.');
        }
    }
}

function verify_csrf(): void {
    verify_same_origin();
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['_csrf'] ?? '';
    if (!is_string($token) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        exit('Sesi keamanan tidak valid. Silakan muat ulang halaman.');
    }
}

function sign_action(string $action, string $targetId): string {
    $key = (string)(app_config()['app_key'] ?? 'vist_default_key');
    return hash_hmac('sha256', $action . '|' . $targetId . '|' . session_id(), $key);
}

function verify_signed_action(string $action, string $targetId, string $sig): bool {
    $expected = sign_action($action, $targetId);
    return $sig !== '' && hash_equals($expected, $sig);
}

function verify_honeypot(string $field = 'hp_website'): void {
    if (!empty($_POST[$field])) {
        waf_ban_ip(client_ip(), 'Honeypot bot trap', 24);
        http_response_code(400);
        exit('Permintaan ditolak.');
    }
}

function hash_password_secure(string $plain): string {
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($plain, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 1,
        ]);
    }
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
}

function maybe_rehash_password(int $userId, string $plain, string $currentHash): void {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $opts = $algo === PASSWORD_ARGON2ID
        ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]
        : ['cost' => 12];
    if (password_needs_rehash($currentHash, $algo, $opts)) {
        $newHash = hash_password_secure($plain);
        $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);
    }
}

function client_ip(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function check_rate_limit(string $action, string $key, int $maxAttempts, int $windowSeconds): bool {
    $pdo = db();
    $bucket = hash('sha256', $action . '|' . $key);
    $now = time();
    $cutoff = $now - $windowSeconds;

    $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE action_hash = ? AND attempted_at < ?');
    $stmt->execute([$bucket, $cutoff]);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE action_hash = ? AND attempted_at >= ?');
    $stmt->execute([$bucket, $cutoff]);
    $count = (int)$stmt->fetchColumn();

    if ($count >= $maxAttempts) {
        return false;
    }

    $stmt = $pdo->prepare('INSERT INTO rate_limits (action_hash, attempted_at) VALUES (?, ?)');
    $stmt->execute([$bucket, $now]);
    return true;
}

function log_security_event(?int $userId, string $eventType, string $detail = ''): void {
    try {
        $stmt = db()->prepare(
            'INSERT INTO security_logs (user_id, event_type, ip_address, detail) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            substr($eventType, 0, 60),
            client_ip(),
            substr($detail, 0, 255),
        ]);
    } catch (Throwable $e) {
    }
}

function current_user(): ?array {
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $stmt = db()->prepare('SELECT id, name, email, whatsapp, role, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    $cached = $user;
    return $cached;
}

function require_auth(): array {
    send_no_cache_headers();
    $user = current_user();
    if (!$user) {
        header('Location: /masuk');
        exit;
    }
    return $user;
}

function require_admin(): array {
    $user = require_auth();
    if (($user['role'] ?? '') !== 'admin') {
        log_security_event((int)$user['id'], 'admin_access_denied', (string)($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        exit('Akses khusus Super Admin.');
    }
    return $user;
}

function require_owned_property(int $propertyId, int $ownerId): array {
    $stmt = db()->prepare('SELECT * FROM properties WHERE id = ? AND owner_id = ? LIMIT 1');
    $stmt->execute([$propertyId, $ownerId]);
    $prop = $stmt->fetch();
    if (!$prop) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    return $prop;
}

function sanitize_whatsapp(string $raw): string {
    $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    }
    return substr($digits, 0, 16);
}

function make_slug(string $text): string {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'hunian';
}

function format_date_indo(?string $sqlDate): string {
    if (!$sqlDate) {
        return '-';
    }
    $ts = strtotime($sqlDate);
    return $ts ? date('d-m-Y', $ts) : '-';
}

function format_rupiah(int $amount): string {
    return 'Rp' . number_format($amount, 0, ',', '.');
}
