<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_cms_table(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS cms_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            section_type ENUM('hero','destinasi','wastra','perlengkapan','pengumuman','legal') NOT NULL DEFAULT 'destinasi',
            slug VARCHAR(120) NOT NULL DEFAULT '',
            title VARCHAR(180) NOT NULL,
            subtitle VARCHAR(260) NOT NULL DEFAULT '',
            badge_text VARCHAR(80) NOT NULL DEFAULT '',
            body TEXT NOT NULL,
            image_path VARCHAR(255) NOT NULL DEFAULT '',
            image_alt VARCHAR(180) NOT NULL DEFAULT '',
            cta_label VARCHAR(80) NOT NULL DEFAULT '',
            cta_url VARCHAR(255) NOT NULL DEFAULT '',
            tab_scope ENUM('semua','kos','apartemen','homestay','penginapan') NOT NULL DEFAULT 'semua',
            sort_order INT NOT NULL DEFAULT 10,
            status ENUM('published','draft') NOT NULL DEFAULT 'published',
            version_no INT UNSIGNED NOT NULL DEFAULT 1,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_cms_lookup (section_type, status, tab_scope, sort_order),
            INDEX idx_cms_slug (section_type, slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS cms_audit_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            cms_item_id BIGINT UNSIGNED DEFAULT NULL,
            admin_id BIGINT UNSIGNED DEFAULT NULL,
            action_type ENUM('create','update','toggle','delete','export') NOT NULL,
            section_type VARCHAR(40) NOT NULL DEFAULT '',
            item_title VARCHAR(180) NOT NULL DEFAULT '',
            version_no INT UNSIGNED NOT NULL DEFAULT 1,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cms_audit_time (created_at),
            INDEX idx_cms_audit_item (cms_item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function cms_section_labels(): array {
    return [
        'hero' => 'Slide Beranda (Hero)',
        'destinasi' => 'Destinasi & Wisata',
        'wastra' => 'Oleh-oleh & Wastra',
        'perlengkapan' => 'Perlengkapan Hunian',
        'pengumuman' => 'Pengumuman Beranda',
        'legal' => 'Halaman Legal',
    ];
}

function cms_tab_scopes(): array {
    return [
        'semua' => 'Semua Tab',
        'kos' => 'Khusus Tab Kos',
        'apartemen' => 'Khusus Tab Apartemen',
        'homestay' => 'Khusus Tab Homestay',
        'penginapan' => 'Khusus Tab Penginapan',
    ];
}

function cms_legal_slugs(): array {
    return [
        'syarat-ketentuan' => 'Syarat & Ketentuan',
        'kebijakan-privasi' => 'Kebijakan Privasi',
        'disclaimer' => 'Disclaimer & Transaksi Aman',
    ];
}

function cms_validate_url(string $raw): string {
    $url = trim($raw);
    if ($url === '') {
        return '';
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return '';
    }
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
        return mb_substr($url, 0, 255);
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['https', 'http'], true)) {
        return '';
    }
    return mb_substr($url, 0, 255);
}

function cms_validate_image_path(string $raw): string {
    $path = trim($raw);
    if ($path === '') {
        return '';
    }
    if (preg_match('/[\x00-\x1F\x7F]|\.\./', $path)) {
        return '';
    }
    if (str_starts_with($path, '/assets/') || str_starts_with($path, '/uploads/cms/')) {
        if (preg_match('/\.(webp|jpg|jpeg|png)$/i', $path)) {
            return mb_substr($path, 0, 255);
        }
    }
    return '';
}

function cms_record_audit(PDO $pdo, ?int $itemId, int $adminId, string $action, string $section, string $title, int $versionNo = 1): void {
    try {
        ensure_cms_table($pdo);
        $stmt = $pdo->prepare(
            'INSERT INTO cms_audit_logs (cms_item_id, admin_id, action_type, section_type, item_title, version_no, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $itemId,
            $adminId > 0 ? $adminId : null,
            $action,
            substr($section, 0, 40),
            mb_substr($title, 0, 180),
            max(1, $versionNo),
            substr(client_ip(), 0, 45),
        ]);
    } catch (Throwable $e) {
    }
}

