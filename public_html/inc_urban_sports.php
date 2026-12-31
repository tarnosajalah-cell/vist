<?php
declare(strict_types=1);

$secPath = is_file(__DIR__ . '/security.php') ? __DIR__ . '/security.php' : dirname(__DIR__) . '/app_core/security.php';
require_once $secPath;

/**
 * VIST Urban Sports Arena & ISO Auto-Scheduled Anti-Conflict Booking Engine
 * Standards:
 * - ISO 8601 (YYYY-MM-DD, HH:00+07:00)
 * - ISO 4217 (IDR currency)
 * - ISO/IEC 27001 (ACID InnoDB row lock + UNIQUE slot constraint, CSRF, rate limit, XSS escaping)
 * - RFC 5545 (iCalendar .ics export)
 */

function urban_sports_catalog(?PDO $pdo = null): array {
    static $cache = null;
    if ($cache !== null && $pdo === null) {
        return $cache;
    }
    $items = [];
    try {
        $conn = $pdo ?? (function_exists('db') ? db() : null);
        if (!$conn instanceof PDO) {
            return [];
        }
        $st = $conn->query("SELECT p.id, p.slug, p.title, p.city, p.city_slug, p.province, p.landmark, p.price_amount, p.whatsapp, p.facilities, p.description, p.rooms_available, p.latitude, p.longitude, p.is_verified, p.is_featured,
            (SELECT ph.file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
            FROM properties p
            WHERE p.status = 'published' AND p.category = 'olahraga-urban'
            ORDER BY p.is_featured DESC, p.is_verified DESC, p.id DESC
            LIMIT 60");
        if ($st) {
            foreach ($st->fetchAll() as $row) {
                $hay = strtolower((string)$row['title'] . ' ' . (string)$row['facilities'] . ' ' . (string)$row['description']);
                $sport = 'padel';
                $labelId = 'Olahraga Urban';
                $labelEn = 'Urban Sports';
                if (str_contains($hay, 'padel') || str_contains($hay, 'pickle')) {
                    $sport = 'padel'; $labelId = 'Padel & Pickleball'; $labelEn = 'Padel & Pickleball';
                } elseif (str_contains($hay, 'soccer') || str_contains($hay, 'futsal')) {
                    $sport = 'minisoccer'; $labelId = 'Mini Soccer & Futsal'; $labelEn = 'Mini Soccer & Futsal';
                } elseif (str_contains($hay, 'climb') || str_contains($hay, 'boulder')) {
                    $sport = 'climbing'; $labelId = 'Wall Climbing'; $labelEn = 'Wall Climbing';
                } elseif (str_contains($hay, 'badminton') || str_contains($hay, 'bulutangkis')) {
                    $sport = 'badminton'; $labelId = 'Badminton'; $labelEn = 'Badminton';
                } elseif (str_contains($hay, 'skate') || str_contains($hay, 'bmx')) {
                    $sport = 'skate'; $labelId = 'Skate & BMX'; $labelEn = 'Skate & BMX';
                } elseif (str_contains($hay, 'cycl') || str_contains($hay, 'sepeda') || str_contains($hay, 'gym')) {
                    $sport = 'cycling'; $labelId = 'Cycling & Gym'; $labelEn = 'Cycling & Gym';
                } elseif (str_contains($hay, 'tenis') || str_contains($hay, 'tennis')) {
                    $sport = 'tennis'; $labelId = 'Tenis'; $labelEn = 'Tennis';
                } elseif (str_contains($hay, 'panah') || str_contains($hay, 'archery')) {
                    $sport = 'archery'; $labelId = 'Panahan'; $labelEn = 'Archery';
                }
                $facs = array_values(array_filter(array_map('trim', explode(',', (string)($row['facilities'] ?? '')))));
                if (empty($facs)) {
                    $facs = ['Booking Slot Online', 'Mitra Terverifikasi VIST'];
                }
                $courts = max(1, min(12, (int)($row['rooms_available'] ?? 2)));
                $cover = !empty($row['cover_photo']) ? (string)$row['cover_photo'] : '/assets/sport-padel-jakarta.webp';
                $items[] = [
                    'slug' => (string)$row['slug'],
                    'sport' => $sport,
                    'sport_label_id' => $labelId,
                    'sport_label_en' => $labelEn,
                    'name' => (string)$row['title'],
                    'city' => (string)$row['city'],
                    'city_slug' => (string)($row['city_slug'] ?: strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string)$row['city']))),
                    'address' => trim((string)$row['landmark'] . ', ' . (string)$row['city'] . ', ' . (string)$row['province'], ', '),
                    'courts' => $courts,
                    'court_prefix_id' => 'Lapangan',
                    'court_prefix_en' => 'Court',
                    'open_hour' => 6,
                    'close_hour' => 22,
                    'price_per_hour' => max(10000, (int)($row['price_amount'] ?? 150000)),
                    'equipment_fee' => 0,
                    'equipment_label_id' => 'Sewa Perlengkapan Opsional di Lokasi',
                    'equipment_label_en' => 'Optional On-Site Equipment Rental',
                    'max_players' => 8,
                    'spec_badge' => !empty($row['is_featured']) ? 'Mitra Sorotan VIST' : (!empty($row['is_verified']) ? 'Mitra Terverifikasi VIST' : 'Mitra Resmi VIST'),
                    'cover' => $cover,
                    'desc_id' => (string)$row['description'],
                    'desc_en' => (string)$row['description'],
                    'facilities_id' => array_slice($facs, 0, 6),
                    'facilities_en' => array_slice($facs, 0, 6),
                    'whatsapp' => (string)($row['whatsapp'] ?? ''),
                    'lat' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
                    'lng' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
                ];
            }
        }
    } catch (Throwable $e) {
        $items = [];
    }
    if ($pdo === null) {
        $cache = $items;
    }
    return $items;
}

