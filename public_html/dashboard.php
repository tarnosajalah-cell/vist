<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/indexnow.php';
require_once dirname(__DIR__) . '/app_core/verification.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
require_once dirname(__DIR__) . '/app_core/destinations.php';
require_once dirname(__DIR__) . '/app_core/owner_cloudflare_analytics.php';
boot_security();

$user = require_auth();
$cfg = app_config();
$lang = current_lang();
$pdo = db();
ensure_property_plan_columns($pdo);
ensure_property_suite_schema($pdo);
sweep_expired_paid_plans($pdo);
$ownerExpiringPlans = get_expiring_paid_properties($pdo, 7, (int)$user['id']);
seed_nusantara_locations($pdo);
$flashOk = '';
$flashErr = '';
$editProp = null;

if (!empty($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $eStmt = $pdo->prepare('SELECT * FROM properties WHERE id = ? AND owner_id = ? LIMIT 1');
    $eStmt->execute([$editId, (int)$user['id']]);
    $editProp = $eStmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'create_property' || $act === 'update_property') {
        $cat = (string)($_POST['category'] ?? 'kos');
        $title = trim((string)($_POST['title'] ?? ''));
        $province = trim((string)($_POST['province'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $landmark = trim((string)($_POST['landmark'] ?? ''));
        $price = (int)($_POST['price_amount'] ?? 0);
        $unit = (string)($_POST['price_unit'] ?? 'bulan');
        $wa = sanitize_whatsapp((string)($_POST['whatsapp'] ?? $user['whatsapp']));
        $facilities = trim((string)($_POST['facilities'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $suiteFields = extract_property_suite_fields($_POST);

        $allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental', 'olahraga-urban', 'laundry'];
        $allowedUnits = ['malam', 'bulan', 'tahun', 'hari', 'jam', 'paket', 'sesi', 'kg'];
        if ($cat !== 'kos') {
            $suiteFields['kos_gender'] = 'umum';
        }
        if (!in_array($cat, ['kos', 'apartemen'], true)) {
            $suiteFields['electricity_mode'] = 'termasuk';
        }
        if (in_array($cat, ['homestay', 'penginapan', 'oleh-oleh'], true)) {
            $suiteFields['deposit_amount'] = 0;
            $suiteFields['min_stay_months'] = 1;
        }

        $isAdminHost = (($user['role'] ?? '') === 'admin');
        $targetTier = 'free';
        if ($act === 'update_property') {
            $tmpOwned = require_owned_property((int)($_POST['property_id'] ?? 0), (int)$user['id']);
            $targetTier = normalize_plan_tier((string)($tmpOwned['plan_tier'] ?? ''), (int)($tmpOwned['is_featured'] ?? 0));
        }
        $targetLim = property_plan_limits($isAdminHost ? 'pro' : $targetTier);
        $rawShort = $targetLim['allow_shortlink'] ? (string)($_POST['short_slug'] ?? '') : '';
        $shortCheck = validate_property_short_slug($pdo, $rawShort, $act === 'update_property' ? (int)($_POST['property_id'] ?? 0) : 0);
        $shortSlugVal = $shortCheck['ok'] ? $shortCheck['slug'] : null;

        $rawYt = $targetLim['allow_youtube'] ? trim((string)($_POST['youtube_url'] ?? '')) : '';
        $ytErr = '';
        $ytClean = null;
        if ($rawYt !== '') {
            $ytId = extract_youtube_video_id($rawYt);
            if ($ytId === null) {
                $ytErr = 'Tautan YouTube tidak valid. Gunakan tautan youtube.com/watch?v=... atau youtu.be/...';
            } else {
                $ytClean = 'https://youtu.be/' . $ytId;
            }
        }

        $minAllowedPrice = in_array($cat, ['laundry', 'oleh-oleh'], true) ? 1000 : 10000;
        $expectedUnit = match ($cat) {
            'kos', 'apartemen' => 'bulan',
            'oleh-oleh' => 'paket',
            'rental' => 'hari',
            'olahraga-urban' => 'jam',
            'laundry' => 'kg',
            default => 'malam',
        };
        $tierPricesSync = [];
        $isLivingCatPost = in_array($cat, ['kos', 'apartemen'], true);
        $rawTierCol = $isLivingCatPost ? ($_POST['tier_monthly'] ?? []) : ($_POST['tier_daily'] ?? []);
        if (is_array($rawTierCol)) {
            foreach ($rawTierCol as $tpVal) {
                $tpInt = (int)$tpVal;
                if ($tpInt >= $minAllowedPrice) {
                    $tierPricesSync[] = $tpInt;
                }
            }
        }
        if (!empty($tierPricesSync)) {
            $minTierPrice = min($tierPricesSync);
            if ($price < $minAllowedPrice || ($unit === $expectedUnit && $minTierPrice < $price)) {
                $price = $minTierPrice;
                $unit = $expectedUnit;
            }
        }

        $legalAck = (string)($_POST['listing_legal_ack'] ?? '') === '1';
        if (!$legalAck) {
            $flashErr = 'Centang pernyataan keabsahan data, legalitas usaha/unit, dan Syarat & Ketentuan VIST terlebih dahulu.';
        } elseif (!in_array($cat, $allowedCats, true) || !in_array($unit, $allowedUnits, true)) {
            $flashErr = 'Kategori atau satuan harga tidak valid.';
        } elseif (!$shortCheck['ok']) {
            $flashErr = (string)$shortCheck['error'];
        } elseif ($ytErr !== '') {
            $flashErr = $ytErr;
        } elseif (mb_strlen($title) < 6 || $city === '' || $province === '' || $landmark === '' || $price < $minAllowedPrice) {
            $flashErr = 'Lengkapi judul, provinsi, kota, patokan terdekat, dan harga yang valid.';
        } else {
            $aiGuard = gemini_guardian_and_translate_property([
                'category' => $cat, 'city' => $city, 'title' => $title, 'landmark' => $landmark,
                'facilities' => $facilities, 'description' => $desc, 'curfew_rule' => $suiteFields['curfew_rule'],
            ]);
            if (empty($aiGuard['ok'])) {
                $flashErr = (string)($aiGuard['error'] ?? 'Data belum dapat diterbitkan karena tidak sesuai ketentuan VIST.');
            } elseif ($act === 'update_property') {
                $title = (string)$aiGuard['title'];
                $landmark = (string)$aiGuard['landmark'];
                $facilities = (string)$aiGuard['facilities'];
                $desc = (string)$aiGuard['description'];
                $suiteFields['curfew_rule'] = (string)$aiGuard['curfew_rule'];
            $propId = (int)($_POST['property_id'] ?? 0);
            $owned = require_owned_property($propId, (int)$user['id']);
            $citySlug = make_slug($city);
            $upd = $pdo->prepare(
                'UPDATE properties SET category = ?, title = ?, short_slug = ?, province = ?, city = ?, city_slug = ?, landmark = ?, price_amount = ?, price_unit = ?, whatsapp = ?, facilities = ?, description = ?, youtube_url = ?, kos_gender = ?, rooms_available = ?, electricity_mode = ?, deposit_amount = ?, min_stay_months = ?, room_size = ?, curfew_rule = ?, maps_url = ?, latitude = ?, longitude = ?
                 WHERE id = ? AND owner_id = ?'
            );
            $upd->execute([
                $cat,
                $title,
                $shortSlugVal,
                $province,
                $city,
                $citySlug,
                $landmark,
                $price,
                $unit,
                $wa,
                mb_substr($facilities, 0, 255),
                $desc,
                $ytClean,
                $suiteFields['kos_gender'],
                $suiteFields['rooms_available'],
                $suiteFields['electricity_mode'],
                $suiteFields['deposit_amount'],
                $suiteFields['min_stay_months'],
                $suiteFields['room_size'],
                $suiteFields['curfew_rule'],
                $suiteFields['maps_url'],
                $suiteFields['latitude'],
                $suiteFields['longitude'],
                $propId,
                (int)$user['id'],
            ]);
            $pdo->prepare('UPDATE properties SET title_en = ?, landmark_en = ?, facilities_en = ?, description_en = ?, curfew_rule_en = ?, ai_guardian_note = ? WHERE id = ? AND owner_id = ?')
                ->execute([$aiGuard['title_en'], $aiGuard['landmark_en'], $aiGuard['facilities_en'], $aiGuard['description_en'], $aiGuard['curfew_rule_en'], $aiGuard['ai_guardian_note'], $propId, (int)$user['id']]);
            save_property_room_tiers($pdo, $propId, $_POST);
            log_security_event((int)$user['id'], 'property_updated', (string)$owned['slug']);
            $base = seo_base_url();
            ping_indexnow_urls([$base . '/properti/' . $owned['slug']]);
            $editProp = null;
            $flashOk = 'Perubahan disimpan · Otomatis masuk Tab ' . seo_category_label($cat) . ' & terikat filter Pilih Harga (Rp' . number_format($price, 0, ',', '.') . '/' . $unit . ').';
        } else {
            $title = (string)$aiGuard['title'];
            $landmark = (string)$aiGuard['landmark'];
            $facilities = (string)$aiGuard['facilities'];
            $desc = (string)$aiGuard['description'];
            $suiteFields['curfew_rule'] = (string)$aiGuard['curfew_rule'];
            $citySlug = make_slug($city);
            $slug = make_slug($title . '-' . $city) . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
            $ins = $pdo->prepare(
                'INSERT INTO properties (owner_id, category, title, slug, short_slug, province, city, city_slug, landmark, price_amount, price_unit, whatsapp, facilities, description, youtube_url, kos_gender, rooms_available, electricity_mode, deposit_amount, min_stay_months, room_size, curfew_rule, maps_url, latitude, longitude)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                (int)$user['id'],
                $cat,
                $title,
                $slug,
                $shortSlugVal,
                $province,
                $city,
                $citySlug,
                $landmark,
                $price,
                $unit,
                $wa,
                mb_substr($facilities, 0, 255),
                $desc,
                $ytClean,
                $suiteFields['kos_gender'],
                $suiteFields['rooms_available'],
                $suiteFields['electricity_mode'],
                $suiteFields['deposit_amount'],
                $suiteFields['min_stay_months'],
                $suiteFields['room_size'],
                $suiteFields['curfew_rule'],
                $suiteFields['maps_url'],
                $suiteFields['latitude'],
                $suiteFields['longitude'],
            ]);
            $newPropId = (int)$pdo->lastInsertId();
            if ($newPropId > 0) {
                $pdo->prepare('UPDATE properties SET title_en = ?, landmark_en = ?, facilities_en = ?, description_en = ?, curfew_rule_en = ?, ai_guardian_note = ? WHERE id = ? AND owner_id = ?')
                    ->execute([$aiGuard['title_en'], $aiGuard['landmark_en'], $aiGuard['facilities_en'], $aiGuard['description_en'], $aiGuard['curfew_rule_en'], $aiGuard['ai_guardian_note'], $newPropId, (int)$user['id']]);
                save_property_room_tiers($pdo, $newPropId, $_POST);
            }
            log_security_event((int)$user['id'], 'property_created', $slug);
            $base = seo_base_url();
            ping_indexnow_urls([
                $base . '/properti/' . $slug,
                $base . '/lokasi/' . $citySlug,
                $base . '/kategori/' . $cat,
            ]);
            $flashOk = 'Properti diterbitkan · Otomatis masuk Tab ' . seo_category_label($cat) . ' & terikat filter Pilih Harga (Rp' . number_format($price, 0, ',', '.') . '/' . $unit . '). Sekarang unggah foto dari HP.';
        }
            }
    } elseif ($act === 'toggle_listing_visibility') {
        $propId = (int)($_POST['property_id'] ?? 0);
        $owned = require_owned_property($propId, (int)$user['id']);
        $curSt = (string)($owned['status'] ?? 'published');
        if ($curSt === 'published') {
            $pdo->prepare("UPDATE properties SET status = 'draft' WHERE id = ? AND owner_id = ?")->execute([$propId, (int)$user['id']]);
            log_security_event((int)$user['id'], 'property_paused', 'id=' . $propId);
            $flashOk = 'Iklan dijeda sementara dan disembunyikan dari halaman utama.';
        } elseif ($curSt === 'draft') {
            $pdo->prepare("UPDATE properties SET status = 'published' WHERE id = ? AND owner_id = ?")->execute([$propId, (int)$user['id']]);
            log_security_event((int)$user['id'], 'property_resumed', 'id=' . $propId);
            $flashOk = 'Iklan berhasil ditayangkan kembali ke halaman utama.';
        } else {
            $flashErr = 'Status iklan sedang menunggu peninjauan dan belum dapat diubah.';
        }
    } elseif ($act === 'update_owner_profile') {
        $newName = trim(strip_tags((string)($_POST['owner_name'] ?? '')));
        $newWa = sanitize_whatsapp((string)($_POST['owner_whatsapp'] ?? ''));
        $nameLen = function_exists('mb_strlen') ? mb_strlen($newName) : strlen($newName);
        if ($nameLen < 2 || $nameLen > 80) {
            $flashErr = 'Nama pemilik wajib diisi antara 2 sampai 80 karakter.';
        } elseif ($newWa !== '' && (strlen($newWa) < 9 || strlen($newWa) > 16)) {
            $flashErr = 'Format nomor WhatsApp tidak valid.';
        } else {
            $pdo->prepare('UPDATE users SET name = ?, whatsapp = ? WHERE id = ?')->execute([$newName, $newWa, (int)$user['id']]);
            $user['name'] = $newName;
            $user['whatsapp'] = $newWa;
            log_security_event((int)$user['id'], 'owner_profile_updated', 'self');
            $flashOk = 'Profil dan nomor WhatsApp akun berhasil diperbarui.';
        }
    } elseif ($act === 'change_owner_password') {
        $curPwd = (string)($_POST['current_password'] ?? '');
        $newPwd = (string)($_POST['new_password'] ?? '');
        $repPwd = (string)($_POST['repeat_password'] ?? '');
        $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([(int)$user['id']]);
        $uHash = (string)$uStmt->fetchColumn();
        if (!password_verify($curPwd, $uHash)) {
            $flashErr = 'Kata sandi saat ini tidak sesuai.';
        } elseif (strlen($newPwd) < 8) {
            $flashErr = 'Kata sandi baru minimal 8 karakter.';
        } elseif (!hash_equals($newPwd, $repPwd)) {
            $flashErr = 'Konfirmasi kata sandi baru tidak cocok.';
        } else {
            $newHash = hash_password_secure($newPwd);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int)$user['id']]);
            session_regenerate_id(true);
            log_security_event((int)$user['id'], 'owner_password_changed', 'self');
            try {
                if (filter_var((string)$user['email'], FILTER_VALIDATE_EMAIL)) {
                    $secSubj = $lang === 'en' ? 'Your VIST Account Password Was Changed' : 'Kata Sandi Akun VIST Anda Berhasil Diubah';
                    $secBody = $lang === 'en'
                        ? "Hello " . (string)$user['name'] . ",

Your VIST account password was just updated on " . date('d-m-Y H:i') . ".
If you did not make this change, please recover your account immediately at " . rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/') . "/masuk?mode=forgot.

VIST Team"
                        : "Halo " . (string)$user['name'] . ",

Kata sandi akun VIST Anda baru saja diperbarui pada " . date('d-m-Y H:i') . ".
Jika Anda tidak merasa melakukan perubahan ini, segera pulihkan akun Anda di " . rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/') . "/masuk?mode=forgot.

Tim VIST";
                    vist_send_email((string)$user['email'], $secSubj, $secBody);
                }
            } catch (Throwable $ePwdMail) {
                error_log('VIST password change mail error: ' . $ePwdMail->getMessage());
            }
            $flashOk = 'Kata sandi akun berhasil diperbarui.';
        }
    } elseif ($act === 'toggle_rooms_full') {
        $propId = (int)($_POST['property_id'] ?? 0);
        $owned = require_owned_property($propId, (int)$user['id']);
        $nextRooms = ((int)($owned['rooms_available'] ?? 0) > 0) ? 0 : 1;
        $pdo->prepare('UPDATE properties SET rooms_available = ? WHERE id = ? AND owner_id = ?')->execute([$nextRooms, $propId, (int)$user['id']]);
        log_security_event((int)$user['id'], 'property_rooms_toggled', 'id=' . $propId . ',rooms=' . $nextRooms);
        $flashOk = $nextRooms === 0 ? 'Status properti ditandai Penuh (0 kamar tersedia).' : 'Status properti dibuka kembali (1+ kamar tersedia).';
    } elseif ($act === 'export_owner_csv') {
        $uProps = $pdo->prepare('SELECT id, category, title, slug, status, views_count, wa_clicks, map_clicks, rooms_available, is_verified, created_at FROM properties WHERE owner_id = ? ORDER BY views_count DESC, id DESC');
        $uProps->execute([(int)$user['id']]);
        $rows = $uProps->fetchAll() ?: [];
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="vist-laporan-performa-pemilik-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        if ($out) {
            fputcsv($out, ['ID', 'Judul Properti', 'Kategori', 'Status', 'Tayangan', 'Klik WA', 'Klik Peta', 'Kamar Tersedia', 'Terverifikasi', 'Tautan', 'Tanggal Dibuat']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['title'],
                    $r['category'],
                    $r['status'],
                    $r['views_count'],
                    $r['wa_clicks'],
                    $r['map_clicks'] ?? 0,
                    $r['rooms_available'],
                    !empty($r['is_verified']) ? 'Ya' : 'Belum',
                    'https://vist.my.id/properti/' . $r['slug'],
                    $r['created_at'],
                ]);
            }
            fclose($out);
        }
        exit;
    } elseif ($act === 'export_my_data') {
        $uProps = $pdo->prepare('SELECT id, category, title, slug, short_slug, province, city, landmark, price_amount, price_unit, rooms_available, status, views_count, wa_clicks, created_at, updated_at FROM properties WHERE owner_id = ? ORDER BY id DESC');
        $uProps->execute([(int)$user['id']]);
        $exportPayload = [
            'exported_at' => date('c'),
            'standard' => 'Ekspor Data Akun VIST',
            'account' => [
                'name' => (string)$user['name'],
                'email' => (string)$user['email'],
                'whatsapp' => (string)($user['whatsapp'] ?? ''),
                'created_at' => (string)($user['created_at'] ?? ''),
            ],
            'properties' => $uProps->fetchAll() ?: [],
        ];
        log_security_event((int)$user['id'], 'tenant_data_exported', 'self');
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="vist-data-akun-' . date('Y-m-d') . '.json"');
        echo json_encode($exportPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    } elseif ($act === 'delete_my_account') {
        if (($user['role'] ?? '') === 'admin') {
            $flashErr = 'Akun Super Admin tidak dapat dihapus melalui halaman penyewa.';
        } else {
            $confirmPwd = (string)($_POST['confirm_password'] ?? '');
            $confirmChk = !empty($_POST['confirm_erase']);
            $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([(int)$user['id']]);
            $uHash = (string)$uStmt->fetchColumn();
            if (!$confirmChk || $confirmPwd === '' || !password_verify($confirmPwd, $uHash)) {
                $flashErr = 'Kata sandi salah atau persetujuan penghapusan permanen belum dicentang.';
            } else {
                $uploadBase = realpath(__DIR__ . '/uploads') ?: (__DIR__ . '/uploads');
                $phStmt = $pdo->prepare('SELECT pp.file_path FROM property_photos pp INNER JOIN properties p ON p.id = pp.property_id WHERE p.owner_id = ?');
                $phStmt->execute([(int)$user['id']]);
                foreach ($phStmt->fetchAll() as $phRow) {
                    $relP = ltrim((string)($phRow['file_path'] ?? ''), '/');
                    if ($relP !== '' && str_starts_with($relP, 'uploads/')) {
                        $absP = realpath(__DIR__ . '/' . $relP);
                        if ($absP && str_starts_with($absP, $uploadBase) && is_file($absP)) {
                            @unlink($absP);
                        }
                    }
                }
                $pdo->prepare('DELETE pp FROM property_photos pp INNER JOIN properties p ON p.id = pp.property_id WHERE p.owner_id = ?')->execute([(int)$user['id']]);
                $pdo->prepare('DELETE FROM properties WHERE owner_id = ?')->execute([(int)$user['id']]);
                try { $pdo->prepare('DELETE FROM user_totp WHERE user_id = ?')->execute([(int)$user['id']]); } catch (Throwable $e) {}
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([(int)$user['id']]);
                log_security_event(null, 'tenant_self_deleted', 'uid=' . (int)$user['id']);
                $_SESSION = [];
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_destroy();
                }
                header('Location: /?account_deleted=1');
                exit;
            }
        }
    } elseif ($act === 'delete_property') {
        $propId = (int)($_POST['property_id'] ?? 0);
        require_owned_property($propId, (int)$user['id']);
        $del = $pdo->prepare('DELETE FROM properties WHERE id = ? AND owner_id = ?');
        $del->execute([$propId, (int)$user['id']]);
        log_security_event((int)$user['id'], 'property_deleted', 'id=' . $propId);
        $flashOk = 'Iklan properti berhasil dihapus.';
    } elseif ($act === 'submit_verification') {
        $propId = (int)($_POST['property_id'] ?? 0);
        $gpsCoords = trim((string)($_POST['gps_coords'] ?? ''));
        $mapsUrl = trim((string)($_POST['maps_url'] ?? ''));
        $res = submit_property_verification($propId, (int)$user['id'], $_FILES['verify_photo'] ?? [], $gpsCoords, $mapsUrl);
        if (!empty($res['ok'])) {
            $flashOk = 'Bukti verifikasi terkirim (kode ' . $res['code'] . '). Menunggu peninjauan admin tanpa perlu KTP atau video call.';
        } else {
            $flashErr = (string)($res['error'] ?? 'Gagal mengirim bukti verifikasi.');
        }
    } elseif ($act === 'owner_reply_inquiry') {
        $inqId = (int)($_POST['inquiry_id'] ?? 0);
        $replyTxt = (string)($_POST['owner_reply'] ?? '');
        $res = owner_reply_inquiry($pdo, (int)$user['id'], (string)$user['name'], $inqId, $replyTxt);
        if (!empty($res['ok'])) {
            $flashOk = 'Balasan pribadi berhasil dikirim ke calon penyewa.';
        } else {
            $flashErr = (string)($res['error'] ?? 'Gagal mengirim balasan.');
        }
    } elseif ($act === 'owner_status_inquiry') {
        $inqId = (int)($_POST['inquiry_id'] ?? 0);
        $newSt = (string)($_POST['new_status'] ?? 'closed');
        $res = owner_update_inquiry_status($pdo, (int)$user['id'], $inqId, $newSt);
        if (!empty($res['ok'])) {
            $flashOk = $newSt === 'closed' ? 'Percakapan ditandai selesai.' : 'Status percakapan diperbarui.';
        } else {
            $flashErr = (string)($res['error'] ?? 'Gagal memperbarui status percakapan.');
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM properties WHERE owner_id = ? ORDER BY created_at DESC');
$stmt->execute([(int)$user['id']]);
$myProps = $stmt->fetchAll();

$totalViews = 0;
$totalWa = 0;
$photosByProp = [];
$verifyByProp = [];
$ownedPropIds = [];
foreach ($myProps as $mp) {
    $pid = (int)$mp['id'];
    $ownedPropIds[] = $pid;
    $photosByProp[$pid] = [];
    $totalViews += (int)$mp['views_count'];
    $totalWa += (int)$mp['wa_clicks'];
    $verifyByProp[$pid] = get_or_create_property_verification($pid, (int)$user['id']);
}
if (!empty($ownedPropIds)) {
    $inPlaceholders = implode(',', array_fill(0, count($ownedPropIds), '?'));
    $psBatch = $pdo->prepare("SELECT property_id, id, file_path, is_cover FROM property_photos WHERE property_id IN ($inPlaceholders) ORDER BY is_cover DESC, id ASC");
    $psBatch->execute($ownedPropIds);
    foreach ($psBatch->fetchAll() as $phRow) {
        $photosByProp[(int)$phRow['property_id']][] = $phRow;
    }
}

$totalPhotosOwned = 0;
foreach ($photosByProp as $pl) {
    $totalPhotosOwned += count($pl);
}
$maxPhotosPerProp = (int)($cfg['max_photos_per_property'] ?? 6);
$maxPhotosPerOwner = (int)($cfg['max_photos_per_owner'] ?? 30);
$maxUploadBytes = (int)($cfg['max_upload_bytes'] ?? (3 * 1024 * 1024));
$maxUploadMbLabel = rtrim(rtrim(number_format($maxUploadBytes / (1024 * 1024), 1, '.', ''), '0'), '.');

$myInquiries = list_owner_inquiries($pdo, (int)$user['id'], 40);
$unreadInquiries = 0;
foreach ($myInquiries as $mi) {
    if ((int)($mi['unread_for_owner'] ?? 0) === 1) {
        $unreadInquiries++;
    }
}
$inqDurMap = inquiry_allowed_durations('id');

$ownerAnalytics = get_owner_analytics_14d($pdo, (int)$user['id'], $myProps, $myInquiries);
$hasPaidAnalytics = (($user['role'] ?? '') === 'admin');
foreach ($myProps as $mpCheck) {
    $tCheck = normalize_plan_tier((string)($mpCheck['plan_tier'] ?? ''), (int)($mpCheck['is_featured'] ?? 0));
    $limCheck = property_plan_limits($tCheck);
    if (!empty($limCheck['allow_analytics_14d'])) {
        $hasPaidAnalytics = true;
        break;
    }
}
$editRoomTiers = $editProp ? get_property_room_tiers($pdo, (int)$editProp['id']) : [];

$acProvinces = [
    'Aceh','Sumatera Utara','Sumatera Barat','Riau','Kepulauan Riau','Jambi','Sumatera Selatan','Bangka Belitung','Bengkulu','Lampung',
    'DKI Jakarta','Banten','Jawa Barat','Jawa Tengah','DI Yogyakarta','Jawa Timur',
    'Bali','Nusa Tenggara Barat','Nusa Tenggara Timur',
    'Kalimantan Barat','Kalimantan Tengah','Kalimantan Selatan','Kalimantan Timur','Kalimantan Utara',
    'Sulawesi Utara','Gorontalo','Sulawesi Tengah','Sulawesi Barat','Sulawesi Selatan','Sulawesi Tenggara',
    'Maluku','Maluku Utara','Papua','Papua Barat','Papua Selatan','Papua Tengah','Papua Pegunungan','Papua Barat Daya'
];
$acCitiesMap = [
    'Tangerang' => 'Banten', 'Tangerang Selatan' => 'Banten', 'Serang' => 'Banten', 'Cilegon' => 'Banten',
    'Jakarta Selatan' => 'DKI Jakarta', 'Jakarta Pusat' => 'DKI Jakarta', 'Jakarta Barat' => 'DKI Jakarta', 'Jakarta Timur' => 'DKI Jakarta', 'Jakarta Utara' => 'DKI Jakarta',
    'Bandung' => 'Jawa Barat', 'Bekasi' => 'Jawa Barat', 'Depok' => 'Jawa Barat', 'Bogor' => 'Jawa Barat', 'Cimahi' => 'Jawa Barat', 'Cirebon' => 'Jawa Barat', 'Karawang' => 'Jawa Barat',
    'Semarang' => 'Jawa Tengah', 'Solo' => 'Jawa Tengah', 'Surakarta' => 'Jawa Tengah', 'Purwokerto' => 'Jawa Tengah', 'Magelang' => 'Jawa Tengah', 'Wonosobo' => 'Jawa Tengah',
    'Yogyakarta' => 'DI Yogyakarta', 'Sleman' => 'DI Yogyakarta', 'Bantul' => 'DI Yogyakarta', 'Kulon Progo' => 'DI Yogyakarta', 'Gunungkidul' => 'DI Yogyakarta',
    'Surabaya' => 'Jawa Timur', 'Malang' => 'Jawa Timur', 'Sidoarjo' => 'Jawa Timur', 'Batu' => 'Jawa Timur', 'Jember' => 'Jawa Timur', 'Banyuwangi' => 'Jawa Timur',
    'Badung' => 'Bali', 'Denpasar' => 'Bali', 'Gianyar' => 'Bali', 'Tabanan' => 'Bali',
    'Medan' => 'Sumatera Utara', 'Padang' => 'Sumatera Barat', 'Palembang' => 'Sumatera Selatan', 'Pekanbaru' => 'Riau', 'Batam' => 'Kepulauan Riau', 'Bandar Lampung' => 'Lampung',
    'Makassar' => 'Sulawesi Selatan', 'Manado' => 'Sulawesi Utara', 'Balikpapan' => 'Kalimantan Timur', 'Samarinda' => 'Kalimantan Timur', 'Pontianak' => 'Kalimantan Barat', 'Banjarmasin' => 'Kalimantan Selatan',
    'Mataram' => 'Nusa Tenggara Barat', 'Lombok Tengah' => 'Nusa Tenggara Barat', 'Labuan Bajo' => 'Nusa Tenggara Timur', 'Jayapura' => 'Papua'
];
$acLandmarks = [];
try {
    foreach ($pdo->query('SELECT DISTINCT province, city, landmark FROM locations ORDER BY city ASC LIMIT 200')->fetchAll() as $lr) {
        $lp = trim((string)($lr['province'] ?? ''));
        $lc = trim((string)($lr['city'] ?? ''));
        $ll = trim((string)($lr['landmark'] ?? ''));
        if ($lp !== '' && !in_array($lp, $acProvinces, true)) {
            $acProvinces[] = $lp;
        }
        if ($lc !== '' && $lp !== '') {
            $acCitiesMap[$lc] = $lp;
        }
        if ($ll !== '') {
            $acLandmarks[$ll] = true;
        }
    }
} catch (Throwable $e) {
}
ksort($acCitiesMap);
$acLandmarkList = array_keys($acLandmarks);

$cfRange = (string)($_GET['range'] ?? '7d');
$cfTotpActive = false;
try {
    $tChk = $pdo->prepare('SELECT is_enabled FROM user_totp WHERE user_id = ? LIMIT 1');
    $tChk->execute([(int)$user['id']]);
    $cfTotpActive = (bool)($tChk->fetchColumn() ?: false);
} catch (Throwable $e) {
}
$cfData = vist_owner_cf_dashboard_data($pdo, $user, $myProps, $myInquiries, $cfTotpActive, $cfRange);

$logStmt = $pdo->prepare('SELECT event_type, ip_address, detail, created_at FROM security_logs WHERE user_id = ? AND event_type NOT LIKE "admin_%" ORDER BY id DESC LIMIT 8');
$logStmt->execute([(int)$user['id']]);
$recentLogs = $logStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => 'Dashboard Pemilik - VIST',
    'description' => 'Kelola iklan hunian, perbarui detail properti, pantau pesan WhatsApp, dan unggah foto.',
    'canonical' => seo_base_url() . '/dashboard.php',
    'robots' => 'noindex, nofollow',
]) ?>
<style>
.cat-mode-pills{display:flex;gap:8px;overflow-x:auto;padding:2px 2px 10px;margin:0 0 12px;-webkit-overflow-scrolling:touch;scrollbar-width:none}
.cat-mode-pills::-webkit-scrollbar{display:none}
.cat-mode-pill{flex:0 0 auto;padding:8px 14px;border-radius:999px;border:1.5px solid var(--line);background:var(--surface);color:var(--ink);font-size:.86rem;font-weight:700;cursor:pointer;transition:background .15s,border-color .15s,color .15s}
.cat-mode-pill:hover{border-color:var(--accent)}
.cat-mode-pill.is-active{background:var(--accent);border-color:var(--accent);color:#fff}
.tier-price-3col .hidden{display:none!important}
.cf-topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 16px;border-radius:16px;border:1px solid var(--line);background:var(--surface);margin-bottom:16px}
.cf-range-group{display:inline-flex;gap:4px;padding:4px;border-radius:999px;background:rgba(15,23,42,.06);border:1px solid var(--line)}
.cf-range-btn{padding:6px 12px;border-radius:999px;font-size:.8rem;font-weight:700;text-decoration:none;color:var(--muted);transition:background .15s,color .15s}
.cf-range-btn.is-active{background:var(--accent);color:#fff}
.cf-kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(168px,1fr));gap:12px;margin-bottom:18px}
.cf-kpi-card{padding:14px 16px;border-radius:14px;border:1px solid var(--line);background:var(--surface);display:flex;flex-direction:column;gap:4px}
.cf-kpi-label{font-size:.78rem;font-weight:600;color:var(--muted)}
.cf-kpi-val{font-size:1.45rem;font-weight:800;line-height:1.15}
.cf-kpi-sub{font-size:.76rem;color:var(--muted)}
.cf-grid-2{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;margin-top:16px}
.cf-card{padding:16px;border-radius:14px;border:1px solid var(--line);background:var(--surface)}
.cf-card h3{margin:0 0 10px;font-size:.98rem;font-weight:800}
.cf-bar-row{margin-bottom:10px}
.cf-bar-meta{display:flex;justify-content:space-between;font-size:.82rem;margin-bottom:4px}
.cf-bar-track{height:8px;border-radius:999px;background:rgba(148,163,184,.2);overflow:hidden}
.cf-bar-fill{height:100%;border-radius:999px;background:var(--accent)}
.cf-rec-item{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;border:1px solid var(--line);margin-bottom:8px;flex-wrap:wrap}
.cf-dot{display:inline-block;width:9px;height:9px;border-radius:999px;margin-right:5px}

