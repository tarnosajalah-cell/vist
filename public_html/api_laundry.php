<?php
declare(strict_types=1);

$ldCoreFile = dirname(__DIR__) . '/app_core/laundry_hub.php';
if (is_file($ldCoreFile)) {
    require_once $ldCoreFile;
} else {
    require_once __DIR__ . '/inc_laundry_hub.php';
}
boot_security();

$pdo = db();
ensure_laundry_tables($pdo);
$ip = client_ip();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$visitorHash = hash('sha256', $ip . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '') . '|vist_lnd');

function lnd_json(array $data, int $code = 200): void {
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

if ($method === 'GET') {
    $action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($_GET['action'] ?? '')))) ?? '';

    if ($action === 'slots') {
        $outlet = laundry_hub_find_outlet((string)($_GET['outlet'] ?? ''));
        if (!$outlet) {
            lnd_json(['ok' => false, 'error' => 'Outlet laundry tidak ditemukan.'], 404);
        }
        $todayStr = (new DateTimeImmutable('today', laundry_tz()))->format('Y-m-d');
        $validDate = laundry_valid_date((string)($_GET['date'] ?? $todayStr)) ?? $todayStr;
        lnd_json(['ok' => true, 'schedule' => laundry_get_schedule($pdo, $outlet, $validDate)]);
    }

    if ($action === 'lookup') {
        if (!check_rate_limit('lnd_lookup', $ip, 25, 300)) {
            lnd_json(['ok' => false, 'error' => 'Terlalu banyak pencarian. Tunggu beberapa menit.'], 429);
        }
        $found = laundry_lookup_order($pdo, (string)($_GET['code'] ?? ''), (string)($_GET['phone4'] ?? ''));
        if (!$found) {
            lnd_json(['ok' => false, 'error' => 'Pesanan laundry tidak ditemukan. Periksa kode & 4 digit terakhir WhatsApp.'], 404);
        }
        lnd_json(['ok' => true, 'order' => $found]);
    }

    if ($action === 'ics') {
        if (!check_rate_limit('lnd_ics', $ip, 25, 300)) {
            http_response_code(429);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Terlalu banyak permintaan kalender.');
        }
        $found = laundry_lookup_order($pdo, (string)($_GET['code'] ?? ''), (string)($_GET['phone4'] ?? ''));
        if (!$found) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Pesanan laundry tidak ditemukan.');
        }
        $safeFile = preg_replace('/[^A-Z0-9\-]/', '', $found['order_code']) ?: 'vist-laundry';
        header('Content-Type: text/calendar; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeFile . '.ics"');
        header('Cache-Control: no-store, private');
        echo laundry_build_ics($found);
        exit;
    }

    lnd_json(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

if ($method !== 'POST') {
    lnd_json(['ok' => false, 'error' => 'Metode HTTP tidak diizinkan.'], 405);
}

verify_csrf();

$rawBody = file_get_contents('php://input');
if (is_string($rawBody) && strlen($rawBody) > 8192) {
    lnd_json(['ok' => false, 'error' => 'Ukuran permintaan terlalu besar.'], 413);
}
$input = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : $_POST;
if (!is_array($input)) {
    lnd_json(['ok' => false, 'error' => 'Format JSON tidak valid.'], 400);
}

$action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($input['action'] ?? '')))) ?? '';

if ($action === 'book') {
    if (!check_rate_limit('lnd_book', $ip, 10, 600)) {
        lnd_json(['ok' => false, 'error' => 'Batas pemesanan sementara tercapai. Coba lagi beberapa menit lagi.'], 429);
    }
    $outlet = laundry_hub_find_outlet((string)($input['outlet_slug'] ?? ''));
    if (!$outlet) {
        lnd_json(['ok' => false, 'error' => 'Outlet laundry tidak ditemukan.'], 404);
    }
    $res = laundry_create_order($pdo, $outlet, $input, $visitorHash);
    $code = (int)($res['code'] ?? 200);
    unset($res['code']);
    lnd_json($res, $code);
}

if ($action === 'cancel') {
    if (!check_rate_limit('lnd_cancel', $ip, 10, 600)) {
        lnd_json(['ok' => false, 'error' => 'Terlalu banyak percobaan pembatalan.'], 429);
    }
    $res = laundry_cancel_order($pdo, (string)($input['order_code'] ?? ''), (string)($input['phone4'] ?? ''));
    $code = (int)($res['code'] ?? 200);
    unset($res['code']);
    lnd_json($res, $code);
}