function urban_sports_find_venue(string $slug): ?array {
    $clean = strtolower(trim($slug));
    foreach (urban_sports_catalog() as $v) {
        if ($v['slug'] === $clean) {
            return $v;
        }
    }
    return null;
}

function urban_sports_svg_icon(string $sport): string {
    $icons = [
        'padel' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="8.5" r="5.5"/><path d="M9.5 12.5 4 18l2 2 5.5-5.5"/><circle cx="12" cy="7.5" r=".6" fill="currentColor"/><circle cx="15" cy="7.5" r=".6" fill="currentColor"/><circle cx="13.5" cy="10" r=".6" fill="currentColor"/></svg>',
        'minisoccer' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="12 7.5 15.5 10.2 14.2 14.5 9.8 14.5 8.5 10.2"/><path d="M12 3v4.5M15.5 10.2 20.4 8.8M14.2 14.5 17.5 19.1M9.8 14.5 6.5 19.1M8.5 10.2 3.6 8.8"/></svg>',
        'climbing' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20 10.5 6l4.5 7 3-4.5L21 20H3z"/><circle cx="10.5" cy="4" r="1.2"/></svg>',
        'badminton' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4 9 10l5 5 6-6-5-5z"/><path d="M9 10 5 18l8-4"/><circle cx="6" cy="18" r="2"/></svg>',
        'skate' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="9" width="18" height="3.5" rx="1.75"/><circle cx="7.5" cy="15.5" r="1.75"/><circle cx="16.5" cy="15.5" r="1.75"/></svg>',
        'cycling' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="16" r="3.5"/><circle cx="18" cy="16" r="3.5"/><path d="M6 16 10.5 8h4l3.5 8M10.5 8l3 8h-5"/></svg>',
        'tennis' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/></svg>',
        'archery' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/></svg>',
    ];
    return $icons[$sport] ?? $icons['archery'];
}

