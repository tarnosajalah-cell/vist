<?php
declare(strict_types=1);

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, ?string $enc = null): int {
        return preg_match_all('/./us', $s, $m) !== false ? count($m[0]) : strlen($s);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $len = null, ?string $enc = null): string {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) { return $len === null ? substr($s, $start) : substr($s, $start, $len); }
        return implode('', array_slice($chars, $start, $len));
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $s, ?string $enc = null): string {
        return strtolower($s);
    }
}


require_once __DIR__ . '/db.php';
require_once __DIR__ . '/waf.php';

function pq_master_key(): string {
    static $derived = null;
    if ($derived !== null) {
        return $derived;
    }
    $cfg = app_config();
    $raw = trim((string)($cfg['app_key'] ?? ''));
    if ($raw === '' || in_array($raw, ['vist_default_key', 'vist-key', 'change-me'], true)) {
        $raw = hash('sha512', __FILE__ . '|' . (string)($cfg['db_name'] ?? '') . '|' . (string)($cfg['db_user'] ?? '') . '|' . (string)($cfg['app_url'] ?? ''));
    }
    $derived = hash('sha512', 'VIST-PQ-KDF-v1|' . $raw, true);
    return $derived;
}

function pq_derive_subkey(string $context): string {
    if (function_exists('hash_hkdf')) {
        return hash_hkdf('sha512', pq_master_key(), 64, 'vist-pq:' . $context);
    }
    return hash_hmac('sha512', 'vist-pq:' . $context, pq_master_key(), true);
}

function client_country(): string {
    $remote = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $cfCountry = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if ($cfCountry !== '' && !empty($_SERVER['HTTP_CF_RAY']) && is_cloudflare_proxy_ip($remote)) {
        if (preg_match('/^[A-Z0-9]{2}$/', $cfCountry)) {
            return $cfCountry;
        }
    }
    return '';
}

function pq_curl_harden($ch): void {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (defined('CURLPROTO_HTTPS')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
    }
    if (defined('CURL_SSLVERSION_TLSv1_3')) {
        @curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_3);
    } elseif (defined('CURL_SSLVERSION_TLSv1_2')) {
        @curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
    }
}

function csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(32));
    }
    return $nonce;
}

function is_https_request(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || str_contains(strtolower((string)($_SERVER['HTTP_CF_VISITOR'] ?? '')), '"https"');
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
            exit('Permintaan tidak dapat diproses.');
        }
        // Safely ignore proxy rewrite headers instead of blocking mobile/CDN proxies
        unset($_SERVER['HTTP_X_ORIGINAL_URL'], $_SERVER['HTTP_X_REWRITE_URL']);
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
        'index.php', 'properti.php', 'artikel.php', 'olahraga.php', 'api_urban_sports.php', 'laundry.php', 'api_laundry.php', 'auth.php', '2fa.php', 'dashboard.php', 'admin.php',
        'logout.php', 'legal.php', 'upload_photo.php', 'delete_photo.php', 'track.php', 'api_interactions.php', 'api_bot.php', 'api_owner_widget.php', 'api_owner_native.php',
        'sitemap.php', 'robots.php', 'manifest.php', 'feed.php', 'indexnow_key.php', 'go.php', 'api_article_telemetry.php', 'newsletter.php', 'error_404.php', 'nl_track.php', 'err_beacon.php',
    ];
    if ($script !== '' && !in_array($script, $allowedScripts, true)) {
        http_response_code(403);
        exit('Akses tidak diizinkan.');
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
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(self), payment=(), usb=(), browsing-topics=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    send_strict_cors_headers();
    header('Origin-Agent-Cluster: ?1');
    header('X-DNS-Prefetch-Control: off');
    header('X-Robots-Tag: noai, noimageai');

    $csp = "default-src 'self'; " .
        "script-src 'self' 'nonce-" . $nonce . "' https://challenges.cloudflare.com; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
        "font-src 'self' https://fonts.gstatic.com; " .
        "img-src 'self' data: blob: https://i.ytimg.com; " .
        "connect-src 'self' https://challenges.cloudflare.com https://api.open-meteo.com https://overpass-api.de; " .
        "frame-src 'self' https://challenges.cloudflare.com https://www.youtube-nocookie.com; " .
        "worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
    if ($isHttps) {
        $csp .= '; upgrade-insecure-requests';
        header('Strict-Transport-Security: max-age=63072000; includeSubDomains; preload');
    }
    header('Content-Security-Policy: ' . $csp);

    waf_inspect_request();

    if (session_status() === PHP_SESSION_NONE) {
        session_name('vist_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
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

        $curCountry = client_country();
        $prevCountry = (string)($_SESSION['_cf_country'] ?? '');
        $countryHop = ($curCountry !== '' && $prevCountry !== '' && !hash_equals($prevCountry, $curCountry));
        if ($countryHop) {
            log_security_event((int)$_SESSION['user_id'], 'session_country_hop_blocked', $prevCountry . '->' . $curCountry);
        }
        if ($countryHop || ($prevUa !== '' && !hash_equals($prevUa, $uaHash)) || ($now - $lastSeen) > $idleMax || ($now - $createdAt) > $absMax) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['_last_seen'] = $now;
            if ($curCountry !== '' && $prevCountry === '') {
                $_SESSION['_cf_country'] = $curCountry;
            }
            if (($now - $rotatedAt) > 900) {
                session_regenerate_id(true);
                $_SESSION['_rotated_at'] = $now;
            }
        }
    }
    $_SESSION['_ua_hash'] = $uaHash;
    $bootCountry = client_country();
    if ($bootCountry !== '' && empty($_SESSION['_cf_country'])) {
        $_SESSION['_cf_country'] = $bootCountry;
    }
}

