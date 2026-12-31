<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/image_handler.php';
boot_security();

$user = require_auth();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    send_no_cache_headers();
verify_csrf();
if (!check_rate_limit('delete_photo', client_ip(), 30, 300)) {
    http_response_code(429);
    exit('Terlalu banyak permintaan.');
}
    $photoId = (int)($_POST['photo_id'] ?? 0);
    if ($photoId > 0) {
        delete_owned_photo($photoId, (int)$user['id']);
    }
}

header('Location: /dashboard');
exit;