function ensure_urban_sports_tables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_bookings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            booking_code VARCHAR(32) NOT NULL,
            group_code VARCHAR(32) NOT NULL,
            venue_slug VARCHAR(80) NOT NULL,
            court_no TINYINT UNSIGNED NOT NULL,
            booking_date DATE NOT NULL,
            start_hour TINYINT UNSIGNED NOT NULL,
            end_hour TINYINT UNSIGNED NOT NULL,
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            customer_phone_last4 CHAR(4) NOT NULL,
            player_count TINYINT UNSIGNED NOT NULL DEFAULT 2,
            with_equipment TINYINT(1) NOT NULL DEFAULT 0,
            open_play TINYINT(1) NOT NULL DEFAULT 0,
            open_play_note VARCHAR(160) NOT NULL DEFAULT '',
            skill_level VARCHAR(24) NOT NULL DEFAULT 'all',
            total_idr INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            cancelled_at DATETIME NULL,
            UNIQUE KEY uq_active_slot (venue_slug, court_no, booking_date, start_hour, status),
            KEY idx_group_code (group_code),
            KEY idx_venue_date (venue_slug, booking_date, status),
            KEY idx_code_phone (booking_code, customer_phone_last4)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_waitlist (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            venue_slug VARCHAR(80) NOT NULL,
            court_no TINYINT UNSIGNED NOT NULL,
            booking_date DATE NOT NULL,
            start_hour TINYINT UNSIGNED NOT NULL,
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_wait_slot (venue_slug, court_no, booking_date, start_hour)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            venue_slug VARCHAR(80) NOT NULL,
            author_name VARCHAR(80) NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            comment_body VARCHAR(400) NOT NULL,
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_rev_venue (venue_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ready = true;
}

function urban_sports_tz(): DateTimeZone {
    return new DateTimeZone('Asia/Jakarta');
}

function urban_sports_valid_date(string $dateStr): ?string {
    $dateStr = trim($dateStr);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, urban_sports_tz());
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    $today = new DateTimeImmutable('today', urban_sports_tz());
    $maxDate = $today->modify('+30 days');
    if ($dt < $today || $dt > $maxDate) {
        return null;
    }
    return $dateStr;
}

function urban_sports_generate_code(string $dateStr): string {
    $ymd = str_replace('-', '', $dateStr);
    $rand = strtoupper(bin2hex(random_bytes(3)));
    return 'VST-URB-' . $ymd . '-' . $rand;
}

