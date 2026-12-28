<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_inquiries_tables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS property_inquiries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            property_id INT NOT NULL,
            owner_id INT NOT NULL,
            thread_token VARCHAR(40) NOT NULL UNIQUE,
            guest_name VARCHAR(80) NOT NULL,
            guest_whatsapp VARCHAR(20) NOT NULL,
            checkin_date VARCHAR(20) NOT NULL DEFAULT '',
            stay_duration VARCHAR(40) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'new',
            unread_for_owner TINYINT(1) NOT NULL DEFAULT 1,
            ip_hash VARCHAR(64) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_inq_owner (owner_id, unread_for_owner, updated_at),
            INDEX idx_inq_prop (property_id, created_at),
            INDEX idx_inq_ip (ip_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS property_inquiry_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            inquiry_id INT NOT NULL,
            sender_role VARCHAR(16) NOT NULL,
            sender_name VARCHAR(80) NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_inq_msg (inquiry_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $ready = true;
}

function inquiry_ip_hash(): string {
    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $key = (string)(app_config()['app_key'] ?? 'vist');
    return hash_hmac('sha256', $ip, $key . ':inquiry');
}

function inquiry_allowed_durations(string $lang = 'id'): array {
    if ($lang === 'en') {
        return [
            '1-3 malam' => '1–3 nights',
            '1 minggu' => '1 week',
            '1 bulan' => '1 month',
            '3-6 bulan' => '3–6 months',
            '1 tahun+' => '1 year or longer',
            'tanya' => 'Just asking first',
        ];
    }
    return [
        '1-3 malam' => '1–3 malam',
        '1 minggu' => '1 minggu',
        '1 bulan' => '1 bulan',
        '3-6 bulan' => '3–6 bulan',
        '1 tahun+' => '1 tahun atau lebih',
        'tanya' => 'Baru tanya-tanya dulu',
    ];
}

function create_property_inquiry(PDO $pdo, array $prop, array $post): array {
    ensure_inquiries_tables($pdo);
    $ipHash = inquiry_ip_hash();

    $rateStmt = $pdo->prepare('SELECT COUNT(*) FROM property_inquiries WHERE ip_hash = ? AND created_at >= (NOW() - INTERVAL 15 MINUTE)');
    $rateStmt->execute([$ipHash]);
    if ((int)$rateStmt->fetchColumn() >= 5) {
        return ['ok' => false, 'error' => 'Terlalu banyak pesan dikirim dalam waktu singkat. Silakan tunggu beberapa menit.'];
    }

    $guestName = mb_substr(trim(strip_tags((string)($post['guest_name'] ?? ''))), 0, 80);
    $guestWa = sanitize_whatsapp((string)($post['guest_whatsapp'] ?? ''));
    $checkin = trim((string)($post['checkin_date'] ?? ''));
    if ($checkin !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkin)) {
        $checkin = '';
    }
    $duration = trim((string)($post['stay_duration'] ?? ''));
    $allowedDur = array_keys(inquiry_allowed_durations('id'));
    if (!in_array($duration, $allowedDur, true)) {
        $duration = 'tanya';
    }
    $body = mb_substr(trim(strip_tags((string)($post['inquiry_message'] ?? ''))), 0, 1000);

    if (mb_strlen($guestName) < 2) {
        return ['ok' => false, 'error' => 'Isi nama Anda minimal 2 karakter.'];
    }
    if (strlen($guestWa) < 9 || strlen($guestWa) > 16) {
        return ['ok' => false, 'error' => 'Masukkan nomor WhatsApp aktif yang valid (contoh: 0812xxxxxxxx).'];
    }
    if (mb_strlen($body) < 5) {
        return ['ok' => false, 'error' => 'Tulis pertanyaan atau pesan singkat Anda minimal 5 karakter.'];
    }

    $token = bin2hex(random_bytes(16));
    $propId = (int)$prop['id'];
    $ownerId = (int)$prop['owner_id'];

    $ins = $pdo->prepare(
        'INSERT INTO property_inquiries (property_id, owner_id, thread_token, guest_name, guest_whatsapp, checkin_date, stay_duration, status, unread_for_owner, ip_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $ins->execute([$propId, $ownerId, $token, $guestName, $guestWa, $checkin, $duration, 'new', $ipHash]);
    $inqId = (int)$pdo->lastInsertId();

    $insMsg = $pdo->prepare(
        'INSERT INTO property_inquiry_messages (inquiry_id, sender_role, sender_name, body) VALUES (?, ?, ?, ?)'
    );
    $insMsg->execute([$inqId, 'guest', $guestName, $body]);

    if (!isset($_SESSION['vist_inquiry_tokens']) || !is_array($_SESSION['vist_inquiry_tokens'])) {
        $_SESSION['vist_inquiry_tokens'] = [];
    }
    $_SESSION['vist_inquiry_tokens'][$propId] = $token;

    return ['ok' => true, 'inquiry_id' => $inqId, 'thread_token' => $token];
}

function get_inquiry_by_token(PDO $pdo, int $propertyId, string $token): ?array {
    ensure_inquiries_tables($pdo);
    $token = preg_replace('/[^a-f0-9]/', '', strtolower(trim($token)));
    if (strlen($token) < 16) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM property_inquiries WHERE property_id = ? AND thread_token = ? LIMIT 1');
    $stmt->execute([$propertyId, $token]);
    $inq = $stmt->fetch();
    if (!$inq) {
        return null;
    }
    $mStmt = $pdo->prepare('SELECT id, sender_role, sender_name, body, created_at FROM property_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC');
    $mStmt->execute([(int)$inq['id']]);
    $inq['messages'] = $mStmt->fetchAll();
    return $inq;
}

function add_guest_inquiry_reply(PDO $pdo, int $propertyId, string $token, string $rawBody): array {
    ensure_inquiries_tables($pdo);
    $inq = get_inquiry_by_token($pdo, $propertyId, $token);
    if (!$inq) {
        return ['ok' => false, 'error' => 'Ruang pesan pribadi tidak ditemukan.'];
    }
    if ((string)$inq['status'] === 'closed') {
        return ['ok' => false, 'error' => 'Percakapan ini telah ditutup oleh pemilik. Anda dapat mengirim pesan baru jika diperlukan.'];
    }
    $body = mb_substr(trim(strip_tags($rawBody)), 0, 1000);
    if (mb_strlen($body) < 2) {
        return ['ok' => false, 'error' => 'Tulis balasan Anda terlebih dahulu.'];
    }
    $rateStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM property_inquiry_messages WHERE inquiry_id = ? AND sender_role = 'guest' AND created_at >= (NOW() - INTERVAL 10 MINUTE)"
    );
    $rateStmt->execute([(int)$inq['id']]);
    if ((int)$rateStmt->fetchColumn() >= 8) {
        return ['ok' => false, 'error' => 'Mohon tunggu beberapa menit sebelum mengirim pesan tambahan.'];
    }

    $ins = $pdo->prepare('INSERT INTO property_inquiry_messages (inquiry_id, sender_role, sender_name, body) VALUES (?, ?, ?, ?)');
    $ins->execute([(int)$inq['id'], 'guest', (string)$inq['guest_name'], $body]);

    $upd = $pdo->prepare('UPDATE property_inquiries SET unread_for_owner = 1, updated_at = NOW() WHERE id = ?');
    $upd->execute([(int)$inq['id']]);

    return ['ok' => true];
}

