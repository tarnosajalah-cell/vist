<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/security.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
require_once dirname(__DIR__) . '/app_core/analytics.php';
boot_security();

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

verify_csrf();

if (!check_rate_limit('track_wa', client_ip(), 30, 300)) {
    http_response_code(429);
    echo json_encode(['ok' => false]);
    exit;
}

$propId = (int)($_POST['property_id'] ?? 0);
$event = (string)($_POST['event'] ?? '');

if ($event === 'device_telemetry') {
    record_device_telemetry(db(), $_POST);
    echo json_encode(['ok' => true]);
    exit;
}

if ($propId <= 0 || $event !== 'wa_click') {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

$stmt = db()->prepare("UPDATE properties SET wa_clicks = wa_clicks + 1 WHERE id = ? AND status = 'published'");
$stmt->execute([$propId]);
record_property_daily_stat(db(), $propId, 'wa');

echo json_encode(['ok' => true]);
