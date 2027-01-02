<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/hero_story.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
boot_security();
track_page_visit('property');

$cfg = app_config();
$pdo = db();
$lang = current_lang();
try {
    ensure_property_plan_columns($pdo);
    ensure_property_suite_schema($pdo);
    seed_kost89_suite_data($pdo);
} catch (Throwable $ePropInit) {
    error_log('VIST properti.php init: ' . $ePropInit->getMessage());
}
$slug = sanitize_url_slug((string)($_GET['slug'] ?? ''));
$shortParam = sanitize_short_slug((string)($_GET['short'] ?? ''));

if ($shortParam !== '') {
    $stmt = $pdo->prepare("SELECT p.*, u.name AS owner_name FROM properties p JOIN users u ON u.id = p.owner_id WHERE (p.short_slug = ? OR p.slug = ?) AND p.status = 'published' LIMIT 1");
    $stmt->execute([$shortParam, $shortParam]);
    $prop = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("SELECT p.*, u.name AS owner_name FROM properties p JOIN users u ON u.id = p.owner_id WHERE p.slug = ? AND p.status = 'published' LIMIT 1");
    $stmt->execute([$slug]);
    $prop = $stmt->fetch();
}

if (!$prop) {
    http_response_code(404);
    if (is_file(__DIR__ . '/error_404.php')) {
        require __DIR__ . '/error_404.php';
        exit;
    }
    exit($lang === 'en' ? 'Listing not found.' : 'Properti tidak ditemukan.');
}

$viewKey = 'viewed_' . (int)$prop['id'];
if (empty($_SESSION[$viewKey])) {
    $_SESSION[$viewKey] = true;
    $vStmt = $pdo->prepare('UPDATE properties SET views_count = views_count + 1 WHERE id = ?');
    $vStmt->execute([(int)$prop['id']]);
    $prop['views_count'] = (int)$prop['views_count'] + 1;
    record_property_daily_stat($pdo, (int)$prop['id'], 'views');
}

$pStmt = $pdo->prepare('SELECT id, file_path, is_cover FROM property_photos WHERE property_id = ? ORDER BY is_cover DESC, id ASC');
$pStmt->execute([(int)$prop['id']]);
$photos = $pStmt->fetchAll();
$roomTiers = get_property_room_tiers($pdo, (int)$prop['id']);

$relStmt = $pdo->prepare(
    "SELECT p.*, (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
     FROM properties p
     WHERE p.status = 'published' AND p.id <> ? AND (p.city_slug = ? OR p.category = ?)
     ORDER BY (p.city_slug = ?) DESC, p.is_featured DESC, p.created_at DESC
     LIMIT 3"
);
$relStmt->execute([(int)$prop['id'], $prop['city_slug'], $prop['category'], $prop['city_slug']]);
$related = $relStmt->fetchAll();

$base = seo_base_url();
$catLabel = seo_category_label((string)$prop['category']);
$unitLabel = seo_unit_label((string)$prop['price_unit']);
$canonical = $base . '/properti/' . $prop['slug'];
$shareUrl = !empty($prop['short_slug']) ? ($base . '/' . $prop['short_slug']) : $canonical;
$ogImage = !empty($photos[0]['file_path']) ? ($base . '/' . ltrim((string)$photos[0]['file_path'], '/')) : ($base . '/assets/studio-vist.webp');
$waDigits = sanitize_whatsapp((string)$prop['whatsapp']);
$waText = 'Halo ' . $prop['owner_name'] . ', saya melihat ' . $prop['title'] . ' (' . format_rupiah((int)$prop['price_amount']) . '/' . $prop['price_unit'] . ') di VIST (vist.my.id). Apakah masih tersedia?';
$waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode($waText);
$facilities = array_filter(array_map('trim', explode(',', (string)($prop['facilities'] ?? ''))));
$mainPhoto = !empty($photos[0]['file_path']) ? '/' . ltrim((string)$photos[0]['file_path'], '/') : '/assets/studio-vist.webp';

$inqOk = '';
$inqErr = '';
$activeToken = trim((string)($_GET['pesan'] ?? ''));
if ($activeToken === '' && !empty($_SESSION['vist_inquiry_tokens'][(int)$prop['id']])) {
    $activeToken = (string)$_SESSION['vist_inquiry_tokens'][(int)$prop['id']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $inqAct = (string)($_POST['act'] ?? '');
    if ($inqAct === 'create_inquiry') {
        $res = create_property_inquiry($pdo, $prop, $_POST);
        if (!empty($res['ok'])) {
            record_property_daily_stat($pdo, (int)$prop['id'], 'inquiries');
            try {
                $owStmt = $pdo->prepare('SELECT email, name FROM users WHERE id = ? LIMIT 1');
                $owStmt->execute([(int)$prop['owner_id']]);
                $owRow = $owStmt->fetch();
                if ($owRow && filter_var((string)$owRow['email'], FILTER_VALIDATE_EMAIL)) {
                    $gName = trim((string)($_POST['guest_name'] ?? 'Calon Tamu'));
                    $gMsg = trim((string)($_POST['message'] ?? ''));
                    $dashUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/') . '/dashboard';
                    $inqSubj = 'Pesan Baru untuk ' . (string)$prop['title'] . ' | VIST';
                    $inqBody = "Halo " . (string)$owRow['name'] . ",

"
                        . "Anda menerima pertanyaan baru untuk properti \"" . (string)$prop['title'] . "\".
"
                        . "Pengirim: " . $gName . "

"
                        . "Isi Pesan:
" . $gMsg . "

"
                        . "Balas pesan langsung melalui Dasbor Mitra VIST:
" . $dashUrl . "
";
                    vist_send_email((string)$owRow['email'], $inqSubj, $inqBody);
                }
            } catch (Throwable $eInqMail) {
                error_log('VIST inquiry mail error: ' . $eInqMail->getMessage());
            }
            header('Location: /properti/' . rawurlencode((string)$prop['slug']) . '?pesan=' . rawurlencode((string)$res['thread_token']) . '&sent=1#tanyaPemilik');
            exit;
        }
        $inqErr = (string)($res['error'] ?? 'Gagal mengirim pesan.');
    } elseif ($inqAct === 'guest_reply_inquiry') {
        $postTok = trim((string)($_POST['thread_token'] ?? ''));
        $res = add_guest_inquiry_reply($pdo, (int)$prop['id'], $postTok, (string)($_POST['reply_message'] ?? ''));
        if (!empty($res['ok'])) {
            try {
                $owStmt = $pdo->prepare('SELECT email, name FROM users WHERE id = ? LIMIT 1');
                $owStmt->execute([(int)$prop['owner_id']]);
                $owRow = $owStmt->fetch();
                if ($owRow && filter_var((string)$owRow['email'], FILTER_VALIDATE_EMAIL)) {
                    $gReply = trim((string)($_POST['reply_message'] ?? ''));
                    $dashUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/') . '/dashboard';
                    $repSubj = 'Balasan Tamu Baru di ' . (string)$prop['title'] . ' | VIST';
                    $repBody = "Halo " . (string)$owRow['name'] . ",

"
                        . "Calon tamu mengirim balasan lanjutan untuk properti \"" . (string)$prop['title'] . "\".

"
                        . "Isi Balasan:
" . $gReply . "

"
                        . "Buka Dasbor Mitra VIST untuk membalas:
" . $dashUrl . "
";
                    vist_send_email((string)$owRow['email'], $repSubj, $repBody);
                }
            } catch (Throwable $eInqRepMail) {
                error_log('VIST inquiry reply mail error: ' . $eInqRepMail->getMessage());
            }
            header('Location: /properti/' . rawurlencode((string)$prop['slug']) . '?pesan=' . rawurlencode($postTok) . '&replied=1#tanyaPemilik');
            exit;
        }
        $inqErr = (string)($res['error'] ?? 'Gagal mengirim balasan.');
        $activeToken = $postTok;
    }
}

if (isset($_GET['sent']) && $_GET['sent'] === '1') {
    $inqOk = $lang === 'en'
        ? 'Your private message has been sent directly to the property owner. Save this private link to check replies anytime.'
        : 'Pesan pribadi Anda berhasil dikirim langsung ke pemilik properti. Simpan tautan ruang pesan di bawah untuk mengecek balasan kapan saja.';
} elseif (isset($_GET['replied']) && $_GET['replied'] === '1') {
    $inqOk = $lang === 'en' ? 'Your follow-up message has been sent to the owner.' : 'Balasan lanjutan Anda berhasil dikirim ke pemilik.';
}

$activeInquiry = $activeToken !== '' ? get_inquiry_by_token($pdo, (int)$prop['id'], $activeToken) : null;
$propTier = normalize_plan_tier((string)($prop['plan_tier'] ?? ''), (int)($prop['is_featured'] ?? 0));
$propYtId = ($propTier === 'pro') ? extract_youtube_video_id((string)($prop['youtube_url'] ?? '')) : null;
$inqDurations = inquiry_allowed_durations($lang);

?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $prop['title'] . ' - ' . $catLabel . ' ' . $prop['city'] . ' | VIST',
    'description' => mb_substr(strip_tags((string)$prop['description']), 0, 155),
    'canonical' => $canonical,
    'image' => $ogImage,
    'type' => 'article',
    'schemas' => seo_property_schemas($prop, $photos),
]) ?>
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="stylesheet" href="/assets/vist-hero-story.css?v=5">
</head>
<body class="has-mobile-bar">
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<div id="detailTrackData" class="hidden"
  data-cat="<?= e($prop['category']) ?>"
  data-city="<?= e($prop['city']) ?>"
  data-price="<?= (int)$prop['price_amount'] ?>"
  data-title="<?= e($prop['title']) ?>"
  data-url="/properti/<?= e($prop['slug']) ?>"
  data-photo="<?= e($mainPhoto) ?>"
  data-price-text="<?= e(format_rupiah((int)$prop['price_amount']) . '/' . $unitLabel) ?>"></div>