function urban_sports_get_schedule(PDO $pdo, array $venue, string $dateStr): array {
    ensure_urban_sports_tables($pdo);
    $stmt = $pdo->prepare(
        "SELECT court_no, start_hour, group_code, customer_name, player_count, open_play, open_play_note, skill_level
         FROM urban_sports_bookings
         WHERE venue_slug = ? AND booking_date = ? AND status = 'confirmed'"
    );
    $stmt->execute([$venue['slug'], $dateStr]);
    $rows = $stmt->fetchAll();

    $bookedMap = [];
    $openPlayList = [];
    $seenGroups = [];
    foreach ($rows as $r) {
        $c = (int)$r['court_no'];
        $h = (int)$r['start_hour'];
        $bookedMap[$c . ':' . $h] = [
            'open_play' => (int)$r['open_play'] === 1,
            'skill_level' => (string)$r['skill_level'],
            'player_count' => (int)$r['player_count'],
        ];
        if ((int)$r['open_play'] === 1) {
            $gk = (string)$r['group_code'];
            if (!isset($seenGroups[$gk])) {
                $seenGroups[$gk] = true;
                $firstName = explode(' ', trim((string)$r['customer_name']))[0] ?: 'Atlet VIST';
                $openPlayList[] = [
                    'court_no' => $c,
                    'start_hour' => $h,
                    'time_iso' => sprintf('%02d:00–%02d:00 WIB', $h, $h + 1),
                    'host_name' => $firstName,
                    'player_count' => (int)$r['player_count'],
                    'max_players' => (int)$venue['max_players'],
                    'skill_level' => (string)$r['skill_level'],
                    'note' => (string)$r['open_play_note'],
                ];
            }
        }
    }

    $now = new DateTimeImmutable('now', urban_sports_tz());
    $todayStr = $now->format('Y-m-d');
    $currentHour = (int)$now->format('G');

    $hours = [];
    for ($h = (int)$venue['open_hour']; $h < (int)$venue['close_hour']; $h++) {
        $hours[] = $h;
    }

    $courts = [];
    $availableCount = 0;
    $bookedCount = 0;
    for ($c = 1; $c <= (int)$venue['courts']; $c++) {
        $slots = [];
        foreach ($hours as $h) {
            $key = $c . ':' . $h;
            $isPassed = ($dateStr === $todayStr && $h <= $currentHour);
            if (isset($bookedMap[$key])) {
                $status = 'booked';
                $bookedCount++;
            } elseif ($isPassed) {
                $status = 'passed';
            } else {
                $status = 'available';
                $availableCount++;
            }
            $slots[] = [
                'hour' => $h,
                'label' => sprintf('%02d:00', $h),
                'status' => $status,
                'open_play' => isset($bookedMap[$key]) ? $bookedMap[$key]['open_play'] : false,
            ];
        }
        $courts[] = [
            'court_no' => $c,
            'slots' => $slots,
        ];
    }

    // Waitlist counts per slot
    $wStmt = $pdo->prepare(
        'SELECT court_no, start_hour, COUNT(*) AS cnt
         FROM urban_sports_waitlist
         WHERE venue_slug = ? AND booking_date = ?
         GROUP BY court_no, start_hour'
    );
    $wStmt->execute([$venue['slug'], $dateStr]);
    $waitMap = [];
    foreach ($wStmt->fetchAll() as $wr) {
        $waitMap[(int)$wr['court_no'] . ':' . (int)$wr['start_hour']] = (int)$wr['cnt'];
    }

    // Reviews & average rating
    $rStmt = $pdo->prepare(
        'SELECT id, author_name, rating, comment_body, created_at
         FROM urban_sports_reviews
         WHERE venue_slug = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 12'
    );
    $rStmt->execute([$venue['slug']]);
    $reviews = $rStmt->fetchAll();

    $avgStmt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_r FROM urban_sports_reviews WHERE venue_slug = ?');
    $avgStmt->execute([$venue['slug']]);
    $avgRow = $avgStmt->fetch() ?: ['cnt' => 0, 'avg_r' => 0];

    return [
        'venue_slug' => $venue['slug'],
        'date_iso' => $dateStr,
        'timezone' => 'Asia/Jakarta (UTC+07:00)',
        'hours' => $hours,
        'courts' => $courts,
        'summary' => [
            'available' => $availableCount,
            'booked' => $bookedCount,
            'total_courts' => (int)$venue['courts'],
        ],
        'waitlist_counts' => $waitMap,
        'open_play' => $openPlayList,
        'rating_count' => (int)$avgRow['cnt'],
        'rating_avg' => round((float)$avgRow['avg_r'], 1),
        'reviews' => array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'author_name' => (string)$r['author_name'],
                'rating' => (int)$r['rating'],
                'comment_body' => (string)$r['comment_body'],
                'created_at' => (string)$r['created_at'],
            ];
        }, $reviews),
    ];
}

