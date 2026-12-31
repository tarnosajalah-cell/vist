<?php
declare(strict_types=1);

$secPath = is_file(__DIR__ . '/security.php') ? __DIR__ . '/security.php' : dirname(__DIR__) . '/app_core/security.php';
require_once $secPath;

/**
 * VIST Urban Laundry Hub & ISO Auto-Scheduled Pickup/Delivery Engine
 * Standards:
 * - ISO 8601 (YYYY-MM-DD, HH:00+07:00 pickup & auto-calculated delivery slots)
 * - ISO 3758 (Textile Care Labeling & 1-Machine-1-Customer hygiene protocol)
 * - ISO 4217 (IDR transparent pricing)
 * - ISO/IEC 27001 (ACID InnoDB FOR UPDATE + UNIQUE courier slot lock, CSRF, rate limit)
 * - RFC 5545 (iCalendar .ics export for pickup & delivery reminders)
 */

function laundry_hub_catalog(?PDO $pdo = null): array {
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
        $st = $conn->query("SELECT p.id, p.slug, p.title, p.city, p.city_slug, p.province, p.landmark, p.price_amount, p.whatsapp, p.facilities, p.description, p.rooms_available, p.is_verified, p.is_featured,
            (SELECT ph.file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
            FROM properties p
            WHERE p.status = 'published' AND p.category = 'laundry'
            ORDER BY p.is_featured DESC, p.is_verified DESC, p.id DESC
            LIMIT 60");
        if ($st) {
            foreach ($st->fetchAll() as $row) {
                $hay = strtolower((string)$row['title'] . ' ' . (string)$row['facilities'] . ' ' . (string)$row['description']);
                $cat = 'kiloan';
                $labelId = 'Kiloan & Express';
                $labelEn = 'Daily Kilo & Express';
                if (str_contains($hay, 'dry clean') || str_contains($hay, 'jas')) {
                    $cat = 'dryclean'; $labelId = 'Express & Dry Clean'; $labelEn = 'Express & Dry Clean';
                } elseif (str_contains($hay, 'sepatu') || str_contains($hay, 'sneaker') || str_contains($hay, 'tas')) {
                    $cat = 'shoes'; $labelId = 'Sepatu & Tas'; $labelEn = 'Shoes & Bags';
                } elseif (str_contains($hay, 'bedcover') || str_contains($hay, 'karpet') || str_contains($hay, 'gorden')) {
                    $cat = 'bedding'; $labelId = 'Bedcover & Karpet'; $labelEn = 'Bedding & Rugs';
                } elseif (str_contains($hay, 'villa') || str_contains($hay, 'linen') || str_contains($hay, 'hotel')) {
                    $cat = 'linen'; $labelId = 'Villa & Linen'; $labelEn = 'Villa & Linen';
                } elseif (str_contains($hay, 'bayi') || str_contains($hay, 'baby') || str_contains($hay, 'hipoalergenik')) {
                    $cat = 'baby'; $labelId = 'Baby & Sensitive'; $labelEn = 'Baby & Sensitive';
                }
                $facs = array_values(array_filter(array_map('trim', explode(',', (string)($row['facilities'] ?? '')))));
                if (empty($facs)) {
                    $facs = ['Antar-Jemput Terjadwal', 'Mitra Terverifikasi VIST'];
                }
                $couriers = max(1, min(8, (int)($row['rooms_available'] ?? 2)));
                $cover = !empty($row['cover_photo']) ? (string)$row['cover_photo'] : '/assets/laundry-dryclean-studio.webp';
                $items[] = [
                    'slug' => (string)$row['slug'],
                    'category' => $cat,
                    'cat_label_id' => $labelId,
                    'cat_label_en' => $labelEn,
                    'name' => (string)$row['title'],
                    'city' => (string)$row['city'],
                    'city_slug' => (string)($row['city_slug'] ?: strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string)$row['city']))),
                    'address' => trim((string)$row['landmark'] . ', ' . (string)$row['city'] . ', ' . (string)$row['province'], ', '),
                    'couriers' => $couriers,
                    'courier_prefix_id' => 'Kurir Armada',
                    'courier_prefix_en' => 'Courier Fleet',
                    'price_per_kg' => max(5000, (int)($row['price_amount'] ?? 10000)),
                    'pickup_fee' => 0,
                    'min_kg' => 3,
                    'spec_badge' => !empty($row['is_featured']) ? 'Mitra Sorotan VIST' : (!empty($row['is_verified']) ? 'Mitra Terverifikasi VIST' : 'Mitra Resmi VIST'),
                    'cover' => $cover,
                    'desc_id' => (string)$row['description'],
                    'desc_en' => (string)$row['description'],
                    'facilities_id' => array_slice($facs, 0, 6),
                    'facilities_en' => array_slice($facs, 0, 6),
                    'whatsapp' => (string)($row['whatsapp'] ?? ''),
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

function laundry_hub_find_outlet(string $slug): ?array {
    $clean = strtolower(trim($slug));
    foreach (laundry_hub_catalog() as $o) {
        if ($o['slug'] === $clean) {
            return $o;
        }
    }
    return null;
}

function laundry_hub_pickup_slots(): array {
    return [8, 10, 12, 14, 16, 18, 20];
}

function laundry_hub_service_tiers(): array {
    return [
        'reguler' => ['hours' => 48, 'multiplier' => 1.0, 'label_id' => 'Reguler (48 Jam)', 'label_en' => 'Regular (48 Hours)'],
        'kilat' => ['hours' => 24, 'multiplier' => 1.35, 'label_id' => 'Kilat (24 Jam)', 'label_en' => 'Fast Track (24 Hours)'],
        'express6' => ['hours' => 6, 'multiplier' => 1.75, 'label_id' => 'Express (6 Jam)', 'label_en' => 'Express (6 Hours)'],
        'dryclean' => ['hours' => 72, 'multiplier' => 1.6, 'label_id' => 'Dry Clean ISO 3758 (72 Jam)', 'label_en' => 'ISO 3758 Dry Clean (72 Hours)'],
    ];
}

function laundry_hub_svg_icon(string $cat): string {
    $icons = [
        'dryclean' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4a2 2 0 1 1 2 2c0 1-2 1.5-2 3l8 5.5a1.5 1.5 0 0 1-.85 2.75H4.85A1.5 1.5 0 0 1 4 14.5L12 9"/></svg>',
        'kiloan' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13.5" r="4.5"/><path d="M8 6.5h2M14 6.5h2"/></svg>',
        'shoes' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v-5l4-3 3 3h4a5 5 0 0 1 5 5v2H4v-2z"/><path d="M4 18h16"/></svg>',
        'bedding' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 18v-7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7"/><path d="M3 14h18M6 9V7a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>',
        'linen' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h12"/></svg>',
        'baby' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9 10h.01M15 10h.01M9.5 15a3.5 3.5 0 0 0 5 0"/></svg>',
    ];
    return $icons[$cat] ?? $icons['kiloan'];
}

function ensure_laundry_tables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS laundry_orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_code VARCHAR(32) NOT NULL,
            outlet_slug VARCHAR(80) NOT NULL,
            courier_no TINYINT UNSIGNED NOT NULL,
            pickup_date DATE NOT NULL,
            pickup_slot TINYINT UNSIGNED NOT NULL,
            delivery_date DATE NOT NULL,
            delivery_slot TINYINT UNSIGNED NOT NULL,
            service_tier VARCHAR(24) NOT NULL DEFAULT 'reguler',
            weight_kg DECIMAL(5,1) NOT NULL DEFAULT 3.0,
            fragrance VARCHAR(40) NOT NULL DEFAULT 'hypoallergenic',
            care_note VARCHAR(180) NOT NULL DEFAULT '',
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            customer_phone_last4 CHAR(4) NOT NULL,
            pickup_address VARCHAR(240) NOT NULL,
            total_idr INT UNSIGNED NOT NULL DEFAULT 0,
            stage ENUM('scheduled_pickup','courier_enroute','washing_iso','qc_steam','ready_delivery','cancelled') NOT NULL DEFAULT 'scheduled_pickup',
            status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_laundry_courier_slot (outlet_slug, courier_no, pickup_date, pickup_slot, status),
            KEY idx_lnd_outlet_date (outlet_slug, pickup_date, status),
            KEY idx_lnd_code_phone (order_code, customer_phone_last4)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS laundry_waitlist (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            outlet_slug VARCHAR(80) NOT NULL,
            courier_no TINYINT UNSIGNED NOT NULL,
            pickup_date DATE NOT NULL,
            pickup_slot TINYINT UNSIGNED NOT NULL,
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_lnd_wait (outlet_slug, courier_no, pickup_date, pickup_slot)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS laundry_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            outlet_slug VARCHAR(80) NOT NULL,
            author_name VARCHAR(80) NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            comment_body VARCHAR(400) NOT NULL,
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_lnd_rev (outlet_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ready = true;
}

function laundry_tz(): DateTimeZone {
    return new DateTimeZone('Asia/Jakarta');
}

function laundry_valid_date(string $dateStr): ?string {
    $dateStr = trim($dateStr);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, laundry_tz());
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    $today = new DateTimeImmutable('today', laundry_tz());
    $maxDate = $today->modify('+30 days');
    if ($dt < $today || $dt > $maxDate) {
        return null;
    }
    return $dateStr;
}

function laundry_calc_delivery(string $pickupDate, int $pickupSlot, string $tierKey): array {
    $tiers = laundry_hub_service_tiers();
    $hours = (int)($tiers[$tierKey]['hours'] ?? 48);
    $startDt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', sprintf('%s %02d:00', $pickupDate, $pickupSlot), laundry_tz());
    if (!$startDt) {
        return ['delivery_date' => $pickupDate, 'delivery_slot' => $pickupSlot];
    }
    $delDt = $startDt->modify('+' . $hours . ' hours');
    $h = (int)$delDt->format('G');
    // Snap to valid courier delivery window (08..20 even hours)
    if ($h < 8) {
        $h = 8;
    } elseif ($h > 20) {
        $delDt = $delDt->modify('+1 day');
        $h = 8;
    } elseif ($h % 2 !== 0) {
        $h = min(20, $h + 1);
    }
    return [
        'delivery_date' => $delDt->format('Y-m-d'),
        'delivery_slot' => $h,
    ];
}

function laundry_generate_code(string $dateStr): string {
    return 'VST-LND-' . str_replace('-', '', $dateStr) . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function laundry_get_schedule(PDO $pdo, array $outlet, string $dateStr): array {
    ensure_laundry_tables($pdo);
    $stmt = $pdo->prepare(
        "SELECT courier_no, pickup_slot, service_tier
         FROM laundry_orders
         WHERE outlet_slug = ? AND pickup_date = ? AND status = 'confirmed'"
    );
    $stmt->execute([$outlet['slug'], $dateStr]);
    $bookedMap = [];
    foreach ($stmt->fetchAll() as $r) {
        $bookedMap[(int)$r['courier_no'] . ':' . (int)$r['pickup_slot']] = (string)$r['service_tier'];
    }

    $wStmt = $pdo->prepare(
        'SELECT courier_no, pickup_slot, COUNT(*) AS cnt
         FROM laundry_waitlist
         WHERE outlet_slug = ? AND pickup_date = ?
         GROUP BY courier_no, pickup_slot'
    );
    $wStmt->execute([$outlet['slug'], $dateStr]);
    $waitMap = [];
    foreach ($wStmt->fetchAll() as $wr) {
        $waitMap[(int)$wr['courier_no'] . ':' . (int)$wr['pickup_slot']] = (int)$wr['cnt'];
    }

    $now = new DateTimeImmutable('now', laundry_tz());
    $todayStr = $now->format('Y-m-d');
    $currentHour = (int)$now->format('G');
    $slotHours = laundry_hub_pickup_slots();

    $couriers = [];
    $availCount = 0;
    $bookedCount = 0;
    for ($c = 1; $c <= (int)$outlet['couriers']; $c++) {
        $slots = [];
        foreach ($slotHours as $h) {
            $key = $c . ':' . $h;
            $isPassed = ($dateStr === $todayStr && $h <= $currentHour);
            if (isset($bookedMap[$key])) {
                $status = 'booked';
                $bookedCount++;
            } elseif ($isPassed) {
                $status = 'passed';
            } else {
                $status = 'available';
                $availCount++;
            }
            $slots[] = [
                'hour' => $h,
                'window' => sprintf('%02d:00–%02d:00', $h, $h + 2),
                'status' => $status,
            ];
        }
        $couriers[] = ['courier_no' => $c, 'slots' => $slots];
    }

    $rStmt = $pdo->prepare(
        'SELECT id, author_name, rating, comment_body, created_at
         FROM laundry_reviews
         WHERE outlet_slug = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 12'
    );
    $rStmt->execute([$outlet['slug']]);
    $reviews = $rStmt->fetchAll();

    $avgStmt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_r FROM laundry_reviews WHERE outlet_slug = ?');
    $avgStmt->execute([$outlet['slug']]);
    $avgRow = $avgStmt->fetch() ?: ['cnt' => 0, 'avg_r' => 0];

    return [
        'outlet_slug' => $outlet['slug'],
        'date_iso' => $dateStr,
        'timezone' => 'Asia/Jakarta (UTC+07:00)',
        'slot_hours' => $slotHours,
        'couriers' => $couriers,
        'summary' => [
            'available' => $availCount,
            'booked' => $bookedCount,
            'total_couriers' => (int)$outlet['couriers'],
        ],
        'waitlist_counts' => $waitMap,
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

function laundry_find_alternatives(PDO $pdo, array $outlet, string $dateStr, int $preferredSlot): array {
    $sched = laundry_get_schedule($pdo, $outlet, $dateStr);
    $alts = [];
    foreach ($sched['couriers'] as $c) {
        foreach ($c['slots'] as $s) {
            if ($s['status'] === 'available') {
                $alts[] = [
                    'courier_no' => (int)$c['courier_no'],
                    'pickup_slot' => (int)$s['hour'],
                    'distance' => abs((int)$s['hour'] - $preferredSlot),
                    'label' => sprintf('Kurir #%d · %02d:00–%02d:00 WIB', (int)$c['courier_no'], (int)$s['hour'], (int)$s['hour'] + 2),
                ];
            }
        }
    }
    usort($alts, static fn(array $a, array $b): int => $a['distance'] <=> $b['distance']);
    return array_slice($alts, 0, 4);
}

function laundry_create_order(PDO $pdo, array $outlet, array $payload, string $visitorHash): array {
    ensure_laundry_tables($pdo);

    $dateStr = laundry_valid_date((string)($payload['pickup_date'] ?? ''));
    if ($dateStr === null) {
        return ['ok' => false, 'code' => 400, 'error' => 'Tanggal jemput tidak valid (maksimal 30 hari ke depan, format ISO YYYY-MM-DD).'];
    }
    $courierNo = (int)($payload['courier_no'] ?? 0);
    if ($courierNo < 1 || $courierNo > (int)$outlet['couriers']) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nomor armada kurir tidak valid.'];
    }
    $pickupSlot = (int)($payload['pickup_slot'] ?? -1);
    if (!in_array($pickupSlot, laundry_hub_pickup_slots(), true)) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jendela jam jemput tidak valid.'];
    }
    $now = new DateTimeImmutable('now', laundry_tz());
    if ($dateStr === $now->format('Y-m-d') && $pickupSlot <= (int)$now->format('G')) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jendela jemput sudah terlewat. Pilih jam berikutnya.'];
    }

    $tiers = laundry_hub_service_tiers();
    $tierKey = strtolower(trim((string)($payload['service_tier'] ?? 'reguler')));
    if (!isset($tiers[$tierKey])) {
        $tierKey = 'reguler';
    }

    $minKg = max(1, (int)$outlet['min_kg']);
    $weight = max((float)$minKg, min(30.0, round((float)($payload['weight_kg'] ?? $minKg), 1)));

    $fragrance = strtolower(trim((string)($payload['fragrance'] ?? 'hypoallergenic')));
    if (!in_array($fragrance, ['hypoallergenic', 'fresh_linen', 'sakura_soft', 'eucalyptus'], true)) {
        $fragrance = 'hypoallergenic';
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

    $address = trim(preg_replace('/\s+/', ' ', (string)($payload['pickup_address'] ?? '')) ?? '');
    if (mb_strlen($address) < 8 || mb_strlen($address) > 230) {
        return ['ok' => false, 'code' => 400, 'error' => 'Alamat penjemputan wajib diisi lengkap (minimal 8 karakter).'];
    }

    $careNote = mb_substr(trim((string)($payload['care_note'] ?? '')), 0, 175);
    $delivery = laundry_calc_delivery($dateStr, $pickupSlot, $tierKey);
    $pickupFee = $weight >= $minKg ? (int)$outlet['pickup_fee'] : 10000;
    $totalIdr = (int)round($weight * (int)$outlet['price_per_kg'] * (float)$tiers[$tierKey]['multiplier']) + $pickupFee;
    $orderCode = laundry_generate_code($dateStr);

    try {
        $pdo->beginTransaction();

        $chk = $pdo->prepare(
            "SELECT id FROM laundry_orders
             WHERE outlet_slug = ? AND courier_no = ? AND pickup_date = ? AND pickup_slot = ? AND status = 'confirmed'
             FOR UPDATE"
        );
        $chk->execute([$outlet['slug'], $courierNo, $dateStr, $pickupSlot]);
        if ($chk->fetch()) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jadwal kurir tersebut baru saja terisi pelanggan lain. Silakan pilih jam penjemputan alternatif di bawah ini.',
                'alternatives' => laundry_find_alternatives($pdo, $outlet, $dateStr, $pickupSlot),
            ];
        }

        $ins = $pdo->prepare(
            "INSERT INTO laundry_orders
             (order_code, outlet_slug, courier_no, pickup_date, pickup_slot, delivery_date, delivery_slot,
              service_tier, weight_kg, fragrance, care_note, customer_name, customer_phone, customer_phone_last4,
              pickup_address, total_idr, stage, status, visitor_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'scheduled_pickup', 'confirmed', ?)"
        );
        $ins->execute([
            $orderCode,
            $outlet['slug'],
            $courierNo,
            $dateStr,
            $pickupSlot,
            $delivery['delivery_date'],
            $delivery['delivery_slot'],
            $tierKey,
            $weight,
            $fragrance,
            $careNote,
            $name,
            $phoneDigits,
            $phoneLast4,
            $address,
            $totalIdr,
            $visitorHash,
        ]);

        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string)$ex->getCode() === '23000') {
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jadwal kurir tersebut baru saja dipesan pelanggan lain. Silakan pilih jadwal alternatif yang tersedia.',
                'alternatives' => laundry_find_alternatives($pdo, $outlet, $dateStr, $pickupSlot),
            ];
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal menyimpan jadwal penjemputan laundry.'];
    }

    $waText = rawurlencode(
        "Halo Admin VIST Laundry,\n" .
        "Konfirmasi Jemput-Antar Terjadwal:\n" .
        "Kode: {$orderCode}\n" .
        "Outlet: {$outlet['name']} ({$outlet['city']})\n" .
        "Jemput: {$dateStr} ({$pickupSlot}:00-" . sprintf('%02d:00', $pickupSlot + 2) . " WIB) · Kurir #{$courierNo}\n" .
        "Estimasi Antar: {$delivery['delivery_date']} (" . sprintf('%02d:00-%02d:00', $delivery['delivery_slot'], $delivery['delivery_slot'] + 2) . " WIB)\n" .
        "Layanan: {$tiers[$tierKey]['label_id']} · {$weight} kg\n" .
        "Alamat: {$address}\n" .
        "Estimasi Total: Rp " . number_format($totalIdr, 0, ',', '.')
    );

    return [
        'ok' => true,
        'code' => 201,
        'order' => [
            'order_code' => $orderCode,
            'outlet_slug' => $outlet['slug'],
            'outlet_name' => $outlet['name'],
            'city' => $outlet['city'],
            'courier_no' => $courierNo,
            'pickup_date' => $dateStr,
            'pickup_slot' => $pickupSlot,
            'delivery_date' => $delivery['delivery_date'],
            'delivery_slot' => $delivery['delivery_slot'],
            'service_tier' => $tierKey,
            'service_label' => $tiers[$tierKey]['label_id'],
            'weight_kg' => $weight,
            'total_idr' => $totalIdr,
            'phone_last4' => $phoneLast4,
            'ics_url' => '/api/laundry?action=ics&code=' . rawurlencode($orderCode) . '&phone4=' . rawurlencode($phoneLast4),
            'wa_url' => 'https://wa.me/' . $outlet['whatsapp'] . '?text=' . $waText,
        ],
    ];
}