function e(string|int|float|null $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(48));
    }
    return $_SESSION['_csrf'];
}

function csrf_fallback_sig(string $token, string $ts): string {
    $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
    return hash_hmac('sha512', $token . '|' . $ts . '|' . $host . '|' . $ua, pq_derive_subkey('csrf_fallback'));
}

function csrf_field(): string {
    $tok = csrf_token();
    $ts = (string)time();
    $sig = csrf_fallback_sig($tok, $ts);
    return '<input type="hidden" name="_csrf" value="' . e($tok) . '">'
        . '<input type="hidden" name="_csrf_ts" value="' . e($ts) . '">'
        . '<input type="hidden" name="_csrf_sig" value="' . e($sig) . '">';
}

function verify_fetch_metadata(): void {
    $fetchSite = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($fetchSite === '' || in_array($fetchSite, ['same-origin', 'same-site', 'none'], true)) {
        return;
    }
    // Mobile browsers (Mi Browser / WebView) may send Sec-Fetch-Site: cross-site on valid same-origin POSTs.
    // Allow when Origin or Referer explicitly matches our host (verify_csrf still enforces cryptographic CSRF).
    $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
    $originHost = strtolower((string)(parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? ''), PHP_URL_HOST) ?? ''));
    $refHost = strtolower((string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST) ?? ''));
    if ($host !== '' && ($originHost === $host || $refHost === $host || ($originHost === '' && $refHost === ''))) {
        return;
    }
    log_security_event(null, 'fetch_metadata_blocked', $fetchSite . '|orig=' . $originHost);
    http_response_code(403);
    exit('Permintaan tidak dapat diproses demi keamanan. [SEC-FM]');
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
            exit('Permintaan tidak dapat diproses demi keamanan.');
        }
    }
}

