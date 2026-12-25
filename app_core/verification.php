<?php
declare(strict_types=1);

require_once __DIR__ . '/image_handler.php';

function ensure_verification_schema(): void {
    $stamp = sys_get_temp_dir() . '/vist_verify_v76.ok';
    if (is_file($stamp)) {
        return;
    }
    $pdo = db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS property_verifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            property_id INT NOT NULL UNIQUE,
            owner_id INT NOT NULL,
            challenge_code VARCHAR(20) NOT NULL,
            proof_path VARCHAR(255) DEFAULT NULL,
            proof_sha256 CHAR(64) DEFAULT NULL,
            gps_coords VARCHAR(64) DEFAULT NULL,
            maps_url VARCHAR(500) DEFAULT NULL,
            status ENUM("unverified","pending","verified","rejected") NOT NULL DEFAULT "unverified",
            admin_note VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_pv_status (status),
            INDEX idx_pv_sha (proof_sha256)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    @file_put_contents($stamp, '1');
}

function generate_challenge_code(): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = 'VIST-';
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < 4; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function get_or_create_property_verification(int $propertyId, int $ownerId): array {
    ensure_verification_schema();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM property_verifications WHERE property_id = ? LIMIT 1');
    $st->execute([$propertyId]);
    $row = $st->fetch();
    if ($row) {
        return $row;
    }
    $code = generate_challenge_code();
    $ins = $pdo->prepare(
        'INSERT INTO property_verifications (property_id, owner_id, challenge_code, status) VALUES (?, ?, ?, "unverified")'
    );
    $ins->execute([$propertyId, $ownerId, $code]);
    return [
        'property_id' => $propertyId,
        'owner_id' => $ownerId,
        'challenge_code' => $code,
        'proof_path' => null,
        'proof_sha256' => null,
        'gps_coords' => null,
        'maps_url' => null,
        'status' => 'unverified',
        'admin_note' => null,
    ];
}

