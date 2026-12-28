<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/inquiries.php';

function verify_image_magic_bytes(string $path, string $mime): bool {
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return false;
    }
    $head = (string)fread($fh, 16);
    fclose($fh);
    if ($mime === 'image/jpeg') {
        return str_starts_with($head, "\xFF\xD8\xFF");
    }
    if ($mime === 'image/png') {
        return str_starts_with($head, "\x89PNG\r\n\x1A\n");
    }
    if ($mime === 'image/webp') {
        return strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP';
    }
    return false;
}

function contains_polyglot_payload(string $path): bool {
    $maxRead = (int)(app_config()['max_upload_bytes'] ?? 5242880);
    $raw = @file_get_contents($path, false, null, 0, $maxRead);
    if (!is_string($raw) || $raw === '') {
        return true;
    }
    $rx = '/(<\?php|<\?=|<\?\s|__HALT_COMPILER|<script\b|shell_exec\s*\(|eval\s*\(|assert\s*\(|system\s*\(|passthru\s*\(|proc_open\s*\(|popen\s*\(|base64_decode\s*\(|gzinflate\s*\(|str_rot13\s*\(|hex2bin\s*\(|call_user_func|create_function|move_uploaded_file|file_put_contents|php:\/\/input|phar:\/\/|\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\[|\$GLOBALS\[)/i';
    return (bool)preg_match($rx, $raw);
}

function handle_property_photo_upload(int $propertyId, int $ownerId, array $file): array {
    $ownedProp = require_owned_property($propertyId, $ownerId);

    $cfg = app_config();
    $pdo = db();
    ensure_property_plan_columns($pdo);

    $tier = normalize_plan_tier((string)($ownedProp['plan_tier'] ?? ''), (int)($ownedProp['is_featured'] ?? 0));
    $planLim = property_plan_limits($tier);
    $maxPerProp = (int)$planLim['max_photos'];
    $maxPerOwner = (int)($cfg['max_photos_per_owner'] ?? 30);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM property_photos WHERE property_id = ?');
    $stmt->execute([$propertyId]);
    if ((int)$stmt->fetchColumn() >= $maxPerProp) {
        return ['ok' => false, 'error' => 'Paket ' . $planLim['label'] . ' dibatasi maksimal ' . $maxPerProp . ' foto per properti. Tingkatkan paket untuk menambah kuota foto, atau hapus foto lama terlebih dahulu.'];
    }
    $ownStmt = $pdo->prepare('SELECT COUNT(*) FROM property_photos ph JOIN properties p ON p.id = ph.property_id WHERE p.owner_id = ?');
    $ownStmt->execute([$ownerId]);
    if ((int)$ownStmt->fetchColumn() >= $maxPerOwner) {
        return ['ok' => false, 'error' => 'Kuota total media akun Anda (' . $maxPerOwner . ' foto) sudah penuh. Hapus foto lama yang tidak diperlukan.'];
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Unggahan gagal atau berkas tidak ditemukan.'];
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Sumber upload tidak sah.'];
    }

    $maxBytes = (int)($cfg['max_upload_bytes'] ?? (3 * 1024 * 1024));
    $maxMbLabel = rtrim(rtrim(number_format($maxBytes / (1024 * 1024), 1, '.', ''), '0'), '.');
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => 'Ukuran file melebihi batas maksimal ' . $maxMbLabel . ' MB.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed, true) || !verify_image_magic_bytes($tmpPath, $mime)) {
        return ['ok' => false, 'error' => 'Format file harus JPG, PNG, atau WebP asli.'];
    }

    if (contains_polyglot_payload($tmpPath)) {
        log_security_event($ownerId, 'polyglot_upload_blocked', 'property_id=' . $propertyId);
        waf_ban_ip(client_ip(), 'Polyglot PHP shell upload attempt', 24);
        return ['ok' => false, 'error' => 'File ditolak oleh pemeriksaan keamanan.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        return ['ok' => false, 'error' => 'File gambar tidak valid.'];
    }

    $srcW = (int)$imgInfo[0];
    $srcH = (int)$imgInfo[1];
    if ($srcW < 320 || $srcH < 240) {
        return ['ok' => false, 'error' => 'Resolusi foto terlalu kecil (minimal 320 × 240 piksel) agar tampilan properti tetap tajam.'];
    }
    if ($srcW > 4500 || $srcH > 4500 || ($srcW * $srcH) > 20250000) {
        return ['ok' => false, 'error' => 'Dimensi gambar melebihi batas aman maksimal 4500 × 4500 piksel.'];
    }

    $srcImg = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmpPath),
        'image/png' => @imagecreatefrompng($tmpPath),
        'image/webp' => @imagecreatefromwebp($tmpPath),
        default => false,
    };

    if (!$srcImg) {
        return ['ok' => false, 'error' => 'Gagal memproses gambar.'];
    }

    $maxW = 1280;
    if ($srcW > $maxW) {
        $dstW = $maxW;
        $dstH = max(1, (int)round(($srcH / $srcW) * $maxW));
    } else {
        $dstW = $srcW;
        $dstH = $srcH;
    }

    $canvas = imagecreatetruecolor($dstW, $dstH);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagecopyresampled($canvas, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    imagedestroy($srcImg);

    $uploadDir = (string)$cfg['upload_dir'];
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = bin2hex(random_bytes(16)) . '.webp';
    $destPath = $uploadDir . '/' . $fileName;
    $saved = imagewebp($canvas, $destPath, 82);
    imagedestroy($canvas);

    if (!$saved || !is_file($destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan gambar terkompresi.'];
    }
    if (contains_polyglot_payload($destPath)) {
        @unlink($destPath);
        log_security_event($ownerId, 'post_reencode_shell_blocked', 'property_id=' . $propertyId);
        return ['ok' => false, 'error' => 'File ditolak oleh pemeriksaan keamanan akhir.'];
    }
    @chmod($destPath, 0644);

    $publicRelPath = 'uploads/properti/' . $fileName;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM property_photos WHERE property_id = ?');
    $stmt->execute([$propertyId]);
    $isCover = ((int)$stmt->fetchColumn() === 0) ? 1 : 0;

    $stmt = $pdo->prepare(
        'INSERT INTO property_photos (property_id, owner_id, file_path, is_cover) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$propertyId, $ownerId, $publicRelPath, $isCover]);
    log_security_event($ownerId, 'photo_upload', 'property_id=' . $propertyId);

    return [
        'ok' => true,
        'photo_id' => (int)$pdo->lastInsertId(),
        'file_path' => $publicRelPath,
    ];
}

function delete_owned_photo(int $photoId, int $ownerId): bool {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, file_path FROM property_photos WHERE id = ? AND owner_id = ? LIMIT 1');
    $stmt->execute([$photoId, $ownerId]);
    $photo = $stmt->fetch();
    if (!$photo) {
        return false;
    }

    $stmt = $pdo->prepare('DELETE FROM property_photos WHERE id = ? AND owner_id = ?');
    $stmt->execute([$photoId, $ownerId]);

    $baseDir = realpath((string)app_config()['upload_dir']);
    $targetFile = realpath(dirname(__DIR__) . '/public_html/' . ltrim((string)$photo['file_path'], '/'));
    if ($baseDir && $targetFile && str_starts_with($targetFile, rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) && str_ends_with(strtolower($targetFile), '.webp') && is_file($targetFile)) {
        @unlink($targetFile);
    }
    log_security_event($ownerId, 'photo_delete', 'photo_id=' . $photoId);
    return true;
}