function list_owner_inquiries(PDO $pdo, int $ownerId, int $limit = 40): array {
    ensure_inquiries_tables($pdo);
    $limit = max(1, min(100, $limit));
    $stmt = $pdo->prepare(
        "SELECT i.*, p.title AS property_title, p.slug AS property_slug, p.city AS property_city
         FROM property_inquiries i
         JOIN properties p ON p.id = i.property_id
         WHERE i.owner_id = ?
         ORDER BY i.unread_for_owner DESC, i.updated_at DESC
         LIMIT {$limit}"
    );
    $stmt->execute([$ownerId]);
    $rows = $stmt->fetchAll();
    if (empty($rows)) {
        return [];
    }
    $msgStmt = $pdo->prepare('SELECT id, sender_role, sender_name, body, created_at FROM property_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC');
    foreach ($rows as &$r) {
        $msgStmt->execute([(int)$r['id']]);
        $r['messages'] = $msgStmt->fetchAll();
    }
    unset($r);
    return $rows;
}

function owner_reply_inquiry(PDO $pdo, int $ownerId, string $ownerName, int $inquiryId, string $rawBody): array {
    ensure_inquiries_tables($pdo);
    $stmt = $pdo->prepare('SELECT * FROM property_inquiries WHERE id = ? AND owner_id = ? LIMIT 1');
    $stmt->execute([$inquiryId, $ownerId]);
    $inq = $stmt->fetch();
    if (!$inq) {
        return ['ok' => false, 'error' => 'Pesan tidak ditemukan atau bukan milik properti Anda.'];
    }
    $body = mb_substr(trim(strip_tags($rawBody)), 0, 1000);
    if (mb_strlen($body) < 2) {
        return ['ok' => false, 'error' => 'Tulis balasan Anda terlebih dahulu.'];
    }
    $ins = $pdo->prepare('INSERT INTO property_inquiry_messages (inquiry_id, sender_role, sender_name, body) VALUES (?, ?, ?, ?)');
    $ins->execute([$inquiryId, 'owner', mb_substr(trim($ownerName) ?: 'Pemilik Properti', 0, 80), $body]);

    $upd = $pdo->prepare("UPDATE property_inquiries SET status = 'replied', unread_for_owner = 0, updated_at = NOW() WHERE id = ? AND owner_id = ?");
    $upd->execute([$inquiryId, $ownerId]);

    return ['ok' => true];
}

