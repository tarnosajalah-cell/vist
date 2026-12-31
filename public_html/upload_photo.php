<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/image_handler.php';
boot_security();
send_no_cache_headers();

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metode tidak diizinkan.']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Silakan masuk terlebih dahulu.']);
    exit;
}

verify_csrf();

if (!check_rate_limit('upload_photo', (string)$user['id'] . '|' . client_ip(), 20, 600)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Terlalu banyak unggahan. Coba beberapa menit lagi.']);
    exit;
}

$propertyId = (int)($_POST['property_id'] ?? 0);
if ($propertyId <= 0 || empty($_FILES['photo'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Data unggahan tidak lengkap.']);
    exit;
}

$result = handle_property_photo_upload($propertyId, (int)$user['id'], $_FILES['photo']);
if (!$result['ok']) {
    http_response_code(422);
}
echo json_encode($result);
