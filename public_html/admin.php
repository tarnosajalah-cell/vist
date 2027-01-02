<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/editorial_commerce.php';
require_once dirname(__DIR__) . '/app_core/editorial_trends.php';
require_once dirname(__DIR__) . '/app_core/indexnow.php';
require_once dirname(__DIR__) . '/app_core/verification.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
require_once dirname(__DIR__) . '/app_core/totp.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
require_once dirname(__DIR__) . '/app_core/interactions.php';
require_once dirname(__DIR__) . '/app_core/newsletter.php';
require_once dirname(__DIR__) . '/app_core/error_monitor.php';
require_once dirname(__DIR__) . '/app_core/owner_cloudflare_analytics.php';
$usCoreFile = dirname(__DIR__) . '/app_core/urban_sports.php';
if (is_file($usCoreFile)) {
    require_once $usCoreFile;
} else {
    require_once __DIR__ . '/inc_urban_sports.php';
}
$ldCoreFile = dirname(__DIR__) . '/app_core/laundry_hub.php';
if (is_file($ldCoreFile)) {
    require_once $ldCoreFile;
} else {
    require_once __DIR__ . '/inc_laundry_hub.php';
}
boot_security();
send_no_cache_headers();
header('X-Robots-Tag: noindex, nofollow, noarchive');

$cfg = app_config();
$secretSlug = (string)($cfg['admin_secret_slug'] ?? 'v-ctrl-9x7k2m');
$gate = (string)($_GET['gate'] ?? '');
if ($gate === '' || !hash_equals($secretSlug, $gate)) {
    http_response_code(404);
    exit('404 Not Found');
}

$adminPath = '/' . $secretSlug;
$adminUser = current_user();
if (!$adminUser) {
    $loginErr = '';
    $dummyHash = '$2y$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMUW';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['act'] ?? '') === 'admin_login') {
        verify_csrf();
        verify_honeypot('hp_website', true);
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if (!check_rate_limit('admin_login', client_ip() . '|' . $email, 5, 900)) {
            $loginErr = 'Terlalu banyak percobaan. Coba 15 menit lagi.';
        } else {
            $stmt = db()->prepare('SELECT id, password_hash, role FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            $targetHash = $row ? (string)$row['password_hash'] : $dummyHash;
            $valid = password_verify($password, $targetHash);
            if (!$row || !$valid || ($row['role'] ?? '') !== 'admin') {
                log_security_event($row ? (int)$row['id'] : null, 'admin_login_failed', $email);
                $loginErr = 'Kredensial tidak sah.';
            } else {
                maybe_rehash_password((int)$row['id'], $password, (string)$row['password_hash']);
                $now = time();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$row['id'];
                $_SESSION['2fa_verified'] = false;
                $_SESSION['2fa_next'] = $adminPath;
                $_SESSION['_last_seen'] = $now;
                $_SESSION['_created_at'] = $now;
                $_SESSION['_rotated_at'] = $now;
                log_security_event((int)$row['id'], 'admin_login_success', $email);
                header('Location: /2fa');
                exit;
            }
        }
    }
    echo '<!DOCTYPE html><html lang="id"><head>' . seo_render_head([
        'title' => 'Akses Pemilik',
        'description' => 'Restricted',
        'canonical' => seo_base_url() . $adminPath,
        'robots' => 'noindex, nofollow',
    ]) . '<link rel="stylesheet" href="/assets/vist-owner-telemetry.css?v=1">
</head><body><main class="container section" style="max-width:420px;margin-top:48px;"><div class="panel">';
    echo '<div class="guide-meta" style="margin-bottom:6px;">Panel Pemilik VIST</div>';
    echo '<h1 class="section-title" style="font-size:1.35rem;margin-bottom:16px;">Masuk Pemilik</h1>';
    if ($loginErr !== '') {
        echo '<div class="alert alert-err">' . e($loginErr) . '</div>';
    }
    echo '<form method="post" action="' . e($adminPath) . '" style="display:flex;flex-direction:column;gap:12px;">';
    echo csrf_field();
    echo '<input type="hidden" name="act" value="admin_login">';
    echo honeypot_field() . turnstile_widget();
    echo '<input class="input" type="email" name="email" required autocomplete="email" placeholder="Email Admin">';
    echo '<input class="input" type="password" name="password" required autocomplete="current-password" placeholder="Kata Sandi">';
    echo '<button class="btn btn-primary" type="submit">Masuk Pusat Kendali</button>';
    echo '</form></div></main><script src="/assets/app.js?v=117" defer></script></body></html>';
    exit;
}

if (($adminUser['role'] ?? '') !== 'admin') {
    log_security_event((int)$adminUser['id'], 'admin_access_denied', $gate);
    http_response_code(404);
    exit('404 Not Found');
}