function owner_update_inquiry_status(PDO $pdo, int $ownerId, int $inquiryId, string $newStatus): array {
    ensure_inquiries_tables($pdo);
    if (!in_array($newStatus, ['replied', 'closed', 'new'], true)) {
        return ['ok' => false, 'error' => 'Status pesan tidak valid.'];
    }
    $unread = $newStatus === 'new' ? 1 : 0;
    $upd = $pdo->prepare('UPDATE property_inquiries SET status = ?, unread_for_owner = ?, updated_at = NOW() WHERE id = ? AND owner_id = ?');
    $upd->execute([$newStatus, $unread, $inquiryId, $ownerId]);
    if ($upd->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Pesan tidak ditemukan atau tidak berubah.'];
    }
    return ['ok' => true];
}

function ensure_property_short_slug_column(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM properties LIKE 'short_slug'");
        if (!$chk || !$chk->fetch()) {
            $pdo->exec('ALTER TABLE properties ADD COLUMN short_slug VARCHAR(48) NULL DEFAULT NULL AFTER slug');
            $pdo->exec('ALTER TABLE properties ADD UNIQUE INDEX idx_properties_short_slug (short_slug)');
        }
    } catch (Throwable $e) {
    }
    $checked = true;
}

function sanitize_short_slug(string $raw): string {
    $s = strtolower(trim($raw));
    $s = preg_replace('/[^a-z0-9_\-]/', '', $s) ?? '';
    return mb_substr($s, 0, 40);
}

function is_reserved_short_slug(string $slug): bool {
    if ($slug === '' || str_starts_with($slug, 'v-ctrl-') || str_starts_with($slug, 'api_')) {
        return true;
    }
    $reserved = [
        'admin', 'panel-admin', 'masuk', 'daftar', 'keluar', 'dashboard', '2fa',
        'properti', 'lokasi', 'kategori', 'partner', 'syarat-ketentuan',
        'kebijakan-privasi', 'disclaimer', 'laporkan', 'assets', 'uploads',
        'sitemap', 'robots', 'manifest', 'feed', 'index', 'go', 'track', 'api',
        'login', 'register', 'logout', 'wp-admin', 'wp-login', 'phpmyadmin',
    ];
    return in_array($slug, $reserved, true);
}

function validate_property_short_slug(PDO $pdo, string $raw, int $excludePropertyId = 0): array {
    ensure_property_short_slug_column($pdo);
    if (trim($raw) === '') {
        return ['ok' => true, 'slug' => null];
    }
    $slug = sanitize_short_slug($raw);
    if (!preg_match('/^[a-z0-9][a-z0-9_\-]{2,39}$/', $slug)) {
        return ['ok' => false, 'error' => 'Tautan singkat harus 3–40 karakter (huruf kecil, angka, garis bawah _, atau tanda hubung -). Contoh: kos_a'];
    }
    if (is_reserved_short_slug($slug)) {
        return ['ok' => false, 'error' => 'Nama tautan singkat tersebut digunakan oleh sistem. Silakan pilih nama lain, misalnya kos_melati.'];
    }
    $stmt = $pdo->prepare('SELECT id FROM properties WHERE short_slug = ? AND id <> ? LIMIT 1');
    $stmt->execute([$slug, $excludePropertyId]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Tautan singkat vist.my.id/' . $slug . ' sudah dipakai properti lain. Silakan pilih nama unik lain.'];
    }
    return ['ok' => true, 'slug' => $slug];
}

function ensure_property_plan_columns(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    ensure_property_short_slug_column($pdo);
    try {
        $c1 = $pdo->query("SHOW COLUMNS FROM properties LIKE 'plan_tier'");
        if (!$c1 || !$c1->fetch()) {
            $pdo->exec("ALTER TABLE properties ADD COLUMN plan_tier VARCHAR(16) NOT NULL DEFAULT 'free' AFTER is_featured");
        }
        $c2 = $pdo->query("SHOW COLUMNS FROM properties LIKE 'youtube_url'");
        if (!$c2 || !$c2->fetch()) {
            $pdo->exec('ALTER TABLE properties ADD COLUMN youtube_url VARCHAR(255) NULL DEFAULT NULL AFTER description');
        }
    } catch (Throwable $e) {
    }
    $checked = true;
}

