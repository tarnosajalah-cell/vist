<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/destinations.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();
track_page_visit('home');

$cfg = app_config();
$pdo = db();
$user = current_user();
$lang = current_lang();
$affiliateOffers = active_affiliate_offers($pdo, 6);
seed_nusantara_locations($pdo);
$nusantaraSpots = nusantara_destinations();

$q = sanitize_search_input((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? ''));
$citySlug = sanitize_url_slug((string)($_GET['city_slug'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'terbaru'));
$maxPrice = (int)($_GET['max_price'] ?? 0);

$allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan'];
if (!in_array($cat, $allowedCats, true)) {
    $cat = '';
}
$recPack = contextual_recommendation_pack($cat, $citySlug, $lang);
$souvenirList = nusantara_souvenirs($citySlug);
$initialSlide = match ($cat) {
    'kos' => 3,
    'homestay' => 5,
    'apartemen' => 6,
    'penginapan' => 7,
    default => 0,
};
$initialHeroSrc = match ($initialSlide) {
    3 => '/assets/studio-vist.webp',
    5 => '/assets/hero-homestay-terrace.webp',
    6 => '/assets/hero-apartemen-skyline.webp',
    7 => '/assets/hero-raja-ampat-resort.webp',
    default => '/assets/hero-beach.webp',
};
$searchPlaceholder = match ($cat) {
    'kos' => $lang === 'en' ? 'Search campus, industrial park, or city (UI, Cikarang, UGM)...' : 'Cari kampus, kawasan pabrik, atau kota (UI, Cikarang, UGM)...',
    'apartemen' => $lang === 'en' ? 'Search CBD, MRT/LRT, or city (SCBD, BSD, Bandung)...' : 'Cari pusat bisnis, MRT/LRT, atau kota (SCBD, BSD, Bandung)...',
    'homestay' => $lang === 'en' ? 'Search tourism village or city (Ubud, Borobudur, Toba)...' : 'Cari desa wisata atau kota (Ubud, Borobudur, Danau Toba)...',
    'penginapan' => $lang === 'en' ? 'Search destination, beach, or city (Bali, Lombok, Raja Ampat)...' : 'Cari destinasi wisata, pantai, atau kota (Bali, Lombok, Raja Ampat)...',
    default => t('search_placeholder'),
};

$where = ["p.status = 'published'"];
$params = [];

if ($q !== '') {
    $where[] = '(p.title LIKE ? OR p.city LIKE ? OR p.province LIKE ? OR p.landmark LIKE ? OR p.facilities LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($cat !== '') {
    $where[] = 'p.category = ?';
    $params[] = $cat;
}
if ($citySlug !== '') {
    $where[] = 'p.city_slug = ?';
    $params[] = $citySlug;
}
if ($maxPrice > 0) {
    $where[] = 'p.price_amount <= ?';
    $params[] = $maxPrice;
}

$orderBy = match ($sort) {
    'termurah' => 'p.price_amount ASC, p.created_at DESC',
    'populer' => 'p.views_count DESC, p.is_featured DESC, p.created_at DESC',
    default => 'p.is_featured DESC, p.created_at DESC',
};

$sql = "SELECT p.*, (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
        FROM properties p
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $orderBy . "
        LIMIT 36";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$properties = $stmt->fetchAll();

$locations = $pdo->query('SELECT province, city, city_slug, landmark FROM locations ORDER BY id ASC LIMIT 8')->fetchAll();

$activeCityName = '';
if ($citySlug !== '') {
    $cStmt = $pdo->prepare('SELECT city FROM locations WHERE city_slug = ? LIMIT 1');
    $cStmt->execute([$citySlug]);
    $activeCityName = (string)($cStmt->fetchColumn() ?: ucwords(str_replace('-', ' ', $citySlug)));
}

$base = seo_base_url();
$pageTitle = $lang === 'en'
    ? 'VIST — Visit My Indonesia | Homestays, Villas, Boarding Rooms & Apartments'
    : 'VIST — Kunjungi Indonesiaku | Homestay, Penginapan, Kos & Apartemen';
$pageDesc = $lang === 'en'
    ? 'Explore curated homestays, villas, apartments, and boarding rooms across Indonesia directly from local hosts with zero commission.'
    : 'Kunjungi Indonesiaku bersama VIST: direktori homestay, penginapan wisata, kos eksklusif, dan apartemen seluruh Indonesia langsung dari pemilik tanpa perantara.';
$canonical = $base . '/';

if ($cat !== '' && $activeCityName !== '') {
    $pageTitle = seo_category_label($cat) . ' — ' . $activeCityName . ' | ' . $cfg['app_name'];
    $canonical = $base . '/lokasi/' . $citySlug . '?cat=' . $cat;
} elseif ($activeCityName !== '') {
    $pageTitle = ($lang === 'en' ? 'Stays & Rooms in ' : 'Penginapan, Homestay & Kos di ') . $activeCityName . ' | ' . $cfg['app_name'];
    $canonical = $base . '/lokasi/' . $citySlug;
} elseif ($cat !== '') {
    $pageTitle = seo_category_label($cat) . ' Indonesia | ' . $cfg['app_name'];
    $canonical = $base . '/kategori/' . $cat;
}

$regionalGuides = $lang === 'en' ? [
    [
        'tag' => 'Bali & Nusa Tenggara',
        'title' => 'Canggu, Ubud & Labuan Bajo',
        'desc' => 'Fly into Ngurah Rai (DPS) or Komodo Airport (LBJ). Dry season runs April–October with calm seas for island hopping. Private homestays and boutique villas range from Rp350.000–Rp1.800.000/night.',
        'foot' => 'Best for: Remote work, surf & island trips',
        'href' => '/lokasi/badung',
    ],
    [
        'tag' => 'Greater Jakarta & Banten',
        'title' => 'BSD City, Airport Soetta & SCBD',
        'desc' => 'Direct access via Soekarno-Hatta Airport (CGK), Airport Rail Link, and MRT Jakarta. Ideal for business travelers and commuters looking for monthly boarding rooms (Rp1,2M–Rp3,5M/month) or transit studios.',
        'foot' => 'Best for: Business transit, expo & commuters',
        'href' => '/lokasi/tangerang',
    ],
    [
        'tag' => 'West Java Highlands',
        'title' => 'Bandung, Dago & Lembang',
        'desc' => 'Reachable in 45 minutes from Jakarta via Whoosh high-speed rail (Padalarang/Tegalluar). Cool highland weather, culinary districts, and family homestays from Rp300.000/night.',
        'foot' => 'Best for: Weekend escapes & university stays',
        'href' => '/lokasi/bandung',
    ],
    [
        'tag' => 'Yogyakarta & Central Java',
        'title' => 'Sleman, Malioboro & Dieng Plateau',
        'desc' => 'Served by Yogyakarta International Airport (YIA) with direct airport train to Tugu Station. Rich heritage sites, student boarding rooms around UGM, and cozy mountain homestays in Wonosobo.',
        'foot' => 'Best for: Cultural travel & long-term study',
        'href' => '/lokasi/sleman',
    ],
    [
        'tag' => 'East Java Gateway',
        'title' => 'Surabaya, Juanda & Bromo Corridor',
        'desc' => 'Main hub via Juanda Airport (SUB) for Mount Bromo and Ijen Crater overland routes. Wide selection of clean transit rooms near the airport and serviced apartments in West Surabaya.',
        'foot' => 'Best for: Volcano overland & trade hubs',
        'href' => '/lokasi/surabaya',
    ],
    [
        'tag' => 'Archipelago Direct',
        'title' => 'Zero-Commission Host Network',
        'desc' => 'Every listing on VIST connects you directly to the property manager via WhatsApp so you can verify room availability, negotiate monthly rates, and schedule a live video tour.',
        'foot' => 'Open for hosts across all 38 Indonesian provinces',
        'href' => '/auth.php?mode=register',
    ],
] : [
    [
        'tag' => 'Bali & Nusa Tenggara',
        'title' => 'Canggu, Ubud hingga Labuan Bajo',
        'desc' => 'Akses utama via Bandara Ngurah Rai (DPS) dan Komodo (LBJ). Musim kemarau April–Oktober paling ideal untuk wisata bahari. Tarif homestay dan vila tropis berkisar Rp350.000–Rp1.800.000/malam.',
        'foot' => 'Cocok untuk: Liburan, kerja jarak jauh & wisata bahari',
        'href' => '/lokasi/badung',
    ],
    [
        'tag' => 'Jabodetabek & Banten',
        'title' => 'Bandara Soetta, BSD City & SCBD',
        'desc' => 'Terhubung Kereta Bandara, KRL Commuter Line, dan MRT Jakarta. Pilihan favorit pelancong transit maupun pekerja dengan kisaran kos eksklusif Rp1,2 juta–Rp3,5 juta/bulan.',
        'foot' => 'Cocok untuk: Dinas kantor, pameran ICE BSD & transit',
        'href' => '/lokasi/tangerang',
    ],
    [
        'tag' => 'Jawa Barat & Priangan',
        'title' => 'Bandung, Dago & Sekitar ITB',
        'desc' => 'Hanya sekitar 45 menit dari Jakarta naik Kereta Cepat Whoosh (Stasiun Padalarang/Tegalluar). Udara sejuk, wisata kuliner, serta banyak homestay keluarga mulai Rp300.000/malam.',
        'foot' => 'Cocok untuk: Liburan akhir pekan & mahasiswa',
        'href' => '/lokasi/bandung',
    ],
    [
        'tag' => 'Yogyakarta & Jawa Tengah',
        'title' => 'Sleman, Malioboro & Dataran Tinggi Dieng',
        'desc' => 'Didukung Kereta Bandara YIA langsung ke Stasiun Tugu. Sangat kuat untuk kos sekitar kampus UGM serta homestay rombongan menuju Candi Borobudur dan Dieng di Wonosobo.',
        'foot' => 'Cocok untuk: Wisata budaya, keluarga & studi',
        'href' => '/lokasi/sleman',
    ],
    [
        'tag' => 'Gerbang Jawa Timur',
        'title' => 'Surabaya, Juanda & Jalur Bromo',
        'desc' => 'Titik awal paling praktis dari Bandara Juanda (SUB) menuju Gunung Bromo, Malang, dan Kawah Ijen. Tersedia banyak penginapan transit dekat bandara maupun apartemen harian.',
        'foot' => 'Cocok untuk: Perjalanan bisnis & tur Bromo-Ijen',
        'href' => '/lokasi/surabaya',
    ],
    [
        'tag' => '38 Provinsi Indonesia',
        'title' => 'Jaringan Pemilik Langsung Tanpa Komisi',
        'desc' => 'Seluruh iklan di VIST terhubung langsung ke WhatsApp pengelola agar penyewa bisa cek kamar kosong hari ini, minta video call unit, dan bernegosiasi tarif sewa bulanan.',
        'foot' => 'Terbuka gratis untuk pemilik hunian se-Indonesia',
        'href' => '/auth.php?mode=register',
    ],
];

$homeFaqs = $lang === 'en' ? [
    ['q' => 'What does VIST (vist.my.id) mean?', 'a' => 'VIST stands for "Visit My Indonesia" (Kunjungi Indonesiaku) — an open directory connecting travelers, students, and workers directly with homestays, boarding rooms, apartments, and lodges across Indonesia.'],
    ['q' => 'Are there booking commissions on VIST?', 'a' => 'No. VIST connects guests directly to property owners via WhatsApp with 0% booking commission, so you get transparent local rates.'],
    ['q' => 'How can property owners list their stay on VIST?', 'a' => 'Create a free host account, enter your city, nearest landmark, and amenities, and upload photos directly from your phone (auto-compressed to fast WebP).'],
] : [
    ['q' => 'Apa itu VIST (vist.my.id)?', 'a' => 'VIST berarti Kunjungi Indonesiaku (Visit My Indonesia) — direktori hunian dan penginapan seluruh Indonesia yang menghubungkan pencari kos, homestay, apartemen, dan vila langsung dengan pemiliknya.'],
    ['q' => 'Apakah ada potongan komisi saat menyewa lewat VIST?', 'a' => 'Tidak ada. Seluruh komunikasi dan kesepakatan tarif dilakukan langsung antara calon penyewa dan pemilik melalui WhatsApp sehingga harga tetap transparan.'],
    ['q' => 'Bagaimana cara pemilik kos atau homestay memasang iklan?', 'a' => 'Cukup daftar akun pemilik gratis, isi kota, patokan lokasi terdekat, fasilitas, lalu unggah foto langsung dari kamera atau galeri HP Anda.'],
];

$schemas = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => 'VIST — Kunjungi Indonesiaku',
        'alternateName' => 'Visit My Indonesia',
        'url' => $base . '/',
        'potentialAction' => [
            '@type' => 'SearchAction',
            'target' => $base . '/?q={search_term_string}',
            'query-input' => 'required name=search_term_string',
        ],
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => 'VIST — Kunjungi Indonesiaku',
        'url' => $base . '/',
        'logo' => $base . '/assets/og-default.webp',
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static fn(array $item): array => [
            '@type' => 'Question',
            'name' => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $homeFaqs),
    ],
];
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $pageTitle,
    'description' => $pageDesc,
    'canonical' => $canonical,
    'preload_image' => $initialHeroSrc,
    'schemas' => $schemas,
]) ?>
</head>
<body>
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Langsung ke konten utama' ?></a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span>VIST</span>
      <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
    </a>
    <nav class="nav-actions">
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="pwaInstallBtn" class="btn btn-sm hidden"><?= e(t('btn_install')) ?></button>
      <button type="button" id="favFilterBtn" class="btn btn-sm" aria-label="Favorit">♡ <span id="favCountBadge" class="badge-count">0</span></button>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
      <?php if ($user): ?>
        <a class="btn btn-primary btn-sm" href="/dashboard"><?= e(t('btn_dashboard')) ?></a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="/masuk">
          <span class="desktop-only"><?= e(t('btn_post_full')) ?></span>
          <span class="mobile-only"><?= e(t('btn_post_short')) ?></span>
        </a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<main id="mainContent" class="container">
  <section class="hero-wrap">
    <div id="heroCarousel" class="hero-carousel" aria-roledescription="carousel">
      <div class="hero-slide<?= $initialSlide === 0 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 0 ? '/assets/hero-beach.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-beach.webp" alt="Pantai dan Vila Tropis Indonesia — VIST Kunjungi Indonesiaku" <?= $initialSlide === 0 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill">VIST · <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Beachfront & Villas' : 'Pantai & Vila Tropis' ?></span>
        </div>
        <?php if ($activeCityName !== ''): ?>
          <h1><?= $lang === 'en' ? 'Curated stays in ' . e($activeCityName) . '.' : 'Hunian pilihan di ' . e($activeCityName) . '.' ?></h1>
        <?php elseif ($cat !== ''): ?>
          <h1><?= e(seo_category_label($cat)) ?> <?= $lang === 'en' ? 'across Indonesia.' : 'pilihan di seluruh Indonesia.' ?></h1>
        <?php else: ?>
          <h1><?= e(t('hero_title')) ?></h1>
        <?php endif; ?>
        <p><?= e(t('hero_sub')) ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 1 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 1 ? '/assets/hero-bedroom.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-bedroom.webp" alt="Kamar Tidur Penginapan & Homestay Modern Indonesia" <?= $initialSlide === 1 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Boutique Rooms' : 'Kamar Tidur Pilihan' ?></span>
          <span class="glass-pill"><?= e(t('hero_badge_1')) ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Rest in sunlit, curated rooms.' : 'Istirahat nyaman di kamar pilihan.' ?></h2>
        <p><?= $lang === 'en' ? 'Clean modern bedrooms, private balconies, and warm Indonesian hospitality—book directly with verified hosts.' : 'Kamar bersih bergaya modern, balkon tropis, dan fasilitas lengkap—hubungi pemilik langsung tanpa biaya perantara.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 2 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 2 ? '/assets/hero-indonesia.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-indonesia.webp" alt="Panorama Destinasi Wisata Indonesia — Raja Ampat, Bali, Bromo" <?= $initialSlide === 2 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Archipelago Escapes' : 'Destinasi Nusantara' ?></span>
          <span class="glass-pill">Bali · Lombok · Jogja · Raja Ampat</span>
        </div>
        <h2><?= $lang === 'en' ? 'Stay close to every iconic landmark.' : 'Menginap dekat ikon wisata Nusantara.' ?></h2>
        <p><?= $lang === 'en' ? 'Discover homestays and resorts near beaches, volcanoes, temples, and highland escapes across 38 provinces.' : 'Temukan homestay dan penginapan strategis dekat pantai, pegunungan, candi, hingga pusat kuliner di 38 provinsi.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 3 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 3 ? '/assets/studio-vist.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/studio-vist.webp" alt="Apartemen dan Kos Eksklusif Modern Perkotaan" <?= $initialSlide === 3 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'City Stays & Studios' : 'Kos & Apartemen Kota' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Daily · Monthly · Yearly' : 'Harian · Bulanan · Tahunan' ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Smart stays near campuses & hubs.' : 'Hunian praktis dekat kampus & pusat bisnis.' ?></h2>
        <p><?= $lang === 'en' ? 'Flexible boarding rooms and city apartments close to MRT/KRL stations, airports, and business districts.' : 'Pilihan kos eksklusif dan apartemen strategis dekat stasiun KRL/MRT, bandara, perkantoran, dan kampus favorit.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 4 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 4 ? '/assets/hero-ubud-villa.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-ubud-villa.webp" alt="Vila Kolam Infinity Ubud Bali dan Panorama Sawah Terasering" <?= $initialSlide === 4 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Private Pool Villas' : 'Vila & Kolam Infinity' ?></span>
          <span class="glass-pill">Ubud · Canggu · Uluwatu</span>
        </div>
        <h2><?= $lang === 'en' ? 'Wake up above emerald rice terraces.' : 'Bangun pagi di tepi sawah & kolam tropis.' ?></h2>
        <p><?= $lang === 'en' ? 'Handpicked private villas with serene sunrise views, teak architecture, and direct owner booking.' : 'Koleksi vila privat bernuansa kayu jati dengan panorama hijau menenangkan, langsung terhubung ke pemilik.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 5 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 5 ? '/assets/hero-homestay-terrace.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-homestay-terrace.webp" alt="Teras Homestay Tropis Modern dan Nyaman untuk Keluarga" <?= $initialSlide === 5 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Warm Homestays' : 'Homestay Keluarga' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Tropical Garden Living' : 'Teras Asri & Nyaman' ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Feel at home wherever you travel.' : 'Hangatnya homestay serasa di rumah sendiri.' ?></h2>
        <p><?= $lang === 'en' ? 'Airy sunlit terraces, lush tropical gardens, and welcoming local hosts across Indonesia.' : 'Teras sejuk penuh tanaman tropis, ruang bersih estetik, dan keramahan tuan rumah lokal di seluruh Nusantara.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 6 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 6 ? '/assets/hero-apartemen-skyline.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-apartemen-skyline.webp" alt="Apartemen Modern Minimalis dengan Panorama Langit Kota" <?= $initialSlide === 6 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Executive Apartments' : 'Apartemen Eksekutif' ?></span>
          <span class="glass-pill">Jakarta · Surabaya · Bandung</span>
        </div>
        <h2><?= $lang === 'en' ? 'Minimalist city living with skyline views.' : 'Apartemen modern berpanorama langit kota.' ?></h2>
        <p><?= $lang === 'en' ? 'Move-in ready apartments with panoramic windows, high-speed Wi-Fi, and effortless urban mobility.' : 'Unit siap huni dengan jendela panoramik, interior terang minimalis, dan akses cepat ke pusat bisnis.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 7 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 7 ? '/assets/hero-raja-ampat-resort.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-raja-ampat-resort.webp" alt="Resor Eco Atas Air Laguna Biru Raja Ampat Indonesia" <?= $initialSlide === 7 ? 'fetchpriority="high"' : '' ?> decoding="async">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Island Eco-Resorts' : 'Resor Pulau & Laguna' ?></span>
          <span class="glass-pill">Raja Ampat · Labuan Bajo · Belitung</span>
        </div>
        <h2><?= $lang === 'en' ? 'Drift above crystal-clear turquoise lagoons.' : 'Menepi di atas laguna biru sejernih kristal.' ?></h2>
        <p><?= $lang === 'en' ? 'Unforgettable overwater bungalows and island retreats across Indonesia’s marine paradises.' : 'Penginapan tepi laut dan resor atas air terbaik di surga bahari timur hingga barat Indonesia.' ?></p>
      </div>

      <div class="carousel-dots" id="heroDots">
        <button type="button" class="carousel-dot<?= $initialSlide === 0 ? ' active' : '' ?>" data-slide-to="0" aria-label="Slide 1"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 1 ? ' active' : '' ?>" data-slide-to="1" aria-label="Slide 2"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 2 ? ' active' : '' ?>" data-slide-to="2" aria-label="Slide 3"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 3 ? ' active' : '' ?>" data-slide-to="3" aria-label="Slide 4"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 4 ? ' active' : '' ?>" data-slide-to="4" aria-label="Slide 5"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 5 ? ' active' : '' ?>" data-slide-to="5" aria-label="Slide 6"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 6 ? ' active' : '' ?>" data-slide-to="6" aria-label="Slide 7"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 7 ? ' active' : '' ?>" data-slide-to="7" aria-label="Slide 8"></button>
      </div>
      <div class="carousel-controls">
        <button type="button" class="carousel-btn" id="heroPrev" aria-label="Sebelumnya">‹</button>
        <button type="button" class="carousel-btn" id="heroNext" aria-label="Berikutnya">›</button>
      </div>
    </div>

    <form class="search-panel" method="get" action="/">
      <div class="search-tabs" role="navigation" aria-label="Kategori hunian">
        <a class="search-tab <?= $cat === '' && $citySlug === '' ? 'active' : '' ?>" href="<?= $citySlug !== '' ? '/lokasi/' . e($citySlug) : '/' ?>"><?= e(t('btn_all')) ?></a>
        <?php foreach ($allowedCats as $c):
          $tabHref = $citySlug !== '' ? '/?cat=' . rawurlencode($c) . '&city_slug=' . rawurlencode($citySlug) : '/kategori/' . rawurlencode($c);
        ?>
          <a class="search-tab <?= $cat === $c ? 'active' : '' ?>" href="<?= e($tabHref) ?>"><?= e(seo_category_label($c)) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="search-grid">
        <div class="field-wrap suggest-wrap">
          <input id="qInput" class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="<?= e($searchPlaceholder) ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="qSuggest" aria-expanded="false">
          <button type="button" class="clear-btn hidden" data-clear-target="qInput" aria-label="Clear">×</button>
          <div id="qSuggest" class="suggest-menu hidden" role="listbox"></div>
        </div>
        <select id="catSelect" class="select" name="cat" aria-label="Category">
          <option value=""><?= e(t('all_categories')) ?></option>
          <?php foreach ($allowedCats as $c): ?>
            <option value="<?= e($c) ?>" <?= $cat === $c ? 'selected' : '' ?>><?= e(seo_category_label($c)) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="select" name="sort" aria-label="Sort">
          <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>><?= e(t('sort_latest')) ?></option>
          <option value="termurah" <?= $sort === 'termurah' ? 'selected' : '' ?>><?= e(t('sort_cheapest')) ?></option>
          <option value="populer" <?= $sort === 'populer' ? 'selected' : '' ?>><?= e(t('sort_popular')) ?></option>
        </select>
        <button class="btn btn-primary" type="submit"><?= e(t('btn_search')) ?></button>
      </div>
      <div class="chip-row">
        <?php foreach ($locations as $loc):
          $chipHref = $cat !== '' ? '/?cat=' . rawurlencode($cat) . '&city_slug=' . rawurlencode($loc['city_slug']) : '/lokasi/' . rawurlencode($loc['city_slug']);
        ?>
          <a class="chip <?= $citySlug === $loc['city_slug'] ? 'active' : '' ?>" href="<?= e($chipHref) ?>"><?= e($loc['city']) ?></a>
        <?php endforeach; ?>
      </div>
    </form>
  </section>

  <section class="section reveal">
    <div class="bento-showcase">
      <a class="visual-tile" href="/kategori/homestay">
        <img src="/assets/card-homestay.webp" alt="Homestay dan Vila Tropis Indonesia" width="640" height="360" loading="lazy" decoding="async">
        <span class="glass-pill" style="width:fit-content;"><?= e(seo_category_label('homestay')) ?> &amp; <?= e(seo_category_label('penginapan')) ?></span>
        <h2 style="font-size:1.2rem;margin:8px 0 4px;"><?= $lang === 'en' ? 'Tropical Homestays & Nature Escapes' : 'Homestay Tropis & Penginapan Wisata' ?></h3>
        <p><?= $lang === 'en' ? 'Warm local stays near beaches, highlands, and cultural heritage towns.' : 'Pilihan penginapan hangat dekat pantai, pegunungan, dan kawasan wisata favorit Nusantara.' ?></p>
      </a>
      <a class="visual-tile" href="/kategori/kos">
        <img src="/assets/card-kos.webp" alt="Kos Eksklusif dan Apartemen Kota" width="640" height="360" loading="lazy" decoding="async">
        <span class="glass-pill" style="width:fit-content;"><?= e(seo_category_label('kos')) ?> &amp; <?= e(seo_category_label('apartemen')) ?></span>
        <h2 style="font-size:1.2rem;margin:8px 0 4px;"><?= $lang === 'en' ? 'Urban Boarding Rooms & City Studios' : 'Kos Eksklusif & Apartemen Strategis' ?></h3>
        <p><?= $lang === 'en' ? 'Monthly and daily rooms close to airports, train hubs, offices, and campuses.' : 'Hunian bulanan maupun harian dekat bandara, stasiun KRL/MRT, perkantoran, dan kampus.' ?></p>
      </a>
    </div>
  </section>

  <section id="recShelf" class="rec-shelf hidden">
    <div class="section-head">
      <div>
        <h2 class="section-title"><?= e(t('rec_title')) ?></h2>
        <p class="section-sub"><?= e(t('rec_sub')) ?></p>
      </div>
    </div>
    <div id="recGrid" class="grid-3"></div>
  </section>

  <section class="section reveal">
    <div class="section-head">
      <div>
        <h2 class="section-title"><?= e(t('catalog_title')) ?></h2>
        <p class="section-sub"><?= count($properties) ?> <?= e(t('catalog_available')) ?><?= $activeCityName !== '' ? ' · ' . e($activeCityName) : '' ?>.</p>
      </div>
      <?php if ($q !== '' || $cat !== '' || $citySlug !== '' || $maxPrice > 0): ?>
        <a class="btn btn-sm" href="/"><?= e(t('reset_filter')) ?></a>
      <?php endif; ?>
    </div>

    <?php if (empty($properties)): ?>
      <div class="panel">
        <p style="margin-top:0;"><?= e(t('empty_state')) ?></p>
        <a class="btn btn-primary btn-sm" href="/daftar"><?= e(t('btn_first_post')) ?></a>
      </div>
    <?php else: ?>
      <div class="grid-3">
        <?php foreach ($properties as $p):
          $propUrl = '/properti/' . $p['slug'];
          $unitLabel = seo_unit_label((string)$p['price_unit']);
          $priceText = format_rupiah((int)$p['price_amount']) . '/' . $unitLabel;
          $facs = array_slice(array_filter(array_map('trim', explode(',', (string)($p['facilities'] ?? '')))), 0, 3);
          $coverSrc = !empty($p['cover_photo']) ? '/' . ltrim((string)$p['cover_photo'], '/') : '/assets/studio-vist.webp';
        ?>
        <article class="card reveal"
          data-prop-card
          data-prop-id="<?= (int)$p['id'] ?>"
          data-cat="<?= e($p['category']) ?>"
          data-city="<?= e($p['city']) ?>"
          data-price="<?= (int)$p['price_amount'] ?>"
          data-featured="<?= (int)$p['is_featured'] ?>">
          <div class="card-media">
            <a href="<?= e($propUrl) ?>">
              <img src="<?= e($coverSrc) ?>" alt="<?= e($p['title']) ?>" loading="lazy" decoding="async">
            </a>
            <div class="card-badges">
              <span class="pill"><?= e(seo_category_label((string)$p['category'])) ?></span>
              <?php if ((int)$p['is_featured'] === 1): ?>
                <span class="pill pill-accent"><?= e(t('badge_featured')) ?></span>
              <?php endif; ?>
              <?php if ((int)$p['is_verified'] === 1): ?>
                <span class="pill pill-ok"><?= e(t('badge_verified')) ?></span>
              <?php endif; ?>
            </div>
            <div class="card-tools">
              <button type="button" class="tool-fab" data-fav-btn="<?= (int)$p['id'] ?>" aria-label="Favorite">♡</button>
              <button type="button" class="tool-fab"
                data-cmp-btn="<?= (int)$p['id'] ?>"
                data-title="<?= e($p['title']) ?>"
                data-cat="<?= e(seo_category_label((string)$p['category'])) ?>"
                data-city="<?= e($p['city']) ?>"
                data-landmark="<?= e($p['landmark']) ?>"
                data-price-text="<?= e($priceText) ?>"
                data-facilities="<?= e($p['facilities'] !== '' ? $p['facilities'] : '-') ?>"
                data-url="<?= e($propUrl) ?>"
                aria-label="Compare">⇄</button>
            </div>
          </div>
          <div class="card-body">
            <div class="card-loc"><?= e($p['city']) ?>, <?= e($p['province']) ?> · <?= e($p['landmark']) ?></div>
            <h3 class="card-title"><a href="<?= e($propUrl) ?>"><?= e($p['title']) ?></a></h3>
            <?php if (!empty($facs)): ?>
              <div class="fac-list">
                <?php foreach ($facs as $f): ?>
                  <span class="fac-tag"><?= e($f) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="card-foot">
              <div class="price"><?= e(format_rupiah((int)$p['price_amount'])) ?> <small>/ <?= e($unitLabel) ?></small></div>
              <a class="btn btn-sm" href="<?= e($propUrl) ?>"><?= e(t('btn_detail')) ?></a>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php