if ($action === 'waitlist') {
    if (!check_rate_limit('lnd_waitlist', $ip, 12, 600)) {
        lnd_json(['ok' => false, 'error' => 'Batas antrean waitlist sementara tercapai.'], 429);
    }
    $outlet = laundry_hub_find_outlet((string)($input['outlet_slug'] ?? ''));
    if (!$outlet) {
        lnd_json(['ok' => false, 'error' => 'Outlet tidak ditemukan.'], 404);
    }
    $dateStr = laundry_valid_date((string)($input['pickup_date'] ?? ''));
    $courierNo = (int)($input['courier_no'] ?? 0);
    $pickupSlot = (int)($input['pickup_slot'] ?? -1);
    $name = trim(preg_replace('/\s+/', ' ', (string)($input['customer_name'] ?? '')) ?? '');
    $phone = preg_replace('/\D+/', '', (string)($input['customer_phone'] ?? '')) ?? '';
    if ($dateStr === null || $courierNo < 1 || $courierNo > (int)$outlet['couriers'] || !in_array($pickupSlot, laundry_hub_pickup_slots(), true)) {
        lnd_json(['ok' => false, 'error' => 'Slot antrean kurir tidak valid.'], 400);
    }
    if (mb_strlen($name) < 2 || strlen($phone) < 9) {
        lnd_json(['ok' => false, 'error' => 'Nama dan nomor WhatsApp wajib diisi.'], 400);
    }
    if (str_starts_with($phone, '0')) {
        $phone = '62' . substr($phone, 1);
    }
    $now = new DateTimeImmutable('now', laundry_tz());
    if ($dateStr === $now->format('Y-m-d') && $pickupSlot <= (int)$now->format('G')) {
        lnd_json(['ok' => false, 'error' => 'Jendela jemput sudah terlewat untuk daftar tunggu.'], 400);
    }
    $dup = $pdo->prepare(
        'SELECT id FROM laundry_waitlist WHERE outlet_slug = ? AND courier_no = ? AND pickup_date = ? AND pickup_slot = ? AND customer_phone = ? LIMIT 1'
    );
    $dup->execute([$outlet['slug'], $courierNo, $dateStr, $pickupSlot, substr($phone, 0, 20)]);
    if ($dup->fetch()) {
        lnd_json(['ok' => true, 'duplicate' => true, 'message' => 'Nomor Anda sudah terdaftar di daftar tunggu prioritas kurir ini.'], 200);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO laundry_waitlist (outlet_slug, courier_no, pickup_date, pickup_slot, customer_name, customer_phone)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$outlet['slug'], $courierNo, $dateStr, $pickupSlot, mb_substr($name, 0, 85), substr($phone, 0, 20)]);
    lnd_json(['ok' => true, 'message' => 'Anda masuk daftar tunggu prioritas kurir jemput.'], 201);
}

if ($action === 'review') {
    if (!check_rate_limit('lnd_review', $ip, 8, 600)) {
        lnd_json(['ok' => false, 'error' => 'Batas pengiriman ulasan sementara tercapai.'], 429);
    }
    $outlet = laundry_hub_find_outlet((string)($input['outlet_slug'] ?? ''));
    if (!$outlet) {
        lnd_json(['ok' => false, 'error' => 'Outlet tidak ditemukan.'], 404);
    }
    $author = trim(preg_replace('/\s+/', ' ', (string)($input['author_name'] ?? '')) ?? '');
    $rating = (int)($input['rating'] ?? 0);
    $body = trim(preg_replace('/\s+/', ' ', (string)($input['comment_body'] ?? '')) ?? '');
    if (mb_strlen($author) < 2 || mb_strlen($author) > 75) {
        lnd_json(['ok' => false, 'error' => 'Nama pengulas wajib diisi (2–75 karakter).'], 400);
    }
    if ($rating < 1 || $rating > 5) {
        lnd_json(['ok' => false, 'error' => 'Rating harus antara 1 hingga 5 bintang.'], 400);
    }
    if (mb_strlen($body) < 8 || mb_strlen($body) > 380) {
        lnd_json(['ok' => false, 'error' => 'Ulasan minimal 8 karakter dan maksimal 380 karakter.'], 400);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO laundry_reviews (outlet_slug, author_name, rating, comment_body, visitor_hash)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$outlet['slug'], $author, $rating, $body, $visitorHash]);
    lnd_json(['ok' => true, 'message' => 'Ulasan Anda berhasil diterbitkan.'], 201);
}

lnd_json(['ok' => false, 'error' => 'Aksi POST tidak dikenal.'], 400);