function verify_csrf(): void {
    verify_same_origin();
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['_csrf'] ?? '';
    $valid = is_string($token) && is_string($sessionToken) && $token !== '' && $sessionToken !== '' && hash_equals($sessionToken, $token);
    if (!$valid && empty($_SESSION['user_id']) && is_string($token) && $token !== '') {
        // Cryptographic server-signed HMAC fallback when mobile browsers (e.g. Mi Browser) reset pre-auth cookies
        $ts = (string)($_POST['_csrf_ts'] ?? '');
        $sig = (string)($_POST['_csrf_sig'] ?? '');
        $age = time() - (int)$ts;
        if ($ts !== '' && $sig !== '' && $age >= 0 && $age <= 7200) {
            $expectedSig = csrf_fallback_sig($token, $ts);
            if (hash_equals($expectedSig, $sig)) {
                $_SESSION['_csrf'] = $token;
                $valid = true;
            }
        }
    }
    if (!$valid) {
        http_response_code(419);
        header('Content-Type: text/html; charset=utf-8');
        $backUrl = e((string)($_SERVER['REQUEST_URI'] ?? '/'));
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sesi Kedaluwarsa - VIST</title><style>body{font-family:system-ui,-apple-system,sans-serif;background:#faf8f5;color:#1b1b18;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}.box{max-width:440px;background:#fff;border:1px solid #e5e0d8;border-radius:16px;padding:28px;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.06)}h1{font-size:1.15rem;margin:0 0 10px}p{font-size:.92rem;line-height:1.55;color:#57534e;margin:0 0 16px}a{display:inline-block;background:#0f766e;color:#fff;text-decoration:none;padding:10px 18px;border-radius:999px;font-weight:600;font-size:.88rem}</style></head><body><div class="box"><h1>Sesi Formulir Kedaluwarsa</h1><p>Halaman formulir terlalu lama dibuka atau cookie sesi diperbarui. Silakan muat ulang halaman untuk melanjutkan.</p><a href="' . $backUrl . '">Muat Ulang Halaman</a></div></body></html>');
    }
}

function sign_action(string $action, string|int $targetId): string {
    return hash_hmac('sha512', $action . '|' . $targetId . '|' . session_id(), pq_derive_subkey('action'));
}

function verify_signed_action(string $action, string|int $targetId, string $sig): bool {
    $expected = sign_action($action, $targetId);
    return $sig !== '' && hash_equals($expected, $sig);
}

function turnstile_enabled(): bool {
    $cfg = app_config();
    return trim((string)($cfg['turnstile_site_key'] ?? '')) !== ''
        && trim((string)($cfg['turnstile_secret_key'] ?? '')) !== '';
}

function honeypot_field(): string {
    $ts = (string)time();
    $sig = hash_hmac('sha512', 'ts|' . $ts, pq_derive_subkey('honeypot'));
    return '<input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">'
        . '<input type="hidden" name="_vist_ts" value="' . e($ts) . '">'
        . '<input type="hidden" name="_vist_ts_sig" value="' . e($sig) . '">';
}

function turnstile_widget(): string {
    if (!turnstile_enabled()) {
        return '';
    }
    $siteKey = trim((string)(app_config()['turnstile_site_key'] ?? ''));
    return '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
        . '<div class="cf-turnstile" data-sitekey="' . e($siteKey) . '" data-theme="auto" data-language="' . e(function_exists('current_lang') ? current_lang() : 'id') . '" style="margin:10px 0;"></div>';
}

function verify_turnstile(): bool {
    static $tsMemo = null;
    if ($tsMemo !== null) {
        return $tsMemo;
    }
    if (!turnstile_enabled()) {
        return $tsMemo = true;
    }
    $token = trim((string)($_POST['cf-turnstile-response'] ?? ''));
    if ($token === '') {
        return false;
    }
    $secret = trim((string)(app_config()['turnstile_secret_key'] ?? ''));
    $payload = http_build_query([
        'secret' => $secret,
        'response' => $token,
        'remoteip' => client_ip(),
    ]);
    if (function_exists('curl_init')) {
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        pq_curl_harden($ch);
        $resp = curl_exec($ch);
        curl_close($ch);
        if (is_string($resp)) {
            $json = json_decode($resp, true);
            if (is_array($json) && !empty($json['success'])) {
                return true;
            }
        }
    }
    log_security_event(null, 'bot_turnstile_failed', client_ip());
    return false;
}

function verify_turnstile_challenge(): void {
    if (!turnstile_enabled()) {
        return;
    }
    $token = trim((string)($_POST['cf-turnstile-response'] ?? ''));
    if ($token === '') {
        http_response_code(403);
        exit('Verifikasi keamanan anti-bot belum selesai. Silakan muat ulang halaman dan coba lagi.');
    }
    $secret = trim((string)(app_config()['turnstile_secret_key'] ?? ''));
    $payload = http_build_query([
        'secret' => $secret,
        'response' => $token,
        'remoteip' => client_ip(),
    ]);
    $verified = false;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        pq_curl_harden($ch);
        $resp = curl_exec($ch);
        curl_close($ch);
        if (is_string($resp)) {
            $json = json_decode($resp, true);
            $verified = is_array($json) && !empty($json['success']);
        }
    }
    if (!$verified) {
        log_security_event(null, 'bot_turnstile_failed', client_ip());
        http_response_code(403);
        exit('Tantangan keamanan anti-bot tidak valid. Silakan coba kembali.');
    }
}