$destPartnerOffer = null;
if (!empty($affiliateOffers)) {
    foreach ($affiliateOffers as $candAff) {
        $candCat = strtolower((string)($candAff['category'] ?? ''));
        if (in_array($candCat, ['attractions', 'wisata', 'hotel', 'flight', 'train', 'transport'], true)) {
            $destPartnerOffer = $candAff;
            break;
        }
    }
    if (!$destPartnerOffer) {
        $destPartnerOffer = $affiliateOffers[0];
    }
}
?>
<section class="section reveal" id="destinasiNusantara">
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= e($recPack['pill']) ?></span>
        <h2 class="section-title"><?= e($recPack['title']) ?></h2>
        <p class="section-sub"><?= e($recPack['sub']) ?></p>
      </div>
    </div>

    <div class="chip-row" id="destRegionTabs" style="margin-bottom:18px;">
      <?php foreach ($recPack['tabs'] as $ti => $tb): ?>
        <button type="button" class="chip <?= $ti === 0 ? 'active' : '' ?>" data-region-filter="<?= e($tb['key']) ?>"><?= e($tb['label']) ?></button>
      <?php endforeach; ?>
    </div>

    <div class="grid-3" id="destGrid">
      <?php foreach ($recPack['items'] as $sp):
        $osmUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$sp['lat']) . '&mlon=' . rawurlencode((string)$sp['lon']) . '#map=13/' . rawurlencode((string)$sp['lat']) . '/' . rawurlencode((string)$sp['lon']);
        $stayHref = '/?cat=' . rawurlencode((string)$recPack['target_cat']) . '&city_slug=' . rawurlencode((string)$sp['city_slug']);
        $photoSlug = (string)($sp['photo'] ?? $sp['city_slug']);
      ?>
      <article class="guide-card dest-card" data-region="<?= e($sp['region']) ?>">
        <div class="dest-media">
          <img src="/assets/dest/<?= e($photoSlug) ?>.webp" alt="<?= e($sp['name'] . ' — ' . $sp['province']) ?>" loading="lazy" width="768" height="432">
          <span class="dest-credit"><?= e((string)($sp['credit'] ?? 'Wikimedia Commons · CC')) ?></span>
          <?php if (!empty($sp['is_near_selected'])): ?>
            <span class="dest-near-badge"><?= $lang === 'en' ? 'Near Selected Area' : 'Dekat Lokasi Pilihan' ?></span>
          <?php endif; ?>
        </div>
        <span class="guide-meta"><?= e($lang === 'en' ? $sp['badge_en'] : $sp['badge_id']) ?></span>
        <h3><?= e($sp['name']) ?></h3>
        <div style="font-size:.78rem;font-weight:600;color:var(--accent);margin-bottom:6px;"><?= e($sp['province']) ?> · <?= e($sp['landmark']) ?></div>
        <p><?= e($lang === 'en' ? $sp['desc_en'] : $sp['desc_id']) ?></p>
        <div class="guide-foot" style="display:flex;flex-direction:column;gap:8px;margin-top:12px;">
          <div style="font-size:.75rem;color:var(--muted);">
            <?= e($lang === 'en' ? $sp['access_en'] : $sp['access_id']) ?> · <?= e($lang === 'en' ? $sp['season_en'] : $sp['season_id']) ?>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn btn-sm btn-primary" href="<?= e($stayHref) ?>"><?= e($recPack['cta']) ?></a>
            <a class="btn btn-sm" href="<?= e($osmUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Open Map' : 'Peta Lokasi' ?></a>
            <?php if ($destPartnerOffer): ?>
            <a class="btn btn-sm" href="/partner/<?= (int)$destPartnerOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$destPartnerOffer['partner_name']) ?>"><?= $lang === 'en' ? 'Partner Tickets ↗' : 'Tiket &amp; Promo Partner ↗' ?></a>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <div id="destMoreWrap" style="text-align:center;margin-top:18px;">
      <button type="button" id="destShowAllBtn" class="btn btn-sm"><?= $lang === 'en' ? 'Show All Destinations (32)' : 'Tampilkan Semua Destinasi (32)' ?></button>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Open-source attribution: Location photos via Wikimedia Commons (CC BY-SA / Public Domain, visually enhanced for clarity), map coordinates via OpenStreetMap (ODbL), and destination references via public tourism & UNESCO directories. '
        : 'Keterangan sumber terbuka: Foto lokasi bersumber dari Wikimedia Commons (lisensi CC BY-SA / Domain Publik dengan peningkatan kejernihan gambar), peta & koordinat dari OpenStreetMap (ODbL), serta referensi wilayah dari data terbuka pariwisata & UNESCO. ' ?>
      <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Attribution details' : 'Detail atribusi' ?></a>
    </p>
  </section>

  <section class="section reveal" id="kulinerOlehOleh">
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Local Specialties · Official Partner Ready' : 'Oleh-Oleh & Kuliner Khas Daerah · Partner Resmi' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Traditional Food & Souvenirs Across Indonesia' : 'Rekomendasi Oleh-Oleh & Makanan Tradisional Nusantara' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Authentic regional treats curated from open cultural sources—available via transparent official affiliate partners without misleading claims.' : 'Buah tangan dan kuliner tradisional khas tiap daerah yang praktis dibawa pulang atau dipesan melalui tautan afiliasi partner resmi yang transparan.' ?></p>
      </div>
    </div>
    <div class="grid-4">
      <?php foreach ($souvenirList as $sv):
        $matchedAff = match_souvenir_affiliate($sv, $affiliateOffers);
      ?>
      <article class="guide-card dest-card">
        <div class="dest-media">
          <img src="/assets/dest/<?= e($sv['photo']) ?>.webp" alt="<?= e($sv['name'] . ' — ' . $sv['province']) ?>" loading="lazy" width="768" height="432">
          <span class="dest-credit">Wikimedia Commons · CC</span>
          <?php if (!empty($sv['is_near_selected'])): ?>
            <span class="dest-near-badge"><?= $lang === 'en' ? 'Local Match' : 'Khas Lokasi Ini' ?></span>
          <?php endif; ?>
        </div>
        <span class="guide-meta"><?= e($lang === 'en' ? $sv['tag_en'] : $sv['tag_id']) ?></span>
        <h3><?= e($sv['name']) ?></h3>
        <div style="font-size:.78rem;font-weight:600;color:var(--accent);margin-bottom:6px;"><?= e($sv['city']) ?> · <?= e($sv['province']) ?></div>
        <p><?= e($lang === 'en' ? $sv['desc_en'] : $sv['desc_id']) ?></p>
        <div class="guide-foot" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
          <?php if ($matchedAff !== null): ?>
            <a class="btn btn-sm btn-primary" href="/partner/<?= (int)$matchedAff['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$matchedAff['partner_name']) ?>"><?= $lang === 'en' ? 'Official Partner' : 'Cek Partner Resmi' ?> ↗</a>
          <?php else: ?>
            <a class="btn btn-sm" href="/lokasi/<?= e($sv['city_slug']) ?>"><?= $lang === 'en' ? 'Explore ' . $sv['city'] : 'Jelajahi ' . $sv['city'] ?></a>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Open-source & affiliate notice: Regional culinary photos are sourced from Wikimedia Commons (CC BY-SA / Public Domain, visually enhanced for clarity). Official partner links are clearly labeled and may earn a commission at no extra cost to you. '
        : 'Keterangan sumber terbuka & afiliasi: Foto kuliner daerah bersumber dari Wikimedia Commons (CC BY-SA / Domain Publik dengan peningkatan kejernihan gambar). Tautan partner resmi ditandai transparan dan dapat memberikan komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
    </p>
  </section>

  <?php if (!empty($affiliateOffers)): ?>
  <section class="section reveal">
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Travel Partners · Affiliate Links' : 'Partner Perjalanan · Tautan Afiliasi' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Complete Your Indonesia Trip' : 'Lengkapi Perjalanan Anda' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Flights, trains, attractions, and travel essentials from our official partners.' : 'Tiket pesawat, kereta api, atraksi wisata, dan kebutuhan perjalanan dari partner resmi.' ?></p>
      </div>
    </div>
    <div class="grid-3">
      <?php foreach ($affiliateOffers as $ao): ?>
      <a class="guide-card" href="/partner/<?= (int)$ao['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$ao['partner_name']) ?>">
        <span class="guide-meta"><?= e((string)$ao['badge_text']) ?></span>
        <h3><?= e((string)$ao['title']) ?></h3>
        <p><?= e((string)$ao['subtitle']) ?></p>
        <div class="guide-foot" style="color:var(--accent);font-weight:700;"><?= e((string)$ao['cta_label']) ?> →</div>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="section reveal">
    <div class="section-head">
      <div>
        <h2 class="section-title"><?= $lang === 'en' ? 'Indonesia Travel & Stay Regional Guide' : 'Panduan Kawasan & Destinasi Indonesia' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Practical airport access, local transport, and realistic stay budgets across key Indonesian regions.' : 'Ringkasan akses bandara/kereta, musim kunjungan, dan kisaran tarif hunian nyata di berbagai wilayah Nusantara.' ?></p>
      </div>
    </div>
    <div class="grid-3">
      <?php foreach ($regionalGuides as $g): ?>
      <a class="guide-card" href="<?= e($g['href']) ?>">
        <span class="guide-meta"><?= e($g['tag']) ?></span>
        <h3><?= e($g['title']) ?></h3>
        <p><?= e($g['desc']) ?></p>
        <div class="guide-foot"><?= e($g['foot']) ?></div>
      </a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section reveal">
    <div class="grid-3">
      <div class="trust-card">
        <div class="trust-icon">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <h3 style="margin:0 0 6px;font-size:1rem;"><?= e(t('trust_1_title')) ?></h3>
        <p style="margin:0;font-size:.86rem;color:var(--muted);"><?= e(t('trust_1_desc')) ?></p>
      </div>
      <div class="trust-card">
        <div class="trust-icon">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
        </div>
        <h3 style="margin:0 0 6px;font-size:1rem;"><?= e(t('trust_2_title')) ?></h3>
        <p style="margin:0;font-size:.86rem;color:var(--muted);"><?= e(t('trust_2_desc')) ?></p>
      </div>
      <div class="trust-card">
        <div class="trust-icon">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3h5v5"/><path d="M8 21H3v-5"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/></svg>
        </div>
        <h3 style="margin:0 0 6px;font-size:1rem;"><?= e(t('trust_3_title')) ?></h3>
        <p style="margin:0;font-size:.86rem;color:var(--muted);"><?= e(t('trust_3_desc')) ?></p>
      </div>
    </div>
  </section>

  <section class="section reveal">
    <div class="panel">
      <h2 class="section-title" style="font-size:1.25rem;margin-bottom:10px;"><?= e(t('faq_title')) ?></h2>
      <?php foreach ($homeFaqs as $idx => $fq): ?>
      <details class="faq-item" <?= $idx === 0 ? 'open' : '' ?>>
        <summary><?= e($fq['q']) ?></summary>
        <p><?= e($fq['a']) ?></p>
      </details>
      <?php endforeach; ?>
    </div>
  </section>
