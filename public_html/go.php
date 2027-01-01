<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/editorial_commerce.php';
boot_security();

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
send_no_cache_headers();

$id = (int)($_GET['id'] ?? 0);
if ($id > 0 && !check_rate_limit('partner_go', client_ip() . '|' . $id, 15, 300)) {
    http_response_code(429);
    exit('Terlalu banyak permintaan. Silakan coba lagi sebentar.');
}
if ($id <= 0) {
    http_response_code(404);
    exit('Tautan partner tidak ditemukan.');
}

$pdo = db();
ensure_affiliates_table($pdo);
$stmt = $pdo->prepare('SELECT id, affiliate_url FROM affiliate_offers WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    http_response_code(404);
    exit('Tautan partner tidak ditemukan.');
}

$target = validate_affiliate_url((string)$row['affiliate_url']);
if ($target === null) {
    http_response_code(400);
    exit('Tautan partner tidak valid.');
}

$pdo->prepare('UPDATE affiliate_offers SET clicks_count = clicks_count + 1 WHERE id = ?')->execute([(int)$row['id']]);
ec_log_click_event($pdo, (int)$row['id'], $_GET);
header('Location: ' . $target, true, 302);
exit;