function verify_honeypot(string $field = 'hp_website', bool $enforceTurnstile = false): void {
    if (!empty($_POST[$field])) {
        waf_ban_ip(client_ip(), 'Honeypot bot trap', 24);
        http_response_code(400);
        exit('Permintaan ditolak.');
    }
    $ts = (string)($_POST['_vist_ts'] ?? '');
    $sig = (string)($_POST['_vist_ts_sig'] ?? '');
    if ($ts !== '' || $sig !== '') {
        $expected = hash_hmac('sha512', 'ts|' . $ts, pq_derive_subkey('honeypot'));
        $elapsed = time() - (int)$ts;
        if (!hash_equals($expected, $sig) || $elapsed < 1 || $elapsed > 7200) {
            log_security_event(null, 'bot_timing_blocked', 'elapsed=' . $elapsed);
            http_response_code(400);
            exit('Sesi formulir tidak valid atau terlalu cepat. Silakan muat ulang halaman.');
        }
    }
    if ($enforceTurnstile) {
        verify_turnstile_challenge();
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

function ip_in_cidr(string $ip, string $cidr): bool {
    if (strpos($cidr, '/') === false) {
        return false;
    }
    [$subnet, $bitsRaw] = explode('/', $cidr, 2);
    $ipBin = @inet_pton($ip);
    $subBin = @inet_pton($subnet);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }
    $bits = (int)$bitsRaw;
    $bytes = intdiv($bits, 8);
    $rem = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    if ($rem > 0) {
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
            return false;
        }
    }
    return true;
}

function normalize_ip_addr(string $ip): string {
    $clean = trim($ip);
    if (stripos($clean, '::ffff:') === 0) {
        $v4 = substr($clean, 7);
        if (filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $v4;
        }
    }
    return $clean;
}

function is_private_or_loopback_ip(string $ip): bool {
    $norm = normalize_ip_addr($ip);
    if ($norm === '' || $norm === '0.0.0.0' || $norm === '127.0.0.1' || $norm === '::1') {
        return true;
    }
    $serverAddr = normalize_ip_addr((string)($_SERVER['SERVER_ADDR'] ?? ''));
    if ($serverAddr !== '' && $norm === $serverAddr) {
        return true;
    }
    return filter_var($norm, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

function is_cloudflare_proxy_ip(string $ip): bool {
    $norm = normalize_ip_addr($ip);
    $cidrs = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];
    foreach ($cidrs as $c) {
        if (ip_in_cidr($norm, $c)) {
            return true;
        }
    }
    return false;
}

function client_ip(): string {
    $remote = normalize_ip_addr(substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45));
    $cfIp = normalize_ip_addr(trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '')));
    if ($cfIp !== '' && !empty($_SERVER['HTTP_CF_RAY']) && (is_cloudflare_proxy_ip($remote) || is_private_or_loopback_ip($remote))) {
        if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return substr($cfIp, 0, 45);
        }
    }
    return substr($remote, 0, 45);
}

function check_rate_limit(string $action, string $key, int $maxAttempts, int $windowSeconds): bool {
    $pdo = db();
    $bucket = substr(hash_hmac('sha512', $action . '|' . $key, pq_derive_subkey('ratelimit')), 0, 64);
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
    if (($user['role'] ?? '') === 'admin' && function_exists('waf_unban_ip')) {
        static $adminUnbanned = false;
        if (!$adminUnbanned) {
            $adminUnbanned = true;
            waf_unban_ip(client_ip());
        }
    }
    return $cached;
}

function require_auth(): array {
    send_no_cache_headers();
    $user = current_user();
    if (!$user) {
        header('Location: /masuk');
        exit;
    }
    if (empty($_SESSION['2fa_verified'])) {
        $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '/dashboard');
        if (str_starts_with($reqUri, '/') && !str_starts_with($reqUri, '//')) {
            $_SESSION['2fa_next'] = $reqUri;
        }
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if (str_contains($accept, 'application/json') || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => false, 'error' => 'Verifikasi 2FA wajib diselesaikan.']));
        }
        header('Location: /2fa');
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