function cms_handle_image_upload(array $file): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Unggah foto gagal. Pastikan ukuran file maksimal 4 MB.'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 4 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran foto harus di bawah 4 MB.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'File unggahan tidak valid.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Format foto hanya mendukung JPG, PNG, atau WebP.'];
    }
    $info = @getimagesize($tmp);
    if (!is_array($info) || ($info[0] ?? 0) < 100 || ($info[1] ?? 0) < 100) {
        return ['ok' => false, 'error' => 'Resolusi foto minimal 100x100 piksel.'];
    }
    $dir = dirname(__DIR__) . '/public_html/uploads/cms';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => 'Folder penyimpanan foto belum dapat ditulis.'];
    }
    $token = bin2hex(random_bytes(10));
    if (extension_loaded('gd') && function_exists('imagewebp')) {
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png' => @imagecreatefrompng($tmp),
            'image/webp' => @imagecreatefromwebp($tmp),
            default => false,
        };
        if ($src !== false) {
            $w = imagesx($src);
            $h = imagesy($src);
            $maxW = 1440;
            if ($w > $maxW) {
                $newH = (int)round($h * ($maxW / $w));
                $dst = imagecreatetruecolor($maxW, $newH);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxW, $newH, $w, $h);
                imagedestroy($src);
                $src = $dst;
            }
            $name = 'cms_' . $token . '.webp';
            $target = $dir . '/' . $name;
            $saved = @imagewebp($src, $target, 84);
            imagedestroy($src);
            if ($saved) {
                return ['ok' => true, 'path' => '/uploads/cms/' . $name];
            }
        }
    }
    $ext = $allowed[$mime];
    $name = 'cms_' . $token . '.' . $ext;
    $target = $dir . '/' . $name;
    if (!@move_uploaded_file($tmp, $target)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file foto ke server.'];
    }
    return ['ok' => true, 'path' => '/uploads/cms/' . $name];
}

function cms_delete_uploaded_image(string $path): void {
    if (!str_starts_with($path, '/uploads/cms/')) {
        return;
    }
    $base = basename($path);
    if (!preg_match('/^cms_[a-f0-9]+\.(webp|jpg|jpeg|png)$/i', $base)) {
        return;
    }
    $full = dirname(__DIR__) . '/public_html/uploads/cms/' . $base;
    if (is_file($full)) {
        @unlink($full);
    }
}

