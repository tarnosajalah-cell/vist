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
    cms_seed_seo_city_guides($pdo);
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
    $stmt = $pdo->prepare('SELECT * FROM cms_audit_logs ORDER BY id DESC LIMIT ?');
    $stmt->bindValue(1, $lim, PDO::PARAM_INT);
    $stmt->execute();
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
function cms_default_seeds(): array {
    $seeds = [
        [
            'section_type' => 'hero',
            'slug' => 'hero-beach',
            'title' => 'Temukan hunian nyaman di seluruh Indonesia.',
            'subtitle' => 'Jelajahi kos, homestay, apartemen, dan penginapan pilihan dekat kampus, bandara, kawasan bisnis, hingga destinasi wisata tanpa komisi perantara.',
            'badge_text' => 'Pantai & Vila Tropis',
            'body' => '',
            'image_path' => '/assets/hero-beach.webp',
            'image_alt' => 'Pantai dan Vila Tropis Indonesia - VIST Kunjungi Indonesiaku',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 1,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-bedroom',
            'title' => 'Istirahat nyaman di kamar pilihan.',
            'subtitle' => 'Kamar bersih bergaya modern, balkon tropis, dan fasilitas lengkap-hubungi pemilik langsung tanpa biaya perantara.',
            'badge_text' => 'Kamar Tidur Pilihan',
            'body' => '',
            'image_path' => '/assets/hero-bedroom.webp',
            'image_alt' => 'Kamar Tidur Penginapan & Homestay Modern Indonesia',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 2,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-indonesia',
            'title' => 'Menginap dekat ikon wisata Nusantara.',
            'subtitle' => 'Temukan homestay dan penginapan strategis dekat pantai, pegunungan, candi, hingga pusat kuliner di 38 provinsi.',
            'badge_text' => 'Destinasi Nusantara',
            'body' => '',
            'image_path' => '/assets/hero-indonesia.webp',
            'image_alt' => 'Panorama Destinasi Wisata Indonesia - Raja Ampat, Bali, Bromo',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 3,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'studio-vist',
            'title' => 'Hunian praktis dekat kampus & pusat bisnis.',
            'subtitle' => 'Pilihan kos eksklusif dan apartemen strategis dekat stasiun KRL/MRT, bandara, perkantoran, dan kampus favorit.',
            'badge_text' => 'Kos & Apartemen Kota',
            'body' => '',
            'image_path' => '/assets/studio-vist.webp',
            'image_alt' => 'Apartemen dan Kos Eksklusif Modern Perkotaan',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 4,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-ubud-villa',
            'title' => 'Bangun pagi di tepi sawah & kolam tropis.',
            'subtitle' => 'Koleksi vila privat bernuansa kayu jati dengan panorama hijau menenangkan, langsung terhubung ke pemilik.',
            'badge_text' => 'Vila & Kolam Infinity',
            'body' => '',
            'image_path' => '/assets/hero-ubud-villa.webp',
            'image_alt' => 'Vila Kolam Infinity Ubud Bali dan Panorama Sawah Terasering',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 5,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-homestay-terrace',
            'title' => 'Hangatnya homestay serasa di rumah sendiri.',
            'subtitle' => 'Teras sejuk penuh tanaman tropis, ruang bersih estetik, dan keramahan tuan rumah lokal di seluruh Nusantara.',
            'badge_text' => 'Homestay Keluarga',
            'body' => '',
            'image_path' => '/assets/hero-homestay-terrace.webp',
            'image_alt' => 'Teras Homestay Tropis Modern dan Nyaman untuk Keluarga',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 6,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-apartemen-skyline',
            'title' => 'Apartemen modern berpanorama langit kota.',
            'subtitle' => 'Unit siap huni dengan jendela panoramik, interior terang minimalis, dan akses cepat ke pusat bisnis.',
            'badge_text' => 'Apartemen Eksekutif',
            'body' => '',
            'image_path' => '/assets/hero-apartemen-skyline.webp',
            'image_alt' => 'Apartemen Modern Minimalis dengan Panorama Langit Kota',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 7,
        ],
        [
            'section_type' => 'hero',
            'slug' => 'hero-raja-ampat-resort',
            'title' => 'Menepi di atas laguna biru sejernih kristal.',
            'subtitle' => 'Penginapan tepi laut dan resor atas air terbaik di surga bahari timur hingga barat Indonesia.',
            'badge_text' => 'Resor Pulau & Laguna',
            'body' => '',
            'image_path' => '/assets/hero-raja-ampat-resort.webp',
            'image_alt' => 'Resor Eco Atas Air Laguna Biru Raja Ampat Indonesia',
            'cta_label' => '',
            'cta_url' => '',
            'tab_scope' => 'semua',
            'sort_order' => 8,
        ],
    ];

    $destFile = __DIR__ . '/destinations.php';
    if (is_file($destFile)) {
        require_once $destFile;
    }

    if (function_exists('nusantara_destinations')) {
        $ord = 1;
        foreach (nusantara_destinations() as $d) {
            $slug = sanitize_url_slug((string)($d['photo'] ?? $d['city_slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $seeds[] = [
                'section_type' => 'destinasi',
                'slug' => $slug,
                'title' => mb_substr((string)($d['name'] ?? ''), 0, 180),
                'subtitle' => mb_substr((string)($d['desc_id'] ?? ''), 0, 260),
                'badge_text' => mb_substr((string)($d['badge_id'] ?? ($d['province'] ?? '')), 0, 80),
                'body' => (string)($d['landmark'] ?? ''),
                'image_path' => '/assets/dest/' . $slug . '.webp',
                'image_alt' => mb_substr((string)($d['name'] ?? ''), 0, 180),
                'cta_label' => 'Lihat Hunian',
                'cta_url' => '/lokasi/' . sanitize_url_slug((string)($d['city_slug'] ?? '')),
                'tab_scope' => 'semua',
                'sort_order' => $ord++,
            ];
        }
    }

    if (function_exists('nusantara_souvenirs')) {
        $ord = 1;
        foreach (nusantara_souvenirs() as $sv) {
            $slug = sanitize_url_slug((string)($sv['photo'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $seeds[] = [
                'section_type' => 'wastra',
                'slug' => $slug,
                'title' => mb_substr((string)($sv['name'] ?? ''), 0, 180),
                'subtitle' => mb_substr((string)($sv['desc_id'] ?? ''), 0, 260),
                'badge_text' => mb_substr((string)($sv['tag_id'] ?? ''), 0, 80),
                'body' => (string)($sv['city'] ?? ''),
                'image_path' => '/assets/dest/' . $slug . '.webp',
                'image_alt' => mb_substr((string)($sv['name'] ?? ''), 0, 180),
                'cta_label' => '',
                'cta_url' => '',
                'tab_scope' => 'semua',
                'sort_order' => $ord++,
            ];
        }
    }

    if (function_exists('kos_apartemen_essentials')) {
        $ord = 1;
        foreach (kos_apartemen_essentials() as $le) {
            $slug = sanitize_url_slug((string)($le['photo'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $seeds[] = [
                'section_type' => 'perlengkapan',
                'slug' => $slug,
                'title' => mb_substr((string)($le['name_id'] ?? ''), 0, 180),
                'subtitle' => mb_substr((string)($le['desc_id'] ?? ''), 0, 260),
                'badge_text' => mb_substr((string)($le['tag_id'] ?? ''), 0, 80),
                'body' => '',
                'image_path' => '/assets/dest/' . $slug . '.webp',
                'image_alt' => mb_substr((string)($le['name_id'] ?? ''), 0, 180),
                'cta_label' => '',
                'cta_url' => '',
                'tab_scope' => 'kos',
                'sort_order' => $ord++,
            ];
        }
    }

    $seeds[] = [
        'section_type' => 'legal',
        'slug' => 'syarat-ketentuan',
        'title' => 'Syarat & Ketentuan Layanan',
        'subtitle' => 'Ketentuan penggunaan platform direktori hunian dan penginapan VIST (vist.my.id).',
        'badge_text' => 'Dokumen Resmi',
        'body' => "## 1. Kedudukan Platform & Ruang Lingkup\nVIST (vist.my.id) adalah platform direktori informasi dan papan iklan daring untuk kos, homestay, apartemen, dan penginapan di Indonesia. VIST bertindak sebagai penyedia ruang publikasi informasi dan bukan agen properti, broker, maupun pihak dalam perjanjian sewa-menyewa.\n\n## 2. Transaksi Langsung & Pembatasan Tanggung Jawab\nSeluruh komunikasi, survei lokasi, kesepakatan sewa, serta pembayaran dilakukan langsung antara calon penyewa dan pemilik/pengelola properti. VIST tidak menerima atau menampung dana sewa.\n\n## 3. Kewajiban Pemilik Properti\n- Memiliki hak hukum yang sah untuk menyewakan dan mempublikasikan properti.\n- Seluruh data, tarif, dan foto adalah benar dan tidak melanggar hak cipta pihak lain (UU Hak Cipta No. 28 Tahun 2014).\n- Tidak mengunggah konten penipuan atau yang melanggar UU ITE dan peraturan Republik Indonesia.\n\n## 4. Batas Usia, Keadaan Kahar & Hukum yang Berlaku\nPendaftaran akun pemilik diperuntukkan bagi individu berusia minimal 18 tahun atau badan usaha yang cakap hukum. Ketentuan ini tunduk pada hukum Republik Indonesia termasuk UU ITE (UU No. 11/2008 jo. UU No. 1/2024) dan PP No. 71 Tahun 2019 (PSE).",
        'image_path' => '',
        'image_alt' => '',
        'cta_label' => '',
        'cta_url' => '',
        'tab_scope' => 'semua',
        'sort_order' => 1,
    ];
    $seeds[] = [
        'section_type' => 'legal',
        'slug' => 'kebijakan-privasi',
        'title' => 'Kebijakan Privasi & Perlindungan Data Pribadi',
        'subtitle' => 'Pengelolaan data pribadi pengguna dan pemilik properti selaras dengan UU PDP No. 27 Tahun 2022.',
        'badge_text' => 'UU PDP 2022',
        'body' => "## 1. Komitmen Pelindungan Data Pribadi\nVIST (vist.my.id) mengelola data pribadi pengguna sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP) dan prinsip ISO/IEC 27701.\n\n## 2. Data yang Dikumpulkan & Minimisasi\n- Data Akun Pemilik: nama pengelola, email, nomor WhatsApp, dan kata sandi terenkripsi.\n- Tanpa Pengumpulan KTP/NIK: verifikasi properti tidak meminta KTP/NIK, dan foto bukti verifikasi lokasi dihapus otomatis setelah peninjauan.\n- Pengunjung umum tidak wajib mendaftar dan tidak dilacak cookie iklan pihak ketiga.\n\n## 3. Notifikasi Insiden & Hak Subjek Data\nApabila terjadi kegagalan pelindungan data pribadi yang berdampak pada akun pengguna, pengelola menyampaikan pemberitahuan tertulis paling lambat 3x24 jam (Pasal 46 UU PDP). Pemilik akun berhak mengakses, memperbarui, menarik persetujuan, atau meminta penghapusan akun melalui Dashboard maupun halaman /laporkan.",
        'image_path' => '',
        'image_alt' => '',
        'cta_label' => '',
        'cta_url' => '',
        'tab_scope' => 'semua',
        'sort_order' => 2,
    ];
    $seeds[] = [
        'section_type' => 'legal',
        'slug' => 'disclaimer',
        'title' => 'Disclaimer & Panduan Transaksi Aman',
        'subtitle' => 'Sangkalan tanggung jawab platform direktori serta panduan transaksi aman dan keterbukaan afiliasi.',
        'badge_text' => 'Safe Harbor',
        'body' => "## 1. Sangkalan Tanggung Jawab (Safe Harbor)\nSeluruh informasi hunian di vist.my.id diunggah langsung oleh pemilik atau pengelola properti. VIST tidak menjamin ketersediaan kamar secara real-time maupun kondisi fisik di lapangan.\n\n## 2. Panduan Transaksi Aman\n- Selalu survei lokasi langsung sebelum menyerahkan uang muka (DP) atau pembayaran sewa.\n- VIST tidak pernah meminta kode OTP, komisi, atau transfer dana ke rekening pribadi atas nama VIST.\n- Buat perjanjian sewa tertulis mengenai tarif, listrik/air, dan deposit.\n\n## 3. Keterbukaan Tautan Afiliasi Partner\nTautan berlabel Partner Perjalanan merupakan tautan afiliasi resmi. VIST dapat menerima komisi tanpa menambah biaya bagi pengguna. Seluruh transaksi, pembatalan, refund, dan layanan pelanggan pada situs partner tunduk pada kebijakan partner terkait.",
        'image_path' => '',
        'image_alt' => '',
        'cta_label' => '',
        'cta_url' => '',
        'tab_scope' => 'semua',
        'sort_order' => 3,
    ];

    return $seeds;
}

function cms_seed_defaults(PDO $pdo, bool $forceMissing = false): int {
    ensure_cms_table($pdo);
    if (!$forceMissing) {
        $existingCount = (int)$pdo->query('SELECT COUNT(*) FROM cms_items')->fetchColumn();
        if ($existingCount > 0) {
            return 0;
        }
    }
    $seeds = cms_default_seeds();
    $check = $pdo->prepare('SELECT id FROM cms_items WHERE section_type = ? AND slug = ? LIMIT 1');
    $ins = $pdo->prepare(
        'INSERT INTO cms_items (section_type, slug, title, subtitle, badge_text, body, image_path, image_alt, cta_label, cta_url, tab_scope, sort_order, status, version_no)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $added = 0;
    foreach ($seeds as $s) {
        $check->execute([$s['section_type'], $s['slug']]);
        if ($check->fetchColumn()) {
            continue;
        }
        $ins->execute([
            $s['section_type'],
            $s['slug'],
            $s['title'],
            $s['subtitle'],
            $s['badge_text'],
            $s['body'],
            $s['image_path'],
            $s['image_alt'],
            $s['cta_label'],
            $s['cta_url'],
            $s['tab_scope'],
            (int)$s['sort_order'],
            'published',
        ]);
        $added++;
    }
    return $added;
}

function cms_override_map(PDO $pdo, string $section): array {
    try {
        ensure_cms_table($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_items WHERE section_type = ? ORDER BY sort_order ASC, id DESC');
        $stmt->execute([$section]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $slug = (string)($row['slug'] ?? '');
            if ($slug !== '' && !isset($map[$slug])) {
                $map[$slug] = $row;
            }
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}


function ensure_site_settings_table(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function cms_get_setting(PDO $pdo, string $key, string $default = ''): string {
    ensure_site_settings_table($pdo);
    $st = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1');
    $st->execute([$key]);
    $val = $st->fetchColumn();
    return $val === false ? $default : (string)$val;
}

function cms_set_setting(PDO $pdo, string $key, string $value, ?int $adminId = null): void {
    ensure_site_settings_table($pdo);
    $st = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    $st->execute([$key, $value, $adminId]);
}

function site_card_styles(): array {
    return [
        'editorial-gallery' => [
            'label' => 'Editorial Gallery',
            'desc' => 'Majalah modern bersih, sudut 22px, bayangan halus selaras aksen zamrud.',
        ],
        'glass-aura' => [
            'label' => 'Glass Aura',
            'desc' => 'Kaca buram modern dengan kilau tipis zamrud VIST.',
        ],
        'bento-neo' => [
            'label' => 'Bento Neo-Soft',
            'desc' => 'Garis tepi tegas 2px dengan bayangan offset zamrud kontemporer.',
        ],
        'polaroid-studio' => [
            'label' => 'Studio Frame',
            'desc' => 'Bingkai katalog cetak galeri dengan tepi matte bersih.',
        ],
        'swiss-grid' => [
            'label' => 'Swiss Hairline',
            'desc' => 'Presisi garis 1px ala tipografi Swiss, sudut tajam minimalis.',
        ],
        'clay-soft' => [
            'label' => 'Claymorphism Soft',
            'desc' => 'Permukaan empuk 3D halus bernuansa kabut teal.',
        ],
        'aurora-mist' => [
            'label' => 'Aurora Lagoon',
            'desc' => 'Gradien lembut zamrud ke biru laut VIST yang sejuk.',
        ],
        'sage-botanica' => [
            'label' => 'Botanica Asym',
            'desc' => 'Sudut asimetris organik (28px/10px) dengan aksen hijau tropis.',
        ],
        'terracotta-linen' => [
            'label' => 'Emerald Ribbon',
            'desc' => 'Kartu bersih dengan pita aksen zamrud 4px di sisi atas.',
        ],
        'obsidian-luxe' => [
            'label' => 'Deep Lagoon Luxe',
            'desc' => 'Kartu gelap laut dalam (#0B1F24) dengan bingkai tipis teal terang.',
        ],
        'neumorph-silk' => [
            'label' => 'Neumorph Silk',
            'desc' => 'Timbul lembut Soft UI Evolution dengan kontras WCAG aman.',
        ],
        'riso-press' => [
            'label' => 'Riso Teal Print',
            'desc' => 'Gaya cetak risograf modern dengan offset bayangan aksen teal.',
        ],
        'cerulean-air' => [
            'label' => 'Cerulean Sky',
            'desc' => 'Kanvas biru langit VIST (--gold) yang lapang dan melayang.',
        ],
        'carbon-edge' => [
            'label' => 'Architectural Edge',
            'desc' => 'Sudut 4px presisi arsitektural dengan garis atas biru laut.',
        ],
        'citron-block' => [
            'label' => 'Seafoam Block',
            'desc' => 'Permukaan seafoam halus dengan bingkai tinta & offset zamrud.',
        ],
        'paper-stack' => [
            'label' => 'Dimensional Stack',
            'desc' => 'Efek tumpukan kartu kertas 3 lapis yang halus saat disentuh.',
        ],
        'arch-window' => [
            'label' => 'Arch Window',
            'desc' => 'Bingkai foto melengkung kubah galeri modern di sisi atas.',
        ],
        'minimal-ink' => [
            'label' => 'Minimal Ink',
            'desc' => 'Ruang kosong lega dengan garis batas bawah aksen zamrud.',
        ],
        'sunset-coral' => [
            'label' => 'Coastal Horizon',
            'desc' => 'Gradasi tipis putih-kabut ke hijau laut pesisir.',
        ],
        'indigo-prism' => [
            'label' => 'Prism Emerald',
            'desc' => 'Bingkai gradien zamrud-biru laut 1,5px berkilau halus.',
        ],
        'bamboo-craft' => [
            'label' => 'Double Gallery Frame',
            'desc' => 'Bingkai garis ganda bernuansa kriya galeri yang rapi.',
        ],
        'monochrome-press' => [
            'label' => 'Monochrome Press',
            'desc' => 'Kontras tinta editorial tinggi dengan aksen hijau saat hover.',
        ],
        'mint-breeze' => [
            'label' => 'Mint Breeze',
            'desc' => 'Segar tropis pastel mint dengan sudut membulat 28px.',
        ],
        'velvet-dusk' => [
            'label' => 'Mist Horizon',
            'desc' => 'Gradasi lembut kabut teal-biru langit yang tenang di mata.',
        ],
    ];
}

function resolve_active_card_style(array $settings): array {
    $styles = site_card_styles();
    $keys = array_keys($styles);
    $mode = (string)($settings['card_style'] ?? 'auto-daily');
    if ($mode !== 'auto-daily' && isset($styles[$mode])) {
        $idx = array_search($mode, $keys, true);
        return [
            'key' => $mode,
            'label' => (string)$styles[$mode]['label'],
            'mode' => 'manual',
            'day_index' => ($idx !== false ? (int)$idx + 1 : 1),
            'total' => count($keys),
        ];
    }
    $wibDay = (int)floor((time() + 25200) / 86400);
    $slot = $wibDay % count($keys);
    $pickedKey = $keys[$slot];
    return [
        'key' => $pickedKey,
        'label' => (string)$styles[$pickedKey]['label'],
        'mode' => 'auto-daily',
        'day_index' => $slot + 1,
        'total' => count($keys),
    ];
}

function get_ui_card_settings(PDO $pdo): array {
    $defaults = [
        'card_style' => 'auto-daily',
        'live_gps_enabled' => '1',
        'live_gps_radius_km' => '15',
        'live_gps_title' => '',
        'live_gps_sub' => '',
    ];
    try {
        ensure_site_settings_table($pdo);
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('card_style','live_gps_enabled','live_gps_radius_km','live_gps_title','live_gps_sub')");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        if (is_array($rows)) {
            foreach ($defaults as $k => $v) {
                if (isset($rows[$k]) && is_string($rows[$k])) {
                    $defaults[$k] = $rows[$k];
                }
            }
        }
    } catch (Throwable $e) {
        return $defaults;
    }
    $styles = site_card_styles();
    if ($defaults['card_style'] !== 'auto-daily' && !isset($styles[$defaults['card_style']])) {
        $defaults['card_style'] = 'auto-daily';
    }
    if (!in_array($defaults['live_gps_enabled'], ['0', '1'], true)) {
        $defaults['live_gps_enabled'] = '1';
    }
    if (!in_array($defaults['live_gps_radius_km'], ['5', '10', '15', '25'], true)) {
        $defaults['live_gps_radius_km'] = '15';
    }
    return $defaults;
}

function save_ui_card_settings(PDO $pdo, array $post, int $adminId): array {
    ensure_site_settings_table($pdo);
    $styles = site_card_styles();
    $cardStyle = trim((string)($post['card_style'] ?? 'auto-daily'));
    if ($cardStyle !== 'auto-daily' && !isset($styles[$cardStyle])) {
        $cardStyle = 'auto-daily';
    }
    $gpsEnabled = ((string)($post['live_gps_enabled'] ?? '1') === '0') ? '0' : '1';
    $gpsRadius = trim((string)($post['live_gps_radius_km'] ?? '15'));
    if (!in_array($gpsRadius, ['5', '10', '15', '25'], true)) {
        $gpsRadius = '15';
    }
    $gpsTitle = mb_substr(trim(strip_tags((string)($post['live_gps_title'] ?? ''))), 0, 120);
    $gpsSub = mb_substr(trim(strip_tags((string)($post['live_gps_sub'] ?? ''))), 0, 220);

    $payload = [
        'card_style' => $cardStyle,
        'live_gps_enabled' => $gpsEnabled,
        'live_gps_radius_km' => $gpsRadius,
        'live_gps_title' => $gpsTitle,
        'live_gps_sub' => $gpsSub,
    ];
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    foreach ($payload as $k => $v) {
        $stmt->execute([$k, $v, $adminId]);
    }
    cms_record_audit($pdo, null, $adminId, 'update', 'ui_settings', 'Gaya Kartu: ' . $cardStyle . ' · GPS: ' . ($gpsEnabled === '1' ? ($gpsRadius . 'km') : 'off'), 1);
    return $payload;
}


function holiday_card_themes(): array {
    return [
        'none' => [
            'label' => 'Nonaktif (Ikuti Tema Harian)',
            'group' => 'Reguler',
            'desc' => 'Tidak ada tema perayaan aktif. Situs menggunakan 24 tema kartu harian seperti biasa.',
            'greeting_id' => '',
            'greeting_en' => '',
        ],
        'idul-fitri' => [
            'label' => 'Idul Fitri & Ramadan',
            'group' => 'Islam',
            'desc' => 'Zamrud tenang dengan aksen garis emas halus dan bingkai geometris sopan.',
            'greeting_id' => 'Selamat Hari Raya Idul Fitri · Mohon Maaf Lahir & Batin',
            'greeting_en' => 'Eid Mubarak · Warm Wishes for a Peaceful Celebration',
        ],
        'idul-adha' => [
            'label' => 'Idul Adha & Tahun Baru Islam',
            'group' => 'Islam',
            'desc' => 'Hijau zaitun damai dengan aksen garis tipis kuningan lembut.',
            'greeting_id' => 'Selamat Hari Raya Idul Adha · Semoga Damai & Berkah',
            'greeting_en' => 'Eid al-Adha Mubarak · Wishing Peace and Blessings',
        ],
        'natal' => [
            'label' => 'Hari Raya Natal',
            'group' => 'Kristen & Katolik',
            'desc' => 'Hijau pinus elegan dengan aksen garis marun tenang dan bingkai emas tipis.',
            'greeting_id' => 'Selamat Hari Raya Natal · Semoga Damai Menyertai',
            'greeting_en' => 'Merry Christmas · Wishing You Peace and Joy',
        ],
        'paskah' => [
            'label' => 'Wafat Isa Almasih & Paskah',
            'group' => 'Kristen & Katolik',
            'desc' => 'Putih gading khidmat dengan garis tipis emas hangat dan lavender redup.',
            'greeting_id' => 'Selamat Hari Paskah · Semoga Penuh Damai & Harapan',
            'greeting_en' => 'Happy Easter · Wishing Renewal and Peace',
        ],
        'nyepi' => [
            'label' => 'Hari Suci Nyepi',
            'group' => 'Hindu',
            'desc' => 'Hening minimalis bernuansa batu alam & krem gading tenang tanpa animasi berlebih.',
            'greeting_id' => 'Rahajeng Rahina Nyepi · Selamat Tahun Baru Saka',
            'greeting_en' => 'Happy Nyepi Day · Wishing Quiet Reflection and Harmony',
        ],
        'galungan-kuningan' => [
            'label' => 'Galungan & Kuningan',
            'group' => 'Hindu',
            'desc' => 'Putih bersih dengan aksen garis kuning kunyit lembut dan bingkai anggun.',
            'greeting_id' => 'Rahajeng Rahina Galungan lan Kuningan',
            'greeting_en' => 'Happy Galungan and Kuningan',
        ],
        'waisak' => [
            'label' => 'Hari Raya Tri Suci Waisak',
            'group' => 'Buddha',
            'desc' => 'Krem teratai tenang dengan aksen garis safron lembut dan emas damai.',
            'greeting_id' => 'Selamat Hari Raya Waisak · Sabbe Satta Bhavantu Sukhitatta',
            'greeting_en' => 'Happy Vesak Day · May All Beings Be Happy and Peaceful',
        ],
        'imlek' => [
            'label' => 'Tahun Baru Imlek',
            'group' => 'Konghucu',
            'desc' => 'Putih hangat dengan bingkai ganda merah vermilion lembut dan aksen emas tipis.',
            'greeting_id' => 'Selamat Tahun Baru Imlek · Gong Xi Fa Cai',
            'greeting_en' => 'Happy Lunar New Year · Wishing Health and Prosperity',
        ],
        'kemerdekaan-ri' => [
            'label' => 'Hari Kemerdekaan RI (17 Agustus)',
            'group' => 'Nasional',
            'desc' => 'Putih bersih dengan pita atas merah-putih tegas dan elegan (patuh UU No. 24/2009).',
            'greeting_id' => 'Dirgahayu Republik Indonesia · Merdeka',
            'greeting_en' => 'Happy Indonesia Independence Day',
        ],
        'tahun-baru' => [
            'label' => 'Tahun Baru Masehi',
            'group' => 'Nasional',
            'desc' => 'Biru laut malam modern dengan aksen perak-zamrud halus dan bersih.',
            'greeting_id' => 'Selamat Tahun Baru · Semoga Penuh Semangat & Kebaikan',
            'greeting_en' => 'Happy New Year · Wishing a Bright Year Ahead',
        ],
        'libur-nasional' => [
            'label' => 'Hari Libur Nasional & Cuti Bersama',
            'group' => 'Nasional',
            'desc' => 'Nuansa hangat liburan keluarga selaras aksen zamrud-biru laut VIST.',
            'greeting_id' => 'Selamat Menikmati Hari Libur Nasional',
            'greeting_en' => 'Enjoy the National Holiday',
        ],
    ];
}

function get_holiday_card_theme(PDO $pdo): array {
    $themes = holiday_card_themes();
    $key = 'none';
    $customGreeting = '';
    try {
        ensure_site_settings_table($pdo);
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('holiday_card_theme','holiday_card_greeting')");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        if (is_array($rows)) {
            if (!empty($rows['holiday_card_theme']) && isset($themes[$rows['holiday_card_theme']])) {
                $key = (string)$rows['holiday_card_theme'];
            }
            if (isset($rows['holiday_card_greeting']) && is_string($rows['holiday_card_greeting'])) {
                $customGreeting = trim($rows['holiday_card_greeting']);
            }
        }
    } catch (Throwable $e) {
        $key = 'none';
    }
    $meta = $themes[$key] ?? $themes['none'];
    return [
        'key' => $key,
        'is_active' => $key !== 'none',
        'label' => (string)$meta['label'],
        'group' => (string)$meta['group'],
        'greeting_id' => $customGreeting !== '' ? $customGreeting : (string)$meta['greeting_id'],
        'greeting_en' => $customGreeting !== '' ? $customGreeting : (string)$meta['greeting_en'],
        'custom_greeting' => $customGreeting,
    ];
}

function save_holiday_card_theme(PDO $pdo, array $post, int $adminId): array {
    ensure_site_settings_table($pdo);
    $themes = holiday_card_themes();
    $key = trim((string)($post['holiday_card_theme'] ?? 'none'));
    if (!isset($themes[$key])) {
        $key = 'none';
    }
    $customGreeting = mb_substr(trim(strip_tags((string)($post['holiday_card_greeting'] ?? ''))), 0, 140);
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    $stmt->execute(['holiday_card_theme', $key, $adminId]);
    $stmt->execute(['holiday_card_greeting', $customGreeting, $adminId]);
    cms_record_audit($pdo, null, $adminId, 'update', 'holiday_theme', 'Tema Hari Raya: ' . $key, 1);
    return ['key' => $key, 'custom_greeting' => $customGreeting];
}


function is_owner_theme_override_active(array $uiSettings, array $holidayState): bool {
    return !empty($holidayState['is_active']) || ((string)($uiSettings['card_style'] ?? 'auto-daily') !== 'auto-daily');
}

function reset_owner_theme_override(PDO $pdo, int $adminId): void {
    ensure_site_settings_table($pdo);
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    $stmt->execute(['card_style', 'auto-daily', $adminId]);
    $stmt->execute(['holiday_card_theme', 'none', $adminId]);
    cms_record_audit($pdo, null, $adminId, 'update', 'ui_settings', 'Nonaktifkan Otoritas Manual -> Kembali Otomatis Harian (24 Tema)', 1);
}

// === VIST v10.24.2: Neil Patel Long-Tail SEO City Guides (One-Time Idempotent Seeder) ===
function cms_seed_seo_city_guides(PDO $pdo): void {
    try {
        if (function_exists('ensure_site_settings_table')) {
            ensure_site_settings_table($pdo);
        }
        if (function_exists('cms_get_setting') && cms_get_setting($pdo, 'seo_city_guides_seeded_v1', '') === '1') {
            return;
        }
        $guides = [
            [
                'slug' => 'panduan-homestay-dieng',
                'title' => 'Panduan Homestay Nyaman Dekat Dieng & Bukit Sikunir',
                'subtitle' => 'Tips memilih homestay berair hangat dan akses cepat ke Kawah Sikidang serta Golden Sunrise Sikunir.',
                'badge_text' => 'Panduan Dieng',
                'body' => 'Suhu malam di dataran tinggi Dieng sering turun di bawah 12 derajat Celsius, jadi pastikan homestay pilihan Anda menyediakan pemanas air, selimut tebal, dan parkir aman. Pilih lokasi sekitar Desa Sembungan atau jalur utama Dieng Kulon agar Anda bisa berangkat ke Bukit Sikunir sebelum subuh tanpa macet.',
                'image_path' => '/assets/dest/dieng-2.webp',
                'image_alt' => 'Pemandangan dataran tinggi dan homestay dekat Dieng Wonosobo',
                'cta_label' => 'Lihat Hunian di Dieng',
                'cta_url' => '/lokasi/dieng',
                'tab_scope' => 'homestay',
                'sort_order' => 11,
            ],
            [
                'slug' => 'panduan-kos-tangerang',
                'title' => 'Cara Memilih Kos & Apartemen Strategis di Tangerang',
                'subtitle' => 'Panduan hunian bulanan dekat kawasan BSD, Karawaci, kampus, serta akses KRL dan Bandara Soekarno-Hatta.',
                'badge_text' => 'Panduan Tangerang',
                'body' => 'Bagi pekerja dan mahasiswa di Tangerang, jarak ke stasiun KRL, shuttle bus BSD, atau pintu tol sangat menentukan kenyamanan harian. Periksa juga sirkulasi udara kamar, kecepatan Wi-Fi, jam bertamu, dan kebijakan parkir sebelum Anda menyepakati sewa langsung dengan pemilik.',
                'image_path' => '/assets/dest/kos-tangerang.webp',
                'image_alt' => 'Pilihan kos dan apartemen strategis di area Tangerang dan BSD',
                'cta_label' => 'Lihat Hunian di Tangerang',
                'cta_url' => '/lokasi/tangerang',
                'tab_scope' => 'kos',
                'sort_order' => 12,
            ],
            [
                'slug' => 'panduan-homestay-yogyakarta',
                'title' => 'Rekomendasi Homestay Yogyakarta Dekat Malioboro & Kaliurang',
                'subtitle' => 'Pilihan menginap tenang untuk keluarga, rombongan wisata desa, hingga perjalanan singkat di Jogja.',
                'badge_text' => 'Panduan Yogyakarta',
                'body' => 'Jika agenda utama Anda kulineran dan belanja, area Prawirotaman dan sekitar Malioboro memudahkan mobilitas tanpa perlu kendaraan besar. Untuk suasana sejuk dan wisata alam, kawasan Turi, Kaliurang, serta Desa Ekowisata Pancoh menawarkan rumah singgah warga yang ramah dan asri.',
                'image_path' => '/assets/dest/yogyakarta-2.webp',
                'image_alt' => 'Suasana wisata dan homestay ramah keluarga di Yogyakarta',
                'cta_label' => 'Lihat Hunian di Yogyakarta',
                'cta_url' => '/lokasi/yogyakarta',
                'tab_scope' => 'semua',
                'sort_order' => 13,
            ],
            [
                'slug' => 'panduan-vila-bali',
                'title' => 'Tips Memilih Vila & Homestay Tenang di Ubud dan Pesisir Bali',
                'subtitle' => 'Bandingkan suasana sawah Ubud, akses pantai Canggu, hingga ketenangan Uluwatu sesuai gaya liburan Anda.',
                'badge_text' => 'Panduan Bali',
                'body' => 'Menentukan area menginap di Bali sebaiknya disesuaikan dengan ritme perjalanan Anda. Ubud cocok untuk relaksasi dan kerja jarak jauh, sedangkan Sanur dan Nusa Dua ramah bagi keluarga dengan anak kecil. Hubungi pemilik langsung untuk menanyakan antar-jemput bandara dan tarif menginap mingguan.',
                'image_path' => '/assets/dest/bali-2.webp',
                'image_alt' => 'Pemandangan tropis untuk pilihan vila dan homestay di Bali',
                'cta_label' => 'Lihat Hunian di Bali',
                'cta_url' => '/lokasi/bali',
                'tab_scope' => 'penginapan',
                'sort_order' => 14,
            ],
            [
                'slug' => 'panduan-penginapan-bandung',
                'title' => 'Panduan Penginapan Bandung Dekat Stasiun Whoosh, Dago & Lembang',
                'subtitle' => 'Pilih titik menginap strategis agar akhir pekan Anda di Bandung bebas lelah di perjalanan.',
                'badge_text' => 'Panduan Bandung',
                'body' => 'Untuk kunjungan singkat menggunakan kereta cepat Whoosh, pilih apartemen atau penginapan di sekitar pusat kota dan koridor Pasteur agar transfer lebih singkat. Bila tujuan Anda udara sejuk dan wisata alam keluarga, kawasan Dago Atas, Ciumbuleuit, dan Lembang tetap menjadi favorit sepanjang tahun.',
                'image_path' => '/assets/dest/apt-kcic-bandung.webp',
                'image_alt' => 'Apartemen dan penginapan nyaman di Bandung dekat akses transportasi',
                'cta_label' => 'Lihat Hunian di Bandung',
                'cta_url' => '/lokasi/bandung',
                'tab_scope' => 'apartemen',
                'sort_order' => 15,
            ],
        ];
        $chk = $pdo->prepare('SELECT id FROM cms_items WHERE section_type = ? AND slug = ? LIMIT 1');
        $ins = $pdo->prepare(
            'INSERT INTO cms_items (section_type, slug, title, subtitle, badge_text, body, image_path, image_alt, cta_label, cta_url, tab_scope, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($guides as $g) {
            $chk->execute(['destinasi', $g['slug']]);
            if ($chk->fetchColumn()) {
                continue;
            }
            $ins->execute([
                'destinasi',
                $g['slug'],
                $g['title'],
                $g['subtitle'],
                $g['badge_text'],
                $g['body'],
                $g['image_path'],
                $g['image_alt'],
                $g['cta_label'],
                $g['cta_url'],
                $g['tab_scope'],
                $g['sort_order'],
                'published',
            ]);
        }
        if (function_exists('cms_set_setting')) {
            cms_set_setting($pdo, 'seo_city_guides_seeded_v1', '1', null);
        }
    } catch (Throwable $e) {
    }
}

function cms_get_monetization_settings(PDO $pdo): array {
    $waRaw = trim(cms_get_setting($pdo, 'sponsor_whatsapp', ''));
    if ($waRaw === '') {
        $waRaw = '62895422877128';
    }
    $waDigits = function_exists('sanitize_whatsapp') ? sanitize_whatsapp($waRaw) : preg_replace('/[^0-9]/', '', $waRaw);
    $payNote = trim(cms_get_setting($pdo, 'sponsor_payment_note', ''));
    if ($payNote === '') {
        $payNote = 'Pembayaran via QRIS atau transfer bank setelah slot dikonfirmasi melalui WhatsApp.';
    }
    $enabled = cms_get_setting($pdo, 'sponsor_enabled', '1') === '0' ? '0' : '1';
    return [
        'sponsor_enabled' => $enabled,
        'sponsor_whatsapp' => $waDigits,
        'sponsor_payment_note' => $payNote,
    ];
}

function cms_save_monetization_settings(PDO $pdo, array $post, ?int $adminId = null): array {
    ensure_site_settings_table($pdo);
    $enabled = ((string)($post['sponsor_enabled'] ?? '1') === '0') ? '0' : '1';
    $waRaw = trim((string)($post['sponsor_whatsapp'] ?? ''));
    $waDigits = $waRaw !== '' ? (function_exists('sanitize_whatsapp') ? sanitize_whatsapp($waRaw) : preg_replace('/[^0-9]/', '', $waRaw)) : '';
    $payNote = mb_substr(trim(strip_tags((string)($post['sponsor_payment_note'] ?? ''))), 0, 240);
    cms_set_setting($pdo, 'sponsor_enabled', $enabled, $adminId);
    cms_set_setting($pdo, 'sponsor_whatsapp', $waDigits, $adminId);
    cms_set_setting($pdo, 'sponsor_payment_note', $payNote, $adminId);
    return cms_get_monetization_settings($pdo);
}