</main>

<div id="compareBar" class="compare-bar hidden">
  <span><strong id="compareBarCount">0</strong> <?= e(t('compare_selected')) ?></span>
  <button type="button" id="openCompareModal" class="btn btn-primary btn-sm"><?= e(t('compare_btn')) ?></button>
  <button type="button" id="clearCompareBtn" class="btn btn-sm">Reset</button>
</div>

<div id="compareModal" class="modal-backdrop hidden">
  <div class="modal-card">
    <div class="section-head">
      <h2 class="section-title"><?= e(t('compare_title')) ?></h2>
      <button type="button" id="closeCompareModal" class="btn btn-sm"><?= e(t('close')) ?> ×</button>
    </div>
    <div id="compareModalBody"></div>
  </div>
</div>

<footer class="footer">
  <div class="container" style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
    <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode(($lang === 'en' ? 'Discover curated stays, homestays, and apartments across Indonesia — ' : 'Temukan kos, homestay, apartemen, dan penginapan pilihan di Indonesia — ') . $base . '/') ?>" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?></a>
    <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
    <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= rawurlencode('VIST — Kunjungi Indonesiaku: Direktori Penginapan & Homestay Pilihan') ?>&amp;url=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">X</a>
    <button type="button" class="social-pill" data-copy-link="<?= e($base . '/') ?>"><?= $lang === 'en' ? 'Copy Link' : 'Salin Tautan' ?></button>
    <?php foreach (['social_instagram' => 'Instagram', 'social_tiktok' => 'TikTok', 'social_facebook' => ($lang === 'en' ? 'Facebook Page' : 'Halaman FB'), 'social_youtube' => 'YouTube'] as $sk => $sl):
      $surl = trim((string)($cfg[$sk] ?? ''));
      if ($surl !== '' && str_starts_with($surl, 'https://')): ?>
        <a class="social-pill" href="<?= e($surl) ?>" target="_blank" rel="noopener noreferrer"><?= e($sl) ?></a>
    <?php endif; endforeach; ?>
  </div>
  <div class="container footer-grid">
    <div>
      <strong>VIST — <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></strong> · vist.my.id
    </div>
    <div>
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat & Ketentuan' ?></a> · <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a> · <a href="/disclaimer">Disclaimer</a> · <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a> · <a href="/sitemap.xml">Sitemap</a>
    </div>
  </div>