function urban_sports_find_alternatives(PDO $pdo, array $venue, string $dateStr, int $duration, int $preferredHour): array {
    $sched = urban_sports_get_schedule($pdo, $venue, $dateStr);
    $alts = [];
    foreach ($sched['courts'] as $court) {
        $slots = $court['slots'];
        $n = count($slots);
        for ($i = 0; $i <= $n - $duration; $i++) {
            $ok = true;
            for ($k = 0; $k < $duration; $k++) {
                if ($slots[$i + $k]['status'] !== 'available') {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $h = (int)$slots[$i]['hour'];
                $alts[] = [
                    'court_no' => (int)$court['court_no'],
                    'start_hour' => $h,
                    'end_hour' => $h + $duration,
                    'distance' => abs($h - $preferredHour),
                    'label' => sprintf('Court %d · %02d:00–%02d:00 WIB', (int)$court['court_no'], $h, $h + $duration),
                ];
            }
        }
    }
    usort($alts, static fn(array $a, array $b): int => $a['distance'] <=> $b['distance']);
    return array_slice($alts, 0, 4);
}

function urban_sports_create_booking(PDO $pdo, array $venue, array $payload, string $visitorHash): array {
    ensure_urban_sports_tables($pdo);

    $dateStr = urban_sports_valid_date((string)($payload['booking_date'] ?? ''));
    if ($dateStr === null) {
        return ['ok' => false, 'code' => 400, 'error' => 'Tanggal booking tidak valid (maksimal 30 hari ke depan, format ISO YYYY-MM-DD).'];
    }

    $courtNo = (int)($payload['court_no'] ?? 0);
    if ($courtNo < 1 || $courtNo > (int)$venue['courts']) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nomor lapangan tidak valid.'];
    }

    $startHour = (int)($payload['start_hour'] ?? -1);
    $duration = max(1, min(3, (int)($payload['duration'] ?? 1)));
    $endHour = $startHour + $duration;
    if ($startHour < (int)$venue['open_hour'] || $endHour > (int)$venue['close_hour']) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jam sesi berada di luar jam operasional arena.'];
    }

    $now = new DateTimeImmutable('now', urban_sports_tz());
    if ($dateStr === $now->format('Y-m-d') && $startHour <= (int)$now->format('G')) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jam sesi sudah terlewat. Pilih jam berikutnya.'];
    }

    $name = trim(preg_replace('/\s+/', ' ', (string)($payload['customer_name'] ?? '')) ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 85) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nama pemesan wajib diisi (2–85 karakter).'];
    }

    $phoneDigits = preg_replace('/\D+/', '', (string)($payload['customer_phone'] ?? '')) ?? '';
    if (strlen($phoneDigits) < 9 || strlen($phoneDigits) > 16) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nomor WhatsApp tidak valid (9–16 digit).'];
    }
    if (str_starts_with($phoneDigits, '0')) {
        $phoneDigits = '62' . substr($phoneDigits, 1);
    }
    $phoneLast4 = substr($phoneDigits, -4);

    $playerCount = max(1, min((int)$venue['max_players'], (int)($payload['player_count'] ?? 2)));
    $withEquipment = !empty($payload['with_equipment']) ? 1 : 0;
    $openPlay = !empty($payload['open_play']) ? 1 : 0;
    $openPlayNote = mb_substr(trim((string)($payload['open_play_note'] ?? '')), 0, 150);
    $skillLevel = strtolower(trim((string)($payload['skill_level'] ?? 'all')));
    if (!in_array($skillLevel, ['all', 'beginner', 'intermediate', 'advanced'], true)) {
        $skillLevel = 'all';
    }

    $totalIdr = ((int)$venue['price_per_hour'] * $duration) + ($withEquipment ? (int)$venue['equipment_fee'] : 0);
    $bookingCode = urban_sports_generate_code($dateStr);

    // ACID Transaction + Row-Level FOR UPDATE lock to guarantee zero double-booking
    try {
        $pdo->beginTransaction();

        $hoursToBook = [];
        for ($h = $startHour; $h < $endHour; $h++) {
            $hoursToBook[] = $h;
        }
        $placeholders = implode(',', array_fill(0, count($hoursToBook), '?'));
        $checkSql = "SELECT start_hour FROM urban_sports_bookings
                     WHERE venue_slug = ? AND court_no = ? AND booking_date = ? AND status = 'confirmed'
                       AND start_hour IN ($placeholders)
                     FOR UPDATE";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->execute(array_merge([$venue['slug'], $courtNo, $dateStr], $hoursToBook));
        $conflicts = $checkStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($conflicts)) {
            $pdo->rollBack();
            $alts = urban_sports_find_alternatives($pdo, $venue, $dateStr, $duration, $startHour);
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jam tersebut baru saja dipesan pengguna lain. Silakan pilih jadwal alternatif yang tersedia di bawah ini.',
                'alternatives' => $alts,
            ];
        }

        $insStmt = $pdo->prepare(
            "INSERT INTO urban_sports_bookings
             (booking_code, group_code, venue_slug, court_no, booking_date, start_hour, end_hour,
              customer_name, customer_phone, customer_phone_last4, player_count, with_equipment,
              open_play, open_play_note, skill_level, total_idr, status, visitor_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', ?)"
        );

        foreach ($hoursToBook as $idx => $h) {
            $slotCode = $idx === 0 ? $bookingCode : ($bookingCode . '-H' . ($idx + 1));
            $insStmt->execute([
                $slotCode,
                $bookingCode,
                $venue['slug'],
                $courtNo,
                $dateStr,
                $h,
                $h + 1,
                $name,
                $phoneDigits,
                $phoneLast4,
                $playerCount,
                $withEquipment,
                $openPlay,
                $openPlayNote,
                $skillLevel,
                $idx === 0 ? $totalIdr : 0,
                $visitorHash,
            ]);
        }

        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $sqlState = (string)$ex->getCode();
        if ($sqlState === '23000') {
            $alts = urban_sports_find_alternatives($pdo, $venue, $dateStr, $duration, $startHour);
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jam tersebut baru saja terisi pemesanan lain. Silakan pilih jadwal alternatif yang masih kosong.',
                'alternatives' => $alts,
            ];
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal menyimpan jadwal booking. Silakan coba lagi.'];
    }

    $splitPerPlayer = (int)ceil($totalIdr / max(1, $playerCount));
    $waText = rawurlencode(
        "Halo Admin VIST Olahraga Urban,\n" .
        "Konfirmasi Booking Auto-Terjadwal:\n" .
        "Kode: {$bookingCode}\n" .
        "Arena: {$venue['name']} ({$venue['city']})\n" .
        "Lapangan: #{$courtNo}\n" .
        "Tanggal: {$dateStr} ({$startHour}:00-" . sprintf('%02d:00', $endHour) . " WIB)\n" .
        "Pemesan: {$name} ({$playerCount} orang)\n" .
        "Total: Rp " . number_format($totalIdr, 0, ',', '.')
    );

    return [
        'ok' => true,
        'code' => 201,
        'booking' => [
            'booking_code' => $bookingCode,
            'venue_slug' => $venue['slug'],
            'venue_name' => $venue['name'],
            'city' => $venue['city'],
            'court_no' => $courtNo,
            'booking_date' => $dateStr,
            'start_hour' => $startHour,
            'end_hour' => $endHour,
            'time_iso' => sprintf('%sT%02d:00:00+07:00', $dateStr, $startHour),
            'customer_name' => $name,
            'phone_last4' => $phoneLast4,
            'player_count' => $playerCount,
            'with_equipment' => $withEquipment === 1,
            'open_play' => $openPlay === 1,
            'total_idr' => $totalIdr,
            'split_per_player_idr' => $splitPerPlayer,
            'ics_url' => '/api/urban-sports?action=ics&code=' . rawurlencode($bookingCode) . '&phone4=' . rawurlencode($phoneLast4),
            'wa_url' => 'https://wa.me/' . $venue['whatsapp'] . '?text=' . $waText,
        ],
    ];
}

