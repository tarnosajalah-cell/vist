<?php
declare(strict_types=1);

function waf_is_ip_blocked(string $ip): bool {
    try {
        $stmt = db()->prepare('SELECT id FROM blocked_ips WHERE ip_address = ? AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
        $stmt->execute([$ip]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function waf_ban_ip(string $ip, string $reason, int $hours = 24): void {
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
    return mb_substr($clean, 0, 120);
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
        exit('Akses dari IP Anda dibatasi oleh firewall keamanan.');
    }

    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');

    if (strlen($uri) > 512 || str_contains($uri, "\0") || str_contains(strtolower($uri), '%00')) {
        log_security_event(null, 'waf_bad_url', substr($uri, 0, 120));
        http_response_code(400);
        exit('URL tidak valid.');
    }

    if (count($_GET) > 30 || count($_POST) > 50) {
        log_security_event(null, 'waf_param_flood', substr($uri, 0, 120));
        http_response_code(400);
        exit('Jumlah parameter tidak diizinkan.');
    }

    $probe = urldecode(urldecode($uri . ' ' . $query));

    $patterns = [
        '/\bunion\s+(all\s+)?select\b/i',
        '/\b(information_schema|into\s+outfile|load_file|sleep\s*\(\s*\d+\s*\)|benchmark\s*\(|extractvalue\s*\(|updatexml\s*\()\b/i',
        '/(\.\.\/|\.\.\\\\|\/etc\/passwd|boot\.ini|php:\/\/|phar:\/\/|expect:\/\/|data:\/\/|zip:\/\/|glob:\/\/)/i',
        '/<script\b|javascript:|vbscript:|onerror\s*=|onload\s*=|onmouseover\s*=/i',
        '/<\?php|<\?=|\b(base64_decode|eval\s*\(|system\s*\(|shell_exec\s*\(|passthru\s*\(|exec\s*\(|phpinfo\s*\(|proc_open\s*\(|popen\s*\(|assert\s*\()\b/i',
        '/\$\{jndi:|\{\{.*\}\}|\/bin\/(ba)?sh|cmd\.exe/i',
        '/(wp-login\.php|wp-admin|xmlrpc\.php|\.env|\.git\/config|c99\.php|r57\.php|alfa\.php|shell\.php|wso\.php)/i',
    ];

    foreach ($patterns as $rx) {
        if (preg_match($rx, $probe) || preg_match($rx, $ua) || ($ref !== '' && preg_match($rx, $ref))) {
            log_security_event(null, 'waf_blocked', substr($uri, 0, 180));
            waf_ban_ip($ip, 'RedTeam-WAF: ' . substr($uri, 0, 120), 24);
            http_response_code(403);
            exit('Permintaan ditolak oleh firewall keamanan.');
        }
    }

    foreach ($_COOKIE as $ck => $cv) {
        if (!is_string($cv)) {
            continue;
        }
        $cProbe = urldecode($cv);
        foreach ($patterns as $rx) {
            if (preg_match($rx, $cProbe)) {
                log_security_event(null, 'waf_cookie_blocked', substr((string)$ck, 0, 60));
                waf_ban_ip($ip, 'RedTeam-WAF Cookie: ' . substr((string)$ck, 0, 60), 24);
                http_response_code(403);
                exit('Cookie ditolak oleh firewall keamanan.');
            }
        }
    }

    if (!empty($_FILES)) {
        foreach ($_FILES as $f) {
            $fname = strtolower((string)($f['name'] ?? ''));
            if ($fname !== '' && preg_match('/(\x00|\.(php|phtml|phar|pht|shtml|cgi|pl|exe|sh|bat|js|html|svg)(\.|$))/i', $fname)) {
                log_security_event(null, 'waf_bad_upload_name', substr($fname, 0, 120));
                waf_ban_ip($ip, 'RedTeam-WAF Upload: ' . substr($fname, 0, 120), 24);
                http_response_code(403);
                exit('Nama file tidak diizinkan.');
            }
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_POST)) {
        $postPatterns = [
            '/<\?php|<\?=/i',
            '/\b(shell_exec|passthru|system|proc_open|popen|base64_decode|eval|assert|create_function)\s*\(/i',
            '/\bunion\s+(all\s+)?select\b/i',
            '/<script\b|onerror\s*=|onload\s*=/i',
            '/\$\{jndi:/i',
        ];
        foreach (waf_flatten_strings($_POST) as $val) {
            foreach ($postPatterns as $rx) {
                if (preg_match($rx, $val)) {
                    log_security_event(null, 'waf_post_blocked', substr($uri, 0, 120));
                    waf_ban_ip($ip, 'RedTeam-WAF POST: ' . substr($uri, 0, 120), 24);
                    http_response_code(403);
                    exit('Payload ditolak oleh firewall keamanan.');
                }
            }
        }
    }
}
