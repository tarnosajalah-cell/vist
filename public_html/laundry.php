<?php
declare(strict_types=1);

$ldCoreFile = dirname(__DIR__) . '/app_core/laundry_hub.php';
if (is_file($ldCoreFile)) {
    require_once $ldCoreFile;
} else {
    require_once __DIR__ . '/inc_laundry_hub.php';
}
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/i18n.php';

boot_security();
$lang = current_lang();
$base = seo_base_url();
$user = current_user();
$csrfToken = csrf_token();
$catalog = laundry_hub_catalog();
$tiers = laundry_hub_service_tiers();

$reqSlug = strtolower(trim((string)($_GET['outlet'] ?? '')));
$activeOutlet = laundry_hub_find_outlet($reqSlug) ?? $catalog[0];

$todayDt = new DateTimeImmutable('today', laundry_tz());
$todayIso = $todayDt->format('Y-m-d');
$maxIso = $todayDt->modify('+30 days')->format('Y-m-d');
$initialSchedule = [
    'outlet_slug' => $activeOutlet['slug'],
    'date' => $todayIso,
    'couriers' => (int)$activeOutlet['couriers'],
    'summary' => ['available' => 0, 'booked' => 0, 'total_couriers' => (int)$activeOutlet['couriers']],
    'slots' => [],
    'waitlist' => [],
    'reviews' => [],
    'rating_avg' => 4.9,
    'rating_count' => 0,
];
try {
    $pdo = db();
    ensure_laundry_tables($pdo);
    $initialSchedule = laundry_get_schedule($pdo, $activeOutlet, $todayIso);
} catch (Throwable $e) {
    error_log('VIST laundry.php fallback: ' . $e->getMessage());
}

$pageTitle = $lang === 'en'
    ? 'Professional Laundry & Scheduled Pickup Delivery | VIST Indonesia'
    : 'Tempat Laundry Profesional & Jemput-Antar Terjadwal | VIST Indonesia';
$pageDesc = $lang === 'en'
    ? 'Book express laundry, ISO 3758 dry cleaning, sneaker spa, bedding, villa linen, and hypoallergenic baby wash across Indonesia with zero-conflict scheduled pickup and delivery.'
    : 'Pesan laundry express, dry clean ISO 3758, cuci sepatu, bedcover, linen villa, dan cuci bayi hipoalergenik di Indonesia dengan jadwal jemput-antar otomatis anti-bentrok.';
$canonicalUrl = $base . '/laundry' . ($reqSlug !== '' && $reqSlug === $activeOutlet['slug'] ? '/' . $activeOutlet['slug'] : '');
$ogImg = $base . $activeOutlet['cover'];

$schemas = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'name' => $lang === 'en' ? 'VIST Curated Laundry Hubs' : 'Direktori Tempat Laundry Profesional VIST',
        'numberOfItems' => count($catalog),
        'itemListElement' => array_map(static function (array $o, int $idx) use ($base): array {
            return [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'item' => [
                    '@type' => 'DryCleaningOrLaundry',
                    'name' => $o['name'],
                    'url' => $base . '/laundry/' . $o['slug'],
                    'image' => $base . $o['cover'],
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $o['address'],
                        'addressLocality' => $o['city'],
                        'addressCountry' => 'ID',
                    ],
                    'priceRange' => 'IDR ' . number_format((int)$o['price_per_kg'], 0, ',', '.') . '/kg',
                ],
            ];
        }, $catalog, array_keys($catalog)),
    ],
];

$catFilters = [
    ['key' => 'all', 'label' => $lang === 'en' ? 'All Outlets (8)' : 'Semua Outlet (8)'],
    ['key' => 'dryclean', 'label' => 'Express & Dry Clean'],
    ['key' => 'kiloan', 'label' => $lang === 'en' ? 'Daily Kilo & Kos' : 'Kiloan & Kos'],
    ['key' => 'shoes', 'label' => $lang === 'en' ? 'Shoes & Bags' : 'Sepatu & Tas'],
    ['key' => 'bedding', 'label' => $lang === 'en' ? 'Bedding & Rugs' : 'Bedcover & Karpet'],
    ['key' => 'linen', 'label' => 'Villa & Linen'],
    ['key' => 'baby', 'label' => 'Baby & Sensitive'],
];