function laundry_lookup_order(PDO $pdo, string $code, string $phone4): ?array {
    ensure_laundry_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-LND-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT order_code, outlet_slug, courier_no, pickup_date, pickup_slot, delivery_date, delivery_slot,
                service_tier, weight_kg, fragrance, customer_name, pickup_address, total_idr, stage, status, created_at
         FROM laundry_orders
         WHERE order_code = ? AND customer_phone_last4 = ?
         LIMIT 1'
    );
    $stmt->execute([$code, $phone4]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $outlet = laundry_hub_find_outlet((string)$row['outlet_slug']);
    return [
        'order_code' => (string)$row['order_code'],
        'outlet_slug' => (string)$row['outlet_slug'],
        'outlet_name' => $outlet ? (string)$outlet['name'] : (string)$row['outlet_slug'],
        'city' => $outlet ? (string)$outlet['city'] : '',
        'courier_no' => (int)$row['courier_no'],
        'pickup_date' => (string)$row['pickup_date'],
        'pickup_slot' => (int)$row['pickup_slot'],
        'delivery_date' => (string)$row['delivery_date'],
        'delivery_slot' => (int)$row['delivery_slot'],
        'service_tier' => (string)$row['service_tier'],
        'weight_kg' => (float)$row['weight_kg'],
        'customer_name' => (string)$row['customer_name'],
        'pickup_address' => (string)$row['pickup_address'],
        'total_idr' => (int)$row['total_idr'],
        'stage' => (string)$row['stage'],
        'status' => (string)$row['status'],
        'ics_url' => '/api/laundry?action=ics&code=' . rawurlencode($code) . '&phone4=' . rawurlencode($phone4),
    ];
}