function cms_list_items(PDO $pdo, string $section = '', string $status = '', string $q = ''): array {
    ensure_cms_table($pdo);
    $where = [];
    $params = [];
    $sections = array_keys(cms_section_labels());
    if ($section !== '' && in_array($section, $sections, true)) {
        $where[] = 'section_type = ?';
        $params[] = $section;
    }
    if (in_array($status, ['published', 'draft'], true)) {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $qClean = trim($q);
    if ($qClean !== '') {
        $where[] = '(title LIKE ? OR subtitle LIKE ? OR slug LIKE ?)';
        $like = '%' . $qClean . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql = 'SELECT * FROM cms_items';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY section_type ASC, sort_order ASC, id DESC LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function cms_get_item(PDO $pdo, int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    ensure_cms_table($pdo);
    $stmt = $pdo->prepare('SELECT * FROM cms_items WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function cms_save_item(PDO $pdo, array $post, int $adminId, ?array $file = null): array {
    ensure_cms_table($pdo);
    $errors = [];
    $id = (int)($post['cms_id'] ?? 0);
    $existing = $id > 0 ? cms_get_item($pdo, $id) : null;

    $sections = array_keys(cms_section_labels());
    $section = sanitize_url_slug((string)($post['section_type'] ?? 'destinasi'));
    if (!in_array($section, $sections, true)) {
        $errors['section_type'] = 'Pilih jenis konten yang valid.';
    }

    $title = mb_substr(trim(strip_tags((string)($post['title'] ?? ''))), 0, 180);
    if (mb_strlen($title) < 3) {
        $errors['title'] = 'Judul konten wajib diisi minimal 3 karakter.';
    }

    $subtitle = mb_substr(trim(strip_tags((string)($post['subtitle'] ?? ''))), 0, 260);
    $badgeText = mb_substr(trim(strip_tags((string)($post['badge_text'] ?? ''))), 0, 80);
    $body = mb_substr(trim((string)($post['body'] ?? '')), 0, 20000);
    $imageAlt = mb_substr(trim(strip_tags((string)($post['image_alt'] ?? ''))), 0, 180);
    $ctaLabel = mb_substr(trim(strip_tags((string)($post['cta_label'] ?? ''))), 0, 80);

    $rawUrl = trim((string)($post['cta_url'] ?? ''));
    $ctaUrl = cms_validate_url($rawUrl);
    if ($rawUrl !== '' && $ctaUrl === '') {
        $errors['cta_url'] = 'Tautan tombol harus berupa jalur situs (/...) atau URL https:// yang valid.';
    }

    $scopes = array_keys(cms_tab_scopes());
    $tabScope = sanitize_url_slug((string)($post['tab_scope'] ?? 'semua'));
    if (!in_array($tabScope, $scopes, true)) {
        $tabScope = 'semua';
    }

    $sortOrder = (int)($post['sort_order'] ?? 10);
    if ($sortOrder < 0) {
        $sortOrder = 0;
    } elseif ($sortOrder > 9999) {
        $sortOrder = 9999;
    }

    $status = (string)($post['status'] ?? 'published');
    if (!in_array($status, ['published', 'draft'], true)) {
        $status = 'published';
    }

    $rawSlug = sanitize_url_slug((string)($post['slug'] ?? ''));
    if ($section === 'legal') {
        if (!array_key_exists($rawSlug, cms_legal_slugs())) {
            $errors['slug'] = 'Untuk halaman legal, pilih salah satu slug: syarat-ketentuan, kebijakan-privasi, atau disclaimer.';
        }
        if (mb_strlen($body) < 30) {
            $errors['body'] = 'Isi dokumen legal minimal 30 karakter.';
        }
    } else {
        if ($rawSlug === '') {
            $rawSlug = make_slug($title);
        }
    }

    $manualImg = trim((string)($post['image_path'] ?? ''));
    $imagePath = $existing ? (string)$existing['image_path'] : '';
    if ($manualImg !== '') {
        $validatedManual = cms_validate_image_path($manualImg);
        if ($validatedManual === '') {
            $errors['image_path'] = 'Jalur foto harus diawali /assets/ atau /uploads/cms/ dengan format JPG, PNG, atau WebP.';
        } else {
            $imagePath = $validatedManual;
        }
    } elseif (!empty($post['remove_image']) && $existing) {
        $imagePath = '';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'error' => 'Periksa kembali kolom yang ditandai merah.'];
    }

    $uploadedPath = '';
    if (is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = cms_handle_image_upload($file);
        if (empty($up['ok'])) {
            return ['ok' => false, 'errors' => ['image_file' => (string)$up['error']], 'error' => (string)$up['error']];
        }
        $uploadedPath = (string)$up['path'];
        if ($uploadedPath !== '') {
            $imagePath = $uploadedPath;
        }
    }

    if ($imagePath !== '' && $imageAlt === '') {
        $imageAlt = $title;
    }

    if ($existing) {
        $oldImg = (string)$existing['image_path'];
        $nextVer = ((int)$existing['version_no']) + 1;
        $stmt = $pdo->prepare(
            'UPDATE cms_items
             SET section_type = ?, slug = ?, title = ?, subtitle = ?, badge_text = ?, body = ?, image_path = ?, image_alt = ?, cta_label = ?, cta_url = ?, tab_scope = ?, sort_order = ?, status = ?, version_no = ?, updated_by = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $section, $rawSlug, $title, $subtitle, $badgeText, $body, $imagePath, $imageAlt, $ctaLabel, $ctaUrl, $tabScope, $sortOrder, $status, $nextVer, $adminId, $id
        ]);
        if ($oldImg !== '' && $oldImg !== $imagePath) {
            cms_delete_uploaded_image($oldImg);
        }
        cms_record_audit($pdo, $id, $adminId, 'update', $section, $title, $nextVer);
        return ['ok' => true, 'id' => $id, 'msg' => 'Konten berhasil diperbarui (v' . $nextVer . ').'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO cms_items (section_type, slug, title, subtitle, badge_text, body, image_path, image_alt, cta_label, cta_url, tab_scope, sort_order, status, version_no, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $stmt->execute([
        $section, $rawSlug, $title, $subtitle, $badgeText, $body, $imagePath, $imageAlt, $ctaLabel, $ctaUrl, $tabScope, $sortOrder, $status, $adminId
    ]);
    $newId = (int)$pdo->lastInsertId();
    cms_record_audit($pdo, $newId, $adminId, 'create', $section, $title, 1);
    return ['ok' => true, 'id' => $newId, 'msg' => 'Konten baru berhasil ditambahkan.'];
}

function cms_toggle_status(PDO $pdo, int $id, int $adminId): bool {
    $row = cms_get_item($pdo, $id);
    if (!$row) {
        return false;
    }
    $nextStatus = ($row['status'] ?? 'draft') === 'published' ? 'draft' : 'published';
    $nextVer = ((int)($row['version_no'] ?? 1)) + 1;
    $stmt = $pdo->prepare('UPDATE cms_items SET status = ?, version_no = ?, updated_by = ? WHERE id = ?');
    $stmt->execute([$nextStatus, $nextVer, $adminId, $id]);
    cms_record_audit($pdo, $id, $adminId, 'toggle', (string)$row['section_type'], (string)$row['title'], $nextVer);
    return true;
}

function cms_delete_item(PDO $pdo, int $id, int $adminId): bool {
    $row = cms_get_item($pdo, $id);
    if (!$row) {
        return false;
    }
    $stmt = $pdo->prepare('DELETE FROM cms_items WHERE id = ?');
    $stmt->execute([$id]);
    if (!empty($row['image_path'])) {
        cms_delete_uploaded_image((string)$row['image_path']);
    }
    cms_record_audit($pdo, null, $adminId, 'delete', (string)$row['section_type'], (string)$row['title'], (int)($row['version_no'] ?? 1));
    return true;
}

function cms_recent_audit_logs(PDO $pdo, int $limit = 15): array {
    ensure_cms_table($pdo);
    $lim = max(1, min(50, $limit));
    $stmt = $pdo->query("SELECT * FROM cms_audit_logs ORDER BY id DESC LIMIT {$lim}");
    return $stmt->fetchAll();
}

function cms_get_published(PDO $pdo, string $section, string $activeCat = '', int $limit = 16): array {
    try {
        ensure_cms_table($pdo);
        $lim = max(1, min(50, $limit));
        $cat = sanitize_url_slug($activeCat);
        $allowedCats = ['kos', 'apartemen', 'homestay', 'penginapan'];
        if ($cat !== '' && in_array($cat, $allowedCats, true)) {
            if (in_array($section, ['hero', 'pengumuman'], true)) {
                $stmt = $pdo->prepare(
                    "SELECT * FROM cms_items WHERE section_type = ? AND status = 'published' AND (tab_scope = ? OR tab_scope = 'semua') ORDER BY sort_order ASC, id DESC LIMIT {$lim}"
                );
                $stmt->execute([$section, $cat]);
                return $stmt->fetchAll();
            }
            $stmt = $pdo->prepare(
                "SELECT * FROM cms_items WHERE section_type = ? AND status = 'published' AND tab_scope = ? ORDER BY sort_order ASC, id DESC LIMIT {$lim}"
            );
            $stmt->execute([$section, $cat]);
            return $stmt->fetchAll();
        }
        $stmt = $pdo->prepare(
            "SELECT * FROM cms_items WHERE section_type = ? AND status = 'published' AND tab_scope = 'semua' ORDER BY sort_order ASC, id DESC LIMIT {$lim}"
        );
        $stmt->execute([$section]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function cms_get_legal_doc(PDO $pdo, string $slug): ?array {
    try {
        ensure_cms_table($pdo);
        $stmt = $pdo->prepare(
            "SELECT * FROM cms_items WHERE section_type = 'legal' AND slug = ? AND status = 'published' ORDER BY sort_order ASC, id DESC LIMIT 1"
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    } catch (Throwable $e) {
        return null;
    }
}

function cms_render_safe_body(string $body): string {
    $lines = preg_split('/\r\n|\r|\n/', trim($body)) ?: [];
    $out = [];
    $inList = false;
    foreach ($lines as $line) {
        $t = trim($line);
        if ($t === '') {
            if ($inList) {
                $out[] = '</ul>';
                $inList = false;
            }
            continue;
        }
        if (str_starts_with($t, '## ')) {
            if ($inList) {
                $out[] = '</ul>';
                $inList = false;
            }
            $out[] = '<h2>' . e(trim(substr($t, 3))) . '</h2>';
            continue;
        }
        if (str_starts_with($t, '### ')) {
            if ($inList) {
                $out[] = '</ul>';
                $inList = false;
            }
            $out[] = '<h3>' . e(trim(substr($t, 4))) . '</h3>';
            continue;
        }
        if (str_starts_with($t, '- ') || str_starts_with($t, '* ')) {
            if (!$inList) {
                $out[] = '<ul>';
                $inList = true;
            }
            $out[] = '<li>' . e(trim(substr($t, 2))) . '</li>';
            continue;
        }
        if ($inList) {
            $out[] = '</ul>';
            $inList = false;
        }
        $out[] = '<p>' . e($t) . '</p>';
    }
    if ($inList) {
        $out[] = '</ul>';
    }
    return implode("\n", $out);
}