function urban_sports_lookup_booking(PDO $pdo, string $code, string $phone4): ?array {
    ensure_urban_sports_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-URB-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT group_code, venue_slug, court_no, booking_date, MIN(start_hour) AS start_hour, MAX(end_hour) AS end_hour,
                MAX(customer_name) AS customer_name, MAX(player_count) AS player_count,
                MAX(with_equipment) AS with_equipment, MAX(open_play) AS open_play,
                SUM(total_idr) AS total_idr, MAX(status) AS status, MIN(created_at) AS created_at
         FROM urban_sports_bookings
         WHERE group_code = ? AND customer_phone_last4 = ?
         GROUP BY group_code, venue_slug, court_no, booking_date'
    );
    $stmt->execute([$code, $phone4]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $venue = urban_sports_find_venue((string)$row['venue_slug']);
    return [
        'booking_code' => (string)$row['group_code'],
        'venue_slug' => (string)$row['venue_slug'],
        'venue_name' => $venue ? (string)$venue['name'] : (string)$row['venue_slug'],
        'address' => $venue ? (string)$venue['address'] : '',
        'city' => $venue ? (string)$venue['city'] : '',
        'court_no' => (int)$row['court_no'],
        'booking_date' => (string)$row['booking_date'],
        'start_hour' => (int)$row['start_hour'],
        'end_hour' => (int)$row['end_hour'],
        'customer_name' => (string)$row['customer_name'],
        'player_count' => (int)$row['player_count'],
        'with_equipment' => (int)$row['with_equipment'] === 1,
        'open_play' => (int)$row['open_play'] === 1,
        'total_idr' => (int)$row['total_idr'],
        'status' => (string)$row['status'],
        'created_at' => (string)$row['created_at'],
        'ics_url' => '/api/urban-sports?action=ics&code=' . rawurlencode($code) . '&phone4=' . rawurlencode($phone4),
    ];
}