</footer>

<script id="vistSuggestData" type="application/json"><?= json_encode(build_autocomplete_items($locations, $lang), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<div id="partnerConsentModal" class="consent-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="partnerConsentTitle">
  <div class="consent-card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Partner Link Disclosure' : 'Pemberitahuan Tautan Partner' ?></span>
        <h2 id="partnerConsentTitle" style="font-size:1.12rem;margin:0;"><?= $lang === 'en' ? 'Confirm External Partner Redirect' : 'Persetujuan Menuju Situs Partner' ?></h2>
      </div>
      <button type="button" id="partnerConsentClose" class="btn btn-sm" aria-label="Tutup">×</button>
    </div>
    <p id="partnerConsentTarget" style="font-size:.86rem;color:var(--muted);margin:10px 0 8px;"></p>
    <div class="consent-box">
      <?php if ($lang === 'en'): ?>
      <p><strong>1. Platform Role (Affiliate Disclosure):</strong> VIST operates solely as an information directory and partner referral link provider. VIST may earn a referral commission at no extra cost to you.</p>
      <p><strong>2. Third-Party Transactions:</strong> All bookings, payments, cancellations, refunds, and customer services are conducted directly on the third-party partner platform under their own terms and privacy policy.</p>
      <p><strong>3. Limitation of Liability:</strong> VIST does not process payments or store transaction data and is not liable for service disruptions, pricing changes, or transaction disputes on third-party platforms, except where caused by VIST's willful misconduct or gross negligence, without limiting your statutory rights against the third-party service provider.</p>
      <?php else: ?>
      <p><strong>1. Peran Platform (Transparansi Afiliasi):</strong> VIST bertindak semata-mata sebagai direktori informasi dan penyedia tautan rujukan partner (<em>affiliate link</em>) yang dapat menghasilkan komisi rujukan tanpa biaya tambahan bagi Anda.</p>
      <p><strong>2. Transaksi di Pihak Ketiga:</strong> Seluruh proses pemesanan, pembayaran, perubahan jadwal, pengembalian dana, dan layanan purnajual berlangsung langsung pada situs mitra pihak ketiga sesuai syarat, ketentuan, serta kebijakan privasi mitra tersebut.</p>
      <p><strong>3. Batasan Tanggung Jawab (UU ITE, PP 71/2019, UUPK &amp; UU PDP):</strong> VIST tidak memproses pembayaran maupun menyimpan data transaksi Anda, dan dibebaskan dari tanggung jawab atas ketersediaan, perubahan harga, gangguan teknis, atau sengketa transaksi yang timbul di platform pihak ketiga—sepanjang bukan akibat kesengajaan atau kelalaian berat VIST, serta tanpa mengurangi hak hukum Anda terhadap penyedia layanan pihak ketiga.</p>
      <?php endif; ?>
      <p style="margin-bottom:0;font-size:.78rem;"><a href="/disclaimer" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Read Full Disclaimer' : 'Baca Disclaimer Lengkap' ?></a> · <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Privacy Policy' : 'Kebijakan Privasi' ?></a></p>
    </div>
    <label class="consent-check">
      <input type="checkbox" id="partnerConsentAgree">
      <span><?= $lang === 'en'
        ? 'I have read and understood the notice above, am clicking this partner link voluntarily and without coercion, and agree that any transaction is governed by the third-party partner\'s terms.'
        : 'Saya telah membaca dan memahami pemberitahuan di atas, mengklik tautan partner ini secara sadar dan sukarela tanpa paksaan dari pihak mana pun, serta menyetujui bahwa transaksi sepenuhnya tunduk pada ketentuan mitra pihak ketiga.' ?></span>
    </label>
    <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:14px;">
      <button type="button" id="partnerConsentCancel" class="btn btn-sm"><?= $lang === 'en' ? 'Cancel' : 'Batal' ?></button>
      <button type="button" id="partnerConsentProceed" class="btn btn-primary btn-sm" disabled><?= $lang === 'en' ? 'Continue to Partner ↗' : 'Lanjutkan ke Situs Partner ↗' ?></button>
    </div>
  </div>
</div>
<script src="/assets/app.js?v=32" defer></script>
</body>
</html>
