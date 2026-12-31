<?php
declare(strict_types=1);

$usCoreFile = dirname(__DIR__) . '/app_core/urban_sports.php';
if (is_file($usCoreFile)) {
    require_once $usCoreFile;
} else {
    require_once __DIR__ . '/inc_urban_sports.php';
}
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/i18n.php';

boot_security();
$lang = current_lang();
$base = seo_base_url();
$user = current_user();
$csrfToken = csrf_token();
$pdo = null;
try {
    $pdo = db();
    ensure_urban_sports_tables($pdo);
} catch (Throwable $e) {
    error_log('VIST olahraga.php db: ' . $e->getMessage());
}
$catalog = urban_sports_catalog($pdo);

$reqVenueSlug = strtolower(trim((string)($_GET['venue'] ?? '')));
$activeVenue = !empty($catalog) ? (urban_sports_find_venue($reqVenueSlug) ?? $catalog[0]) : null;

$todayDt = new DateTimeImmutable('today', urban_sports_tz());
$todayIso = $todayDt->format('Y-m-d');
$maxIso = $todayDt->modify('+30 days')->format('Y-m-d');
$initialSchedule = [
    'venue_slug' => $activeVenue ? (string)$activeVenue['slug'] : '',
    'date' => $todayIso,
    'courts' => $activeVenue ? (int)$activeVenue['courts'] : 0,
    'open_hour' => $activeVenue ? (int)$activeVenue['open_hour'] : 6,
    'close_hour' => $activeVenue ? (int)$activeVenue['close_hour'] : 22,
    'summary' => ['available' => 0, 'booked' => 0, 'total_courts' => $activeVenue ? (int)$activeVenue['courts'] : 0],
    'slots' => [],
    'open_plays' => [],
    'waitlist' => [],
    'reviews' => [],
    'rating_avg' => 0,
    'rating_count' => 0,
];
if ($pdo instanceof PDO && $activeVenue !== null) {
    try {
        $initialSchedule = urban_sports_get_schedule($pdo, $activeVenue, $todayIso);
    } catch (Throwable $e) {
        error_log('VIST olahraga.php schedule fallback: ' . $e->getMessage());
    }
}

$pageTitle = $lang === 'en'
    ? 'Urban Sports & Scheduled Court Booking | VIST Indonesia'
    : 'Wahana Olahraga Urban & Booking Lapangan | VIST Indonesia';
$pageDesc = $lang === 'en'
    ? 'Book padel, mini soccer, bouldering, badminton, skatepark, indoor cycling, tennis, and archery arenas across Indonesia with ISO anti-conflict scheduling.'
    : 'Booking lapangan padel, mini soccer, wall climbing, badminton, skatepark, indoor cycling, tenis, dan panahan urban di Indonesia dengan penjadwalan otomatis anti-bentrok standar ISO.';
$canonicalUrl = $base . '/olahraga-urban' . ($activeVenue !== null && $reqVenueSlug !== '' && $reqVenueSlug === $activeVenue['slug'] ? '/' . $activeVenue['slug'] : '');
$ogImg = $base . ($activeVenue !== null ? $activeVenue['cover'] : '/assets/sport-padel-jakarta.webp');

$schemas = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'name' => $lang === 'en' ? 'VIST Urban Sports Arenas' : 'Wahana Olahraga Urban VIST',
        'numberOfItems' => count($catalog),
        'itemListElement' => array_map(static function (array $v, int $idx) use ($base): array {
            return [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'item' => [
                    '@type' => 'SportsActivityLocation',
                    'name' => $v['name'],
                    'url' => $base . '/olahraga-urban/' . $v['slug'],
                    'image' => $base . $v['cover'],
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $v['address'],
                        'addressLocality' => $v['city'],
                        'addressCountry' => 'ID',
                    ],
                    'priceRange' => 'IDR ' . number_format((int)$v['price_per_hour'], 0, ',', '.') . '/jam',
                ],
            ];
        }, $catalog, array_keys($catalog)),
    ],
];