</style>
</head>
<body>
<a class="skip-link" href="#mainContent">Lewati ke konten utama</a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span>VIST</span></a>
    <div class="nav-actions">
      <?php if (($user['role'] ?? '') === 'admin'): ?>
        <a class="btn btn-primary btn-sm" href="/<?= e((string)($cfg['admin_secret_slug'] ?? 'v-ctrl-9x7k2m')) ?>">Panel Admin</a>
      <?php endif; ?>
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
      <a class="btn btn-sm" href="/"><?= $lang === 'en' ? 'Directory' : 'Direktori' ?></a>
      <form method="post" action="/keluar" style="margin:0;">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit"><?= $lang === 'en' ? 'Sign Out' : 'Keluar' ?></button>
      </form>
    </div>
  </div>
</header>

<main id="mainContent" class="container section">
<?php if (!empty($ownerExpiringPlans)):
  $monCfgDash = cms_get_monetization_settings($pdo);
  $adminWaDash = preg_replace('/\D+/', '', (string)($monCfgDash['sponsor_whatsapp'] ?? '62895422877128')) ?: '62895422877128';
?>
<section class="panel" style="margin-bottom:18px;border:1.5px solid #d97706;background:rgba(245,158,11,.08);" role="status">
  <strong style="display:block;margin-bottom:6px;color:#b45309;">Pengingat Masa Aktif &amp; Konfirmasi Pembayaran Paket</strong>
  <?php foreach ($ownerExpiringPlans as $oep):
    $oTier = ((string)$oep['plan_tier'] === 'pro') ? 'Pro Video' : 'Sorotan';
    $oDays = (int)($oep['days_left'] ?? 0);
    $oPurge = max(0, (int)($oep['days_to_purge'] ?? 0));
    $oDate = date('d-m-Y', strtotime((string)$oep['plan_expires_at']));
    $oGrace = ($oDays < 0);
    $renewMsg = "Halo Admin VIST, saya ingin konfirmasi pembayaran / perpanjangan paket " . $oTier . " (30 hari) untuk properti \"" . $oep['title'] . "\" (jatuh tempo " . $oDate . ").";
  ?>
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:6px;">
    <span style="font-size:.88rem;<?= $oGrace ? 'color:#b91c1c;font-weight:600;' : '' ?>">
      <?php if ($oGrace): ?>
        PERINGATAN H+7: Paket <strong><?= e($oTier) ?></strong> untuk <strong><?= e((string)$oep['title']) ?></strong> telah jatuh tempo (<?= e($oDate) ?>) dan diturunkan sementara. Konfirmasi pembayaran dalam <strong><?= $oPurge ?> hari</strong> agar iklan &amp; akun tidak terhapus serta diblokir permanen otomatis.
      <?php else: ?>
        Paket <strong><?= e($oTier) ?></strong> untuk <strong><?= e((string)$oep['title']) ?></strong> berakhir dalam <strong><?= $oDays ?> hari</strong> (<?= e($oDate) ?>). Jika belum dikonfirmasi hingga H+7 setelah jatuh tempo, iklan &amp; akun otomatis dihapus dan diblokir permanen.
      <?php endif; ?>
    </span>
    <a class="btn btn-sm btn-primary" href="https://wa.me/<?= e($adminWaDash) ?>?text=<?= rawurlencode($renewMsg) ?>" target="_blank" rel="noopener noreferrer">Konfirmasi via WhatsApp</a>
  </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

  <div class="section-head">
    <div>
      <h1 class="section-title"><?= $lang === 'en' ? 'Hello,' : 'Halo,' ?> <?= e($user['name']) ?></h1>
      <p class="section-sub"><?= $lang === 'en' ? 'Manage your listings, complete stay details, and track WhatsApp inquiries from guests.' : 'Kelola daftar properti, lengkapi informasi hunian, dan pantau pesan WhatsApp calon tamu.' ?></p>
    </div>
  </div>

  <div class="stat-row is-4">
    <div class="stat-card">
      <div class="stat-label"><?= $lang === 'en' ? 'Active Listings' : 'Total Properti Aktif' ?></div>
      <div class="stat-val"><?= count($myProps) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Total Dilihat</div>
      <div class="stat-val"><?= $totalViews ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Klik Tombol WhatsApp</div>
      <div class="stat-val" style="color:var(--ok);"><?= $totalWa ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Pesan Pribadi Masuk</div>
      <div class="stat-val" style="color:var(--accent);"><?= count($myInquiries) ?><?php if ($unreadInquiries > 0): ?> <span class="pill pill-ok" style="font-size:.72rem;vertical-align:middle;"><?= $unreadInquiries ?> Baru</span><?php endif; ?></div>
    </div>
  </div>

  <nav class="dash-quick-nav" aria-label="Navigasi cepat dashboard pemilik">
    <a class="chip" href="#analitikPemilik">Analitik 14 Hari</a>
    <a class="chip" href="#kotakMasukPemilik">Kotak Masuk Pribadi<?= $unreadInquiries > 0 ? ' (' . $unreadInquiries . ')' : '' ?></a>
    <a class="chip" href="#formPropertiPemilik"><?= $editProp ? 'Edit Properti' : 'Pasang Iklan Baru' ?></a>
    <a class="chip" href="#daftarPropertiPemilik">Properti Saya (<?= count($myProps) ?>)</a>
    <a class="chip" href="#profilPemilik">Profil &amp; Sandi</a>
    <a class="chip" href="#keamananAkunPemilik">Keamanan Akun</a>
    <a class="chip" href="#privasiAkunPemilik">Privasi &amp; Hak Data</a>
    <a class="chip" href="/#pasangIklanSorotan">Tingkatkan ke Iklan Sorotan</a>
  </nav>

  <?php if ($flashOk !== ''): ?><div class="alert alert-ok"><?= e($flashOk) ?></div><?php endif; ?>
  <?php if ($flashErr !== ''): ?><div class="alert alert-err"><?= e($flashErr) ?></div><?php endif; ?>


  <section id="cfControlCenter" style="margin-bottom:26px;" aria-labelledby="cfCenterHeading">
    <div class="cf-topbar">
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span class="pill pill-ok"><?= $lang === 'en' ? 'Active Account' : 'Akun Aktif' ?></span>
          <span class="pill" style="<?= $cfTotpActive ? 'background:rgba(16,185,129,.15);color:#10b981;' : 'background:rgba(245,158,11,.15);color:#d97706;' ?>"><?= $cfTotpActive ? ($lang === 'en' ? '2FA Protected' : '2FA Aktif') : ($lang === 'en' ? '2FA Not Set' : '2FA Belum Aktif') ?></span>
          <span class="small" style="color:var(--muted);"><?= (int)$cfData['published_count'] ?>/<?= count($myProps) ?> <?= $lang === 'en' ? 'Published' : 'Tayang' ?> &middot; <?= (int)$cfData['verified_count'] ?> <?= $lang === 'en' ? 'Verified' : 'Terverifikasi' ?></span>
        </div>
        <h2 id="cfCenterHeading" class="section-title" style="font-size:1.22rem;margin:6px 0 2px;"><?= $lang === 'en' ? 'Owner Traffic, SEO & Security Control Center' : 'Pusat Kontrol Trafik, SEO & Keamanan Pemilik' ?></h2>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <div class="cf-range-group" role="group" aria-label="<?= $lang === 'en' ? 'Time range' : 'Rentang waktu' ?>">
          <?php foreach (['24h' => ($lang === 'en' ? '24H' : '24 Jam'), '7d' => ($lang === 'en' ? '7D' : '7 Hari'), '30d' => ($lang === 'en' ? '30D' : '30 Hari'), 'all' => ($lang === 'en' ? 'All' : 'Semua')] as $rk => $rl): ?>
            <a class="cf-range-btn <?= $cfData['range'] === $rk ? 'is-active' : '' ?>" href="?range=<?= e($rk) ?>#cfControlCenter"><?= e($rl) ?></a>
          <?php endforeach; ?>
        </div>
        <form method="post" action="/dashboard" style="margin:0;" data-no-auto-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="export_owner_csv">
          <button class="btn btn-sm" type="submit"><?= $lang === 'en' ? 'Export CSV' : 'Ekspor CSV' ?></button>
        </form>
      </div>
    </div>

    <div class="cf-kpi-grid">
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'Human Pageviews' : 'Tayangan Pengunjung' ?></div>
        <div class="cf-kpi-val" style="color:var(--accent);"><?= number_format((int)$cfData['human_views']) ?></div>
        <div class="cf-kpi-sub"><?= $lang === 'en' ? 'All-time:' : 'Total semua:' ?> <?= number_format((int)$cfData['all_time_views']) ?>&times;</div>
      </div>
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'Unique Visitors' : 'Pengunjung Unik' ?></div>
        <div class="cf-kpi-val"><?= number_format((int)$cfData['unique_visitors']) ?></div>
        <div class="cf-kpi-sub"><?= number_format((int)$cfData['sessions']) ?> <?= $lang === 'en' ? 'active sessions' : 'sesi kunjungan' ?></div>
      </div>
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'WhatsApp & Map Clicks' : 'Klik WhatsApp & Peta' ?></div>
        <div class="cf-kpi-val" style="color:var(--ok);"><?= number_format((int)$cfData['all_time_wa'] + (int)$cfData['all_time_map']) ?></div>
        <div class="cf-kpi-sub">WA: <?= (int)$cfData['all_time_wa'] ?> &middot; <?= $lang === 'en' ? 'Maps' : 'Peta' ?>: <?= (int)$cfData['all_time_map'] ?> &middot; CTR <?= number_format((float)$cfData['intent_rate_pct'], 1) ?>%</div>
      </div>
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'Inbox & Reply Rate' : 'Pesan Masuk & Balasan' ?></div>
        <div class="cf-kpi-val"><?= (int)$cfData['total_inquiries'] ?></div>
        <div class="cf-kpi-sub"><?= number_format((float)$cfData['reply_rate_pct'], 1) ?>% <?= $lang === 'en' ? 'replied' : 'terbalas' ?></div>
      </div>
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'Listing SEO Health' : 'Skor Kesehatan & SEO' ?></div>
        <div class="cf-kpi-val" style="color:<?= (int)$cfData['avg_health_score'] >= 75 ? '#10b981' : ((int)$cfData['avg_health_score'] >= 50 ? '#f59e0b' : '#ef4444') ?>;"><?= (int)$cfData['avg_health_score'] ?>/100</div>
        <div class="cf-kpi-sub"><?= $lang === 'en' ? 'Photos, map, verified' : 'Foto, peta & verifikasi' ?></div>
      </div>
      <div class="cf-kpi-card">
        <div class="cf-kpi-label"><?= $lang === 'en' ? 'Search Crawlers & Security' : 'Indeksasi Bot & Keamanan' ?></div>
        <div class="cf-kpi-val" style="color:#818cf8;"><?= number_format((int)$cfData['bot_crawls']) ?></div>
        <div class="cf-kpi-sub"><?= $lang === 'en' ? 'Security score:' : 'Skor keamanan:' ?> <?= (int)$cfData['security_score'] ?>/100</div>
      </div>
    </div>

    <div class="cf-card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <h3 style="margin:0;"><?= $lang === 'en' ? 'Traffic & Indexing Trend' : 'Grafik Tren Trafik & Indeksasi' ?></h3>
        <div class="small" style="display:flex;gap:12px;flex-wrap:wrap;color:var(--muted);">
          <span><i class="cf-dot" style="background:#0D9488;"></i><?= $lang === 'en' ? 'Human Views' : 'Tayangan Manusia' ?></span>
          <span><i class="cf-dot" style="background:#F59E0B;"></i><?= $lang === 'en' ? 'Unique Visitors' : 'Pengunjung Unik' ?></span>
          <span><i class="cf-dot" style="background:#818CF8;"></i><?= $lang === 'en' ? 'Search Bots' : 'Bot Mesin Pencari' ?></span>
        </div>
      </div>
      <?= vist_owner_cf_render_svg_chart($cfData['series'], $lang) ?>
    </div>

    <div class="cf-grid-2">
      <div class="cf-card">
        <h3><?= $lang === 'en' ? 'Traffic Sources' : 'Sumber Trafik Pengunjung' ?></h3>
        <?php
        $srcTotal = max(1, array_sum($cfData['sources']));
        $srcLabels = $lang === 'en'
            ? ['organic' => 'Organic Search', 'social' => 'Social Media', 'direct' => 'Direct Visit', 'referral' => 'Referral Links']
            : ['organic' => 'Pencarian Organik (Google)', 'social' => 'Media Sosial', 'direct' => 'Kunjungan Langsung', 'referral' => 'Tautan Rujukan'];
        foreach ($cfData['sources'] as $sk => $sv):
            $spct = round(($sv / $srcTotal) * 100, 1);
        ?>
          <div class="cf-bar-row">
            <div class="cf-bar-meta"><span><?= e($srcLabels[$sk] ?? $sk) ?></span><strong><?= (int)$sv ?> (<?= $spct ?>%)</strong></div>
            <div class="cf-bar-track"><div class="cf-bar-fill" style="width:<?= min(100, $spct) ?>%;"></div></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="cf-card">
        <h3><?= $lang === 'en' ? 'Visitor Devices' : 'Perangkat Pengunjung' ?></h3>
        <?php
        $devTotal = max(1, array_sum($cfData['devices']));
        $devLabels = $lang === 'en'
            ? ['mobile' => 'Mobile Phones', 'desktop' => 'Desktop / Laptop', 'tablet' => 'Tablets']
            : ['mobile' => 'Ponsel (Mobile)', 'desktop' => 'Komputer / Laptop', 'tablet' => 'Tablet'];
        foreach ($cfData['devices'] as $dk => $dv):
            $dpct = round(($dv / $devTotal) * 100, 1);
        ?>
          <div class="cf-bar-row">
            <div class="cf-bar-meta"><span><?= e($devLabels[$dk] ?? $dk) ?></span><strong><?= (int)$dv ?> (<?= $dpct ?>%)</strong></div>
            <div class="cf-bar-track"><div class="cf-bar-fill" style="width:<?= min(100, $dpct) ?>%;background:#F59E0B;"></div></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="cf-card">
        <h3><?= $lang === 'en' ? 'Top Referrers' : 'Domain Perujuk Teratas' ?></h3>
        <?php if (empty($cfData['top_referrers'])): ?>
          <div class="small" style="color:var(--muted);"><?= $lang === 'en' ? 'No referrer data in this window yet.' : 'Belum ada data perujuk pada rentang waktu ini.' ?></div>
        <?php else: ?>
          <?php
          $maxRef = max(1, (int)($cfData['top_referrers'][0]['cnt'] ?? 1));
          foreach ($cfData['top_referrers'] as $rf):
              $rcnt = (int)($rf['cnt'] ?? 0);
              $rpct = round(($rcnt / $maxRef) * 100);
          ?>
            <div class="cf-bar-row">
              <div class="cf-bar-meta"><span style="word-break:break-all;"><?= e((string)$rf['ref_dom']) ?></span><strong><?= $rcnt ?>&times;</strong></div>
              <div class="cf-bar-track"><div class="cf-bar-fill" style="width:<?= min(100, $rpct) ?>%;background:#10B981;"></div></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="cf-card">
        <h3><?= $lang === 'en' ? 'Search Engine Indexing (Bots)' : 'Indeksasi Mesin Pencari (Crawler)' ?></h3>
        <?php if (empty($cfData['top_bots'])): ?>
          <div class="small" style="color:var(--muted);"><?= $lang === 'en' ? 'No crawler visits recorded in this window yet.' : 'Belum ada kunjungan bot mesin pencari pada rentang waktu ini.' ?></div>
        <?php else: ?>
          <?php
          $maxBot = max(1, (int)($cfData['top_bots'][0]['cnt'] ?? 1));
          foreach ($cfData['top_bots'] as $bt):
              $bcnt = (int)($bt['cnt'] ?? 0);
              $bpct = round(($bcnt / $maxBot) * 100);
          ?>
            <div class="cf-bar-row">
              <div class="cf-bar-meta"><span><?= e((string)$bt['bname']) ?></span><strong><?= $bcnt ?>&times;</strong></div>
              <div class="cf-bar-track"><div class="cf-bar-fill" style="width:<?= min(100, $bpct) ?>%;background:#818CF8;"></div></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($cfData['prop_matrix'])): ?>
      <div class="cf-card" style="margin-top:16px;">
        <h3><?= $lang === 'en' ? 'Property Performance & SEO Health Matrix' : 'Matriks Performa & Skor SEO Per Properti' ?></h3>
        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;">
          <table class="owner-perf-table" style="min-width:600px;">
            <thead>
              <tr>
                <th><?= $lang === 'en' ? 'Listing' : 'Properti' ?></th>
                <th><?= $lang === 'en' ? 'Views' : 'Tayangan' ?></th>
                <th>WA</th>
                <th><?= $lang === 'en' ? 'Maps' : 'Peta' ?></th>
                <th><?= $lang === 'en' ? 'Inbox' : 'Pesan' ?></th>
                <th>CTR</th>
                <th><?= $lang === 'en' ? 'SEO Score' : 'Skor SEO' ?></th>
                <th><?= $lang === 'en' ? 'Action' : 'Aksi' ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($cfData['prop_matrix'] as $pm):
                $hs = (int)$pm['health_score'];
                $hCol = $hs >= 75 ? '#10b981' : ($hs >= 50 ? '#f59e0b' : '#ef4444');
              ?>
                <tr>
                  <td>
                    <a href="/properti/<?= e($pm['slug']) ?>" style="font-weight:700;text-decoration:underline;"><?= e($pm['title']) ?></a>
                    <div class="small" style="color:var(--muted);"><?= (int)$pm['photos'] ?> foto &middot; <?= $pm['is_verified'] ? ($lang === 'en' ? 'Verified' : 'Terverifikasi') : ($lang === 'en' ? 'Unverified' : 'Belum Verifikasi') ?></div>
                  </td>
                  <td><?= number_format((int)$pm['views']) ?>&times;</td>
                  <td style="color:var(--ok);font-weight:700;"><?= (int)$pm['wa'] ?></td>
                  <td><?= (int)$pm['map'] ?></td>
                  <td><?= (int)$pm['inquiries'] ?></td>
                  <td><strong><?= number_format((float)$pm['ctr_pct'], 1) ?>%</strong></td>
                  <td style="min-width:110px;">
                    <div style="display:flex;align-items:center;gap:6px;">
                      <strong style="color:<?= $hCol ?>;font-size:.82rem;"><?= $hs ?>%</strong>
                      <div class="cf-bar-track" style="flex:1;"><div class="cf-bar-fill" style="width:<?= $hs ?>%;background:<?= $hCol ?>;"></div></div>
                    </div>
                  </td>
                  <td><a class="btn btn-sm" href="/dashboard?edit=<?= (int)$pm['id'] ?>#formPropertiPemilik"><?= $lang === 'en' ? 'Optimize' : 'Optimalkan' ?></a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($cfData['recommendations'])): ?>
      <div class="cf-card" style="margin-top:16px;">
        <h3><?= $lang === 'en' ? 'Recommended Actions & Optimization' : 'Rekomendasi Optimasi & Keamanan' ?></h3>
        <?php foreach ($cfData['recommendations'] as $rec): ?>
          <div class="cf-rec-item">
            <div>
              <div style="font-weight:700;font-size:.9rem;"><?= e($rec['title']) ?></div>
              <div class="small" style="color:var(--muted);"><?= e($rec['desc']) ?></div>
            </div>
            <a class="btn btn-sm btn-primary" href="<?= e($rec['url']) ?>"><?= e($rec['cta']) ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel analytics-owner-panel" id="analitikPemilik" style="margin-bottom:26px;" aria-labelledby="analitikPemilikHeading">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <span class="pill <?= $hasPaidAnalytics ? 'pill-ok' : '' ?>" style="margin-bottom:6px;"><?= $hasPaidAnalytics ? 'Analitik Aktif · 14 Hari Terakhir' : 'Ringkasan Analitik · Paket Gratis' ?></span>
        <h2 id="analitikPemilikHeading" class="section-title" style="font-size:1.22rem;">Analitik Performa Iklan Pemilik</h2>
        <p class="section-sub" style="margin:4px 0 0;">Pantau tren kunjungan, klik WhatsApp, dan rasio konversi tiap unit properti Anda.</p>
      </div>
      <?php if (!$hasPaidAnalytics): ?>
        <a class="btn btn-sm btn-primary" href="/#pasangIklanSorotan">Buka Grafik 14 Hari (Sorotan)</a>
      <?php endif; ?>
    </div>

    <div class="owner-funnel-row">
      <div class="owner-funnel-item">
        <span>Kunjungan 14 Hari</span>
        <strong><?= (int)$ownerAnalytics['sum_14d_views'] ?>×</strong>
      </div>
      <div class="owner-funnel-item">
        <span>Prospek 14 Hari (WA + Pesan)</span>
        <strong style="color:var(--ok);"><?= (int)$ownerAnalytics['sum_14d_leads'] ?></strong>
      </div>
      <div class="owner-funnel-item">
        <span>Rasio Konversi Total</span>
        <strong style="color:var(--accent);"><?= number_format((float)$ownerAnalytics['overall_conversion_pct'], 1) ?>%</strong>
      </div>
      <div class="owner-funnel-item">
        <span>Hari Paling Ramai</span>
        <strong><?= !empty($ownerAnalytics['peak_day']) && (int)$ownerAnalytics['peak_day']['views'] > 0 ? e((string)$ownerAnalytics['peak_day']['label']) . ' (' . (int)$ownerAnalytics['peak_day']['views'] . '×)' : 'Belum ada data' ?></strong>
      </div>
    </div>

    <?php if ($hasPaidAnalytics): ?>
      <div class="owner-chart-box">
        <div class="owner-chart-legend">
          <span><i class="lg-dot is-views"></i> Kunjungan Halaman</span>
          <span><i class="lg-dot is-leads"></i> Klik WA &amp; Pesan Masuk</span>
        </div>
        <?= render_owner_analytics_svg($ownerAnalytics['daily']) ?>
      </div>
    <?php else: ?>
      <div class="owner-chart-locked">
        <p style="margin:0 0 8px;">Grafik tren harian 14 hari tersedia otomatis di paket <strong>Sorotan (Rp35.000/30 hari)</strong> dan <strong>Pro Video (Rp75.000/30 hari)</strong>.</p>
        <a class="btn btn-sm btn-primary" href="/#pasangIklanSorotan">Lihat Perbandingan Paket</a>
      </div>
    <?php endif; ?>

    <?php if (!empty($ownerAnalytics['per_property'])): ?>
      <div class="owner-perf-table-wrap">
        <table class="owner-perf-table">
          <thead>
            <tr>
              <th>Properti</th>
              <th>Kunjungan</th>
              <th>Klik WA</th>
              <th>Pesan</th>
              <th>Konversi</th>
              <th>Ketersediaan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ownerAnalytics['per_property'] as $pp): ?>
              <tr>
                <td><a href="/properti/<?= e($pp['slug']) ?>" style="font-weight:700;text-decoration:underline;"><?= e($pp['title']) ?></a></td>
                <td><?= (int)$pp['views'] ?>×</td>
                <td style="color:var(--ok);font-weight:700;"><?= (int)$pp['wa'] ?></td>
                <td><?= (int)$pp['inquiries'] ?></td>
                <td><strong><?= number_format((float)$pp['conversion_pct'], 1) ?>%</strong></td>
                <td><?= (int)$pp['rooms_available'] > 0 ? (int)$pp['rooms_available'] . ' tersedia' : 'Penuh' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel" id="kotakMasukPemilik" style="margin-bottom:26px;" aria-labelledby="kotakMasukHeading">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;">Interaksi Pribadi · Khusus Properti Anda</span>
        <h2 id="kotakMasukHeading" class="section-title" style="font-size:1.25rem;">Kotak Masuk Calon Penyewa (<?= count($myInquiries) ?>)</h2>
        <p class="section-sub" style="margin:4px 0 0;">Pesan yang dikirim calon penyewa dari halaman properti Anda masuk secara privat ke sini. Balas langsung dari dashboard atau lanjutkan lewat WhatsApp.</p>
      </div>
    </div>

    <?php if (empty($myInquiries)): ?>
      <div class="inq-empty">Belum ada pesan pribadi masuk. Saat pengunjung mengisi formulir <strong>Tanya Langsung ke Pemilik</strong> di halaman properti Anda, percakapan akan muncul di sini.</div>
    <?php else: ?>
      <div class="inq-list">
        <?php foreach ($myInquiries as $iq):
          $iqId = (int)$iq['id'];
          $iqSt = (string)$iq['status'];
          $iqUnread = (int)($iq['unread_for_owner'] ?? 0) === 1;
          $iqWa = sanitize_whatsapp((string)$iq['guest_whatsapp']);
          $iqWaGreet = 'Halo ' . $iq['guest_name'] . ', terima kasih sudah menanyakan ' . $iq['property_title'] . ' di VIST. ';
          $iqWaHref = 'https://wa.me/' . $iqWa . '?text=' . rawurlencode($iqWaGreet);
          $iqStText = match ($iqSt) {
              'replied' => 'Dibalas',
              'closed' => 'Selesai',
              default => 'Baru',
          };
        ?>
        <article class="inq-card<?= $iqUnread ? ' is-unread' : '' ?>">
          <div class="inq-card-head">
            <div>
              <strong><?= e((string)$iq['guest_name']) ?></strong>
              <span class="inq-meta-line">
                Properti: <a href="/properti/<?= e((string)$iq['property_slug']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string)$iq['property_title']) ?></a>
                <?php if (!empty($iq['checkin_date'])): ?> · Masuk: <?= e((string)$iq['checkin_date']) ?><?php endif; ?>
                · <?= e($inqDurMap[(string)$iq['stay_duration']] ?? (string)$iq['stay_duration']) ?>
              </span>
            </div>
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
              <?php if ($iqUnread): ?><span class="pill pill-accent">Belum Dibaca</span><?php endif; ?>
              <span class="pill<?= $iqSt === 'replied' ? ' pill-ok' : '' ?>"><?= e($iqStText) ?></span>
            </div>
          </div>

          <div class="inq-thread">
            <?php foreach ($iq['messages'] as $msg):
              $isOwn = ($msg['sender_role'] ?? '') === 'owner';
            ?>
            <div class="inq-bubble <?= $isOwn ? 'is-owner' : 'is-guest' ?>">
              <div class="inq-bubble-meta">
                <strong><?= e((string)$msg['sender_name']) ?><?= $isOwn ? ' (Anda)' : '' ?></strong>
                <time datetime="<?= e((string)$msg['created_at']) ?>"><?= e(format_date_indo((string)$msg['created_at'])) ?></time>
              </div>
              <p><?= nl2br(e((string)$msg['body'])) ?></p>
            </div>
            <?php endforeach; ?>
          </div>

          <div class="inq-owner-actions">
            <a class="btn btn-wa btn-sm" href="<?= e($iqWaHref) ?>" target="_blank" rel="noopener noreferrer">Balas via WhatsApp (<?= e($iqWa) ?>)</a>
            <form method="post" action="/dashboard#kotakMasukPemilik" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="owner_status_inquiry">
              <input type="hidden" name="inquiry_id" value="<?= $iqId ?>">
              <input type="hidden" name="new_status" value="<?= $iqSt === 'closed' ? 'replied' : 'closed' ?>">
              <button type="submit" class="btn btn-sm"><?= $iqSt === 'closed' ? 'Buka Lagi' : 'Tandai Selesai' ?></button>
            </form>
          </div>

          <?php if ($iqSt !== 'closed'): ?>
          <form method="post" action="/dashboard#kotakMasukPemilik" class="inq-reply-form">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="owner_reply_inquiry">
            <input type="hidden" name="inquiry_id" value="<?= $iqId ?>">
            <label class="stat-label" for="ownerReply_<?= $iqId ?>">Balas langsung di ruang pesan pribadi</label>
            <div class="inq-reply-row">
              <textarea id="ownerReply_<?= $iqId ?>" class="textarea" name="owner_reply" rows="2" maxlength="1000" required placeholder="Tulis balasan ramah, info ketersediaan kamar, atau jadwal survei..."></textarea>
              <button type="submit" class="btn btn-primary btn-sm">Kirim Balasan</button>
            </div>
          </form>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <div class="panel" id="formPropertiPemilik" style="margin-bottom:26px;">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 id="formMainTitle" class="section-title" style="font-size:1.25rem;" data-is-edit="<?= $editProp ? '1' : '0' ?>">
          <?= $editProp ? 'Edit Iklan: ' . e($editProp['title']) : 'Pasang Iklan Hunian Baru' ?>
        </h2>
        <p id="formMainSub" class="section-sub">Setiap iklan baru atau diperbarui langsung tampil di pencarian dan halaman destinasi.</p>
      </div>
      <div style="min-width:170px;">
        <div style="display:flex;justify-content:space-between;font-size:.78rem;font-weight:700;">
          <span>Kelengkapan Info</span><span id="seoScoreText">0%</span>
        </div>
        <div class="seo-meter"><div id="seoScoreFill" class="seo-meter-fill"></div></div>
      </div>
    </div>

    <div id="vistDraftRecoveryBar" class="vist-draft-bar hidden" role="status" aria-live="polite"><span>Draf iklan sebelumnya ditemukan di perangkat ini.</span><div style="display:flex;gap:8px;flex-wrap:wrap;"><button type="button" class="btn btn-sm btn-primary" id="vistRestoreDraftBtn">Pulihkan Draf</button><button type="button" class="btn btn-sm" id="vistDiscardDraftBtn">Hapus Draf</button></div></div>
    <form id="vistOwnerListingForm" method="post" action="/dashboard" style="display:flex;flex-direction:column;gap:12px;">
      <div id="vistDraftStatus" class="vist-draft-status" aria-live="polite"></div>
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="<?= $editProp ? 'update_property' : 'create_property' ?>">
      <?php if ($editProp): ?>
        <input type="hidden" name="property_id" value="<?= (int)$editProp['id'] ?>">
      <?php endif; ?>
      <input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">
      <?php
        $preCat = (string)($_GET['cat'] ?? '');
        $validPreCats = ['kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental', 'olahraga-urban', 'laundry'];
        $curCat = (string)($editProp['category'] ?? (in_array($preCat, $validPreCats, true) ? $preCat : 'kos'));
        $catPillLabels = [
          'kos' => 'Kos',
          'homestay' => 'Homestay',
          'apartemen' => 'Apartemen',
          'penginapan' => 'Penginapan',
          'oleh-oleh' => 'Oleh-Oleh',
          'rental' => 'Rental Kendaraan',
          'olahraga-urban' => 'Olahraga Urban',
          'laundry' => 'Laundry',
        ];
      ?>
      <div>
        <span class="stat-label" style="display:block;margin-bottom:6px;">Pilih 1 Kategori Iklan (Formulir otomatis menyesuaikan khusus kategori ini)</span>
        <div class="cat-mode-pills" id="catModePills" role="tablist" aria-label="Pilih kategori iklan">
          <?php foreach ($catPillLabels as $ck => $cl): ?>
            <button type="button" role="tab" aria-selected="<?= $curCat === $ck ? 'true' : 'false' ?>" class="cat-mode-pill<?= $curCat === $ck ? ' is-active' : '' ?>" data-cat-pick="<?= e($ck) ?>"><?= e($cl) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="grid-2">
        <div class="hidden">
          <label class="stat-label" for="f_category">Kategori</label>
          <select id="f_category" class="select" name="category">
            <option value="kos" <?= $curCat === 'kos' ? 'selected' : '' ?>>Kos</option>
            <option value="homestay" <?= $curCat === 'homestay' ? 'selected' : '' ?>>Homestay</option>
            <option value="apartemen" <?= $curCat === 'apartemen' ? 'selected' : '' ?>>Apartemen</option>
            <option value="penginapan" <?= $curCat === 'penginapan' ? 'selected' : '' ?>>Penginapan</option>
            <option value="oleh-oleh" <?= $curCat === 'oleh-oleh' ? 'selected' : '' ?>>Toko Oleh-Oleh &amp; Kuliner</option>
            <option value="rental" <?= $curCat === 'rental' ? 'selected' : '' ?>>Rental Mobil &amp; Motor</option>
            <option value="olahraga-urban" <?= $curCat === 'olahraga-urban' ? 'selected' : '' ?>>Olahraga Urban</option>
            <option value="laundry" <?= $curCat === 'laundry' ? 'selected' : '' ?>>Laundry &amp; Dry Clean</option>
          </select>
        </div>
        <div>
          <label id="lbl_title" class="stat-label" for="f_title">Judul Properti</label>
          <div class="field-wrap">
            <input id="f_title" class="input" type="text" name="title" required value="<?= e((string)($editProp['title'] ?? '')) ?>" placeholder="Contoh: Vila Tropis Canggu Dekat Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_title" aria-label="Bersihkan isian">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_province">Provinsi</label>
          <div class="field-wrap">
            <input id="f_province" class="input" type="text" name="province" list="dl_provinces" autocomplete="off" required value="<?= e((string)($editProp['province'] ?? '')) ?>" placeholder="Contoh: Bali">
            <button type="button" class="clear-btn hidden" data-clear-target="f_province" aria-label="Bersihkan isian">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_city">Kota / Kabupaten</label>
          <div class="field-wrap">
            <input id="f_city" class="input" type="text" name="city" list="dl_cities" autocomplete="off" data-city-province-map="<?= e(json_encode($acCitiesMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?>" required value="<?= e((string)($editProp['city'] ?? '')) ?>" placeholder="Contoh: Badung">
            <button type="button" class="clear-btn hidden" data-clear-target="f_city" aria-label="Bersihkan isian">×</button>
          </div>
        </div>
        <div>
          <label id="lbl_landmark" class="stat-label" for="f_landmark">Patokan Terdekat (Stasiun, Wisata, atau Kampus)</label>
          <div class="field-wrap">
            <input id="f_landmark" class="input" type="text" name="landmark" list="dl_landmarks" autocomplete="off" required value="<?= e((string)($editProp['landmark'] ?? '')) ?>" placeholder="Contoh: 5 menit ke Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_landmark" aria-label="Bersihkan isian">×</button>
          </div>
        </div>
        <div>
          <label id="lbl_facilities" class="stat-label" for="f_facilities">Fasilitas Hunian (pisahkan dengan koma)</label>
          <div class="field-wrap">
            <input id="f_facilities" class="input" type="text" name="facilities" value="<?= e((string)($editProp['facilities'] ?? '')) ?>" placeholder="AC, WiFi 50Mbps, KM Dalam, Parkir, SNI CHSE">
            <button type="button" class="clear-btn hidden" data-clear-target="f_facilities" aria-label="Bersihkan isian">×</button>
          </div>
          <div class="fac-chip-picker" data-fac-picker="#f_facilities" aria-label="Pilih fasilitas cepat sesuai kategori">
            <?php
              $chipsByGroup = [
                'kos' => ['AC', 'WiFi', 'Kamar Mandi Dalam', 'Kasur', 'Lemari', 'Meja Belajar', 'Parkir Motor', 'Parkir Mobil', 'Dapur Bersama', 'Kulkas', 'CCTV 24 Jam', 'Akses 24 Jam', 'Laundry'],
                'apartemen' => ['Full Furnished', 'AC', 'WiFi', 'Water Heater', 'Dapur & Kompor', 'Kulkas', 'Mesin Cuci', 'Balkon', 'Kolam Renang', 'Gym', 'Kartu Akses', 'Parkir Basement', 'Keamanan 24 Jam'],
                'penginapan' => ['AC', 'WiFi', 'Kamar Mandi Dalam', 'Water Heater', 'Sarapan', 'Parkir Mobil', 'Pemandangan Alam', 'Kolam Renang', 'Dapur', 'Area Santai', 'Check-in Fleksibel', 'Ramah Keluarga'],
                'oleh-oleh' => ['Halal MUI', 'Izin P-IRT / BPOM', 'Kirim Luar Kota', 'Kemasan Vakum', 'Tester Gratis', 'Parkir Bus Wisata', 'Pembayaran QRIS', 'Oleh-Oleh Khas Daerah', 'Batik & Wastra', 'Kopi & Camilan', 'Buka Setiap Hari'],
                'rental' => ['Lepas Kunci', 'Dengan Supir', 'Antar-Jemput Bandara', 'Antar-Jemput Hotel', 'Paket Supir + BBM', 'Mobil Matic', 'Mobil Manual', 'Motor Matic', 'Hiace / Elf Wisata', 'STNK Aktif', 'Asuransi Perjalanan', 'Helm SNI & Jas Hujan'],
                'olahraga-urban' => ['Lapangan Indoor', 'Lapangan Outdoor', 'Lampu Malam', 'Sewa Raket & Bola', 'Ruang Bilas & Loker', 'Parkir Luas', 'Kantin & Kafe', 'Pelatih / Sparring', 'Pembayaran QRIS', 'Akses Kursi Roda'],
                'laundry' => ['Antar-Jemput Gratis', 'Layanan Cepat 4-6 Jam', '1 Mesin 1 Pelanggan', 'Cuci Sepatu & Tas', 'Cuci Jas & Batik', 'Setrika Uap', 'Deterjen Ramah Kulit', 'Perawatan Kain Lembut', 'Pilihan Tanpa Parfum', 'Timbangan Transparan', 'Pembayaran QRIS'],
              ];
              $initFacGroup = match ($curCat) {
                'kos' => 'kos',
                'apartemen' => 'apartemen',
                'homestay', 'penginapan' => 'penginapan',
                default => $curCat,
              };
              foreach ($chipsByGroup as $grpKey => $grpChips):
                foreach ($grpChips as $fChip):
            ?>
              <button type="button" class="chip<?= $grpKey !== $initFacGroup ? ' hidden' : '' ?>" data-fac-group="<?= e($grpKey) ?>" data-fac-add="<?= e($fChip) ?>">+ <?= e($fChip) ?></button>
            <?php endforeach; endforeach; ?>
          </div>
        </div>
        <div class="grid-2" style="gap:10px;">
          <div>
            <label id="lbl_price" class="stat-label" for="f_price">Tarif Sewa (Rp)</label>
            <input id="f_price" class="input" type="number" name="price_amount" min="1000" required value="<?= e((string)($editProp['price_amount'] ?? '')) ?>" placeholder="450000">
          </div>
          <div>
            <label class="stat-label" for="f_unit">Per Satuan</label>
            <?php $defaultUnitByCat = match ($curCat) { 'kos', 'apartemen' => 'bulan', 'oleh-oleh' => 'paket', 'rental' => 'hari', 'olahraga-urban' => 'jam', 'laundry' => 'kg', default => 'malam' }; $curUnit = (string)($editProp['price_unit'] ?? $defaultUnitByCat); ?>
            <select id="f_unit" class="select" name="price_unit">
              <option value="malam" <?= $curUnit === 'malam' ? 'selected' : '' ?>>Malam</option>
              <option value="hari" <?= $curUnit === 'hari' ? 'selected' : '' ?>>Hari (Rental)</option>
              <option value="jam" <?= $curUnit === 'jam' ? 'selected' : '' ?>>Jam (Rental / Olahraga)</option>
              <option value="sesi" <?= $curUnit === 'sesi' ? 'selected' : '' ?>>Sesi / Lapangan (Olahraga)</option>
              <option value="kg" <?= $curUnit === 'kg' ? 'selected' : '' ?>>Kg / Paket (Laundry)</option>
              <option value="paket" <?= $curUnit === 'paket' ? 'selected' : '' ?>>Paket / Box (Oleh-Oleh)</option>
              <option value="bulan" <?= $curUnit === 'bulan' ? 'selected' : '' ?>>Bulan</option>
              <option value="tahun" <?= $curUnit === 'tahun' ? 'selected' : '' ?>>Tahun</option>
            </select>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_wa">Nomor WhatsApp</label>
          <div class="field-wrap">
            <input id="f_wa" class="input" type="tel" name="whatsapp" value="<?= e((string)($editProp['whatsapp'] ?? $user['whatsapp'])) ?>" required>
            <button type="button" class="clear-btn hidden" data-clear-target="f_wa" aria-label="Bersihkan isian">×</button>
          </div>
        </div>
      </div>

      <div id="catRoutePreview" class="cat-route-preview" role="status" aria-live="polite">
        <span class="cat-route-badge" id="catRouteTab">Tab: <?= e(seo_category_label($curCat)) ?></span>
        <span class="cat-route-badge" id="catRoutePrice">Filter Pilih Harga: Menyesuaikan tarif</span>
        <span class="cat-route-badge" id="catRouteCalc">Kalkulator: <?= in_array($curCat, ['kos', 'apartemen'], true) ? 'Sewa Bulanan' : 'Menginap Harian' ?></span>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
          <label id="lbl_description" class="stat-label" for="f_description">Deskripsi Hunian</label>
          <button type="button" id="generateSeoBtn" class="btn btn-sm">Rapikan Deskripsi Otomatis</button>
        </div>
        <textarea id="f_description" class="textarea" name="description" required placeholder="Jelaskan keunggulan unit, akses transportasi, dan aturan hunian..."><?= e((string)($editProp['description'] ?? '')) ?></textarea>
        <div id="seoAssistantStatus" class="stat-label" style="margin-top:4px;"></div>
      </div>

      <?php
        $editTier = $editProp ? normalize_plan_tier((string)($editProp['plan_tier'] ?? ''), (int)($editProp['is_featured'] ?? 0)) : 'free';
        $editLim = property_plan_limits((($user['role'] ?? '') === 'admin') ? 'pro' : $editTier);
        $maxTiersAllowed = (int)($editLim['max_tiers'] ?? 2);
        $curGender = (string)($editProp['kos_gender'] ?? 'campur');
        $curElec = (string)($editProp['electricity_mode'] ?? 'token');
      ?>
      <div class="suite-fieldset">
        <div class="suite-fieldset-head">
          <strong id="suiteSpecHeading">Spesifikasi &amp; Aturan Hunian (Tampil di Bagian Atas Halaman)</strong>
          <small class="stat-label" id="suiteSpecSub">Otomatis menyesuaikan tab Kos, Apartemen, Homestay, atau Penginapan.</small>
        </div>
        <div class="grid-2" style="gap:12px;">
          <div id="wrap_kos_gender">
            <label class="stat-label" for="f_kos_gender" id="lbl_kos_gender">Jenis Hunian / Kos</label>
            <select id="f_kos_gender" class="select" name="kos_gender">
              <option value="campur" <?= $curGender === 'campur' ? 'selected' : '' ?>>Kos Campur</option>
              <option value="putra" <?= $curGender === 'putra' ? 'selected' : '' ?>>Kos Putra</option>
              <option value="putri" <?= $curGender === 'putri' ? 'selected' : '' ?>>Kos Putri</option>
            </select>
          </div>
          <div class="grid-2" style="gap:10px;">
            <div>
              <label class="stat-label" for="f_rooms_avail" id="lbl_rooms_avail">Sisa Kamar</label>
              <input id="f_rooms_avail" class="input" type="number" name="rooms_available" min="0" max="999" value="<?= (int)($editProp['rooms_available'] ?? 2) ?>">
            </div>
            <div>
              <label class="stat-label" for="f_room_size" id="lbl_room_size">Ukuran Kamar</label>
              <input id="f_room_size" class="input" type="text" name="room_size" list="dl_room_sizes" maxlength="40" value="<?= e((string)($editProp['room_size'] ?? '')) ?>" placeholder="3 × 3 m">
            </div>
          </div>
          <div id="wrap_elec_mode">
            <label class="stat-label" for="f_elec_mode" id="lbl_elec_mode">Status Listrik</label>
            <select id="f_elec_mode" class="select" name="electricity_mode">
              <option value="token" <?= $curElec === 'token' ? 'selected' : '' ?>>Listrik Token Terpisah</option>
              <option value="termasuk" <?= $curElec === 'termasuk' ? 'selected' : '' ?>>Sudah Termasuk Listrik</option>
              <option value="bulanan" <?= $curElec === 'bulanan' ? 'selected' : '' ?>>Listrik Iuran Bulanan</option>
            </select>
          </div>
          <div id="wrap_deposit_stay" class="grid-2" style="gap:10px;">
            <div>
              <label id="lbl_deposit" class="stat-label" for="f_deposit">Deposit / Jaminan (Rp)</label>
              <input id="f_deposit" class="input" type="number" name="deposit_amount" min="0" step="50000" value="<?= (int)($editProp['deposit_amount'] ?? 0) ?>" placeholder="0 jika tanpa deposit">
            </div>
            <div>
              <label class="stat-label" for="f_min_stay" id="lbl_min_stay">Min. Sewa (Bulan)</label>
              <input id="f_min_stay" class="input" type="number" name="min_stay_months" min="1" max="24" value="<?= max(1, (int)($editProp['min_stay_months'] ?? 1)) ?>">
            </div>
          </div>
          <div>
            <label class="stat-label" for="f_curfew" id="lbl_curfew">Aturan Jam Malam / Akses</label>
            <input id="f_curfew" class="input" type="text" name="curfew_rule" list="dl_curfew_rules" maxlength="80" value="<?= e((string)($editProp['curfew_rule'] ?? 'Akses 24 Jam')) ?>" placeholder="Akses 24 Jam">
          </div>
          <div>
            <label class="stat-label" for="f_maps_url">Tautan Google Maps Lokasi (Opsional)</label>
            <input id="f_maps_url" class="input" type="url" name="maps_url" maxlength="500" value="<?= e((string)($editProp['maps_url'] ?? '')) ?>" placeholder="https://maps.app.goo.gl/...">
          </div>
          <div style="grid-column:1/-1;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
              <label class="stat-label" for="f_lat">Koordinat GPS Akurat (Latitude &amp; Longitude · Opsional)</label>
              <button type="button" class="btn btn-sm" id="geoFillBtn" data-geo-fill>Ambil Lokasi GPS Saya Sekarang</button>
            </div>
            <div class="grid-2" style="gap:10px;">
              <input id="f_lat" class="input" type="text" inputmode="decimal" name="latitude" value="<?= e((string)($editProp['latitude'] ?? '')) ?>" placeholder="Garis Lintang (mis. -6.2654321)">
              <input id="f_lng" class="input" type="text" inputmode="decimal" name="longitude" value="<?= e((string)($editProp['longitude'] ?? '')) ?>" placeholder="Garis Bujur (mis. 106.6234567)">
            </div>
            <small id="geoFillStatus" class="stat-label">Jika berdiri di lokasi kos/apartemen, ketuk tombol GPS agar rute Google Maps akurat hingga depan gerbang.</small>
          </div>
        </div>
      </div>

      <div class="suite-fieldset" data-tier-editor data-max-tiers="<?= $maxTiersAllowed ?>">
        <div class="suite-fieldset-head" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
          <div>
            <strong id="tierEditorHeading">Daftar Tipe Kamar / Unit &amp; Harga (Maks. <?= $maxTiersAllowed ?> Tipe · Paket <?= e((string)$editLim['label']) ?>)</strong>
            <small id="tierEditorSub" class="stat-label" style="display:block;">Contoh: Tipe A Non-AC Rp1.000.000/bln, Tipe B AC Rp1.300.000/bln. Otomatis terhubung ke Kalkulator Sewa.</small>
          </div>
          <button type="button" class="btn btn-sm" id="addRoomTierBtn">+ Tambah Tipe Kamar</button>
        </div>
        <div id="roomTierRows" class="tier-editor-rows">
          <?php
            $rowsToRender = !empty($editRoomTiers) ? $editRoomTiers : [[
              'tier_name' => '', 'room_size' => '', 'price_monthly' => '', 'price_daily' => '', 'price_yearly' => '', 'rooms_left' => 1, 'electricity_note' => 'Token terpisah', 'highlights' => ''
            ]];
            foreach ($rowsToRender as $rtRow):
          ?>
          <div class="tier-editor-row">
            <div class="grid-2" style="gap:8px;">
              <input class="input" type="text" name="tier_name[]" maxlength="100" value="<?= e((string)($rtRow['tier_name'] ?? '')) ?>" placeholder="Nama Tipe (mis. Tipe A · Non-AC)">
              <input class="input" type="text" name="tier_size[]" list="dl_room_sizes" maxlength="40" value="<?= e((string)($rtRow['room_size'] ?? '')) ?>" placeholder="Ukuran (mis. 3 × 3 m)">
            </div>
            <div class="tier-price-3col">
              <input class="input" type="number" name="tier_monthly[]" min="0" value="<?= e((string)($rtRow['price_monthly'] ?? '')) ?>" placeholder="Harga/Bulan (Rp)">
              <input class="input" type="number" name="tier_yearly[]" min="0" value="<?= e((string)($rtRow['price_yearly'] ?? '')) ?>" placeholder="Harga/Tahun (opsional)">
              <input class="input" type="number" name="tier_daily[]" min="0" value="<?= e((string)($rtRow['price_daily'] ?? '')) ?>" placeholder="Harga/Malam (opsional)">
            </div>
            <div class="tier-price-3col">
              <input class="input" type="number" name="tier_rooms_left[]" min="0" max="999" value="<?= e((string)($rtRow['rooms_left'] ?? 1)) ?>" placeholder="Sisa kamar">
              <input class="input" type="text" name="tier_elec[]" maxlength="60" value="<?= e((string)($rtRow['electricity_note'] ?? 'Token terpisah')) ?>" placeholder="Listrik (Token / Termasuk)">
              <input class="input" type="text" name="tier_highlights[]" maxlength="255" value="<?= e((string)($rtRow['highlights'] ?? '')) ?>" placeholder="Keunggulan singkat kamar">
            </div>
            <button type="button" class="btn btn-sm tier-remove-btn" data-remove-tier>Hapus Tipe</button>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <datalist id="dl_provinces">
        <?php foreach ($acProvinces as $pr): ?><option value="<?= e($pr) ?>"><?php endforeach; ?>
      </datalist>
      <datalist id="dl_cities">
        <?php foreach (array_keys($acCitiesMap) as $ct): ?><option value="<?= e($ct) ?>"><?php endforeach; ?>
      </datalist>
      <datalist id="dl_landmarks">
        <?php foreach ($acLandmarkList as $lm): ?><option value="<?= e($lm) ?>"><?php endforeach; ?>
      </datalist>
      <datalist id="dl_room_sizes">
        <option value="2.5 × 3 m"><option value="3 × 3 m"><option value="3 × 4 m"><option value="4 × 4 m"><option value="4 × 5 m"><option value="Studio 21 m²"><option value="Studio 24 m²">
      </datalist>
      <datalist id="dl_curfew_rules">
        <option value="Akses 24 Jam"><option value="Akses 24 Jam (bawa kunci gerbang)"><option value="Tamu maksimal pukul 22.00"><option value="Khusus penghuni, bebas 24 jam">
      </datalist>

      <div class="grid-2">
        <div>
          <label class="stat-label" for="f_short_slug">Tautan Singkat Siap Bagikan (Opsional · Gratis)</label>
          <div class="shortlink-input-wrap">
            <span class="shortlink-prefix">vist.my.id/</span>
            <input id="f_short_slug" class="input" type="text" name="short_slug" maxlength="40" pattern="[a-zA-Z0-9_\-]{3,40}" value="<?= e((string)($editProp['short_slug'] ?? '')) ?>" placeholder="kos_a">
          </div>
          <small class="stat-label">Gunakan 3–40 huruf kecil, angka, garis bawah (_), atau tanda hubung (-). Mudah dibagikan ke WhatsApp, bio Instagram, atau spanduk.</small>
        </div>
        <div>
          <label class="stat-label" for="f_youtube_url">Video Tur YouTube Ringan (Khusus Paket Pro Video)</label>
          <input id="f_youtube_url" class="input" type="url" name="youtube_url" maxlength="255" value="<?= e((string)($editProp['youtube_url'] ?? '')) ?>" placeholder="https://youtu.be/xxxxxxxxxxx"<?= $editLim['allow_youtube'] ? '' : ' disabled' ?>>
          <?php if (!$editLim['allow_youtube']): ?>
            <small class="stat-label">Tersedia di paket <strong>Pro Video (Rp75.000/30 hari)</strong>. Video baru dimuat saat diklik agar situs tetap cepat. <a href="/#pasangIklanSorotan" style="color:var(--accent);text-decoration:underline;">Tingkatkan ke Pro</a></small>
          <?php else: ?>
            <small class="stat-label">Tempel tautan YouTube/Shorts. Menggunakan mode ringan youtube-nocookie tanpa memperlambat halaman.</small>
          <?php endif; ?>
        </div>
      </div>

      <label class="consent-box">
        <input type="checkbox" name="listing_legal_ack" value="1" required>
        <span><span id="legalAckText">Saya menyatakan data iklan ini akurat, foto asli bebas pelanggaran hak cipta, dan saya tunduk penuh pada</span> <a href="/syarat-ketentuan#ketentuan-mitra-usaha" target="_blank" rel="noopener noreferrer">Syarat &amp; Ketentuan VIST</a>.</span>
      </label>

      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button id="submitPropBtn" class="btn btn-primary" type="submit"><?= $editProp ? 'Simpan Perubahan' : 'Terbitkan Iklan' ?></button>
        <?php if ($editProp): ?>
          <a class="btn" href="/dashboard">Batal Edit</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <section id="daftarPropertiPemilik" style="margin-bottom:28px;">
    <h2 class="section-title" style="margin-bottom:14px;">Properti Anda (<?= count($myProps) ?>)</h2>
    <?php if (empty($myProps)): ?>
      <div class="panel">Belum ada properti yang diterbitkan.</div>
    <?php else: ?>
      <div class="grid-2">
        <?php foreach ($myProps as $p):
          $pPhotos = $photosByProp[(int)$p['id']] ?? [];
        ?>
        <div class="panel">
          <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
            <div>
              <?php
                $pTier = normalize_plan_tier((string)($p['plan_tier'] ?? ''), (int)($p['is_featured'] ?? 0));
                $pLim = property_plan_limits($pTier);
              ?>
              <span class="fac-tag"><?= e(seo_category_label((string)$p['category'])) ?></span>
              <span class="fac-tag"><?= e($p['status']) ?></span>
              <span class="pill<?= $pTier !== 'free' ? ' pill-ok' : '' ?>" style="font-size:.72rem;">Paket <?= e($pLim['label']) ?></span>
              <h3 style="margin:6px 0 4px;font-size:1.05rem;">
                <a href="/properti/<?= e($p['slug']) ?>" target="_blank" rel="noopener noreferrer"><?= e($p['title']) ?></a>
              </h3>
              <div class="card-loc"><?= e($p['city']) ?> · <?= e(format_rupiah((int)$p['price_amount'])) ?>/<?= e($p['price_unit']) ?></div>
              <div class="card-loc" style="margin-top:4px;">Dilihat <?= (int)$p['views_count'] ?>× · Klik WA <?= (int)$p['wa_clicks'] ?>× · <?= e(format_date_indo((string)$p['created_at'])) ?></div>
              <?php
                $propBaseUrl = seo_base_url();
                $propShareLink = !empty($p['short_slug']) ? ($propBaseUrl . '/' . $p['short_slug']) : ($propBaseUrl . '/properti/' . $p['slug']);
              ?>
              <div class="dash-share-row">
                <a class="dash-share-url" href="<?= e($propShareLink) ?>" target="_blank" rel="noopener noreferrer"><?= e(str_replace('https://', '', $propShareLink)) ?></a>
                <button type="button" class="btn btn-sm" data-copy-link="<?= e($propShareLink) ?>">Salin Tautan</button>
                <a class="btn btn-sm" href="https://wa.me/?text=<?= rawurlencode($p['title'] . ': ' . $propShareLink) ?>" target="_blank" rel="noopener noreferrer">Bagikan WA</a>
              </div>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <form method="post" action="/dashboard" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="toggle_rooms_full">
                <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                <?php
                  $pCatToggle = (string)($p['category'] ?? 'kos');
                  $reopenLbl = match ($pCatToggle) {
                      'apartemen' => 'Buka Unit Lagi',
                      'rental' => 'Buka Armada Lagi',
                      'olahraga-urban' => 'Buka Lapangan Lagi',
                      'oleh-oleh' => 'Buka Stok Lagi',
                      'laundry' => 'Buka Layanan Lagi',
                      default => 'Buka Kamar Lagi',
                  };
                  $fullLbl = match ($pCatToggle) {
                      'oleh-oleh' => 'Tandai Habis',
                      'laundry' => 'Kuota Penuh',
                      default => 'Tandai Penuh',
                  };
                ?>
                <button class="btn btn-sm" type="submit"><?= (int)($p['rooms_available'] ?? 0) > 0 ? e($fullLbl) : e($reopenLbl) ?></button>
              </form>
              <?php if (in_array((string)($p['status'] ?? ''), ['published', 'draft'], true)): ?>
              <form method="post" action="/dashboard" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="toggle_listing_visibility">
                <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-sm" type="submit"><?= (string)$p['status'] === 'published' ? 'Jeda Iklan' : 'Tayangkan Lagi' ?></button>
              </form>
              <?php endif; ?>
              <a class="btn btn-sm" href="/dashboard?edit=<?= (int)$p['id'] ?>">Edit</a>
              <form method="post" action="/dashboard" style="margin:0;" data-confirm="Hapus properti ini beserta seluruh fotonya?">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="delete_property">
                <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-sm" type="submit">Hapus</button>
              </form>
            </div>
          </div>

          <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line);">
            <?php
              $propMaxPhotos = (int)$pLim['max_photos'];
              $photoCountNow = count($pPhotos);
              $photoPct = min(100, (int)round(($photoCountNow / max(1, $propMaxPhotos)) * 100));
              $photoFull = $photoCountNow >= $propMaxPhotos || $totalPhotosOwned >= $maxPhotosPerOwner;
            ?>
            <?php
              $qScore = 20;
              $qTips = [];
              if ($photoCountNow >= 3) { $qScore += 20; } else { $qTips[] = 'tambah minimal 3 foto'; }
              if (strlen(trim((string)($p['description'] ?? ''))) >= 60) { $qScore += 15; } else { $qTips[] = 'lengkapi deskripsi'; }
              if (trim((string)($p['facilities'] ?? '')) !== '') { $qScore += 15; } else { $qTips[] = 'isi fasilitas'; }
              if (!empty($p['short_slug'])) { $qScore += 10; } else { $qTips[] = 'pasang tautan singkat'; }
              if (!empty($p['lat']) && !empty($p['lng'])) { $qScore += 10; } else { $qTips[] = 'tandai titik peta'; }
              if (!empty($p['is_verified'])) { $qScore += 10; } else { $qTips[] = 'ajukan lencana terverifikasi'; }
              $qColor = $qScore >= 80 ? '#047857' : ($qScore >= 55 ? '#b45309' : '#b91c1c');
            ?>
            <div style="margin-bottom:12px;padding:10px 12px;border-radius:12px;border:1px solid var(--line);background:var(--surface-2, rgba(15,23,42,.02));">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:.84rem;margin-bottom:6px;">
                <strong>Skor Kelengkapan Iklan</strong>
                <span style="font-weight:700;color:<?= $qColor ?>;"><?= $qScore ?>%</span>
              </div>
              <div style="height:6px;border-radius:999px;background:var(--line);overflow:hidden;">
                <div style="height:100%;width:<?= $qScore ?>%;background:<?= $qColor ?>;border-radius:999px;transition:width .25s ease;"></div>
              </div>
              <?php if (!empty($qTips)): ?>
                <div class="meta-text" style="font-size:.8rem;margin-top:6px;">Saran agar makin menarik: <?= e(implode(', ', array_slice($qTips, 0, 3))) ?>.</div>
              <?php else: ?>
                <div class="meta-text" style="font-size:.8rem;margin-top:6px;color:#047857;">Profil iklan sudah lengkap dan optimal untuk calon penyewa.</div>
              <?php endif; ?>
            </div>
            <div class="media-quota-box">
              <div class="media-quota-head">
                <label class="stat-label" for="photoInput_<?= (int)$p['id'] ?>" style="margin:0;">Unggah Foto Paket <?= e($pLim['label']) ?> (<?= $photoCountNow ?> / <?= $propMaxPhotos ?> foto)</label>
                <span class="stat-label">Maks <?= e($maxUploadMbLabel) ?> MB · JPG, PNG, WebP · Kuota akun <?= $totalPhotosOwned ?>/<?= $maxPhotosPerOwner ?></span>
              </div>
              <div class="media-quota-bar" aria-hidden="true"><div class="media-quota-fill" style="width:<?= $photoPct ?>%;"></div></div>
            </div>
            <input id="photoInput_<?= (int)$p['id'] ?>" class="photo-input input" type="file" accept="image/jpeg,image/png,image/webp" data-upload-prop="<?= (int)$p['id'] ?>" data-max-bytes="<?= $maxUploadBytes ?>"<?= $photoFull ? ' disabled' : '' ?>>
            <?php if ($photoFull): ?>
              <div class="stat-label" style="margin-top:4px;color:var(--danger);">Batas foto tercapai. Hapus salah satu foto lama jika ingin mengganti.</div>
            <?php endif; ?>
            <div id="status_<?= (int)$p['id'] ?>" class="stat-label" style="margin-top:6px;"></div>

            <?php if (!empty($pPhotos)): ?>
            <div class="thumb-row">
              <?php foreach ($pPhotos as $ph): ?>
              <div style="position:relative;">
                <img src="/<?= e($ph['file_path']) ?>" alt="Foto properti" style="width:76px;height:58px;object-fit:cover;border-radius:8px;" width="160" height="110">
                <form method="post" action="/delete_photo.php" style="position:absolute;top:2px;right:2px;margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
                  <button type="submit" style="width:20px;height:20px;border:none;border-radius:999px;background:rgba(20,20,20,.8);color:#fff;font-size:.75rem;cursor:pointer;" aria-label="Tutup">×</button>
                </form>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php $pv = $verifyByProp[(int)$p['id']] ?? null; ?>
            <div style="margin-top:14px;padding:12px;border:1px solid var(--line);border-radius:12px;background:var(--bg-soft);">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                <strong style="font-size:.88rem;">Verifikasi Properti Tanpa KTP</strong>
                <?php if ((int)$p['is_verified'] === 1 || ($pv && $pv['status'] === 'verified')): ?>
                  <span class="pill pill-ok">✓ Terverifikasi</span>
                <?php elseif ($pv && $pv['status'] === 'pending'): ?>
                  <span class="pill">Menunggu Peninjauan</span>
                <?php elseif ($pv && $pv['status'] === 'rejected'): ?>
                  <span class="pill pill-warn">Perlu Foto Ulang</span>
                <?php else: ?>
                  <span class="pill">Opsional · Lencana Kepercayaan</span>
                <?php endif; ?>
              </div>
              <?php if ((int)$p['is_verified'] === 1 || ($pv && $pv['status'] === 'verified')): ?>
                <p class="stat-label" style="margin:0;">Lencana Terverifikasi aktif di halaman publik. Foto bukti sementara telah dihapus otomatis demi privasi Anda.</p>
              <?php elseif ($pv && $pv['status'] === 'pending'): ?>
                <p class="stat-label" style="margin:0;">Bukti berkode <strong><?= e((string)$pv['challenge_code']) ?></strong> sedang ditinjau admin. Tidak perlu KTP atau video call.</p>
              <?php else: ?>
                <?php if ($pv && !empty($pv['admin_note'])): ?>
                  <p class="stat-label" style="margin:0 0 8px;color:var(--danger);"><?= e((string)$pv['admin_note']) ?></p>
                <?php endif; ?>
                <p class="stat-label" style="margin:0 0 8px;">Tulis kode <strong style="color:var(--accent);font-size:.95rem;"><?= e((string)($pv['challenge_code'] ?? 'VIST-CODE')) ?></strong> di kertas, lalu foto langsung depan bangunan/kamar bersama kertas kode tersebut.</p>
                <form method="post" enctype="multipart/form-data" style="display:grid;gap:8px;margin:0;">
                  <?= csrf_field() ?>
                  <?= honeypot_field() ?>
                  <input type="hidden" name="act" value="submit_verification">
                  <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="gps_coords" id="gps_<?= (int)$p['id'] ?>" value="">
                  <input class="input" type="file" name="verify_photo" accept="image/jpeg,image/png,image/webp" capture="environment" required style="padding:8px;" aria-label="Foto bukti verifikasi maksimal 3 MB format JPG, PNG, atau WebP">
                  <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input class="input" type="url" name="maps_url" placeholder="Tautan Google Maps properti (opsional)" style="flex:1;min-width:180px;">
                    <button type="button" class="btn btn-sm" data-gps-btn="<?= (int)$p['id'] ?>">Ambil GPS</button>
                  </div>
                  <div id="gps_status_<?= (int)$p['id'] ?>" class="stat-label" style="margin:0;"></div>
                  <button type="submit" class="btn btn-primary btn-sm" style="justify-self:start;">Kirim Bukti Verifikasi</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section id="keamananAkunPemilik" class="panel">
    <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Riwayat Keamanan Akun</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Tanggal</th><th>Aktivitas</th><th>Alamat Akses</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
          <?php foreach ($recentLogs as $lg): ?>
          <tr>
            <td><?= e(format_date_indo((string)$lg['created_at'])) ?></td>
            <td><?= e($lg['event_type']) ?></td>
            <td><?= e($lg['ip_address']) ?></td>
            <td><?= e($lg['detail']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel" id="profilPemilik" style="margin-top:22px;">
    <h2 class="section-title" style="font-size:1.1rem;margin-bottom:6px;">Profil Akun &amp; Kata Sandi</h2>
    <p class="section-sub" style="margin-bottom:14px;">Perbarui nama tampilan, nomor WhatsApp utama, atau kata sandi akun Anda kapan saja.</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;">
      <form method="post" action="/dashboard" style="display:grid;gap:10px;padding:14px;border:1px solid var(--line);border-radius:12px;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="update_owner_profile">
        <strong style="font-size:.94rem;">Data Pemilik</strong>
        <label style="display:grid;gap:4px;font-size:.84rem;">
          <span>Nama Pemilik / Pengelola</span>
          <input class="input" type="text" name="owner_name" required maxlength="80" value="<?= e((string)$user['name']) ?>">
        </label>
        <label style="display:grid;gap:4px;font-size:.84rem;">
          <span>Nomor WhatsApp Utama</span>
          <input class="input" type="tel" name="owner_whatsapp" maxlength="20" value="<?= e((string)($user['whatsapp'] ?? '')) ?>" placeholder="0812xxxxxxxx">
        </label>
        <button class="btn btn-sm btn-primary" type="submit" style="width:fit-content;">Simpan Profil</button>
      </form>
      <form method="post" action="/dashboard" style="display:grid;gap:10px;padding:14px;border:1px solid var(--line);border-radius:12px;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="change_owner_password">
        <strong style="font-size:.94rem;">Ubah Kata Sandi</strong>
        <input class="input" type="password" name="current_password" required autocomplete="current-password" placeholder="Kata sandi saat ini">
        <input class="input" type="password" name="new_password" required minlength="8" autocomplete="new-password" placeholder="Kata sandi baru (min. 8 karakter)">
        <input class="input" type="password" name="repeat_password" required minlength="8" autocomplete="new-password" placeholder="Ulangi kata sandi baru">
        <button class="btn btn-sm" type="submit" style="width:fit-content;">Perbarui Kata Sandi</button>
      </form>
    </div>
  </section>

  <section class="panel" id="privasiAkunPemilik" style="margin-top:22px;">
    <h2 class="section-title" style="font-size:1.1rem;margin-bottom:6px;">Privasi &amp; Data Akun</h2>
    <p class="section-sub" style="margin-bottom:14px;">Anda memiliki kendali penuh atas data akun dan daftar iklan properti Anda.</p>
    <div style="display:grid;gap:14px;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 14px;border:1px solid var(--line);border-radius:12px;">
        <div>
          <strong>Unduh Salinan Data Saya</strong>
          <div class="meta-text" style="font-size:.86rem;">Simpan salinan profil akun dan daftar properti Anda dalam format berkas terstruktur.</div>
        </div>
        <form method="post" action="/dashboard" style="margin:0;" data-no-auto-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="export_my_data">
          <button class="btn btn-sm" type="submit">Unduh Data Saya</button>
        </form>
      </div>
      <?php if (($user['role'] ?? '') !== 'admin'): ?>
      <details style="padding:12px 14px;border:1px solid rgba(220,38,38,.35);border-radius:12px;background:rgba(220,38,38,.03);">
        <summary style="cursor:pointer;font-weight:700;color:#b91c1c;">Hapus Akun &amp; Seluruh Iklan Secara Permanen</summary>
        <p class="meta-text" style="margin:8px 0 12px;font-size:.86rem;">Tindakan ini akan menghapus akun, seluruh iklan properti, dan foto Anda secara permanen tanpa sisa dan tidak dapat dibatalkan.</p>
        <form method="post" action="/dashboard" style="display:grid;gap:10px;max-width:420px;" data-confirm="Yakin ingin menghapus akun beserta seluruh properti Anda secara permanen?">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="delete_my_account">
          <input class="input" type="password" name="confirm_password" required autocomplete="current-password" placeholder="Masukkan kata sandi Anda saat ini">
          <label style="display:flex;align-items:flex-start;gap:8px;font-size:.86rem;cursor:pointer;">
            <input type="checkbox" name="confirm_erase" value="1" required style="margin-top:3px;">
            <span>Saya paham bahwa akun, data properti, dan seluruh foto akan dihapus permanen.</span>
          </label>
          <button class="btn btn-sm" type="submit" style="background:#b91c1c;color:#fff;border-color:#b91c1c;width:fit-content;">Hapus Akun Permanen</button>
        </form>
      </details>
      <?php endif; ?>
    </div>
  </section>
</main>
<script src="/assets/app.js?v=116" defer></script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){document.addEventListener('submit',function(e){var f=e.target;if(f&&f.matches&&f.matches('form[data-confirm]')){if(!window.confirm(f.getAttribute('data-confirm')||'Lanjutkan?')){e.preventDefault();}}});})();
</script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){
  var catSel = document.getElementById('f_category');
  if (!catSel) return;
  var unitSel = document.getElementById('f_unit');
  var isEdit = (document.getElementById('formMainTitle') && document.getElementById('formMainTitle').getAttribute('data-is-edit') === '1');
  var pillBtns = document.querySelectorAll('[data-cat-pick]');

  var cfg = {
    kos: {
      facGroup: 'kos',
      units: [['bulan','Bulan'],['tahun','Tahun'],['malam','Malam (Harian)']],
      defaultUnit: 'bulan',
      mainTitle: 'Pasang Iklan Kos Baru',
      mainSub: 'Khusus iklan kamar kos. Langsung tampil di kategori Kos dan filter harga sewa bulanan.',
      titleLbl: 'Nama Kos',
      titlePh: 'Contoh: Kos Melati Eksklusif Dekat UGM & RS Sardjito',
      landmarkLbl: 'Patokan Terdekat (Kampus, Kantor, atau Stasiun)',
      landmarkPh: 'Contoh: 5 menit jalan kaki ke Kampus UGM',
      facLbl: 'Fasilitas Kos (pisahkan koma)',
      facPh: 'AC, WiFi, Kamar Mandi Dalam, Kasur, Lemari, Parkir Motor',
      priceLbl: 'Tarif Sewa Kos (Rp)',
      pricePh: '1200000',
      descLbl: 'Deskripsi Kos & Lingkungan Sekitar',
      descPh: 'Jelaskan kondisi kamar, sirkulasi udara, keamanan gerbang, akses transportasi, dan peraturan kos...',
      specHead: 'Spesifikasi & Aturan Kos',
      specSub: 'Informasi utama yang paling dicari calon penghuni kos sebelum survei.',
      roomsLbl: 'Sisa Kamar Kos',
      sizeLbl: 'Ukuran Kamar',
      sizePh: '3 x 3 m',
      elecLbl: 'Status Listrik Kos',
      depositLbl: 'Deposit / Jaminan (Rp)',
      minStayLbl: 'Min. Sewa (Bulan)',
      curfewLbl: 'Aturan Jam Malam & Tamu',
      curfewPh: 'Akses 24 Jam (bawa kunci gerbang)',
      geoHint: 'Ketuk tombol GPS saat berada di lokasi kos agar rute Google Maps tepat ke depan gerbang.',
      shortPh: 'kos_melati_ugm',
      tierHeadPrefix: 'Daftar Tipe Kamar Kos & Harga',
      tierSub: 'Contoh: Tipe A Non-AC Rp900.000/bln, Tipe B AC Rp1.400.000/bln.',
      tierBtn: '+ Tambah Tipe Kamar',
      rowPh: ['Nama Tipe Kamar (mis. Tipe A AC)', 'Ukuran (mis. 3 x 4 m)', 'Harga / Bulan (Rp)', 'Harga / Tahun (opsional)', '', 'Sisa kamar', 'Listrik (Token / Termasuk)', 'Keunggulan singkat kamar'],
      showTierCols: [true, true, true, true, false, true, true, true],
      showGender: true, showElec: true, showDepositStay: true,
      routeCalc: 'Kalkulator: Sewa Kos Bulanan',
      legalText: 'Saya menyatakan data iklan Kos ini akurat, foto asli bebas pelanggaran hak cipta, dan saya tunduk penuh pada',
      submitLbl: 'Terbitkan Iklan Kos'
    },
    apartemen: {
      facGroup: 'apartemen',
      units: [['bulan','Bulan'],['tahun','Tahun'],['malam','Malam (Harian)']],
      defaultUnit: 'bulan',
      mainTitle: 'Pasang Iklan Apartemen Baru',
      mainSub: 'Khusus sewa unit apartemen bulanan, tahunan, atau harian langsung dari pemilik.',
      titleLbl: 'Nama Apartemen & Tipe Unit',
      titlePh: 'Contoh: Apartemen Sudirman Park Studio Full Furnished',
      landmarkLbl: 'Patokan Terdekat (MRT, KRL, atau Kawasan Bisnis)',
      landmarkPh: 'Contoh: 5 menit ke Stasiun MRT Setiabudi',
      facLbl: 'Fasilitas Unit & Gedung (pisahkan koma)',
      facPh: 'Full Furnished, AC, WiFi, Water Heater, Kolam Renang, Kartu Akses',
      priceLbl: 'Tarif Sewa Unit (Rp)',
      pricePh: '4500000',
      descLbl: 'Deskripsi Unit, IPL & Fasilitas Gedung',
      descPh: 'Jelaskan kondisi perabot, status IPL, fasilitas gedung, parkir penghuni, dan ketentuan sewa...',
      specHead: 'Spesifikasi Unit & Ketentuan Gedung',
      specSub: 'Tampilkan luas unit, status listrik/IPL, deposit, dan akses gedung secara jelas.',
      roomsLbl: 'Jumlah Unit Tersedia',
      sizeLbl: 'Luas Unit (m2)',
      sizePh: 'Studio 24 m2 / 2BR 42 m2',
      elecLbl: 'Status Listrik & Utilitas',
      depositLbl: 'Deposit Jaminan (Rp)',
      minStayLbl: 'Min. Sewa (Bulan)',
      curfewLbl: 'Aturan Gedung & Akses Lift',
      curfewPh: 'Kartu Akses 24 Jam · Resepsionis',
      geoHint: 'Ketuk tombol GPS saat berada di gedung apartemen agar titik lobi akurat di peta.',
      shortPh: 'apartemen_sudirman',
      tierHeadPrefix: 'Daftar Tipe Unit Apartemen & Harga',
      tierSub: 'Contoh: Studio 24 m2 Rp4.200.000/bln, 2BR 42 m2 Rp6.500.000/bln.',
      tierBtn: '+ Tambah Tipe Unit',
      rowPh: ['Nama Tipe Unit (mis. Studio / 2BR)', 'Luas Unit (mis. 24 m2)', 'Harga / Bulan (Rp)', 'Harga / Tahun (opsional)', 'Harga / Malam (opsional)', 'Unit tersedia', 'IPL & Listrik (Termasuk / Terpisah)', 'Keunggulan unit (balkon, lantai tinggi)'],
      showTierCols: [true, true, true, true, true, true, true, true],
      showGender: false, showElec: true, showDepositStay: true,
      routeCalc: 'Kalkulator: Sewa Apartemen',
      legalText: 'Saya menyatakan data iklan Apartemen ini akurat, foto asli bebas pelanggaran hak cipta, dan saya tunduk penuh pada',
      submitLbl: 'Terbitkan Iklan Apartemen'
    },
    homestay: {
      facGroup: 'penginapan',
      units: [['malam','Malam'],['bulan','Bulan']],
      defaultUnit: 'malam',
      mainTitle: 'Pasang Iklan Homestay Baru',
      mainSub: 'Khusus iklan homestay dan rumah singgah wisatawan dengan tarif per malam yang jelas.',
      titleLbl: 'Nama Homestay',
      titlePh: 'Contoh: Homestay Joglo Sawah Sleman Dekat Kaliurang',
      landmarkLbl: 'Patokan Wisata Terdekat',
      landmarkPh: 'Contoh: 10 menit ke Desa Wisata & Lereng Merapi',
      facLbl: 'Fasilitas Homestay (pisahkan koma)',
      facPh: 'AC, WiFi, Kamar Mandi Dalam, Water Heater, Sarapan, Parkir Mobil',
      priceLbl: 'Tarif per Malam (Rp)',
      pricePh: '350000',
      descLbl: 'Deskripsi Homestay & Suasana Sekitar',
      descPh: 'Ceritakan suasana rumah, kapasitas tamu, fasilitas dapur/sarapan, dan daya tarik wisata sekitar...',
      specHead: 'Spesifikasi Homestay & Jam Check-in',
      specSub: 'Tampilkan ketersediaan kamar, kapasitas tamu, dan jadwal check-in untuk wisatawan.',
      roomsLbl: 'Jumlah Kamar / Rumah Tersedia',
      sizeLbl: 'Kapasitas & Ukuran',
      sizePh: '2-4 Tamu · 2 Kamar Tidur',
      elecLbl: 'Status Listrik',
      depositLbl: 'Deposit (Rp)',
      minStayLbl: 'Min. Menginap',
      curfewLbl: 'Jam Check-in & Check-out',
      curfewPh: 'Check-in 14.00 · Check-out 12.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di homestay agar tamu langsung diarahkan ke depan halaman.',
      shortPh: 'homestay_sleman',
      tierHeadPrefix: 'Daftar Pilihan Kamar / Paket Menginap',
      tierSub: 'Contoh: Kamar Standard Rp280.000/malam, Seluruh Rumah (6 Tamu) Rp750.000/malam.',
      tierBtn: '+ Tambah Pilihan Kamar',
      rowPh: ['Nama Kamar / Paket (mis. Kamar Deluxe)', 'Kapasitas (mis. 2 Tamu · Queen Bed)', '', '', 'Harga / Malam (Rp)', 'Sisa kamar', '', 'Fasilitas (sarapan, AC, teras sawah)'],
      showTierCols: [true, true, false, false, true, true, false, true],
      showGender: false, showElec: false, showDepositStay: false,
      routeCalc: 'Kalkulator: Menginap per Malam',
      legalText: 'Saya menyatakan data iklan Homestay ini akurat, foto asli bebas pelanggaran hak cipta, dan saya tunduk penuh pada',
      submitLbl: 'Terbitkan Iklan Homestay'
    },
    penginapan: {
      facGroup: 'penginapan',
      units: [['malam','Malam'],['bulan','Bulan']],
      defaultUnit: 'malam',
      mainTitle: 'Pasang Iklan Penginapan / Vila Baru',
      mainSub: 'Khusus iklan penginapan, guest house, glamping, atau vila wisata di seluruh Indonesia.',
      titleLbl: 'Nama Penginapan / Vila',
      titlePh: 'Contoh: Vila Tropis Ubud Pemandangan Sawah & Kolam Pribadi',
      landmarkLbl: 'Patokan Wisata Terdekat',
      landmarkPh: 'Contoh: 8 menit dari Sentral Ubud',
      facLbl: 'Fasilitas Penginapan (pisahkan koma)',
      facPh: 'AC, WiFi, Water Heater, Kolam Renang, Sarapan, Parkir Mobil',
      priceLbl: 'Tarif per Malam (Rp)',
      pricePh: '650000',
      descLbl: 'Deskripsi Penginapan & Keunggulan Lokasi',
      descPh: 'Jelaskan tipe kamar atau vila, fasilitas unggulan, jam sarapan, dan akses menuju objek wisata...',
      specHead: 'Spesifikasi Penginapan & Jam Check-in',
      specSub: 'Menampilkan ketersediaan kamar, kapasitas, dan aturan check-in tamu.',
      roomsLbl: 'Jumlah Kamar / Vila Tersedia',
      sizeLbl: 'Kapasitas & Tipe Ruang',
      sizePh: '2-6 Tamu · Kolam & Teras Pribadi',
      elecLbl: 'Status Listrik',
      depositLbl: 'Deposit (Rp)',
      minStayLbl: 'Min. Menginap',
      curfewLbl: 'Jam Check-in & Check-out',
      curfewPh: 'Check-in 14.00 · Check-out 12.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di penginapan agar rute peta tepat ke area resepsionis.',
      shortPh: 'vila_ubud_sawah',
      tierHeadPrefix: 'Daftar Tipe Kamar / Vila & Tarif',
      tierSub: 'Contoh: Deluxe Room Rp550.000/malam, Private Pool Villa Rp1.450.000/malam.',
      tierBtn: '+ Tambah Tipe Kamar / Vila',
      rowPh: ['Nama Tipe (mis. Private Pool Villa)', 'Kapasitas (mis. 4 Tamu · 2 Kamar)', '', '', 'Harga / Malam (Rp)', 'Sisa unit', '', 'Fasilitas (kolam pribadi, sarapan, WiFi)'],
      showTierCols: [true, true, false, false, true, true, false, true],
      showGender: false, showElec: false, showDepositStay: false,
      routeCalc: 'Kalkulator: Menginap per Malam',
      legalText: 'Saya menyatakan data iklan Penginapan ini akurat, foto asli bebas pelanggaran hak cipta, dan saya tunduk penuh pada',
      submitLbl: 'Terbitkan Iklan Penginapan'
    },
    'oleh-oleh': {
      facGroup: 'oleh-oleh',
      units: [['paket','Paket / Box']],
      defaultUnit: 'paket',
      mainTitle: 'Daftarkan Toko Oleh-Oleh & Kuliner',
      mainSub: 'Khusus toko oleh-oleh, jajanan khas daerah, kopi Nusantara, dan batik/wastra lokal.',
      titleLbl: 'Nama Toko Oleh-Oleh',
      titlePh: 'Contoh: Sentra Bakpia Hangat & Kopi Merapi Malioboro',
      landmarkLbl: 'Lokasi Strategis / Dekat Wisata',
      landmarkPh: 'Contoh: 3 menit dari Jl. Malioboro · Parkir Bus Wisata',
      facLbl: 'Keunggulan & Layanan Toko (pisahkan koma)',
      facPh: 'Halal MUI, Izin P-IRT / BPOM, Kirim Luar Kota, Kemasan Vakum, Tester Gratis',
      priceLbl: 'Harga Mulai per Paket (Rp)',
      pricePh: '35000',
      descLbl: 'Deskripsi Toko & Produk Unggulan',
      descPh: 'Jelaskan produk paling laris, daya tahan kemasan, sertifikasi Halal/BPOM/P-IRT, dan layanan kirim luar kota...',
      specHead: 'Profil Toko & Jam Buka',
      specSub: 'Informasi resmi daya tahan produk, kemasan, dan jam operasional toko.',
      roomsLbl: 'Jumlah Varian Produk Unggulan',
      sizeLbl: 'Daya Tahan & Kemasan',
      sizePh: 'Tahan 7-14 hari · Kemasan Vakum',
      elecLbl: 'Sertifikasi',
      depositLbl: 'Deposit',
      minStayLbl: 'Min. Order',
      curfewLbl: 'Jam Operasional Toko',
      curfewPh: 'Buka Setiap Hari 07.00-21.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di toko agar wisatawan diarahkan tepat ke depan toko.',
      shortPh: 'bakpia_malioboro',
      tierHeadPrefix: 'Daftar Produk / Paket Oleh-Oleh & Harga',
      tierSub: 'Contoh: Bakpia Kering Isi 20 Rp45.000/paket, Paket Hampers Kopi & Batik Rp150.000/paket.',
      tierBtn: '+ Tambah Produk / Paket',
      rowPh: ['Nama Produk / Paket (mis. Bakpia Kering Isi 20)', 'Berat / Isi (mis. 500 gr · Isi 20)', '', '', 'Harga / Paket (Rp)', 'Stok harian', 'Sertifikasi (Halal / P-IRT / BPOM)', 'Keunggulan (tahan 14 hari, kirim luar kota)'],
      showTierCols: [true, true, false, false, true, true, true, true],
      showGender: false, showElec: false, showDepositStay: false,
      routeCalc: 'Tampilan: Katalog Oleh-Oleh & Paket',
      legalText: 'Saya menyatakan produk Toko Oleh-Oleh ini legal, memenuhi ketentuan pangan/Halal/P-IRT/BPOM RI, foto asli, dan saya tunduk pada',
      submitLbl: 'Terbitkan Toko Oleh-Oleh'
    },
    rental: {
      facGroup: 'rental',
      units: [['hari','Hari'],['jam','Jam'],['bulan','Bulan']],
      defaultUnit: 'hari',
      mainTitle: 'Daftarkan Usaha Rental Kendaraan',
      mainSub: 'Khusus rental mobil, motor, atau minibus wisata dengan tarif transparan tanpa komisi.',
      titleLbl: 'Nama Usaha Rental',
      titlePh: 'Contoh: Bali Trans Rental - Avanza, Innova, Hiace & NMAX',
      landmarkLbl: 'Area Layanan / Titik Antar-Jemput',
      landmarkPh: 'Contoh: Antar-Jemput Bandara Ngurah Rai, Kuta & Ubud',
      facLbl: 'Layanan & Syarat Rental (pisahkan koma)',
      facPh: 'Lepas Kunci, Dengan Supir, Antar-Jemput Bandara, STNK Aktif, Helm SNI',
      priceLbl: 'Tarif Sewa Mulai (Rp)',
      pricePh: '85000',
      descLbl: 'Deskripsi Armada & Syarat Sewa',
      descPh: 'Jelaskan jenis dan tahun armada, syarat lepas kunci (KTP/SIM aktif), area antar-jemput, dan aturan overtime...',
      specHead: 'Spesifikasi Armada & Ketentuan Sewa',
      specSub: 'Tampilkan jumlah armada, tahun kendaraan, deposit, dan jam layanan secara jelas.',
      roomsLbl: 'Jumlah Unit Armada Tersedia',
      sizeLbl: 'Tahun & Transmisi Armada',
      sizePh: '2022-2026 · Matic & Manual',
      elecLbl: 'Skema',
      depositLbl: 'Deposit Jaminan (Rp, 0 jika tanpa)',
      minStayLbl: 'Min. Durasi Sewa (Hari)',
      curfewLbl: 'Jam Layanan & Aturan Overtime',
      curfewPh: 'Layanan 24 Jam · Overtime 10%/jam',
      geoHint: 'Ketuk tombol GPS saat berada di pool/garasi rental agar titik penjemputan akurat.',
      shortPh: 'rental_bali_trans',
      tierHeadPrefix: 'Daftar Armada Kendaraan & Tarif Sewa',
      tierSub: 'Contoh: Honda Scoopy Rp85.000/hari, Toyota Avanza Matic Rp350.000/hari.',
      tierBtn: '+ Tambah Armada',
      rowPh: ['Nama Kendaraan (mis. Toyota Avanza Matic)', 'Kapasitas / Tahun (mis. 7 Kursi · 2024)', 'Tarif Bulanan (opsional)', '', 'Tarif / Hari (Rp)', 'Unit tersedia', 'Skema (Lepas Kunci / + Supir)', 'Fasilitas (AC dingin, antar bandara)'],
      showTierCols: [true, true, true, false, true, true, true, true],
      showGender: false, showElec: false, showDepositStay: true,
      routeCalc: 'Tampilan: Daftar Armada & Tarif Rental',
      legalText: 'Saya menyatakan armada Rental ini laik jalan, memiliki STNK/pajak aktif sesuai UU LLAJ RI, foto asli, dan saya tunduk pada',
      submitLbl: 'Terbitkan Iklan Rental'
    },
    'olahraga-urban': {
      facGroup: 'olahraga-urban',
      units: [['jam','Jam'],['sesi','Sesi / Lapangan']],
      defaultUnit: 'jam',
      mainTitle: 'Daftarkan Venue Olahraga Urban',
      mainSub: 'Khusus lapangan padel, mini soccer, futsal, badminton, tenis, atau gym komunitas.',
      titleLbl: 'Nama Venue / Lapangan Olahraga',
      titlePh: 'Contoh: Kemang Padel & Mini Soccer Arena',
      landmarkLbl: 'Patokan Terdekat / Kawasan',
      landmarkPh: 'Contoh: 5 menit dari MRT Cipete Raya · Parkir Luas',
      facLbl: 'Fasilitas Lapangan & Arena (pisahkan koma)',
      facPh: 'Lapangan Indoor, Lampu Malam, Sewa Raket & Bola, Ruang Bilas & Loker, Parkir Luas',
      priceLbl: 'Tarif Sewa Lapangan Mulai (Rp)',
      pricePh: '250000',
      descLbl: 'Deskripsi Lapangan, Permukaan & Aturan Main',
      descPh: 'Jelaskan jenis olahraga, permukaan lapangan, pencahayaan malam, fasilitas bilas/loker, dan aturan jadwal ulang...',
      specHead: 'Spesifikasi Arena & Jam Operasional',
      specSub: 'Tampilkan jumlah lapangan, spesifikasi arena, dan jam buka secara jelas.',
      roomsLbl: 'Jumlah Lapangan / Studio',
      sizeLbl: 'Jenis Lapangan & Permukaan',
      sizePh: '4 Lapangan Indoor · Rumput Sintetis',
      elecLbl: 'Tipe',
      depositLbl: 'DP Booking (Rp, 0 jika bayar di tempat)',
      minStayLbl: 'Min. Durasi Main (Jam)',
      curfewLbl: 'Jam Operasional Arena',
      curfewPh: 'Setiap Hari 06.00-23.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di venue agar pemain diarahkan langsung ke gerbang arena.',
      shortPh: 'kemang_padel',
      tierHeadPrefix: 'Daftar Lapangan / Paket Main & Tarif',
      tierSub: 'Contoh: Court 1 Pagi Rp250.000/jam, Prime Time Malam Rp350.000/jam.',
      tierBtn: '+ Tambah Lapangan / Paket',
      rowPh: ['Nama Lapangan / Paket (mis. Court 1 Reguler)', 'Kapasitas (mis. 4 Pemain / 7v7)', '', '', 'Tarif / Jam atau Sesi (Rp)', 'Slot tersedia', 'Area (Indoor / Outdoor)', 'Fasilitas (lampu malam, sewa raket, ruang bilas)'],
      showTierCols: [true, true, false, false, true, true, true, true],
      showGender: false, showElec: false, showDepositStay: true,
      routeCalc: 'Tampilan: Direktori Venue Olahraga Urban',
      legalText: 'Saya menyatakan data Venue Olahraga ini akurat, foto milik sendiri tanpa pelanggaran hak cipta, dan saya tunduk pada',
      submitLbl: 'Terbitkan Venue Olahraga'
    },
    laundry: {
      facGroup: 'laundry',
      units: [['kg','Kg'],['paket','Paket / Satuan']],
      defaultUnit: 'kg',
      mainTitle: 'Daftarkan Outlet Laundry & Dry Clean',
      mainSub: 'Khusus layanan laundry kiloan, cuci satuan, jas/batik, dan cuci sepatu antar-jemput.',
      titleLbl: 'Nama Outlet Laundry',
      titlePh: 'Contoh: Bersih Rapi Laundry & Cuci Sepatu Menteng',
      landmarkLbl: 'Area Jangkauan Antar-Jemput',
      landmarkPh: 'Contoh: Gratis antar-jemput radius 5 km area Menteng & Sudirman',
      facLbl: 'Layanan & Keunggulan Outlet (pisahkan koma)',
      facPh: 'Antar-Jemput Gratis, Layanan Cepat 4-6 Jam, 1 Mesin 1 Pelanggan, Cuci Jas & Batik, Setrika Uap',
      priceLbl: 'Tarif Mulai (Rp)',
      pricePh: '10000',
      descLbl: 'Deskripsi Layanan, Estimasi & Perawatan Kain',
      descPh: 'Jelaskan layanan cuci kiloan/satuan, prinsip 1 mesin 1 pelanggan, pilihan tanpa parfum, dan area antar-jemput...',
      specHead: 'Profil Outlet & Ketentuan Antar-Jemput',
      specSub: 'Tampilkan estimasi pengerjaan, ongkos jemput, dan jam buka outlet secara transparan.',
      roomsLbl: 'Jumlah Paket Layanan Utama',
      sizeLbl: 'Estimasi Pengerjaan',
      sizePh: 'Reguler 24 Jam · Cepat 4-6 Jam',
      elecLbl: 'Perawatan',
      depositLbl: 'Biaya Antar-Jemput (Rp, 0 = Gratis)',
      minStayLbl: 'Min. Order Antar-Jemput (Kg)',
      curfewLbl: 'Jam Operasional Outlet',
      curfewPh: 'Setiap Hari 07.00-21.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di outlet agar pelanggan dan kurir mudah menemukan lokasi.',
      shortPh: 'laundry_menteng',
      tierHeadPrefix: 'Daftar Paket Laundry & Tarif',
      tierSub: 'Contoh: Cuci Lipat Reguler Rp8.000/kg, Cuci Setrika Cepat 6 Jam Rp15.000/kg, Cuci Sepatu Rp40.000/pasang.',
      tierBtn: '+ Tambah Paket Laundry',
      rowPh: ['Nama Paket (mis. Cuci Setrika Cepat 6 Jam)', 'Estimasi (mis. Selesai 6 Jam)', '', '', 'Tarif / Kg atau Paket (Rp)', 'Kuota harian', 'Perawatan (1 Mesin 1 Pelanggan / Kain Lembut)', 'Keunggulan (gratis antar-jemput, setrika uap)'],
      showTierCols: [true, true, false, false, true, true, true, true],
      showGender: false, showElec: false, showDepositStay: true,
      routeCalc: 'Tampilan: Direktori Outlet Laundry',
      legalText: 'Saya menyatakan data Outlet Laundry ini akurat, foto milik sendiri tanpa pelanggaran hak cipta, dan saya tunduk pada',
      submitLbl: 'Terbitkan Outlet Laundry'
    }
  };

  function setTxt(id, val){ var el = document.getElementById(id); if (el) el.textContent = val; }
  function setPh(id, val){ var el = document.getElementById(id); if (el) el.setAttribute('placeholder', val); }
  function setVis(id, show){ var el = document.getElementById(id); if (el) el.classList.toggle('hidden', !show); }

  function syncUnitOptions(units, preferredUnit, forceDefault){
    if (!unitSel) return;
    var prevVal = unitSel.value;
    unitSel.innerHTML = '';
    var hasPrev = false;
    units.forEach(function(pair){
      var opt = document.createElement('option');
      opt.value = pair[0];
      opt.textContent = pair[1];
      if (pair[0] === prevVal) hasPrev = true;
      unitSel.appendChild(opt);
    });
    unitSel.value = (!forceDefault && hasPrev) ? prevVal : preferredUnit;
  }

  function applyRowLayout(phList, showCols){
    var names = ['tier_name[]','tier_size[]','tier_monthly[]','tier_yearly[]','tier_daily[]','tier_rooms_left[]','tier_elec[]','tier_highlights[]'];
    names.forEach(function(n, idx){
      var visible = !!showCols[idx];
      document.querySelectorAll('#roomTierRows [name="' + n + '"]').forEach(function(inp){
        inp.setAttribute('placeholder', phList[idx] || '');
        inp.classList.toggle('hidden', !visible);
        if (!visible) {
          inp.value = '';
        }
      });
    });
  }

  function applyCategoryMode(isUserChange){
    var raw = catSel.value || 'kos';
    var c = cfg[raw] || cfg.kos;

    pillBtns.forEach(function(b){
      var active = b.getAttribute('data-cat-pick') === raw;
      b.classList.toggle('is-active', active);
      b.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    if (!isEdit) {
      setTxt('formMainTitle', c.mainTitle);
      setTxt('submitPropBtn', c.submitLbl);
    }
    setTxt('formMainSub', c.mainSub);
    setTxt('lbl_title', c.titleLbl); setPh('f_title', c.titlePh);
    setTxt('lbl_landmark', c.landmarkLbl); setPh('f_landmark', c.landmarkPh);
    setTxt('lbl_facilities', c.facLbl); setPh('f_facilities', c.facPh);
    setTxt('lbl_price', c.priceLbl); setPh('f_price', c.pricePh);
    setTxt('lbl_description', c.descLbl); setPh('f_description', c.descPh);
    setTxt('suiteSpecHeading', c.specHead); setTxt('suiteSpecSub', c.specSub);
    setTxt('lbl_rooms_avail', c.roomsLbl);
    setTxt('lbl_room_size', c.sizeLbl); setPh('f_room_size', c.sizePh);
    setTxt('lbl_elec_mode', c.elecLbl);
    setTxt('lbl_deposit', c.depositLbl);
    setTxt('lbl_min_stay', c.minStayLbl);
    setTxt('lbl_curfew', c.curfewLbl); setPh('f_curfew', c.curfewPh);
    if (isUserChange) {
      var cfEl = document.getElementById('f_curfew');
      var defaultCurfews = ['Akses 24 Jam', 'Akses 24 Jam (bawa kunci gerbang)', 'Check-in 14.00 · Check-out 12.00 WIB', 'Kartu Akses 24 Jam · Resepsionis', 'Buka Setiap Hari 07.00-21.00 WIB', 'Layanan 24 Jam · Overtime 10%/jam', 'Setiap Hari 06.00-23.00 WIB', 'Setiap Hari 07.00-21.00 WIB'];
      if (cfEl && (cfEl.value.trim() === '' || defaultCurfews.indexOf(cfEl.value.trim()) >= 0)) {
        cfEl.value = c.curfewPh;
      }
    }
    setTxt('geoFillStatus', c.geoHint);
    setPh('f_short_slug', c.shortPh);
    setTxt('legalAckText', c.legalText);

    var th = document.getElementById('tierEditorHeading');
    if (th) {
      var suffix = th.textContent.indexOf('(') >= 0 ? ' ' + th.textContent.slice(th.textContent.indexOf('(')) : '';
      th.textContent = c.tierHeadPrefix + suffix;
    }
    setTxt('tierEditorSub', c.tierSub);
    setTxt('addRoomTierBtn', c.tierBtn);

    setVis('wrap_kos_gender', c.showGender);
    setVis('wrap_elec_mode', c.showElec);
    setVis('wrap_deposit_stay', c.showDepositStay);

    document.querySelectorAll('[data-fac-group]').forEach(function(btn){
      btn.classList.toggle('hidden', btn.getAttribute('data-fac-group') !== c.facGroup);
    });

    syncUnitOptions(c.units, c.defaultUnit, isUserChange);

    var rt = document.getElementById('catRouteTab');
    if (rt) {
      var activePill = document.querySelector('[data-cat-pick="' + raw + '"]');
      rt.textContent = 'Tab: ' + (activePill ? activePill.textContent : raw);
    }
    setTxt('catRouteCalc', c.routeCalc);

    applyRowLayout(c.rowPh, c.showTierCols);
  }

  pillBtns.forEach(function(btn){
    btn.addEventListener('click', function(){
      var next = btn.getAttribute('data-cat-pick') || 'kos';
      if (catSel.value !== next) {
        catSel.value = next;
        applyCategoryMode(true);
        catSel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  });

  catSel.addEventListener('change', function(){ applyCategoryMode(true); });
  var addBtn = document.getElementById('addRoomTierBtn');
  if (addBtn) addBtn.addEventListener('click', function(){ setTimeout(function(){ applyCategoryMode(false); }, 30); });
  applyCategoryMode(false);
})();
</script>

<script>
(function initOwnerDraftAutosave() {
  var titleEl = document.getElementById('formMainTitle');
  var form = document.getElementById('vistOwnerListingForm');
  var bar = document.getElementById('vistDraftRecoveryBar');
  var statusEl = document.getElementById('vistDraftStatus');
  if (!titleEl || !form || titleEl.getAttribute('data-is-edit') === '1') return;
  var KEY = 'vist_listing_draft_v1';
  var FIELDS = ['f_category', 'f_title', 'f_city', 'f_district', 'f_address', 'f_price', 'f_unit', 'f_desc', 'f_wa', 'f_kos_gender', 'f_elec', 'f_curfew'];
  var timer = null;

  function readDraft() {
    try {
      var raw = localStorage.getItem(KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) { return null; }
  }

  function saveDraft() {
    var data = {};
    var hasContent = false;
    FIELDS.forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      data[id] = el.value;
      if (id === 'f_title' || id === 'f_desc' || id === 'f_address') {
        if (String(el.value || '').trim().length > 2) hasContent = true;
      }
    });
    if (!hasContent) return;
    data._savedAt = Date.now();
    try {
      localStorage.setItem(KEY, JSON.stringify(data));
      if (statusEl) statusEl.textContent = 'Draf tersimpan otomatis di perangkat ini.';
    } catch (e) {}
  }

  var existing = readDraft();
  if (existing && bar && (existing.f_title || existing.f_desc || existing.f_address)) {
    bar.classList.remove('hidden');
  }

  var restoreBtn = document.getElementById('vistRestoreDraftBtn');
  var discardBtn = document.getElementById('vistDiscardDraftBtn');
  if (restoreBtn) {
    restoreBtn.addEventListener('click', function () {
      var d = readDraft();
      if (!d) return;
      if (d.f_category) {
        var pill = document.querySelector('[data-cat-pick="' + d.f_category + '"]');
        if (pill) pill.click();
      }
      FIELDS.forEach(function (id) {
        var el = document.getElementById(id);
        if (el && typeof d[id] === 'string' && d[id] !== '') {
          el.value = d[id];
          el.dispatchEvent(new Event('input', { bubbles: true }));
          el.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
      if (bar) bar.classList.add('hidden');
      if (statusEl) statusEl.textContent = 'Draf berhasil dipulihkan.';
    });
  }
  if (discardBtn) {
    discardBtn.addEventListener('click', function () {
      try { localStorage.removeItem(KEY); } catch (e) {}
      if (bar) bar.classList.add('hidden');
      if (statusEl) statusEl.textContent = '';
    });
  }

  form.addEventListener('input', function () {
    if (timer) clearTimeout(timer);
    timer = setTimeout(saveDraft, 600);
  });
  form.addEventListener('submit', function () {
    try { localStorage.removeItem(KEY); } catch (e) {}
  });
})();
</script>
</body>
</html>
