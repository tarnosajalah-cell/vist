<?php
declare(strict_types=1);

function waf_is_protected_infra_ip(string $ip): bool {
    $norm = function_exists('normalize_ip_addr') ? normalize_ip_addr($ip) : trim($ip);
    if (function_exists('is_private_or_loopback_ip') && is_private_or_loopback_ip($norm)) {
        return true;
    }
    if (function_exists('is_cloudflare_proxy_ip') && is_cloudflare_proxy_ip($norm)) {
        return true;
    }
    return false;
}

function waf_unban_ip(string $ip): void {
    $norm = function_exists('normalize_ip_addr') ? normalize_ip_addr($ip) : trim($ip);
    if ($norm === '') {
        return;
    }
    try {
        $stmt = db()->prepare('DELETE FROM blocked_ips WHERE ip_address = ? OR ip_address = ?');
        $stmt->execute([$ip, $norm]);
    } catch (Throwable $e) {
    }
}

function waf_is_owner_recovery_route(): bool {
    $script = basename((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if (in_array($script, ['api_owner_native.php', 'admin.php', 'auth.php', '2fa.php', 'logout.php'], true)) {
        return true;
    }
    $path = strtolower((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? ''));
    return str_starts_with($path, '/v-ctrl-')
        || str_starts_with($path, '/api_owner_native.php')
        || $path === '/masuk' || $path === '/masuk/'
        || $path === '/2fa' || $path === '/2fa/'
        || $path === '/keluar' || $path === '/keluar/';
}

function waf_is_ip_blocked(string $ip): bool {
    if (waf_is_protected_infra_ip($ip) || waf_is_owner_recovery_route()) {
        return false;
    }
    try {
        $stmt = db()->prepare('SELECT id, reason FROM blocked_ips WHERE ip_address = ? AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
        $stmt->execute([$ip]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        $reason = (string)($row['reason'] ?? '');
        // Auto-release legacy automated WAF false-positive bans while preserving manual Owner & comment-spam bans
        if (
            str_starts_with($reason, 'PQ-WAF')
            || str_starts_with($reason, 'Quantum-WAF')
            || str_starts_with($reason, 'Honeypot')
        ) {
            try {
                db()->prepare('DELETE FROM blocked_ips WHERE id = ?')->execute([(int)$row['id']]);
            } catch (Throwable $e) {
            }
            return false;
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function waf_ban_ip(string $ip, string $reason, int $hours = 2): void {
    if (waf_is_protected_infra_ip($ip)) {
        return;
    }
    try {
        $expires = $hours > 0 ? date('Y-m-d H:i:s', time() + ($hours * 3600)) : null;
        $stmt = db()->prepare(
            'INSERT INTO blocked_ips (ip_address, reason, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE reason = VALUES(reason), expires_at = VALUES(expires_at)'
        );
        $stmt->execute([substr($ip, 0, 45), substr($reason, 0, 200), $expires]);
    } catch (Throwable $e) {
    }
}

function sanitize_url_slug(string $raw): string {
    $clean = strtolower(trim($raw));
    $clean = preg_replace('/[^a-z0-9\-]/', '', $clean) ?? '';
    return substr($clean, 0, 180);
}

function sanitize_search_input(string $raw): string {
    $clean = strip_tags(trim($raw));
    $clean = preg_replace('/[\x00-\x1F\x7F<>"\'`;\\\\]/', '', $clean) ?? '';
    return function_exists('mb_substr') ? mb_substr($clean, 0, 120) : substr($clean, 0, 120);
}

function waf_normalize(string $raw): string {
    $val = $raw;
    for ($i = 0; $i < 4; $i++) {
        $decoded = rawurldecode($val);
        if ($decoded === $val) {
            break;
        }
        $val = $decoded;
    }
    $val = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $val = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $val) ?? $val;
    $val = str_replace(["\0", '+'], ['', ' '], $val);
    $val = preg_replace('/\/\*!?\d*(.*?)\*\//s', ' $1 ', $val) ?? $val;
    $val = preg_replace('/\s+/', ' ', $val) ?? $val;
    return $val;
}

function waf_flatten_strings(mixed $data, int $depth = 0): array {
    if ($depth > 4) {
        return [];
    }
    if (is_string($data)) {
        return [$data];
    }
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $k => $v) {
        if ($k === 'password') {
            continue;
        }
        foreach (waf_flatten_strings($v, $depth + 1) as $item) {
            $out[] = $item;
            if (count($out) >= 120) {
                return $out;
            }
        }
    }
    return $out;
}

function waf_inspect_request(): void {
    $ip = client_ip();
    if (waf_is_ip_blocked($ip)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses Dibatasi - VIST</title><style>body{font-family:system-ui,-apple-system,sans-serif;background:#faf8f5;color:#1b1b18;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}.box{max-width:460px;background:#fff;border:1px solid #e5e0d8;border-radius:16px;padding:28px;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.06)}h1{font-size:1.15rem;margin:0 0 10px}p{font-size:.92rem;line-height:1.55;color:#57534e;margin:0 0 16px}a{display:inline-block;background:#0f766e;color:#fff;text-decoration:none;padding:10px 18px;border-radius:999px;font-weight:600;font-size:.88rem}</style></head><body><div class="box"><h1>Akses Dibatasi Sementara</h1><p>Akses jaringan Anda sedang dibatasi oleh pengelola situs. Silakan coba kembali beberapa saat lagi.</p><a href="/">Muat Ulang Beranda</a></div></body></html>');
    }

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['GET', 'POST', 'HEAD', 'OPTIONS'], true)) {
        log_security_event(null, 'waf_bad_method', substr($method, 0, 24));
        http_response_code(405);
        header('Allow: GET, POST, HEAD, OPTIONS');
        exit('Permintaan tidak diizinkan. [WAF-MTH]');
    }

    // Only reject TE+CL smuggling on POST with non-zero Content-Length (never on GET/HEAD proxies)
    if ($method === 'POST' && !empty($_SERVER['HTTP_TRANSFER_ENCODING']) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        log_security_event(null, 'waf_smuggling_blocked', 'TE+CL');
        http_response_code(400);
        exit('Permintaan tidak dapat diproses demi keamanan. [WAF-TECL]');
    }

    // Safely neutralize proxy rewrite & method-override headers without blocking mobile browsers
    unset(
        $_SERVER['HTTP_X_ORIGINAL_URL'],
        $_SERVER['HTTP_X_REWRITE_URL'],
        $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'],
        $_SERVER['HTTP_X_METHOD_OVERRIDE']
    );

    $cfCountry = function_exists('client_country') ? client_country() : '';
    $reqPathLow = strtolower((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? ''));
    if ($cfCountry === 'T1') {
        $isSensitive = ($method === 'POST') || (bool)preg_match('#^/(masuk|daftar|2fa|dashboard|admin|v-ctrl-|api_owner)#i', $reqPathLow);
        if ($isSensitive) {
            log_security_event(null, 'waf_tor_blocked', substr($reqPathLow, 0, 120));
            http_response_code(403);
            exit('Akses jaringan anonim dibatasi pada halaman ini demi keamanan. [WAF-TOR]');
        }
    }

    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

    if (strlen($uri) > 2048 || str_contains($uri, "\0") || str_contains(strtolower($uri), '%00')) {
        log_security_event(null, 'waf_bad_url', substr($uri, 0, 120));
        http_response_code(400);
        exit('URL tidak valid. [WAF-URL]');
    }

    if (count($_GET) > 30 || count($_POST) > 50) {
        log_security_event(null, 'waf_param_flood', substr($uri, 0, 120));
        http_response_code(400);
        exit('Jumlah parameter tidak diizinkan. [WAF-PRM]');
    }

    $rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    $cleanHost = preg_replace('/:\d+$/', '', $rawHost) ?? $rawHost;
    if (PHP_SAPI !== 'cli' && $cleanHost !== '') {
        $allowedHosts = ['vist.my.id', 'www.vist.my.id', 'localhost', '127.0.0.1'];
        if (defined('APP_BASE_URL')) {
            $cfgHost = strtolower((string)(parse_url((string)APP_BASE_URL, PHP_URL_HOST) ?? ''));
            if ($cfgHost !== '') {
                $allowedHosts[] = $cfgHost;
            }
        }
        if (!in_array($cleanHost, $allowedHosts, true)) {
            log_security_event(null, 'waf_clone_host_blocked', substr($cleanHost, 0, 100));
            http_response_code(403);
            exit('Domain tidak sah. [WAF-HOST]');
        }
    }

    $clonerRx = '/\b(httrack|webcopier|sitesucker|offline\s+explorer|teleport|webzip|webstripper|scrapy|libwww-perl|ahrefsbot|semrushbot|dotbot|mj12bot|blexbot|bytespider|petalbot|google-extended|googleother|gptbot|oai-searchbot|chatgpt-user|claudebot|claude-web|anthropic-ai|perplexitybot|perplexity-user|ccbot|meta-externalagent|meta-externalfetcher|applebot-extended|amazonbot|diffbot|omgilibot|cohere-ai|timpibot|youbot|firecrawl)\b/i';
    $goodBotRx = '/\b(googlebot|bingbot|duckduckbot|applebot(?!-extended)|whatsapp|facebookexternalhit|twitterbot)\b/i';
    if ($ua !== '' && preg_match($clonerRx, $ua) && !preg_match($goodBotRx, $ua)) {
        log_security_event(null, 'waf_cloner_blocked', substr($ua, 0, 120));
        http_response_code(403);
        exit('Pengunduhan massal atau kloning situs tidak diizinkan. [WAF-CLN]');
    }

    $scannerRx = '/\b(sqlmap|nikto|nuclei|acunetix|wpscan|dirbuster|gobuster|ffuf|masscan|zgrab|nessus|openvas|havij|hydra|nmap|commix|feroxbuster|dalfox|xsstrike|wfuzz|katana|censys|shodan|burpsuite|owasp\s*zap|subfinder|amass)\b/i';
    if ($ua !== '' && preg_match($scannerRx, $ua)) {
        log_security_event(null, 'waf_scanner_blocked', substr($ua, 0, 120));
        http_response_code(403);
        exit('Akses pemindai otomatis ditolak. [WAF-SCN]');
    }

    $probe = waf_normalize($uri . ' ' . $query);
    $uaNorm = waf_normalize($ua);

    $injectionPatterns = [
        '/\bunion\s+(all\s+)?select\b/i',
        '/\b(information_schema|into\s+outfile|load_file|sleep\s*\(\s*\d+\s*\)|benchmark\s*\(|extractvalue\s*\(|updatexml\s*\(|pg_sleep\s*\(|waitfor\s+delay)\b/i',
        '/(\.\.\/|\.\.\\\\|\/etc\/passwd|boot\.ini|php:\/\/|phar:\/\/|expect:\/\/|data:\/\/|zip:\/\/|glob:\/\/|gopher:\/\/|dict:\/\/|file:\/\/|169\.254\.169\.254|metadata\.google\.internal)/i',
        '/<script\b|javascript:|vbscript:|onerror\s*=|onload\s*=|onmouseover\s*=|onfocus\s*=/i',
        '/<\?php|<\?=|\b(base64_decode|gzinflate|str_rot13|hex2bin|eval\s*\(|system\s*\(|shell_exec\s*\(|passthru\s*\(|exec\s*\(|phpinfo\s*\(|proc_open\s*\(|popen\s*\(|assert\s*\(|call_user_func|create_function|move_uploaded_file|file_put_contents|curl_exec|fsockopen|pcntl_exec)\b/i',
        '/\$\{jndi:|\{\{.*\}\}|\{%.*%\}|<!ENTITY|<!DOCTYPE|O:\d+:"|__proto__|constructor\.prototype|\/bin\/(ba)?sh|cmd\.exe/i',
    ];
    $webshellProbeRx = '/(wp-login\.php|wp-admin|xmlrpc\.php|\/\.env\b|\.git\/config|\/\.htaccess|\/\.user\.ini|c99\.php|r57\.php|alfa\.php|alfashell|alfa-rex|shell\.php|wso\.php|indoxploit|gel4y|b374k|filesman|tinyfilemanager|foxwso|xleet|priv8\.php|bypass\.php|symlink\.php|mailer\.php|adminer\.php|uploader\.php)/i';

    // Inspect URI/query strictly (block malicious request with 403 without poisoning shared mobile IPs)
    foreach ($injectionPatterns as $rx) {
        if (preg_match($rx, $probe)) {
            log_security_event(null, 'waf_uri_blocked', substr($uri, 0, 180));
            http_response_code(403);
            exit('Permintaan tidak dapat diproses demi keamanan. [WAF-URI]');
        }
    }
    if (preg_match($webshellProbeRx, $probe)) {
        log_security_event(null, 'waf_probe_blocked', substr($uri, 0, 180));
        http_response_code(403);
        exit('Permintaan tidak dapat diproses demi keamanan. [WAF-PRB]');
    }
    // Only check User-Agent for explicit code/JNDI injection (never normal browser strings)
    if ($uaNorm !== '' && preg_match('/(\$\{jndi:|<\?php|<script\b|\bunion\s+(all\s+)?select\b)/i', $uaNorm)) {
        log_security_event(null, 'waf_ua_blocked', substr($ua, 0, 120));
        http_response_code(403);
        exit('Permintaan tidak dapat diproses demi keamanan. [WAF-UA]');
    }

    foreach ($_COOKIE as $ck => $cv) {
        if (!is_string($cv)) {
            continue;
        }
        $cProbe = waf_normalize($cv);
        if (preg_match('/(<\?php|<script\b|\$\{jndi:|\bunion\s+(all\s+)?select\b)/i', $cProbe)) {
            log_security_event(null, 'waf_cookie_blocked', substr((string)$ck, 0, 60));
            http_response_code(403);
            exit('Sesi tidak valid. Silakan muat ulang halaman. [WAF-CK]');
        }
    }

    if (!empty($_FILES)) {
        foreach ($_FILES as $f) {
            $rawNames = is_array($f) && isset($f['name']) ? waf_flatten_strings($f['name']) : [];
            foreach ($rawNames as $rawName) {
                $hasBidiSpoof = (bool)preg_match('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $rawName);
                $fname = strtolower($rawName);
                if ($hasBidiSpoof || ($fname !== '' && preg_match('/(\x00|^\.htaccess$|^\.user\.ini$|\.(php[0-9]?|phtml|phar|pht|phps|pgif|shtml|inc|ini|htaccess|cgi|pl|py|exe|sh|bat|js|html|svg)(\.|$))/i', $fname))) {
                    log_security_event(null, 'waf_bad_upload_name', substr($fname, 0, 120));
                    waf_ban_ip($ip, 'UPLOAD_SHELL_BLOCKED: ' . substr($fname, 0, 120), 2);
                    http_response_code(403);
                    exit('Nama file tidak diizinkan. [WAF-UP]');
                }
            }
        }
    }

    if ($method === 'POST') {
        $postPatterns = [
            '/<\?php|<\?=/i',
            '/\b(shell_exec|passthru|system|proc_open|popen|pcntl_exec|base64_decode|gzinflate|str_rot13|hex2bin|eval|assert|create_function|call_user_func|move_uploaded_file|file_put_contents)\s*\(/i',
            '/\bunion\s+(all\s+)?select\b/i',
            '/<script\b|onerror\s*=|onload\s*=/i',
            '/\$\{jndi:|<!ENTITY|phar:\/\/|gopher:\/\/|169\.254\.169\.254|metadata\.google\.internal|__proto__|constructor\.prototype/i',
        ];
        $postValues = !empty($_POST) ? waf_flatten_strings($_POST) : [];
        $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (empty($postValues) && str_contains($ct, 'application/json')) {
            $rawJson = @file_get_contents('php://input', false, null, 0, 65536);
            if (is_string($rawJson) && $rawJson !== '') {
                $decJson = json_decode($rawJson, true);
                if (is_array($decJson)) {
                    $postValues = waf_flatten_strings($decJson);
                }
            }
        }
        foreach ($postValues as $val) {
            $normVal = waf_normalize($val);
            foreach ($postPatterns as $rx) {
                if (preg_match($rx, $normVal)) {
                    log_security_event(null, 'waf_post_blocked', substr($uri, 0, 120));
                    http_response_code(403);
                    exit('Data tidak dapat diproses demi keamanan. [WAF-POST]');
                }
            }
        }
    }
}