$sportFilters = [
    ['key' => 'all', 'label' => ($lang === 'en' ? 'All Sports (' : 'Semua Wahana (') . count($catalog) . ')'],
    ['key' => 'padel', 'label' => 'Padel'],
    ['key' => 'minisoccer', 'label' => 'Mini Soccer'],
    ['key' => 'climbing', 'label' => 'Climbing'],
    ['key' => 'badminton', 'label' => 'Badminton'],
    ['key' => 'skate', 'label' => 'Skate & BMX'],
    ['key' => 'cycling', 'label' => 'Cycling & Track'],
    ['key' => 'tennis', 'label' => 'Tennis'],
    ['key' => 'archery', 'label' => 'Archery'],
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
  <?= render_unified_service_tabs($lang, 'olahraga-urban') ?>
  <section class="us-hero" aria-labelledby="usHeroTitle">
    <div class="us-hero-copy">
      <div class="us-kicker">
        <span class="us-iso-tag">ISO 8601 · ACID LOCK</span>
        <span class="us-iso-tag">ANTI-BENTROK REAL-TIME</span>
        <span class="us-iso-tag">RFC 5545 .ICS</span>
      </div>
      <h1 id="usHeroTitle" class="us-title">
        <?= $lang === 'en'
            ? 'Padel Courts &amp; Urban Sports.<br>Zero-Conflict Auto Scheduling.'
            : 'Lapangan Padel &amp; Olahraga Urban.<br>Booking Auto-Terjadwal Anti-Bentrok.' ?>
      </h1>
      <p class="us-lead">
        <?= $lang === 'en'
            ? 'Reserve padel, FIFA turf mini soccer, indoor bouldering, BWF badminton, skateparks, cycling studios, night tennis, and archery lanes across Indonesia with atomic slot locking, split-bill calculation, open-play matching, and instant calendar export.'
            : 'Pesan lapangan padel, mini soccer FIFA, wall climbing, badminton BWF, skatepark, studio cycling, tenis malam, dan panahan urban di Indonesia dengan penguncian slot atomik, hitung patungan otomatis, cari teman sparring, dan ekspor kalender instan.' ?>
      </p>
      <div class="us-hero-actions">
        <?php if ($activeVenue !== null): ?>
          <a class="btn btn-primary" href="#usSchedulerSection"><?= $lang === 'en' ? 'Open Live Schedule Matrix' : 'Buka Matriks Jadwal Live' ?></a>
        <?php else: ?>
          <a class="btn btn-primary" href="<?= $user ? '/dashboard?cat=olahraga-urban' : '/masuk' ?>"><?= $lang === 'en' ? 'List Your Sports Venue' : 'Pasang Iklan Venue' ?></a>
        <?php endif; ?>
        <button type="button" class="btn" id="usOpenLookupBtn"><?= $lang === 'en' ? 'Verify / Cancel Booking' : 'Cek / Batalkan Booking' ?></button>
      </div>
    </div>
    <div class="us-hero-visual">
      <figure class="us-hero-frame">
        <img src="/assets/sport-padel-jakarta.webp" alt="<?= $lang === 'en' ? 'Panoramic glass padel arena in Jakarta' : 'Lapangan padel kaca panoramik Jakarta' ?>" fetchpriority="high" decoding="async" width="1200" height="675">
        <figcaption class="us-hero-caption">
          <span>FIP · FIFA · BWF · IFSC</span>
          <strong>0% <?= $lang === 'en' ? 'Double-Booking' : 'Bentrok Jadwal' ?></strong>
        </figcaption>
      </figure>
    </div>
  </section>

  <section class="us-gallery-strip" aria-label="<?= $lang === 'en' ? 'Urban sports category showcase' : 'Kategori wahana olahraga urban' ?>">
    <figure class="us-gal-item"><img src="/assets/sport-padel-jakarta.webp" alt="Ilustrasi Padel Kaca Panoramik" loading="eager" decoding="async" width="480" height="270"><figcaption>Padel Panoramik</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/sport-minisoccer-turf.webp" alt="Ilustrasi Mini Soccer Turf" loading="eager" decoding="async" width="480" height="270"><figcaption>Mini Soccer</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/sport-padel-indoor-bsd.webp" alt="Ilustrasi Padel Indoor" loading="eager" decoding="async" width="480" height="270"><figcaption>Padel Indoor</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/sport-badminton-hall.webp" alt="Ilustrasi Lapangan Badminton" loading="eager" decoding="async" width="480" height="270"><figcaption>Badminton</figcaption></figure>
    <figure class="us-gal-item"><img src="/assets/sport-padel-bali.webp" alt="Ilustrasi Lapangan Padel Outdoor" loading="eager" decoding="async" width="480" height="270"><figcaption>Padel Outdoor</figcaption></figure>
  </section>

  <?php if ($activeVenue !== null): ?>
  <section class="us-catalog-section" aria-labelledby="usCatalogHeading">
    <div class="us-section-head">
      <div>
        <h2 id="usCatalogHeading" class="section-title"><?= $lang === 'en' ? 'Select Urban Arena' : 'Pilih Wahana & Arena Urban' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Filter by sport or city, then select an arena to load its real-time court schedule.' : 'Filter berdasarkan cabang olahraga atau kota, lalu pilih arena untuk memuat jadwal lapangan secara real-time.' ?></p>
      </div>
    </div>

    <div class="us-filter-toolbar">
      <div class="us-filter-bar" role="tablist" aria-label="<?= $lang === 'en' ? 'Filter by urban sport' : 'Filter cabang olahraga urban' ?>">
        <?php foreach ($sportFilters as $i => $sf): ?>
          <button type="button" class="chip us-sport-tab<?= $i === 0 ? ' active' : '' ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-us-sport="<?= e($sf['key']) ?>">
            <?= e($sf['label']) ?>
          </button>
        <?php endforeach; ?>
      </div>
      <div class="us-city-filter">
        <label class="sr-only" for="usCitySelect"><?= $lang === 'en' ? 'Filter city' : 'Filter kota' ?></label>
        <select id="usCitySelect" class="input us-select-compact">
          <option value="all"><?= $lang === 'en' ? 'All Cities' : 'Semua Kota' ?></option>
          <option value="jakarta">Jakarta</option>
          <option value="tangerang">Tangerang Selatan</option>
          <option value="bandung">Bandung</option>
          <option value="yogyakarta">Yogyakarta</option>
          <option value="surabaya">Surabaya</option>
          <option value="bali">Bali</option>
        </select>
      </div>
    </div>

    <div id="usVenueGrid" class="us-venue-grid">
      <?php foreach ($catalog as $v):
        $isActive = $v['slug'] === $activeVenue['slug'];
        $sportLabel = $lang === 'en' ? $v['sport_label_en'] : $v['sport_label_id'];
        $desc = $lang === 'en' ? $v['desc_en'] : $v['desc_id'];
      ?>
      <article class="us-venue-card<?= $isActive ? ' is-selected' : '' ?>" data-venue-slug="<?= e($v['slug']) ?>" data-sport="<?= e($v['sport']) ?>" data-city="<?= e($v['city_slug']) ?>">
        <div class="us-venue-media">
          <img src="<?= e($v['cover']) ?>" alt="<?= e($v['name']) ?>" loading="lazy" decoding="async" width="480" height="300">
          <span class="us-venue-sport-badge"><?= urban_sports_svg_icon($v['sport']) ?><span><?= e($sportLabel) ?></span></span>
          <span class="us-venue-city-pill"><?= e($v['city']) ?></span>
        </div>
        <div class="us-venue-body">
          <div class="us-venue-spec"><?= e($v['spec_badge']) ?></div>
          <h3 class="us-venue-name"><?= e($v['name']) ?></h3>
          <p class="us-venue-desc"><?= e($desc) ?></p>
          <div class="us-venue-meta-row">
            <span><?= (int)$v['courts'] ?> <?= $lang === 'en' ? 'Courts / Lanes' : 'Lapangan / Zona' ?></span>
            <span><?= sprintf('%02d:00–%02d:00', (int)$v['open_hour'], (int)$v['close_hour']) ?> WIB</span>
          </div>
          <div class="us-venue-foot">
            <div class="us-venue-price">
              <strong>Rp <?= number_format((int)$v['price_per_hour'], 0, ',', '.') ?></strong>
              <small>/ <?= $lang === 'en' ? 'hour' : 'jam' ?></small>
            </div>
            <button type="button" class="btn btn-sm<?= $isActive ? ' btn-primary' : '' ?> us-select-venue-btn" data-select-venue="<?= e($v['slug']) ?>">
              <?= $isActive ? ($lang === 'en' ? 'Active Schedule' : 'Jadwal Aktif') : ($lang === 'en' ? 'Check Slots' : 'Cek Jadwal') ?>
            </button>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section id="usSchedulerSection" class="us-scheduler-shell" aria-labelledby="usSchedulerTitle">
    <div class="us-scheduler-header">
      <div>
        <span class="us-kicker-mini" id="usActiveSportBadge"><?= e($lang === 'en' ? $activeVenue['sport_label_en'] : $activeVenue['sport_label_id']) ?> · <?= e($activeVenue['city']) ?></span>
        <h2 id="usSchedulerTitle" class="section-title"><?= e($activeVenue['name']) ?></h2>
        <p id="usActiveAddress" class="section-sub"><?= e($activeVenue['address']) ?> · <?= e($activeVenue['spec_badge']) ?></p>
      </div>
      <div class="us-date-controls">
        <label for="usDateInput" class="us-label-mini"><?= $lang === 'en' ? 'Booking Date (ISO 8601)' : 'Tanggal Main (ISO 8601)' ?></label>
        <div class="us-date-row">
          <input type="date" id="usDateInput" class="input" value="<?= e($todayIso) ?>" min="<?= e($todayIso) ?>" max="<?= e($maxIso) ?>">
          <button type="button" id="usRefreshBtn" class="btn btn-sm" aria-label="<?= $lang === 'en' ? 'Refresh live schedule' : 'Muat ulang jadwal live' ?>"><?= $lang === 'en' ? 'Sync' : 'Sinkron' ?></button>
        </div>
      </div>
    </div>

    <div class="us-legend-bar" aria-label="<?= $lang === 'en' ? 'Slot status legend' : 'Keterangan status jadwal' ?>">
      <span class="us-legend-item"><i class="us-dot is-avail"></i><?= $lang === 'en' ? 'Available' : 'Tersedia' ?></span>
      <span class="us-legend-item"><i class="us-dot is-sel"></i><?= $lang === 'en' ? 'Selected' : 'Dipilih' ?></span>
      <span class="us-legend-item"><i class="us-dot is-booked"></i><?= $lang === 'en' ? 'Booked (Locked)' : 'Terjadwal (Terkunci)' ?></span>
      <span class="us-legend-item"><i class="us-dot is-openplay"></i><?= $lang === 'en' ? 'Open Play Sparring' : 'Open Play / Sparring' ?></span>
      <span class="us-legend-item"><i class="us-dot is-passed"></i><?= $lang === 'en' ? 'Passed' : 'Lewat' ?></span>
      <span class="us-live-stat" id="usLiveStat" aria-live="polite">
        <?= (int)$initialSchedule['summary']['available'] ?> <?= $lang === 'en' ? 'slots open' : 'slot tersedia' ?>
      </span>
    </div>

    <div class="us-workspace-grid">
      <div class="us-matrix-wrap">
        <div id="usMatrixContainer" class="us-matrix-scroll" role="region" aria-label="<?= $lang === 'en' ? 'Interactive court schedule matrix' : 'Matriks jadwal lapangan interaktif' ?>"></div>
        <div class="us-facilities-strip" id="usFacilitiesStrip">
          <?php foreach (($lang === 'en' ? $activeVenue['facilities_en'] : $activeVenue['facilities_id']) as $fac): ?>
            <span class="us-fac-chip"><?= e($fac) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <aside class="us-booking-card" aria-labelledby="usBookingFormHeading">
        <h3 id="usBookingFormHeading" class="us-card-title"><?= $lang === 'en' ? 'Auto-Scheduled Reservation' : 'Reservasi Auto-Terjadwal' ?></h3>
        <div id="usSelectedSummary" class="us-selected-box" aria-live="polite">
          <?= $lang === 'en' ? 'Click any available green slot on the matrix to lock your time.' : 'Klik slot tersedia pada matriks jadwal untuk memilih lapangan & jam main.' ?>
        </div>

        <form id="usBookingForm" class="us-form" novalidate>
          <div class="us-form-row-2">
            <div class="us-field">
              <label for="usDurationSelect"><?= $lang === 'en' ? 'Duration' : 'Durasi Sesi' ?></label>
              <select id="usDurationSelect" class="input">
                <option value="1">1 <?= $lang === 'en' ? 'Hour' : 'Jam' ?></option>
                <option value="2">2 <?= $lang === 'en' ? 'Hours' : 'Jam' ?></option>
                <option value="3">3 <?= $lang === 'en' ? 'Hours' : 'Jam' ?></option>
              </select>
            </div>
            <div class="us-field">
              <label for="usPlayersInput"><?= $lang === 'en' ? 'Players (Split-Bill)' : 'Jumlah Pemain (Patungan)' ?></label>
              <input type="number" id="usPlayersInput" class="input" min="1" max="<?= (int)$activeVenue['max_players'] ?>" value="2">
            </div>
          </div>

          <div class="us-field">
            <label for="usNameInput"><?= $lang === 'en' ? 'Full Name' : 'Nama Pemesan' ?></label>
            <input type="text" id="usNameInput" class="input" maxlength="85" autocomplete="name" value="<?= e($prefillName) ?>" placeholder="<?= $lang === 'en' ? 'e.g. Raka Pratama' : 'Contoh: Raka Pratama' ?>" required>
          </div>

          <div class="us-field">
            <label for="usPhoneInput"><?= $lang === 'en' ? 'WhatsApp Number' : 'Nomor WhatsApp Aktif' ?></label>
            <input type="tel" id="usPhoneInput" class="input" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx" required>
          </div>

          <label class="us-check-row">
            <input type="checkbox" id="usEquipCheck">
            <span id="usEquipLabel"><?= e($lang === 'en' ? $activeVenue['equipment_label_en'] : $activeVenue['equipment_label_id']) ?> (+Rp <?= number_format((int)$activeVenue['equipment_fee'], 0, ',', '.') ?>)</span>
          </label>

          <label class="us-check-row">
            <input type="checkbox" id="usOpenPlayCheck">
            <span><?= $lang === 'en' ? 'Open Play · Invite sparring partners on live schedule' : 'Open Play · Buka ajakan sparring di jadwal live' ?></span>
          </label>

          <div id="usOpenPlayExtra" class="us-openplay-extra hidden">
            <div class="us-form-row-2">
              <div class="us-field">
                <label for="usSkillSelect"><?= $lang === 'en' ? 'Skill Level' : 'Level Main' ?></label>
                <select id="usSkillSelect" class="input">
                  <option value="all"><?= $lang === 'en' ? 'All Levels' : 'Semua Level' ?></option>
                  <option value="beginner"><?= $lang === 'en' ? 'Beginner' : 'Pemula' ?></option>
                  <option value="intermediate"><?= $lang === 'en' ? 'Intermediate' : 'Menengah' ?></option>
                  <option value="advanced"><?= $lang === 'en' ? 'Competitive' : 'Kompetitif' ?></option>
                </select>
              </div>
              <div class="us-field">
                <label for="usOpenPlayNote"><?= $lang === 'en' ? 'Short Note' : 'Catatan Singkat' ?></label>
                <input type="text" id="usOpenPlayNote" class="input" maxlength="120" placeholder="<?= $lang === 'en' ? 'Need 2 more players' : 'Butuh 2 orang lagi' ?>">
              </div>
            </div>
          </div>

          <div class="us-price-summary">
            <div class="us-price-line">
              <span><?= $lang === 'en' ? 'Estimated Total (IDR)' : 'Estimasi Total (IDR)' ?></span>
              <strong id="usTotalDisplay">Rp <?= number_format((int)$activeVenue['price_per_hour'], 0, ',', '.') ?></strong>
            </div>
            <div class="us-price-split">
              <span><?= $lang === 'en' ? 'Auto Split-Bill / Player' : 'Patungan Otomatis / Orang' ?></span>
              <strong id="usSplitDisplay">Rp <?= number_format((int)ceil((int)$activeVenue['price_per_hour'] / 2), 0, ',', '.') ?></strong>
            </div>
          </div>

          <div id="usFormFeedback" class="us-feedback hidden" role="alert"></div>
          <div id="usConflictAlts" class="us-conflict-alts hidden"></div>

          <p class="muted" style="font-size:.82rem;line-height:1.5;margin:10px 0 12px;"><?= $lang === 'en' ? 'By submitting this booking, you agree to the <a href="/syarat-ketentuan#ketentuan-olahraga-urban">Urban Sports &amp; Padel Terms</a> and <a href="/kebijakan-privasi">Privacy Policy (Indonesia PDP Law No. 27/2022)</a>. VIST acts as a scheduling directory; on-court safety and payment are handled directly with the venue.' : 'Dengan mengirim pesanan ini, Anda menyetujui <a href="/syarat-ketentuan#ketentuan-olahraga-urban">Ketentuan Olahraga Urban &amp; Padel</a> serta <a href="/kebijakan-privasi">Kebijakan Privasi (UU PDP No. 27/2022)</a>. VIST berperan sebagai direktori penjadwalan, sedangkan pembayaran dan keselamatan bermain ditangani langsung bersama pengelola arena.' ?></p>
              <button type="submit" id="usSubmitBtn" class="btn btn-primary us-submit-btn">
            <?= $lang === 'en' ? 'Lock Slot & Confirm Booking' : 'Kunci Slot & Konfirmasi Booking' ?>
          </button>
        </form>

        <div id="usReceiptBox" class="us-receipt hidden" aria-live="polite"></div>
      </aside>
    </div>
  </section>

  <section class="us-community-grid" aria-label="<?= $lang === 'en' ? 'Community sparring and arena reviews' : 'Komunitas sparring dan ulasan arena' ?>">
    <div class="us-panel-box">
      <div class="us-panel-head">
        <h3><?= $lang === 'en' ? 'Live Open-Play & Sparring Feed' : 'Sesi Open-Play & Sparring Hari Ini' ?></h3>
        <span class="us-iso-tag" id="usOpenPlayCount">0</span>
      </div>
      <div id="usOpenPlayList" class="us-openplay-list"></div>
    </div>

    <div class="us-panel-box">
      <div class="us-panel-head">
        <h3><?= $lang === 'en' ? 'Athlete Reviews & Ratings' : 'Ulasan & Rating Atlet Urban' ?></h3>
        <span class="us-rating-pill" id="usRatingSummary">★ <?= number_format((float)$initialSchedule['rating_avg'], 1) ?> (<?= (int)$initialSchedule['rating_count'] ?>)</span>
      </div>
      <form id="usReviewForm" class="us-review-form" novalidate>
        <div class="us-form-row-2">
          <input type="text" id="usRevName" class="input" maxlength="75" value="<?= e($prefillName) ?>" placeholder="<?= $lang === 'en' ? 'Your name' : 'Nama Anda' ?>" required>
          <select id="usRevRating" class="input" aria-label="<?= $lang === 'en' ? 'Rating' : 'Bintang rating' ?>">
            <option value="5">★★★★★ (5/5)</option>
            <option value="4">★★★★☆ (4/5)</option>
            <option value="3">★★★☆☆ (3/5)</option>
            <option value="2">★★☆☆☆ (2/5)</option>
            <option value="1">★☆☆☆☆ (1/5)</option>
          </select>
        </div>
        <textarea id="usRevBody" class="input" rows="2" maxlength="380" placeholder="<?= $lang === 'en' ? 'Share court condition, lighting, or booking experience...' : 'Bagikan kondisi lapangan, lampu, atau pengalaman booking...' ?>" required></textarea>
        <div class="us-rev-foot">
          <span id="usRevFeedback" class="us-rev-msg" aria-live="polite"></span>
          <button type="submit" class="btn btn-sm btn-primary"><?= $lang === 'en' ? 'Post Review' : 'Kirim Ulasan' ?></button>
        </div>
      </form>
      <div id="usReviewsList" class="us-reviews-list"></div>
    </div>
  </section>

  <?php else: ?>
  <section class="us-empty-state" aria-labelledby="usEmptyHeading">
    <div class="us-empty-badge"><?= $lang === 'en' ? 'OPEN FOR OFFICIAL TENANTS · 0% COMMISSION' : 'TERBUKA UNTUK MITRA RESMI · 0% KOMISI' ?></div>
    <h2 id="usEmptyHeading"><?= $lang === 'en' ? 'No Urban Sports Venues Listed Yet' : 'Belum Ada Venue Olahraga Urban Terdaftar' ?></h2>
    <p><?= $lang === 'en'
      ? 'This directory is intentionally kept clean so only verified, official venue owners list their own padel, mini soccer, futsal, badminton, tennis, climbing, or gym arenas under standard VIST listing rules.'
      : 'Direktori ini sengaja dikosongkan agar hanya pemilik atau pengelola resmi yang mendaftarkan sendiri venue padel, mini soccer, futsal, badminton, tenis, panjat dinding, atau gym sesuai aturan pasang iklan VIST.' ?></p>
    <div class="us-empty-actions">
      <a class="btn btn-primary" href="<?= $user ? '/dashboard?cat=olahraga-urban' : '/masuk' ?>"><?= $lang === 'en' ? 'List Your Venue Now' : 'Pasang Iklan Venue Sekarang' ?></a>
      <a class="btn btn-ghost" href="/syarat-ketentuan"><?= $lang === 'en' ? 'Read Listing Rules' : 'Baca Aturan Pasang Iklan' ?></a>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($activeVenue !== null): ?>
  <section class="us-partner-section" aria-labelledby="partnerDirHeading">
    <?php
      $partnerAds = [];
      try {
          $stPart = $pdo->prepare("SELECT p.id, p.slug, p.title, p.city, p.province, p.landmark, p.price_amount, p.price_unit, p.is_verified, p.is_featured,
              (SELECT ph.file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
              FROM properties p
              WHERE p.status = 'published' AND p.category = :cat
              ORDER BY p.is_featured DESC, p.is_verified DESC, p.id DESC
              LIMIT 12");
          $stPart->execute([':cat' => 'olahraga-urban']);
          $partnerAds = $stPart->fetchAll();
      } catch (Throwable $ePart) {
          $partnerAds = [];
      }
      $pasangHref = $user ? '/dashboard?cat=olahraga-urban' : '/masuk';
    ?>
    <div class="us-partner-cta">
      <div class="us-partner-cta-copy">
        <span class="us-iso-tag"><?= $lang === 'en' ? '0% COMMISSION · SAME VIST AD RULES' : '0% KOMISI · ATURAN PASANG IKLAN RESMI VIST' ?></span>
        <h2 id="partnerDirHeading"><?= $lang === 'en' ? 'Own a Padel, Futsal, Tennis, or Gym Venue? List on VIST' : 'Punya Venue Padel, Futsal, Tenis, atau Gym? Pasang Iklan di VIST' ?></h2>
        <p><?= $lang === 'en' ? 'Fully integrated with official VIST listing rules: free registration, admin verification, direct 0% commission WhatsApp inquiries, and optional Featured Ads.' : 'Terintegrasi penuh dengan aturan pasang iklan resmi VIST: pendaftaran gratis, verifikasi & moderasi admin, kontak WhatsApp langsung 0% komisi, serta opsi Iklan Sorotan.' ?></p>
      </div>
      <div class="us-partner-cta-actions">
        <a class="btn btn-primary" href="<?= e($pasangHref) ?>"><?= $lang === 'en' ? 'List Your Venue' : 'Pasang Iklan Venue' ?></a>
        <a class="btn btn-ghost" href="/syarat-ketentuan"><?= $lang === 'en' ? 'Listing Rules' : 'Aturan Pasang Iklan' ?></a>
      </div>
    </div>
    <?php if (!empty($partnerAds)): ?>
      <div class="us-partner-head">
        <h3><?= $lang === 'en' ? 'Verified Urban Sports Partner Listings' : 'Direktori Mitra Olahraga Urban Terverifikasi' ?></h3>
        <span class="us-partner-count"><?= count($partnerAds) ?> <?= $lang === 'en' ? 'verified listings' : 'iklan aktif' ?></span>
      </div>
      <div class="us-partner-grid">
        <?php foreach ($partnerAds as $ad):
          $adImg = !empty($ad['cover_photo']) ? (string)$ad['cover_photo'] : seo_category_default_cover('olahraga-urban', (int)$ad['id']);
        ?>
          <a class="us-partner-card" href="/properti/<?= e((string)$ad['slug']) ?>">
            <div class="us-partner-media">
              <img src="<?= e($adImg) ?>" alt="<?= e((string)$ad['title']) ?>" loading="lazy" decoding="async">
              <?php if (!empty($ad['is_featured'])): ?>
                <span class="us-partner-badge is-feat"><?= $lang === 'en' ? 'Featured' : 'Sorotan' ?></span>
              <?php elseif (!empty($ad['is_verified'])): ?>
                <span class="us-partner-badge"><?= $lang === 'en' ? 'Verified' : 'Terverifikasi' ?></span>
              <?php endif; ?>
            </div>
            <div class="us-partner-body">
              <div class="us-partner-loc"><?= e((string)$ad['city']) ?>, <?= e((string)$ad['province']) ?></div>
              <h4><?= e((string)$ad['title']) ?></h4>
              <div class="us-partner-price">Rp<?= number_format((int)$ad['price_amount'], 0, ',', '.') ?> <span>/ <?= e((string)$ad['price_unit']) ?></span></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</main>

<div id="usLookupModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="usLookupTitle">
  <div class="modal-backdrop" data-us-close-modal="1"></div>
  <div class="modal-card us-modal-card">
    <div class="modal-head">
      <h3 id="usLookupTitle"><?= $lang === 'en' ? 'Verify or Cancel Booking' : 'Verifikasi / Batalkan Booking' ?></h3>
      <button type="button" class="btn btn-icon" data-us-close-modal="1" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">✕</button>
    </div>
    <form id="usLookupForm" class="us-form" novalidate>
      <div class="us-field">
        <label for="usLookupCode"><?= $lang === 'en' ? 'ISO Booking Code' : 'Kode Booking ISO' ?></label>
        <input type="text" id="usLookupCode" class="input" placeholder="VST-URB-20261231-XXXXXX" required>
      </div>
      <div class="us-field">
        <label for="usLookupPhone4"><?= $lang === 'en' ? 'Last 4 Digits of WhatsApp' : '4 Digit Terakhir Nomor WhatsApp' ?></label>
        <input type="text" id="usLookupPhone4" class="input" maxlength="4" inputmode="numeric" placeholder="7128" required>
      </div>
      <button type="submit" class="btn btn-primary us-submit-btn"><?= $lang === 'en' ? 'Check Status' : 'Cek Status Jadwal' ?></button>
    </form>
    <div id="usLookupResult" class="us-lookup-result hidden" aria-live="polite"></div>
  </div>
</div>

<div id="usWaitlistModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="usWaitlistTitle">
  <div class="modal-backdrop" data-us-close-waitlist="1"></div>
  <div class="modal-card us-modal-card">
    <div class="modal-head">
      <h3 id="usWaitlistTitle"><?= $lang === 'en' ? 'Join Priority Waitlist' : 'Masuk Daftar Tunggu Prioritas' ?></h3>
      <button type="button" class="btn btn-icon" data-us-close-waitlist="1" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">✕</button>
    </div>
    <p id="usWaitlistSlotInfo" class="section-sub"></p>
    <form id="usWaitlistForm" class="us-form" novalidate>
      <div class="us-field">
        <label for="usWaitName"><?= $lang === 'en' ? 'Full Name' : 'Nama Lengkap' ?></label>
        <input type="text" id="usWaitName" class="input" maxlength="85" value="<?= e($prefillName) ?>" required>
      </div>
      <div class="us-field">
        <label for="usWaitPhone"><?= $lang === 'en' ? 'WhatsApp Number' : 'Nomor WhatsApp' ?></label>
        <input type="tel" id="usWaitPhone" class="input" maxlength="20" placeholder="08xxxxxxxxxx" required>
      </div>
      <div id="usWaitFeedback" class="us-feedback hidden" role="alert"></div>
      <button type="submit" class="btn btn-primary us-submit-btn"><?= $lang === 'en' ? 'Join Waitlist' : 'Daftar Antrean Slot' ?></button>
    </form>
  </div>
</div>

<?= render_site_footer($lang, $cfg ?? []) ?>

<nav id="mobileAppNav" class="mobile-app-nav" aria-label="<?= $lang === 'en' ? 'Bottom navigation' : 'Navigasi bawah' ?>">
  <a class="mnav-item" href="/">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
    <span><?= $lang === 'en' ? 'Home' : 'Beranda' ?></span>
  </a>
  <a class="mnav-item active" href="/olahraga-urban" aria-current="page">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/></svg>
    <span><?= $lang === 'en' ? 'Sports' : 'Olahraga' ?></span>
  </a>
  <a class="mnav-item" href="/laundry">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13.5" r="4"/><path d="M8 6.5h2M14 6.5h2"/></svg>
    <span>Laundry</span>
  </a>
  <a class="mnav-item" href="/artikel">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h8M8 17h5"/></svg>
    <span><?= $lang === 'en' ? 'Journal' : 'Jurnal' ?></span>
  </a>
  <a class="mnav-item" href="<?= $user ? '/dashboard?cat=olahraga-urban' : '/masuk' ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
    <span><?= $lang === 'en' ? 'List Ad' : 'Pasang' ?></span>
  </a>
</nav>

<script id="usBootstrapData" type="application/json"><?= json_encode([
    'lang' => $lang,
    'activeSlug' => $activeVenue !== null ? $activeVenue['slug'] : '',
    'catalog' => $catalog,
    'initialSchedule' => $initialSchedule,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="/assets/urban-sports.js?v=2" defer></script>
</body>
</html>