function vist_build_branded_email_html(array $opts): string
{
    $cfg = app_config();
    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
    $logoUrl = $baseUrl . '/assets/icon-192.png';
    $year = date('Y');
    $isEn = !empty($opts['is_en']);
    $isNewsletter = !empty($opts['is_newsletter']);
    $title = htmlspecialchars((string)($opts['title'] ?? 'VIST'), ENT_QUOTES, 'UTF-8');
    $preheader = htmlspecialchars((string)($opts['preheader'] ?? ''), ENT_QUOTES, 'UTF-8');
    $contentHtml = (string)($opts['content_html'] ?? '');
    $ctaLabel = trim((string)($opts['cta_label'] ?? ''));
    $ctaUrl = trim((string)($opts['cta_url'] ?? ''));
    $unsubUrl = trim((string)($opts['unsub_url'] ?? ($baseUrl . '/newsletter?mode=unsubscribe')));
    $openPixelUrl = trim((string)($opts['open_pixel_url'] ?? ''));

    $brandSub = $isEn ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku';
    $tagline = $isEn
        ? 'Direct Indonesian directory for stays, souvenirs, vehicle rentals, urban sports, and laundry across 38 provinces with 0% commission.'
        : 'Direktori langsung hunian, oleh-oleh, rental kendaraan, olahraga urban, dan laundry di 38 provinsi Indonesia tanpa komisi perantara.';

    $ctaBlock = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $ctaBlock = '<div style="margin:24px 0 6px;text-align:center;">'
            . '<a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0B4635;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:15px;padding:13px 28px;border-radius:14px;border-bottom:4px solid #062C22;">'
            . htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8') . '</a></div>';
    }

    $pixelTag = $openPixelUrl !== ''
        ? '<img src="' . htmlspecialchars($openPixelUrl, ENT_QUOTES, 'UTF-8') . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">'
        : '';

    $catLinks = $isEn
        ? [
            [$baseUrl . '/kategori/kos', 'Boarding Rooms'],
            [$baseUrl . '/kategori/apartemen', 'Apartments'],
            [$baseUrl . '/kategori/homestay', 'Homestay'],
            [$baseUrl . '/kategori/penginapan', 'Stays & Villas'],
            [$baseUrl . '/kategori/oleh-oleh', 'Souvenirs'],
            [$baseUrl . '/kategori/rental', 'Vehicle Rental'],
            [$baseUrl . '/artikel', 'Articles'],
        ]
        : [
            [$baseUrl . '/kategori/kos', 'Kos'],
            [$baseUrl . '/kategori/apartemen', 'Apartemen'],
            [$baseUrl . '/kategori/homestay', 'Homestay'],
            [$baseUrl . '/kategori/penginapan', 'Penginapan'],
            [$baseUrl . '/kategori/oleh-oleh', 'Oleh-Oleh'],
            [$baseUrl . '/kategori/rental', 'Rental'],
            [$baseUrl . '/artikel', 'Artikel'],
        ];
    $catHtmlParts = [];
    foreach ($catLinks as $cl) {
        $catHtmlParts[] = '<a href="' . htmlspecialchars($cl[0], ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;color:#CCFBF1;background:rgba(20,184,166,0.16);border:1px solid rgba(45,212,191,0.28);text-decoration:none;font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;margin:3px 2px;">'
            . htmlspecialchars($cl[1], ENT_QUOTES, 'UTF-8') . '</a>';
    }
    $catRowHtml = implode('', $catHtmlParts);

    $legalLinks = $isEn
        ? [
            [$baseUrl . '/syarat-ketentuan', 'Terms'],
            [$baseUrl . '/kebijakan-privasi', 'Privacy'],
            [$baseUrl . '/kontak', 'Contact Us'],
            [$baseUrl . '/newsletter', 'Newsletter'],
            [$baseUrl . '/laporkan', 'Report'],
        ]
        : [
            [$baseUrl . '/syarat-ketentuan', 'Syarat & Ketentuan'],
            [$baseUrl . '/kebijakan-privasi', 'Privasi'],
            [$baseUrl . '/kontak', 'Hubungi Kami'],
            [$baseUrl . '/newsletter', 'Buletin'],
            [$baseUrl . '/laporkan', 'Laporkan'],
        ];
    $legalParts = [];
    foreach ($legalLinks as $ll) {
        $legalParts[] = '<a href="' . htmlspecialchars($ll[0], ENT_QUOTES, 'UTF-8') . '" style="color:#94A3B8;text-decoration:none;font-size:12px;">'
            . htmlspecialchars($ll[1], ENT_QUOTES, 'UTF-8') . '</a>';
    }
    $legalRowHtml = implode(' &nbsp;&middot;&nbsp; ', $legalParts);

    $copyrightHtml = '&copy; ' . $year . ' <strong style="color:#F8FAFC;">VIST</strong>, '
        . htmlspecialchars($brandSub, ENT_QUOTES, 'UTF-8') . ' (vist.my.id). '
        . ($isEn ? 'All rights reserved.' : 'Seluruh hak cipta dilindungi.');

    if ($isNewsletter) {
        $noticeHtml = ($isEn
            ? 'You received this email because you subscribed to the VIST newsletter.'
            : 'Anda menerima email ini karena berlangganan buletin VIST (vist.my.id).')
            . ' &middot; <a href="' . htmlspecialchars($unsubUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#5EEAD4;text-decoration:underline;">'
            . ($isEn ? 'Unsubscribe in 1 click' : 'Berhenti berlangganan (1 klik)') . '</a>';
    } else {
        $noticeHtml = $isEn
            ? 'Official automated message from VIST (vist.my.id). Need help? Reach us via <a href="' . htmlspecialchars($baseUrl . '/kontak', ENT_QUOTES, 'UTF-8') . '" style="color:#5EEAD4;text-decoration:underline;">Contact Us</a>.'
            : 'Email otomatis resmi dari sistem VIST (vist.my.id). Butuh bantuan? Hubungi tim kami melalui halaman <a href="' . htmlspecialchars($baseUrl . '/kontak', ENT_QUOTES, 'UTF-8') . '" style="color:#5EEAD4;text-decoration:underline;">Hubungi Kami</a>.';
    }

    return '<!DOCTYPE html><html lang="' . ($isEn ? 'en' : 'id') . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>' . $title . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0F172A;">'
        . ($preheader !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $preheader . '</div>' : '')
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F1F5F9;padding:24px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background:#FFFFFF;border-radius:18px;overflow:hidden;border:1px solid #E2E8F0;">'
        . '<tr><td style="background-color:#0B1F1E;background-image:linear-gradient(135deg,#071918 0%,#0F3D39 58%,#0D9488 100%);padding:22px 26px;color:#FFFFFF;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
        . '<td style="vertical-align:middle;">'
        . '<a href="' . htmlspecialchars($baseUrl . '/', ENT_QUOTES, 'UTF-8') . '" style="text-decoration:none;color:#FFFFFF;">'
        . '<table role="presentation" cellspacing="0" cellpadding="0"><tr>'
        . '<td style="vertical-align:middle;padding-right:11px;"><img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" width="36" height="36" alt="VIST" style="display:block;border-radius:10px;border:1px solid rgba(255,255,255,0.22);"></td>'
        . '<td style="vertical-align:middle;"><div style="font-size:19px;font-weight:800;letter-spacing:0.4px;line-height:1.1;color:#FFFFFF;">VIST</div>'
        . '<div style="font-size:12px;font-weight:500;color:#99F6E4;margin-top:2px;">' . htmlspecialchars($brandSub, ENT_QUOTES, 'UTF-8') . '</div></td>'
        . '</tr></table></a></td>'
        . '<td align="right" style="vertical-align:middle;">'
        . '<a href="' . htmlspecialchars($baseUrl . '/', ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:rgba(255,255,255,0.12);border:1px solid rgba(255,255,255,0.24);color:#F0FDFA;text-decoration:none;font-size:12px;font-weight:600;padding:6px 13px;border-radius:999px;">vist.my.id</a>'
        . '</td></tr></table>'
        . '<div style="margin-top:16px;padding-top:14px;border-top:1px solid rgba(255,255,255,0.16);font-size:19px;font-weight:800;line-height:1.35;color:#FFFFFF;">' . $title . '</div>'
        . '</td></tr>'
        . '<tr><td style="padding:26px 26px 24px;font-size:15px;line-height:1.7;color:#1E293B;">'
        . $contentHtml . $ctaBlock
        . '</td></tr>'
        . '<tr><td style="background:#0B1F1E;padding:24px 26px;border-top:3px solid #0D9488;color:#CBD5E1;text-align:center;">'
        . '<div style="margin-bottom:8px;">'
        . '<a href="' . htmlspecialchars($baseUrl . '/', ENT_QUOTES, 'UTF-8') . '" style="text-decoration:none;color:#FFFFFF;font-size:15px;font-weight:800;letter-spacing:0.3px;">'
        . '<img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" width="20" height="20" alt="VIST" style="vertical-align:middle;border-radius:6px;margin-right:7px;border:0;">'
        . 'VIST</a> <span style="color:#5EEAD4;font-size:12px;font-weight:600;">&middot; ' . htmlspecialchars($brandSub, ENT_QUOTES, 'UTF-8') . '</span>'
        . '</div>'
        . '<p style="margin:0 0 14px;font-size:12px;line-height:1.6;color:#94A3B8;">' . htmlspecialchars($tagline, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<div style="margin:0 0 16px;">' . $catRowHtml . '</div>'
        . '<div style="padding-top:14px;border-top:1px solid rgba(255,255,255,0.12);margin-bottom:10px;line-height:1.8;">' . $legalRowHtml . '</div>'
        . '<div style="font-size:11px;color:#94A3B8;line-height:1.6;margin-bottom:6px;">' . $copyrightHtml . '</div>'
        . '<div style="font-size:11px;color:#64748B;line-height:1.6;">' . $noticeHtml . '</div>'
        . $pixelTag
        . '</td></tr></table></td></tr></table></body></html>';
}

function vist_format_plain_email_to_html(string $bodyText, bool $isEn = false): array
{
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($bodyText));
    $ctaUrl = '';
    $ctaLabel = '';

    if (preg_match('/https:\/\/vist\.my\.id[^\s<>"\']+/i', $normalized, $m)) {
        $ctaUrl = rtrim($m[0], '.,;)');
        if (str_contains($ctaUrl, 'mode=reset')) {
            $ctaLabel = $isEn ? 'Reset Password Now' : 'Atur Ulang Kata Sandi';
        } elseif (str_contains($ctaUrl, '/dashboard')) {
            $ctaLabel = $isEn ? 'Open Owner Dashboard' : 'Buka Dasbor Pemilik';
        } elseif (str_contains($ctaUrl, '/admin')) {
            $ctaLabel = $isEn ? 'Open Admin Panel' : 'Buka Panel Admin';
        } elseif (str_contains($ctaUrl, '/properti/')) {
            $ctaLabel = $isEn ? 'View Property Listing' : 'Lihat Halaman Properti';
        } elseif (str_contains($ctaUrl, '/uploads/laporan/')) {
            $ctaLabel = $isEn ? 'View Attached Evidence' : 'Lihat Lampiran Bukti';
        } else {
            $ctaLabel = $isEn ? 'Visit VIST' : 'Buka VIST';
        }
    }

    $blocks = preg_split("/\n{2,}/", $normalized) ?: [];
    $htmlParts = [];
    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '') {
            continue;
        }
        $lines = explode("\n", $block);
        $renderedLines = [];
        foreach ($lines as $line) {
            $esc = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
            $esc = preg_replace(
                '/(https?:\/\/[^\s<]+)/i',
                '<a href="$1" style="color:#0D9488;text-decoration:underline;word-break:break-all;">$1</a>',
                $esc
            );
            $renderedLines[] = $esc;
        }
        $htmlParts[] = '<p style="margin:0 0 14px;">' . implode('<br>', $renderedLines) . '</p>';
    }

    return [
        'content_html' => implode('', $htmlParts),
        'cta_label' => $ctaLabel,
        'cta_url' => $ctaUrl,
    ];
}

