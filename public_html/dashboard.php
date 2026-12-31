<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/indexnow.php';
require_once dirname(__DIR__) . '/app_core/verification.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
require_once dirname(__DIR__) . '/app_core/destinations.php';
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

        $tierPricesSync = [];
        $isLivingCatPost = in_array($cat, ['kos', 'apartemen'], true);
        $rawTierCol = $isLivingCatPost ? ($_POST['tier_monthly'] ?? []) : ($_POST['tier_daily'] ?? []);
        if (is_array($rawTierCol)) {
            foreach ($rawTierCol as $tpVal) {
                $tpInt = (int)$tpVal;
                if ($tpInt >= 10000) {
                    $tierPricesSync[] = $tpInt;
                }
            }
        }
        if (!empty($tierPricesSync)) {
            $minTierPrice = min($tierPricesSync);
            $expectedUnit = $isLivingCatPost ? 'bulan' : 'malam';
            if ($price < 10000 || ($unit === $expectedUnit && $minTierPrice < $price)) {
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
        } elseif (mb_strlen($title) < 6 || $city === '' || $province === '' || $landmark === '' || $price < 10000) {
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
            $pdo->prepare('UPDATE properties SET title_en = ?, landmark_en = ?, facilities_en = ?, description_en = ?, curfew_rule_en = ?, ai_guardian_note = ? WHERE id = ?')
                ->execute([$aiGuard['title_en'], $aiGuard['landmark_en'], $aiGuard['facilities_en'], $aiGuard['description_en'], $aiGuard['curfew_rule_en'], $aiGuard['ai_guardian_note'], $propId]);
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
                $pdo->prepare('UPDATE properties SET title_en = ?, landmark_en = ?, facilities_en = ?, description_en = ?, curfew_rule_en = ?, ai_guardian_note = ? WHERE id = ?')
                    ->execute([$aiGuard['title_en'], $aiGuard['landmark_en'], $aiGuard['facilities_en'], $aiGuard['description_en'], $aiGuard['curfew_rule_en'], $aiGuard['ai_guardian_note'], $newPropId]);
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
            $flashOk = 'Kata sandi akun berhasil diperbarui.';
        }
    } elseif ($act === 'toggle_rooms_full') {
        $propId = (int)($_POST['property_id'] ?? 0);
        $owned = require_owned_property($propId, (int)$user['id']);
        $nextRooms = ((int)($owned['rooms_available'] ?? 0) > 0) ? 0 : 1;
        $pdo->prepare('UPDATE properties SET rooms_available = ? WHERE id = ? AND owner_id = ?')->execute([$nextRooms, $propId, (int)$user['id']]);
        log_security_event((int)$user['id'], 'property_rooms_toggled', 'id=' . $propId . ',rooms=' . $nextRooms);
        $flashOk = $nextRooms === 0 ? 'Status properti ditandai Penuh (0 kamar tersedia).' : 'Status properti dibuka kembali (1+ kamar tersedia).';
    } elseif ($act === 'export_my_data') {
        $uProps = $pdo->prepare('SELECT id, category, title, slug, short_slug, province, city, landmark, price_amount, price_unit, rooms_available, status, views_count, wa_clicks, created_at, updated_at FROM properties WHERE owner_id = ? ORDER BY id DESC');
        $uProps->execute([(int)$user['id']]);
        $exportPayload = [
            'exported_at' => date('c'),
            'standard' => 'UU No. 27 Tahun 2022 (UU PDP Pasal 13) & ISO/IEC 27701',
            'account' => [
                'name' => (string)$user['name'],
                'email' => (string)$user['email'],
                'whatsapp' => (string)($user['whatsapp'] ?? ''),
                'created_at' => (string)($user['created_at'] ?? ''),
            ],
            'properties' => $uProps->fetchAll() ?: [],
        ];
        log_security_event((int)$user['id'], 'tenant_data_exported', 'self');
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
foreach ($myProps as $mp) {
    $totalViews += (int)$mp['views_count'];
    $totalWa += (int)$mp['wa_clicks'];
    $ps = $pdo->prepare('SELECT id, file_path, is_cover FROM property_photos WHERE property_id = ? ORDER BY is_cover DESC, id ASC');
    $ps->execute([(int)$mp['id']]);
    $photosByProp[(int)$mp['id']] = $ps->fetchAll();
    $verifyByProp[(int)$mp['id']] = get_or_create_property_verification((int)$mp['id'], (int)$user['id']);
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

$logStmt = $pdo->prepare('SELECT event_type, ip_address, detail, created_at FROM security_logs WHERE user_id = ? AND event_type NOT LIKE "admin_%" ORDER BY id DESC LIMIT 8');
$logStmt->execute([(int)$user['id']]);
$recentLogs = $logStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => 'Dashboard Pemilik — VIST',
    'description' => 'Kelola iklan hunian, perbarui detail properti, pantau pesan WhatsApp, dan unggah foto.',
    'canonical' => seo_base_url() . '/dashboard.php',
    'robots' => 'noindex, nofollow',
]) ?>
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
              <th>Sisa Kamar</th>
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
                <td><?= (int)$pp['rooms_available'] > 0 ? (int)$pp['rooms_available'] . ' kamar' : 'Penuh' ?></td>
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

    <form method="post" action="/dashboard" style="display:flex;flex-direction:column;gap:12px;">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="<?= $editProp ? 'update_property' : 'create_property' ?>">
      <?php if ($editProp): ?>
        <input type="hidden" name="property_id" value="<?= (int)$editProp['id'] ?>">
      <?php endif; ?>
      <input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">

      <div class="grid-2">
        <div>
          <label class="stat-label" for="f_category">Kategori</label>
          <select id="f_category" class="select" name="category">
            <?php
              $preCat = (string)($_GET['cat'] ?? '');
              $validPreCats = ['kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental', 'olahraga-urban', 'laundry'];
              $curCat = (string)($editProp['category'] ?? (in_array($preCat, $validPreCats, true) ? $preCat : 'kos'));
            ?>
            <option value="kos" <?= $curCat === 'kos' ? 'selected' : '' ?>>Kos</option>
            <option value="homestay" <?= $curCat === 'homestay' ? 'selected' : '' ?>>Homestay</option>
            <option value="apartemen" <?= $curCat === 'apartemen' ? 'selected' : '' ?>>Apartemen</option>
            <option value="penginapan" <?= $curCat === 'penginapan' ? 'selected' : '' ?>>Penginapan</option>
            <option value="oleh-oleh" <?= $curCat === 'oleh-oleh' ? 'selected' : '' ?>>Toko Oleh-Oleh &amp; Kuliner</option>
            <option value="rental" <?= $curCat === 'rental' ? 'selected' : '' ?>>Rental Mobil &amp; Motor</option>
            <option value="olahraga-urban" <?= $curCat === 'olahraga-urban' ? 'selected' : '' ?>>Olahraga Urban (Padel, Futsal, Gym &amp; Lapangan)</option>
            <option value="laundry" <?= $curCat === 'laundry' ? 'selected' : '' ?>>Laundry &amp; Dry Clean Antar-Jemput</option>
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
                'hunian' => ['AC', 'WiFi', 'Kamar Mandi Dalam', 'Kasur', 'Lemari', 'Meja Belajar', 'Parkir Motor', 'Parkir Mobil', 'Kulkas', 'Dapur', 'CCTV 24 Jam', 'Akses 24 Jam', 'Laundry', 'Water Heater', 'Full Furnished', 'Sarapan', 'Kolam Renang', 'Area BBQ', 'SNI CHSE', 'Ramah Difabel'],
                'oleh-oleh' => ['Halal MUI', 'Izin P-IRT / BPOM', 'NIB Terverifikasi', 'Kirim Luar Kota', 'Kemasan Vakum', 'Tester Gratis', 'Parkir Bus Wisata', 'Pembayaran QRIS', 'Oleh-Oleh Khas Daerah', 'Batik & Wastra', 'Kopi & Camilan', 'Buka Setiap Hari', 'SNI CHSE', 'Ramah Difabel'],
                'rental' => ['Lepas Kunci', 'Dengan Supir', 'Antar-Jemput Bandara', 'Antar-Jemput Hotel', 'All-In Supir + BBM', 'Mobil Matic', 'Mobil Manual', 'Motor Matic', 'Hiace / Elf Wisata', 'STNK & Pajak Aktif', 'Asuransi All-Risk', 'Helm SNI & Jas Hujan', 'Unit Bersih & Terawat', 'Layanan Darurat 24 Jam'],
                'olahraga-urban' => ['Lapangan Indoor', 'Lapangan Outdoor', 'Lampu Malam LED', 'Sewa Raket & Bola', 'Kamar Bilas & Loker', 'Parkir Luas', 'Booking Slot Online', 'Kantin & Cafe', 'Standar Turnamen', 'Pelatih / Sparring', 'Pembayaran QRIS', 'Akses Kursi Roda'],
                'laundry' => ['Antar-Jemput Gratis', 'Express 3-6 Jam', '1 Mesin 1 Pelanggan', 'Cuci Sepatu & Tas', 'Dry Clean & Jas', 'Setrika Uap', 'Deterjen Hypoallergenic', 'Standar ISO 3758', 'Parfum Premium', 'Timbangan Transparan', 'Pembayaran QRIS', 'Buka Setiap Hari'],
              ];
              $initFacGroup = in_array($curCat, ['oleh-oleh', 'rental', 'olahraga-urban', 'laundry'], true) ? $curCat : 'hunian';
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
            <input id="f_price" class="input" type="number" name="price_amount" min="10000" required value="<?= e((string)($editProp['price_amount'] ?? '')) ?>" placeholder="450000">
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
              <option value="umum" <?= $curGender === 'umum' ? 'selected' : '' ?>>Umum &amp; Keluarga (Homestay/Apartemen)</option>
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
        <span>Saya menyatakan seluruh data iklan (Hunian / Toko Oleh-Oleh / Rental Kendaraan) akurat, legal &amp; sesuai peraturan perundang-undangan RI (UU Perlindungan Konsumen, UU Pangan/Halal &amp; BPOM/P-IRT untuk Oleh-Oleh, serta UU LLAJ/STNK-SIM-Laik Jalan untuk Rental), foto bebas pelanggaran hak cipta, dan saya tunduk penuh pada <a href="/syarat-ketentuan#ketentuan-mitra-usaha" target="_blank" rel="noopener noreferrer">Syarat & Ketentuan</a>.</span>
      </label>

      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button class="btn btn-primary" type="submit"><?= $editProp ? 'Simpan Perubahan' : 'Terbitkan Properti' ?></button>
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
                <button class="btn btn-sm" type="submit"><?= (int)($p['rooms_available'] ?? 0) > 0 ? 'Tandai Penuh' : 'Buka Kamar Lagi' ?></button>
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
    <h2 class="section-title" style="font-size:1.1rem;margin-bottom:6px;">Privasi &amp; Hak Data Akun (Standar ISO &amp; UU PDP)</h2>
    <p class="section-sub" style="margin-bottom:14px;">Anda memiliki kendali penuh atas data akun dan iklan properti Anda sesuai UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.</p>
    <div style="display:grid;gap:14px;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 14px;border:1px solid var(--line);border-radius:12px;">
        <div>
          <strong>Unduh Salinan Data Saya</strong>
          <div class="meta-text" style="font-size:.86rem;">Simpan salinan profil akun dan daftar properti Anda dalam format berkas terstruktur.</div>
        </div>
        <form method="post" action="/dashboard" style="margin:0;">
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
<script src="/assets/app.js?v=102" defer></script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){document.addEventListener('submit',function(e){var f=e.target;if(f&&f.matches&&f.matches('form[data-confirm]')){if(!window.confirm(f.getAttribute('data-confirm')||'Lanjutkan?')){e.preventDefault();}}});})();
</script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){
  var catSel = document.getElementById('f_category');
  if (!catSel) return;
  var unitSel = document.getElementById('f_unit');
  var isEdit = (document.getElementById('formMainTitle') && document.getElementById('formMainTitle').getAttribute('data-is-edit') === '1');
  var cfg = {
    hunian: {
      mainTitle: 'Pasang Iklan Hunian Baru',
      mainSub: 'Setiap iklan hunian baru atau diperbarui langsung tampil di pencarian dan halaman destinasi.',
      titleLbl: 'Judul Properti',
      titlePh: 'Contoh: Vila Tropis Canggu Dekat Pantai Batu Bolong',
      landmarkLbl: 'Patokan Terdekat (Stasiun, Wisata, atau Kampus)',
      landmarkPh: 'Contoh: 5 menit ke Pantai Batu Bolong',
      facLbl: 'Fasilitas Hunian (pisahkan dengan koma)',
      facPh: 'AC, WiFi 50Mbps, KM Dalam, Parkir, SNI CHSE',
      priceLbl: 'Tarif Sewa (Rp)',
      pricePh: '450000',
      descLbl: 'Deskripsi Hunian',
      descPh: 'Jelaskan keunggulan kamar/unit, akses transportasi, lingkungan sekitar, dan aturan hunian...',
      specHead: 'Spesifikasi & Aturan Hunian (Tampil di Bagian Atas Halaman)',
      specSub: 'Otomatis menyesuaikan tab Kos, Apartemen, Homestay, atau Penginapan.',
      roomsLbl: 'Sisa Kamar',
      sizeLbl: 'Ukuran Kamar',
      sizePh: '3 × 3 m',
      depositLbl: 'Deposit / Jaminan (Rp)',
      minStayLbl: 'Min. Sewa (Bulan)',
      curfewLbl: 'Aturan Jam Malam / Akses',
      curfewPh: 'Akses 24 Jam',
      geoHint: 'Jika berdiri di lokasi kos/apartemen, ketuk tombol GPS agar rute Google Maps akurat hingga depan gerbang.',
      tierHeadPrefix: 'Daftar Tipe Kamar / Unit & Harga',
      tierSub: 'Contoh: Tipe A Non-AC Rp1.000.000/bln, Tipe B AC Rp1.300.000/bln. Otomatis terhubung ke Kalkulator Sewa.',
      tierBtn: '+ Tambah Tipe Kamar',
      rowPh: ['Nama Tipe (mis. Tipe A · Non-AC)', 'Ukuran (mis. 3 × 3 m)', 'Harga/Bulan (Rp)', 'Harga/Tahun (opsional)', 'Harga/Malam (opsional)', 'Sisa kamar', 'Listrik (Token / Termasuk)', 'Keunggulan singkat kamar'],
      showGender: true, showElec: true, showDepositStay: true
    },
    'oleh-oleh': {
      mainTitle: 'Daftarkan Toko Oleh-Oleh & Kuliner',
      mainSub: 'Tampilkan toko oleh-oleh, sentra batik/wastra, atau kuliner khas Anda langsung ke wisatawan Nusantara.',
      titleLbl: 'Nama Toko / Sentra Oleh-Oleh',
      titlePh: 'Contoh: Pusat Bakpia Pathok 25 & Batik Khas Malioboro',
      landmarkLbl: 'Lokasi Strategis / Dekat Wisata',
      landmarkPh: 'Contoh: 3 menit dari Jl. Malioboro · Parkir Bus Wisata',
      facLbl: 'Keunggulan, Sertifikasi & Layanan Toko (pisahkan koma)',
      facPh: 'Halal MUI, Izin P-IRT / BPOM, Kirim Luar Kota, Parkir Bus Wisata, Tester Gratis',
      priceLbl: 'Harga Mulai (Rp)',
      pricePh: '35000',
      descLbl: 'Deskripsi Toko & Produk Unggulan',
      descPh: 'Jelaskan produk khas paling laris, daya tahan kemasan, sertifikasi Halal/BPOM/P-IRT, jam buka, dan layanan kirim luar kota...',
      specHead: 'Profil Toko, Jam Buka & Ketentuan Belanja',
      specSub: 'Menampilkan informasi resmi toko oleh-oleh, daya tahan produk, dan jam operasional kepada wisatawan.',
      roomsLbl: 'Jumlah Varian Produk Unggulan',
      sizeLbl: 'Daya Tahan / Kemasan',
      sizePh: 'Tahan 7–14 hari · Kemasan Vakum',
      depositLbl: 'Deposit / Jaminan (Rp)',
      minStayLbl: 'Min. Order (Paket)',
      curfewLbl: 'Jam Operasional Toko',
      curfewPh: 'Buka Setiap Hari 07.00–21.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di toko agar wisatawan & bus pariwisata diarahkan tepat ke depan toko.',
      tierHeadPrefix: 'Daftar Paket / Produk Oleh-Oleh & Harga',
      tierSub: 'Contoh: Bakpia Kering Isi 20 Rp45.000/paket, Paket Hampers Batik & Kopi Rp150.000/paket.',
      tierBtn: '+ Tambah Produk / Paket',
      rowPh: ['Nama Produk / Paket (mis. Bakpia Kering Isi 20)', 'Berat / Isi (mis. 500 gr · Isi 20)', 'Harga/Paket (Rp)', 'Harga Grosir / Lusin (opsional)', 'Harga Eceran (opsional)', 'Stok tersedia', 'Sertifikasi (Halal MUI / P-IRT / BPOM)', 'Keunggulan produk (mis. Tahan 14 hari, kirim luar kota)'],
      showGender: false, showElec: false, showDepositStay: false
    },
    rental: {
      mainTitle: 'Daftarkan Usaha Rental Mobil & Motor',
      mainSub: 'Tampilkan daftar armada mobil, motor, atau Hiace wisata Anda dengan tarif transparan & 0% komisi.',
      titleLbl: 'Nama Usaha Rental & Armada Utama',
      titlePh: 'Contoh: Bali Trans Rental — Avanza, Innova, Hiace & NMAX',
      landmarkLbl: 'Area Layanan / Titik Antar-Jemput',
      landmarkPh: 'Contoh: Antar-Jemput Bandara Ngurah Rai, Kuta, Canggu & Ubud',
      facLbl: 'Layanan, Armada & Syarat Rental (pisahkan koma)',
      facPh: 'Lepas Kunci, Dengan Supir, Antar-Jemput Bandara, STNK Aktif, Helm SNI, Asuransi All-Risk',
      priceLbl: 'Tarif Sewa Mulai (Rp)',
      pricePh: '85000',
      descLbl: 'Deskripsi Armada, Syarat & Ketentuan Sewa',
      descPh: 'Jelaskan daftar armada & tahun kendaraan, syarat lepas kunci (KTP & SIM A/C aktif), area antar-jemput, kebijakan overtime, dan opsi supir/BBM...',
      specHead: 'Spesifikasi Armada, Jam Layanan & Syarat Sewa',
      specSub: 'Menampilkan ketersediaan unit, tahun armada, deposit jaminan, dan jam layanan rental secara transparan.',
      roomsLbl: 'Jumlah Unit Armada Tersedia',
      sizeLbl: 'Tahun & Transmisi Armada',
      sizePh: '2022–2026 · Matic & Manual',
      depositLbl: 'Deposit / Jaminan Sewa (Rp)',
      minStayLbl: 'Min. Durasi Sewa (Hari)',
      curfewLbl: 'Jam Layanan & Kebijakan Overtime',
      curfewPh: 'Layanan 24 Jam · Overtime 10%/jam',
      geoHint: 'Ketuk tombol GPS saat berada di garasi/pool rental agar titik penjemputan akurat di Google Maps.',
      tierHeadPrefix: 'Daftar Armada / Kendaraan & Tarif Sewa',
      tierSub: 'Contoh: Honda Scoopy Rp85.000/hari, Toyota Avanza Matic Rp350.000/hari, Hiace + Supir Rp1.200.000/hari.',
      tierBtn: '+ Tambah Armada',
      rowPh: ['Nama Kendaraan (mis. Toyota Avanza Matic / NMAX 155)', 'Kapasitas / Tahun (mis. 7 Kursi · 2024)', 'Tarif Bulanan (opsional)', 'Tarif Mingguan (opsional)', 'Tarif / Hari (Rp)', 'Unit tersedia', 'Layanan (Lepas Kunci / + Supir)', 'Fasilitas unit (AC dingin, helm SNI, antar bandara)'],
      showGender: false, showElec: false, showDepositStay: true
    },
    'olahraga-urban': {
      mainTitle: 'Daftarkan Venue Olahraga Urban',
      mainSub: 'Tampilkan lapangan Padel, Mini Soccer, Futsal, Tenis, atau Gym Anda dengan sistem direktori transparan & 0% komisi.',
      titleLbl: 'Nama Venue / Arena Olahraga',
      titlePh: 'Contoh: Kemang Padel & Urban Sports Arena',
      landmarkLbl: 'Patokan Terdekat / Kawasan',
      landmarkPh: 'Contoh: 5 menit dari MRT Cipete Raya · Parkir Luas',
      facLbl: 'Fasilitas Lapangan & Arena (pisahkan koma)',
      facPh: 'Lapangan Indoor, Lampu Malam LED, Sewa Raket & Bola, Kamar Bilas & Loker, Parkir Luas',
      priceLbl: 'Tarif Sewa Mulai (Rp)',
      pricePh: '250000',
      descLbl: 'Deskripsi Venue, Jenis Lapangan & Aturan Main',
      descPh: 'Jelaskan jenis lapangan (Padel/Futsal/Tenis/Gym), jenis permukaan/rumput, jam operasional, aturan reschedule, dan fasilitas pendukung...',
      specHead: 'Spesifikasi Arena, Jam Buka & Aturan Booking',
      specSub: 'Menampilkan jumlah lapangan, spesifikasi arena, dan jam operasional venue secara transparan.',
      roomsLbl: 'Jumlah Lapangan / Studio',
      sizeLbl: 'Jenis Lapangan & Lantai',
      sizePh: '4 Court Panoramic Indoor · Rumput FIFA',
      depositLbl: 'DP / Deposit Booking (Rp)',
      minStayLbl: 'Min. Durasi Main (Jam)',
      curfewLbl: 'Jam Operasional Arena',
      curfewPh: 'Setiap Hari 06.00-23.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di venue agar pemain langsung diarahkan tepat ke gerbang arena.',
      tierHeadPrefix: 'Daftar Lapangan / Paket Main & Tarif',
      tierSub: 'Contoh: Court 1 Reguler Rp250.000/jam, Prime Time Malam Rp350.000/jam.',
      tierBtn: '+ Tambah Lapangan / Paket',
      rowPh: ['Nama Lapangan / Paket (mis. Court 1 Panoramic)', 'Kapasitas (mis. 4 Pemain / 7v7)', 'Tarif Member Bulanan (opsional)', 'Tarif Paket 10 Jam (opsional)', 'Tarif / Jam (Rp)', 'Slot tersedia', 'Tipe (Indoor / Outdoor)', 'Fasilitas (Lampu LED, sewa raket, kamar bilas)'],
      showGender: false, showElec: false, showDepositStay: true
    },
    laundry: {
      mainTitle: 'Daftarkan Outlet Laundry & Dry Clean',
      mainSub: 'Tampilkan layanan laundry kiloan, express, dry clean, dan cuci sepatu Anda langsung ke penghuni kos & wisatawan tanpa komisi.',
      titleLbl: 'Nama Outlet Laundry',
      titlePh: 'Contoh: VIST Clean Express & Sneaker Spa Menteng',
      landmarkLbl: 'Area Jangkauan Antar-Jemput',
      landmarkPh: 'Contoh: Gratis antar-jemput radius 5 km area Menteng & Sudirman',
      facLbl: 'Layanan, Standar Kebersihan & Keunggulan (pisahkan koma)',
      facPh: 'Antar-Jemput Gratis, Express 3-6 Jam, 1 Mesin 1 Pelanggan, Cuci Sepatu & Tas, Standar ISO 3758',
      priceLbl: 'Tarif Mulai (Rp)',
      pricePh: '12000',
      descLbl: 'Deskripsi Layanan, Estimasi Pengerjaan & Garansi',
      descPh: 'Jelaskan paket cuci kiloan/satuan, layanan express, standar 1 mesin 1 pelanggan, deterjen ramah kulit, dan area antar-jemput...',
      specHead: 'Profil Outlet, Jam Operasional & Ketentuan Antar-Jemput',
      specSub: 'Menampilkan standar pengerjaan, jam buka, dan ketentuan minimum order antar-jemput kepada pelanggan.',
      roomsLbl: 'Jumlah Paket Layanan Utama',
      sizeLbl: 'Estimasi Pengerjaan',
      sizePh: 'Reguler 24 Jam · Express 4-6 Jam',
      depositLbl: 'Biaya Antar-Jemput (Rp, 0 = Gratis)',
      minStayLbl: 'Min. Order Antar-Jemput (Kg)',
      curfewLbl: 'Jam Operasional Outlet',
      curfewPh: 'Setiap Hari 07.00-21.00 WIB',
      geoHint: 'Ketuk tombol GPS saat berada di outlet agar pelanggan & kurir langsung menemukan lokasi tepat.',
      tierHeadPrefix: 'Daftar Paket Laundry & Tarif',
      tierSub: 'Contoh: Cuci Lipat Reguler Rp10.000/kg, Express 6 Jam Rp18.000/kg, Deep Clean Sepatu Rp45.000/pasang.',
      tierBtn: '+ Tambah Paket Laundry',
      rowPh: ['Nama Paket (mis. Cuci Setrika Express 6 Jam)', 'Estimasi (mis. Selesai 6 Jam)', 'Paket Langganan Bulanan (opsional)', 'Paket 30 Kg (opsional)', 'Tarif / Kg atau Paket (Rp)', 'Kuota harian', 'Standar (1 Mesin 1 Pelanggan / ISO 3758)', 'Keunggulan (Gratis antar-jemput, setrika uap)'],
      showGender: false, showElec: false, showDepositStay: true
    }
  };
  function setTxt(id, val){ var el = document.getElementById(id); if (el) el.textContent = val; }
  function setPh(id, val){ var el = document.getElementById(id); if (el) el.setAttribute('placeholder', val); }
  function setVis(id, show){ var el = document.getElementById(id); if (el) el.classList.toggle('hidden', !show); }
  function applyRowPlaceholders(phList){
    var names = ['tier_name[]','tier_size[]','tier_monthly[]','tier_yearly[]','tier_daily[]','tier_rooms_left[]','tier_elec[]','tier_highlights[]'];
    names.forEach(function(n, idx){
      document.querySelectorAll('#roomTierRows [name="' + n + '"]').forEach(function(inp){
        inp.setAttribute('placeholder', phList[idx] || '');
      });
    });
  }
  function applyCategoryMode(isUserChange){
    var raw = catSel.value || 'kos';
    var key = (raw === 'oleh-oleh' || raw === 'rental' || raw === 'olahraga-urban' || raw === 'laundry') ? raw : 'hunian';
    var c = cfg[key];
    if (!isEdit) setTxt('formMainTitle', c.mainTitle);
    setTxt('formMainSub', c.mainSub);
    setTxt('lbl_title', c.titleLbl); setPh('f_title', c.titlePh);
    setTxt('lbl_landmark', c.landmarkLbl); setPh('f_landmark', c.landmarkPh);
    setTxt('lbl_facilities', c.facLbl); setPh('f_facilities', c.facPh);
    setTxt('lbl_price', c.priceLbl); setPh('f_price', c.pricePh);
    setTxt('lbl_description', c.descLbl); setPh('f_description', c.descPh);
    setTxt('suiteSpecHeading', c.specHead); setTxt('suiteSpecSub', c.specSub);
    setTxt('lbl_rooms_avail', c.roomsLbl);
    setTxt('lbl_room_size', c.sizeLbl); setPh('f_room_size', c.sizePh);
    setTxt('lbl_deposit', c.depositLbl);
    setTxt('lbl_min_stay', c.minStayLbl);
    setTxt('lbl_curfew', c.curfewLbl); setPh('f_curfew', c.curfewPh);
    setTxt('geoFillStatus', c.geoHint);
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
      btn.classList.toggle('hidden', btn.getAttribute('data-fac-group') !== key);
    });
    if (isUserChange && unitSel) {
      if (raw === 'oleh-oleh') unitSel.value = 'paket';
      else if (raw === 'rental') unitSel.value = 'hari';
      else if (raw === 'olahraga-urban') unitSel.value = 'jam';
      else if (raw === 'laundry') unitSel.value = 'kg';
      else if (raw === 'kos' || raw === 'apartemen') unitSel.value = 'bulan';
      else unitSel.value = 'malam';
    }
    var rc = document.getElementById('catRouteCalc');
    if (rc) {
      if (raw === 'oleh-oleh') rc.textContent = 'Tampilan: Katalog Produk & Paket Oleh-Oleh';
      else if (raw === 'rental') rc.textContent = 'Tampilan: Daftar Armada & Tarif Rental';
      else if (raw === 'olahraga-urban') rc.textContent = 'Tampilan: Direktori Venue & Slot Olahraga Urban';
      else if (raw === 'laundry') rc.textContent = 'Tampilan: Direktori Outlet & Paket Laundry';
      else if (raw === 'kos' || raw === 'apartemen') rc.textContent = 'Kalkulator: Sewa Bulanan';
      else rc.textContent = 'Kalkulator: Menginap Harian';
    }
    applyRowPlaceholders(c.rowPh);
  }
  catSel.addEventListener('change', function(){ applyCategoryMode(true); });
  var addBtn = document.getElementById('addRoomTierBtn');
  if (addBtn) addBtn.addEventListener('click', function(){ setTimeout(function(){ applyCategoryMode(false); }, 30); });
  applyCategoryMode(false);
})();
</script>
</body>
</html>
