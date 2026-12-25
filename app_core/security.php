<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function is_https_request(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function boot_security(): void {
    $cfg = app_config();
    if ($cfg['env'] === 'production') {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
    }

    $nonce = csp_nonce();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "script-src 'self' 'nonce-" . $nonce . "'; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
        "font-src 'self' https://fonts.gstatic.com; " .
        "img-src 'self' data: blob:; " .
        "connect-src 'self'; " .
        "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"
    );

    $isHttps = is_https_request();
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_name('__hn_sid');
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
        session_start();
    }

    $uaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
    $now = time();
    $idleMax = (int)($cfg['session_idle_seconds'] ?? 7200);

    if (!empty($_SESSION['user_id'])) {
        $prevUa = (string)($_SESSION['_ua_hash'] ?? '');
        $lastSeen = (int)($_SESSION['_last_seen'] ?? $now);
        if (($prevUa !== '' && !hash_equals($prevUa, $uaHash)) || ($now - $lastSeen) > $idleMax) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['_last_seen'] = $now;
        }
    }
    $_SESSION['_ua_hash'] = $uaHash;
}

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['_csrf'] ?? '';
    if (!is_string($token) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        exit('Sesi keamanan tidak valid. Silakan muat ulang halaman.');
    }
}

function verify_honeypot(string $field = 'hp_website'): void {
    if (!empty($_POST[$field])) {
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
    $user = current_user();
    if (!$user) {
        header('Location: /auth.php');
        exit;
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