<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span>VIST</span>
    </a>
    <nav class="nav-actions">
      <div class="lang-pill">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="sharePropBtn" class="btn btn-sm"><?= e(t('share')) ?></button>
      <button type="button" class="btn btn-sm" data-fav-btn="<?= (int)$prop['id'] ?>">♡</button>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
    </nav>
  </div>
</header>

<main id="mainContent" class="container section">
  <?= vist_render_menu_story_intro('properti', isset($lang) ? (string)$lang : 'id') ?>

  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="/"><?= e(t('home')) ?></a><span>/</span>
    <a href="/kategori/<?= e($prop['category']) ?>"><?= e($catLabel) ?></a><span>/</span>
    <a href="/lokasi/<?= e($prop['city_slug']) ?>"><?= e($prop['city']) ?></a><span>/</span>
    <span><?= e($prop['title']) ?></span>
  </nav>

  <div class="detail-grid">
    <div>
      <div class="gallery-main">
        <?php if (!empty($photos[0]['file_path'])): ?>
          <img id="galleryMainImg" src="/<?= e($photos[0]['file_path']) ?>" alt="<?= e($prop['title']) ?>" fetchpriority="high" decoding="async" width="800" height="500">
        <?php else: ?>
          <img id="galleryMainImg" src="<?= e(seo_category_default_cover((string)($prop['category'] ?? ''), (int)($prop['id'] ?? 0))) ?>" alt="<?= e($prop['title']) ?>" fetchpriority="high" decoding="async" width="800" height="500">
        <?php endif; ?>
      </div>

      <?php if (count($photos) > 1): ?>
      <div class="thumb-row">
        <?php foreach ($photos as $idx => $ph): ?>
          <button type="button" class="thumb-btn <?= $idx === 0 ? 'active' : '' ?>" data-thumb-src="/<?= e($ph['file_path']) ?>">
            <img src="/<?= e($ph['file_path']) ?>" alt="Foto <?= $idx + 1 ?> <?= e($prop['title']) ?>" loading="lazy" decoding="async" width="800" height="500">
          </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="panel" style="margin-top:20px;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <span class="pill"><?= e($catLabel) ?></span>
          <?php if ((int)$prop['is_verified'] === 1): ?>
            <span class="pill pill-ok">✓ <?= e(t('badge_verified')) ?></span>
          <?php else: ?>
            <span class="pill"><?= $lang === 'en' ? 'Unverified' : 'Belum Terverifikasi' ?></span>
          <?php endif; ?>
          <span class="fac-tag"><?= e(t('views_label')) ?> <?= (int)$prop['views_count'] ?>×</span>
          <span class="fac-tag"><?= e(t('updated_label')) ?> <?= e(format_date_indo((string)$prop['updated_at'])) ?></span>
        </div>

        <h1 class="section-title" style="font-size:1.7rem;margin-bottom:6px;"><?= e(prop_localized_field($prop, 'title', $lang)) ?></h1>
        <p class="section-sub" style="margin-bottom:16px;"><?= e($prop['city']) ?>, <?= e($prop['province']) ?> · <?= e(prop_localized_field($prop, 'landmark', $lang)) ?></p>
        <?php
          $propCatKey = (string)($prop['category'] ?? 'kos');
          $isOlehOlehMode = ($propCatKey === 'oleh-oleh');
          $isSouvenirMode = $isOlehOlehMode;
          $isRentalMode = ($propCatKey === 'rental');
          $isSportsMode = ($propCatKey === 'olahraga-urban');
          $isLaundryMode = ($propCatKey === 'laundry');
          $isCommerceMode = ($isOlehOlehMode || $isRentalMode || $isSportsMode || $isLaundryMode);
          $isLodgingNightly = in_array($propCatKey, ['homestay', 'penginapan'], true);
          $isNightlyMode = $isCommerceMode || $isLodgingNightly || ((string)($prop['price_unit'] ?? '') === 'malam');
          $isAptMode = ($propCatKey === 'apartemen');
          $isKosMode = ($propCatKey === 'kos');

          $kosGenderLabel = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Souvenir & Local Shop' : 'Toko Oleh-Oleh & Kuliner',
            'rental' => $lang === 'en' ? 'Vehicle Rental Fleet' : 'Rental Mobil & Motor',
            'olahraga-urban' => $lang === 'en' ? 'Urban Sports Venue' : 'Venue Olahraga Urban',
            'laundry' => $lang === 'en' ? 'Laundry & Dry Clean' : 'Outlet Laundry & Dry Clean',
            'apartemen' => $lang === 'en' ? 'Apartment Unit' : 'Unit Apartemen',
            'homestay' => $lang === 'en' ? 'Guest Homestay' : 'Homestay Wisata',
            'penginapan' => $lang === 'en' ? 'Lodge & Villa' : 'Penginapan & Vila',
            default => format_kos_gender_label((string)($prop['kos_gender'] ?? 'campur'), $lang),
          };
          $elecLabel = format_electricity_label((string)($prop['electricity_mode'] ?? 'token'), $lang);
          $roomsAvail = (int)($prop['rooms_available'] ?? 1);
          $depositAmt = (int)($prop['deposit_amount'] ?? 0);
          $minStayMo = max(1, (int)($prop['min_stay_months'] ?? 1));
          $roomSizeStr = trim((string)($prop['room_size'] ?? ''));
          $curfewRaw = prop_localized_field($prop, 'curfew_rule', $lang);
          $defaultHoursByCat = match ($propCatKey) {
            'homestay', 'penginapan' => 'Check-in 14.00 · Check-out 12.00',
            'oleh-oleh' => '07.00-21.00 WIB',
            'rental' => 'Layanan 24 Jam',
            'olahraga-urban' => '06.00-23.00 WIB',
            'laundry' => '07.00-21.00 WIB',
            default => 'Akses 24 Jam',
          };
          $curfewStr = $curfewRaw !== '' ? $curfewRaw : $defaultHoursByCat;
          if ($isLodgingNightly && $curfewStr === 'Akses 24 Jam') {
              $curfewStr = 'Check-in 14.00 · Check-out 12.00';
          }
          $availText = $roomsAvail > 0
            ? match ($propCatKey) {
                'oleh-oleh' => $lang === 'en' ? 'Open · ' . $roomsAvail . ' items ready' : 'Buka · ' . $roomsAvail . ' varian siap',
                'rental' => $lang === 'en' ? $roomsAvail . ' vehicles ready' : 'Tersedia ' . $roomsAvail . ' armada',
                'olahraga-urban' => $lang === 'en' ? $roomsAvail . ' courts ready' : 'Tersedia ' . $roomsAvail . ' lapangan',
                'laundry' => $lang === 'en' ? 'Open · ' . $roomsAvail . ' service tiers' : 'Buka · ' . $roomsAvail . ' paket layanan',
                'apartemen' => $lang === 'en' ? $roomsAvail . ' units available' : 'Tersedia ' . $roomsAvail . ' unit',
                default => $lang === 'en' ? $roomsAvail . ' rooms left' : 'Tersisa ' . $roomsAvail . ' kamar',
              }
            : ($isCommerceMode ? ($lang === 'en' ? 'Temporarily closed' : 'Sementara penuh / tutup') : ($lang === 'en' ? 'Currently full' : 'Sementara penuh'));

          $sizeSpecLbl = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Shelf Life / Pack' : 'Daya Tahan / Kemasan',
            'rental' => $lang === 'en' ? 'Year / Transmission' : 'Tahun & Transmisi',
            'olahraga-urban' => $lang === 'en' ? 'Court Surface' : 'Jenis Lapangan',
            'laundry' => $lang === 'en' ? 'Turnaround' : 'Estimasi Selesai',
            'apartemen' => $lang === 'en' ? 'Unit Area' : 'Luas Unit',
            'homestay', 'penginapan' => $lang === 'en' ? 'Capacity / Size' : 'Kapasitas / Luas',
            default => $lang === 'en' ? 'Room Size' : 'Ukuran Kamar',
          };
          $hoursSpecLbl = match ($propCatKey) {
            'oleh-oleh', 'olahraga-urban', 'laundry' => $lang === 'en' ? 'Opening Hours' : 'Jam Operasional',
            'rental' => $lang === 'en' ? 'Service Hours' : 'Jam Layanan',
            'homestay', 'penginapan' => 'Check-in / Check-out',
            'apartemen' => $lang === 'en' ? 'Building Access' : 'Akses Gedung',
            default => $lang === 'en' ? 'Access Rule' : 'Aturan Akses',
          };
          $showDepositSpec = in_array($propCatKey, ['kos', 'apartemen', 'rental', 'olahraga-urban', 'laundry'], true) || ($isLodgingNightly && $depositAmt > 0);
          $depositSpecLbl = match ($propCatKey) {
            'rental' => $lang === 'en' ? 'Rental Deposit' : 'Deposit Sewa',
            'olahraga-urban' => $lang === 'en' ? 'Booking Deposit' : 'DP Booking',
            'laundry' => $lang === 'en' ? 'Pickup Fee' : 'Biaya Jemput',
            default => $lang === 'en' ? 'Deposit' : 'Uang Jaminan',
          };
          $depositSpecVal = $depositAmt > 0
            ? format_rupiah($depositAmt)
            : ($isLaundryMode ? ($lang === 'en' ? 'Free Pickup' : 'Gratis Jemput') : ($isSportsMode ? ($lang === 'en' ? 'Pay at Venue' : 'Bayar di Tempat') : ($lang === 'en' ? 'No Deposit' : 'Tanpa Deposit')));
          $showMinSpec = in_array($propCatKey, ['kos', 'apartemen', 'rental', 'olahraga-urban', 'laundry'], true);
          $minSpecLbl = match ($propCatKey) {
            'rental' => $lang === 'en' ? 'Min. Rental' : 'Minimal Sewa',
            'olahraga-urban' => $lang === 'en' ? 'Min. Session' : 'Minimal Main',
            'laundry' => $lang === 'en' ? 'Min. Order' : 'Min. Order',
            default => $lang === 'en' ? 'Min. Stay' : 'Minimal Sewa',
          };
          $minSpecUnit = match ($propCatKey) {
            'rental' => $lang === 'en' ? 'day(s)' : 'hari',
            'olahraga-urban' => $lang === 'en' ? 'hour(s)' : 'jam',
            'laundry' => 'kg',
            default => $lang === 'en' ? 'month(s)' : 'bulan',
          };
          $tierJumpLbl = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Product Catalog' : 'Daftar Produk',
            'rental' => $lang === 'en' ? 'Fleet & Rates' : 'Daftar Armada',
            'olahraga-urban' => $lang === 'en' ? 'Courts & Rates' : 'Daftar Lapangan',
            'laundry' => $lang === 'en' ? 'Service Packages' : 'Daftar Paket Laundry',
            'apartemen' => $lang === 'en' ? 'Unit Types' : 'Daftar Tipe Unit',
            default => $lang === 'en' ? 'Room Rates' : 'Daftar Harga Kamar',
          };
          $calcJumpLbl = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Order Estimate' : 'Estimasi Belanja',
            'rental' => $lang === 'en' ? 'Rental Estimator' : 'Hitung Tarif Rental',
            'olahraga-urban' => $lang === 'en' ? 'Session Estimate' : 'Hitung Sewa Lapangan',
            'laundry' => $lang === 'en' ? 'Laundry Estimate' : 'Estimasi Laundry',
            'homestay', 'penginapan' => $lang === 'en' ? 'Stay Estimator' : 'Hitung Biaya Menginap',
            default => $lang === 'en' ? 'Rent Calculator' : 'Hitung Total Sewa',
          };

          $propLatVal = ($prop['latitude'] ?? null) !== null && $prop['latitude'] !== '' ? (float)$prop['latitude'] : null;
          $propLngVal = ($prop['longitude'] ?? null) !== null && $prop['longitude'] !== '' ? (float)$prop['longitude'] : null;
          $hasExactCoords = ($propLatVal !== null && $propLngVal !== null);
          $mapsDirectUrl = sanitize_maps_url((string)($prop['maps_url'] ?? ''));
          if ($hasExactCoords) {
              $mapsDirectUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode(number_format($propLatVal, 7, '.', '') . ',' . number_format($propLngVal, 7, '.', ''));
          } elseif ($mapsDirectUrl === '') {
              $mapsDirectUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($prop['title'] . ' ' . $prop['landmark'] . ' ' . $prop['city']);
          }
        ?>
        <div class="kos-spec-strip" aria-label="<?= $lang === 'en' ? 'Listing specifications' : 'Spesifikasi utama' ?>">
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= $isCommerceMode ? ($lang === 'en' ? 'Service' : 'Jenis Layanan') : ($lang === 'en' ? 'Type' : 'Jenis Hunian') ?></span>
            <strong class="kos-spec-v"><?= e($kosGenderLabel) ?></strong>
          </div>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= $lang === 'en' ? 'Availability' : 'Ketersediaan' ?></span>
            <strong class="kos-spec-v <?= $roomsAvail > 0 ? 'is-ok' : 'is-full' ?>">
              <?php if ($roomsAvail > 0): ?><span class="avail-dot" aria-hidden="true"></span><?php endif; ?>
              <?= e($availText) ?>
            </strong>
          </div>
          <?php if ($isKosMode || $isAptMode): ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= $isAptMode ? ($lang === 'en' ? 'Utilities / IPL' : 'Listrik & IPL') : ($lang === 'en' ? 'Electricity' : 'Listrik') ?></span>
            <strong class="kos-spec-v"><?= e($elecLabel) ?></strong>
          </div>
          <?php endif; ?>
          <?php if ($showDepositSpec): ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= e($depositSpecLbl) ?></span>
            <strong class="kos-spec-v"><?= e($depositSpecVal) ?></strong>
          </div>
          <?php endif; ?>
          <?php if ($showMinSpec): ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= e($minSpecLbl) ?></span>
            <strong class="kos-spec-v"><?= $minStayMo ?> <?= e($minSpecUnit) ?></strong>
          </div>
          <?php endif; ?>
          <?php if ($roomSizeStr !== ''): ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= e($sizeSpecLbl) ?></span>
            <strong class="kos-spec-v"><?= e($roomSizeStr) ?></strong>
          </div>
          <?php endif; ?>
          <?php if ($curfewStr !== ''): ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= e($hoursSpecLbl) ?></span>
            <strong class="kos-spec-v"><?= e($curfewStr) ?></strong>
          </div>
          <?php endif; ?>
          <div class="kos-spec-item">
            <span class="kos-spec-k"><?= $lang === 'en' ? 'Platform Fee' : 'Biaya Layanan' ?></span>
            <strong class="kos-spec-v is-ok"><?= $lang === 'en' ? '0% · Direct Owner' : '0% Komisi · Langsung Pemilik' ?></strong>
          </div>
        </div>

        <div class="kos-quick-jump-row">
          <a class="btn btn-sm" href="<?= e($mapsDirectUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $hasExactCoords ? ($lang === 'en' ? 'Pinpoint Google Maps Route' : 'Rute Akurat Google Maps') : ($lang === 'en' ? 'Open in Google Maps' : 'Buka Rute Google Maps') ?></a>
          <?php if ($hasExactCoords): $coordPairStr = number_format($propLatVal, 6, '.', '') . ', ' . number_format($propLngVal, 6, '.', ''); ?>
            <button type="button" class="btn btn-sm" data-copy-link="<?= e($coordPairStr) ?>">GPS: <?= e($coordPairStr) ?></button>
          <?php endif; ?>
          <?php if (!empty($roomTiers)): ?>
          <a class="btn btn-sm" href="#daftarHargaKamar"><?= e($tierJumpLbl) ?></a>
          <?php endif; ?>
          <a class="btn btn-sm" href="#kalkulatorSewa"><?= e($calcJumpLbl) ?></a>
          <a class="btn btn-sm" href="#tanyaPemilik"><?= $lang === 'en' ? 'Direct Chat' : 'Tanya Langsung' ?></a>
        </div>


        <?php if (!empty($facilities)): ?>
        <div class="fac-list" style="margin-bottom:18px;">
          <?php foreach ($facilities as $fac): ?>
            <span class="fac-tag"><?= e($fac) ?></span>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div style="white-space:pre-line;font-size:.96rem;"><?= e($prop['description']) ?></div>

        <div style="margin-top:24px;">
          <h2 class="section-title" style="font-size:1.15rem;margin-bottom:8px;"><?= e(t('faq_title')) ?></h2>
          <details class="faq-item" open>
            <summary><?= $lang === 'en' ? 'What is the starting rate at ' . e($prop['title']) . '?' : 'Berapa tarif sewa di ' . e($prop['title']) . '?' ?></summary>
            <p><?= e(t('start_from')) ?> <?= e(format_rupiah((int)$prop['price_amount'])) ?> / <?= e($unitLabel) ?>.</p>
          </details>
          <details class="faq-item">
            <summary><?= $lang === 'en' ? 'Where is it located?' : 'Di mana lokasi dan patokan terdekatnya?' ?></summary>
            <p><?= e($prop['city']) ?>, <?= e($prop['province']) ?> · <?= e($prop['landmark']) ?>.</p>
          </details>
        </div>
      </div>

      <?php
        $calcTiers = [];
        if (!empty($roomTiers)) {
            foreach ($roomTiers as $rt) {
                $calcTiers[] = [
                    'name' => (string)$rt['tier_name'],
                    'size' => (string)$rt['room_size'],
                    'monthly' => (int)$rt['price_monthly'],
                    'daily' => (int)$rt['price_daily'],
                    'yearly' => (int)$rt['price_yearly'],
                    'left' => (int)$rt['rooms_left'],
                    'elec' => (string)$rt['electricity_note'],
                    'highlights' => (string)$rt['highlights'],
                ];
            }
        } else {
            $calcTiers[] = [
                'name' => $isNightlyMode ? ($lang === 'en' ? 'Main Unit / Room' : 'Unit / Kamar Utama') : ($isAptMode ? ($lang === 'en' ? 'Main Apartment Unit' : 'Unit Utama') : ($lang === 'en' ? 'Standard Room' : 'Kamar Standar')),
                'size' => $roomSizeStr,
                'monthly' => $isNightlyMode ? 0 : (int)$prop['price_amount'],
                'daily' => $isNightlyMode ? (int)$prop['price_amount'] : 0,
                'yearly' => 0,
                'left' => $roomsAvail,
                'elec' => $elecLabel,
                'highlights' => (string)($prop['facilities'] ?? ''),
            ];
        }
      ?>

      <?php if (!empty($roomTiers)): ?>
      <section class="panel" id="daftarHargaKamar" style="margin-top:20px;" aria-labelledby="roomTiersHeading">
        <?php
          $tierUnitShort = match ($propCatKey) {
            'oleh-oleh' => 'paket',
            'rental' => 'hari',
            'olahraga-urban' => 'jam',
            'laundry' => 'kg',
            'kos', 'apartemen' => $lang === 'en' ? 'month' : 'bulan',
            default => $lang === 'en' ? 'night' : 'malam',
          };
          $tierLeftNoun = match ($propCatKey) {
            'oleh-oleh' => 'stok',
            'rental' => 'unit',
            'olahraga-urban' => 'slot',
            'laundry' => 'kuota',
            'apartemen' => 'unit',
            default => 'kamar',
          };
          $tierHeadingText = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Available Souvenir Packages' : 'Pilihan Produk & Paket Tersedia',
            'rental' => $lang === 'en' ? 'Available Vehicles' : 'Pilihan Armada Tersedia',
            'olahraga-urban' => $lang === 'en' ? 'Courts & Session Rates' : 'Pilihan Lapangan & Tarif Main',
            'laundry' => $lang === 'en' ? 'Laundry Service Packages' : 'Pilihan Paket Laundry & Tarif',
            'apartemen' => $lang === 'en' ? 'Available Apartment Units' : 'Pilihan Tipe Unit Tersedia',
            default => $lang === 'en' ? 'Choose Your Room Type' : 'Pilihan Tipe Kamar Tersedia',
          };
        ?>
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <span class="pill pill-ok" style="margin-bottom:6px;"><?= e($tierJumpLbl) ?></span>
            <h2 id="roomTiersHeading" class="section-title" style="font-size:1.22rem;"><?= e($tierHeadingText) ?></h2>
            <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en' ? 'Select an option below to calculate your transparent estimate.' : 'Ketuk salah satu pilihan untuk menghitung estimasi biaya secara transparan di bawah.' ?></p>
          </div>
        </div>
        <div class="room-tier-grid">
          <?php foreach ($roomTiers as $idx => $rt): ?>
            <article class="room-tier-card<?= $idx === 0 ? ' is-selected' : '' ?>" data-tier-index="<?= $idx ?>">
              <div class="room-tier-head">
                <div>
                  <h3><?= e((string)$rt['tier_name']) ?></h3>
                  <div class="room-tier-meta">
                    <?php if (!empty($rt['room_size'])): ?><span><?= e((string)$rt['room_size']) ?></span><?php endif; ?>
                    <?php if (!empty($rt['electricity_note']) && !$isLodgingNightly): ?><span><?= e((string)$rt['electricity_note']) ?></span><?php endif; ?>
                    <span class="<?= (int)$rt['rooms_left'] > 0 ? 'is-ok' : 'is-full' ?>">
                      <?= (int)$rt['rooms_left'] > 0
                        ? ($lang === 'en' ? (int)$rt['rooms_left'] . ' available' : 'Tersedia ' . (int)$rt['rooms_left'] . ' ' . $tierLeftNoun)
                        : ($lang === 'en' ? 'Full' : 'Penuh') ?>
                    </span>
                  </div>
                </div>
                <div class="room-tier-price">
                  <?php if (($isKosMode || $isAptMode) && (int)$rt['price_monthly'] > 0): ?>
                    <strong><?= e(format_rupiah((int)$rt['price_monthly'])) ?></strong>
                    <small>/ <?= e($tierUnitShort) ?></small>
                  <?php elseif ((int)$rt['price_daily'] > 0): ?>
                    <strong><?= e(format_rupiah((int)$rt['price_daily'])) ?></strong>
                    <small>/ <?= e($tierUnitShort) ?></small>
                  <?php elseif ((int)$rt['price_monthly'] > 0): ?>
                    <strong><?= e(format_rupiah((int)$rt['price_monthly'])) ?></strong>
                    <small>/ <?= $lang === 'en' ? 'month' : 'bulan' ?></small>
                  <?php endif; ?>
                </div>
              </div>
              <?php if (!empty($rt['highlights'])): ?>
                <p class="room-tier-desc"><?= e((string)$rt['highlights']) ?></p>
              <?php endif; ?>
              <?php if ((int)$rt['price_daily'] > 0 || (int)$rt['price_yearly'] > 0): ?>
              <div class="room-tier-alt-prices">
                <?php if ((int)$rt['price_daily'] > 0): ?><span><?= $lang === 'en' ? 'Daily:' : 'Harian:' ?> <strong><?= e(format_rupiah((int)$rt['price_daily'])) ?></strong></span><?php endif; ?>
                <?php if ((int)$rt['price_yearly'] > 0): ?><span><?= $lang === 'en' ? 'Yearly:' : 'Tahunan:' ?> <strong><?= e(format_rupiah((int)$rt['price_yearly'])) ?></strong></span><?php endif; ?>
              </div>
              <?php endif; ?>
              <button type="button" class="btn btn-sm btn-primary" data-select-tier="<?= $idx ?>"><?= $lang === 'en' ? 'Calculate & Pick This Room' : 'Hitung & Pilih Tipe Ini' ?></button>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <section class="panel rent-calc-panel" id="kalkulatorSewa" style="margin-top:20px;" aria-labelledby="rentCalcHeading"
        data-rent-calc
        data-prop-title="<?= e((string)$prop['title']) ?>"
        data-owner-name="<?= e((string)$prop['owner_name']) ?>"
        data-wa-digits="<?= e($waDigits) ?>"
        data-deposit="<?= $depositAmt ?>"
        data-calc-mode="<?= $isNightlyMode ? 'nightly' : 'monthly' ?>"
        data-calc-unit="<?= e(match ($propCatKey) { 'oleh-oleh' => 'paket', 'rental' => 'hari', 'olahraga-urban' => 'jam', 'laundry' => 'kg', 'kos', 'apartemen' => 'bulan', default => 'malam' }) ?>"
        data-calc-noun="<?= e(match ($propCatKey) { 'oleh-oleh' => 'Estimasi belanja', 'rental' => 'Tarif rental', 'olahraga-urban' => 'Biaya sewa lapangan', 'laundry' => 'Estimasi laundry', 'homestay', 'penginapan' => 'Biaya menginap', default => 'Biaya sewa' }) ?>"
        data-tiers="<?= e(json_encode($calcTiers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">
        <?php
          $calcSelectLbl = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Choose Package' : 'Pilih Produk / Paket',
            'rental' => $lang === 'en' ? 'Choose Vehicle' : 'Pilih Armada',
            'olahraga-urban' => $lang === 'en' ? 'Choose Court / Session' : 'Pilih Lapangan / Paket',
            'laundry' => $lang === 'en' ? 'Choose Laundry Package' : 'Pilih Paket Laundry',
            'apartemen' => $lang === 'en' ? 'Unit Type' : 'Pilih Tipe Unit',
            default => $lang === 'en' ? 'Room Type' : 'Pilih Tipe Kamar',
          };
          $calcQtyLbl = match ($propCatKey) {
            'oleh-oleh' => $lang === 'en' ? 'Quantity (Packages)' : 'Jumlah Paket',
            'rental' => $lang === 'en' ? 'Rental Duration' : 'Durasi Sewa (Hari)',
            'olahraga-urban' => $lang === 'en' ? 'Session Duration' : 'Durasi Main (Jam)',
            'laundry' => $lang === 'en' ? 'Estimated Weight / Qty' : 'Perkiraan Berat / Paket',
            'homestay', 'penginapan' => $lang === 'en' ? 'Number of Nights' : 'Lama Menginap',
            default => $lang === 'en' ? 'Stay Duration' : 'Durasi Sewa',
          };
          $calcOptUnit = match ($propCatKey) {
            'oleh-oleh' => 'pkt',
            'rental' => 'hari',
            'olahraga-urban' => 'jam',
            'laundry' => 'kg',
            'kos', 'apartemen' => 'bln',
            default => 'mlm',
          };
          $calcPills = match ($propCatKey) {
            'oleh-oleh' => [[1,'1 Pkt'],[2,'2 Pkt'],[5,'5 Pkt'],[10,'10 Pkt']],
            'rental' => [[1,'1 Hari'],[2,'2 Hari'],[3,'3 Hari'],[7,'7 Hari']],
            'olahraga-urban' => [[1,'1 Jam'],[2,'2 Jam'],[3,'3 Jam'],[4,'4 Jam']],
            'laundry' => [[3,'3 Kg'],[5,'5 Kg'],[10,'10 Kg'],[15,'15 Kg']],
            'homestay', 'penginapan' => [[1,'1 Mlm'],[2,'2 Mlm'],[3,'3 Mlm'],[7,'7 Mlm']],
            default => [[1,'1 Bln'],[3,'3 Bln'],[6,'6 Bln'],[12,'12 Bln']],
          };
        ?>
        <div class="section-head" style="margin-bottom:12px;">
          <div>
            <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Zero Hidden Fees · 0% Commission' : 'Transparan · 0% Biaya Komisi' ?></span>
            <h2 id="rentCalcHeading" class="section-title" style="font-size:1.22rem;"><?= e($calcJumpLbl) ?></h2>
          </div>
        </div>
        <div class="rent-calc-controls">
          <div>
            <label class="stat-label" for="calcTierSelect" style="display:block;margin-bottom:6px;"><?= e($calcSelectLbl) ?></label>
            <select id="calcTierSelect" class="select">
              <?php foreach ($calcTiers as $idx => $ct):
                $optRate = $isNightlyMode ? ((int)$ct['daily'] > 0 ? (int)$ct['daily'] : (int)$ct['monthly']) : (int)$ct['monthly'];
              ?>
                <option value="<?= $idx ?>"><?= e($ct['name']) ?> (<?= e(format_rupiah($optRate)) ?>/<?= e($calcOptUnit) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <span class="stat-label" style="display:block;margin-bottom:6px;"><?= e($calcQtyLbl) ?></span>
            <div class="dur-pill-group" role="group" aria-label="<?= e($calcQtyLbl) ?>">
              <?php foreach ($calcPills as $pi => $cp): ?>
                <button type="button" class="dur-pill<?= $pi === 0 ? ' is-active' : '' ?>" data-calc-months="<?= (int)$cp[0] ?>"><?= e($cp[1]) ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <div class="rent-calc-summary">
          <div class="rent-calc-row">
            <span id="calcBaseLabel"><?= $lang === 'en' ? 'Room rent (1 month)' : 'Biaya sewa kamar (1 bulan)' ?></span>
            <strong id="calcBaseVal"><?= e(format_rupiah((int)$calcTiers[0]['monthly'])) ?></strong>
          </div>
          <div class="rent-calc-row">
            <span><?= $lang === 'en' ? 'Refundable deposit' : 'Uang jaminan / deposit' ?></span>
            <strong id="calcDepositVal"><?= $depositAmt > 0 ? e(format_rupiah($depositAmt)) : 'Rp 0' ?></strong>
          </div>
          <div class="rent-calc-row">
            <span><?= $lang === 'en' ? 'VIST platform fee' : 'Biaya admin / komisi VIST' ?></span>
            <strong style="color:var(--ok);">Rp 0 (Gratis)</strong>
          </div>
          <div class="rent-calc-row is-total">
            <span><?= $lang === 'en' ? 'Estimated Move-in Total' : 'Estimasi Total Bayar Awal' ?></span>
            <strong id="calcTotalVal"><?= e(format_rupiah((int)$calcTiers[0]['monthly'] + $depositAmt)) ?></strong>
          </div>
        </div>
        <div class="rent-calc-actions">
          <a id="calcWaBtn" class="btn btn-wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-track="<?= (int)$prop['id'] ?>"><?= $lang === 'en' ? 'Ask Owner via WhatsApp' : 'Tanya Rincian Ini via WhatsApp' ?></a>
          <button type="button" id="calcChatBtn" class="btn btn-primary"><?= $lang === 'en' ? 'Send to Direct Chat' : 'Kirim ke Chat Langsung VIST' ?></button>
        </div>
      </section>

    </div>

    <aside class="panel sticky-box">
      <div class="stat-label"><?= e(t('start_from')) ?></div>
      <div class="price" style="font-size:1.75rem;margin:4px 0 14px;">
        <?= e(format_rupiah((int)$prop['price_amount'])) ?> <small>/ <?= e($unitLabel) ?></small>
      </div>
      <?php if (in_array(strtolower((string)$unitLabel), ['bulan', 'month'], true) && (int)$prop['price_amount'] >= 30000): ?>
        <div class="vist-daily-equiv">
          <?= $lang === 'en' ? 'Approx. ' : 'Setara ' ?><?= e(format_rupiah((int)round(((int)$prop['price_amount']) / 30))) ?> / <?= $lang === 'en' ? 'day' : 'hari' ?>
        </div>
      <?php endif; ?>

      <ul class="vist-reassurance-list" aria-label="<?= $lang === 'en' ? 'Transparency highlights' : 'Jaminan transparansi VIST' ?>">
        <li><span class="vist-reassurance-dot" aria-hidden="true">✓</span><span><?= $lang === 'en' ? 'Rp 0 VIST commission - direct owner pricing' : 'Rp 0 komisi VIST, harga langsung dari pemilik' ?></span></li>
        <li><span class="vist-reassurance-dot" aria-hidden="true">✓</span><span><?= $lang === 'en' ? 'Free to ask and inspect before any payment' : 'Bebas tanya dan survei dulu tanpa komitmen bayar' ?></span></li>
        <li><span class="vist-reassurance-dot" aria-hidden="true">✓</span><span><?= $lang === 'en' ? 'Transparent cost comparison with no hidden fees' : 'Rincian biaya transparan tanpa biaya tersembunyi' ?></span></li>
      </ul>

      <div class="vist-quick-ask-row" role="group" aria-label="<?= $lang === 'en' ? 'Quick question topics' : 'Pilihan pertanyaan cepat' ?>">
        <?php
          $qChips = $lang === 'en'
            ? ['Check availability', 'Ask full cost details', 'Schedule a visit']
            : ['Tanya ketersediaan', 'Cek rincian biaya', 'Jadwalkan survei'];
        ?>
        <?php foreach ($qChips as $qc): ?>
          <button type="button" class="vist-quick-chip" data-quick-ask="<?= e($qc) ?>"><?= e($qc) ?></button>
        <?php endforeach; ?>
      </div>

      <div style="margin-bottom:14px;">
        <label for="surveyDateInput" class="stat-label" style="display:block;margin-bottom:6px;"><?= e(t('survey_label')) ?></label>
        <input id="surveyDateInput" class="input" type="date">
      </div>

      <a class="btn btn-wa" style="width:100%;margin-bottom:10px;" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-track="<?= (int)$prop['id'] ?>">
        <?= e(t('wa_cta')) ?>
      </a>
      <a class="btn btn-primary" style="width:100%;margin-bottom:10px;" href="#tanyaPemilik">
        <?= $lang === 'en' ? 'Direct Chat & Schedule Viewing' : 'Chat Langsung & Ajukan Survei' ?>
      </a>
            <button type="button" class="btn" style="width:100%;" data-fav-btn="<?= (int)$prop['id'] ?>"><?= e(t('save_fav')) ?></button>

      <?php
        $shareText = $prop['title'] . ' di ' . $prop['city'] . ' - ' . format_rupiah((int)$prop['price_amount']) . ' / ' . $unitLabel;
        $encUrl = rawurlencode($shareUrl);
        $encText = rawurlencode($shareText);
      ?>
      <div class="social-share-box">
        <div class="stat-label" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Share this stay' : 'Bagikan Hunian Ini' ?></div>
        <div class="social-share-row">
          <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode($shareText . ' ' . $shareUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?>">WhatsApp</a>
          <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Facebook' : 'Bagikan ke Facebook' ?>">Facebook</a>
          <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= $encText ?>&amp;url=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on X' : 'Bagikan ke X' ?>">X</a>
          <a class="social-pill" href="https://t.me/share/url?url=<?= $encUrl ?>&amp;text=<?= $encText ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Telegram' : 'Bagikan ke Telegram' ?>">Telegram</a>
          <button type="button" class="social-pill" data-copy-link="<?= e($shareUrl) ?>"><?= $lang === 'en' ? 'Copy Link' : 'Salin Tautan' ?></button>
          <button type="button" class="social-pill" data-native-share data-share-title="<?= e($prop['title']) ?>" data-share-text="<?= e($shareText) ?>" data-share-url="<?= e($shareUrl) ?>"><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></button>
        </div>
      </div>

      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line);font-size:.84rem;color:var(--muted);">
        <div><?= e(t('host_label')) ?>: <strong style="color:var(--ink);"><?= e($prop['owner_name']) ?></strong></div>
        <div style="margin-top:4px;"><?= e(t('safety_tip')) ?></div>
        <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--line);display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:.76rem;">
          <a href="/disclaimer" style="text-decoration:underline;"><?= $lang === 'en' ? 'Safety Guide' : 'Panduan Aman' ?></a>
          <a href="/laporkan?ref=<?= e($prop['slug']) ?>" style="color:var(--accent);text-decoration:underline;"><?= $lang === 'en' ? 'Report Listing' : 'Laporkan Iklan Ini' ?></a>
        </div>
      </div>
    </aside>
  </div>

  <?php if ($propYtId !== null): ?>
  <section class="section yt-tour-section" id="videoTurProperti" aria-labelledby="ytTourHeading">
    <div class="section-head" style="margin-bottom:12px;">
      <div>
        <span class="pill pill-accent" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Pro Property Video Tour' : 'Video Tur Properti · Paket Pro' ?></span>
        <h2 id="ytTourHeading" class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Watch Video Tour' : 'Lihat Video Tur Lokasi & Kamar' ?></h2>
        <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en' ? 'Click play to load the YouTube tour on demand (privacy-enhanced, zero page slowdown).' : 'Klik tombol putar untuk menonton video YouTube langsung tanpa memperlambat halaman.' ?></p>
      </div>
    </div>
    <div class="yt-facade" data-yt-id="<?= e($propYtId) ?>" data-yt-title="<?= e($prop['title']) ?>">
      <img src="https://i.ytimg.com/vi/<?= e($propYtId) ?>/hqdefault.jpg" alt="<?= e(($lang === 'en' ? 'Video tour of ' : 'Cuplikan video tur ') . $prop['title']) ?>" loading="lazy" decoding="async" width="800" height="500">
      <button type="button" class="yt-play-btn" aria-label="<?= e(($lang === 'en' ? 'Play YouTube video tour for ' : 'Putar video tur YouTube ') . $prop['title']) ?>">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
        <span><?= $lang === 'en' ? 'Play Video Tour' : 'Putar Video Tur' ?></span>
      </button>
    </div>
  </section>
  <?php endif; ?>

  <section class="section inq-panel" id="tanyaPemilik" aria-labelledby="tanyaPemilikHeading">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Private Inquiry · Guest & Owner Only' : 'Pesan Pribadi · Hanya Anda & Pemilik' ?></span>
        <h2 id="tanyaPemilikHeading" class="section-title" style="font-size:1.25rem;"><?= $lang === 'en' ? 'Message the Property Owner Privately' : 'Tanya Langsung ke Pemilik Properti' ?></h2>
        <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en'
          ? 'Ask about room availability, survey schedules, or monthly rates. Your WhatsApp number and chat stay private.'
          : 'Tanyakan ketersediaan kamar, jadwal survei lokasi, atau rincian biaya. Nomor WhatsApp dan isi pesan Anda bersifat pribadi serta tidak tampil di publik.' ?></p>
      </div>
    </div>

    <?php if ($inqOk !== ''): ?><div class="alert alert-ok" role="status"><?= e($inqOk) ?></div><?php endif; ?>
    <?php if ($inqErr !== ''): ?><div class="alert alert-err" role="alert"><?= e($inqErr) ?></div><?php endif; ?>

    <?php if ($activeInquiry !== null):
      $privateThreadUrl = $canonical . '?pesan=' . rawurlencode((string)$activeInquiry['thread_token']) . '#tanyaPemilik';
      $inqSt = (string)$activeInquiry['status'];
      $inqStLbl = match ($inqSt) {
          'replied' => $lang === 'en' ? 'Owner Replied' : 'Sudah Dibalas Pemilik',
          'closed' => $lang === 'en' ? 'Completed' : 'Selesai',
          default => $lang === 'en' ? 'Waiting for Owner Reply' : 'Menunggu Balasan Pemilik',
      };
    ?>
    <div class="inq-card">
      <div class="inq-card-head">
        <div>
          <strong><?= e((string)$activeInquiry['guest_name']) ?></strong>
          <span class="inq-meta-line">
            <?php if (!empty($activeInquiry['checkin_date'])): ?><?= $lang === 'en' ? 'Planned check-in: ' : 'Rencana masuk: ' ?><?= e((string)$activeInquiry['checkin_date']) ?> · <?php endif; ?>
            <?= e($inqDurations[(string)$activeInquiry['stay_duration']] ?? (string)$activeInquiry['stay_duration']) ?>
          </span>
        </div>
        <span class="pill<?= $inqSt === 'replied' ? ' pill-ok' : '' ?>"><?= e($inqStLbl) ?></span>
      </div>

      <div class="inq-thread" aria-live="polite">
        <?php foreach ($activeInquiry['messages'] as $msg):
          $isOwnerMsg = ($msg['sender_role'] ?? '') === 'owner';
        ?>
        <div class="inq-bubble <?= $isOwnerMsg ? 'is-owner' : 'is-guest' ?>">
          <div class="inq-bubble-meta">
            <strong><?= e((string)$msg['sender_name']) ?><?= $isOwnerMsg ? ($lang === 'en' ? ' (Owner)' : ' (Pemilik)') : '' ?></strong>
            <time datetime="<?= e((string)$msg['created_at']) ?>"><?= e(format_date_indo((string)$msg['created_at'])) ?></time>
          </div>
          <p><?= nl2br(e((string)$msg['body'])) ?></p>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="inq-privacy-bar">
        <span><?= $lang === 'en' ? 'Bookmark or copy this private link to read owner replies later:' : 'Salin tautan ruang pesan pribadi ini agar Anda bisa mengecek balasan pemilik nanti:' ?></span>
        <button type="button" class="btn btn-sm" data-copy-link="<?= e($privateThreadUrl) ?>"><?= $lang === 'en' ? 'Copy Private Link' : 'Salin Tautan Pribadi' ?></button>
      </div>

      <?php if ($inqSt !== 'closed'): ?>
      <form method="post" action="<?= e($canonical) ?>#tanyaPemilik" class="inq-reply-form"<?= !empty($inqOk) ? ' data-submit-success="1"' : '' ?>>
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <input type="hidden" name="act" value="guest_reply_inquiry">
        <input type="hidden" name="thread_token" value="<?= e((string)$activeInquiry['thread_token']) ?>">
        <label class="stat-label" for="guestReplyBody"><?= $lang === 'en' ? 'Send a follow-up message' : 'Kirim pesan lanjutan ke pemilik' ?></label>
        <div class="inq-reply-row">
          <textarea id="guestReplyBody" class="textarea" name="reply_message" rows="2" maxlength="1000" required placeholder="<?= $lang === 'en' ? 'Write your follow-up question...' : 'Tulis pertanyaan lanjutan Anda di sini...' ?>"></textarea>
          <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Send Reply' : 'Kirim Balasan' ?></button>
        </div>
      </form>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <form method="post" action="<?= e($canonical) ?>#tanyaPemilik" class="inq-card inq-form"<?= !empty($inqOk) ? ' data-submit-success="1"' : '' ?>>
      <?= csrf_field() ?>
      <?= honeypot_field() ?>
      <input type="hidden" name="act" value="create_inquiry">
      <div class="inq-form-grid">
        <div>
          <label class="stat-label" for="inqGuestName"><?= $lang === 'en' ? 'Your Name' : 'Nama Anda' ?> *</label>
          <input id="inqGuestName" class="input" type="text" name="guest_name" maxlength="80" autocomplete="name" required placeholder="<?= $lang === 'en' ? 'Example: Budi Santoso' : 'Contoh: Budi Santoso' ?>">
        </div>
        <div>
          <label class="stat-label" for="inqGuestWa"><?= $lang === 'en' ? 'Active WhatsApp Number' : 'Nomor WhatsApp Aktif' ?> *</label>
          <input id="inqGuestWa" class="input" type="tel" name="guest_whatsapp" maxlength="20" autocomplete="tel" required placeholder="0812xxxxxxxx">
        </div>
        <div>
          <label class="stat-label" for="inqCheckin"><?= $lang === 'en' ? 'Planned Move-in / Survey Date' : 'Rencana Tanggal Masuk / Survei' ?></label>
          <input id="inqCheckin" class="input" type="date" name="checkin_date">
        </div>
        <div>
          <label class="stat-label" for="inqDuration"><?= $lang === 'en' ? 'Estimated Stay Duration' : 'Perkiraan Lama Sewa / Inap' ?></label>
          <select id="inqDuration" class="select" name="stay_duration">
            <?php foreach ($inqDurations as $dk => $dl): ?>
              <option value="<?= e($dk) ?>"><?= e($dl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="stat-label" for="inqMessage"><?= $lang === 'en' ? 'Private Message to Owner' : 'Pesan Pribadi untuk Pemilik' ?> *</label>
        <?php
            $quickPrompts = $isNightlyMode ? [
              ['label' => $lang === 'en' ? 'Available dates?' : 'Tanggal masih tersedia?', 'msg' => $lang === 'en' ? 'Hello, is this stay available for my chosen check-in date?' : 'Halo, apakah unit masih tersedia untuk tanggal menginap yang saya pilih?'],
              ['label' => $lang === 'en' ? 'Max guests?' : 'Kapasitas tamu?', 'msg' => $lang === 'en' ? 'How many guests can stay and is it suitable for families/groups?' : 'Halo, maksimal muat berapa tamu dan apakah cocok untuk keluarga/rombongan?'],
              ['label' => $lang === 'en' ? 'Parking & breakfast?' : 'Parkir & sarapan?', 'msg' => $lang === 'en' ? 'Is car parking available and is breakfast included?' : 'Halo, apakah tersedia parkir mobil dan sarapan pagi?'],
              ['label' => $lang === 'en' ? 'Check-in time?' : 'Jam check-in?', 'msg' => $lang === 'en' ? 'Can I request early check-in or late check-out?' : 'Halo, apakah bisa check-in lebih awal atau check-out lebih malam?'],
            ] : ($isAptMode ? [
              ['label' => $lang === 'en' ? 'Unit available?' : 'Unit masih tersedia?', 'msg' => $lang === 'en' ? 'Hello, is this apartment unit still available to rent?' : 'Halo, apakah unit apartemen ini masih tersedia untuk disewa?'],
              ['label' => $lang === 'en' ? 'Full furnished?' : 'Sudah full furnished?', 'msg' => $lang === 'en' ? 'Is the unit fully furnished and ready to move in?' : 'Halo, apakah unit sudah full furnished dan siap huni?'],
              ['label' => $lang === 'en' ? 'IPL included?' : 'Termasuk IPL?', 'msg' => $lang === 'en' ? 'Does the monthly rate include IPL / maintenance fee?' : 'Halo, apakah tarif sewa sudah termasuk biaya IPL dan parkir?'],
              ['label' => $lang === 'en' ? 'Schedule viewing?' : 'Jadwalkan viewing?', 'msg' => $lang === 'en' ? 'Can I schedule a unit viewing this week?' : 'Halo, apakah boleh jadwalkan survei/viewing unit minggu ini?'],
            ] : [
              ['label' => $lang === 'en' ? 'Room available?' : 'Kamar masih kosong?', 'msg' => $lang === 'en' ? 'Hello, is a room still available for next month?' : 'Halo, apakah kamar masih tersedia untuk bulan ini atau bulan depan?'],
              ['label' => $lang === 'en' ? 'Schedule viewing?' : 'Bisa survei lokasi?', 'msg' => $lang === 'en' ? 'Can I schedule a location viewing this week?' : 'Halo, apakah boleh jadwalkan survei lokasi minggu ini?'],
              ['label' => $lang === 'en' ? 'Electricity & WiFi?' : 'Termasuk listrik & WiFi?', 'msg' => $lang === 'en' ? 'Does the monthly rate include electricity and WiFi?' : 'Halo, apakah tarif bulanan sudah termasuk listrik dan WiFi?'],
              ['label' => $lang === 'en' ? 'Long-stay discount?' : 'Diskon 6/12 bulan?', 'msg' => $lang === 'en' ? 'Is there a discount for 6 or 12 months upfront?' : 'Halo, apakah ada potongan harga untuk sewa 6 atau 12 bulan?'],
            ]);
          ?>
          <div class="inq-quick-chips" aria-label="<?= $lang === 'en' ? 'Quick questions' : 'Pertanyaan cepat' ?>">
            <?php foreach ($quickPrompts as $qp): ?>
              <button type="button" class="chip" data-quick-msg="<?= e($qp['msg']) ?>"><?= e($qp['label']) ?></button>
            <?php endforeach; ?>
          </div>
          <textarea id="inqMessage" class="textarea" name="inquiry_message" rows="3" maxlength="1000" required placeholder="<?= $lang === 'en' ? 'Hello, is this room available for next month? Can I schedule a viewing?' : 'Halo, apakah kamar ini masih tersedia untuk bulan depan? Apakah boleh survei lokasi?' ?>"></textarea>
      </div>
      <div class="inq-form-foot">
        <span class="stat-label"><?= $lang === 'en' ? 'Protected against spam · Delivered directly to the owner dashboard.' : 'Dilindungi dari spam · Terkirim langsung ke dashboard pribadi pemilik.' ?></span>
        <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Send Private Message' : 'Kirim Pesan Pribadi' ?> →</button>
      </div>
    </form>
    <?php endif; ?>
  </section>

  <?php if (!empty($related)): ?>
  <section class="section" style="margin-top:24px;">
    <div class="section-head">
      <h2 class="section-title"><?= e(t('related_title')) ?></h2>
    </div>
    <div class="grid-3">
      <?php foreach ($related as $r):
        $rCover = !empty($r['cover_photo']) ? '/' . ltrim((string)$r['cover_photo'], '/') : seo_category_default_cover((string)($r['category'] ?? ''), (int)($r['id'] ?? 0));
      ?>
      <article class="card">
        <a class="card-media" href="/properti/<?= e($r['slug']) ?>">
          <img src="<?= e($rCover) ?>" alt="<?= e($r['title']) ?>" loading="lazy" decoding="async" width="800" height="500">
        </a>
        <div class="card-body">
          <div class="card-loc"><?= e($r['city']) ?> · <?= e($r['landmark']) ?></div>
          <h3 class="card-title"><a href="/properti/<?= e($r['slug']) ?>"><?= e($r['title']) ?></a></h3>
          <div class="card-foot">
            <div class="price"><?= e(format_rupiah((int)$r['price_amount'])) ?> <small>/ <?= e(seo_unit_label((string)$r['price_unit'])) ?></small></div>
            <a class="btn btn-sm" href="/properti/<?= e($r['slug']) ?>"><?= e(t('btn_detail')) ?></a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?= vist_render_menu_story_outro('properti', isset($lang) ? (string)$lang : 'id') ?>
</main>

<?= render_site_footer($lang, $cfg ?? []) ?>

<div class="mobile-bar">
  <div>
    <div class="stat-label"><?= e(t('start_from')) ?></div>
    <div class="price"><?= e(format_rupiah((int)$prop['price_amount'])) ?><small>/<?= e($unitLabel) ?></small></div>
  </div>
  <div style="display:flex;gap:8px;align-items:center;">
    <a class="btn btn-sm" href="#tanyaPemilik"><?= $lang === 'en' ? 'Chat' : 'Tanya' ?></a>
    <a class="btn btn-wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-track="<?= (int)$prop['id'] ?>"><?= e(t('wa_short')) ?></a>
  </div>
</div>

<div id="lightboxModal" class="modal-backdrop hidden">
  <img id="lightboxImg" class="lightbox-img" decoding="async" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==" alt="Pratinjau foto properti" width="800" height="500">
</div>

<script src="/assets/app.js?v=117" defer></script>
<script src="/assets/hero-story.js?v=6" defer></script>
</body>
</html>