function normalize_plan_tier(string $raw, int $isFeatured = 0): string {
    $t = strtolower(trim($raw));
    if (in_array($t, ['free', 'featured', 'pro'], true)) {
        return $t;
    }
    return $isFeatured === 1 ? 'featured' : 'free';
}

function property_plan_limits(string $tier): array {
    return match ($tier) {
        'pro' => [
            'tier' => 'pro',
            'label' => 'Pro Video',
            'label_en' => 'Pro Video',
            'price_text' => 'Rp75.000 / 30 hari',
            'max_photos' => 12,
            'allow_shortlink' => true,
            'allow_youtube' => true,
            'is_featured' => 1,
        ],
        'featured' => [
            'tier' => 'featured',
            'label' => 'Sorotan',
            'label_en' => 'Featured',
            'price_text' => 'Rp35.000 / 30 hari',
            'max_photos' => 8,
            'allow_shortlink' => true,
            'allow_youtube' => false,
            'is_featured' => 1,
        ],
        default => [
            'tier' => 'free',
            'label' => 'Gratis',
            'label_en' => 'Free',
            'price_text' => 'Rp0 / selamanya',
            'max_photos' => 4,
            'allow_shortlink' => true,
            'allow_youtube' => false,
            'is_featured' => 0,
        ],
    };
}

function extract_youtube_video_id(string $raw): ?string {
    $url = trim($raw);
    if ($url === '') {
        return null;
    }
    if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $url)) {
        return $url;
    }
    $parts = @parse_url($url);
    if (!is_array($parts)) {
        return null;
    }
    $host = strtolower((string)($parts['host'] ?? ''));
    $path = (string)($parts['path'] ?? '');
    $query = (string)($parts['query'] ?? '');
    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $seg = trim($path, '/');
        if (preg_match('/^([A-Za-z0-9_\-]{11})/', $seg, $m)) {
            return $m[1];
        }
        return null;
    }
    if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
        parse_str($query, $qs);
        if (!empty($qs['v']) && preg_match('/^[A-Za-z0-9_\-]{11}$/', (string)$qs['v'])) {
            return (string)$qs['v'];
        }
        if (preg_match('#^/(?:embed|shorts|live)/([A-Za-z0-9_\-]{11})#', $path, $m)) {
            return $m[1];
        }
    }
    return null;
}

function seed_verified_kost89_property(PDO $pdo): void {
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;
    try {
        require_once __DIR__ . '/cms.php';
        if (cms_get_setting($pdo, 'seed_kost89_bojong_gintung_v1', '') === '1') {
            return;
        }
        ensure_property_short_slug_column($pdo);
        ensure_property_plan_columns($pdo);

        $existsStmt = $pdo->prepare('SELECT id FROM properties WHERE slug = ? OR short_slug = ? LIMIT 1');
        $existsStmt->execute(['kost-89-bojong-gintung-tangerang', 'kost_89']);
        if ($existsStmt->fetchColumn()) {
            cms_set_setting($pdo, 'seed_kost89_bojong_gintung_v1', '1');
            return;
        }

        $ownerId = (int)$pdo->query("SELECT id FROM users ORDER BY CASE WHEN role = 'admin' THEN 0 ELSE 1 END, id ASC LIMIT 1")->fetchColumn();
        if ($ownerId <= 0) {
            return;
        }

        $ins = $pdo->prepare(
            'INSERT INTO properties (owner_id, category, title, slug, short_slug, province, city, city_slug, landmark, price_amount, price_unit, whatsapp, facilities, description, is_verified, status, plan_tier)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $ownerId,
            'kos',
            'Kost 89 Bojong Gintung',
            'kost-89-bojong-gintung-tangerang',
            'kost_89',
            'Banten',
            'Tangerang',
            'tangerang',
            'Jl. Bojong Gintung No.37, Medang, Pagedangan (Belakang Ruko Dormitorio, Dekat UMN & Pradita)',
            1000000,
            'bulan',
            '62811996776',
            'Kamar Mandi Dalam, Pilihan AC / Non-AC, WiFi, Kasur, Lemari, Meja, Kulkas Bersama, Parkir Motor Luas, Akses 24 Jam',
            'Kost 89 berlokasi strategis di Jl. Bojong Gintung No.37, Medang, Pagedangan, Kabupaten Tangerang (belakang Ruko Dormitorio Gading Serpong). Dekat dengan kampus UMN, Universitas Pradita, Pasar Modern Paramount, dan kawasan perkantoran BSD City. Tersedia pilihan kamar AC maupun non-AC dengan kamar mandi dalam, WiFi, kulkas bersama, serta area parkir motor yang luas di lingkungan yang tenang.',
            1,
            'published',
            'free',
        ]);
        cms_set_setting($pdo, 'seed_kost89_bojong_gintung_v1', '1');
    } catch (Throwable $e) {
    }
}

