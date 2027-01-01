<?php
declare(strict_types=1);

require_once __DIR__ . '/../app_core/db.php';
require_once __DIR__ . '/../app_core/security.php';
require_once __DIR__ . '/../app_core/error_monitor.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit;
}

$origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
$referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
$host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'vist.my.id')));
$allowedHost = preg_replace('/:\d+$/', '', $host);

$originOk = false;
foreach ([$origin, $referer] as $hdr) {
    if ($hdr === '') {
        continue;
    }
    $parsedHost = strtolower((string)(parse_url($hdr, PHP_URL_HOST) ?? ''));
    if ($parsedHost !== '' && ($parsedHost === $allowedHost || $parsedHost === 'vist.my.id' || $parsedHost === 'www.vist.my.id')) {
        $originOk = true;
        break;
    }
}
if (!$originOk) {
    http_response_code(403);
    exit;
}

if (!check_rate_limit('js_err_beacon', client_ip(), 25, 300)) {
    http_response_code(204);
    exit;
}

$raw = (string)file_get_contents('php://input', false, null, 0, 8192);
if ($raw === '') {
    http_response_code(204);
    exit;
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(204);
    exit;
}

$msg = trim((string)($payload['message'] ?? ''));
$file = trim((string)($payload['file'] ?? ''));
$line = max(0, (int)($payload['line'] ?? 0));
$trace = trim((string)($payload['stack'] ?? ''));
$pageUrl = trim((string)($payload['url'] ?? ''));
$level = strtolower(trim((string)($payload['level'] ?? 'error')));

if ($msg === '') {
    http_response_code(204);
    exit;
}

$noisePatterns = [
    'ResizeObserver loop',
    'Script error.',
    'chrome-extension://',
    'moz-extension://',
    'safari-extension://',
    'Non-Error promise rejection captured',
];
foreach ($noisePatterns as $np) {
    if (stripos($msg, $np) !== false || stripos($file, $np) !== false) {
        http_response_code(204);
        exit;
    }
}

vist_capture_error([
    'source' => 'js',
    'level' => ($level === 'unhandledrejection' ? 'unhandledrejection' : 'error'),
    'message' => $msg,
    'file' => $file,
    'line' => $line,
    'trace' => $trace,
    'url' => $pageUrl,
    'method' => 'CLIENT',
]);

http_response_code(204);
exit;