function laundry_cancel_order(PDO $pdo, string $code, string $phone4): array {
    ensure_laundry_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-LND-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return ['ok' => false, 'code' => 404, 'error' => 'Kode pesanan laundry atau 4 digit terakhir nomor HP tidak cocok.'];
    }
    try {
        $pdo->beginTransaction();
        $chk = $pdo->prepare(
            'SELECT id, stage, status FROM laundry_orders WHERE order_code = ? AND customer_phone_last4 = ? FOR UPDATE'
        );
        $chk->execute([$code, $phone4]);
        $row = $chk->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 404, 'error' => 'Kode pesanan laundry atau 4 digit terakhir nomor HP tidak cocok.'];
        }
        if ((string)$row['stage'] !== 'scheduled_pickup') {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 409, 'error' => 'Pesanan sudah diproses atau sedang dijemput kurir sehingga tidak dapat dibatalkan mandiri. Hubungi WhatsApp outlet.'];
        }
        $stmt = $pdo->prepare('DELETE FROM laundry_orders WHERE id = ?');
        $stmt->execute([(int)$row['id']]);
        $pdo->commit();
        return [
            'ok' => true,
            'code' => 200,
            'message' => 'Jadwal penjemputan berhasil dibatalkan. Slot kurir kini terbuka kembali.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal membatalkan pesanan laundry. Silakan coba lagi.'];
    }
}

