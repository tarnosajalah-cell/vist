<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/editorial_commerce.php';
boot_security();

header('X-Robots-Tag: noindex, nofollow');
send_no_cache_headers();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit;
}

if (!check_rate_limit('art_telemetry', client_ip(), 40, 300)) {
    http_response_code(429);
    exit;
}

$raw = file_get_contents('php://input');
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data)) {
    http_response_code(400);
    exit;
}

$slug = (string)($data['slug'] ?? '');
$readSec = (int)($data['read_seconds'] ?? 0);
$scrollPct = (int)($data['max_scroll_pct'] ?? 0);
$isReturning = !empty($data['is_returning']);
$source = (string)($data['source'] ?? '');

try {
    ec_record_article_telemetry(db(), $slug, $readSec, $scrollPct, $isReturning, $source);
} catch (Throwable $e) {
    // Non-blocking telemetry endpoint
}

http_response_code(204);
exit;