$prefillName = is_array($user) && !empty($user['name']) ? (string)$user['name'] : '';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $pageTitle,
    'description' => $pageDesc,
    'canonical' => $canonicalUrl,
    'image' => $ogImg,
    'type' => 'website',
    'schemas' => $schemas,
]) ?>
<meta name="csrf-token" content="<?= e($csrfToken) ?>">
</head>
<body class="has-bottom-nav us-page">
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Langsung ke konten utama' ?></a>

<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span>VIST</span>
      <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
    </a>
    <nav class="nav-actions" aria-label="<?= $lang === 'en' ? 'Primary navigation' : 'Navigasi utama' ?>">
      <a class="btn btn-sm" href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a>
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
      <a class="btn btn-primary btn-sm" href="<?= $user ? '/dashboard' : '/masuk' ?>"><?= $user ? e(t('btn_dashboard')) : ($lang === 'en' ? 'Sign In' : 'Masuk') ?></a>
    </nav>
  </div>
</header>

<main id="mainContent" class="container us-main">
  <nav class="search-tabs us-subnav-tabs" aria-label="<?= $lang === 'en' ? 'VIST Services' : 'Layanan VIST' ?>">
    <a class="search-tab" href="/"><?= $lang === 'en' ? 'All Stays' : 'Beranda' ?></a>
    <a class="search-tab" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
    <a class="search-tab active" href="/laundry" aria-current="page">Laundry</a>
    <a class="search-tab" href="/artikel"><?= $lang === 'en' ? 'Journal' : 'Jurnal' ?></a>
  </nav>
  <section class="us-hero" aria-labelledby="ldHeroTitle">
    <div class="us-hero-copy">
      <div class="us-kicker">
        <span class="us-iso-tag">ISO 3758 · TEXTILE CARE</span>
        <span class="us-iso-tag">ISO 8601 · AUTO PICKUP &amp; DELIVERY</span>
        <span class="us-iso-tag">1 MESIN 1 PELANGGAN</span>
      </div>
      <h1 id="ldHeroTitle" class="us-title">
        <?= $lang === 'en'
            ? 'Professional Laundry.<br>Auto-Scheduled Pickup &amp; Delivery.'
            : 'Tempat Laundry Profesional.<br>Jemput &amp; Pengantaran Auto-Terjadwal.' ?>
      </h1>
      <p class="us-lead">
        <?= $lang === 'en'
            ? 'Schedule express wash, ISO 3758 dry cleaning, sneaker spa, bedding, villa linens, and hypoallergenic baby care with atomic courier slot locking, automatic return-delivery calculation, 5-stage tracking, and dual-event .ICS calendar pass.'
            : 'Jadwalkan cuci express, dry clean standar ISO 3758, spa sepatu, bedcover, linen villa, hingga cuci bayi hipoalergenik dengan penjadwalan kurir terjadwal anti-bentrok, estimasi waktu antar otomatis, pelacakan 5 tahap, dan kalender .ICS dua arah.' ?>
      </p>
      <div class="us-hero-actions">
        <a class="btn btn-primary" href="#ldSchedulerSection"><?= $lang === 'en' ? 'Book Pickup Courier Now' : 'Jadwalkan Kurir Jemput' ?></a>
        <button type="button" class="btn" id="ldOpenLookupBtn"><?= $lang === 'en' ? 'Track / Cancel Order' : 'Lacak / Batalkan Pesanan' ?></button>
      </div>
    </div>
    <div class="us-hero-visual">
      <figure class="us-hero-frame">
        <img src="/assets/laundry-dryclean-studio.webp" alt="<?= $lang === 'en' ? 'ISO 3758 modern dry clean and garment care studio' : 'Studio dry clean dan perawatan pakaian standar ISO 3758' ?>" fetchpriority="high" decoding="async" width="1200" height="675">
        <figcaption class="us-hero-caption">
          <span>ISO 3758 · 1 Mesin 1 Pelanggan</span>
          <strong>6H–72H <?= $lang === 'en' ? 'Auto Return' : 'Antar Otomatis' ?></strong>
        </figcaption>
      </figure>
    </div>
  </section>

  <section class="us-gallery-strip" aria-label="<?= $lang === 'en' ? 'Real laundry facility photography' : 'Galeri foto nyata fasilitas laundry profesional' ?>">
    <figure class="us-gal-item"><img src="/assets/laundry-dryclean-studio.webp" alt="Studio Dry Clean & Perawatan Jas" loading="eager" decoding="async" width="480" height="270"><figcaption>Dry Clean ISO 3758</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/laundry-wash-machines.webp" alt="Mesin Cuci Komersial 1 Mesin 1 Pelanggan" loading="eager" decoding="async" width="480" height="270"><figcaption>1 Mesin 1 Pelanggan</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/laundry-folded-linen.webp" alt="Lipatan Handuk Linen & Pakaian Rapi" loading="eager" decoding="async" width="480" height="270"><figcaption>Linen &amp; Setrika Uap</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/laundry-sneaker-spa.webp" alt="Atelier Perawatan Sepatu Sneakers & Tas Kulit" loading="eager" decoding="async" width="480" height="270"><figcaption>Spa Sepatu &amp; Tas</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/laundry-courier-delivery.webp" alt="Paket Laundry Tersegel Siap Jemput Antar Kurir" loading="eager" decoding="async" width="480" height="270"><figcaption>Kurir Jemput-Antar</figcaption></figure>
  </section>

  <section class="us-catalog-section" aria-labelledby="ldCatalogHeading">
    <div class="us-section-head">
      <div>
        <h2 id="ldCatalogHeading" class="section-title"><?= $lang === 'en' ? 'Select Certified Laundry Outlet' : 'Pilih Outlet Laundry Profesional' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Filter by care specialty or city, then pick an outlet to inspect real-time courier pickup windows.' : 'Filter menurut spesialisasi perawatan atau kota, lalu pilih outlet untuk melihat slot kurir jemput secara langsung.' ?></p>
      </div>
    </div>

    <div class="us-filter-toolbar">
      <div class="us-filter-bar" role="tablist" aria-label="<?= $lang === 'en' ? 'Filter laundry service' : 'Filter layanan laundry' ?>">
        <?php foreach ($catFilters as $i => $cf): ?>
          <button type="button" class="chip ld-cat-tab<?= $i === 0 ? ' active' : '' ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-ld-cat="<?= e($cf['key']) ?>">
            <?= e($cf['label']) ?>
          </button>
        <?php endforeach; ?>
      </div>
      <div class="us-city-filter">
        <label class="sr-only" for="ldCitySelect"><?= $lang === 'en' ? 'Filter city' : 'Filter kota' ?></label>
        <select id="ldCitySelect" class="input us-select-compact">
          <option value="all"><?= $lang === 'en' ? 'All Cities' : 'Semua Kota' ?></option>
          <option value="jakarta">Jakarta</option>
          <option value="tangerang">Tangerang Selatan</option>
          <option value="bandung">Bandung</option>
          <option value="yogyakarta">Yogyakarta</option>
          <option value="semarang">Semarang</option>
          <option value="surabaya">Surabaya</option>
          <option value="bali">Bali</option>
        </select>
      </div>
    </div>

    <div id="ldOutletGrid" class="us-venue-grid">
      <?php foreach ($catalog as $o):
        $isActive = $o['slug'] === $activeOutlet['slug'];
        $catLabel = $lang === 'en' ? $o['cat_label_en'] : $o['cat_label_id'];
        $desc = $lang === 'en' ? $o['desc_en'] : $o['desc_id'];
      ?>
      <article class="us-venue-card<?= $isActive ? ' is-selected' : '' ?>" data-outlet-slug="<?= e($o['slug']) ?>" data-cat="<?= e($o['category']) ?>" data-city="<?= e($o['city_slug']) ?>">
        <div class="us-venue-media">
          <img src="<?= e($o['cover']) ?>" alt="<?= e($o['name']) ?>" loading="lazy" decoding="async" width="480" height="300">
          <span class="us-venue-sport-badge"><?= laundry_hub_svg_icon($o['category']) ?><span><?= e($catLabel) ?></span></span>
          <span class="us-venue-city-pill"><?= e($o['city']) ?></span>
        </div>
        <div class="us-venue-body">
          <div class="us-venue-spec"><?= e($o['spec_badge']) ?></div>
          <h3 class="us-venue-name"><?= e($o['name']) ?></h3>
          <p class="us-venue-desc"><?= e($desc) ?></p>
          <div class="us-venue-meta-row">
            <span><?= (int)$o['couriers'] ?> <?= $lang === 'en' ? 'Courier Fleets' : 'Armada Kurir' ?></span>
            <span>Min <?= (int)$o['min_kg'] ?> kg · 08:00–22:00</span>
          </div>
          <div class="us-venue-foot">
            <div class="us-venue-price">
              <strong>Rp <?= number_format((int)$o['price_per_kg'], 0, ',', '.') ?></strong>
              <small>/ kg</small>
            </div>
            <button type="button" class="btn btn-sm<?= $isActive ? ' btn-primary' : '' ?> ld-select-outlet-btn" data-select-outlet="<?= e($o['slug']) ?>">
              <?= $isActive ? ($lang === 'en' ? 'Active Courier' : 'Jadwal Aktif') : ($lang === 'en' ? 'Check Pickup' : 'Cek Kurir') ?>
            </button>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section id="ldSchedulerSection" class="us-scheduler-shell" aria-labelledby="ldSchedulerTitle">
    <div class="us-scheduler-header">
      <div>
        <span class="us-kicker-mini" id="ldActiveCatBadge"><?= e($lang === 'en' ? $activeOutlet['cat_label_en'] : $activeOutlet['cat_label_id']) ?> · <?= e($activeOutlet['city']) ?></span>
        <h2 id="ldSchedulerTitle" class="section-title"><?= e($activeOutlet['name']) ?></h2>
        <p id="ldActiveAddress" class="section-sub"><?= e($activeOutlet['address']) ?> · <?= e($activeOutlet['spec_badge']) ?></p>
      </div>
      <div class="us-date-controls">
        <label for="ldDateInput" class="us-label-mini"><?= $lang === 'en' ? 'Pickup Date (ISO 8601)' : 'Tanggal Jemput (ISO 8601)' ?></label>
        <div class="us-date-row">
          <input type="date" id="ldDateInput" class="input" value="<?= e($todayIso) ?>" min="<?= e($todayIso) ?>" max="<?= e($maxIso) ?>">
          <button type="button" id="ldRefreshBtn" class="btn btn-sm"><?= $lang === 'en' ? 'Sync' : 'Sinkron' ?></button>
        </div>
      </div>
    </div>

    <div class="us-legend-bar" aria-label="<?= $lang === 'en' ? 'Courier slot status legend' : 'Keterangan status jadwal kurir' ?>">
      <span class="us-legend-item"><i class="us-dot is-avail"></i><?= $lang === 'en' ? 'Courier Available' : 'Kurir Tersedia' ?></span>
      <span class="us-legend-item"><i class="us-dot is-sel"></i><?= $lang === 'en' ? 'Selected Pickup' : 'Dipilih' ?></span>
      <span class="us-legend-item"><i class="us-dot is-booked"></i><?= $lang === 'en' ? 'Full (Join Waitlist)' : 'Penuh (Waitlist)' ?></span>
      <span class="us-legend-item"><i class="us-dot is-passed"></i><?= $lang === 'en' ? 'Passed' : 'Lewat' ?></span>
      <span class="us-live-stat" id="ldLiveStat" aria-live="polite">
        <?= (int)$initialSchedule['summary']['available'] ?> <?= $lang === 'en' ? 'pickup slots open' : 'slot jemput tersedia' ?>
      </span>
    </div>

    <div class="us-workspace-grid">
      <div class="us-matrix-wrap">
        <div id="ldMatrixContainer" class="us-matrix-scroll" role="region" aria-label="<?= $lang === 'en' ? 'Interactive courier pickup schedule matrix' : 'Matriks jadwal kurir jemput interaktif' ?>"></div>
        <div class="us-facilities-strip" id="ldFacilitiesStrip">
          <?php foreach (($lang === 'en' ? $activeOutlet['facilities_en'] : $activeOutlet['facilities_id']) as $fac): ?>
            <span class="us-fac-chip"><?= e($fac) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <aside class="us-booking-card" aria-labelledby="ldBookingHeading">
        <h3 id="ldBookingHeading" class="us-card-title"><?= $lang === 'en' ? 'Auto-Scheduled Pickup & Delivery' : 'Booking Jemput & Pengantaran Otomatis' ?></h3>
        <div id="ldSelectedSummary" class="us-selected-box" aria-live="polite">
          <?= $lang === 'en' ? 'Select an available courier pickup window on the matrix.' : 'Pilih slot kurir jemput yang tersedia pada matriks di samping.' ?>
        </div>

        <form id="ldBookingForm" class="us-form" novalidate>
          <div class="us-form-row-2">
            <div class="us-field">
              <label for="ldTierSelect"><?= $lang === 'en' ? 'Service Tier' : 'Paket Layanan' ?></label>
              <select id="ldTierSelect" class="input">
                <?php foreach ($tiers as $tk => $tv): ?>
                  <option value="<?= e($tk) ?>"><?= e($lang === 'en' ? $tv['label_en'] : $tv['label_id']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="us-field">
              <label for="ldWeightInput"><?= $lang === 'en' ? 'Est. Weight (kg)' : 'Estimasi Berat (kg)' ?></label>
              <input type="number" id="ldWeightInput" class="input" min="<?= (int)$activeOutlet['min_kg'] ?>" max="30" step="0.5" value="<?= (int)$activeOutlet['min_kg'] ?>">
            </div>
          </div>

          <div class="us-field">
            <label for="ldFragranceSelect"><?= $lang === 'en' ? 'Detergent & Fragrance (ISO 3758)' : 'Deterjen & Pewangi (ISO 3758)' ?></label>
            <select id="ldFragranceSelect" class="input">
              <option value="hypoallergenic"><?= $lang === 'en' ? 'Hypoallergenic (Fragrance-Free)' : 'Hipoalergenik (Tanpa Parfum)' ?></option>
              <option value="fresh_linen">Fresh Linen Hotel</option>
              <option value="sakura_soft">Sakura Soft</option>
              <option value="eucalyptus">Eucalyptus Antiseptik</option>
            </select>
          </div>

          <div class="us-form-row-2">
            <div class="us-field">
              <label for="ldNameInput"><?= $lang === 'en' ? 'Full Name' : 'Nama Pelanggan' ?></label>
              <input type="text" id="ldNameInput" class="input" maxlength="85" autocomplete="name" value="<?= e($prefillName) ?>" placeholder="<?= $lang === 'en' ? 'e.g. Nadia Putri' : 'Contoh: Nadia Putri' ?>" required>
            </div>
            <div class="us-field">
              <label for="ldPhoneInput"><?= $lang === 'en' ? 'WhatsApp' : 'WhatsApp Aktif' ?></label>
              <input type="tel" id="ldPhoneInput" class="input" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx" required>
            </div>
          </div>

          <div class="us-field">
            <label for="ldAddressInput"><?= $lang === 'en' ? 'Pickup & Delivery Address' : 'Alamat Lengkap Jemput & Antar' ?></label>
            <textarea id="ldAddressInput" class="input" rows="2" maxlength="230" placeholder="<?= $lang === 'en' ? 'Apartment tower / house no., lobby or landmark...' : 'Nama kos / apartemen / nomor rumah & patokan kurir...' ?>" required></textarea>
          </div>

          <div class="us-field">
            <label for="ldCareNote"><?= $lang === 'en' ? 'Fabric Care Note (Optional)' : 'Catatan Perawatan Kain (Opsional)' ?></label>
            <input type="text" id="ldCareNote" class="input" maxlength="170" placeholder="<?= $lang === 'en' ? 'e.g. Separate white shirts, air-dry batik' : 'Contoh: Pisahkan baju putih, batik jangan masuk pengering panas' ?>">
          </div>

          <div class="us-price-summary">
            <div class="us-price-line">
              <span><?= $lang === 'en' ? 'Estimated Total (IDR)' : 'Estimasi Biaya (IDR)' ?></span>
              <strong id="ldTotalDisplay">Rp <?= number_format((int)$activeOutlet['price_per_kg'] * (int)$activeOutlet['min_kg'], 0, ',', '.') ?></strong>
            </div>
            <div class="us-price-split">
              <span><?= $lang === 'en' ? 'Auto-Scheduled Delivery' : 'Jadwal Pengantaran Otomatis' ?></span>
              <strong id="ldDeliveryPreview">—</strong>
            </div>
          </div>

          <div id="ldFormFeedback" class="us-feedback hidden" role="alert"></div>
          <div id="ldConflictAlts" class="us-conflict-alts hidden"></div>

          <p class="muted" style="font-size:.82rem;line-height:1.5;margin:10px 0 12px;"><?= $lang === 'en' ? 'By scheduling pickup, you agree to the <a href="/syarat-ketentuan#ketentuan-laundry-iso">Laundry Pickup &amp; ISO 3758 Terms</a> and <a href="/kebijakan-privasi">Privacy Policy (Indonesia PDP Law No. 27/2022)</a>. Self-cancellation applies only before courier dispatch.' : 'Dengan menjadwalkan penjemputan, Anda menyetujui <a href="/syarat-ketentuan#ketentuan-laundry-iso">Ketentuan Layanan Laundry &amp; ISO 3758</a> serta <a href="/kebijakan-privasi">Kebijakan Privasi (UU PDP No. 27/2022)</a>. Pembatalan mandiri hanya berlaku sebelum kurir berangkat.' ?></p>
              <button type="submit" id="ldSubmitBtn" class="btn btn-primary us-submit-btn">
            <?= $lang === 'en' ? 'Lock Courier & Schedule Pickup' : 'Kunci Slot Kurir & Jadwalkan Jemput' ?>
          </button>
        </form>

        <div id="ldReceiptBox" class="us-receipt hidden" aria-live="polite"></div>
      </aside>
    </div>
  </section>

  <section class="us-community-grid" aria-label="<?= $lang === 'en' ? 'ISO Laundry standards and customer reviews' : 'Standar ISO laundry dan ulasan pelanggan' ?>">
    <div class="us-panel-box">
      <div class="us-panel-head">
        <h3><?= $lang === 'en' ? '5-Stage ISO Garment Protocol' : 'Protokol 5 Tahap Standar ISO' ?></h3>
        <span class="us-iso-tag">ISO 3758</span>
      </div>
      <ol class="ld-protocol-list">
        <li><strong>01 · <?= $lang === 'en' ? 'Atomic Pickup Lock' : 'Jemput Terjadwal Anti-Bentrok' ?>:</strong> <?= $lang === 'en' ? 'Courier arrives within your locked 2-hour WIB window with digital weight check.' : 'Kurir datang tepat dalam jendela 2 jam WIB yang terkunci dengan timbangan digital.' ?></li>
        <li><strong>02 · <?= $lang === 'en' ? 'Barcode Tagging & Sorting' : 'Tag Barcode & Sortir Kain' ?>:</strong> <?= $lang === 'en' ? 'Separated by color, fiber type, and ISO 3758 care symbol.' : 'Dipisah menurut warna, jenis serat, dan simbol perawatan ISO 3758.' ?></li>
        <li><strong>03 · <?= $lang === 'en' ? '1-Machine-1-Customer Wash' : 'Cuci 1 Mesin 1 Pelanggan' ?>:</strong> <?= $lang === 'en' ? 'Zero cross-mixing with RO water & selected hypoallergenic detergent.' : 'Bebas campur pelanggan lain memakai air filtrasi dan deterjen pilihan.' ?></li>
        <li><strong>04 · <?= $lang === 'en' ? 'Boiler Steam & QC Check' : 'Setrika Uap Boiler & QC' ?>:</strong> <?= $lang === 'en' ? 'Anti-creasing steam finish and stain inspection before sealed packing.' : 'Finishing uap anti-kusut dan inspeksi noda sebelum dikemas segel.' ?></li>
        <li><strong>05 · <?= $lang === 'en' ? 'Auto-Scheduled Door Delivery' : 'Pengantaran Otomatis ke Pintu' ?>:</strong> <?= $lang === 'en' ? 'Delivered on your auto-calculated ISO return slot with .ICS reminder.' : 'Diantar sesuai slot pengantaran otomatis lengkap dengan pengingat .ICS.' ?></li>
      </ol>
    </div>

    <div class="us-panel-box">
      <div class="us-panel-head">
        <h3><?= $lang === 'en' ? 'Customer Reviews & Ratings' : 'Ulasan & Rating Pelanggan' ?></h3>
        <span class="us-rating-pill" id="ldRatingSummary">★ <?= number_format((float)$initialSchedule['rating_avg'], 1) ?> (<?= (int)$initialSchedule['rating_count'] ?>)</span>
      </div>
      <form id="ldReviewForm" class="us-review-form" novalidate>
        <div class="us-form-row-2">
          <input type="text" id="ldRevName" class="input" maxlength="75" value="<?= e($prefillName) ?>" placeholder="<?= $lang === 'en' ? 'Your name' : 'Nama Anda' ?>" required>
          <select id="ldRevRating" class="input" aria-label="<?= $lang === 'en' ? 'Rating' : 'Bintang rating' ?>">
            <option value="5">★★★★★ (5/5)</option>
            <option value="4">★★★★☆ (4/5)</option>
            <option value="3">★★★☆☆ (3/5)</option>
            <option value="2">★★☆☆☆ (2/5)</option>
            <option value="1">★☆☆☆☆ (1/5)</option>
          </select>
        </div>
        <textarea id="ldRevBody" class="input" rows="2" maxlength="380" placeholder="<?= $lang === 'en' ? 'Share cleanliness, fragrance, or courier punctuality...' : 'Bagikan kerapian lipatan, wangi, atau ketepatan waktu kurir...' ?>" required></textarea>
        <div class="us-rev-foot">
          <span id="ldRevFeedback" class="us-rev-msg" aria-live="polite"></span>
          <button type="submit" class="btn btn-sm btn-primary"><?= $lang === 'en' ? 'Post Review' : 'Kirim Ulasan' ?></button>
        </div>
      </form>
      <div id="ldReviewsList" class="us-reviews-list"></div>
    </div>
  </section>
</main>

<div id="ldLookupModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="ldLookupTitle">
  <div class="modal-backdrop" data-ld-close-modal="1"></div>
  <div class="modal-card us-modal-card">
    <div class="modal-head">
      <h3 id="ldLookupTitle"><?= $lang === 'en' ? 'Track or Cancel Laundry Order' : 'Lacak / Batalkan Pesanan Laundry' ?></h3>
      <button type="button" class="btn btn-icon" data-ld-close-modal="1" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">✕</button>
    </div>
    <form id="ldLookupForm" class="us-form" novalidate>
      <div class="us-field">
        <label for="ldLookupCode"><?= $lang === 'en' ? 'ISO Order Code' : 'Kode Pesanan ISO' ?></label>
        <input type="text" id="ldLookupCode" class="input" placeholder="VST-LND-20261231-XXXXXX" required>
      </div>
      <div class="us-field">
        <label for="ldLookupPhone4"><?= $lang === 'en' ? 'Last 4 Digits of WhatsApp' : '4 Digit Terakhir Nomor WhatsApp' ?></label>
        <input type="text" id="ldLookupPhone4" class="input" maxlength="4" inputmode="numeric" placeholder="7128" required>
      </div>
      <button type="submit" class="btn btn-primary us-submit-btn"><?= $lang === 'en' ? 'Track Status' : 'Lacak Status Pesanan' ?></button>
    </form>
    <div id="ldLookupResult" class="us-lookup-result hidden" aria-live="polite"></div>
  </div>
</div>

<div id="ldWaitlistModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="ldWaitlistTitle">
  <div class="modal-backdrop" data-ld-close-waitlist="1"></div>
  <div class="modal-card us-modal-card">
    <div class="modal-head">
      <h3 id="ldWaitlistTitle"><?= $lang === 'en' ? 'Join Priority Courier Waitlist' : 'Antrean Prioritas Kurir Jemput' ?></h3>
      <button type="button" class="btn btn-icon" data-ld-close-waitlist="1" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">✕</button>
    </div>
    <p id="ldWaitlistSlotInfo" class="section-sub"></p>
    <form id="ldWaitlistForm" class="us-form" novalidate>
      <div class="us-field">
        <label for="ldWaitName"><?= $lang === 'en' ? 'Full Name' : 'Nama Lengkap' ?></label>
        <input type="text" id="ldWaitName" class="input" maxlength="85" value="<?= e($prefillName) ?>" required>
      </div>
      <div class="us-field">
        <label for="ldWaitPhone"><?= $lang === 'en' ? 'WhatsApp Number' : 'Nomor WhatsApp' ?></label>
        <input type="tel" id="ldWaitPhone" class="input" maxlength="20" placeholder="08xxxxxxxxxx" required>
      </div>
      <div id="ldWaitFeedback" class="us-feedback hidden" role="alert"></div>
      <button type="submit" class="btn btn-primary us-submit-btn"><?= $lang === 'en' ? 'Join Waitlist' : 'Daftar Antrean Kurir' ?></button>
    </form>
  </div>
</div>

<footer class="footer">
  <?= render_verified_security_emblems($lang) ?>
  <div class="container footer-bottom">
    <div class="footer-copy"><strong>VIST</strong> · <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></div>
    <nav class="footer-legal" aria-label="<?= $lang === 'en' ? 'Legal links' : 'Tautan hukum' ?>">
      <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a>
      <a href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
      <a href="/artikel"><?= $lang === 'en' ? 'Journal' : 'Jurnal' ?></a>
      <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a>
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat &amp; Ketentuan' ?></a>
      <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a>
    </nav>
  </div>
</footer>

<nav id="mobileAppNav" class="mobile-app-nav" aria-label="<?= $lang === 'en' ? 'Bottom navigation' : 'Navigasi bawah' ?>">
  <a class="mnav-item" href="/">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
    <span><?= $lang === 'en' ? 'Home' : 'Beranda' ?></span>
  </a>
  <a class="mnav-item" href="/olahraga-urban">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/></svg>
    <span><?= $lang === 'en' ? 'Sports' : 'Olahraga' ?></span>
  </a>
  <a class="mnav-item active" href="/laundry" aria-current="page">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13.5" r="4"/><path d="M8 6.5h2M14 6.5h2"/></svg>
    <span>Laundry</span>
  </a>
  <a class="mnav-item" href="<?= $user ? '/dashboard' : '/masuk' ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
    <span><?= $user ? e(t('btn_dashboard')) : ($lang === 'en' ? 'Account' : 'Masuk') ?></span>
  </a>
</nav>

<script id="ldBootstrapData" type="application/json"><?= json_encode([
    'lang' => $lang,
    'activeSlug' => $activeOutlet['slug'],
    'catalog' => $catalog,
    'tiers' => $tiers,
    'initialSchedule' => $initialSchedule,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="/assets/laundry-hub.js?v=1" defer></script>
</body>
</html>
