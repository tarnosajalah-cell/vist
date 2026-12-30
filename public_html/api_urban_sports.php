<?php
declare(strict_types=1);

$usCoreFile = dirname(__DIR__) . '/app_core/urban_sports.php';
if (is_file($usCoreFile)) {
    require_once $usCoreFile;
} else {
    require_once __DIR__ . '/inc_urban_sports.php';
}
boot_security();

$pdo = db();
ensure_urban_sports_tables($pdo);
$ip = client_ip();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$visitorHash = hash('sha256', $ip . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '') . '|vist_us');

function us_json(array $data, int $code = 200): void {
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
        $slug = (string)($_GET['venue'] ?? '');
        $venue = urban_sports_find_venue($slug);
        if (!$venue) {
            us_json(['ok' => false, 'error' => 'Wahana olahraga tidak ditemukan.'], 404);
        }
        $todayStr = (new DateTimeImmutable('today', urban_sports_tz()))->format('Y-m-d');
        $reqDate = trim((string)($_GET['date'] ?? $todayStr));
        $validDate = urban_sports_valid_date($reqDate) ?? $todayStr;
        $schedule = urban_sports_get_schedule($pdo, $venue, $validDate);
        us_json(['ok' => true, 'schedule' => $schedule]);
    }

    if ($action === 'lookup') {
        if (!check_rate_limit('us_lookup', $ip, 25, 300)) {
            us_json(['ok' => false, 'error' => 'Terlalu banyak pencarian. Tunggu beberapa menit.'], 429);
        }
        $code = (string)($_GET['code'] ?? '');
        $phone4 = (string)($_GET['phone4'] ?? '');
        $found = urban_sports_lookup_booking($pdo, $code, $phone4);
        if (!$found) {
            us_json(['ok' => false, 'error' => 'Booking tidak ditemukan. Pastikan kode dan 4 digit terakhir nomor HP sesuai.'], 404);
        }
        us_json(['ok' => true, 'booking' => $found]);
    }

    if ($action === 'ics') {
        if (!check_rate_limit('us_ics', $ip, 25, 300)) {
            http_response_code(429);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Terlalu banyak permintaan kalender.');
        }
        $code = (string)($_GET['code'] ?? '');
        $phone4 = (string)($_GET['phone4'] ?? '');
        $found = urban_sports_lookup_booking($pdo, $code, $phone4);
        if (!$found) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Booking tidak ditemukan.');
        }
        $ics = urban_sports_build_ics($found);
        $safeFile = preg_replace('/[^A-Z0-9\-]/', '', $found['booking_code']) ?: 'vist-booking';
        header('Content-Type: text/calendar; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeFile . '.ics"');
        header('Cache-Control: no-store, private');
        echo $ics;
        exit;
    }

    us_json(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

if ($method !== 'POST') {
    us_json(['ok' => false, 'error' => 'Metode HTTP tidak diizinkan.'], 405);
}

verify_csrf();

$rawBody = file_get_contents('php://input');
if (is_string($rawBody) && strlen($rawBody) > 8192) {
    us_json(['ok' => false, 'error' => 'Ukuran permintaan terlalu besar.'], 413);
}
$input = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : $_POST;
if (!is_array($input)) {
    us_json(['ok' => false, 'error' => 'Format JSON tidak valid.'], 400);
}

$action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($input['action'] ?? '')))) ?? '';

if ($action === 'book') {
    if (!check_rate_limit('us_book', $ip, 10, 600)) {
        us_json(['ok' => false, 'error' => 'Batas pemesanan sementara tercapai. Coba lagi beberapa menit lagi.'], 429);
    }
    $venue = urban_sports_find_venue((string)($input['venue_slug'] ?? ''));
    if (!$venue) {
        us_json(['ok' => false, 'error' => 'Wahana olahraga tidak ditemukan.'], 404);
    }
    $res = urban_sports_create_booking($pdo, $venue, $input, $visitorHash);
    $code = (int)($res['code'] ?? 200);
    unset($res['code']);
    us_json($res, $code);
}

if ($action === 'cancel') {
    if (!check_rate_limit('us_cancel', $ip, 10, 600)) {
        us_json(['ok' => false, 'error' => 'Terlalu banyak percobaan pembatalan.'], 429);
    }
    $res = urban_sports_cancel_booking($pdo, (string)($input['booking_code'] ?? ''), (string)($input['phone4'] ?? ''));
    $code = (int)($res['code'] ?? 200);
    unset($res['code']);
    us_json($res, $code);
}