function submit_property_verification(int $propertyId, int $ownerId, array $file, string $gpsCoords, string $mapsUrl): array {
    ensure_verification_schema();
    require_owned_property($propertyId, $ownerId);
    $record = get_or_create_property_verification($propertyId, $ownerId);

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Pilih atau ambil foto langsung dari kamera terlebih dahulu.'];
    }
    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Sumber unggahan tidak sah.'];
    }
    $cfg = app_config();
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > (int)($cfg['max_upload_bytes'] ?? 5242880)) {
        return ['ok' => false, 'error' => 'Ukuran foto maksimal 5 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpPath);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return ['ok' => false, 'error' => 'Format foto harus JPG, PNG, atau WebP.'];
    }
    if (!verify_image_magic_bytes($tmpPath, $mime)) {
        return ['ok' => false, 'error' => 'Berkas gambar tidak valid.'];
    }
    if (contains_polyglot_payload($tmpPath)) {
        return ['ok' => false, 'error' => 'Berkas ditolak oleh filter keamanan.'];
    }

    $raw = @file_get_contents($tmpPath);
    if (!is_string($raw) || $raw === '') {
        return ['ok' => false, 'error' => 'Gagal membaca berkas foto.'];
    }
    $sha256 = hash('sha256', $raw);
    $pdo = db();
    $dup = $pdo->prepare('SELECT property_id FROM property_verifications WHERE proof_sha256 = ? AND property_id <> ? LIMIT 1');
    $dup->execute([$sha256, $propertyId]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Foto bukti ini sudah pernah dipakai pada properti lain. Ambil foto baru langsung di lokasi.'];
    }

    $srcImg = @imagecreatefromstring($raw);
    if (!$srcImg) {
        return ['ok' => false, 'error' => 'Gambar tidak dapat diproses. Ambil ulang foto dari kamera.'];
    }
    $w = imagesx($srcImg);
    $h = imagesy($srcImg);
    if ($w < 200 || $h < 200) {
        imagedestroy($srcImg);
        return ['ok' => false, 'error' => 'Resolusi foto terlalu kecil. Pastikan kode dan properti terlihat jelas.'];
    }

    $maxDim = 1200;
    if ($w > $maxDim || $h > $maxDim) {
        $ratio = min($maxDim / $w, $maxDim / $h);
        $nw = max(1, (int)round($w * $ratio));
        $nh = max(1, (int)round($h * $ratio));
        $dstImg = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($srcImg);
        $srcImg = $dstImg;
    }

    $pubRoot = dirname(__DIR__) . '/public_html';
    $dir = $pubRoot . '/uploads/verifikasi';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fname = 'vp_' . $propertyId . '_' . bin2hex(random_bytes(8)) . '.webp';
    $fullPath = $dir . '/' . $fname;
    $relPath = 'uploads/verifikasi/' . $fname;

    $saved = function_exists('imagewebp') ? @imagewebp($srcImg, $fullPath, 80) : false;
    imagedestroy($srcImg);
    if (!$saved || !is_file($fullPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan foto verifikasi.'];
    }

    if (!empty($record['proof_path'])) {
        $oldFull = $pubRoot . '/' . ltrim((string)$record['proof_path'], '/');
        if (is_file($oldFull)) {
            @unlink($oldFull);
        }
    }

    $cleanGps = '';
    if (preg_match('/^\s*(-?\d{1,2}\.\d{3,8})\s*,\s*(-?\d{1,3}\.\d{3,8})\s*$/', $gpsCoords, $gm)) {
        $cleanGps = $gm[1] . ',' . $gm[2];
    }
    $cleanMaps = '';
    $mapsUrl = trim($mapsUrl);
    if ($mapsUrl !== '' && preg_match('#^https://(maps\.app\.goo\.gl/|www\.google\.com/maps|maps\.google\.com/|goo\.gl/maps/)#i', $mapsUrl)) {
        $cleanMaps = mb_substr($mapsUrl, 0, 500);
    }

    $upd = $pdo->prepare(
        'UPDATE property_verifications
         SET proof_path = ?, proof_sha256 = ?, gps_coords = ?, maps_url = ?, status = "pending", admin_note = NULL
         WHERE property_id = ? AND owner_id = ?'
    );
    $upd->execute([$relPath, $sha256, $cleanGps !== '' ? $cleanGps : null, $cleanMaps !== '' ? $cleanMaps : null, $propertyId, $ownerId]);
    log_security_event($ownerId, 'property_verify_submitted', 'prop=' . $propertyId . ' code=' . $record['challenge_code']);

    return ['ok' => true, 'code' => $record['challenge_code']];
}

function get_pending_verifications(): array {
    ensure_verification_schema();
    $pdo = db();
    $st = $pdo->query(
        'SELECT pv.*, p.title, p.city, p.province, p.slug, u.name AS owner_name, u.whatsapp
         FROM property_verifications pv
         JOIN properties p ON p.id = pv.property_id
         JOIN users u ON u.id = pv.owner_id
         WHERE pv.status = "pending"
         ORDER BY pv.updated_at ASC'
    );
    return $st ? $st->fetchAll() : [];
}

function admin_review_verification(int $propertyId, bool $approve, string $note = ''): array {
    ensure_verification_schema();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM property_verifications WHERE property_id = ? LIMIT 1');
    $st->execute([$propertyId]);
    $row = $st->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'Pengajuan verifikasi tidak ditemukan.'];
    }

    if (!empty($row['proof_path'])) {
        $full = dirname(__DIR__) . '/public_html/' . ltrim((string)$row['proof_path'], '/');
        if (is_file($full)) {
            @unlink($full);
        }
    }

    if ($approve) {
        $pdo->prepare('UPDATE properties SET is_verified = 1 WHERE id = ?')->execute([$propertyId]);
        $pdo->prepare('UPDATE property_verifications SET status = "verified", proof_path = NULL, admin_note = NULL WHERE property_id = ?')->execute([$propertyId]);
        return ['ok' => true, 'msg' => 'Properti disetujui terverifikasi. Foto bukti otomatis dihapus sesuai prinsip minimasi data.'];
    }

    $newCode = generate_challenge_code();
    $cleanNote = mb_substr(trim($note) !== '' ? trim($note) : 'Foto kode belum terlihat jelas. Silakan foto ulang dengan kode baru.', 0, 255);
    $pdo->prepare('UPDATE properties SET is_verified = 0 WHERE id = ?')->execute([$propertyId]);
    $pdo->prepare('UPDATE property_verifications SET status = "rejected", proof_path = NULL, challenge_code = ?, admin_note = ? WHERE property_id = ?')->execute([$newCode, $cleanNote, $propertyId]);
    return ['ok' => true, 'msg' => 'Pengajuan ditolak dan foto bukti dihapus. Pemilik mendapat kode tantangan baru.'];
}