function vist_send_email(string $to, string $subject, string $bodyText): bool
{
    $isEn = false;
    if (function_exists('app_lang') && app_lang() === 'en') {
        $isEn = true;
    } elseif (preg_match('/\b(Welcome to|Password Reset|Thank you|Hello |Your message|Verification|Security Alert)\b/i', $subject . ' ' . $bodyText)) {
        $isEn = true;
    }
    $formatted = vist_format_plain_email_to_html($bodyText, $isEn);
    $htmlBody = vist_build_branded_email_html([
        'title' => $subject,
        'preheader' => mb_substr(preg_replace('/\s+/', ' ', trim($bodyText)), 0, 120),
        'content_html' => $formatted['content_html'],
        'cta_label' => $formatted['cta_label'],
        'cta_url' => $formatted['cta_url'],
        'is_en' => $isEn,
        'is_newsletter' => false,
    ]);
    return vist_send_html_email($to, $subject, $htmlBody, $bodyText);
}

function vist_send_html_email(string $to, string $subject, string $htmlBody, string $plainText = '', string $listUnsubscribeUrl = ''): bool
{
    $cfg = app_config();
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $fromEmail = trim((string)($cfg['mail_from'] ?? 'noreply@vist.my.id'));
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = 'noreply@vist.my.id';
    }
    $fromName = preg_replace('/[\r\n]+/', ' ', trim((string)($cfg['mail_from_name'] ?? ($cfg['app_name'] ?? 'VIST'))));
    $cleanSubject = preg_replace('/[\r\n]+/', ' ', trim($subject));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($cleanSubject) . '?=';
    if ($plainText === '') {
        $plainText = trim(preg_replace('/\n{3,}/', "\n\n", html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</tr>', '</li>'], "\n", $htmlBody)), ENT_QUOTES, 'UTF-8')));
    }

    $boundary = 'vist_alt_' . bin2hex(random_bytes(12));
    $unsubHeader = '';
    if ($listUnsubscribeUrl !== '' && str_starts_with($listUnsubscribeUrl, 'https://')) {
        $safeU = preg_replace('/[\r\n]+/', '', $listUnsubscribeUrl);
        $unsubHeader = "List-Unsubscribe: <{$safeU}>\r\nList-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
    }

    $mimeBody = "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($plainText)) . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($htmlBody)) . "\r\n"
        . "--{$boundary}--\r\n";

    $smtpHost = trim((string)($cfg['smtp_host'] ?? ''));
    $smtpPort = (int)($cfg['smtp_port'] ?? 465);
    $smtpUser = trim((string)($cfg['smtp_user'] ?? ''));
    $smtpPass = (string)($cfg['smtp_pass'] ?? '');

    if ($smtpHost !== '' && $smtpUser !== '' && $smtpPass !== '') {
        $transport = ($smtpPort === 465 ? 'ssl://' : 'tcp://') . $smtpHost . ':' . $smtpPort;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($transport, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (is_resource($fp)) {
            stream_set_timeout($fp, 12);
            $read = static function ($s): string {
                $out = '';
                while (($line = fgets($s, 515)) !== false) {
                    $out .= $line;
                    if (strlen($line) >= 4 && $line[3] === ' ') {
                        break;
                    }
                }
                return $out;
            };
            $cmd = static function ($s, string $c) use ($read): string {
                fwrite($s, $c . "\r\n");
                return $read($s);
            };
            $ok = false;
            $banner = $read($fp);
            if (str_starts_with($banner, '220')) {
                $ehlo = $cmd($fp, 'EHLO vist.my.id');
                if ($smtpPort === 587 && stripos($ehlo, 'STARTTLS') !== false) {
                    $st = $cmd($fp, 'STARTTLS');
                    if (str_starts_with($st, '220') && @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                        $cmd($fp, 'EHLO vist.my.id');
                    }
                }
                $r1 = $cmd($fp, 'AUTH LOGIN');
                $r2 = str_starts_with($r1, '334') ? $cmd($fp, base64_encode($smtpUser)) : '';
                $r3 = str_starts_with($r2, '334') ? $cmd($fp, base64_encode($smtpPass)) : '';
                if (str_starts_with($r3, '235')) {
                    $m1 = $cmd($fp, 'MAIL FROM:<' . $fromEmail . '>');
                    $m2 = str_starts_with($m1, '250') ? $cmd($fp, 'RCPT TO:<' . $to . '>') : '';
                    $m3 = (str_starts_with($m2, '250') || str_starts_with($m2, '251')) ? $cmd($fp, 'DATA') : '';
                    if (str_starts_with($m3, '354')) {
                        $rawHeaders = "From: {$fromName} <{$fromEmail}>\r\n"
                            . "To: <{$to}>\r\n"
                            . "Reply-To: {$fromEmail}\r\n"
                            . "Subject: {$encodedSubject}\r\n"
                            . "MIME-Version: 1.0\r\n"
                            . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n"
                            . $unsubHeader
                            . "Date: " . date('r') . "\r\n";
                        $safeBody = str_replace("\r\n.", "\r\n..", $mimeBody);
                        fwrite($fp, $rawHeaders . "\r\n" . $safeBody . "\r\n.\r\n");
                        $done = $read($fp);
                        $ok = str_starts_with($done, '250');
                    }
                }
                $cmd($fp, 'QUIT');
            }
            fclose($fp);
            if ($ok) {
                return true;
            }
        }
    }

    $headers = "MIME-Version: 1.0\r\n"
        . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n"
        . "From: {$fromName} <{$fromEmail}>\r\n"
        . "Reply-To: {$fromEmail}\r\n"
        . $unsubHeader
        . "X-Mailer: VIST-Mail\r\n";
    if (@mail($to, $encodedSubject, $mimeBody, $headers, '-f' . $fromEmail)) {
        return true;
    }
    return (bool)@mail($to, $encodedSubject, $mimeBody, $headers);
}

if (is_file(__DIR__ . '/error_monitor.php')) {
    require_once __DIR__ . '/error_monitor.php';
    if (function_exists('vist_register_error_monitor')) {
        vist_register_error_monitor();
    }
}

function send_strict_cors_headers(): void {
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        return;
    }
    $allowed = [
        'https://vist.my.id',
        'https://www.vist.my.id',
    ];
    if (in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST');
    }
}