if ($action === 'waitlist') {
    if (!check_rate_limit('us_waitlist', $ip, 12, 600)) {
        us_json(['ok' => false, 'error' => 'Batas antrean waitlist sementara tercapai.'], 429);
    }
    $venue = urban_sports_find_venue((string)($input['venue_slug'] ?? ''));
    if (!$venue) {
        us_json(['ok' => false, 'error' => 'Wahana tidak ditemukan.'], 404);
    }
    $dateStr = urban_sports_valid_date((string)($input['booking_date'] ?? ''));
    $courtNo = (int)($input['court_no'] ?? 0);
    $startHour = (int)($input['start_hour'] ?? -1);
    $name = trim(preg_replace('/\s+/', ' ', (string)($input['customer_name'] ?? '')) ?? '');
    $phone = preg_replace('/\D+/', '', (string)($input['customer_phone'] ?? '')) ?? '';
    if ($dateStr === null || $courtNo < 1 || $courtNo > (int)$venue['courts'] || $startHour < (int)$venue['open_hour'] || $startHour >= (int)$venue['close_hour']) {
        us_json(['ok' => false, 'error' => 'Slot waitlist tidak valid.'], 400);
    }
    if (mb_strlen($name) < 2 || strlen($phone) < 9) {
        us_json(['ok' => false, 'error' => 'Nama dan nomor WhatsApp wajib diisi untuk antrean waitlist.'], 400);
    }
    if (str_starts_with($phone, '0')) {
        $phone = '62' . substr($phone, 1);
    }
    $now = new DateTimeImmutable('now', urban_sports_tz());
    if ($dateStr === $now->format('Y-m-d') && $startHour <= (int)$now->format('G')) {
        us_json(['ok' => false, 'error' => 'Jam slot sudah terlewat untuk antrean waitlist.'], 400);
    }
    $dup = $pdo->prepare(
        'SELECT id FROM urban_sports_waitlist WHERE venue_slug = ? AND court_no = ? AND booking_date = ? AND start_hour = ? AND customer_phone = ? LIMIT 1'
    );
    $dup->execute([$venue['slug'], $courtNo, $dateStr, $startHour, substr($phone, 0, 20)]);
    if ($dup->fetch()) {
        us_json(['ok' => true, 'duplicate' => true, 'message' => 'Nomor Anda sudah terdaftar di daftar tunggu prioritas slot ini.'], 200);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO urban_sports_waitlist (venue_slug, court_no, booking_date, start_hour, customer_name, customer_phone)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$venue['slug'], $courtNo, $dateStr, $startHour, mb_substr($name, 0, 85), substr($phone, 0, 20)]);
    us_json(['ok' => true, 'message' => 'Anda masuk daftar tunggu prioritas. Jika slot dibatalkan, Anda akan diprioritaskan.'], 201);
}

if ($action === 'review') {
    if (!check_rate_limit('us_review', $ip, 8, 600)) {
        us_json(['ok' => false, 'error' => 'Batas pengiriman ulasan sementara tercapai.'], 429);
    }
    $venue = urban_sports_find_venue((string)($input['venue_slug'] ?? ''));
    if (!$venue) {
        us_json(['ok' => false, 'error' => 'Wahana tidak ditemukan.'], 404);
    }
    $author = trim(preg_replace('/\s+/', ' ', (string)($input['author_name'] ?? '')) ?? '');
    $rating = (int)($input['rating'] ?? 0);
    $body = trim(preg_replace('/\s+/', ' ', (string)($input['comment_body'] ?? '')) ?? '');
    if (mb_strlen($author) < 2 || mb_strlen($author) > 75) {
        us_json(['ok' => false, 'error' => 'Nama pengulas wajib diisi (2–75 karakter).'], 400);
    }
    if ($rating < 1 || $rating > 5) {
        us_json(['ok' => false, 'error' => 'Rating harus antara 1 hingga 5 bintang.'], 400);
    }
    if (mb_strlen($body) < 8 || mb_strlen($body) > 380) {
        us_json(['ok' => false, 'error' => 'Ulasan minimal 8 karakter dan maksimal 380 karakter.'], 400);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO urban_sports_reviews (venue_slug, author_name, rating, comment_body, visitor_hash)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$venue['slug'], $author, $rating, $body, $visitorHash]);
    us_json(['ok' => true, 'message' => 'Ulasan Anda berhasil diterbitkan.'], 201);
}

us_json(['ok' => false, 'error' => 'Aksi POST tidak dikenal.'], 400);