function laundry_build_ics(array $order): string {
    $pDate = str_replace('-', '', $order['pickup_date']);
    $dDate = str_replace('-', '', $order['delivery_date']);
    $dtStamp = gmdate('Ymd\THis\Z');
    $pStart = sprintf('%sT%02d0000', $pDate, (int)$order['pickup_slot']);
    $pEnd = sprintf('%sT%02d0000', $pDate, (int)$order['pickup_slot'] + 2);
    $dStart = sprintf('%sT%02d0000', $dDate, (int)$order['delivery_slot']);
    $dEnd = sprintf('%sT%02d0000', $dDate, (int)$order['delivery_slot'] + 2);

    $clean = static fn(string $s): string => str_replace(["\r", "\n", ",", ";"], [' ', ' ', '\,', '\;'], $s);
    $loc = $clean($order['pickup_address'] . ', ' . $order['city']);

    return "BEGIN:VCALENDAR\r\n"
        . "VERSION:2.0\r\n"
        . "PRODID:-//VIST Indonesia//Laundry Auto-Scheduler//ID\r\n"
        . "CALSCALE:GREGORIAN\r\n"
        . "METHOD:PUBLISH\r\n"
        . "BEGIN:VEVENT\r\n"
        . "UID:{$order['order_code']}-PICKUP@vist.my.id\r\n"
        . "DTSTAMP:{$dtStamp}\r\n"
        . "DTSTART;TZID=Asia/Jakarta:{$pStart}\r\n"
        . "DTEND;TZID=Asia/Jakarta:{$pEnd}\r\n"
        . "SUMMARY:" . $clean("Jemput Laundry VIST: {$order['outlet_name']} (Kurir #{$order['courier_no']})") . "\r\n"
        . "LOCATION:{$loc}\r\n"
        . "DESCRIPTION:Kode {$order['order_code']} · {$order['weight_kg']} kg · Estimasi IDR " . number_format((int)$order['total_idr'], 0, ',', '.') . "\r\n"
        . "STATUS:CONFIRMED\r\n"
        . "END:VEVENT\r\n"
        . "BEGIN:VEVENT\r\n"
        . "UID:{$order['order_code']}-DELIVERY@vist.my.id\r\n"
        . "DTSTAMP:{$dtStamp}\r\n"
        . "DTSTART;TZID=Asia/Jakarta:{$dStart}\r\n"
        . "DTEND;TZID=Asia/Jakarta:{$dEnd}\r\n"
        . "SUMMARY:" . $clean("Pengantaran Laundry VIST: {$order['outlet_name']}") . "\r\n"
        . "LOCATION:{$loc}\r\n"
        . "DESCRIPTION:Pengantaran cucian selesai untuk kode {$order['order_code']}\r\n"
        . "STATUS:CONFIRMED\r\n"
        . "END:VEVENT\r\n"
        . "END:VCALENDAR\r\n";
}