$admin = $adminUser;
if (empty($_SESSION['2fa_verified'])) {
    $_SESSION['2fa_next'] = $adminPath;
    header('Location: /2fa');
    exit;
}
$pdo = db();
ensure_property_plan_columns($pdo);
$flashOk = '';
$flashErr = '';
$allowedTabs = ['overview', 'properti', 'olahraga', 'laundry', 'konten', 'interaksi', 'analitik', 'pantau-artikel', 'partner', 'pengguna', 'laporan', 'keamanan', 'sistem'];
$cmsFormErrors = [];
$cmsFormData = [];
$tab = sanitize_url_slug((string)($_GET['tab'] ?? 'overview'));
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = (string)($_POST['act'] ?? '');
    $targetId = (string)($_POST['target_id'] ?? '');
    $sig = (string)($_POST['sig'] ?? '');
    ensure_affiliates_table($pdo);
    if ($act === 'ai_test_gemini') {
        header('Content-Type: application/json; charset=UTF-8');
        $tRes = gemini_test_connection();
        log_security_event((int)$admin['id'], 'admin_gemini_test', !empty($tRes['ok']) ? ('ok:' . ($tRes['model'] ?? '')) : 'fail');
        echo json_encode($tRes, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($act === 'ai_generate_affiliate') {
        header('Content-Type: application/json; charset=UTF-8');
        $affUrl = (string)($_POST['affiliate_url'] ?? '');
        $affCat = sanitize_url_slug((string)($_POST['category'] ?? 'auto'));
        $affPartner = trim(strip_tags((string)($_POST['partner_name'] ?? '')));
        $affPartner = detect_affiliate_partner($affUrl, $affPartner);
        $affHint = trim(strip_tags((string)($_POST['hint'] ?? '')));
        $imgPrevB64 = (string)($_POST['image_preview_b64'] ?? '');
        $existingImg = affiliate_safe_image_path((string)($_POST['image_url'] ?? ''));
        $srcImgPost = trim((string)($_POST['source_image_url'] ?? ''));
        $aiRes = gemini_generate_affiliate_copy($affUrl, $affCat, $affPartner, $affHint, $imgPrevB64, $existingImg, $srcImgPost);
        log_security_event((int)$admin['id'], 'admin_gemini_copy', 'mode=' . ($aiRes['mode'] ?? 'err'));
        echo json_encode($aiRes, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($act === 'test_generate_editorial_article') {
        ec_require_platform_owner();
        $genRes = editorial_generate_from_trends($pdo, true, 1);
        log_security_event((int)$admin['id'], 'admin_test_generate_article', !empty($genRes['ok']) ? ('ok:' . ($genRes['model_used'] ?? 'gemini-4')) : ('err:' . substr((string)($genRes['error'] ?? ''), 0, 120)));
        if (!empty($genRes['ok'])) {
            $flashOk = 'Artikel baru berhasil dibuat oleh ' . (string)($genRes['model_used'] ?? 'gemini-4-hydrogen')
                . ' (' . number_format((int)($genRes['chars_id'] ?? 0), 0, ',', '.') . ' karakter · tier ' . (string)($genRes['tier'] ?? 'regular') . '): "'
                . (string)($genRes['title_id'] ?? '') . '" -> /artikel/' . (string)($genRes['slug'] ?? '');
        } else {
            $flashErr = (string)($genRes['error'] ?? 'Gagal membuat artikel uji Gemini 4.');
        }
    }
    if ($act === 'add_affiliate_conversion') {
        ec_require_platform_owner();
        ec_ensure_tables($pdo);
        $convMerchant = trim((string)($_POST['merchant_name'] ?? ''));
        $convCat = trim((string)($_POST['category'] ?? 'travel'));
        $convArt = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)($_POST['article_slug'] ?? '')))) ?? '';
        $convCountry = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($_POST['country_code'] ?? 'ID')) ?: 'ID', 0, 2));
        $convOrderVal = max(0, (int)($_POST['order_value_idr'] ?? 0));
        $convEst = max(0, (int)($_POST['estimated_commission_idr'] ?? 0));
        $convConf = max(0, (int)($_POST['confirmed_commission_idr'] ?? 0));
        $convStatus = in_array((string)($_POST['status'] ?? 'pending'), ['pending', 'confirmed', 'reversed'], true) ? (string)$_POST['status'] : 'pending';
        $convRef = substr(trim((string)($_POST['merchant_ref'] ?? '')), 0, 120);
        $convDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['event_date'] ?? '')) ? (string)$_POST['event_date'] : gmdate('Y-m-d');
        if ($convMerchant !== '') {
            $stmtConv = $pdo->prepare('INSERT INTO affiliate_conversions (offer_id, article_slug, merchant_name, category, country_code, order_value_idr, estimated_commission_idr, confirmed_commission_idr, status, merchant_ref, event_date, reconciled_at) VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmtConv->execute([
                $convArt,
                substr($convMerchant, 0, 120),
                substr($convCat, 0, 60),
                $convCountry,
                $convOrderVal,
                $convEst,
                $convConf,
                $convStatus,
                $convRef,
                $convDate,
                $convStatus === 'confirmed' ? gmdate('Y-m-d H:i:s') : null,
            ]);
            log_security_event((int)$admin['id'], 'admin_reconcile_affiliate', $convMerchant . ':' . $convStatus);
            $flashOk = 'Catatan konversi dan rekonsiliasi komisi berhasil disimpan.';
        }
    }
    if ($act === 'add_affiliate') {
        $validUrl = validate_affiliate_url((string)($_POST['affiliate_url'] ?? ''));
        $partnerName = mb_substr(trim(strip_tags((string)($_POST['partner_name'] ?? ''))), 0, 80);
        $affCat = sanitize_url_slug((string)($_POST['category'] ?? 'auto'));
        $affTitle = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 160);
        $affSub = mb_substr(trim(strip_tags((string)($_POST['subtitle'] ?? ''))), 0, 260);
        $affBadge = mb_substr(trim(strip_tags((string)($_POST['badge_text'] ?? 'Partner Perjalanan'))), 0, 60);
        $affCta = mb_substr(trim(strip_tags((string)($_POST['cta_label'] ?? 'Cek Promo'))), 0, 60);
        $affCity = mb_substr(trim(strip_tags((string)($_POST['target_city'] ?? ''))), 0, 80);
        $hasImageText = !empty($_POST['has_image_text']) ? 1 : 0;
        $affImg = affiliate_safe_image_path((string)($_POST['image_url'] ?? ''));
        $affGalleryArr = [];
        $rawGalPost = trim((string)($_POST['gallery_images'] ?? ''));
        if ($rawGalPost !== '') {
            $decGal = json_decode($rawGalPost, true);
            if (is_array($decGal)) {
                foreach ($decGal as $gItem) {
                    if (is_string($gItem)) {
                        $safeG = affiliate_safe_image_path($gItem);
                        if ($safeG !== '' && !in_array($safeG, $affGalleryArr, true)) {
                            $affGalleryArr[] = $safeG;
                        }
                    }
                }
            }
        }
        $srcImgUrl = trim((string)($_POST['source_image_url'] ?? ''));
        $sharedPhotoB64 = trim((string)($_POST['shared_photo_b64'] ?? ''));
        if (!empty($_FILES['affiliate_photo']['tmp_name'])) {
            $up = affiliate_upload_image($_FILES['affiliate_photo']);
            if (!empty($up['ok'])) {
                $affImg = (string)$up['path'];
            } else {
                $flashErr = (string)$up['error'];
            }
        } elseif ($sharedPhotoB64 !== '') {
            $upB64 = affiliate_save_base64_image($sharedPhotoB64);
            if (!empty($upB64['ok'])) {
                $affImg = (string)$upB64['path'];
            } else {
                $flashErr = (string)$upB64['error'];
            }
        } elseif ($affImg === '' && $srcImgUrl !== '') {
            $affImg = affiliate_download_image($srcImgUrl);
        }
        if ($affImg !== '' && !in_array($affImg, $affGalleryArr, true)) {
            array_unshift($affGalleryArr, $affImg);
        }
        if (count($affGalleryArr) < 5 && $validUrl !== null && $flashErr === '') {
            $galAuto = affiliate_fetch_gallery_smart($validUrl, $affTitle, $partnerName, $affCity, $affImg, 5);
            foreach (($galAuto['gallery'] ?? []) as $gp) {
                if (is_string($gp) && $gp !== '' && !in_array($gp, $affGalleryArr, true)) {
                    $affGalleryArr[] = $gp;
                }
            }
            if ($affImg === '' && !empty($affGalleryArr)) {
                $affImg = $affGalleryArr[0];
            }
        }
        $affGalleryJson = !empty($affGalleryArr) ? (json_encode(array_slice($affGalleryArr, 0, 6), JSON_UNESCAPED_SLASHES) ?: '[]') : '[]';
        if ($hasImageText === 1) {
            $affTitle = '';
            $affSub = '';
        }
        if ($flashErr === '' && $validUrl === null) {
            $flashErr = 'Tautan partner valid (https://) wajib diisi.';
        } elseif ($flashErr === '' && $hasImageText === 1 && ($affImg === '' || $affCta === '')) {
            $flashErr = 'Mode Poster membutuhkan foto/banner produk dan teks tombol CTA.';
        } elseif ($flashErr === '' && $hasImageText === 0 && ($affTitle === '' || $affSub === '')) {
            $flashErr = 'Tautan partner, judul, dan deskripsi wajib diisi.';
        } elseif ($flashErr === '') {
            $resolvedCat = detect_affiliate_category($validUrl, $affTitle, $affSub, $affBadge . ' ' . $affCta . ' ' . $affCity, $affCat);
            $stmt = $pdo->prepare('INSERT INTO affiliate_offers (partner_name, category, title, subtitle, badge_text, cta_label, affiliate_url, image_url, gallery_images, has_image_text, target_city) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $resolvedPartner = detect_affiliate_partner($validUrl, $partnerName);
            $stmt->execute([$resolvedPartner, $resolvedCat, $affTitle, $affSub, $affBadge !== '' ? $affBadge : 'Partner Perjalanan', $affCta !== '' ? $affCta : 'Cek Promo', $validUrl, $affImg, $affGalleryJson, $hasImageText, $affCity]);
            log_security_event((int)$admin['id'], 'admin_add_affiliate', $affTitle !== '' ? $affTitle : ('poster:' . $affCta));
            $flashOk = $hasImageText === 1
                ? 'Kartu afiliasi Mode Poster berhasil ditayangkan (gambar penuh fit-to-card + tombol CTA).'
                : ('Kartu afiliasi berhasil ditayangkan' . ($affImg !== '' ? ' dengan foto produk asli.' : ' di beranda VIST.'));
        }
    } elseif ($act === 'update_affiliate_photo' && verify_signed_action('update_affiliate_photo', $targetId, $sig)) {
        $curRow = $pdo->prepare('SELECT image_url FROM affiliate_offers WHERE id = ?');
        $curRow->execute([(int)$targetId]);
        $oldImg = (string)($curRow->fetchColumn() ?: '');
        $newImg = '';
        $srcImgUrl = trim((string)($_POST['source_image_url'] ?? ''));
        if (!empty($_FILES['affiliate_photo']['tmp_name'])) {
            $up = affiliate_upload_image($_FILES['affiliate_photo']);
            if (!empty($up['ok'])) {
                $newImg = (string)$up['path'];
            } else {
                $flashErr = (string)$up['error'];
            }
        } elseif ($srcImgUrl !== '') {
            $newImg = affiliate_download_image($srcImgUrl);
            if ($newImg === '') {
                $flashErr = 'Foto dari URL tersebut tidak bisa diambil. Coba unggah langsung dari galeri.';
            }
        } else {
            $flashErr = 'Pilih file foto atau tempel URL foto produk asli terlebih dahulu.';
        }
        if ($flashErr === '' && $newImg !== '') {
            $pdo->prepare('UPDATE affiliate_offers SET image_url = ? WHERE id = ?')->execute([$newImg, (int)$targetId]);
            if ($oldImg !== '' && $oldImg !== $newImg) {
                affiliate_delete_local_image($oldImg);
            }
            $flashOk = 'Foto produk asli kartu afiliasi berhasil diperbarui.';
        }
    } elseif ($act === 'fetch_affiliate_photo' && verify_signed_action('fetch_affiliate_photo', $targetId, $sig)) {
        $curRow = $pdo->prepare('SELECT affiliate_url, image_url, gallery_images, title, partner_name, target_city, category FROM affiliate_offers WHERE id = ?');
        $curRow->execute([(int)$targetId]);
        $rowData = $curRow->fetch();
        if (is_array($rowData) && (!empty($rowData['affiliate_url']) || !empty($rowData['image_url']))) {
            $oldGal = affiliate_parse_gallery_images($rowData);
            $galRes = affiliate_fetch_gallery_smart((string)($rowData['affiliate_url'] ?? ''), (string)($rowData['title'] ?? ''), (string)($rowData['partner_name'] ?? ''), (string)($rowData['target_city'] ?? ''), '', 5, (string)($rowData['category'] ?? ''));
            $dl = (string)($galRes['primary'] ?? '');
            $newGal = is_array($galRes['gallery'] ?? null) ? $galRes['gallery'] : [];
            if ($dl !== '') {
                $galJson = json_encode($newGal, JSON_UNESCAPED_SLASHES) ?: '[]';
                $pdo->prepare('UPDATE affiliate_offers SET image_url = ?, gallery_images = ?, has_image_text = 0 WHERE id = ?')->execute([$dl, $galJson, (int)$targetId]);
                affiliate_delete_gallery_images($oldGal, $newGal);
                affiliate_v2_mark_verified((int)$targetId, (int)($galRes['indoor_count'] ?? 0), (int)($galRes['outdoor_count'] ?? 0));
                $flashOk = count($newGal) . ' foto objek indoor & outdoor terverifikasi Gemini Vision berhasil dipasang (mode Harmonica aktif).';
            } else {
                $flashErr = 'Situs partner membatasi pengambilan foto otomatis untuk tautan ini. Gunakan tombol Ganti Foto untuk unggah langsung atau tempel URL foto produknya.';
            }
        }
    } elseif ($act === 'upgrade_all_affiliate_photos' && verify_signed_action('upgrade_all_affiliate_photos', 'all', $sig)) {
        $upRes = affiliate_upgrade_online_offers($pdo, 2, false);
        log_security_event((int)$admin['id'], 'admin_upgrade_all_affiliate_photos', 'upgraded=' . (int)$upRes['upgraded']);
        $remCnt = (int)($upRes['remaining'] ?? 0);
        if ((int)$upRes['upgraded'] > 0) {
            $flashOk = (int)$upRes['upgraded'] . ' kartu partner berhasil diperbarui dengan foto objek Indoor & Outdoor terverifikasi Gemini Vision.' . ($remCnt > 0 ? ' Klik tombol sekali lagi untuk memproses kartu berikutnya.' : '');
        } else {
            $flashOk = 'Semua kartu partner sudah menggunakan foto Indoor & Outdoor terverifikasi (' . (int)$upRes['checked'] . ' kartu diperiksa).';
        }
    } elseif ($act === 'toggle_affiliate' && verify_signed_action('toggle_affiliate', $targetId, $sig)) {
        $pdo->prepare('UPDATE affiliate_offers SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([(int)$targetId]);
        $flashOk = 'Status kartu afiliasi diperbarui.';
    } elseif ($act === 'toggle_affiliate_poster' && verify_signed_action('toggle_affiliate_poster', $targetId, $sig)) {
        $chkRow = $pdo->prepare('SELECT image_url, has_image_text FROM affiliate_offers WHERE id = ?');
        $chkRow->execute([(int)$targetId]);
        $pInfo = $chkRow->fetch();
        $hasImgNow = is_array($pInfo) && affiliate_safe_image_path((string)($pInfo['image_url'] ?? '')) !== '';
        $curPoster = is_array($pInfo) && !empty($pInfo['has_image_text']);
        if (!$curPoster && !$hasImgNow) {
            $flashErr = 'Pasang foto/banner terlebih dahulu sebelum mengaktifkan Mode Poster.';
        } else {
            $pdo->prepare('UPDATE affiliate_offers SET has_image_text = IF(has_image_text = 1, 0, 1) WHERE id = ?')->execute([(int)$targetId]);
            $flashOk = $curPoster ? 'Kartu afiliasi dikembalikan ke Mode Teks Editorial.' : 'Kartu afiliasi diubah ke Mode Poster (gambar penuh + tombol CTA).';
        }
    } elseif ($act === 'delete_affiliate' && verify_signed_action('delete_affiliate', $targetId, $sig)) {
        $curRow = $pdo->prepare('SELECT image_url, gallery_images FROM affiliate_offers WHERE id = ?');
        $curRow->execute([(int)$targetId]);
        $delData = $curRow->fetch();
        $pdo->prepare('DELETE FROM affiliate_offers WHERE id = ?')->execute([(int)$targetId]);
        if (is_array($delData)) {
            affiliate_delete_gallery_images(affiliate_parse_gallery_images($delData));
        }
        $flashOk = 'Kartu afiliasi dihapus.';
    } elseif ($act === 'approve_verify' && verify_signed_action('approve_verify', $targetId, $sig)) {
        $vres = admin_review_verification((int)$targetId, true);
        if (!empty($vres['ok'])) {
            $flashOk = (string)$vres['msg'];
            log_security_event((int)$admin['id'], 'admin_approve_verify', 'prop=' . (int)$targetId);
            try {
                $vpStmt = $pdo->prepare('SELECT p.title, u.email, u.name FROM properties p JOIN users u ON u.id = p.owner_id WHERE p.id = ? LIMIT 1');
                $vpStmt->execute([(int)$targetId]);
                $vpRow = $vpStmt->fetch();
                if ($vpRow && filter_var((string)$vpRow['email'], FILTER_VALIDATE_EMAIL)) {
                    $dashUrl = rtrim((string)(app_config()['app_url'] ?? 'https://vist.my.id'), '/') . '/dashboard';
                    vist_send_email(
                        (string)$vpRow['email'],
                        'Properti Anda Terverifikasi di VIST',
                        "Halo " . (string)$vpRow['name'] . ",

Selamat! Pengajuan verifikasi untuk properti \"" . (string)$vpRow['title'] . "\" telah disetujui.
Lencana Terverifikasi kini aktif di halaman properti Anda.

Kelola properti Anda di: " . $dashUrl . "

Tim VIST"
                    );
                }
            } catch (Throwable $eVerMail) {
                error_log('VIST approve_verify mail error: ' . $eVerMail->getMessage());
            }
        } else {
            $flashErr = (string)($vres['error'] ?? 'Gagal memverifikasi.');
        }
    } elseif ($act === 'reject_verify' && verify_signed_action('reject_verify', $targetId, $sig)) {
        $vnote = trim((string)($_POST['admin_note'] ?? ''));
        $vres = admin_review_verification((int)$targetId, false, $vnote);
        if (!empty($vres['ok'])) {
            $flashOk = (string)$vres['msg'];
            log_security_event((int)$admin['id'], 'admin_reject_verify', 'prop=' . (int)$targetId);
            try {
                $vpStmt = $pdo->prepare('SELECT p.title, u.email, u.name FROM properties p JOIN users u ON u.id = p.owner_id WHERE p.id = ? LIMIT 1');
                $vpStmt->execute([(int)$targetId]);
                $vpRow = $vpStmt->fetch();
                if ($vpRow && filter_var((string)$vpRow['email'], FILTER_VALIDATE_EMAIL)) {
                    $dashUrl = rtrim((string)(app_config()['app_url'] ?? 'https://vist.my.id'), '/') . '/dashboard';
                    $reasonTxt = $vnote !== '' ? ("
Catatan Admin: " . $vnote . "
") : "
";
                    vist_send_email(
                        (string)$vpRow['email'],
                        'Pembaruan Verifikasi Properti VIST',
                        "Halo " . (string)$vpRow['name'] . ",

Pengajuan verifikasi untuk properti \"" . (string)$vpRow['title'] . "\" belum dapat disetujui saat ini." . $reasonTxt . "
Anda dapat melengkapi dokumen dan mengajukan ulang melalui Dasbor Mitra:
" . $dashUrl . "

Tim VIST"
                    );
                }
            } catch (Throwable $eRejMail) {
                error_log('VIST reject_verify mail error: ' . $eRejMail->getMessage());
            }
        } else {
            $flashErr = (string)($vres['error'] ?? 'Gagal menolak verifikasi.');
        }
    } elseif ($act === 'reset_2fa' && verify_signed_action('reset_2fa', $targetId, $sig)) {
        $uid = (int)$targetId;
        if ($uid > 0 && $uid !== (int)$admin['id']) {
            admin_reset_user_2fa($uid);
            log_security_event((int)$admin['id'], 'admin_reset_2fa', 'uid=' . $uid);
            $flashOk = '2FA pengguna berhasil direset. Pengguna wajib mengaktifkan 2FA baru saat login berikutnya.';
        } else {
            $flashErr = 'Tidak dapat mereset 2FA akun admin aktif dari sini.';
        }
    } elseif ($act === 'reset_password' && verify_signed_action('reset_password', $targetId, $sig)) {
        $uid = (int)$targetId;
        if ($uid > 0 && $uid !== (int)$admin['id']) {
            $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#';
            $tmpPass = '';
            $cMax = strlen($chars) - 1;
            for ($k = 0; $k < 12; $k++) {
                $tmpPass .= $chars[random_int(0, $cMax)];
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND role <> "admin"')->execute([hash_password_secure($tmpPass), $uid]);
            log_security_event((int)$admin['id'], 'admin_reset_password', 'uid=' . $uid);
            $sentTmpMail = false;
            try {
                $tuStmt = $pdo->prepare('SELECT email, name FROM users WHERE id = ? AND role <> "admin" LIMIT 1');
                $tuStmt->execute([$uid]);
                $tuRow = $tuStmt->fetch();
                if ($tuRow && filter_var((string)$tuRow['email'], FILTER_VALIDATE_EMAIL)) {
                    $loginUrl = rtrim((string)(app_config()['app_url'] ?? 'https://vist.my.id'), '/') . '/masuk';
                    $sentTmpMail = vist_send_email(
                        (string)$tuRow['email'],
                        'Kata Sandi Sementara Akun VIST Anda',
                        "Halo " . (string)$tuRow['name'] . ",

Admin VIST telah mengatur ulang kata sandi akun Anda.
Kata sandi sementara Anda: " . $tmpPass . "

Silakan masuk di " . $loginUrl . " lalu segera ganti kata sandi Anda melalui menu Profil & Keamanan di Dasbor.

Tim VIST"
                    );
                }
            } catch (Throwable $eTmpMail) {
                error_log('VIST admin reset_password mail error: ' . $eTmpMail->getMessage());
            }
            $flashOk = $sentTmpMail
                ? 'Kata sandi sementara baru berhasil dikirim ke email pemilik. Salinan darurat: ' . $tmpPass
                : 'Kata sandi sementara baru (salin & kirim privat ke pemilik): ' . $tmpPass;
        } else {
            $flashErr = 'Tidak dapat mereset sandi akun admin aktif dari sini.';
        }
    } elseif ($act === 'admin_edit_tenant' && verify_signed_action('admin_edit_tenant', $targetId, $sig)) {
        $uid = (int)$targetId;
        $newName = trim(strip_tags((string)($_POST['tenant_name'] ?? '')));
        $newWa = sanitize_whatsapp((string)($_POST['tenant_whatsapp'] ?? ''));
        $nLen = function_exists('mb_strlen') ? mb_strlen($newName) : strlen($newName);
        if ($uid <= 0 || $uid === (int)$admin['id']) {
            $flashErr = 'Akun Super Admin tidak diubah dari tabel penyewa.';
        } elseif ($nLen < 2 || $nLen > 80) {
            $flashErr = 'Nama pemilik wajib 2 sampai 80 karakter.';
        } else {
            $pdo->prepare("UPDATE users SET name = ?, whatsapp = ? WHERE id = ? AND role <> 'admin'")->execute([$newName, $newWa, $uid]);
            log_security_event((int)$admin['id'], 'admin_edit_tenant', 'uid=' . $uid);
            $flashOk = 'Data kontak pemilik berhasil diperbarui.';
        }
    } elseif ($act === 'admin_pause_tenant_props' && verify_signed_action('admin_pause_tenant_props', $targetId, $sig)) {
        $uid = (int)$targetId;
        if ($uid > 0 && $uid !== (int)$admin['id']) {
            $st = $pdo->prepare("UPDATE properties SET status = 'draft' WHERE owner_id = ? AND status = 'published'");
            $st->execute([$uid]);
            log_security_event((int)$admin['id'], 'admin_pause_tenant_props', 'uid=' . $uid . ',cnt=' . $st->rowCount());
            $flashOk = $st->rowCount() . ' iklan milik penyewa ini berhasil dijeda sementara.';
        }
    } elseif ($act === 'admin_resume_tenant_props' && verify_signed_action('admin_resume_tenant_props', $targetId, $sig)) {
        $uid = (int)$targetId;
        if ($uid > 0 && $uid !== (int)$admin['id']) {
            $st = $pdo->prepare("UPDATE properties SET status = 'published' WHERE owner_id = ? AND status = 'draft'");
            $st->execute([$uid]);
            log_security_event((int)$admin['id'], 'admin_resume_tenant_props', 'uid=' . $uid . ',cnt=' . $st->rowCount());
            $flashOk = $st->rowCount() . ' iklan milik penyewa ini berhasil ditayangkan kembali.';
        }
    } elseif ($act === 'admin_ban_delete_tenant' && verify_signed_action('admin_ban_delete_tenant', $targetId, $sig)) {
        $uid = (int)$targetId;
        $banReason = trim(strip_tags((string)($_POST['ban_reason'] ?? 'Pelanggaran ketentuan VIST (Owner Action)')));
        if ($banReason === '') {
            $banReason = 'Pelanggaran ketentuan VIST (Owner Action)';
        }
        if ($uid <= 0 || $uid === (int)$admin['id']) {
            $flashErr = 'Akun Super Admin dilindungi dan tidak dapat diblokir.';
        } else {
            $uRowStmt = $pdo->prepare("SELECT id, name, email, whatsapp, role FROM users WHERE id = ? LIMIT 1");
            $uRowStmt->execute([$uid]);
            $uRow = $uRowStmt->fetch();
            if (!$uRow || ($uRow['role'] ?? '') === 'admin') {
                $flashErr = 'Akun penyewa tidak ditemukan atau dilindungi.';
            } else {
                $uploadBase = realpath(__DIR__ . '/uploads') ?: (__DIR__ . '/uploads');
                $phStmt = $pdo->prepare('SELECT pp.file_path FROM property_photos pp INNER JOIN properties p ON p.id = pp.property_id WHERE p.owner_id = ?');
                $phStmt->execute([$uid]);
                foreach ($phStmt->fetchAll() as $phRow) {
                    $relP = ltrim((string)($phRow['file_path'] ?? ''), '/');
                    if ($relP !== '' && str_starts_with($relP, 'uploads/')) {
                        $absP = realpath(__DIR__ . '/' . $relP);
                        if ($absP && str_starts_with($absP, $uploadBase) && is_file($absP)) {
                            @unlink($absP);
                        }
                    }
                }
                try {
                    $pdo->prepare('INSERT INTO banned_tenants (email, whatsapp, reason) VALUES (?, ?, ?)')->execute([
                        strtolower(trim((string)($uRow['email'] ?? ''))),
                        sanitize_whatsapp((string)($uRow['whatsapp'] ?? '')),
                        substr($banReason, 0, 240),
                    ]);
                } catch (Throwable $e) {
                }
                $pdo->prepare('DELETE pp FROM property_photos pp INNER JOIN properties p ON p.id = pp.property_id WHERE p.owner_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM properties WHERE owner_id = ?')->execute([$uid]);
                try { $pdo->prepare('DELETE FROM user_totp WHERE user_id = ?')->execute([$uid]); } catch (Throwable $e) {}
                $pdo->prepare("DELETE FROM users WHERE id = ? AND role <> 'admin'")->execute([$uid]);
                log_security_event((int)$admin['id'], 'admin_ban_delete_tenant', 'uid=' . $uid . ',email=' . (string)($uRow['email'] ?? ''));
                $flashOk = 'Akun, seluruh iklan, dan foto milik ' . (string)$uRow['name'] . ' telah dihapus permanen tanpa sisa serta masuk daftar blokir.';
            }
        }
    } elseif ($act === 'admin_unban_tenant' && verify_signed_action('admin_unban_tenant', $targetId, $sig)) {
        $bid = (int)$targetId;
        if ($bid > 0) {
            try {
                $pdo->prepare('DELETE FROM banned_tenants WHERE id = ?')->execute([$bid]);
                log_security_event((int)$admin['id'], 'admin_unban_tenant', 'ban_id=' . $bid);
                $flashOk = 'Blokir permanen penyewa berhasil dicabut.';
            } catch (Throwable $e) {
                $flashErr = 'Gagal mencabut blokir penyewa.';
            }
        }
    } elseif ($act === 'export_tenants_csv' && verify_signed_action('export_tenants_csv', 'tenants', $sig)) {
        $tRows = $pdo->query(
            "SELECT u.id, u.name, u.email, u.whatsapp, u.role, u.created_at,
                    COUNT(p.id) AS total_props, COALESCE(SUM(p.views_count),0) AS total_views, COALESCE(SUM(p.wa_clicks),0) AS total_wa
             FROM users u LEFT JOIN properties p ON p.owner_id = u.id
             GROUP BY u.id ORDER BY u.id DESC"
        )->fetchAll() ?: [];
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="vist-daftar-penyewa-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Nama', 'Email', 'WhatsApp', 'Peran', 'Total Iklan', 'Total Views', 'Total Klik WA', 'Tanggal Daftar']);
        foreach ($tRows as $tr) {
            fputcsv($out, [$tr['id'], $tr['name'], $tr['email'], $tr['whatsapp'], $tr['role'], $tr['total_props'], $tr['total_views'], $tr['total_wa'], $tr['created_at']]);
        }
        fclose($out);
        exit;
    } elseif ($act === 'add_location') {
        $prov = trim((string)($_POST['province'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $land = trim((string)($_POST['landmark'] ?? ''));
        if ($prov === '' || $city === '' || $land === '') {
            $flashErr = 'Isi provinsi, kota, dan patokan.';
        } else {
            $citySlug = make_slug($city);
            $slug = make_slug($prov . '-' . $city . '-' . $land);
            $ins = $pdo->prepare('INSERT IGNORE INTO locations (province, city, city_slug, landmark, slug) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$prov, $city, $citySlug, $land, $slug]);
            log_security_event((int)$admin['id'], 'admin_add_location', $citySlug);
            ping_indexnow_urls([seo_base_url() . '/lokasi/' . $citySlug]);
            $flashOk = 'Destinasi baru berhasil ditambahkan.';
        }
    } elseif ($act === 'ban_ip') {
        $ip = trim((string)($_POST['ip_address'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? 'Manual Admin Ban'));
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $flashErr = 'Format alamat IP tidak valid.';
        } elseif ($ip === client_ip()) {
            $flashErr = 'Tidak dapat memblokir IP Anda sendiri.';
        } else {
            waf_ban_ip($ip, $reason, 0);
            log_security_event((int)$admin['id'], 'admin_ban_ip', $ip);
            $flashOk = 'IP ' . $ip . ' berhasil diblokir permanen.';
        }
    } elseif ($act === 'ping_all_indexnow') {
        $urls = [
            seo_base_url() . '/',
            seo_base_url() . '/kategori/kos',
            seo_base_url() . '/kategori/homestay',
            seo_base_url() . '/kategori/apartemen',
            seo_base_url() . '/kategori/penginapan',
            seo_base_url() . '/kategori/oleh-oleh',
            seo_base_url() . '/kategori/rental',
        ];
        $slugs = $pdo->query("SELECT slug FROM properties WHERE status = 'published' ORDER BY updated_at DESC LIMIT 40")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($slugs as $sl) {
            $urls[] = seo_base_url() . '/properti/' . $sl;
        }
        ping_indexnow_urls($urls);
        log_security_event((int)$admin['id'], 'admin_ping_indexnow', 'count=' . count($urls));
        $flashOk = count($urls) . ' halaman aktif berhasil diperbarui ke indeks pencarian.';
    } elseif ($act === 'send_newsletter_broadcast' && verify_signed_action('send_newsletter_broadcast', 'nl', $sig)) {
        $bres = vist_newsletter_send_campaign($pdo, [
            'subject' => (string)($_POST['nl_subject'] ?? ''),
            'preheader' => (string)($_POST['nl_preheader'] ?? ''),
            'body_text' => (string)($_POST['nl_body'] ?? ''),
            'cta_label' => (string)($_POST['nl_cta_label'] ?? ''),
            'cta_url' => (string)($_POST['nl_cta_url'] ?? ''),
            'segment' => (string)($_POST['nl_segment'] ?? 'all'),
            'campaign_type' => 'manual',
        ]);
        if (!empty($bres['ok'])) {
            log_security_event((int)$admin['id'], 'admin_newsletter_broadcast', 'cid=' . (int)($bres['campaign_id'] ?? 0) . ',sent=' . (int)$bres['sent'] . '/' . (int)$bres['total']);
            $flashOk = 'Kampanye buletin HTML berhasil dikirim ke ' . (int)$bres['sent'] . ' dari ' . (int)$bres['total'] . ' pelanggan aktif (lengkap dengan pelacakan buka/klik & berhenti berlangganan 1 klik).';
        } else {
            $flashErr = (string)($bres['error'] ?? 'Gagal mengirim buletin.');
        }
    } elseif ($act === 'run_auto_digest_now' && verify_signed_action('run_auto_digest_now', 'nl', $sig)) {
        $dres = vist_newsletter_run_auto_digest($pdo, true);
        if (!empty($dres['ok'])) {
            log_security_event((int)$admin['id'], 'admin_newsletter_auto_digest', 'sent=' . (int)$dres['sent'] . '/' . (int)$dres['total']);
            $flashOk = 'Auto-Digest Mingguan berhasil dibuat otomatis dari properti & artikel terbaru dan dikirim ke ' . (int)$dres['sent'] . ' dari ' . (int)$dres['total'] . ' pelanggan aktif.';
        } else {
            $flashErr = (string)($dres['error'] ?? 'Gagal menjalankan Auto-Digest.');
        }
    } elseif ($act === 'err_monitor_action' && verify_signed_action('err_monitor_action', 'errmon', $sig)) {
        $eid = (int)($_POST['error_id'] ?? 0);
        $eMode = trim((string)($_POST['mode'] ?? ''));
        if (vist_error_monitor_update_status($pdo, $eid, $eMode)) {
            log_security_event((int)$admin['id'], 'admin_error_monitor_' . $eMode, 'id=' . $eid);
            $flashOk = 'Status laporan error #' . $eid . ' berhasil diperbarui.';
        } else {
            $flashErr = 'Gagal memperbarui status laporan error.';
        }
    } elseif ($act === 'err_monitor_purge' && verify_signed_action('err_monitor_purge', 'errmon', $sig)) {
        $purged = vist_error_monitor_purge_resolved($pdo);
        log_security_event((int)$admin['id'], 'admin_error_monitor_purge', 'deleted=' . $purged);
        $flashOk = $purged . ' laporan error yang sudah selesai berhasil dibersihkan.';
    } elseif ($act === 'err_monitor_test' && verify_signed_action('err_monitor_test', 'errmon', $sig)) {
        vist_capture_error([
            'source' => 'php',
            'level' => 'error',
            'message' => 'Uji Pemantau Error Mandiri VIST (' . date('H:i:s') . ')',
            'file' => '/public_html/admin.php',
            'line' => 1,
            'trace' => 'Pengujian manual dari Panel Admin untuk memastikan pencatatan error dan notifikasi email berjalan normal.',
            'url' => '/admin',
            'method' => 'POST',
        ]);
        $flashOk = 'Uji error berhasil dicatat di Pemantau Error dan notifikasi email telah diproses.';
    } elseif ($act === 'export_newsletter_csv') {
        if (!verify_signed_action('export_newsletter_csv', 'nl', $sig)) {
            http_response_code(403);
            exit('Tanda tangan aksi tidak valid.');
        }
        ensure_newsletter_table($pdo);
        $nlRows = $pdo->query('SELECT id, email, name, lang, status, subscribed_at, unsubscribed_at FROM newsletter_subscribers ORDER BY id DESC')->fetchAll();
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="vist-pelanggan-buletin-' . date('d-m-Y') . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $out = fopen('php://output', 'w');
        if ($out) {
            fputcsv($out, ['ID', 'Email', 'Nama', 'Bahasa', 'Status', 'Tanggal Daftar', 'Tanggal Berhenti']);
            foreach ($nlRows as $nr) {
                fputcsv($out, [$nr['id'], $nr['email'], $nr['name'], $nr['lang'], $nr['status'], $nr['subscribed_at'], $nr['unsubscribed_at'] ?? '']);
            }
            fclose($out);
        }
        exit;
    } elseif ($act === 'export_csv') {
        if (!verify_signed_action('export_csv', 'props', $sig)) {
            http_response_code(403);
            exit('Tanda tangan aksi tidak valid.');
        }
        $rows = $pdo->query(
            'SELECT p.id, p.title, p.category, p.city, p.province, p.price_amount, p.price_unit, p.status, p.is_verified, p.is_featured, p.views_count, p.wa_clicks, u.name AS owner_name, u.whatsapp, p.created_at
             FROM properties p JOIN users u ON u.id = p.owner_id ORDER BY p.id DESC'
        )->fetchAll();
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="vist-laporan-properti-' . date('d-m-Y') . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $out = fopen('php://output', 'w');
        if ($out) {
            fputcsv($out, ['ID', 'Judul', 'Kategori', 'Kota', 'Provinsi', 'Tarif', 'Satuan', 'Status', 'Terverifikasi', 'Unggulan', 'Tayangan', 'Klik WA', 'Pemilik', 'WhatsApp', 'Tanggal']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'], $r['title'], $r['category'], $r['city'], $r['province'],
                    $r['price_amount'], $r['price_unit'], $r['status'], $r['is_verified'],
                    $r['is_featured'], $r['views_count'], $r['wa_clicks'],
                    $r['owner_name'], $r['whatsapp'], format_date_indo((string)$r['created_at']),
                ]);
            }
            fclose($out);
        }
        exit;
    } elseif (!verify_signed_action($act, $targetId, $sig)) {
        http_response_code(403);
        exit('Tanda tangan aksi keamanan tidak valid.');
    } elseif ($act === 'owner_delete_comment') {
        ensure_interactions_tables($pdo);
        $cid = (int)$targetId;
        $cRow = $pdo->prepare('SELECT id, card_key, author_name, ip_address, body FROM card_comments WHERE id = ? LIMIT 1');
        $cRow->execute([$cid]);
        $cm = $cRow->fetch();
        if ($cm) {
            $pdo->prepare('DELETE FROM card_comments WHERE id = ?')->execute([$cid]);
            interaction_log_event($pdo, (string)$cm['card_key'], 'owner_delete', 'deleted', (string)$cm['author_name'], (string)$cm['ip_address'], (string)$cm['body'], 'Dihapus langsung oleh VIST Owner');
            log_security_event((int)$admin['id'], 'owner_delete_comment', 'cid=' . $cid . ';card=' . (string)$cm['card_key']);
            $flashOk = 'Komentar berhasil dihapus dari kartu.';
        }
    } elseif ($act === 'owner_delete_ban_comment') {
        ensure_interactions_tables($pdo);
        $cid = (int)$targetId;
        $cRow = $pdo->prepare('SELECT id, card_key, author_name, ip_address, body FROM card_comments WHERE id = ? LIMIT 1');
        $cRow->execute([$cid]);
        $cm = $cRow->fetch();
        if ($cm) {
            $badIp = trim((string)$cm['ip_address']);
            $pdo->prepare('DELETE FROM card_comments WHERE id = ?')->execute([$cid]);
            if ($badIp !== '' && filter_var($badIp, FILTER_VALIDATE_IP) && $badIp !== client_ip()) {
                $pdo->prepare('DELETE FROM card_comments WHERE ip_address = ?')->execute([$badIp]);
                waf_ban_ip($badIp, 'Manual Owner Ban dari Pantauan Komentar (#' . $cid . ')', 0);
                interaction_log_event($pdo, (string)$cm['card_key'], 'comment_banned', 'banned', (string)$cm['author_name'], $badIp, (string)$cm['body'], 'Dihapus & IP diblokir permanen oleh VIST Owner');
                log_security_event((int)$admin['id'], 'owner_ban_comment_ip', 'cid=' . $cid . ';ip=' . $badIp);
                $flashOk = 'Semua komentar dari IP ' . $badIp . ' dihapus dan IP diblokir permanen.';
            } else {
                $flashOk = 'Komentar dihapus (IP tidak diblokir karena kosong atau IP milik Anda sendiri).';
            }
        }
    } elseif ($act === 'toggle_verified') {
        $pid = (int)$targetId;
        $pdo->prepare('UPDATE properties SET is_verified = IF(is_verified = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_toggle_verified', 'prop=' . $pid);
        $flashOk = 'Status verifikasi properti diperbarui.';
    } elseif ($act === 'toggle_featured') {
        $pid = (int)$targetId;
        $pdo->prepare('UPDATE properties SET is_featured = IF(is_featured = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_toggle_featured', 'prop=' . $pid);
        $flashOk = 'Status unggulan properti diperbarui.';
    } elseif ($act === 'set_plan_tier') {
        $pid = (int)$targetId;
        $newTier = normalize_plan_tier((string)($_POST['plan_tier'] ?? 'free'));
        $planDays = max(1, min(365, (int)($_POST['plan_days'] ?? 30)));
        if ($newTier === 'free') {
            $pdo->prepare('UPDATE properties SET plan_tier = ?, is_featured = 0, plan_expires_at = NULL, plan_reminded_at = NULL WHERE id = ?')->execute([$newTier, $pid]);
        } else {
            $pdo->prepare('UPDATE properties SET plan_tier = ?, is_featured = 1, plan_expires_at = DATE_ADD(NOW(), INTERVAL ? DAY), plan_reminded_at = NULL WHERE id = ?')->execute([$newTier, $planDays, $pid]);
        }
        log_security_event((int)$admin['id'], 'admin_set_plan_tier', 'prop=' . $pid . ':' . $newTier . ':' . $planDays . 'd');
        $flashOk = 'Paket properti berhasil diubah ke ' . property_plan_limits($newTier)['label'] . ($newTier === 'free' ? '.' : (' (aktif ' . $planDays . ' hari).'));
    } elseif ($act === 'confirm_plan_payment') {
        $pid = (int)$targetId;
        $pdo->prepare("UPDATE properties SET is_featured = 1, plan_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY), plan_reminded_at = NULL WHERE id = ? AND plan_tier IN ('featured','pro')")->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_confirm_plan_payment', 'prop=' . $pid . ':+30d');
        $flashOk = 'Pembayaran dikonfirmasi · Masa aktif paket diperpanjang +30 hari (hitungan mundur H+7 dibatalkan).';
    } elseif ($act === 'set_status') {
        $pid = (int)$targetId;
        $newStatus = (string)($_POST['status'] ?? 'published');
        if (in_array($newStatus, ['published', 'pending', 'rejected'], true)) {
            $pdo->prepare('UPDATE properties SET status = ? WHERE id = ?')->execute([$newStatus, $pid]);
            log_security_event((int)$admin['id'], 'admin_set_status', 'prop=' . $pid . ':' . $newStatus);
            if ($newStatus === 'published') {
                $s = $pdo->prepare('SELECT slug FROM properties WHERE id = ? LIMIT 1');
                $s->execute([$pid]);
                $slug = (string)$s->fetchColumn();
                if ($slug !== '') {
                    ping_indexnow_urls([seo_base_url() . '/properti/' . $slug]);
                }
            }
            $flashOk = 'Status tayang properti diubah menjadi ' . $newStatus . '.';
        }
    } elseif ($act === 'admin_delete_prop') {
        $pid = (int)$targetId;
        $phStmt = $pdo->prepare('SELECT file_path FROM property_photos WHERE property_id = ?');
        $phStmt->execute([$pid]);
        $baseDir = realpath((string)app_config()['upload_dir']);
        foreach ($phStmt->fetchAll(PDO::FETCH_COLUMN) as $rel) {
            $targetFile = realpath(dirname(__DIR__) . '/public_html/' . ltrim((string)$rel, '/'));
            if ($baseDir && $targetFile && str_starts_with($targetFile, $baseDir) && is_file($targetFile)) {
                @unlink($targetFile);
            }
        }
        $pdo->prepare('DELETE FROM properties WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_delete_prop', 'prop=' . $pid);
        $flashOk = 'Properti dan seluruh fotonya berhasil dihapus permanen.';
    } elseif ($act === 'unban_ip') {
        $bid = (int)$targetId;
        $pdo->prepare('DELETE FROM blocked_ips WHERE id = ?')->execute([$bid]);
        log_security_event((int)$admin['id'], 'admin_unban_ip', 'id=' . $bid);
        $flashOk = 'Blokir IP berhasil dibuka.';
    }
    if ($act === 'cms_save') {
        $res = cms_save_item($pdo, $_POST, (int)$admin['id'], $_FILES['image_file'] ?? null);
        if (!empty($res['ok'])) {
            $flashOk = (string)$res['msg'];
            log_security_event((int)$admin['id'], 'admin_cms_save', 'id=' . (int)$res['id']);
        } else {
            $flashErr = (string)($res['error'] ?? 'Gagal menyimpan konten.');
            $cmsFormErrors = (array)($res['errors'] ?? []);
            $cmsFormData = $_POST;
        }
    } elseif ($act === 'cms_toggle_status' && verify_signed_action('cms_toggle_status', $targetId, $sig)) {
        if (cms_toggle_status($pdo, (int)$targetId, (int)$admin['id'])) {
            $flashOk = 'Status tayang konten diperbarui.';
            log_security_event((int)$admin['id'], 'admin_cms_toggle', 'id=' . (int)$targetId);
        } else {
            $flashErr = 'Konten tidak ditemukan.';
        }
    } elseif ($act === 'cms_delete' && verify_signed_action('cms_delete', $targetId, $sig)) {
        if (cms_delete_item($pdo, (int)$targetId, (int)$admin['id'])) {
            $flashOk = 'Konten berhasil dihapus permanen.';
            log_security_event((int)$admin['id'], 'admin_cms_delete', 'id=' . (int)$targetId);
        } else {
            $flashErr = 'Konten tidak ditemukan.';
        }
    } elseif ($act === 'reset_owner_theme_override' && verify_signed_action('reset_owner_theme_override', 'all', $sig)) {
        reset_owner_theme_override($pdo, (int)$admin['id']);
        log_security_event((int)$admin['id'], 'admin_reset_theme_override', 'mode=auto-daily');
        $flashOk = 'Otoritas manual pemilik dinonaktifkan. Situs otomatis kembali ke rotasi harian 24 tema.';
    } elseif ($act === 'save_holiday_card_theme' && verify_signed_action('save_holiday_card_theme', 'all', $sig)) {
        $savedHol = save_holiday_card_theme($pdo, $_POST, (int)$admin['id']);
        log_security_event((int)$admin['id'], 'admin_holiday_card_theme', 'theme=' . $savedHol['key']);
        $flashOk = $savedHol['key'] === 'none'
            ? 'Tema khusus hari raya dinonaktifkan. Situs kembali menggunakan rotasi 24 tema harian.'
            : 'Tema khusus hari raya (' . $savedHol['key'] . ') berhasil diaktifkan untuk seluruh pengunjung.';
    } elseif ($act === 'save_ui_card_settings' && verify_signed_action('save_ui_card_settings', 'all', $sig)) {
        $savedUi = save_ui_card_settings($pdo, $_POST, (int)$admin['id']);
        log_security_event((int)$admin['id'], 'admin_ui_card_settings', 'style=' . $savedUi['card_style'] . ';gps=' . $savedUi['live_gps_enabled'] . ';r=' . $savedUi['live_gps_radius_km']);
        $flashOk = 'Tampilan kartu artistik dan pengaturan Wisata Live GPS berhasil disimpan.';
    } elseif ($act === 'save_monetization_settings' && verify_signed_action('save_monetization_settings', 'all', $sig)) {
        $savedMonet = cms_save_monetization_settings($pdo, $_POST, (int)$admin['id']);
        log_security_event((int)$admin['id'], 'admin_monetization_settings', 'enabled=' . $savedMonet['sponsor_enabled'] . ';wa=' . ($savedMonet['sponsor_whatsapp'] !== '' ? 'set' : 'empty'));
        $flashOk = 'Pengaturan Monetisasi, Iklan Sorotan, dan WhatsApp Bisnis berhasil disimpan.';
    } elseif ($act === 'cancel_sport_booking' && verify_signed_action('cancel_sport_booking', $targetId, $sig)) {
        $grp = trim($targetId);
        if ($grp !== '') {
            ensure_urban_sports_tables($pdo);
            $pdo->beginTransaction();
            try {
                $del = $pdo->prepare('DELETE FROM urban_sports_bookings WHERE group_code = ?');
                $del->execute([$grp]);
                $affected = $del->rowCount();
                $pdo->commit();
                log_security_event((int)$admin['id'], 'admin_cancel_sport_booking', 'group=' . $grp . ';rows=' . $affected);
                $flashOk = $affected > 0
                    ? 'Booking olahraga (' . $grp . ') dibatalkan & ' . $affected . ' slot lapangan langsung dibebaskan.'
                    : 'Booking olahraga tidak ditemukan atau sudah dibatalkan.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flashErr = 'Gagal membatalkan booking olahraga.';
            }
        }
    } elseif ($act === 'update_laundry_stage' && verify_signed_action('update_laundry_stage', $targetId, $sig)) {
        $oid = (int)$targetId;
        $newStage = (string)($_POST['stage'] ?? '');
        $validStages = ['scheduled_pickup', 'courier_enroute', 'washing_iso', 'qc_steam', 'ready_delivery'];
        if ($oid > 0 && in_array($newStage, $validStages, true)) {
            ensure_laundry_tables($pdo);
            $upd = $pdo->prepare("UPDATE laundry_orders SET stage = ? WHERE id = ? AND status = 'confirmed'");
            $upd->execute([$newStage, $oid]);
            log_security_event((int)$admin['id'], 'admin_laundry_stage', 'id=' . $oid . ';stage=' . $newStage);
            $flashOk = 'Status tahap ISO 3758 order laundry #' . $oid . ' diperbarui ke ' . $newStage . '.';
        } else {
            $flashErr = 'Tahap laundry tidak valid.';
        }
    } elseif ($act === 'cancel_laundry_order' && verify_signed_action('cancel_laundry_order', $targetId, $sig)) {
        $oid = (int)$targetId;
        if ($oid > 0) {
            ensure_laundry_tables($pdo);
            $pdo->beginTransaction();
            try {
                $del = $pdo->prepare('DELETE FROM laundry_orders WHERE id = ?');
                $del->execute([$oid]);
                $affected = $del->rowCount();
                $pdo->commit();
                log_security_event((int)$admin['id'], 'admin_cancel_laundry_order', 'id=' . $oid . ';rows=' . $affected);
                $flashOk = $affected > 0
                    ? 'Order laundry #' . $oid . ' dibatalkan & slot kurir langsung dibebaskan.'
                    : 'Order laundry tidak ditemukan.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flashErr = 'Gagal membatalkan order laundry.';
            }
        }
    } elseif ($act === 'cms_sync_defaults' && verify_signed_action('cms_sync_defaults', 'all', $sig)) {
        $synced = cms_seed_defaults($pdo, true);
        cms_record_audit($pdo, null, (int)$admin['id'], 'create', 'all', 'Sinkronisasi konten bawaan (' . $synced . ' item)', 1);
        log_security_event((int)$admin['id'], 'admin_cms_sync', 'added=' . $synced);
        $flashOk = $synced > 0
            ? $synced . ' konten bawaan VIST berhasil dimuat ke CMS.'
            : 'Seluruh konten bawaan VIST sudah tersedia di CMS.';
    } elseif ($act === 'cms_export_json' && verify_signed_action('cms_export_json', 'all', $sig)) {
        $allCms = cms_list_items($pdo);
        cms_record_audit($pdo, null, (int)$admin['id'], 'export', 'all', 'Ekspor JSON CMS (' . count($allCms) . ' item)', 1);
        log_security_event((int)$admin['id'], 'admin_cms_export', 'rows=' . count($allCms));
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="vist-cms-backup-' . date('Ymd-His') . '.json"');
        echo json_encode([
            'exported_at' => date('c'),
            'standard' => 'W3C/ISO-27001/ISO-25010',
            'count' => count($allCms),
            'items' => $allCms,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP);
        exit;
    }
}

$kpiUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$kpiUsers7d = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
$kpiProps = (int)$pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn();
$kpiPublished = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status = 'published'")->fetchColumn();
$kpiPending = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status = 'pending'")->fetchColumn();
$kpiVerified = (int)$pdo->query('SELECT COUNT(*) FROM properties WHERE is_verified = 1')->fetchColumn();
$planSweepStats = sweep_expired_paid_plans($pdo, true);
$expiringPaidList = get_expiring_paid_properties($pdo, 7);
$kpiFeatured = (int)$pdo->query('SELECT COUNT(*) FROM properties WHERE is_featured = 1')->fetchColumn();
$kpiViews = (int)$pdo->query('SELECT COALESCE(SUM(views_count), 0) FROM properties')->fetchColumn();
$kpiWa = (int)$pdo->query('SELECT COALESCE(SUM(wa_clicks), 0) FROM properties')->fetchColumn();
$kpiCtr = $kpiViews > 0 ? round(($kpiWa / $kpiViews) * 100, 1) : 0.0;
$ga = analytics_summary($pdo, $kpiPublished, $kpiWa, $kpiViews);
ensure_cms_table($pdo);
cms_seed_defaults($pdo);
$uiCardSettings = get_ui_card_settings($pdo);
$uiCardStyles = site_card_styles();
$uiCardResolved = resolve_active_card_style($uiCardSettings);
$holidayCardThemes = holiday_card_themes();
$holidayCardState = get_holiday_card_theme($pdo);
$ownerThemeOverrideActive = is_owner_theme_override_active($uiCardSettings, $holidayCardState);
$kpiCms = (int)$pdo->query('SELECT COUNT(*) FROM cms_items')->fetchColumn();
$cmsFilterSection = sanitize_url_slug((string)($_GET['cms_sec'] ?? ''));
$cmsFilterStatus = sanitize_url_slug((string)($_GET['cms_st'] ?? ''));
$cmsFilterQ = sanitize_search_input((string)($_GET['cms_q'] ?? ''));
$cmsItems = $tab === 'konten' ? cms_list_items($pdo, $cmsFilterSection, $cmsFilterStatus, $cmsFilterQ) : [];
$cmsEditId = (int)($_GET['edit_cms'] ?? 0);
$cmsEditItem = ($tab === 'konten' && $cmsEditId > 0) ? cms_get_item($pdo, $cmsEditId) : null;
$cmsAuditLogs = $tab === 'konten' ? cms_recent_audit_logs($pdo, 15) : [];
ensure_affiliates_table($pdo);
$allAffiliates = $pdo->query('SELECT * FROM affiliate_offers ORDER BY id DESC LIMIT 100')->fetchAll();
$kpiAffiliates = count($allAffiliates);
$pendingVerifications = get_pending_verifications();
$kpiAvgViews = $kpiProps > 0 ? round($kpiViews / $kpiProps, 1) : 0.0;
$kpiLocations = (int)$pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$kpiPhotos = (int)$pdo->query('SELECT COUNT(*) FROM property_photos')->fetchColumn();
$kpiSportBookings = 0;
$kpiSportWaitlist = 0;
$kpiSportReviews = 0;
$sportBookingsList = [];
$sportWaitlistRows = [];
try {
    ensure_urban_sports_tables($pdo);
    $kpiSportBookings = (int)$pdo->query("SELECT COUNT(DISTINCT group_code) FROM urban_sports_bookings WHERE status = 'confirmed'")->fetchColumn();
    $kpiSportWaitlist = (int)$pdo->query('SELECT COUNT(*) FROM urban_sports_waitlist')->fetchColumn();
    $kpiSportReviews = (int)$pdo->query('SELECT COUNT(*) FROM urban_sports_reviews')->fetchColumn();
    if ($tab === 'olahraga') {
        $sportBookingsList = $pdo->query("SELECT group_code, MIN(booking_code) AS booking_code, venue_slug, court_no, booking_date, MIN(start_hour) AS start_hour, MAX(end_hour) AS end_hour, customer_name, customer_phone, player_count, open_play, skill_level, SUM(total_idr) AS total_idr, MAX(created_at) AS created_at FROM urban_sports_bookings WHERE status = 'confirmed' GROUP BY group_code, venue_slug, court_no, booking_date, customer_name, customer_phone, player_count, open_play, skill_level ORDER BY booking_date DESC, start_hour DESC LIMIT 80")->fetchAll();
        $sportWaitlistRows = $pdo->query('SELECT * FROM urban_sports_waitlist ORDER BY id DESC LIMIT 30')->fetchAll();
    }
} catch (Throwable $e) {
}

$kpiLaundryOrders = 0;
$kpiLaundryWaitlist = 0;
$kpiLaundryReviews = 0;
$laundryOrdersList = [];
$laundryWaitlistRows = [];
try {
    ensure_laundry_tables($pdo);
    $kpiLaundryOrders = (int)$pdo->query("SELECT COUNT(*) FROM laundry_orders WHERE status = 'confirmed'")->fetchColumn();
    $kpiLaundryWaitlist = (int)$pdo->query('SELECT COUNT(*) FROM laundry_waitlist')->fetchColumn();
    $kpiLaundryReviews = (int)$pdo->query('SELECT COUNT(*) FROM laundry_reviews')->fetchColumn();
    if ($tab === 'laundry') {
        $laundryOrdersList = $pdo->query("SELECT * FROM laundry_orders WHERE status = 'confirmed' ORDER BY pickup_date DESC, id DESC LIMIT 80")->fetchAll();
        $laundryWaitlistRows = $pdo->query('SELECT * FROM laundry_waitlist ORDER BY id DESC LIMIT 30')->fetchAll();
    }
} catch (Throwable $e) {
}

$blockedIps = [];
try {
    $blockedIps = $pdo->query('SELECT * FROM blocked_ips ORDER BY id DESC LIMIT 30')->fetchAll();
} catch (Throwable $e) {
}

$kpiWafHits = (int)$pdo->query("SELECT COUNT(*) FROM security_logs WHERE event_type LIKE 'waf_%' OR event_type IN ('polyglot_upload_blocked','fetch_metadata_blocked','admin_access_denied')")->fetchColumn();
$kpiReports = (int)$pdo->query("SELECT COUNT(*) FROM security_logs WHERE event_type = 'legal_takedown_report'")->fetchColumn();
$kpiConsents = (int)$pdo->query("SELECT COUNT(*) FROM security_logs WHERE event_type = 'legal_consent'")->fetchColumn();

$catStats = $pdo->query(
    'SELECT category, COUNT(*) AS total, COALESCE(SUM(views_count),0) AS views, COALESCE(SUM(wa_clicks),0) AS wa, COALESCE(ROUND(AVG(price_amount)),0) AS avg_price
     FROM properties GROUP BY category ORDER BY total DESC'
)->fetchAll();

$cityStats = $pdo->query(
    'SELECT city, province, COUNT(*) AS total, COALESCE(SUM(views_count),0) AS views, COALESCE(SUM(wa_clicks),0) AS wa
     FROM properties GROUP BY city, province ORDER BY views DESC, total DESC LIMIT 6'
)->fetchAll();

$topProps = $pdo->query(
    'SELECT id, title, slug, city, category, views_count, wa_clicks, price_amount, price_unit
     FROM properties ORDER BY wa_clicks DESC, views_count DESC LIMIT 5'
)->fetchAll();

$dailyMap = [];
for ($i = 6; $i >= 0; $i--) {
    $dKey = date('Y-m-d', strtotime("-{$i} days"));
    $dailyMap[$dKey] = ['label' => date('d/m', strtotime($dKey)), 'count' => 0];
}
$dailyRows = $pdo->query(
    'SELECT DATE(created_at) AS d, COUNT(*) AS c FROM security_logs WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at)'
)->fetchAll();
foreach ($dailyRows as $dr) {
    $dk = (string)$dr['d'];
    if (isset($dailyMap[$dk])) {
        $dailyMap[$dk]['count'] = (int)$dr['c'];
    }
}
$maxDaily = max(1, ...array_map(static fn($x) => (int)$x['count'], array_values($dailyMap)));

$propFilter = sanitize_url_slug((string)($_GET['status'] ?? 'all'));
$propQuery = sanitize_search_input((string)($_GET['q'] ?? ''));
$propWhere = [];
$propParams = [];
if (in_array($propFilter, ['published', 'pending', 'rejected'], true)) {
    $propWhere[] = 'p.status = ?';
    $propParams[] = $propFilter;
} elseif ($propFilter === 'featured') {
    $propWhere[] = 'p.is_featured = 1';
} elseif ($propFilter === 'verified') {
    $propWhere[] = 'p.is_verified = 1';
}
if ($propQuery !== '') {
    $propWhere[] = '(p.title LIKE ? OR p.city LIKE ? OR u.name LIKE ?)';
    $like = '%' . $propQuery . '%';
    array_push($propParams, $like, $like, $like);
}
$propSql = 'SELECT p.*, u.name AS owner_name, u.email AS owner_email,
    (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
    FROM properties p JOIN users u ON u.id = p.owner_id';
if (!empty($propWhere)) {
    $propSql .= ' WHERE ' . implode(' AND ', $propWhere);
}
$propSql .= ' ORDER BY p.created_at DESC LIMIT 80';
$pStmt = $pdo->prepare($propSql);
$pStmt->execute($propParams);
$allProps = $pStmt->fetchAll();

$allUsers = $pdo->query(
    "SELECT u.id, u.name, u.email, u.whatsapp, u.role, u.created_at,
     (SELECT COUNT(*) FROM properties p WHERE p.owner_id = u.id) AS total_props,
     (SELECT COALESCE(SUM(p.views_count),0) FROM properties p WHERE p.owner_id = u.id) AS total_views,
     (SELECT COALESCE(SUM(p.wa_clicks),0) FROM properties p WHERE p.owner_id = u.id) AS total_wa,
     (SELECT COUNT(*) FROM security_logs sl WHERE sl.user_id = u.id AND sl.event_type = 'legal_consent') AS has_consent
     FROM users u ORDER BY u.id DESC LIMIT 60"
)->fetchAll();

$legalReports = $pdo->query(
    "SELECT id, ip_address, detail, created_at FROM security_logs WHERE event_type = 'legal_takedown_report' ORDER BY id DESC LIMIT 40"
)->fetchAll();

$legalConsents = $pdo->query(
    "SELECT sl.id, sl.user_id, sl.ip_address, sl.detail, sl.created_at, u.name
     FROM security_logs sl LEFT JOIN users u ON u.id = sl.user_id
     WHERE sl.event_type = 'legal_consent' ORDER BY sl.id DESC LIMIT 30"
)->fetchAll();

$secLogs = $pdo->query(
    'SELECT id, user_id, event_type, ip_address, detail, created_at FROM security_logs ORDER BY id DESC LIMIT 50'
)->fetchAll();

$secSummary = $pdo->query(
    'SELECT event_type, COUNT(*) AS total FROM security_logs GROUP BY event_type ORDER BY total DESC LIMIT 8'
)->fetchAll();

$allLocations = $pdo->query('SELECT * FROM locations ORDER BY id DESC LIMIT 40')->fetchAll();
$intStats = interaction_owner_dashboard_stats($pdo);
$kpiInteraksiComments = (int)$intStats['total_comments'];
$kpiInteraksiLikes = (int)$intStats['total_likes'];
$kpiInteraksiShares = (int)$intStats['total_shares'];
$kpiInteraksiBot = (int)($intStats['total_bot_asks'] ?? 0);
$kpiInteraksiBlocked = (int)$intStats['total_blocked_ai'] + (int)$intStats['total_banned_ai'];

$uploadDir = (string)$cfg['upload_dir'];
$diskBytes = 0;
$diskFiles = 0;
if (is_dir($uploadDir)) {
    foreach (glob($uploadDir . '/*.webp') ?: [] as $wf) {
        $diskFiles++;
        $diskBytes += (int)@filesize($wf);
    }
}
$diskMb = round($diskBytes / (1024 * 1024), 2);
$hasLocalCfg = is_file(dirname(__DIR__) . '/app_core/config.local.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<?= seo_render_head([
    'title' => 'Executive Command Center - VIST',
    'description' => 'Panel pemilik VIST untuk mengelola properti, destinasi, statistik pengunjung, dan partner perjalanan.',
    'canonical' => seo_base_url() . $adminPath,
    'robots' => 'noindex, nofollow',
]) ?>
<link rel="stylesheet" href="/assets/vist-owner-telemetry.css?v=1">
</head>
<body>
<a class="skip-link" href="#admMainContent">Lewati ke konten utama</a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="<?= e($adminPath) ?>">
      <span class="brand-dot"></span>
      <span>VIST</span>
      <span class="brand-sub">Executive Console</span>
    </a>
    <div class="nav-actions">
      <span class="fac-tag desktop-only"><span class="adm-status-dot"></span> Perlindungan Aktif</span>
      <form method="post" action="<?= e($adminPath . '?tab=' . $tab) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="ping_all_indexnow">
        <button type="submit" class="btn btn-sm" title="Perbarui Indeks"><span class="desktop-only">Perbarui </span>Indeks</button>
      </form>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
      <a class="btn btn-sm" href="/" target="_blank" rel="noopener noreferrer">Situs</a>
      <form method="post" action="/keluar" style="margin:0;">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit">Keluar</button>
      </form>
    </div>
  </div>
</header>

<main id="admMainContent" class="container adm-shell">
  <aside class="adm-sidebar" aria-label="Navigasi Admin">
    <a class="adm-nav-item <?= $tab === 'overview' ? 'active' : '' ?>"<?= $tab === 'overview' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=overview"><span>Ringkasan</span></a>
    <a class="adm-nav-item <?= $tab === 'properti' ? 'active' : '' ?>"<?= $tab === 'properti' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=properti"><span>Properti</span><span class="adm-nav-badge"><?= $kpiProps ?></span></a>
    <a class="adm-nav-item <?= $tab === 'olahraga' ? 'active' : '' ?>"<?= $tab === 'olahraga' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=olahraga"><span>Padel &amp; Olahraga</span><span class="adm-nav-badge"><?= $kpiSportBookings ?></span></a>
    <a class="adm-nav-item <?= $tab === 'laundry' ? 'active' : '' ?>"<?= $tab === 'laundry' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=laundry"><span>Laundry ISO</span><span class="adm-nav-badge"><?= $kpiLaundryOrders ?></span></a>
    <a class="adm-nav-item <?= $tab === 'konten' ? 'active' : '' ?>"<?= $tab === 'konten' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=konten"><span>Konten (CMS)</span><span class="adm-nav-badge"><?= $kpiCms ?></span></a>
    <a class="adm-nav-item <?= $tab === 'interaksi' ? 'active' : '' ?>"<?= $tab === 'interaksi' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=interaksi"><span>Interaksi &amp; Komentar</span><span class="adm-nav-badge"><?= $kpiInteraksiComments ?></span></a>
    <a class="adm-nav-item <?= $tab === 'analitik' ? 'active' : '' ?>"<?= $tab === 'analitik' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=analitik"><span>Statistik & Destinasi</span><span class="adm-nav-badge"><?= $kpiLocations ?></span></a>
    <a class="adm-nav-item <?= $tab === 'pantau-artikel' ? 'active' : '' ?>"<?= $tab === 'pantau-artikel' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=pantau-artikel">Pantau Artikel (Owner)</a>
    <a class="adm-nav-item <?= $tab === 'partner' ? 'active' : '' ?>"<?= $tab === 'partner' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=partner"><span>Partner & AI</span><span class="adm-nav-badge"><?= $kpiAffiliates ?></span></a>
    <a class="adm-nav-item <?= $tab === 'pengguna' ? 'active' : '' ?>"<?= $tab === 'pengguna' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=pengguna"><span>Pemilik</span><span class="adm-nav-badge"><?= $kpiUsers ?></span></a>
    <a class="adm-nav-item <?= $tab === 'laporan' ? 'active' : '' ?>"<?= $tab === 'laporan' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=laporan"><span>Laporan & Legal</span><span class="adm-nav-badge"><?= $kpiReports ?></span></a>
    <a class="adm-nav-item <?= $tab === 'keamanan' ? 'active' : '' ?>"<?= $tab === 'keamanan' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=keamanan"><span>Keamanan</span><span class="adm-nav-badge"><?= count($blockedIps) ?></span></a>
    <a class="adm-nav-item <?= $tab === 'sistem' ? 'active' : '' ?>"<?= $tab === 'sistem' ? ' aria-current="page"' : '' ?> href="<?= e($adminPath) ?>?tab=sistem"><span>Info Situs</span></a>
  </aside>

  <div>
    <?php if ($flashOk !== ''): ?><div class="alert alert-ok" role="status" aria-live="polite"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr !== ''): ?><div class="alert alert-err" role="alert" aria-live="assertive"><?= e($flashErr) ?></div><?php endif; ?>
    <?php if (!empty($expiringPaidList)): ?>
    <section class="panel" style="margin-bottom:18px;border:1.5px solid #d97706;background:rgba(245,158,11,.06);">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <span class="pill" style="background:rgba(245,158,11,.18);color:#b45309;font-weight:700;">Pengingat Tagihan &amp; Batas Hapus Permanen H+7</span>
          <h3 style="margin:6px 0 2px;font-size:1.05rem;"><?= count($expiringPaidList) ?> properti berbayar mendekati / melewati jatuh tempo</h3>
        </div>
      </div>
      <div style="display:grid;gap:8px;">
        <?php foreach ($expiringPaidList as $ep):
          $epPid = (int)$ep['id'];
          $epWa = preg_replace('/\D+/', '', (string)($ep['whatsapp'] ?? ''));
          if (str_starts_with($epWa, '0')) {
            $epWa = '62' . substr($epWa, 1);
          }
          $epTierLbl = ((string)$ep['plan_tier'] === 'pro') ? 'Pro Video' : 'Sorotan';
          $epDays = (int)($ep['days_left'] ?? 0);
          $epToPurge = max(0, (int)($ep['days_to_purge'] ?? 0));
          $epDate = date('d-m-Y', strtotime((string)$ep['plan_expires_at']));
          $isGrace = ($epDays < 0);
          $epMsg = $isGrace
            ? ("Halo Kak " . ($ep['owner_name'] ?: 'Pemilik') . ", paket " . $epTierLbl . " untuk \"" . $ep['title'] . "\" telah melewati jatuh tempo (" . $epDate . "). Mohon konfirmasi pembayaran maksimal " . $epToPurge . " hari lagi (H+7) agar iklan dan akun tidak terhapus serta diblokir permanen otomatis.")
            : ("Halo Kak " . ($ep['owner_name'] ?: 'Pemilik') . ", pengingat VIST (vist.my.id): paket " . $epTierLbl . " untuk \"" . $ep['title'] . "\" berakhir dalam " . $epDays . " hari (" . $epDate . "). Balas pesan ini untuk konfirmasi perpanjangan 30 hari ya.");
        ?>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 12px;border-radius:12px;background:var(--surface);border:1px solid <?= $isGrace ? '#dc2626' : 'var(--line)' ?>;">
          <div>
            <strong><?= e((string)$ep['title']) ?></strong>
            <span class="pill" style="margin-left:6px;<?= $isGrace ? 'background:rgba(220,38,38,.14);color:#b91c1c;' : '' ?>">
              <?= e($epTierLbl) ?> · <?= $isGrace ? ('Masa Tenggang · Hapus &amp; Blokir ' . $epToPurge . ' hari lagi') : ('Sisa ' . $epDays . ' hari · s.d. ' . e($epDate)) ?>
            </span>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
            <form method="post" action="<?= e($adminPath) ?>" style="display:inline;">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="confirm_plan_payment">
              <input type="hidden" name="target_id" value="<?= $epPid ?>">
              <input type="hidden" name="sig" value="<?= e(sign_action('confirm_plan_payment', (string)$epPid)) ?>">
              <button type="submit" class="btn btn-sm btn-primary">Konfirmasi Bayar (+30 Hari)</button>
            </form>
            <?php if ($epWa !== ''): ?>
              <a class="btn btn-sm" href="https://wa.me/<?= e($epWa) ?>?text=<?= rawurlencode($epMsg) ?>" target="_blank" rel="noopener noreferrer">Kirim Pengingat WA</a>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'overview'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Ringkasan Eksekutif</h1>
          <p class="section-sub">Pantauan ringkas kinerja hunian, kunjungan wisatawan, pesan WhatsApp, dan perlindungan situs.</p>
        </div>
        <form method="post" action="<?= e($adminPath) ?>" style="margin:0;" data-no-auto-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="export_csv">
          <input type="hidden" name="target_id" value="props">
          <input type="hidden" name="sig" value="<?= e(sign_action('export_csv', 'props')) ?>">
          <button type="submit" class="btn btn-sm">Unduh Laporan</button>
        </form>
      </div>

      
      <?php
        $cfRange = trim((string)($_GET['cf_range'] ?? 'today'));
        $cfFilter = trim((string)($_GET['cf_filter'] ?? 'all'));
        $cfData = vist_admin_cf_telemetry($pdo, $cfRange, $cfFilter);
      ?>
      <form method="get" action="<?= e($adminPath) ?>" class="cf-mob-bar" id="cfTelemetryFilterForm">
        <input type="hidden" name="tab" value="overview">
        <label class="cf-pill-ctrl" aria-label="Filter trafik">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
          <select name="cf_filter" onchange="this.form.submit()">
            <option value="all"<?= $cfData['filter'] === 'all' ? ' selected' : '' ?>>Add filter</option>
            <option value="human"<?= $cfData['filter'] === 'human' ? ' selected' : '' ?>>Filter: Manusia</option>
            <option value="bot"<?= $cfData['filter'] === 'bot' ? ' selected' : '' ?>>Filter: Bot</option>
            <option value="mobile"<?= $cfData['filter'] === 'mobile' ? ' selected' : '' ?>>Filter: Mobile</option>
            <option value="desktop"<?= $cfData['filter'] === 'desktop' ? ' selected' : '' ?>>Filter: Desktop</option>
            <option value="artikel"<?= $cfData['filter'] === 'artikel' ? ' selected' : '' ?>>Filter: Artikel</option>
            <option value="properti"<?= $cfData['filter'] === 'properti' ? ' selected' : '' ?>>Filter: Properti</option>
          </select>
        </label>
        <label class="cf-pill-ctrl" aria-label="Rentang waktu">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <select name="cf_range" onchange="this.form.submit()">
            <option value="today"<?= $cfData['range'] === 'today' ? ' selected' : '' ?>><?= e($cfData['range'] === 'today' ? $cfData['range_label'] : 'Hari Ini') ?></option>
            <option value="24h"<?= $cfData['range'] === '24h' ? ' selected' : '' ?>>24 Jam Terakhir</option>
            <option value="7d"<?= $cfData['range'] === '7d' ? ' selected' : '' ?>>7 Hari Terakhir</option>
            <option value="30d"<?= $cfData['range'] === '30d' ? ' selected' : '' ?>>30 Hari Terakhir</option>
          </select>
          <span class="cf-pill-tz"><?= e($cfData['tz']) ?></span>
        </label>
        <details class="cf-more-wrap">
          <summary class="cf-pill-ctrl" aria-label="Opsi lainnya">···</summary>
          <div class="cf-more-pop">
            <a href="<?= e($adminPath . '?tab=overview&cf_range=' . $cfData['range'] . '&cf_filter=' . $cfData['filter']) ?>">Muat Ulang Data</a>
            <a href="<?= e($adminPath) ?>?tab=analitik">Buka Analitik Detail</a>
            <a href="<?= e($adminPath) ?>?tab=error_monitor">Pantau Log Error 5xx</a>
            <a href="<?= e($adminPath) ?>?tab=keamanan">Pantau Keamanan WAF</a>
          </div>
        </details>
      </form>

      <section class="cf-spark-deck" aria-label="Telemetri Realtime Owner">
        <?php foreach ($cfData['cards'] as $cc):
          $dVal = (float)$cc['delta'];
          $inv = !empty($cc['invert_good']);
          $arrow = $dVal > 0 ? '↗' : ($dVal < 0 ? '↘' : '→');
          $cls = $dVal == 0.0 ? 'is-flat' : (($inv ? $dVal < 0 : $dVal > 0) ? 'is-good' : 'is-bad');
        ?>
          <article class="cf-spark-card">
            <div class="cf-spark-top">
              <div class="cf-spark-head">
                <span class="cf-spark-label"><?= e($cc['label']) ?></span>
                <a class="cf-spark-dots" href="<?= e($adminPath . '?tab=' . $cc['href_tab']) ?>" aria-label="Detail <?= e($cc['label']) ?>">···</a>
              </div>
              <div class="cf-spark-kpi-row">
                <span class="cf-spark-val"><?= e($cc['value']) ?></span>
                <span class="cf-spark-delta <?= $cls ?>"><?= $arrow ?> <?= number_format(abs($dVal), 1, '.', '') ?>%</span>
              </div>
            </div>
            <div class="cf-spark-chart">
              <?= vist_render_cf_sparkline_svg($cc['series'], $cc['id']) ?>
            </div>
          </article>
        <?php endforeach; ?>
      </section>

      <div class="adm-kpi-grid">
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Pengunjung Aktif</span><span class="adm-status-dot"></span></div>
          <div class="adm-kpi-val" style="color:var(--ok);"><?= number_format((int)$ga['online_now'], 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">5 menit terakhir · Hari ini: <strong><?= number_format((int)$ga['today_uv'], 0, ',', '.') ?></strong> unik</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Pengunjung Situs (30 Hari)</span></div>
          <div class="adm-kpi-val"><?= number_format((int)$ga['uv_30d'], 0, ',', '.') ?></div>
          <div class="adm-kpi-sub"><?= number_format((int)$ga['pv_30d'], 0, ',', '.') ?> tayangan · <?= number_format((int)$ga['sources']['organic'], 0, ',', '.') ?> organik</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Skor Popularitas</span></div>
          <div class="adm-kpi-val" style="color:var(--accent);"><?= (int)$ga['popularity_score'] ?> <small style="font-size:.82rem;color:var(--muted);font-weight:600;">/ 100</small></div>
          <div class="adm-kpi-sub"><?= number_format((int)$ga['crawler_30d'], 0, ',', '.') ?> kunjungan mesin pencari · <a href="<?= e($adminPath) ?>?tab=analitik" style="color:var(--accent);text-decoration:underline;">Lihat Statistik</a></div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Properti Tayang</span><span class="adm-status-dot"></span></div>
          <div class="adm-kpi-val"><?= $kpiPublished ?> <small style="font-size:.82rem;color:var(--muted);font-weight:600;">/ <?= $kpiProps ?></small></div>
          <div class="adm-kpi-sub"><?= $kpiVerified ?> Terverifikasi · <?= $kpiFeatured ?> Unggulan · <?= $kpiPending ?> Menunggu</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Total Tayangan</span></div>
          <div class="adm-kpi-val"><?= number_format($kpiViews, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Rata-rata <?= $kpiAvgViews ?> tayangan per properti</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Konversi Klik WhatsApp</span></div>
          <div class="adm-kpi-val" style="color:var(--ok);"><?= number_format($kpiWa, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Tingkat Klik WA: <strong><?= $kpiCtr ?>%</strong></div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Pemilik Terdaftar</span></div>
          <div class="adm-kpi-val"><?= $kpiUsers ?></div>
          <div class="adm-kpi-sub">+<?= $kpiUsers7d ?> baru dalam 7 hari · <?= $kpiConsents ?> setuju legal</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Perlindungan Situs</span><span class="adm-status-dot <?= count($blockedIps) > 0 ? 'adm-status-dot-err' : '' ?>"></span></div>
          <div class="adm-kpi-val" style="color:var(--accent);"><?= $kpiWafHits ?></div>
          <div class="adm-kpi-sub"><?= count($blockedIps) ?> IP sedang diblokir aktif</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Laporan Pengguna</span></div>
          <div class="adm-kpi-val"><?= $kpiReports ?></div>
          <div class="adm-kpi-sub"><a href="<?= e($adminPath) ?>?tab=laporan" style="color:var(--accent);text-decoration:underline;">Buka antrean moderasi legal</a></div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Interaksi &amp; Komentar</span><span class="adm-status-dot"></span></div>
          <div class="adm-kpi-val" style="color:var(--accent);"><?= number_format($kpiInteraksiComments, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub"><?= number_format($kpiInteraksiLikes, 0, ',', '.') ?> suka · <?= number_format($kpiInteraksiShares, 0, ',', '.') ?> share · <?= number_format($kpiInteraksiBlocked, 0, ',', '.') ?> blokir AI · <a href="<?= e($adminPath) ?>?tab=interaksi" style="color:var(--accent);text-decoration:underline;">Pantau</a></div>
        </div>
      </div>

      <?php
        $pts = [];
        $areaPts = [];
        $vals = array_values($dailyMap);
        $xStep = 340 / 6;
        foreach ($vals as $idx => $dm) {
            $cx = round(30 + ($idx * $xStep), 1);
            $ratio = $maxDaily > 0 ? ($dm['count'] / $maxDaily) : 0;
            $cy = round(118 - ($ratio * 88), 1);
            $pts[] = ['x' => $cx, 'y' => $cy, 'val' => (int)$dm['count'], 'lbl' => $dm['label']];
            $areaPts[] = $cx . ',' . $cy;
        }
        $linePath = implode(' ', $areaPts);
        $polyPath = '30,118 ' . $linePath . ' 370,118';

        $catColors = ['kos' => '#0D9488', 'homestay' => '#0284C7', 'apartemen' => '#059669', 'penginapan' => '#06B6D4', 'oleh-oleh' => '#D97706', 'rental' => '#4F46E5', 'olahraga-urban' => '#E11D48', 'laundry' => '#0EA5E9'];
        $catLookup = ['kos' => 0, 'homestay' => 0, 'apartemen' => 0, 'penginapan' => 0, 'oleh-oleh' => 0, 'rental' => 0, 'olahraga-urban' => 0, 'laundry' => 0];
        foreach ($catStats as $cs) {
            $k = (string)$cs['category'];
            if (isset($catLookup[$k])) {
                $catLookup[$k] = (int)$cs['total'];
            }
        }
        $catSum = max(1, array_sum($catLookup));
        $circ = 2 * M_PI * 48;
      ?>
      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
            <h2 class="section-title" style="font-size:1.1rem;">Tren Aktivitas & Keamanan (7 Hari)</h2>
            <span class="fac-tag">Live Telemetry</span>
          </div>
          <div class="adm-chart-box">
            <svg class="adm-svg-chart" viewBox="0 0 400 148" role="img" aria-label="Grafik tren aktivitas 7 hari">
              <defs>
                <linearGradient id="vistAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#0D9488" stop-opacity="0.34"/>
                  <stop offset="100%" stop-color="#0D9488" stop-opacity="0.02"/>
                </linearGradient>
              </defs>
              <line x1="24" y1="30" x2="376" y2="30" stroke="currentColor" stroke-opacity="0.08" stroke-dasharray="3 3"/>
              <line x1="24" y1="74" x2="376" y2="74" stroke="currentColor" stroke-opacity="0.08" stroke-dasharray="3 3"/>
              <line x1="24" y1="118" x2="376" y2="118" stroke="currentColor" stroke-opacity="0.14"/>
              <polygon points="<?= e($polyPath) ?>" fill="url(#vistAreaGrad)"/>
              <polyline points="<?= e($linePath) ?>" fill="none" stroke="#0D9488" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
              <?php foreach ($pts as $pt): ?>
                <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.2" fill="#FFFFFF" stroke="#0D9488" stroke-width="2.4"/>
                <text x="<?= $pt['x'] ?>" y="<?= max(14, $pt['y'] - 9) ?>" text-anchor="middle" font-size="9.5" font-weight="700" fill="currentColor" fill-opacity="0.72"><?= $pt['val'] ?></text>
                <text x="<?= $pt['x'] ?>" y="138" text-anchor="middle" font-size="9.5" font-weight="600" fill="currentColor" fill-opacity="0.55"><?= e($pt['lbl']) ?></text>
              <?php endforeach; ?>
            </svg>
          </div>
        </section>

        <section class="panel">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:14px;">
            <h2 class="section-title" style="font-size:1.1rem;">Komposisi Kategori & Konversi</h2>
            <span class="fac-tag">Klik WA <?= $kpiCtr ?>%</span>
          </div>
          <div class="adm-donut-wrap">
            <svg class="adm-donut-svg" viewBox="0 0 120 120" role="img" aria-label="Donut chart kategori properti">
              <circle cx="60" cy="60" r="48" fill="none" stroke="currentColor" stroke-opacity="0.09" stroke-width="14"/>
              <?php
                $offset = 0.0;
                if ($kpiProps > 0) {
                    foreach ($catLookup as $ck => $cv) {
                        if ($cv <= 0) {
                            continue;
                        }
                        $seg = ($cv / $catSum) * $circ;
                        echo '<circle cx="60" cy="60" r="48" fill="none" stroke="' . e($catColors[$ck]) . '" stroke-width="14" stroke-dasharray="' . round($seg, 2) . ' ' . round($circ, 2) . '" stroke-dashoffset="' . round(-$offset, 2) . '" transform="rotate(-90 60 60)"/>';
                        $offset += $seg;
                    }
                }
              ?>
              <text x="60" y="57" text-anchor="middle" font-size="18" font-weight="800" fill="currentColor"><?= $kpiProps ?></text>
              <text x="60" y="72" text-anchor="middle" font-size="8.5" font-weight="600" fill="currentColor" fill-opacity="0.55">UNIT</text>
            </svg>
            <div class="adm-legend">
              <?php foreach ($catLookup as $ck => $cv):
                $cpct = $kpiProps > 0 ? round(($cv / $catSum) * 100) : 0;
              ?>
              <div class="adm-legend-item">
                <span class="adm-legend-left"><span class="adm-dot" style="background:<?= e($catColors[$ck]) ?>;"></span><?= e(ucfirst($ck)) ?></span>
                <span><strong><?= $cv ?></strong> <small style="color:var(--muted);">(<?= $cpct ?>%)</small></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
        </section>
      </div>

      <div class="grid-2">
        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Top 5 Properti Konversi Tertinggi</h2>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Properti</th><th>Tayangan</th><th>WA</th><th>Rasio</th></tr></thead>
              <tbody>
                <?php foreach ($topProps as $tp):
                  $ctr = (int)$tp['views_count'] > 0 ? round(((int)$tp['wa_clicks'] / (int)$tp['views_count']) * 100, 1) : 0;
                ?>
                <tr>
                  <td><a href="/properti/<?= e($tp['slug']) ?>" target="_blank" rel="noopener noreferrer"><strong><?= e($tp['title']) ?></strong></a><br><span class="card-loc"><?= e($tp['city']) ?></span></td>
                  <td><?= (int)$tp['views_count'] ?></td>
                  <td style="color:var(--ok);font-weight:700;"><?= (int)$tp['wa_clicks'] ?></td>
                  <td><?= $ctr ?>%</td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Aktivitas Terbaru</h2>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Tanggal</th><th>Event</th><th>IP</th></tr></thead>
              <tbody>
                <?php foreach (array_slice($secLogs, 0, 7) as $lg): ?>
                <tr>
                  <td><?= e(format_date_indo((string)$lg['created_at'])) ?></td>
                  <td><span class="fac-tag"><?= e($lg['event_type']) ?></span></td>
                  <td><?= e($lg['ip_address']) ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <?php $nlStats = vist_newsletter_stats($pdo); ?>
      <section class="panel" style="margin-top:18px;padding:20px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
          <div>
            <h2 style="margin:0 0 4px;font-size:1.15rem;">Pemasaran Email &amp; Auto-Digest Buletin</h2>
            <p style="margin:0;color:var(--muted);font-size:0.86rem;">Pelanggan aktif: <strong><?= number_format((int)$nlStats['active'], 0, ',', '.') ?></strong> · Berhenti: <strong><?= number_format((int)$nlStats['unsubscribed'], 0, ',', '.') ?></strong> · Kampanye: <strong><?= (int)$nlStats['campaigns'] ?></strong> · Tingkat Buka: <strong><?= e((string)$nlStats['open_rate']) ?>%</strong> · Total Klik: <strong><?= number_format((int)$nlStats['total_clicks'], 0, ',', '.') ?></strong></p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="run_auto_digest_now">
              <input type="hidden" name="target_id" value="nl">
              <input type="hidden" name="sig" value="<?= e(sign_action('run_auto_digest_now', 'nl')) ?>">
              <button type="submit" class="btn btn-sm btn-primary">Kirim Auto-Digest Mingguan Sekarang</button>
            </form>
            <form method="post" action="<?= e($adminPath) ?>" style="margin:0;" data-no-auto-loading="1">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="export_newsletter_csv">
              <input type="hidden" name="target_id" value="nl">
              <input type="hidden" name="sig" value="<?= e(sign_action('export_newsletter_csv', 'nl')) ?>">
              <button type="submit" class="btn btn-sm btn-ghost">Unduh Pelanggan (CSV)</button>
            </form>
          </div>
        </div>

        <form method="post" action="<?= e($adminPath) ?>" style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px;">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="send_newsletter_broadcast">
          <input type="hidden" name="target_id" value="nl">
          <input type="hidden" name="sig" value="<?= e(sign_action('send_newsletter_broadcast', 'nl')) ?>">
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
            <input class="input" type="text" name="nl_subject" required maxlength="140" placeholder="Judul kampanye email (misal: Promo Penginapan Pilihan)">
            <input class="input" type="text" name="nl_preheader" maxlength="180" placeholder="Subjudul pratinjau di kotak masuk (opsional)">
            <select class="select" name="nl_segment" aria-label="Segmen pelanggan">
              <option value="all">Semua Pelanggan Aktif</option>
              <option value="id">Segmen Bahasa Indonesia</option>
              <option value="en">Segmen Bahasa Inggris</option>
            </select>
          </div>
          <textarea class="textarea" name="nl_body" rows="4" required placeholder="Tulis isi kampanye pemasaran. Gunakan {{NAME}} untuk menyapa nama pelanggan secara otomatis..."></textarea>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
            <input class="input" type="text" name="nl_cta_label" maxlength="60" placeholder="Teks tombol aksi (opsional, misal: Lihat Promo)">
            <input class="input" type="url" name="nl_cta_url" maxlength="240" placeholder="Tautan tombol aksi (misal: https://vist.my.id/kategori/homestay)">
          </div>
          <button type="submit" class="btn btn-primary btn-sm" style="align-self:flex-start;">Kirim Kampanye Email HTML</button>
        </form>

        <?php if (!empty($nlStats['recent'])): ?>
          <div style="overflow-x:auto;">
            <table style="width:100%;min-width:500px;border-collapse:collapse;font-size:0.84rem;">
              <thead>
                <tr style="text-align:left;border-bottom:1px solid var(--border);">
                  <th style="padding:6px 8px;">Kampanye</th>
                  <th style="padding:6px 8px;">Jenis</th>
                  <th style="padding:6px 8px;">Terkirim</th>
                  <th style="padding:6px 8px;">Dibuka</th>
                  <th style="padding:6px 8px;">Klik</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($nlStats['recent'] as $nc): ?>
                  <?php $oPct = (int)$nc['sent_count'] > 0 ? round(((int)$nc['open_count'] / (int)$nc['sent_count']) * 100, 1) : 0; ?>
                  <tr style="border-bottom:1px solid var(--border);">
                    <td style="padding:6px 8px;font-weight:600;"><?= e((string)$nc['subject']) ?></td>
                    <td style="padding:6px 8px;"><?= $nc['campaign_type'] === 'auto_digest' ? 'Auto-Digest' : 'Manual' ?></td>
                    <td style="padding:6px 8px;"><?= (int)$nc['sent_count'] ?></td>
                    <td style="padding:6px 8px;"><?= (int)$nc['open_count'] ?> (<?= e((string)$oPct) ?>%)</td>
                    <td style="padding:6px 8px;"><?= (int)$nc['click_count'] ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>


      <?php
      $errStats = ['open' => 0, 'resolved' => 0, 'last_24h' => 0, 'php_open' => 0, 'js_open' => 0, 'issues' => []];
      try {
          $errStats = vist_error_monitor_stats($pdo, 15);
      } catch (Throwable $eMon) {
          error_log('Admin err_monitor panel: ' . $eMon->getMessage());
      }
      ?>
      <section class="panel" style="margin-top:18px;padding:18px;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
          <div>
            <h2 style="margin:0 0 4px;font-size:1.15rem;">Pemantau Error &amp; Stabilitas (Real-Time)</h2>
            <p class="small" style="margin:0;color:var(--muted);">Menangkap otomatis error server (PHP) dan error browser pengunjung (JS), mengelompokkan error serupa, serta mengirim notifikasi email ke admin saat ada gangguan baru.</p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="err_monitor_test">
              <input type="hidden" name="sig" value="<?= e(sign_action('err_monitor_test', 'errmon')) ?>">
              <button class="btn btn-sm" type="submit">Uji Catat &amp; Email</button>
            </form>
            <form method="post" action="<?= e($adminPath) ?>" style="margin:0;" onsubmit="return confirm('Bersihkan semua error yang sudah berstatus selesai?');">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="err_monitor_purge">
              <input type="hidden" name="sig" value="<?= e(sign_action('err_monitor_purge', 'errmon')) ?>">
              <button class="btn btn-sm" type="submit">Bersihkan yang Selesai</button>
            </form>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:14px;">
          <div style="padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
            <div class="small" style="color:var(--muted);">Error Aktif</div>
            <div style="font-size:1.25rem;font-weight:800;color:<?= (int)$errStats['open'] > 0 ? '#ef4444' : '#10b981' ?>;"><?= (int)$errStats['open'] ?></div>
          </div>
          <div style="padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
            <div class="small" style="color:var(--muted);">Kejadian (24 Jam)</div>
            <div style="font-size:1.25rem;font-weight:800;"><?= (int)$errStats['last_24h'] ?></div>
          </div>
          <div style="padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
            <div class="small" style="color:var(--muted);">Server (PHP)</div>
            <div style="font-size:1.25rem;font-weight:800;"><?= (int)$errStats['php_open'] ?></div>
          </div>
          <div style="padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
            <div class="small" style="color:var(--muted);">Browser (JS)</div>
            <div style="font-size:1.25rem;font-weight:800;"><?= (int)$errStats['js_open'] ?></div>
          </div>
          <div style="padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
            <div class="small" style="color:var(--muted);">Terselesaikan</div>
            <div style="font-size:1.25rem;font-weight:800;"><?= (int)$errStats['resolved'] ?></div>
          </div>
        </div>
        <?php if (empty($errStats['issues'])): ?>
          <div class="small" style="padding:14px;border-radius:12px;border:1px dashed var(--border);text-align:center;color:var(--muted);">Belum ada error yang tercatat. Situs berjalan stabil.</div>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:12px;">
            <?php foreach ($errStats['issues'] as $ei):
              $eLvl = (string)$ei['level'];
              $eSrc = ((string)$ei['source'] === 'js') ? 'Browser (JS)' : 'Server (PHP)';
              $eSt = (string)$ei['status'];
              $lvlBg = in_array($eLvl, ['fatal', 'exception'], true) ? 'rgba(239,68,68,.18)' : ($eLvl === 'warning' ? 'rgba(245,158,11,.18)' : 'rgba(249,115,22,.18)');
              $lvlFg = in_array($eLvl, ['fatal', 'exception'], true) ? '#ef4444' : ($eLvl === 'warning' ? '#f59e0b' : '#f97316');
            ?>
              <article style="padding:14px;border-radius:14px;border:1px solid var(--border);background:var(--surface-soft,rgba(255,255,255,.03));">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:0.74rem;font-weight:700;background:<?= $lvlBg ?>;color:<?= $lvlFg ?>;"><?= e(strtoupper($eLvl)) ?></span>
                    <span class="small" style="color:var(--muted);font-weight:600;"><?= e($eSrc) ?></span>
                    <span class="small" style="font-weight:700;color:<?= $eSt === 'resolved' ? '#10b981' : ($eSt === 'ignored' ? 'var(--muted)' : '#ef4444') ?>;">&middot; <?= e($eSt === 'resolved' ? 'Selesai' : ($eSt === 'ignored' ? 'Diabaikan' : 'Aktif')) ?></span>
                  </div>
                  <div class="small" style="color:var(--muted);white-space:nowrap;">
                    <strong style="color:var(--ink,#fff);"><?= (int)$ei['occurrences'] ?>&times;</strong> &middot; <?= e(substr((string)$ei['last_seen'], 0, 16)) ?>
                  </div>
                </div>
                <div style="font-weight:700;font-size:0.94rem;line-height:1.45;word-break:break-word;margin-bottom:4px;"><?= e((string)$ei['message']) ?></div>
                <div class="small" style="color:var(--muted);line-height:1.45;word-break:break-word;margin-bottom:8px;">
                  <?= e((string)$ei['file_path']) ?><?= (int)$ei['line_no'] > 0 ? ':' . (int)$ei['line_no'] : '' ?>
                  <?php if (!empty($ei['request_url'])): ?> &middot; <?= e((string)$ei['request_url']) ?><?php endif; ?>
                </div>
                <?php if (!empty($ei['stack_trace'])): ?>
                  <details style="margin-bottom:10px;">
                    <summary class="small" style="cursor:pointer;color:var(--accent,#0D9488);font-weight:600;">Lihat rincian jejak error</summary>
                    <pre style="margin:8px 0 0;padding:10px;border-radius:10px;background:rgba(0,0,0,.28);font-size:0.78rem;line-height:1.5;white-space:pre-wrap;word-break:break-word;max-height:200px;overflow:auto;"><?= e((string)$ei['stack_trace']) ?></pre>
                  </details>
                <?php endif; ?>
                <div style="display:flex;gap:8px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--border);">
                  <?php if ($eSt !== 'resolved'): ?>
                    <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="err_monitor_action">
                      <input type="hidden" name="sig" value="<?= e(sign_action('err_monitor_action', 'errmon')) ?>">
                      <input type="hidden" name="error_id" value="<?= (int)$ei['id'] ?>">
                      <input type="hidden" name="mode" value="resolve">
                      <button class="btn btn-sm btn-primary" type="submit">Tandai Selesai</button>
                    </form>
                  <?php else: ?>
                    <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="err_monitor_action">
                      <input type="hidden" name="sig" value="<?= e(sign_action('err_monitor_action', 'errmon')) ?>">
                      <input type="hidden" name="error_id" value="<?= (int)$ei['id'] ?>">
                      <input type="hidden" name="mode" value="reopen">
                      <button class="btn btn-sm" type="submit">Buka Lagi</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="err_monitor_action">
                    <input type="hidden" name="sig" value="<?= e(sign_action('err_monitor_action', 'errmon')) ?>">
                    <input type="hidden" name="error_id" value="<?= (int)$ei['id'] ?>">
                    <input type="hidden" name="mode" value="delete">
                    <button class="btn btn-sm" type="submit">Hapus</button>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($tab === 'properti'): ?>
      <div class="section-head" style="margin-bottom:14px;">
        <div>
          <h1 class="section-title">Moderasi & Monetisasi Properti</h1>
          <p class="section-sub">Kelola status tayang, lencana Verified, slot Unggulan, dan penghapusan iklan.</p>
        </div>
      </div>

      <section class="panel" style="margin-bottom:18px;padding:14px;">
        <form method="get" action="<?= e($adminPath) ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
          <input type="hidden" name="tab" value="properti">
          <input class="input" style="max-width:260px;" type="text" name="q" value="<?= e($propQuery) ?>" placeholder="Cari judul, kota, atau pemilik...">
          <select class="select" style="max-width:170px;" name="status">
            <option value="all" <?= $propFilter === 'all' ? 'selected' : '' ?>>Semua Status</option>
            <option value="published" <?= $propFilter === 'published' ? 'selected' : '' ?>>Published</option>
            <option value="pending" <?= $propFilter === 'pending' ? 'selected' : '' ?>>Menunggu</option>
            <option value="rejected" <?= $propFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            <option value="featured" <?= $propFilter === 'featured' ? 'selected' : '' ?>>Unggulan</option>
            <option value="verified" <?= $propFilter === 'verified' ? 'selected' : '' ?>>Terverifikasi</option>
          </select>
          <button class="btn btn-primary btn-sm" type="submit">Filter</button>
          <a class="btn btn-sm" href="<?= e($adminPath) ?>?tab=properti">Reset</a>
        </form>
      </section>

      <section class="panel">
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Properti</th><th>Pemilik</th><th>Performa</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
              <?php foreach ($allProps as $p):
                $pid = (string)$p['id'];
                $thumb = !empty($p['cover_photo']) ? '/' . ltrim((string)$p['cover_photo'], '/') : '/assets/studio-vist.webp';
              ?>
              <tr>
                <td>
                  <div style="display:flex;gap:10px;align-items:center;">
                    <img class="adm-thumb" src="<?= e($thumb) ?>" alt="Thumb" loading="lazy">
                    <div>
                      <a href="/properti/<?= e($p['slug']) ?>" target="_blank" rel="noopener noreferrer"><strong><?= e($p['title']) ?></strong></a><br>
                      <span class="card-loc"><?= e($p['city']) ?> · <?= e(format_rupiah((int)$p['price_amount'])) ?>/<?= e($p['price_unit']) ?></span>
                    </div>
                  </div>
                </td>
                <td><?= e($p['owner_name']) ?><br><span class="card-loc"><?= e($p['owner_email']) ?></span></td>
                <td><?= (int)$p['views_count'] ?>× view<br><strong style="color:var(--ok);"><?= (int)$p['wa_clicks'] ?>× WA</strong></td>
                <td>
                  <span class="fac-tag"><?= e($p['status']) ?></span>
                  <?php if ((int)$p['is_verified'] === 1): ?><span class="pill pill-ok">Verified</span><?php endif; ?>
                  <?php if ((int)$p['is_featured'] === 1): ?><span class="pill pill-accent">Unggulan</span><?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <form method="post" action="<?= e($adminPath) ?>?tab=properti" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="toggle_verified">
                      <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('toggle_verified', $pid)) ?>">
                      <button class="btn btn-sm" type="submit"><?= (int)$p['is_verified'] === 1 ? 'Cabut Verifikasi' : 'Verifikasi' ?></button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=properti" style="margin:0;display:flex;gap:4px;align-items:center;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="set_plan_tier">
                      <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('set_plan_tier', $pid)) ?>">
                      <?php $curPTier = normalize_plan_tier((string)($p['plan_tier'] ?? ''), (int)($p['is_featured'] ?? 0)); ?>
                      <select name="plan_tier" class="select" style="padding:4px 8px;font-size:.78rem;min-width:105px;" aria-label="Pilih paket properti">
                        <option value="free"<?= $curPTier === 'free' ? ' selected' : '' ?>>Gratis (4 foto)</option>
                        <option value="featured"<?= $curPTier === 'featured' ? ' selected' : '' ?>>Sorotan (8 foto)</option>
                        <option value="pro"<?= $curPTier === 'pro' ? ' selected' : '' ?>>Pro Video (12 foto)</option>
                      </select>
                      <button class="btn btn-sm" type="submit">Simpan Paket</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=properti" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="set_status">
                      <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('set_status', $pid)) ?>">
                      <input type="hidden" name="status" value="<?= $p['status'] === 'published' ? 'rejected' : 'published' ?>">
                      <button class="btn btn-sm" type="submit"><?= $p['status'] === 'published' ? 'Nonaktifkan' : 'Tayangkan' ?></button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=properti" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="admin_delete_prop">
                      <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('admin_delete_prop', $pid)) ?>">
                      <button class="btn btn-sm" type="submit">Hapus</button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php elseif ($tab === 'olahraga'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Kontrol Ketat Lapangan Padel &amp; Olahraga Urban (ISO)</h1>
          <p class="section-sub">Pantau booking anti-bentrok secara real-time, daftar tunggu, dan bebaskan slot lapangan dengan proteksi CSRF &amp; audit trail ISO.</p>
        </div>
        <a class="btn btn-sm btn-primary" href="/olahraga-urban" target="_blank" rel="noopener noreferrer">Buka Frontend Olahraga ↗</a>
      </div>

      <section class="adm-kpi-grid" style="margin-bottom:18px;">
        <div class="adm-kpi"><span class="adm-kpi-lbl">Booking Aktif (ISO)</span><strong class="adm-kpi-val"><?= $kpiSportBookings ?></strong><span class="adm-kpi-sub">Terkunci ACID anti-bentrok</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Daftar Tunggu</span><strong class="adm-kpi-val"><?= $kpiSportWaitlist ?></strong><span class="adm-kpi-sub">Antrean slot penuh</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Ulasan Arena</span><strong class="adm-kpi-val"><?= $kpiSportReviews ?></strong><span class="adm-kpi-sub">Rating terverifikasi</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Katalog Arena</span><strong class="adm-kpi-val">10</strong><span class="adm-kpi-sub">Termasuk 3 Klub Padel Utama</span></div>
      </section>

      <section class="panel" style="margin-bottom:18px;">
        <h2 style="margin:0 0 12px;font-size:1.05rem;">Jadwal Booking Aktif</h2>
        <?php if (empty($sportBookingsList)): ?>
          <p class="muted" style="margin:0;">Belum ada booking olahraga urban aktif saat ini.</p>
        <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Kode</th><th>Arena &amp; Court</th><th>Tanggal &amp; Jam (ISO)</th><th>Pemesan</th><th>Total</th><th>Kontrol</th></tr>
            </thead>
            <tbody>
              <?php foreach ($sportBookingsList as $sb):
                $sGrp = (string)$sb['group_code'];
                $sWa = preg_replace('/\D+/', '', (string)$sb['customer_phone']);
                if (str_starts_with($sWa, '0')) { $sWa = '62' . substr($sWa, 1); }
              ?>
              <tr>
                <td><strong><?= e((string)$sb['booking_code']) ?></strong><br><span class="muted" style="font-size:.78rem;"><?= e($sGrp) ?></span></td>
                <td><strong><?= e((string)$sb['venue_slug']) ?></strong><br><span class="pill">Court #<?= (int)$sb['court_no'] ?></span><?php if (!empty($sb['open_play'])): ?> <span class="pill pill-ok">Open-Play</span><?php endif; ?></td>
                <td><?= e((string)$sb['booking_date']) ?><br><?= sprintf('%02d:00 – %02d:00', (int)$sb['start_hour'], (int)$sb['end_hour']) ?></td>
                <td><?= e((string)$sb['customer_name']) ?><br><?php if ($sWa !== ''): ?><a href="https://wa.me/<?= e($sWa) ?>" target="_blank" rel="noopener noreferrer"><?= e((string)$sb['customer_phone']) ?></a><?php endif; ?></td>
                <td>Rp <?= number_format((int)$sb['total_idr'], 0, ',', '.') ?></td>
                <td>
                  <form method="post" action="<?= e($adminPath) ?>?tab=olahraga" data-confirm="Batalkan booking ini dan bebaskan slot lapangan sekarang?" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="cancel_sport_booking">
                    <input type="hidden" name="target_id" value="<?= e($sGrp) ?>">
                    <input type="hidden" name="sig" value="<?= e(sign_action('cancel_sport_booking', $sGrp)) ?>">
                    <button type="submit" class="btn btn-sm" style="color:#b91c1c;border-color:#fecaca;">Batalkan &amp; Bebaskan</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </section>

      <?php if (!empty($sportWaitlistRows)): ?>
      <section class="panel">
        <h2 style="margin:0 0 12px;font-size:1.05rem;">Daftar Tunggu Slot Penuh</h2>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Arena</th><th>Court &amp; Jam</th><th>Pemesan</th><th>Waktu Daftar</th></tr></thead>
            <tbody>
              <?php foreach ($sportWaitlistRows as $sw): ?>
              <tr>
                <td><?= e((string)$sw['venue_slug']) ?></td>
                <td>Court #<?= (int)$sw['court_no'] ?> · <?= e((string)$sw['booking_date']) ?> (<?= sprintf('%02d:00', (int)$sw['start_hour']) ?>)</td>
                <td><?= e((string)$sw['customer_name']) ?> · <?= e((string)$sw['customer_phone']) ?></td>
                <td><?= e((string)$sw['created_at']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
      <?php endif; ?>

    <?php elseif ($tab === 'laundry'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Kontrol Ketat Tempat Laundry Profesional (ISO 3758)</h1>
          <p class="section-sub">Kelola jadwal penjemputan kurir anti-bentrok, perbarui 5 tahap QC ISO 3758 secara langsung, dan bebaskan slot kurir.</p>
        </div>
        <a class="btn btn-sm btn-primary" href="/laundry" target="_blank" rel="noopener noreferrer">Buka Frontend Laundry ↗</a>
      </div>

      <section class="adm-kpi-grid" style="margin-bottom:18px;">
        <div class="adm-kpi"><span class="adm-kpi-lbl">Order Aktif (ISO)</span><strong class="adm-kpi-val"><?= $kpiLaundryOrders ?></strong><span class="adm-kpi-sub">Kurir terkunci anti-bentrok</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Daftar Tunggu Kurir</span><strong class="adm-kpi-val"><?= $kpiLaundryWaitlist ?></strong><span class="adm-kpi-sub">Antrean penjemputan</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Ulasan Laundry</span><strong class="adm-kpi-val"><?= $kpiLaundryReviews ?></strong><span class="adm-kpi-sub">Rating kualitas cuci</span></div>
        <div class="adm-kpi"><span class="adm-kpi-lbl">Hub Tersertifikasi</span><strong class="adm-kpi-val">8</strong><span class="adm-kpi-sub">Standar Kualitas 3758</span></div>
      </section>

      <section class="panel" style="margin-bottom:18px;">
        <h2 style="margin:0 0 12px;font-size:1.05rem;">Antrean Order &amp; Kontrol Tahap ISO 3758</h2>
        <?php if (empty($laundryOrdersList)): ?>
          <p class="muted" style="margin:0;">Belum ada order laundry aktif saat ini.</p>
        <?php else: ?>
        <?php
          $stageLabels = [
            'scheduled_pickup' => '1. Terjadwal Jemput',
            'courier_enroute' => '2. Kurir Menuju Lokasi',
            'washing_iso' => '3. Pencucian ISO 3758',
            'qc_steam' => '4. QC & Setrika Uap',
            'ready_delivery' => '5. Siap / Sedang Diantar',
          ];
        ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Kode</th><th>Hub &amp; Layanan</th><th>Jemput &rarr; Antar (ISO)</th><th>Pelanggan</th><th>Tahap ISO 3758</th><th>Kontrol</th></tr>
            </thead>
            <tbody>
              <?php foreach ($laundryOrdersList as $lo):
                $lId = (int)$lo['id'];
                $lWa = preg_replace('/\D+/', '', (string)$lo['customer_phone']);
                if (str_starts_with($lWa, '0')) { $lWa = '62' . substr($lWa, 1); }
              ?>
              <tr>
                <td><strong><?= e((string)$lo['order_code']) ?></strong><br><span class="muted" style="font-size:.78rem;">Rp <?= number_format((int)$lo['total_idr'], 0, ',', '.') ?></span></td>
                <td><strong><?= e((string)$lo['outlet_slug']) ?></strong><br><span class="pill"><?= e((string)$lo['service_tier']) ?> · <?= e((string)$lo['weight_kg']) ?> kg</span></td>
                <td>Jemput: <?= e((string)$lo['pickup_date']) ?> (Slot #<?= (int)$lo['pickup_slot'] ?>)<br>Antar: <?= e((string)$lo['delivery_date']) ?> (Slot #<?= (int)$lo['delivery_slot'] ?>)</td>
                <td><?= e((string)$lo['customer_name']) ?><br><?php if ($lWa !== ''): ?><a href="https://wa.me/<?= e($lWa) ?>" target="_blank" rel="noopener noreferrer"><?= e((string)$lo['customer_phone']) ?></a><?php endif; ?></td>
                <td>
                  <form method="post" action="<?= e($adminPath) ?>?tab=laundry" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="update_laundry_stage">
                    <input type="hidden" name="target_id" value="<?= $lId ?>">
                    <input type="hidden" name="sig" value="<?= e(sign_action('update_laundry_stage', (string)$lId)) ?>">
                    <select name="stage" class="input" style="min-width:155px;padding:6px 8px;font-size:.82rem;">
                      <?php foreach ($stageLabels as $sk => $sl): ?>
                        <option value="<?= e($sk) ?>"<?= ((string)$lo['stage'] === $sk) ? ' selected' : '' ?>><?= e($sl) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                  </form>
                </td>
                <td>
                  <form method="post" action="<?= e($adminPath) ?>?tab=laundry" data-confirm="Batalkan order laundry ini dan bebaskan slot kurir?" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="cancel_laundry_order">
                    <input type="hidden" name="target_id" value="<?= $lId ?>">
                    <input type="hidden" name="sig" value="<?= e(sign_action('cancel_laundry_order', (string)$lId)) ?>">
                    <button type="submit" class="btn btn-sm" style="color:#b91c1c;border-color:#fecaca;">Batalkan</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </section>

      <?php if (!empty($laundryWaitlistRows)): ?>
      <section class="panel">
        <h2 style="margin:0 0 12px;font-size:1.05rem;">Daftar Tunggu Kurir Penuh</h2>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Hub Laundry</th><th>Kurir &amp; Jadwal</th><th>Pelanggan</th><th>Waktu Daftar</th></tr></thead>
            <tbody>
              <?php foreach ($laundryWaitlistRows as $lw): ?>
              <tr>
                <td><?= e((string)$lw['outlet_slug']) ?></td>
                <td>Kurir #<?= (int)$lw['courier_no'] ?> · <?= e((string)$lw['pickup_date']) ?> (Slot #<?= (int)$lw['pickup_slot'] ?>)</td>
                <td><?= e((string)$lw['customer_name']) ?> · <?= e((string)$lw['customer_phone']) ?></td>
                <td><?= e((string)$lw['created_at']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
      <?php endif; ?>

    <?php elseif ($tab === 'konten'): ?>
      <?php
        $cmsSections = cms_section_labels();
        $cmsScopes = cms_tab_scopes();
        $cmsVal = static function (string $key, string $default = '') use ($cmsFormData, $cmsEditItem): string {
            if (array_key_exists($key, $cmsFormData)) {
                return (string)$cmsFormData[$key];
            }
            if (is_array($cmsEditItem) && array_key_exists($key, $cmsEditItem)) {
                return (string)$cmsEditItem[$key];
            }
            return $default;
        };
        $editIdVal = !empty($cmsFormData['cms_id']) ? (int)$cmsFormData['cms_id'] : (int)($cmsEditItem['id'] ?? 0);
      ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Kelola Konten Situs (CMS)</h1>
          <p class="section-sub">Tambah, ubah, arsipkan, atau hapus slide beranda, destinasi, wastra, perlengkapan hunian, pengumuman, dan dokumen legal langsung dari VIST Owner.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <form method="post" action="<?= e($adminPath) ?>?tab=konten" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="cms_sync_defaults">
            <input type="hidden" name="target_id" value="all">
            <input type="hidden" name="sig" value="<?= e(sign_action('cms_sync_defaults', 'all')) ?>">
            <button type="submit" class="btn btn-sm">Sinkronkan Konten Bawaan</button>
          </form>
          <form method="post" action="<?= e($adminPath) ?>?tab=konten" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="cms_export_json">
            <input type="hidden" name="target_id" value="all">
            <input type="hidden" name="sig" value="<?= e(sign_action('cms_export_json', 'all')) ?>">
            <button type="submit" class="btn btn-sm">Ekspor Cadangan JSON</button>
          </form>
        </div>
      </div>


      <section class="panel" style="margin-bottom:18px;" aria-labelledby="uiStyleHeading">
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <h2 id="uiStyleHeading" class="section-title" style="font-size:1.1rem;">Gaya Kartu Artistik &amp; Wisata Live GPS</h2>
            <p class="section-sub" style="margin:4px 0 0;">Ubah tampilan kartu destinasi dan rekomendasi wisata sekitar berbasis GPS ponsel langsung dari panel pemilik. Semua gaya mematuhi kontras WCAG AA, tanpa pop-up izin otomatis (UU PDP).</p>
          </div>
        </div>

        <div class="owner-authority-bar<?= $ownerThemeOverrideActive ? ' is-manual' : ' is-auto' ?>" role="status" aria-live="polite">
          <div class="owner-authority-info">
            <span class="pill <?= $ownerThemeOverrideActive ? 'pill-accent' : 'pill-ok' ?>">
              <?= $ownerThemeOverrideActive ? 'Otoritas Manual Pemilik: AKTIF' : 'Mode Otomatis Harian: AKTIF' ?>
            </span>
            <p style="margin:6px 0 0;font-size:.82rem;color:var(--muted);">
              <?php if (!empty($holidayCardState['is_active'])): ?>
                Saat ini situs terkunci pada Tema Hari Raya <strong><?= e((string)$holidayCardState['label']) ?></strong> (otoritas tertinggi pemilik).
              <?php elseif (($uiCardSettings['card_style'] ?? 'auto-daily') !== 'auto-daily'): ?>
                Saat ini situs terkunci manual pada tema <strong><?= e((string)$uiCardResolved['label']) ?></strong> (rotasi harian dijeda).
              <?php else: ?>
                Rotasi otomatis 24 tema berjalan normal. Tema aktif hari ini (WIB): <strong><?= e((string)$uiCardResolved['label']) ?></strong> (<?= (int)$uiCardResolved['day_index'] ?>/<?= (int)$uiCardResolved['total'] ?>).
              <?php endif; ?>
            </p>
          </div>
          <?php if ($ownerThemeOverrideActive): ?>
          <form method="post" action="<?= e($adminPath) ?>?tab=konten" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="reset_owner_theme_override">
            <input type="hidden" name="target_id" value="all">
            <input type="hidden" name="sig" value="<?= e(sign_action('reset_owner_theme_override', 'all')) ?>">
            <button type="submit" class="btn btn-primary btn-sm">Nonaktifkan Otoritas Pemilik → Kembali ke Otomatis Harian</button>
          </form>
          <?php endif; ?>
        </div>

        <form method="post" action="<?= e($adminPath) ?>?tab=konten" class="cms-form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="save_ui_card_settings">
          <input type="hidden" name="target_id" value="all">
          <input type="hidden" name="sig" value="<?= e(sign_action('save_ui_card_settings', 'all')) ?>">

          <fieldset style="border:0;padding:0;margin:0 0 14px;">
            <legend style="font-weight:700;font-size:.86rem;margin-bottom:10px;color:var(--ink);">Pilih Gaya Tampilan Kartu (<?= count($uiCardStyles) ?> Tema Artistik Modern)</legend>
            <div class="owner-style-grid">
              <?php $isAutoDaily = ($uiCardSettings['card_style'] ?? 'auto-daily') === 'auto-daily'; ?>
              <label class="owner-style-opt owner-style-auto<?= $isAutoDaily ? ' is-selected' : '' ?>">
                <input type="radio" name="card_style" value="auto-daily"<?= $isAutoDaily ? ' checked' : '' ?>>
                <span class="owner-style-preview prev-auto-daily" aria-hidden="true">
                  <span class="prev-img"></span>
                  <span class="prev-lines"><i></i><b></b></span>
                </span>
                <strong>Otomatis Ganti Tiap Hari (24 Tema)</strong>
                <small>Berputar otomatis tiap 00.00 WIB. Hari ini aktif: <b><?= e((string)$uiCardResolved['label']) ?></b> (<?= (int)$uiCardResolved['day_index'] ?>/<?= (int)$uiCardResolved['total'] ?>).</small>
              </label>
              <?php foreach ($uiCardStyles as $stKey => $stMeta):
                $isPicked = ($uiCardSettings['card_style'] ?? 'auto-daily') === $stKey;
              ?>
              <label class="owner-style-opt<?= $isPicked ? ' is-selected' : '' ?>">
                <input type="radio" name="card_style" value="<?= e($stKey) ?>"<?= $isPicked ? ' checked' : '' ?>>
                <span class="owner-style-preview prev-<?= e($stKey) ?>" aria-hidden="true">
                  <span class="prev-img"></span>
                  <span class="prev-lines"><i></i><b></b></span>
                </span>
                <strong><?= e($stMeta['label']) ?></strong>
                <small><?= e($stMeta['desc']) ?></small>
              </label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <div class="cms-form-grid">
            <div class="cms-field">
              <label for="live_gps_enabled">Fitur Wisata Sekitar Live GPS</label>
              <select id="live_gps_enabled" name="live_gps_enabled" class="input">
                <option value="1"<?= ($uiCardSettings['live_gps_enabled'] ?? '1') === '1' ? ' selected' : '' ?>>Aktif (Buka Modal Pilihan Paket)</option>
                <option value="0"<?= ($uiCardSettings['live_gps_enabled'] ?? '1') === '0' ? ' selected' : '' ?>>Nonaktif (Langsung ke Halaman Masuk)</option>
              </select>
              <small class="cms-hint">GPS hanya diminta saat pengunjung menekan tombol (opt-in eksplisit, tidak disimpan ke server).</small>
            </div>
            <div class="cms-field">
              <label for="live_gps_radius_km">Radius Pencarian Live GPS</label>
              <select id="live_gps_radius_km" name="live_gps_radius_km" class="input">
                <?php foreach (['5' => '5 km (Sekitar Dekat)', '10' => '10 km (Dalam Kota)', '15' => '15 km (Standar Rekomendasi)', '25' => '25 km (Jangkauan Luas)'] as $rk => $rl): ?>
                  <option value="<?= e($rk) ?>"<?= ($uiCardSettings['live_gps_radius_km'] ?? '15') === $rk ? ' selected' : '' ?>><?= e($rl) ?></option>
                <?php endforeach; ?>
              </select>
              <small class="cms-hint">Menggunakan OpenStreetMap Overpass API gratis (ODbL) + katalog destinasi VIST.</small>
            </div>
            <div class="cms-field">
              <label for="live_gps_title">Judul Kustom Wisata Sekitar (Opsional)</label>
              <input id="live_gps_title" name="live_gps_title" type="text" class="input" maxlength="120" value="<?= e((string)($uiCardSettings['live_gps_title'] ?? '')) ?>" placeholder="Kosongkan untuk judul bawaan natural">
            </div>
            <div class="cms-field">
              <label for="live_gps_sub">Subjudul Kustom (Opsional)</label>
              <input id="live_gps_sub" name="live_gps_sub" type="text" class="input" maxlength="220" value="<?= e((string)($uiCardSettings['live_gps_sub'] ?? '')) ?>" placeholder="Kosongkan untuk subjudul bawaan">
            </div>
          </div>

          <div class="cms-form-actions" style="margin-top:12px;">
            <button type="submit" class="btn btn-primary">Simpan Gaya Kartu &amp; GPS</button>
          </div>
        </form>
      </section>

      <?php $monetSettings = cms_get_monetization_settings($pdo); ?>
      <section class="panel" style="margin-bottom:18px;" aria-labelledby="monetizationSettingsHeading">
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <span class="pill pill-ok" style="margin-bottom:6px;">Monetisasi Langsung · Rp0 Modal</span>
            <h2 id="monetizationSettingsHeading" class="section-title" style="font-size:1.1rem;">Pengaturan Iklan Sorotan, Jasa Terima Beres &amp; WhatsApp Bisnis</h2>
            <p class="section-sub" style="margin:4px 0 0;">Isi nomor WhatsApp bisnis Anda di sini agar seluruh tombol pemesanan Iklan Sorotan, Jasa Terima Beres, dan Kerja Sama Sponsor di beranda langsung membuka chat WhatsApp Anda.</p>
          </div>
        </div>
        <form method="post" action="<?= e($adminPath) ?>?tab=konten" class="cms-form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="save_monetization_settings">
          <input type="hidden" name="target_id" value="all">
          <input type="hidden" name="sig" value="<?= e(sign_action('save_monetization_settings', 'all')) ?>">
          <div class="cms-form-grid">
            <div class="cms-field">
              <label for="sponsor_enabled">Aktifkan Modal Paket Iklan (Saat Klik Pasang Iklan)</label>
              <select id="sponsor_enabled" name="sponsor_enabled" class="input">
                <option value="1"<?= ($monetSettings['sponsor_enabled'] ?? '1') === '1' ? ' selected' : '' ?>>Aktif (Buka Modal Pilihan Paket)</option>
                <option value="0"<?= ($monetSettings['sponsor_enabled'] ?? '1') === '0' ? ' selected' : '' ?>>Nonaktif (Langsung ke Halaman Masuk)</option>
              </select>
            </div>
            <div class="cms-field">
              <label for="sponsor_whatsapp">Nomor WhatsApp Bisnis / Pemilik</label>
              <input id="sponsor_whatsapp" name="sponsor_whatsapp" type="tel" class="input" maxlength="20" value="<?= e((string)($monetSettings['sponsor_whatsapp'] ?? '')) ?>" placeholder="Contoh: 0812xxxxxxxx atau 62812xxxxxxxx">
              <small class="cms-hint">Otomatis diformat ke tautan wa.me. Jika dikosongkan, tombol akan diarahkan ke halaman daftar pemilik.</small>
            </div>
            <div class="cms-field" style="grid-column:1 / -1;">
              <label for="sponsor_payment_note">Catatan Metode Pembayaran (QRIS / Rekening)</label>
              <input id="sponsor_payment_note" name="sponsor_payment_note" type="text" class="input" maxlength="240" value="<?= e((string)($monetSettings['sponsor_payment_note'] ?? '')) ?>" placeholder="Pembayaran via QRIS atau transfer bank setelah slot dikonfirmasi melalui WhatsApp.">
            </div>
          </div>
          <div class="cms-form-actions" style="margin-top:12px;">
            <button type="submit" class="btn btn-primary">Simpan Pengaturan Monetisasi</button>
          </div>
        </form>
      </section>


      <section class="panel" style="margin-bottom:18px;" aria-labelledby="holidayThemeHeading">
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <span class="pill pill-accent" style="margin-bottom:6px;">Khusus Pemilik · Terpisah dari Tema Harian</span>
            <h2 id="holidayThemeHeading" class="section-title" style="font-size:1.1rem;">Tema Kartu Khusus Hari Libur &amp; Hari Raya Semua Agama</h2>
            <p class="section-sub" style="margin:4px 0 0;">Tema perayaan sopan dan elegan untuk seluruh agama resmi di Indonesia (Islam, Kristen, Katolik, Hindu, Buddha, Konghucu) serta Hari Libur Nasional. Tidak masuk rotasi otomatis harian, dan hanya aktif jika diaktifkan langsung oleh pemilik di sini.</p>
          </div>
        </div>
        <form method="post" action="<?= e($adminPath) ?>?tab=konten" class="cms-form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="save_holiday_card_theme">
          <input type="hidden" name="target_id" value="all">
          <input type="hidden" name="sig" value="<?= e(sign_action('save_holiday_card_theme', 'all')) ?>">

          <fieldset style="border:0;padding:0;margin:0 0 14px;">
            <legend style="font-weight:700;font-size:.86rem;margin-bottom:10px;color:var(--ink);">Pilih Tema Hari Libur / Hari Raya (<?= count($holidayCardThemes) - 1 ?> Tema Resmi)</legend>
            <div class="owner-style-grid">
              <?php foreach ($holidayCardThemes as $hKey => $hMeta):
                $hPicked = ($holidayCardState['key'] ?? 'none') === $hKey;
              ?>
              <label class="owner-style-opt<?= $hKey === 'none' ? ' owner-style-auto' : '' ?><?= $hPicked ? ' is-selected' : '' ?>">
                <input type="radio" name="holiday_card_theme" value="<?= e($hKey) ?>"<?= $hPicked ? ' checked' : '' ?>>
                <span class="owner-style-preview prev-hol-<?= e($hKey) ?>" aria-hidden="true">
                  <span class="prev-img"></span>
                  <span class="prev-lines"><i></i><b></b></span>
                </span>
                <strong><?= e($hMeta['label']) ?> <small style="font-weight:600;color:var(--accent);">· <?= e($hMeta['group']) ?></small></strong>
                <small><?= e($hMeta['desc']) ?></small>
              </label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <div class="cms-field" style="max-width:560px;">
            <label for="holiday_card_greeting">Ucapan Singkat Kustom di Kartu (Opsional)</label>
            <input id="holiday_card_greeting" name="holiday_card_greeting" type="text" class="input" maxlength="140" value="<?= e((string)($holidayCardState['custom_greeting'] ?? '')) ?>" placeholder="Kosongkan untuk ucapan sopan bawaan sesuai hari raya yang dipilih">
            <small class="cms-hint">Tampil sebagai pita ucapan halus di atas kartu destinasi selama tema hari raya aktif.</small>
          </div>

          <div class="cms-form-actions" style="margin-top:12px;">
            <button type="submit" class="btn btn-primary">Terapkan Tema Hari Raya</button>
          </div>
        </form>
      </section>

      <section class="panel" style="margin-bottom:18px;" aria-labelledby="cmsFormHeading">
        <div class="section-head" style="margin-bottom:12px;">
          <h2 id="cmsFormHeading" class="section-title" style="font-size:1.1rem;"><?= $editIdVal > 0 ? 'Ubah Konten #' . $editIdVal : 'Tambah Konten Baru' ?></h2>
          <?php if ($editIdVal > 0): ?>
            <a class="btn btn-sm" href="<?= e($adminPath) ?>?tab=konten">Batal Ubah</a>
          <?php endif; ?>
        </div>

        <form method="post" action="<?= e($adminPath) ?>?tab=konten<?= $editIdVal > 0 ? '&edit_cms=' . $editIdVal : '' ?>" enctype="multipart/form-data" class="cms-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="cms_save">
          <input type="hidden" name="cms_id" value="<?= $editIdVal ?>">

          <div class="cms-form-grid">
            <div class="cms-field">
              <label for="cms_section_type">Jenis Konten <span aria-hidden="true">*</span></label>
              <select id="cms_section_type" name="section_type" class="input" required aria-required="true" aria-describedby="cms_section_hint"<?= isset($cmsFormErrors['section_type']) ? ' aria-invalid="true"' : '' ?>>
                <?php $curSec = $cmsVal('section_type', 'destinasi'); ?>
                <?php foreach ($cmsSections as $sk => $sl): ?>
                  <option value="<?= e($sk) ?>"<?= $curSec === $sk ? ' selected' : '' ?>><?= e($sl) ?></option>
                <?php endforeach; ?>
              </select>
              <small id="cms_section_hint" class="cms-hint">Menentukan lokasi tampil konten di beranda atau halaman legal.</small>
              <?php if (isset($cmsFormErrors['section_type'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['section_type']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_tab_scope">Tampil di Tab</label>
              <select id="cms_tab_scope" name="tab_scope" class="input" aria-describedby="cms_scope_hint">
                <?php $curScope = $cmsVal('tab_scope', 'semua'); ?>
                <?php foreach ($cmsScopes as $tk => $tl): ?>
                  <option value="<?= e($tk) ?>"<?= $curScope === $tk ? ' selected' : '' ?>><?= e($tl) ?></option>
                <?php endforeach; ?>
              </select>
              <small id="cms_scope_hint" class="cms-hint">Menjaga konten tampil rapi sesuai tab kategori tanpa bocor ke tab lain.</small>
            </div>

            <div class="cms-field">
              <label for="cms_title">Judul Konten <span aria-hidden="true">*</span></label>
              <input id="cms_title" name="title" type="text" class="input" maxlength="180" required aria-required="true" value="<?= e($cmsVal('title')) ?>" placeholder="Contoh: Desa Wisata Penglipuran Bali" aria-describedby="cms_title_hint"<?= isset($cmsFormErrors['title']) ? ' aria-invalid="true"' : '' ?>>
              <small id="cms_title_hint" class="cms-hint">Minimal 3 karakter, maksimal 180 karakter.</small>
              <?php if (isset($cmsFormErrors['title'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['title']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_slug">Slug / Penanda URL</label>
              <input id="cms_slug" name="slug" type="text" class="input" maxlength="120" value="<?= e($cmsVal('slug')) ?>" placeholder="Otomatis dari judul (khusus legal: syarat-ketentuan / kebijakan-privasi / disclaimer)" aria-describedby="cms_slug_hint"<?= isset($cmsFormErrors['slug']) ? ' aria-invalid="true"' : '' ?>>
              <small id="cms_slug_hint" class="cms-hint">Khusus jenis Halaman Legal, isi: syarat-ketentuan, kebijakan-privasi, atau disclaimer.</small>
              <?php if (isset($cmsFormErrors['slug'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['slug']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_badge_text">Label Singkat</label>
              <input id="cms_badge_text" name="badge_text" type="text" class="input" maxlength="80" value="<?= e($cmsVal('badge_text')) ?>" placeholder="Contoh: Bali · Desa Budaya">
            </div>

            <div class="cms-field">
              <label for="cms_subtitle">Ringkasan / Subjudul</label>
              <input id="cms_subtitle" name="subtitle" type="text" class="input" maxlength="260" value="<?= e($cmsVal('subtitle')) ?>" placeholder="Deskripsi singkat 1–2 kalimat untuk kartu atau slide">
            </div>

            <div class="cms-field">
              <label for="cms_cta_label">Teks Tombol (Opsional)</label>
              <input id="cms_cta_label" name="cta_label" type="text" class="input" maxlength="80" value="<?= e($cmsVal('cta_label')) ?>" placeholder="Contoh: Jelajahi Sekarang">
            </div>

            <div class="cms-field">
              <label for="cms_cta_url">Tautan Tombol (Opsional)</label>
              <input id="cms_cta_url" name="cta_url" type="text" class="input" maxlength="255" value="<?= e($cmsVal('cta_url')) ?>" placeholder="Contoh: /lokasi/badung atau https://..." aria-describedby="cms_url_hint"<?= isset($cmsFormErrors['cta_url']) ? ' aria-invalid="true"' : '' ?>>
              <small id="cms_url_hint" class="cms-hint">Gunakan jalur internal (/...) atau URL https:// yang aman.</small>
              <?php if (isset($cmsFormErrors['cta_url'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['cta_url']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_image_file">Unggah Foto Baru (JPG/PNG/WebP, maks 4 MB)</label>
              <input id="cms_image_file" name="image_file" type="file" class="input" accept="image/jpeg,image/png,image/webp" aria-describedby="cms_img_hint"<?= isset($cmsFormErrors['image_file']) ? ' aria-invalid="true"' : '' ?>>
              <small id="cms_img_hint" class="cms-hint">Otomatis dioptimasi ke WebP dan dibersihkan metadata EXIF-nya.</small>
              <?php if (isset($cmsFormErrors['image_file'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['image_file']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_image_path">Atau Jalur Foto Bawaan</label>
              <input id="cms_image_path" name="image_path" type="text" class="input" maxlength="255" value="<?= e($cmsVal('image_path')) ?>" placeholder="/assets/hero-beach.webp" aria-describedby="cms_path_hint"<?= isset($cmsFormErrors['image_path']) ? ' aria-invalid="true"' : '' ?>>
              <small id="cms_path_hint" class="cms-hint">Boleh dikosongkan bila mengunggah foto baru di sebelah kiri.</small>
              <?php if (isset($cmsFormErrors['image_path'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['image_path']) ?></span><?php endif; ?>
            </div>

            <div class="cms-field">
              <label for="cms_image_alt">Teks Alternatif Foto (Aksesibilitas)</label>
              <input id="cms_image_alt" name="image_alt" type="text" class="input" maxlength="180" value="<?= e($cmsVal('image_alt')) ?>" placeholder="Deskripsi singkat isi foto untuk pembaca layar">
            </div>

            <div class="cms-field cms-field-inline">
              <div>
                <label for="cms_sort_order">Urutan Tampil</label>
                <input id="cms_sort_order" name="sort_order" type="number" min="0" max="9999" class="input" value="<?= e($cmsVal('sort_order', '10')) ?>">
              </div>
              <div>
                <label for="cms_status">Status Tayang</label>
                <?php $curStatus = $cmsVal('status', 'published'); ?>
                <select id="cms_status" name="status" class="input">
                  <option value="published"<?= $curStatus === 'published' ? ' selected' : '' ?>>Terbit (Publik)</option>
                  <option value="draft"<?= $curStatus === 'draft' ? ' selected' : '' ?>>Draf (Tersembunyi)</option>
                </select>
              </div>
            </div>
          </div>

          <?php if ($cmsVal('image_path') !== ''): ?>
            <div class="cms-preview-row">
              <img src="<?= e($cmsVal('image_path')) ?>" alt="<?= e($cmsVal('image_alt', $cmsVal('title'))) ?>" class="cms-thumb">
              <label class="cms-check-label" for="cms_remove_image">
                <input id="cms_remove_image" type="checkbox" name="remove_image" value="1">
                <span>Hapus foto saat ini</span>
              </label>
            </div>
          <?php endif; ?>

          <div class="cms-field" style="margin-top:12px;">
            <label for="cms_body">Isi Lengkap / Artikel / Dokumen Legal</label>
            <textarea id="cms_body" name="body" rows="6" class="input" aria-describedby="cms_body_hint"<?= isset($cmsFormErrors['body']) ? ' aria-invalid="true"' : '' ?> placeholder="Tulis paragraf biasa. Gunakan awalan ## untuk subjudul dan - untuk poin daftar."><?= e($cmsVal('body')) ?></textarea>
            <small id="cms_body_hint" class="cms-hint">Format aman: baris kosong untuk paragraf baru, awalan <code>## </code> untuk subjudul, dan <code>- </code> untuk daftar poin.</small>
            <?php if (isset($cmsFormErrors['body'])): ?><span class="cms-field-err" role="alert"><?= e($cmsFormErrors['body']) ?></span><?php endif; ?>
          </div>

          <div class="cms-form-actions">
            <button type="submit" class="btn btn-primary"><?= $editIdVal > 0 ? 'Simpan Perubahan' : 'Simpan & Terbitkan' ?></button>
            <?php if ($editIdVal > 0): ?>
              <a class="btn" href="<?= e($adminPath) ?>?tab=konten">Reset Formulir</a>
            <?php endif; ?>
          </div>
        </form>
      </section>

      <section class="panel" style="margin-bottom:18px;" aria-labelledby="cmsListHeading">
        <div class="section-head" style="margin-bottom:12px;">
          <h2 id="cmsListHeading" class="section-title" style="font-size:1.1rem;">Daftar Konten (<?= count($cmsItems) ?>)</h2>
        </div>

        <form method="get" action="<?= e($adminPath) ?>" role="search" aria-label="Filter daftar konten" class="cms-filter-bar">
          <input type="hidden" name="tab" value="konten">
          <div>
            <label class="sr-only" for="filter_cms_sec">Filter jenis konten</label>
            <select id="filter_cms_sec" name="cms_sec" class="input">
              <option value="">Semua Jenis</option>
              <?php foreach ($cmsSections as $sk => $sl): ?>
                <option value="<?= e($sk) ?>"<?= $cmsFilterSection === $sk ? ' selected' : '' ?>><?= e($sl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="sr-only" for="filter_cms_st">Filter status tayang</label>
            <select id="filter_cms_st" name="cms_st" class="input">
              <option value="">Semua Status</option>
              <option value="published"<?= $cmsFilterStatus === 'published' ? ' selected' : '' ?>>Terbit</option>
              <option value="draft"<?= $cmsFilterStatus === 'draft' ? ' selected' : '' ?>>Draf</option>
            </select>
          </div>
          <div>
            <label class="sr-only" for="filter_cms_q">Cari judul konten</label>
            <input id="filter_cms_q" name="cms_q" type="search" class="input" value="<?= e($cmsFilterQ) ?>" placeholder="Cari judul atau slug...">
          </div>
          <button type="submit" class="btn btn-sm">Filter</button>
          <?php if ($cmsFilterSection !== '' || $cmsFilterStatus !== '' || $cmsFilterQ !== ''): ?>
            <a class="btn btn-sm" href="<?= e($adminPath) ?>?tab=konten">Reset</a>
          <?php endif; ?>
        </form>

        <?php if (empty($cmsItems)): ?>
          <p class="section-sub" style="margin:12px 0 4px;">Belum ada konten kustom. Halaman situs saat ini otomatis menampilkan konten bawaan VIST hingga Anda menambahkan konten baru di atas.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <caption class="sr-only">Daftar konten situs VIST yang dapat dikelola</caption>
              <thead>
                <tr>
                  <th scope="col">Konten</th>
                  <th scope="col">Jenis &amp; Tab</th>
                  <th scope="col">Urutan</th>
                  <th scope="col">Status</th>
                  <th scope="col">Diperbarui</th>
                  <th scope="col">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($cmsItems as $ci): ?>
                  <?php
                    $ciId = (int)$ci['id'];
                    $ciTs = strtotime((string)$ci['updated_at']) ?: time();
                    $ciIso = date('c', $ciTs);
                  ?>
                  <tr>
                    <td>
                      <div class="cms-row-main">
                        <?php if (!empty($ci['image_path'])): ?>
                          <img src="<?= e((string)$ci['image_path']) ?>" alt="<?= e((string)($ci['image_alt'] ?: $ci['title'])) ?>" class="cms-thumb-sm" loading="lazy">
                        <?php endif; ?>
                        <div>
                          <strong><?= e((string)$ci['title']) ?></strong>
                          <div style="font-size:.82rem;color:var(--muted);">v<?= (int)$ci['version_no'] ?><?= !empty($ci['slug']) ? ' · ' . e((string)$ci['slug']) : '' ?></div>
                        </div>
                      </div>
                    </td>
                    <td>
                      <span class="fac-tag"><?= e($cmsSections[(string)$ci['section_type']] ?? (string)$ci['section_type']) ?></span>
                      <div style="font-size:.8rem;color:var(--muted);margin-top:4px;"><?= e($cmsScopes[(string)$ci['tab_scope']] ?? 'Semua Tab') ?></div>
                    </td>
                    <td><?= (int)$ci['sort_order'] ?></td>
                    <td>
                      <span class="pill <?= ($ci['status'] ?? '') === 'published' ? 'pill-ok' : 'pill-accent' ?>">
                        <?= ($ci['status'] ?? '') === 'published' ? 'Terbit' : 'Draf' ?>
                      </span>
                    </td>
                    <td><time datetime="<?= e($ciIso) ?>"><?= e(date('d/m/Y H:i', $ciTs)) ?></time></td>
                    <td>
                      <div class="cms-actions">
                        <a class="btn btn-sm" href="<?= e($adminPath) ?>?tab=konten&edit_cms=<?= $ciId ?>">Ubah</a>
                        <form method="post" action="<?= e($adminPath) ?>?tab=konten" style="margin:0;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="act" value="cms_toggle_status">
                          <input type="hidden" name="target_id" value="<?= $ciId ?>">
                          <input type="hidden" name="sig" value="<?= e(sign_action('cms_toggle_status', (string)$ciId)) ?>">
                          <button type="submit" class="btn btn-sm"><?= ($ci['status'] ?? '') === 'published' ? 'Jadikan Draf' : 'Terbitkan' ?></button>
                        </form>
                        <form method="post" action="<?= e($adminPath) ?>?tab=konten" style="margin:0;" data-confirm="Hapus konten ini secara permanen?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="act" value="cms_delete">
                          <input type="hidden" name="target_id" value="<?= $ciId ?>">
                          <input type="hidden" name="sig" value="<?= e(sign_action('cms_delete', (string)$ciId)) ?>">
                          <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel" aria-labelledby="cmsAuditHeading">
        <h2 id="cmsAuditHeading" class="section-title" style="font-size:1.05rem;margin-bottom:10px;">Riwayat Perubahan Konten (Audit Trail)</h2>
        <?php if (empty($cmsAuditLogs)): ?>
          <p class="section-sub">Belum ada catatan perubahan konten.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table">
              <caption class="sr-only">Catatan riwayat perubahan konten CMS</caption>
              <thead>
                <tr>
                  <th scope="col">Waktu</th>
                  <th scope="col">Aksi</th>
                  <th scope="col">Jenis</th>
                  <th scope="col">Judul</th>
                  <th scope="col">Versi</th>
                  <th scope="col">IP</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($cmsAuditLogs as $al): ?>
                  <?php $alTs = strtotime((string)$al['created_at']) ?: time(); ?>
                  <tr>
                    <td><time datetime="<?= e(date('c', $alTs)) ?>"><?= e(date('d/m/Y H:i', $alTs)) ?></time></td>
                    <td><span class="fac-tag"><?= e(strtoupper((string)$al['action_type'])) ?></span></td>
                    <td><?= e((string)$al['section_type']) ?></td>
                    <td><?= e((string)$al['item_title']) ?></td>
                    <td>v<?= (int)$al['version_no'] ?></td>
                    <td><?= e((string)$al['ip_address']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($tab === 'analitik'): ?>
      <?php
        $siteHost = (string)(parse_url(seo_base_url(), PHP_URL_HOST) ?? 'vist.my.id');
        $gaDays = $ga['daily_14d'];
        $maxGaPv = max(1, ...array_map(static fn($d) => (int)$d['pv'], $gaDays ?: [['pv' => 1]]));
        $gaPvPts = [];
        $gaUvPts = [];
        $gaDots = [];
        $gaStep = count($gaDays) > 1 ? (340 / (count($gaDays) - 1)) : 340;
        foreach ($gaDays as $gi => $gd) {
            $gx = round(30 + ($gi * $gaStep), 1);
            $gyPv = round(118 - (((int)$gd['pv'] / $maxGaPv) * 88), 1);
            $gyUv = round(118 - (((int)$gd['uv'] / $maxGaPv) * 88), 1);
            $gaPvPts[] = $gx . ',' . $gyPv;
            $gaUvPts[] = $gx . ',' . $gyUv;
            $gaDots[] = ['x' => $gx, 'y' => $gyPv, 'pv' => (int)$gd['pv'], 'uv' => (int)$gd['uv'], 'lbl' => $gd['label']];
        }
        $gaPvLine = implode(' ', $gaPvPts);
        $gaPvPoly = '30,118 ' . $gaPvLine . ' 370,118';
        $gaUvLine = implode(' ', $gaUvPts);
        $srcTotal = max(1, array_sum($ga['sources']));
        $devTotal = max(1, array_sum($ga['devices']));
        $hasGsc = trim((string)($cfg['google_site_verification'] ?? '')) !== '';
      ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Statistik Pengunjung, Popularitas & Destinasi</h1>
          <p class="section-sub">Pantauan jumlah pengunjung, asal kunjungan, popularitas halaman, serta kehadiran situs di mesin pencari.</p>
        </div>
      </div>

      <div class="adm-kpi-grid" style="margin-bottom:20px;">
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Pengunjung Aktif (5 mnt)</span><span class="adm-status-dot"></span></div>
          <div class="adm-kpi-val" style="color:var(--ok);"><?= number_format((int)$ga['online_now'], 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Hari ini: <?= number_format((int)$ga['today_uv'], 0, ',', '.') ?> user · <?= number_format((int)($ga['today_sessions'] ?? 0), 0, ',', '.') ?> sesi · <?= number_format((int)$ga['today_pv'], 0, ',', '.') ?> views</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Pengunjung Unik &amp; Sesi (30h)</span></div>
          <div class="adm-kpi-val"><?= number_format((int)$ga['uv_30d'], 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Sesi (30 mnt): <strong><?= number_format((int)($ga['sessions_30d'] ?? 0), 0, ',', '.') ?></strong> · Tayangan: <strong><?= number_format((int)$ga['pv_30d'], 0, ',', '.') ?></strong></div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Interaksi &amp; Skor Situs</span></div>
          <div class="adm-kpi-val" style="color:var(--accent);"><?= (int)($ga['engagement_rate'] ?? 0) ?>% <small style="font-size:.82rem;color:var(--muted);font-weight:600;">· <?= number_format((float)($ga['pages_per_session'] ?? 0), 1, ',', '.') ?> hal/sesi</small></div>
          <div class="adm-kpi-sub">Skor Popularitas: <strong><?= (int)$ga['popularity_score'] ?>/100</strong> · Data Kunjungan Nyata</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Indeks Mesin Pencari (30h)</span></div>
          <div class="adm-kpi-val" style="color:var(--gold);"><?= number_format((int)$ga['crawler_30d'], 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Kunjungan mesin pencari otomatis</div>
        </div>
      </div>

      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
            <h2 class="section-title" style="font-size:1.1rem;">Tren Pengunjung 14 Hari</h2>
            <span class="pill pill-ok">Tayangan vs Pengunjung</span>
          </div>
          <svg class="adm-svg-chart" viewBox="0 0 400 155" role="img" aria-label="Grafik pengunjung 14 hari">
            <defs>
              <linearGradient id="vistGaArea" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#0D9488" stop-opacity="0.28"/>
                <stop offset="100%" stop-color="#0D9488" stop-opacity="0.01"/>
              </linearGradient>
            </defs>
            <line x1="30" y1="30" x2="370" y2="30" stroke="var(--line)" stroke-dasharray="3 3"/>
            <line x1="30" y1="74" x2="370" y2="74" stroke="var(--line)" stroke-dasharray="3 3"/>
            <line x1="30" y1="118" x2="370" y2="118" stroke="var(--line)"/>
            <polygon points="<?= e($gaPvPoly) ?>" fill="url(#vistGaArea)"/>
            <polyline points="<?= e($gaPvLine) ?>" fill="none" stroke="#0D9488" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
            <polyline points="<?= e($gaUvLine) ?>" fill="none" stroke="#0284C7" stroke-width="2.2" stroke-dasharray="4 3" stroke-linecap="round" stroke-linejoin="round"/>
            <?php foreach ($gaDots as $idxDot => $gd): ?>
              <circle cx="<?= $gd['x'] ?>" cy="<?= $gd['y'] ?>" r="3" fill="var(--surface)" stroke="#0D9488" stroke-width="2"/>
              <?php if ($idxDot % 3 === 0 || $idxDot === count($gaDots) - 1): ?>
                <text x="<?= $gd['x'] ?>" y="140" text-anchor="middle" fill="var(--muted)" font-size="9.5" font-weight="600"><?= e($gd['lbl']) ?></text>
              <?php endif; ?>
            <?php endforeach; ?>
          </svg>
          <div style="display:flex;gap:14px;flex-wrap:wrap;margin-top:8px;font-size:.76rem;color:var(--muted);font-weight:600;">
            <span><span class="adm-dot" style="background:#0D9488;display:inline-block;margin-right:5px;"></span>Tayangan Halaman</span>
            <span><span class="adm-dot" style="background:#0284C7;display:inline-block;margin-right:5px;"></span>Pengunjung Unik</span>
          </div>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:14px;">Asal Kunjungan & Perangkat (30 Hari)</h2>
          <?php
            $srcLabels = ['organic' => 'Pencarian Google & Bing', 'direct' => 'Kunjungan Langsung', 'social' => 'Media Sosial & WA', 'referral' => 'Tautan Situs Lain'];
            foreach ($srcLabels as $sk => $sl):
              $sv = (int)($ga['sources'][$sk] ?? 0);
              $sp = array_sum($ga['sources']) > 0 ? (int)round(($sv / $srcTotal) * 100) : 0;
          ?>
            <div class="adm-bar-row">
              <div class="adm-bar-meta">
                <span><?= e($sl) ?></span>
                <span><strong><?= number_format($sv, 0, ',', '.') ?></strong> (<?= $sp ?>%)</span>
              </div>
              <div class="adm-bar-track"><div class="adm-bar-fill <?= $sk === 'organic' ? 'adm-bar-fill-ok' : '' ?>" style="width:<?= $sp ?>%;"></div></div>
            </div>
          <?php endforeach; ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid var(--line);">
            <?php foreach (['mobile' => 'Ponsel', 'desktop' => 'Desktop', 'tablet' => 'Tablet'] as $dk => $dl):
              $dv = (int)($ga['devices'][$dk] ?? 0);
              $dp = array_sum($ga['devices']) > 0 ? (int)round(($dv / $devTotal) * 100) : 0;
            ?>
              <span class="fac-tag"><?= e($dl) ?>: <strong><?= $dp ?>%</strong> (<?= $dv ?>)</span>
            <?php endforeach; ?>
          </div>
        </section>
      </div>

      <section class="panel" style="margin-bottom:20px;">
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <h2 class="section-title" style="font-size:1.1rem;">Kehadiran Situs di Mesin Pencari</h2>
            <p class="section-sub">Pantau halaman yang sudah muncul di pencarian Google & Bing serta kecepatan muat situs Anda.</p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn btn-sm" href="https://www.google.com/search?q=site%3A<?= rawurlencode($siteHost) ?>" target="_blank" rel="noopener noreferrer">Cek Indeks Google</a>
            <a class="btn btn-sm" href="https://www.bing.com/search?q=site%3A<?= rawurlencode($siteHost) ?>" target="_blank" rel="noopener noreferrer">Cek Indeks Bing</a>
            <a class="btn btn-sm" href="https://search.google.com/search-console?resource_id=https%3A%2F%2F<?= rawurlencode($siteHost) ?>%2F" target="_blank" rel="noopener noreferrer">Google Search Console</a>
            <a class="btn btn-sm" href="https://pagespeed.web.dev/analysis?url=https%3A%2F%2F<?= rawurlencode($siteHost) ?>" target="_blank" rel="noopener noreferrer">PageSpeed Skor</a>
          </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
          <span class="pill <?= $hasGsc ? 'pill-ok' : '' ?>">Verifikasi Google: <?= $hasGsc ? 'Terverifikasi' : 'Belum terhubung' ?></span>
          <span class="pill pill-ok">Analitik Internal Mandiri Aktif (0 Pelacak Eksternal)</span>
          <span class="pill pill-ok">Indeks Pencarian: Aktif</span>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Mesin Pencari</th><th>Total Kunjungan (30 Hari)</th><th>Terakhir Tercatat</th><th>Status</th></tr></thead>
            <tbody>
              <?php if (empty($ga['crawlers'])): ?>
                <tr><td colspan="4" class="section-sub">Belum ada kunjungan mesin pencari tercatat. Klik tombol Perbarui Indeks di kanan atas untuk mengundang pembaruan.</td></tr>
              <?php else: foreach ($ga['crawlers'] as $cr): ?>
                <tr>
                  <td><strong><?= e((string)$cr['bot_name']) ?></strong></td>
                  <td><?= number_format((int)$cr['hits'], 0, ',', '.') ?>×</td>
                  <td><?= e(format_date_indo((string)$cr['last_seen'])) ?></td>
                  <td><span class="pill pill-ok">Terpantau</span></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Halaman Terpopuler (30 Hari)</h2>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Halaman</th><th>Tayangan</th><th>Pengunjung Unik</th></tr></thead>
              <tbody>
                <?php if (empty($ga['top_pages'])): ?>
                  <tr><td colspan="3" class="section-sub">Belum ada data kunjungan halaman.</td></tr>
                <?php else: foreach ($ga['top_pages'] as $tp): ?>
                  <tr>
                    <td><a href="<?= e((string)$tp['page_path']) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--accent);font-weight:600;"><?= e((string)$tp['page_path']) ?></a></td>
                    <td><strong><?= number_format((int)$tp['pv'], 0, ',', '.') ?></strong></td>
                    <td><?= number_format((int)$tp['uv'], 0, ',', '.') ?></td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Asal Kunjungan Teratas</h2>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Domain Asal</th><th>Kanal</th><th>Kunjungan</th></tr></thead>
              <tbody>
                <?php if (empty($ga['top_referrers'])): ?>
                  <tr><td colspan="3" class="section-sub">Belum ada rujukan eksternal tercatat.</td></tr>
                <?php else: foreach ($ga['top_referrers'] as $rf): ?>
                  <tr>
                    <td><strong><?= e((string)$rf['referrer_domain']) ?></strong></td>
                    <td><span class="fac-tag"><?= e(ucfirst((string)$rf['traffic_source'])) ?></span></td>
                    <td><?= number_format((int)$rf['hits'], 0, ',', '.') ?>×</td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:14px;">Top 6 Kota Berdasarkan Tayangan</h2>
          <?php if (empty($cityStats)): ?>
            <p class="section-sub">Belum ada data kota.</p>
          <?php else:
            $maxCityV = max(1, ...array_map(static fn($c) => max(1, (int)$c['views']), $cityStats));
            foreach ($cityStats as $ct):
              $w = (int)round((max(1, (int)$ct['views']) / $maxCityV) * 100);
          ?>
            <div class="adm-bar-row">
              <div class="adm-bar-meta">
                <span><?= e($ct['city']) ?>, <?= e($ct['province']) ?></span>
                <span><?= (int)$ct['views'] ?> views · <?= (int)$ct['wa'] ?> WA</span>
              </div>
              <div class="adm-bar-track"><div class="adm-bar-fill adm-bar-fill-ok" style="width:<?= $w ?>%;"></div></div>
            </div>
          <?php endforeach; endif; ?>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Tambah Destinasi Baru</h2>
          <form method="post" action="<?= e($adminPath) ?>?tab=analitik" style="display:flex;flex-direction:column;gap:10px;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="add_location">
            <input class="input" type="text" name="province" required placeholder="Provinsi (contoh: NTT)">
            <input class="input" type="text" name="city" required placeholder="Kota / Kabupaten (contoh: Labuan Bajo)">
            <input class="input" type="text" name="landmark" required placeholder="Patokan Wisata (contoh: Dekat Pelabuhan Komodo)">
            <button class="btn btn-primary btn-sm" type="submit">Simpan Destinasi</button>
          </form>
        </section>
      </div>

      <?php $telSummary = get_device_telemetry_summary($pdo, 30); ?>
      <section class="panel" style="margin-bottom:18px;">
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <h2 class="section-title" style="font-size:1.12rem;">Statistik Perangkat Pengunjung (30 Hari)</h2>
            <p class="section-sub">Mencatat ringkasan perangkat secara anonim tanpa data pribadi untuk membantu mengoptimalkan kecepatan dan tampilan situs.</p>
          </div>
          <span class="pill" style="background:rgba(16,185,129,.14);color:#047857;font-weight:700;">Perlindungan Data Aktif</span>
        </div>

        <div class="kpi-grid" style="margin-bottom:16px;">
          <div class="kpi-card">
            <div class="kpi-label">Sesi Perangkat Anonim</div>
            <div class="kpi-val"><?= number_format((int)$telSummary['total']) ?></div>
            <div class="kpi-sub">Tercatat otomatis 30 hari</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-label">Perangkat Terbanyak</div>
            <div class="kpi-val" style="font-size:1.05rem;"><?= e((string)$telSummary['top_device']) ?></div>
            <div class="kpi-sub">Jenis perangkat &amp; OS utama</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-label">Rata-Rata Prosesor &amp; RAM</div>
            <div class="kpi-val" style="font-size:1.15rem;"><?= $telSummary['avg_cores'] > 0 ? e((string)$telSummary['avg_cores'] . ' Core') : '-' ?> · <?= $telSummary['avg_ram'] > 0 ? e((string)$telSummary['avg_ram'] . ' GB') : '-' ?></div>
            <div class="kpi-sub">Profil performa perangkat pengunjung</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-label">Status Privasi</div>
            <div class="kpi-val" style="font-size:1.05rem;color:#047857;">Privasi Terjaga</div>
            <div class="kpi-sub">Anonim · Tanpa Data Pribadi · Hapus Mandiri</div>
          </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:14px;">
          <div style="border:1px solid var(--line);border-radius:12px;padding:12px;">
            <h3 style="font-size:.95rem;margin:0 0 8px;">Jenis Perangkat &amp; Sistem Operasi</h3>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Perangkat</th><th>Sistem Operasi</th><th>Sesi</th></tr></thead>
                <tbody>
                  <?php if (empty($telSummary['by_device_os'])): ?>
                    <tr><td colspan="3" class="meta-text">Menunggu kunjungan baru setelah pembaruan aktif.</td></tr>
                  <?php else: foreach ($telSummary['by_device_os'] as $r): ?>
                    <tr><td><?= e((string)$r['device_type']) ?></td><td><?= e((string)$r['os_name']) ?></td><td><strong><?= number_format((int)$r['cnt']) ?></strong></td></tr>
                  <?php endforeach; endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div style="border:1px solid var(--line);border-radius:12px;padding:12px;">
            <h3 style="font-size:.95rem;margin:0 0 8px;">Arsitektur Prosesor, Core, RAM &amp; Chip</h3>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Arsitektur / Chip</th><th>Core · RAM</th><th>Sesi</th></tr></thead>
                <tbody>
                  <?php if (empty($telSummary['by_cpu_gpu'])): ?>
                    <tr><td colspan="3" class="meta-text">Menunggu kunjungan baru setelah pembaruan aktif.</td></tr>
                  <?php else: foreach ($telSummary['by_cpu_gpu'] as $r): ?>
                    <tr>
                      <td><strong><?= e((string)$r['cpu_arch']) ?></strong><div class="meta-text" style="font-size:.78rem;"><?= e((string)$r['gpu_hint']) ?></div></td>
                      <td><?= (int)$r['cpu_cores'] > 0 ? ((int)$r['cpu_cores'] . 'C') : '-' ?> · <?= (int)$r['ram_gb'] > 0 ? ((int)$r['ram_gb'] . 'GB') : '-' ?></td>
                      <td><strong><?= number_format((int)$r['cnt']) ?></strong></td>
                    </tr>
                  <?php endforeach; endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div style="border:1px solid var(--line);border-radius:12px;padding:12px;">
            <h3 style="font-size:.95rem;margin:0 0 8px;">Browser &amp; Negara Akses</h3>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Browser</th><th>Negara</th><th>Sesi</th></tr></thead>
                <tbody>
                  <?php if (empty($telSummary['by_browser_country'])): ?>
                    <tr><td colspan="3" class="meta-text">Menunggu kunjungan baru setelah pembaruan aktif.</td></tr>
                  <?php else: foreach ($telSummary['by_browser_country'] as $r): ?>
                    <tr><td><?= e((string)$r['browser_name']) ?></td><td><?= e((string)$r['country_label']) ?></td><td><strong><?= number_format((int)$r['cnt']) ?></strong></td></tr>
                  <?php endforeach; endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <section class="panel">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Daftar Destinasi Terdaftar (<?= count($allLocations) ?>)</h2>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Provinsi</th><th>Kota</th><th>Patokan</th><th>Halaman Destinasi</th></tr></thead>
            <tbody>
              <?php foreach ($allLocations as $loc): ?>
              <tr>
                <td><?= e($loc['province']) ?></td>
                <td><strong><?= e($loc['city']) ?></strong></td>
                <td><?= e($loc['landmark']) ?></td>
                <td><a href="/lokasi/<?= e($loc['city_slug']) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--accent);">/lokasi/<?= e($loc['city_slug']) ?></a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php elseif ($tab === 'pantau-artikel'): ?>
      <?php
        ec_require_platform_owner();
        $ecDays = in_array((int)($_GET['ec_days'] ?? 30), [7, 30, 90, 180], true) ? (int)($_GET['ec_days'] ?? 30) : 30;
        $ecSummary = ec_admin_analytics_summary($pdo, ['days' => $ecDays]);
      ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <span class="pill pill-ok" style="margin-bottom:6px;">Khusus Owner · 2FA Terverifikasi</span>
          <h1 class="section-title">Dashboard Pantau Artikel &amp; Editorial Commerce</h1>
          <p class="section-sub">Akses eksklusif pemilik platform VIST untuk memantau performa baca ala Medium, klik afiliasi, CTR, RPM, serta rekonsiliasi komisi estimasi vs terkonfirmasi.</p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <?php foreach ([7, 30, 90] as $dOpt): ?>
            <a class="btn btn-sm <?= $ecDays === $dOpt ? 'btn-primary' : '' ?>" href="<?= e($adminPath) ?>?tab=pantau-artikel&amp;ec_days=<?= $dOpt ?>"><?= $dOpt ?> Hari</a>
          <?php endforeach; ?>
          <form method="post" action="<?= e($adminPath) ?>?tab=pantau-artikel&amp;ec_days=<?= $ecDays ?>" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_generate_editorial_article">
            <button type="submit" class="btn btn-sm btn-primary">Uji Generate 1 Artikel (Gemini 4)</button>
          </form>
        </div>
      </div>

      <section class="panel" style="margin-bottom:20px;">
        <div class="grid-4" style="margin-bottom:12px;">
          <div class="card" style="padding:14px;"><div class="stat-label">Total Views / Unik</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['total_views'], 0, ',', '.') ?> / <?= number_format((int)$ecSummary['unique_visitors'], 0, ',', '.') ?></div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">Reads &amp; Rasio Baca</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['total_reads'], 0, ',', '.') ?> (<?= e((string)$ecSummary['read_ratio_pct']) ?>%)</div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">Rata-Rata Baca &amp; Scroll</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= (int)$ecSummary['avg_read_seconds'] ?> dtk · <?= (int)$ecSummary['avg_scroll_pct'] ?>%</div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">Pembaca Kembali</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['returning_visitors'], 0, ',', '.') ?></div></div>
        </div>
        <div class="grid-4">
          <div class="card" style="padding:14px;"><div class="stat-label">Komisi Terkonfirmasi (Aktual)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;">Rp <?= number_format((int)$ecSummary['confirmed_commission_idr'], 0, ',', '.') ?></div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">Estimasi Komisi (Menunggu)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;">Rp <?= number_format((int)$ecSummary['estimated_commission_idr'], 0, ',', '.') ?></div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">Klik Affiliate / CTR / CR</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['total_clicks'], 0, ',', '.') ?> · <?= e((string)$ecSummary['ctr_pct']) ?>% · <?= e((string)$ecSummary['conversion_rate_pct']) ?>%</div></div>
          <div class="card" style="padding:14px;"><div class="stat-label">RPM (Komisi / 1.000 Views)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;">Rp <?= number_format((int)$ecSummary['rpm_idr'], 0, ',', '.') ?></div></div>
        </div>
      </section>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:10px;">Performa Per Artikel &amp; Sinyal Optimasi</h2>
        <?php if (empty($ecSummary['top_articles'])): ?>
          <p class="section-sub">Belum ada data telemetri baca artikel dalam <?= $ecDays ?> hari terakhir. Data akan masuk otomatis saat pembaca non-bot membuka artikel VIST.</p>
        <?php else: ?>
          <div class="vist-ec-table-scroll">
            <table class="vist-ec-compare-table">
              <thead><tr><th>Artikel</th><th>Views</th><th>Reads</th><th>Rasio Baca</th><th>Rata Baca</th><th>Scroll</th><th>Klik</th><th>CTR</th><th>Sinyal</th></tr></thead>
              <tbody>
                <?php foreach ($ecSummary['top_articles'] as $ra):
                  $v = max(1, (int)$ra['views']);
                  $rRatio = round(((int)$ra['reads_cnt'] / $v) * 100, 1);
                  $ctr = round(((int)$ra['clicks'] / $v) * 100, 2);
                  $sigLbl = ($v >= 100 && $ctr < 1.0) ? 'High Traffic / Low CTR' : ($rRatio >= 45 ? 'Engagement Kuat' : 'Pantau');
                ?>
                <tr>
                  <td><a href="/artikel/<?= e((string)$ra['article_slug']) ?>" target="_blank" rel="noopener"><?= e((string)$ra['article_slug']) ?></a></td>
                  <td><?= number_format((int)$ra['views'], 0, ',', '.') ?></td>
                  <td><?= number_format((int)$ra['reads_cnt'], 0, ',', '.') ?></td>
                  <td><?= e((string)$rRatio) ?>%</td>
                  <td><?= (int)$ra['avg_sec'] ?> dtk</td>
                  <td><?= (int)$ra['avg_scroll'] ?>%</td>
                  <td><?= number_format((int)$ra['clicks'], 0, ',', '.') ?></td>
                  <td><?= e((string)$ctr) ?>%</td>
                  <td><span class="pill"><?= e($sigLbl) ?></span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:10px;">Rekonsiliasi Komisi Merchant (Khusus Owner)</h2>
        <form method="post" action="<?= e($adminPath) ?>?tab=pantau-artikel&amp;ec_days=<?= $ecDays ?>" style="display:grid;gap:10px;">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="add_affiliate_conversion">
          <div class="grid-3">
            <input class="input" type="text" name="merchant_name" required placeholder="Nama Merchant (mis. Agoda, Tiket.com)">
            <input class="input" type="text" name="category" value="travel" placeholder="Kategori (travel, hotel, oleh-oleh)">
            <input class="input" type="text" name="article_slug" placeholder="Slug Artikel Sumber (opsional)">
          </div>
          <div class="grid-4">
            <input class="input" type="number" min="0" name="order_value_idr" placeholder="Nilai Transaksi (Rp)">
            <input class="input" type="number" min="0" name="estimated_commission_idr" placeholder="Estimasi Komisi (Rp)">
            <input class="input" type="number" min="0" name="confirmed_commission_idr" placeholder="Komisi Terkonfirmasi (Rp)">
            <select class="select" name="status">
              <option value="pending">Menunggu (Estimasi)</option>
              <option value="confirmed">Confirmed (Terkonfirmasi)</option>
              <option value="reversed">Reversed (Dibatalkan)</option>
            </select>
          </div>
          <div class="grid-3">
            <input class="input" type="text" name="country_code" value="ID" maxlength="2" placeholder="Kode Negara (ID/US/SG)">
            <input class="input" type="text" name="merchant_ref" placeholder="ID Referensi Laporan Merchant">
            <input class="input" type="date" name="event_date" value="<?= e(gmdate('Y-m-d')) ?>">
          </div>
          <div><button type="submit" class="btn btn-primary btn-sm">Simpan Rekonsiliasi Komisi</button></div>
        </form>
      </section>

    <?php elseif ($tab === 'partner'): ?>
      <?php $hasGeminiKey = trim((string)($cfg['gemini_api_key'] ?? '')) !== ''; ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Partner Perjalanan & Asisten Penulisan</h1>
          <p class="section-sub">Kelola kartu partner perjalanan seperti Blibli Tiket. Asisten Gemini AI khusus pemilik membantu menyusun teks yang selaras dengan tema situs secara otomatis.</p>
        </div>
        <span class="pill <?= $hasGeminiKey ? 'pill-ok' : '' ?>">Gemini AI: <?= $hasGeminiKey ? 'Aktif' : 'Draft Otomatis Aktif' ?></span>
      </div>

      <?php
        $ecDays = in_array((int)($_GET['ec_days'] ?? 30), [7, 30, 90, 180], true) ? (int)($_GET['ec_days'] ?? 30) : 30;
        $ecSummary = ec_is_platform_owner($adminUser ?? null) ? ec_admin_analytics_summary($pdo, ['days' => $ecDays]) : ['confirmed_commission_idr'=>0,'estimated_commission_idr'=>0,'total_views'=>0,'total_reads'=>0,'read_ratio_pct'=>0,'total_clicks'=>0,'ctr_pct'=>0,'rpm_idr'=>0];
      ?>
      <section class="panel" style="margin-bottom:20px;">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;">
          <div>
            <h2 class="section-title" style="font-size:1.1rem;margin:0;">Analitik Editorial Commerce &amp; Rekonsiliasi Komisi</h2>
            <p class="section-sub" style="margin:4px 0 0;">Memisahkan angka estimasi (pending) dan komisi terkonfirmasi (aktual) dengan filter bot otomatis.</p>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php foreach ([7, 30, 90] as $dOpt): ?>
              <a class="btn btn-sm <?= $ecDays === $dOpt ? 'btn-primary' : '' ?>" href="<?= e($adminPath) ?>?tab=partner&amp;ec_days=<?= $dOpt ?>"><?= $dOpt ?> Hari</a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="grid-4" style="margin-bottom:14px;">
          <div class="card" style="padding:12px;"><div class="stat-label">Komisi Terkonfirmasi (Aktual)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;">Rp <?= number_format((int)$ecSummary['confirmed_commission_idr'], 0, ',', '.') ?></div></div>
          <div class="card" style="padding:12px;"><div class="stat-label">Estimasi Komisi (Menunggu)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;">Rp <?= number_format((int)$ecSummary['estimated_commission_idr'], 0, ',', '.') ?></div></div>
          <div class="card" style="padding:12px;"><div class="stat-label">Views / Reads (Rasio Baca)</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['total_views'], 0, ',', '.') ?> / <?= number_format((int)$ecSummary['total_reads'], 0, ',', '.') ?> (<?= e((string)$ecSummary['read_ratio_pct']) ?>%)</div></div>
          <div class="card" style="padding:12px;"><div class="stat-label">Klik Affiliate / CTR / RPM</div><div class="stat-val" style="font-variant-numeric:tabular-nums;"><?= number_format((int)$ecSummary['total_clicks'], 0, ',', '.') ?> · <?= e((string)$ecSummary['ctr_pct']) ?>% · Rp <?= number_format((int)$ecSummary['rpm_idr'], 0, ',', '.') ?></div></div>
        </div>
        <details class="vist-disclosure" style="margin-top:8px;">
          <summary>Catat atau Rekonsiliasi Laporan Komisi Merchant</summary>
          <form method="post" action="<?= e($adminPath) ?>?tab=partner&amp;ec_days=<?= $ecDays ?>" style="display:grid;gap:10px;margin-top:12px;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="add_affiliate_conversion">
            <div class="grid-3">
              <input class="input" type="text" name="merchant_name" required placeholder="Nama Merchant (mis. Agoda, Tiket.com)">
              <input class="input" type="text" name="category" value="travel" placeholder="Kategori (travel, hotel, oleh-oleh)">
              <input class="input" type="text" name="article_slug" placeholder="Slug Artikel Sumber (opsional)">
            </div>
            <div class="grid-4">
              <input class="input" type="number" min="0" name="order_value_idr" placeholder="Nilai Transaksi (Rp)">
              <input class="input" type="number" min="0" name="estimated_commission_idr" placeholder="Estimasi Komisi (Rp)">
              <input class="input" type="number" min="0" name="confirmed_commission_idr" placeholder="Komisi Terkonfirmasi (Rp)">
              <select class="select" name="status">
                <option value="pending">Menunggu (Estimasi)</option>
                <option value="confirmed">Confirmed (Terkonfirmasi)</option>
                <option value="reversed">Reversed (Dibatalkan)</option>
              </select>
            </div>
            <div class="grid-3">
              <input class="input" type="text" name="country_code" value="ID" maxlength="2" placeholder="Kode Negara (ID/US/SG)">
              <input class="input" type="text" name="merchant_ref" placeholder="ID Referensi Laporan Merchant">
              <input class="input" type="date" name="event_date" value="<?= e(gmdate('Y-m-d')) ?>">
            </div>
            <div><button type="submit" class="btn btn-primary btn-sm">Simpan Rekonsiliasi Komisi</button></div>
          </form>
        </details>
      </section>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Tambah Kartu Partner + Teks Otomatis Gemini AI</h2>
        <form id="affAdminForm" method="post" enctype="multipart/form-data" action="<?= e($adminPath) ?>?tab=partner" style="display:flex;flex-direction:column;gap:12px;">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="add_affiliate">
          <div class="grid-2">
            <div>
              <label class="stat-label" for="affPartner">Nama Partner</label>
              <input class="input" id="affPartner" type="text" name="partner_name" value="" placeholder="Otomatis dari link (Tokopedia, Shopee, Blibli, Traveloka, TikTok Shop, dll.)">
            </div>
            <div>
              <label class="stat-label" for="affCat">Kategori Partner</label>
              <select class="select" id="affCat" name="category">
                <option value="auto" selected>Otomatis Deteksi dari Link &amp; Produk</option>
                <option value="bus">Tiket Bus &amp; Travel</option>
                <option value="oleh-oleh">Makanan &amp; Oleh-Oleh Khas</option>
                <option value="kerajinan">Batik, Kebaya &amp; Kerajinan Daerah</option>
                <option value="keperluan-hunian">Perlengkapan Kos &amp; Apartemen</option>
                <option value="kuliner">Kuliner &amp; Voucher Resto</option>
                <option value="belanja">Belanja &amp; Perlengkapan Wisata</option>
                <option value="pesawat">Tiket Pesawat</option>
                <option value="kereta">Tiket Kereta Api</option>
                <option value="hotel">Hotel &amp; Vila</option>
                <option value="atraksi">Atraksi &amp; Wisata</option>
                <option value="sewa-mobil">Sewa Mobil &amp; Transfer</option>
              </select>
            </div>
          </div>
          <div>
            <label class="stat-label" for="affUrl">Tempel Tautan Partner</label>
            <input class="input" id="affUrl" type="url" name="affiliate_url" required placeholder="Tempel tautan afiliasi (https://...) — Gemini otomatis mengambil foto bersih penuh 16:10">
          </div>
          <div class="grid-2">
            <div>
              <label class="stat-label" for="affHint">Kota / Nama Produk (Opsional untuk Gemini AI)</label>
              <input class="input" id="affHint" type="text" name="target_city" placeholder="Contoh: Bakpia Pathok 25 Yogyakarta, Pempek Palembang">
            </div>
            <div style="display:flex;align-items:flex-end;">
              <div style="display:flex;gap:8px;width:100%;flex-wrap:wrap;"><button type="button" id="btnGeminiAffCopy" class="btn btn-primary" data-endpoint="<?= e($adminPath) ?>?tab=partner" style="flex:1 1 200px;">Lengkapi Teks Otomatis (Gemini AI)</button><button type="button" id="btnGeminiTest" class="btn btn-ghost" data-endpoint="<?= e($adminPath) ?>?tab=partner" style="flex:0 0 auto;">Uji Koneksi</button></div>
            </div>
          </div>
          <div id="geminiAffStatus" role="status" aria-live="polite" class="section-sub" style="min-height:18px;font-weight:600;color:var(--accent);"></div>
          <label class="consent-box" for="affHasImgText" style="margin:0;">
            <input type="checkbox" id="affHasImgText" name="has_image_text" value="1">
            <span><strong style="color:var(--ink);">Mode Poster Otomatis (Gambar Berisi Teks)</strong> - Gemini AI otomatis mengaktifkan mode ini bila gambar/banner sudah memuat teks promo, sehingga keterangan produk dihilangkan dan kartu tampil bersih dengan gambar penuh + tombol CTA relevan.</span>
          </label>
          <div id="affCopyFieldsWrap" style="display:flex;flex-direction:column;gap:12px;">
            <div>
              <label class="stat-label" for="affTitle">Judul Promo (Selaras Tema VIST)</label>
              <input class="input" id="affTitle" type="text" name="title" required placeholder="Akan terisi otomatis oleh Gemini AI...">
            </div>
            <div>
              <label class="stat-label" for="affSubtitle">Deskripsi Singkat Editorial</label>
              <textarea class="textarea" id="affSubtitle" name="subtitle" rows="3" required placeholder="Akan terisi otomatis oleh Gemini AI..."></textarea>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label class="stat-label" for="affBadge">Label Badge</label>
              <input class="input" id="affBadge" type="text" name="badge_text" value="Partner Resmi" required>
            </div>
            <div>
              <label class="stat-label" for="affCta">Teks Tombol</label>
              <input class="input" id="affCta" type="text" name="cta_label" value="Cek Tiket & Promo" required>
            </div>
          </div>
          <input type="hidden" id="affImageUrl" name="image_url" value="">
          <input type="hidden" id="affGalleryImages" name="gallery_images" value="">
          <input type="hidden" id="affSharedPhotoB64" name="shared_photo_b64" value="">
          <div id="affPhotoPreviewWrap" style="display:none;align-items:center;gap:12px;padding:10px 12px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);">
            <img id="affPhotoPreview" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="Pratinjau foto produk partner" style="width:96px;height:60px;object-fit:cover;border-radius:10px;border:1px solid var(--line);">
            <div style="font-size:.8rem;color:var(--muted);"><strong style="color:var(--ink);display:block;">Galeri Foto Resmi Terdeteksi (Penuh 16:10 · Mode Harmonica)</strong>Otomatis disimpan lokal agar tampil penuh &amp; estetik.<div id="affGalleryStrip" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;"></div></div>
          </div>
          <div class="grid-2">
            <div>
              <label class="stat-label" for="affSourceImg">Tempel URL Foto Produk Asli (Opsional)</label>
              <input class="input" id="affSourceImg" type="url" name="source_image_url" placeholder="https://www.static-src.com/... (jika situs memblokir ambil otomatis)">
            </div>
            <div>
              <label class="stat-label" for="affPhotoFile">Atau Unggah Foto Produk (JPG/PNG/WebP)</label>
              <input class="input" id="affPhotoFile" type="file" name="affiliate_photo" accept="image/jpeg,image/png,image/webp">
            </div>
          </div>
          <div>
            <button type="submit" class="btn btn-primary">Simpan &amp; Tayangkan di Situs</button>
          </div>
        </form>
      </section>

      <section class="panel">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
          <h2 class="section-title" style="font-size:1.1rem;margin:0;">Daftar Kartu Partner &amp; Jumlah Klik (<?= count($allAffiliates) ?>)</h2>
          <form method="post" action="<?= e($adminPath) ?>?tab=partner" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="upgrade_all_affiliate_photos">
            <input type="hidden" name="target_id" value="all">
            <input type="hidden" name="sig" value="<?= e(sign_action('upgrade_all_affiliate_photos', 'all')) ?>">
            <button type="submit" class="btn btn-primary btn-sm">Perbarui Foto Indoor & Outdoor (Gemini)</button>
          </form>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Foto</th><th>Partner &amp; Judul</th><th>Kategori</th><th>Klik</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php if (empty($allAffiliates)): ?>
                <tr><td colspan="6" class="section-sub">Belum ada kartu partner. Tempel tautan Blibli Tiket di atas lalu klik Lengkapi Teks Otomatis (Gemini AI).</td></tr>
              <?php else: foreach ($allAffiliates as $af): ?>
                <?php $afImg = affiliate_safe_image_path((string)($af['image_url'] ?? '')); ?>
                <tr>
                  <td>
                    <?php if ($afImg !== ''): ?>
                      <img src="<?= e($afImg) ?>" alt="<?= e((string)($af['title'] !== '' ? $af['title'] : ($af['cta_label'] ?: $af['partner_name']))) ?>" class="adm-thumb" style="width:68px;height:46px;">
                    <?php else: ?>
                      <span class="fac-tag">Belum ada</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php $isAfPoster = !empty($af['has_image_text']); ?>
                    <strong><?= e((string)($af['title'] !== '' ? $af['title'] : ('Mode Poster - ' . ($af['cta_label'] ?: $af['partner_name'])))) ?></strong>
                    <?php $afGalCount = count(affiliate_parse_gallery_images($af)); if ($afGalCount >= 2): ?><span class="pill pill-accent" style="margin-left:6px;"><?= $afGalCount ?> foto · Harmonica</span><?php elseif ($isAfPoster): ?><span class="pill pill-accent" style="margin-left:6px;">Poster</span><?php endif; ?><br>
                    <small style="color:var(--muted);"><?= e((string)$af['partner_name']) ?> · <?= e((string)$af['cta_label']) ?></small>
                    <details style="margin-top:6px;">
                      <summary style="cursor:pointer;font-size:.76rem;font-weight:700;color:var(--accent);"><?= $afImg !== '' ? 'Ganti Foto Produk' : '+ Pasang Foto Produk Asli' ?></summary>
                      <form method="post" enctype="multipart/form-data" action="<?= e($adminPath) ?>?tab=partner" style="display:flex;flex-direction:column;gap:6px;margin-top:8px;max-width:290px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="act" value="update_affiliate_photo">
                        <input type="hidden" name="target_id" value="<?= (int)$af['id'] ?>">
                        <input type="hidden" name="sig" value="<?= e(sign_action('update_affiliate_photo', (string)$af['id'])) ?>">
                        <input class="input" type="url" name="source_image_url" placeholder="Tempel URL foto produk asli..." style="padding:7px 10px;font-size:.78rem;">
                        <input class="input" type="file" name="affiliate_photo" accept="image/jpeg,image/png,image/webp" style="padding:6px 8px;font-size:.76rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Simpan Foto</button>
                      </form>
                    </details>
                  </td>
                  <td><span class="fac-tag"><?= e(affiliate_category_label((string)$af['category'])) ?></span></td>
                  <td><strong style="color:var(--ok);"><?= number_format((int)$af['clicks_count'], 0, ',', '.') ?>×</strong></td>
                  <td><?= (int)$af['is_active'] === 1 ? '<span class="pill pill-ok">Tayang</span>' : '<span class="fac-tag">Jeda</span>' ?></td>
                  <td>
                    <form method="post" action="<?= e($adminPath) ?>?tab=partner">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="fetch_affiliate_photo">
                      <input type="hidden" name="target_id" value="<?= (int)$af['id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('fetch_affiliate_photo', (string)$af['id'])) ?>">
                      <button type="submit" class="btn btn-sm">Ambil Foto</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=partner">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="toggle_affiliate_poster">
                      <input type="hidden" name="target_id" value="<?= (int)$af['id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('toggle_affiliate_poster', (string)$af['id'])) ?>">
                      <button type="submit" class="btn btn-sm"><?= !empty($af['has_image_text']) ? 'Mode Teks' : 'Mode Poster' ?></button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=partner">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="toggle_affiliate">
                      <input type="hidden" name="target_id" value="<?= (int)$af['id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('toggle_affiliate', (string)$af['id'])) ?>">
                      <button type="submit" class="btn btn-sm"><?= (int)$af['is_active'] === 1 ? 'Jeda' : 'Aktifkan' ?></button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=partner">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="delete_affiliate">
                      <input type="hidden" name="target_id" value="<?= (int)$af['id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('delete_affiliate', (string)$af['id'])) ?>">
                      <button type="submit" class="btn btn-sm">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php elseif ($tab === 'pengguna'):
      $uq = sanitize_search_input((string)($_GET['uq'] ?? ''));
      $filteredUsers = $allUsers;
      if ($uq !== '') {
          $uqLow = strtolower($uq);
          $filteredUsers = array_values(array_filter($allUsers, static function (array $row) use ($uqLow): bool {
              return str_contains(strtolower((string)($row['name'] ?? '')), $uqLow)
                  || str_contains(strtolower((string)($row['email'] ?? '')), $uqLow)
                  || str_contains(strtolower((string)($row['whatsapp'] ?? '')), $uqLow);
          }));
      }
      $bannedTenantsList = [];
      try {
          $bannedTenantsList = $pdo->query('SELECT id, email, whatsapp, reason, banned_at FROM banned_tenants ORDER BY id DESC LIMIT 100')->fetchAll() ?: [];
      } catch (Throwable $e) {
      }
    ?>
      <div class="section-head" style="margin-bottom:16px;gap:12px;flex-wrap:wrap;">
        <div>
          <h1 class="section-title">Pusat Kontrol Pemilik Properti (<?= count($filteredUsers) ?>)</h1>
          <p class="section-sub">Kendali penuh standar ISO &amp; W3C: pantau performa, ubah kontak, jeda/tayangkan iklan massal, pemulihan akun, hingga blokir permanen.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
          <form method="get" action="<?= e($adminPath) ?>" role="search" aria-label="Cari pemilik properti" style="display:flex;gap:6px;margin:0;">
            <input type="hidden" name="tab" value="pengguna">
            <label for="admTenantSearch" class="skip-link">Cari nama, email, atau WhatsApp pemilik</label>
            <input id="admTenantSearch" class="input" type="search" name="uq" value="<?= e($uq) ?>" placeholder="Cari nama / email / WA..." style="min-width:210px;padding:7px 11px;">
            <button type="submit" class="btn btn-sm">Cari</button>
            <?php if ($uq !== ''): ?><a class="btn btn-sm" href="<?= e($adminPath) ?>?tab=pengguna">Reset</a><?php endif; ?>
          </form>
          <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="export_tenants_csv">
            <input type="hidden" name="target_id" value="tenants">
            <input type="hidden" name="sig" value="<?= e(sign_action('export_tenants_csv', 'tenants')) ?>">
            <button type="submit" class="btn btn-sm btn-primary">Unduh CSV Pemilik</button>
          </form>
        </div>
      </div>

      <section class="panel" style="margin-bottom:20px;" aria-label="Tabel pemilik properti terdaftar">
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th scope="col">Pemilik</th><th scope="col">Kontak</th><th scope="col">Peran</th><th scope="col">Iklan</th><th scope="col">Views / WA</th><th scope="col">Legal UU PDP</th><th scope="col">Daftar</th><th scope="col">Kontrol Penuh Owner</th></tr></thead>
            <tbody>
              <?php if (empty($filteredUsers)): ?>
                <tr><td colspan="8" class="meta-text">Tidak ada pemilik properti yang cocok dengan pencarian Anda.</td></tr>
              <?php else: foreach ($filteredUsers as $u): $uidRow = (int)$u['id']; ?>
              <tr>
                <td><strong><?= e((string)$u['name']) ?></strong></td>
                <td><?= e((string)$u['email']) ?><br><a href="https://wa.me/<?= e((string)$u['whatsapp']) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--ok);font-size:.78rem;">WA <?= e((string)$u['whatsapp']) ?></a></td>
                <td><span class="fac-tag"><?= e((string)$u['role']) ?></span></td>
                <td><?= (int)$u['total_props'] ?></td>
                <td><?= (int)$u['total_views'] ?> / <strong style="color:var(--ok);"><?= (int)$u['total_wa'] ?></strong></td>
                <td><?= (int)$u['has_consent'] > 0 ? '<span class="pill pill-ok">Tercatat</span>' : '<span class="fac-tag">Akun Lama</span>' ?></td>
                <td><?= e(format_date_indo((string)$u['created_at'])) ?></td>
                <td>
                  <?php if (($u['role'] ?? '') !== 'admin'): ?>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
                    <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="admin_pause_tenant_props">
                      <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('admin_pause_tenant_props', (string)$uidRow)) ?>">
                      <button type="submit" class="btn btn-sm">Jeda Semua</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="admin_resume_tenant_props">
                      <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('admin_resume_tenant_props', (string)$uidRow)) ?>">
                      <button type="submit" class="btn btn-sm">Tayangkan</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="reset_2fa">
                      <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('reset_2fa', (string)$uidRow)) ?>">
                      <button type="submit" class="btn btn-sm">Reset 2FA</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="reset_password">
                      <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('reset_password', (string)$uidRow)) ?>">
                      <button type="submit" class="btn btn-sm">Reset Sandi</button>
                    </form>
                  </div>
                  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start;">
                    <details>
                      <summary style="cursor:pointer;font-size:.78rem;font-weight:700;color:var(--accent);">Ubah Kontak</summary>
                      <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="display:grid;gap:6px;margin-top:6px;min-width:210px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="act" value="admin_edit_tenant">
                        <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                        <input type="hidden" name="sig" value="<?= e(sign_action('admin_edit_tenant', (string)$uidRow)) ?>">
                        <input class="input" type="text" name="tenant_name" required maxlength="80" value="<?= e((string)$u['name']) ?>" aria-label="Nama pemilik" style="padding:6px 8px;font-size:.8rem;">
                        <input class="input" type="tel" name="tenant_whatsapp" maxlength="20" value="<?= e((string)$u['whatsapp']) ?>" aria-label="WhatsApp pemilik" style="padding:6px 8px;font-size:.8rem;">
                        <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                      </form>
                    </details>
                    <details>
                      <summary style="cursor:pointer;font-size:.78rem;font-weight:700;color:#b91c1c;">Hapus &amp; Blokir</summary>
                      <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="display:grid;gap:6px;margin-top:6px;min-width:220px;" data-confirm="Hapus permanen akun, seluruh iklan, foto, dan blokir pemilik ini tanpa sisa?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="act" value="admin_ban_delete_tenant">
                        <input type="hidden" name="target_id" value="<?= $uidRow ?>">
                        <input type="hidden" name="sig" value="<?= e(sign_action('admin_ban_delete_tenant', (string)$uidRow)) ?>">
                        <input class="input" type="text" name="ban_reason" required maxlength="200" placeholder="Alasan blokir permanen..." aria-label="Alasan blokir permanen" style="padding:6px 8px;font-size:.8rem;">
                        <button type="submit" class="btn btn-sm" style="background:#b91c1c;color:#fff;border-color:#b91c1c;">Konfirmasi Hapus &amp; Blokir</button>
                      </form>
                    </details>
                  </div>
                  <?php else: ?>
                    <span class="pill pill-ok">Super Admin (Dilindungi)</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="panel" aria-label="Daftar blokir permanen penyewa">
        <h2 class="section-title" style="font-size:1.08rem;margin-bottom:8px;">Daftar Blokir Permanen Penyewa (<?= count($bannedTenantsList) ?>)</h2>
        <p class="section-sub" style="margin-bottom:12px;">Email dan nomor WhatsApp di bawah otomatis ditolak saat mencoba masuk atau mendaftar kembali (termasuk penghapusan H+7).</p>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th scope="col">Email</th><th scope="col">WhatsApp</th><th scope="col">Alasan</th><th scope="col">Tanggal</th><th scope="col">Aksi</th></tr></thead>
            <tbody>
              <?php if (empty($bannedTenantsList)): ?>
                <tr><td colspan="5" class="meta-text">Belum ada penyewa dalam daftar blokir permanen.</td></tr>
              <?php else: foreach ($bannedTenantsList as $bt): $btId = (int)$bt['id']; ?>
                <tr>
                  <td><?= e((string)($bt['email'] ?: '-')) ?></td>
                  <td><?= e((string)($bt['whatsapp'] ?: '-')) ?></td>
                  <td><?= e((string)$bt['reason']) ?></td>
                  <td><?= e(format_date_indo((string)$bt['banned_at'])) ?></td>
                  <td>
                    <form method="post" action="<?= e($adminPath) ?>?tab=pengguna" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="admin_unban_tenant">
                      <input type="hidden" name="target_id" value="<?= $btId ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('admin_unban_tenant', (string)$btId)) ?>">
                      <button type="submit" class="btn btn-sm">Cabut Blokir</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php elseif ($tab === 'laporan'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Laporan Pengguna & Kepatuhan</h1>
          <p class="section-sub">Antrean laporan pelanggaran dan arsip persetujuan Syarat & Ketentuan.</p>
        </div>
      </div>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Antrean Verifikasi Properti Tanpa KTP (<?= count($pendingVerifications) ?>)</h2>
        <?php if (empty($pendingVerifications)): ?>
          <p class="section-sub">Tidak ada pengajuan verifikasi properti yang menunggu peninjauan.</p>
        <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Properti & Pemilik</th><th>Kode & Bukti Kamera</th><th>Lokasi GPS / Peta</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($pendingVerifications as $pv): ?>
              <tr>
                <td>
                  <strong><?= e((string)$pv['title']) ?></strong><br>
                  <span class="stat-label"><?= e((string)$pv['city']) ?>, <?= e((string)$pv['province']) ?> · <?= e((string)$pv['owner_name']) ?></span>
                </td>
                <td>
                  <span class="pill pill-ok"><?= e((string)$pv['challenge_code']) ?></span>
                  <?php if (!empty($pv['proof_path'])): ?>
                    <div style="margin-top:6px;">
                      <a href="/<?= e((string)$pv['proof_path']) ?>" target="_blank" rel="noopener noreferrer">
                        <img src="/<?= e((string)$pv['proof_path']) ?>" alt="Bukti verifikasi" style="width:110px;height:78px;object-fit:cover;border-radius:8px;border:1px solid var(--line);">
                      </a>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($pv['gps_coords'])): ?>
                    <a class="btn btn-sm" href="https://www.openstreetmap.org/?mlat=<?= e(explode(',', (string)$pv['gps_coords'])[0]) ?>&amp;mlon=<?= e(explode(',', (string)$pv['gps_coords'])[1] ?? '') ?>#map=16/<?= e(str_replace(',', '/', (string)$pv['gps_coords'])) ?>" target="_blank" rel="noopener noreferrer">Cek GPS</a>
                  <?php endif; ?>
                  <?php if (!empty($pv['maps_url'])): ?>
                    <a class="btn btn-sm" href="<?= e((string)$pv['maps_url']) ?>" target="_blank" rel="noopener noreferrer" style="margin-top:4px;">Google Maps</a>
                  <?php endif; ?>
                  <?php if (empty($pv['gps_coords']) && empty($pv['maps_url'])): ?>
                    <span class="stat-label">Tanpa titik GPS</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <form method="post" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="approve_verify">
                      <input type="hidden" name="target_id" value="<?= (int)$pv['property_id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('approve_verify', (string)$pv['property_id'])) ?>">
                      <button type="submit" class="btn btn-primary btn-sm">Setujui</button>
                    </form>
                    <form method="post" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="reject_verify">
                      <input type="hidden" name="target_id" value="<?= (int)$pv['property_id'] ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('reject_verify', (string)$pv['property_id'])) ?>">
                      <button type="submit" class="btn btn-sm">Tolak</button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </section>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Laporan Masuk Pengguna (<?= count($legalReports) ?>)</h2>
        <?php if (empty($legalReports)): ?>
          <p class="section-sub">Belum ada laporan pelanggaran masuk.</p>
        <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tanggal</th><th>IP Pelapor</th><th>Rincian Laporan (Tipe | Target | Kontak | Uraian)</th></tr></thead>
            <tbody>
              <?php foreach ($legalReports as $rep): ?>
              <tr>
                <td><?= e(format_date_indo((string)$rep['created_at'])) ?></td>
                <td><?= e($rep['ip_address']) ?></td>
                <td><?= e($rep['detail']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </section>

      <section class="panel">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Riwayat Persetujuan Pengguna</h2>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tanggal</th><th>Pengguna</th><th>IP</th><th>Versi Ketentuan</th></tr></thead>
            <tbody>
              <?php foreach ($legalConsents as $lc): ?>
              <tr>
                <td><?= e(format_date_indo((string)$lc['created_at'])) ?></td>
                <td><?= e((string)($lc['name'] ?? 'User #' . $lc['user_id'])) ?></td>
                <td><?= e($lc['ip_address']) ?></td>
                <td><?= e($lc['detail']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php elseif ($tab === 'interaksi'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Pantauan Interaksi &amp; Komentar</h1>
          <p class="section-sub">Semua suka, bagikan, komentar (maks. 160 karakter), serta pemblokiran otomatis AI Gemini dipantau langsung di sini.</p>
        </div>
      </div>

      <div class="adm-kpi-grid" style="margin-bottom:20px;">
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Komentar Aktif</span><span class="adm-status-dot"></span></div>
          <div class="adm-kpi-val"><?= number_format($kpiInteraksiComments, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">1 komentar/user per kartu · maks. 160 karakter</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Total Suka (Like)</span></div>
          <div class="adm-kpi-val" style="color:var(--accent);"><?= number_format($kpiInteraksiLikes, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Unik per perangkat/akun</div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Total Bagikan (Share)</span></div>
          <div class="adm-kpi-val" style="color:var(--ok);"><?= number_format($kpiInteraksiShares, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub">Tanya Bot AI: <strong><?= number_format($kpiInteraksiBot, 0, ',', '.') ?></strong> · Hari ini: <strong><?= number_format((int)$intStats['today_events'], 0, ',', '.') ?></strong></div>
        </div>
        <div class="adm-kpi">
          <div class="adm-kpi-head"><span>Diblokir &amp; Ban AI Gemini</span><span class="adm-status-dot <?= $kpiInteraksiBlocked > 0 ? 'adm-status-dot-err' : '' ?>"></span></div>
          <div class="adm-kpi-val" style="color:var(--danger,#B91C1C);"><?= number_format($kpiInteraksiBlocked, 0, ',', '.') ?></div>
          <div class="adm-kpi-sub"><?= (int)$intStats['total_blocked_ai'] ?> ditolak · <?= (int)$intStats['total_banned_ai'] ?> ban IP permanen</div>
        </div>
      </div>

      <section class="panel" style="margin-bottom:20px;">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Daftar Komentar Pengunjung (60 Terbaru)</h2>
        <?php if (!empty($intStats['recent_comments'])): ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Kartu</th>
                <th>Pengirim</th>
                <th>Isi Komentar (Maks. 160)</th>
                <th>Edit</th>
                <th>IP</th>
                <th>Tindakan Pemilik</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($intStats['recent_comments'] as $cm): $cmId = (string)$cm['id']; ?>
              <tr>
                <td><?= e(format_date_indo((string)$cm['created_at'])) ?></td>
                <td><span class="fac-tag"><?= e((string)$cm['card_key']) ?></span></td>
                <td><strong><?= e((string)$cm['author_name']) ?></strong></td>
                <td style="max-width:280px;word-break:break-word;"><?= e((string)$cm['body']) ?></td>
                <td><?= (int)$cm['edit_count'] ?>/1</td>
                <td><code><?= e((string)$cm['ip_address']) ?></code></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <form method="post" action="<?= e($adminPath) ?>?tab=interaksi" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="owner_delete_comment">
                      <input type="hidden" name="target_id" value="<?= e($cmId) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('owner_delete_comment', $cmId)) ?>">
                      <button type="submit" class="btn btn-sm">Hapus</button>
                    </form>
                    <form method="post" action="<?= e($adminPath) ?>?tab=interaksi" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="owner_delete_ban_comment">
                      <input type="hidden" name="target_id" value="<?= e($cmId) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('owner_delete_ban_comment', $cmId)) ?>">
                      <button type="submit" class="btn btn-sm" style="border-color:var(--danger,#DC2626);color:var(--danger,#B91C1C);">Hapus + Ban IP</button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php else: ?>
          <p class="section-sub">Belum ada komentar pengunjung yang masuk.</p>
        <?php endif; ?>
      </section>

      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Kartu Paling Ramai Interaksi</h2>
          <?php if (!empty($intStats['top_cards'])): ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Kartu</th><th>Suka</th><th>Share</th><th>Komentar</th><th>Blokir AI</th></tr></thead>
              <tbody>
                <?php foreach ($intStats['top_cards'] as $tc): ?>
                <tr>
                  <td><span class="fac-tag"><?= e((string)$tc['card_key']) ?></span></td>
                  <td><?= (int)$tc['likes_ev'] ?></td>
                  <td><?= (int)$tc['shares_ev'] ?></td>
                  <td><?= (int)$tc['comments_ev'] ?></td>
                  <td><?= (int)$tc['blocked_ev'] ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php else: ?>
            <p class="section-sub">Belum ada ringkasan interaksi kartu.</p>
          <?php endif; ?>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Aturan Aktif Moderasi Komentar</h2>
          <ul style="margin:0;padding-left:18px;font-size:.86rem;line-height:1.65;color:var(--muted);">
            <li>Batas panjang komentar ketat: <strong>maksimal 160 karakter</strong>.</li>
            <li>Tampilan modal komentar: <strong>5 baris per halaman</strong> dengan tombol <strong>Prev / Next</strong>.</li>
            <li>Tautan/URL dalam bentuk apa pun <strong>otomatis dihapus</strong>; komentar khusus tautan langsung memicu <strong>ban IP permanen</strong>.</li>
            <li>Setiap pengguna hanya bisa menulis <strong>1 komentar per kartu</strong> dan <strong>edit 1 kali</strong> setelah menyetujui Syarat &amp; Ketentuan.</li>
            <li>Filter otomatis AI Gemini memblokir kata kasar/hinaan/provokasi serta menghapus &amp; memblokir IP spam/clickbait secara permanen.</li>
          </ul>
        </section>
      </div>

      <section class="panel">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Log Live Semua Interaksi &amp; Moderasi AI (60 Terbaru)</h2>
        <?php if (!empty($intStats['recent_logs'])): ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Aktivitas</th>
                <th>Status</th>
                <th>Kartu</th>
                <th>Pengguna</th>
                <th>IP</th>
                <th>Cuplikan / Catatan AI</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($intStats['recent_logs'] as $il): ?>
              <tr>
                <td><?= e(format_date_indo((string)$il['created_at'])) ?></td>
                <td><span class="fac-tag"><?= e((string)$il['event_type']) ?></span></td>
                <td><strong><?= e((string)$il['status']) ?></strong></td>
                <td><?= e((string)$il['card_key']) ?></td>
                <td><?= e((string)$il['actor_name']) ?></td>
                <td><code><?= e((string)$il['ip_address']) ?></code></td>
                <td style="max-width:260px;word-break:break-word;">
                  <?php if ((string)$il['excerpt'] !== ''): ?><div><?= e((string)$il['excerpt']) ?></div><?php endif; ?>
                  <?php if ((string)$il['detail'] !== ''): ?><small style="color:var(--muted);"><?= e((string)$il['detail']) ?></small><?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php else: ?>
          <p class="section-sub">Belum ada log aktivitas interaksi pengguna.</p>
        <?php endif; ?>
      </section>

    <?php elseif ($tab === 'keamanan'): ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Keamanan & Perlindungan Situs</h1>
          <p class="section-sub">Pemantauan serangan siber, blokir IP manual/otomatis, dan audit log global.</p>
        </div>
      </div>

      <div class="grid-2" style="margin-bottom:20px;">
        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Batasi Akses Alamat IP</h2>
          <form method="post" action="<?= e($adminPath) ?>?tab=keamanan" style="display:flex;flex-direction:column;gap:10px;margin-bottom:14px;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="ban_ip">
            <input class="input" type="text" name="ip_address" required placeholder="Alamat IP penyerang (contoh: 103.x.x.x)">
            <input class="input" type="text" name="reason" placeholder="Alasan blokir (contoh: Spam / SQLi)">
            <button class="btn btn-primary btn-sm" type="submit">Blokir IP Permanen</button>
          </form>
          <?php if (!empty($blockedIps)): ?>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>IP</th><th>Alasan</th><th>Aksi</th></tr></thead>
              <tbody>
                <?php foreach ($blockedIps as $b): $bid = (string)$b['id']; ?>
                <tr>
                  <td><strong><?= e($b['ip_address']) ?></strong></td>
                  <td><?= e($b['reason']) ?></td>
                  <td>
                    <form method="post" action="<?= e($adminPath) ?>?tab=keamanan" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="act" value="unban_ip">
                      <input type="hidden" name="target_id" value="<?= e($bid) ?>">
                      <input type="hidden" name="sig" value="<?= e(sign_action('unban_ip', $bid)) ?>">
                      <button class="btn btn-sm" type="submit">Buka</button>
                    </form>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php else: ?>
            <p class="section-sub">Tidak ada IP yang sedang diblokir.</p>
          <?php endif; ?>
        </section>

        <section class="panel">
          <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Ringkasan Aktivitas Keamanan</h2>
          <?php
            $maxEv = !empty($secSummary) ? max(1, ...array_map(static fn($s) => (int)$s['total'], $secSummary)) : 1;
            foreach ($secSummary as $sm):
              $w = (int)round(((int)$sm['total'] / $maxEv) * 100);
          ?>
            <div class="adm-bar-row">
              <div class="adm-bar-meta"><span><?= e($sm['event_type']) ?></span><span><?= (int)$sm['total'] ?>×</span></div>
              <div class="adm-bar-track"><div class="adm-bar-fill adm-bar-fill-ink" style="width:<?= $w ?>%;"></div></div>
            </div>
          <?php endforeach; ?>
        </section>
      </div>

      <section class="panel">
        <h2 class="section-title" style="font-size:1.1rem;margin-bottom:12px;">Riwayat Aktivitas Keamanan (50 Terbaru)</h2>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tanggal</th><th>Event</th><th>IP</th><th>Detail</th></tr></thead>
            <tbody>
              <?php foreach ($secLogs as $lg): ?>
              <tr>
                <td><?= e(format_date_indo((string)$lg['created_at'])) ?></td>
                <td><span class="fac-tag"><?= e($lg['event_type']) ?></span></td>
                <td><?= e($lg['ip_address']) ?></td>
                <td><?= e($lg['detail']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

    <?php else: ?>
      <div class="section-head" style="margin-bottom:16px;">
        <div>
          <h1 class="section-title">Status Kesehatan Sistem & Server</h1>
          <p class="section-sub">Ringkasan kesehatan layanan situs, keamanan koneksi, penyimpanan foto, dan kesiapan pencarian.</p>
        </div>
      </div>

      <section class="panel">
        <div class="table-wrap">
          <table class="table">
            <tbody>
              <tr><td><strong>Layanan Server</strong></td><td><?= e(PHP_VERSION) ?></td><td><span class="pill pill-ok">Aktif</span></td></tr>
              <tr><td><strong>Koneksi Aman</strong></td><td><?= is_https_request() ? 'Terenkripsi Aktif' : 'HTTP Lokal' ?></td><td><span class="pill <?= is_https_request() ? 'pill-ok' : 'pill-accent' ?>"><?= is_https_request() ? 'Aman' : 'Perlu SSL' ?></span></td></tr>
              <tr><td><strong>Pengaturan Situs</strong></td><td><?= $hasLocalCfg ? 'Terpasang Aman' : 'Menggunakan default' ?></td><td><span class="pill <?= $hasLocalCfg ? 'pill-ok' : 'pill-accent' ?>"><?= $hasLocalCfg ? 'Terkonfigurasi' : 'Cek' ?></span></td></tr>
              <tr><td><strong>Pengolah Foto Otomatis</strong></td><td>GD: <?= extension_loaded('gd') ? 'Ya' : 'Tidak' ?> · Fileinfo: <?= extension_loaded('fileinfo') ? 'Ya' : 'Tidak' ?> · cURL: <?= extension_loaded('curl') ? 'Ya' : 'Tidak' ?></td><td><span class="pill pill-ok">Siap</span></td></tr>
              <tr><td><strong>Penyimpanan Foto</strong></td><td><?= $diskFiles ?> file di disk (<?= $diskMb ?> MB) · <?= $kpiPhotos ?> tercatat</td><td><span class="pill pill-ok">Optimal</span></td></tr>
              <tr><td><strong>Pembaruan Indeks Otomatis</strong></td><td><?= !empty($cfg['indexnow_key']) ? 'Aktif' : 'Belum diisi' ?></td><td><span class="pill <?= !empty($cfg['indexnow_key']) ? 'pill-ok' : 'pill-accent' ?>"><?= !empty($cfg['indexnow_key']) ? 'Aktif' : 'Kosong' ?></span></td></tr>
              <tr><td><strong>Verifikasi Mesin Pencari</strong></td><td>Google: <?= !empty($cfg['google_site_verification']) ? 'Terisi' : 'Belum diisi' ?> · Bing: <?= !empty($cfg['bing_site_verification']) ? 'Terisi' : 'Belum diisi' ?></td><td><span class="fac-tag">Opsional</span></td></tr>
              <tr><td><strong>Akses Panel Pemilik</strong></td><td>Tersembunyi & Terlindungi</td><td><span class="pill pill-ok">Aman</span></td></tr>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
  </div>
</main>
<?php
$ownerWidgetToken = trim((string)cms_get_setting($pdo, 'owner_widget_token', ''));
if ($ownerWidgetToken === '') {
    $ownerWidgetToken = bin2hex(random_bytes(32));
    cms_set_setting($pdo, 'owner_widget_token', $ownerWidgetToken);
}
?>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){
  try {
    if (window.VistAndroidShare && typeof window.VistAndroidShare.syncWidgetToken === 'function') {
      window.VistAndroidShare.syncWidgetToken(<?= json_encode($ownerWidgetToken) ?>);
    }
  } catch (_) {}
})();
</script>
<script src="/assets/app.js?v=117" defer></script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){document.addEventListener('submit',function(e){var f=e.target;if(f&&f.matches&&f.matches('form[data-confirm]')){if(!window.confirm(f.getAttribute('data-confirm')||'Lanjutkan?')){e.preventDefault();}}});})();
</script>
</body>
</html>
