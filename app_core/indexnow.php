<?php
declare(strict_types=1);

require_once __DIR__ . '/seo.php';

function ping_indexnow_urls(array $urls): void {
    $cfg = app_config();
    $key = trim((string)($cfg['indexnow_key'] ?? ''));
    if ($key === '' || empty($urls)) {
        return;
    }
    $base = seo_base_url();
    $host = (string)(parse_url($base, PHP_URL_HOST) ?? '');
    if ($host === '') {
        return;
    }

    $payload = json_encode([
        'host' => $host,
        'key' => $key,
        'keyLocation' => $base . '/indexnow-key.txt',
        'urlList' => array_values($urls),
    ], JSON_UNESCAPED_SLASHES);

    if ($payload === false) {
        return;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.indexnow.org/indexnow');
        if ($ch) {
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
            ]);
            if (function_exists('pq_curl_harden')) { pq_curl_harden($ch); }
            @curl_exec($ch);
            curl_close($ch);
        }
        return;
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=utf-8\r\n",
            'content' => $payload,
            'timeout' => 3,
        ],
    ]);
    @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
}