function urban_sports_cancel_booking(PDO $pdo, string $code, string $phone4): array {
    ensure_urban_sports_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-URB-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return ['ok' => false, 'code' => 404, 'error' => 'Kode booking atau 4 digit terakhir nomor HP tidak cocok.'];
    }
    try {
        $pdo->beginTransaction();
        $chk = $pdo->prepare(
            "SELECT booking_date, MIN(start_hour) AS start_hour, MAX(status) AS status
             FROM urban_sports_bookings
             WHERE group_code = ? AND customer_phone_last4 = ?
             GROUP BY booking_date
             FOR UPDATE"
        );
        $chk->execute([$code, $phone4]);
        $row = $chk->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 404, 'error' => 'Kode booking atau 4 digit terakhir nomor HP tidak cocok.'];
        }
        $now = new DateTimeImmutable('now', urban_sports_tz());
        $todayStr = $now->format('Y-m-d');
        if ((string)$row['booking_date'] < $todayStr || ((string)$row['booking_date'] === $todayStr && (int)$row['start_hour'] <= (int)$now->format('G'))) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 409, 'error' => 'Sesi yang sudah dimulai atau lewat tidak dapat dibatalkan mandiri.'];
        }
        $stmt = $pdo->prepare('DELETE FROM urban_sports_bookings WHERE group_code = ? AND customer_phone_last4 = ?');
        $stmt->execute([$code, $phone4]);
        $deleted = $stmt->rowCount();
        $pdo->commit();
        if ($deleted < 1) {
            return ['ok' => false, 'code' => 404, 'error' => 'Booking sudah dibatalkan sebelumnya.'];
        }
        return [
            'ok' => true,
            'code' => 200,
            'message' => 'Pemesanan berhasil dibatalkan. Jadwal lapangan kini terbuka kembali untuk pengguna lain.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal membatalkan booking. Silakan coba lagi.'];
    }
}

function urban_sports_build_ics(array $booking): string {
    $dateClean = str_replace('-', '', $booking['booking_date']);
    $dtStart = sprintf('%sT%02d0000', $dateClean, (int)$booking['start_hour']);
    $dtEnd = sprintf('%sT%02d0000', $dateClean, (int)$booking['end_hour']);
    $dtStamp = gmdate('Ymd\THis\Z');
    $uid = $booking['booking_code'] . '@vist.my.id';
    $summary = str_replace(["\r", "\n", ",", ";"], [' ', ' ', '\,', '\;'], 'VIST Olahraga Urban: ' . $booking['venue_name'] . ' (Court #' . $booking['court_no'] . ')');
    $loc = str_replace(["\r", "\n", ",", ";"], [' ', ' ', '\,', '\;'], $booking['address'] . ', ' . $booking['city']);
    $desc = str_replace(["\r", "\n"], [' ', '\n'], "Kode Booking: {$booking['booking_code']}\nPemesan: {$booking['customer_name']}\nPemain: {$booking['player_count']} orang\nTotal: IDR " . number_format((int)$booking['total_idr'], 0, ',', '.'));

    return "BEGIN:VCALENDAR\r\n"
        . "VERSION:2.0\r\n"
        . "PRODID:-//VIST Indonesia//Urban Sports Auto-Scheduler//ID\r\n"
        . "CALSCALE:GREGORIAN\r\n"
        . "METHOD:PUBLISH\r\n"
        . "BEGIN:VEVENT\r\n"
        . "UID:{$uid}\r\n"
        . "DTSTAMP:{$dtStamp}\r\n"
        . "DTSTART;TZID=Asia/Jakarta:{$dtStart}\r\n"
        . "DTEND;TZID=Asia/Jakarta:{$dtEnd}\r\n"
        . "SUMMARY:{$summary}\r\n"
        . "LOCATION:{$loc}\r\n"
        . "DESCRIPTION:{$desc}\r\n"
        . "STATUS:CONFIRMED\r\n"
        . "END:VEVENT\r\n"
        . "END:VCALENDAR\r\n";
}
