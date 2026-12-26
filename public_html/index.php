<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/destinations.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
boot_security();
track_page_visit('home');

$cfg = app_config();
$pdo = db();
$user = current_user();
$lang = current_lang();
$affiliateOffers = active_affiliate_offers($pdo, 24);
seed_nusantara_locations($pdo);
$nusantaraSpots = nusantara_destinations();

$q = sanitize_search_input((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? ''));
$cmsAnnouncements = cms_get_published($pdo, 'pengumuman', $cat, 3);
$cmsHeroes = cms_get_published($pdo, 'hero', $cat, 12);
$cmsBuiltinSlugs = [];
foreach ($nusantaraSpots as $sp) {
    $cmsBuiltinSlugs[(string)($sp['photo'] ?? '')] = true;
}
foreach (nusantara_souvenirs() as $sv) {
    $cmsBuiltinSlugs[(string)($sv['photo'] ?? '')] = true;
}
foreach (kos_apartemen_essentials() as $le) {
    $cmsBuiltinSlugs[(string)($le['photo'] ?? '')] = true;
}
$cmsAllCurated = array_merge(
    cms_get_published($pdo, 'destinasi', $cat, 16),
    cms_get_published($pdo, 'wastra', $cat, 12),
    cms_get_published($pdo, 'perlengkapan', $cat, 12)
);
$cmsCurated = array_values(array_filter(
    $cmsAllCurated,
    static fn(array $row): bool => !isset($cmsBuiltinSlugs[(string)($row['slug'] ?? '')])
));
$cmsDestOverrides = cms_override_map($pdo, 'destinasi');
$cmsWastraOverrides = cms_override_map($pdo, 'wastra');
$cmsLivingOverrides = cms_override_map($pdo, 'perlengkapan');
$nusantaraSpots = array_values(array_filter(array_map(static function (array $sp) use ($cmsDestOverrides): ?array {
    $sl = (string)($sp['photo'] ?? '');
    if ($sl !== '' && isset($cmsDestOverrides[$sl])) {
        $ov = $cmsDestOverrides[$sl];
        if (($ov['status'] ?? '') !== 'published') {
            return null;
        }
        if (!empty($ov['title'])) { $sp['name'] = (string)$ov['title']; }
        if (!empty($ov['subtitle'])) { $sp['desc_id'] = (string)$ov['subtitle']; }
        if (!empty($ov['badge_text'])) { $sp['badge_id'] = (string)$ov['badge_text']; }
        if (!empty($ov['image_path'])) { $sp['cms_image'] = (string)$ov['image_path']; }
    }
    return $sp;
}, $nusantaraSpots)));
$citySlug = sanitize_url_slug((string)($_GET['city_slug'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'terbaru'));
$maxPrice = (int)($_GET['max_price'] ?? 0);

$allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan'];
if (!in_array($cat, $allowedCats, true)) {
    $cat = '';
}
$isAllTab = ($cat === '');
$isLivingTab = in_array($cat, ['kos', 'apartemen'], true);
$isTravelTab = in_array($cat, ['homestay', 'penginapan'], true);
$recPack = contextual_recommendation_pack($cat, $citySlug, $lang);
$storyItems = array_slice($recPack['items'], 0, 10);
$dailyPickIdx = !empty($recPack['items']) ? (abs(crc32(date('Y-m-d') . '|' . $cat)) % count($recPack['items'])) : -1;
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
        'desc' => 'Fly into Ngurah Rai (DPS) or Komodo Airport (LBJ). Dry season runs April–October with calm seas for island hopping. Private homestays and boutique villas range from Rp 350,000–Rp 1,800,000/night.',
        'foot' => 'Best for: Remote work, surf & island trips',
        'href' => '/lokasi/badung',
    ],
    [
        'tag' => 'Greater Jakarta & Banten',
        'title' => 'BSD City, Airport Soetta & SCBD',
        'desc' => 'Direct access via Soekarno-Hatta Airport (CGK), Airport Rail Link, and MRT Jakarta. Ideal for business travelers and commuters looking for monthly boarding rooms (Rp 1.2M–Rp 3.5M/month) or transit studios.',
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
    ['q' => 'How can property owners list their stay on VIST?', 'a' => 'Create a free host account, enter your city, nearest landmark, and amenities, and upload photos directly from your phone — automatically optimized for fast loading.'],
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
<body class="has-bottom-nav">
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
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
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
  <?php if (!empty($cmsAnnouncements)): ?>
    <section class="cms-announce-bar" aria-label="Pengumuman Situs">
      <?php foreach ($cmsAnnouncements as $ca): ?>
        <div class="cms-announce-item">
          <?php if (!empty($ca['badge_text'])): ?><span class="pill pill-ok"><?= e((string)$ca['badge_text']) ?></span><?php endif; ?>
          <strong><?= e((string)$ca['title']) ?></strong>
          <?php if (!empty($ca['subtitle'])): ?><span><?= e((string)$ca['subtitle']) ?></span><?php endif; ?>
          <?php if (!empty($ca['cta_url']) && !empty($ca['cta_label'])): ?>
            <a class="btn btn-sm" href="<?= e((string)$ca['cta_url']) ?>"><?= e((string)$ca['cta_label']) ?></a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
  <section class="hero-wrap">
    <div id="heroCarousel" class="hero-carousel" aria-roledescription="carousel">
      <?php if (!empty($cmsHeroes) && $lang !== 'en'): ?>
        <?php $cmsSlideIdx = min($initialSlide, max(0, count($cmsHeroes) - 1)); ?>
        <?php foreach ($cmsHeroes as $chi => $ch): ?>
          <?php $chImg = !empty($ch['image_path']) ? (string)$ch['image_path'] : '/assets/hero-beach.webp'; ?>
          <div class="hero-slide<?= $chi === $cmsSlideIdx ? ' active' : '' ?>">
            <img src="<?= $chi === $cmsSlideIdx ? e($chImg) : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="<?= e($chImg) ?>" alt="<?= e((string)($ch['image_alt'] ?: $ch['title'])) ?>"<?= $chi === $cmsSlideIdx ? ' fetchpriority="high"' : '' ?> decoding="async">
            <div class="hero-badges">
              <?php if ($chi === 0): ?>
                <span class="glass-pill">VIST · <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
              <?php endif; ?>
              <?php if (!empty($ch['badge_text'])): ?>
                <span class="glass-pill"><?= e((string)$ch['badge_text']) ?></span>
              <?php endif; ?>
            </div>
            <?php if ($chi === 0): ?>
              <?php if ($activeCityName !== ''): ?>
                <h1><?= $lang === 'en' ? 'Curated stays in ' . e($activeCityName) . '.' : 'Hunian pilihan di ' . e($activeCityName) . '.' ?></h1>
              <?php elseif ($cat !== ''): ?>
                <h1><?= e(seo_category_label($cat)) ?> <?= $lang === 'en' ? 'across Indonesia.' : 'pilihan di seluruh Indonesia.' ?></h1>
              <?php else: ?>
                <h1><?= e((string)$ch['title']) ?></h1>
              <?php endif; ?>
            <?php else: ?>
              <h2><?= e((string)$ch['title']) ?></h2>
            <?php endif; ?>
            <?php if (!empty($ch['subtitle'])): ?><p><?= e((string)$ch['subtitle']) ?></p><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="carousel-dots" id="heroDots">
          <?php foreach ($cmsHeroes as $chi => $ch): ?>
            <button type="button" class="carousel-dot<?= $chi === $cmsSlideIdx ? ' active' : '' ?>" data-slide-to="<?= $chi ?>" aria-label="Slide <?= $chi + 1 ?>"></button>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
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
            <?php endif; ?>
      <div class="carousel-controls"><span class="hero-counter" id="heroCounter" aria-live="off">01</span>
        <button type="button" class="carousel-btn" id="heroPrev" aria-label="Sebelumnya">‹</button>
        <button type="button" class="carousel-btn" id="heroNext" aria-label="Berikutnya">›</button>
      </div>
    </div>

    <form class="search-panel" method="get" action="/">
      <div class="search-tabs" role="navigation" aria-label="Kategori hunian">
        <a class="search-tab <?= $isAllTab ? 'active' : '' ?>" href="<?= $citySlug !== '' ? '/lokasi/' . e($citySlug) : '/' ?>"><?= e(t('btn_all')) ?></a>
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
    <nav id="quickJumpDock" class="quick-jump-dock" aria-label="<?= $lang === 'en' ? 'Quick section navigation' : 'Navigasi cepat bagian halaman' ?>">
      <a class="qj-pill active" href="#katalogHunian" data-qj-target="katalogHunian"><?= $lang === 'en' ? 'Listings' : 'Katalog Hunian' ?></a>
      <a class="qj-pill" href="#destinasiNusantara" data-qj-target="destinasiNusantara"><?= $isLivingTab ? ($lang === 'en' ? 'Top Areas' : 'Kawasan Pilihan') : ($lang === 'en' ? 'Destinations' : 'Destinasi') ?></a>
      <?php if ($isLivingTab || $isAllTab): ?>
      <a class="qj-pill" href="#keperluanHunian" data-qj-target="keperluanHunian"><?= $lang === 'en' ? 'Room Essentials' : 'Perlengkapan Kamar' ?></a>
      <?php endif; ?>
      <?php if ($isTravelTab || $isAllTab): ?>
      <a class="qj-pill" href="#kulinerOlehOleh" data-qj-target="kulinerOlehOleh"><?= $lang === 'en' ? 'Specialties & Crafts' : 'Oleh-Oleh & Wastra' ?></a>
      <?php endif; ?>
      <a class="qj-pill" href="#panduanKawasan" data-qj-target="panduanKawasan"><?= $lang === 'en' ? 'Area Guide' : 'Panduan Kawasan' ?></a>
      <a class="qj-pill" href="#faqVist" data-qj-target="faqVist">FAQ</a>
    </nav>
    <div id="storyRail" class="story-rail" aria-label="<?= $lang === 'en' ? 'Daily highlights' : 'Sorotan hari ini' ?>">
      <?php foreach ($storyItems as $sIdx => $st):
        $stPhoto = '/assets/dest/' . (string)($st['photo'] ?? $st['city_slug']) . '.webp';
        $stHref = '/?cat=' . rawurlencode((string)$recPack['target_cat']) . '&city_slug=' . rawurlencode((string)$st['city_slug']);
        $stMap = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$st['lat']) . '&mlon=' . rawurlencode((string)$st['lon']) . '#map=15/' . rawurlencode((string)$st['lat']) . '/' . rawurlencode((string)$st['lon']);
        $stKey = ($cat !== '' ? $cat : 'all') . ':' . (string)$st['city_slug'] . ':' . $sIdx;
        $stShort = mb_strlen((string)$st['city']) > 12 ? mb_substr((string)$st['city'], 0, 11) . '…' : (string)$st['city'];
      ?>
      <button type="button" class="story-item"
        data-story-idx="<?= $sIdx ?>"
        data-story-key="<?= e($stKey) ?>"
        data-story-img="<?= e($stPhoto) ?>"
        data-story-title="<?= e((string)$st['name']) ?>"
        data-story-sub="<?= e((string)$st['province'] . ' · ' . (string)$st['landmark']) ?>"
        data-story-desc="<?= e($lang === 'en' ? (string)$st['desc_en'] : (string)$st['desc_id']) ?>"
        data-story-badge="<?= e($lang === 'en' ? (string)$st['badge_en'] : (string)$st['badge_id']) ?>"
        data-story-href="<?= e($stHref) ?>"
        data-story-cta="<?= e((string)$recPack['cta']) ?>"
        data-story-map="<?= e($stMap) ?>">
        <span class="story-ring">
          <img src="<?= e($stPhoto) ?>" alt="<?= e((string)$st['name']) ?>" width="64" height="64" loading="lazy" decoding="async">
          <?php if ($sIdx === ($dailyPickIdx % max(1, count($storyItems)))): ?>
            <span class="story-live-dot" aria-hidden="true">✦</span>
          <?php endif; ?>
        </span>
        <span class="story-lbl"><?= e($stShort) ?></span>
      </button>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($isAllTab): ?>
  <section class="section reveal" id="bentoShowcase">
    <div class="bento-showcase">
      <a class="visual-tile" href="/kategori/homestay">
        <img src="/assets/card-homestay.webp" alt="Homestay dan Vila Tropis Indonesia" width="640" height="360" loading="lazy" decoding="async">
        <span class="glass-pill" style="width:fit-content;"><?= e(seo_category_label('homestay')) ?> &amp; <?= e(seo_category_label('penginapan')) ?></span>
        <h3 style="font-size:1.2rem;margin:8px 0 4px;"><?= $lang === 'en' ? 'Tropical Homestays & Nature Escapes' : 'Homestay Tropis & Penginapan Wisata' ?></h3>
        <p><?= $lang === 'en' ? 'Warm local stays near beaches, highlands, and cultural heritage towns.' : 'Pilihan penginapan hangat dekat pantai, pegunungan, dan kawasan wisata favorit Nusantara.' ?></p>
      </a>
      <a class="visual-tile" href="/kategori/kos">
        <img src="/assets/card-kos.webp" alt="<?= $lang === 'en' ? 'Exclusive Boarding Rooms and City Apartments' : 'Kos Eksklusif dan Apartemen Kota' ?>" width="640" height="360" loading="lazy" decoding="async">
        <span class="glass-pill" style="width:fit-content;"><?= e(seo_category_label('kos')) ?> &amp; <?= e(seo_category_label('apartemen')) ?></span>
        <h3 style="font-size:1.2rem;margin:8px 0 4px;"><?= $lang === 'en' ? 'Urban Boarding Rooms & City Studios' : 'Kos Eksklusif & Apartemen Strategis' ?></h3>
        <p><?= $lang === 'en' ? 'Monthly and daily rooms close to airports, train hubs, offices, and campuses.' : 'Hunian bulanan maupun harian dekat bandara, stasiun KRL/MRT, perkantoran, dan kampus.' ?></p>
      </a>
    </div>
  </section>
  <?php endif; ?>

  <section id="recShelf" class="rec-shelf hidden">
    <div class="section-head">
      <div>
        <h2 class="section-title"><?= e(t('rec_title')) ?></h2>
        <p class="section-sub"><?= e(t('rec_sub')) ?></p>
      </div>
    </div>
    <div id="recGrid" class="grid-3"></div>
  </section>

  <section id="recentShelf" class="rec-shelf hidden" aria-label="<?= $lang === 'en' ? 'Recently viewed stays' : 'Terakhir Anda lihat' ?>">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Recently Viewed' : 'Terakhir Anda Lihat' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Continue exploring stays you opened earlier.' : 'Lanjutkan melihat hunian yang baru saja Anda buka.' ?></p>
      </div>
      <button type="button" id="clearRecentBtn" class="btn btn-sm"><?= $lang === 'en' ? 'Clear' : 'Bersihkan' ?></button>
    </div>
    <div id="recentStrip" class="recent-strip"></div>
  </section>

  <?php if (!empty($cmsCurated)): ?>
    <section class="section reveal" id="cmsCuratedSection" aria-labelledby="cmsCuratedHeading">
      <div class="section-head">
        <div>
          <h2 id="cmsCuratedHeading" class="section-title"><?= $lang === 'en' ? 'Curated Highlights' : 'Sorotan Pilihan VIST' ?></h2>
          <p class="section-sub"><?= $lang === 'en' ? 'Latest recommendations curated directly by the VIST editorial team.' : 'Rekomendasi terbaru yang dikurasi langsung oleh tim VIST.' ?></p>
        </div>
      </div>
      <div class="cms-card-grid">
        <?php foreach ($cmsCurated as $cc): ?>
          <article class="card cms-card">
            <?php if (!empty($cc['image_path'])): ?>
              <div class="cms-card-media">
                <img src="<?= e((string)$cc['image_path']) ?>" alt="<?= e((string)($cc['image_alt'] ?: $cc['title'])) ?>" loading="lazy" decoding="async">
              </div>
            <?php endif; ?>
            <div class="cms-card-body">
              <?php if (!empty($cc['badge_text'])): ?><span class="fac-tag"><?= e((string)$cc['badge_text']) ?></span><?php endif; ?>
              <h3><?= e((string)$cc['title']) ?></h3>
              <?php if (!empty($cc['subtitle'])): ?><p><?= e((string)$cc['subtitle']) ?></p><?php endif; ?>
              <?php if (!empty($cc['cta_url']) && !empty($cc['cta_label'])): ?>
                <a class="btn btn-sm" href="<?= e((string)$cc['cta_url']) ?>"><?= e((string)$cc['cta_label']) ?></a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <div class="ed-marquee" aria-label="<?= $lang === 'en' ? 'Featured Indonesian Destinations' : 'Destinasi Unggulan Nusantara' ?>">
    <div class="ed-marquee-vel" id="edMarqueeVel"><div class="ed-marquee-track">
      <span>UBUD</span><i>·</i><span>RAJA AMPAT</span><i>·</i><span>BROMO</span><i>·</i><span>LABUAN BAJO</span><i>·</i><span>SUMBA</span><i>·</i><span>YOGYAKARTA</span><i>·</i><span>DANAU TOBA</span><i>·</i><span>DIENG</span><i>·</i><span>LOMBOK</span><i>·</i><span>TANA TORAJA</span><i>·</i><span>BELITUNG</span><i>·</i><span>WAKATOBI</span><i>·</i>
      <span aria-hidden="true">UBUD</span><i aria-hidden="true">·</i><span aria-hidden="true">RAJA AMPAT</span><i aria-hidden="true">·</i><span aria-hidden="true">BROMO</span><i aria-hidden="true">·</i><span aria-hidden="true">LABUAN BAJO</span><i aria-hidden="true">·</i><span aria-hidden="true">SUMBA</span><i aria-hidden="true">·</i><span aria-hidden="true">YOGYAKARTA</span><i aria-hidden="true">·</i><span aria-hidden="true">DANAU TOBA</span><i aria-hidden="true">·</i><span aria-hidden="true">DIENG</span><i aria-hidden="true">·</i><span aria-hidden="true">LOMBOK</span><i aria-hidden="true">·</i><span aria-hidden="true">TANA TORAJA</span><i aria-hidden="true">·</i><span aria-hidden="true">BELITUNG</span><i aria-hidden="true">·</i><span aria-hidden="true">WAKATOBI</span><i aria-hidden="true">·</i>
    </div></div>
  </div>

  <section class="section reveal arch-section" id="archipelagoMapSection" aria-label="<?= $lang === 'en' ? 'Interactive Indonesian Archipelago Explorer' : 'Peta Eksplorasi Interaktif Nusantara' ?>">
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">01</span>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Interactive Atlas · 7 Archipelago Regions' : 'Atlas Interaktif · 7 Kawasan Nusantara' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Explore Indonesia Across the Archipelago' : 'Jelajahi Nusantara dari Ujung ke Ujung' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Select any beacon on the map to discover curated stays, regional character, and direct local hosts.' : 'Ketuk titik destinasi di peta untuk melihat karakter kawasan, inspirasi hunian, dan akses langsung ke pemilik lokal.' ?></p>
      </div>
    </div>
    <div class="arch-grid">
      <div class="arch-map-stage">
        <svg class="arch-svg" viewBox="0 0 800 320" role="img" aria-label="<?= $lang === 'en' ? 'Interactive map of Indonesia showing seven signature regions' : 'Peta interaktif Indonesia menampilkan tujuh kawasan utama' ?>">
          <defs>
            <linearGradient id="archLand" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#0F766E" stop-opacity="0.22"/>
              <stop offset="100%" stop-color="#0369A1" stop-opacity="0.32"/>
            </linearGradient>
          </defs>
          <g class="arch-gridlines" pointer-events="none" stroke="currentColor" stroke-opacity="0.07" stroke-width="1">
            <line x1="0" y1="80" x2="800" y2="80"/><line x1="0" y1="160" x2="800" y2="160"/><line x1="0" y1="240" x2="800" y2="240"/>
            <line x1="160" y1="0" x2="160" y2="320"/><line x1="320" y1="0" x2="320" y2="320"/><line x1="480" y1="0" x2="480" y2="320"/><line x1="640" y1="0" x2="640" y2="320"/>
          </g>
          <g class="arch-islands" pointer-events="none" fill="url(#archLand)" stroke="#0F766E" stroke-opacity="0.45" stroke-width="1.4" stroke-linejoin="round">
            <path d="M52 54 L92 66 L142 126 L186 186 L168 206 L116 154 L66 96 Z"/>
            <path d="M196 218 L286 226 L354 236 L360 250 L282 246 L194 234 Z"/>
            <path d="M294 94 L378 86 L414 134 L390 184 L322 184 L288 144 Z"/>
            <path d="M448 112 L494 108 L478 146 L502 178 L474 202 L452 172 L438 144 Z"/>
            <path d="M372 244 L402 246 L402 256 L372 254 Z M414 246 L456 248 L456 258 L414 256 Z M468 248 L528 246 L526 260 L468 260 Z"/>
            <path d="M542 132 L574 142 L566 178 L536 168 Z M576 190 L612 194 L608 210 L574 206 Z"/>
            <path d="M626 150 L682 146 L748 176 L768 228 L724 238 L666 206 L628 184 Z"/>
          </g>
          <g class="arch-routes" pointer-events="none" fill="none" stroke="#0F766E" stroke-opacity="0.34" stroke-width="1.3" stroke-dasharray="4 5" stroke-linecap="round">
            <path d="M108 112 Q162 178 222 226"/>
            <path d="M222 226 Q260 238 296 242"/>
            <path d="M296 242 Q342 252 388 250"/>
            <path d="M388 250 Q442 260 494 254"/>
            <path d="M388 250 Q442 204 468 164"/>
            <path d="M468 164 Q560 144 652 168"/>
            <path d="M494 254 Q584 226 652 168"/>
          </g>
          <g class="arch-pins">
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="sumatra" transform="translate(108,112)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="19" y="4">Sumatra</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="jakarta" transform="translate(222,226)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="-8" y="-12">Jakarta</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="jogja" transform="translate(296,242)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="-18" y="22">Yogyakarta</text>
            </g>
            <g class="arch-pin is-active" tabindex="0" role="button" aria-pressed="true" data-arch-id="bali" transform="translate(388,250)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="16"/><circle class="arch-dot" r="6"/>
              <text x="0" y="29">Bali</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="komodo" transform="translate(494,254)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="8" y="22">Labuan Bajo</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="sulawesi" transform="translate(468,164)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="19" y="4">Sulawesi</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" data-arch-id="papua" transform="translate(652,168)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="19" y="4">Raja Ampat</text>
            </g>
          </g>
        </svg>
        <div class="arch-pills" role="tablist" aria-label="<?= $lang === 'en' ? 'Select Indonesian region' : 'Pilih kawasan Indonesia' ?>">
          <button type="button" class="arch-chip" data-arch-id="sumatra">Sumatra</button>
          <button type="button" class="arch-chip" data-arch-id="jakarta">Jakarta</button>
          <button type="button" class="arch-chip" data-arch-id="jogja">Yogyakarta</button>
          <button type="button" class="arch-chip is-active" data-arch-id="bali">Bali</button>
          <button type="button" class="arch-chip" data-arch-id="komodo">Labuan Bajo</button>
          <button type="button" class="arch-chip" data-arch-id="sulawesi">Sulawesi</button>
          <button type="button" class="arch-chip" data-arch-id="papua">Raja Ampat</button>
        </div>
      </div>
      <aside class="arch-dossier" id="archDossier" aria-live="polite">
        <div class="arch-dossier-top">
          <span class="arch-coord" id="archCoord">08°24'S · 115°11'E</span>
          <span class="arch-tag" id="archTag"><?= $lang === 'en' ? 'Island of Stays' : 'Pulau Penginapan' ?></span>
        </div>
        <h3 class="arch-title" id="archTitle"><?= $lang === 'en' ? 'Bali — Ubud Terraces & Coastal Villas' : 'Bali — Vila Tropis Ubud & Pesisir Selatan' ?></h3>
        <p class="arch-desc" id="archDesc"><?= $lang === 'en' ? 'Sunlit homestays, quiet rice-field retreats in Ubud, and ocean-breeze villas across Canggu and Uluwatu—connect directly with local hosts at 0% commission.' : 'Homestay asri di tepi sawah Ubud hingga vila pesisir Canggu dan Uluwatu—hubungi langsung pemilik lokal tanpa potongan komisi.' ?></p>
        <div class="arch-meta-row">
          <div><small><?= $lang === 'en' ? 'Best For' : 'Cocok Untuk' ?></small><strong id="archBest"><?= $lang === 'en' ? 'Villas, Homestays & Remote Work' : 'Vila, Homestay & Workation' ?></strong></div>
          <div><small><?= $lang === 'en' ? 'Typical Range' : 'Kisaran Tarif' ?></small><strong id="archRate"><?= $lang === 'en' ? 'Rp 350K – Rp 1.8M / night' : 'Rp350 rb – Rp1,8 jt / malam' ?></strong></div>
        </div>
        <a class="btn btn-primary" id="archCta" href="/lokasi/bali"><?= $lang === 'en' ? 'Explore Bali Stays →' : 'Jelajahi Hunian Bali →' ?></a>
      </aside>
    </div>
  </section>

  <?php $hasActiveFilter = ($q !== '' || $cat !== '' || $citySlug !== '' || $maxPrice > 0); ?>
  <section class="section reveal" id="katalogHunian">
    <?php if (!empty($properties) || $hasActiveFilter): ?>
    <div class="section-head">
      <div>
        <h2 class="section-title"><?= e(t('catalog_title')) ?></h2>
        <p class="section-sub"><?= count($properties) ?> <?= e(t('catalog_available')) ?><?= $activeCityName !== '' ? ' · ' . e($activeCityName) : '' ?>.</p>
      </div>
      <?php if ($hasActiveFilter): ?>
        <a class="btn btn-sm" href="/"><?= e(t('reset_filter')) ?></a>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($properties)): ?>
      <div class="editorial-host-cta">
        <div class="editorial-host-copy">
          <span class="guide-meta"><?= $lang === 'en' ? 'Direct Host Network · 0% Commission' : 'Jaringan Pemilik Langsung · 0% Komisi' ?></span>
          <h3><?= $lang === 'en' ? 'Be Among the First Curated Hosts in This Area' : 'Jadilah Pemilik Hunian Pilihan Pertama di Kawasan Ini' ?></h3>
          <p><?= $lang === 'en' ? 'Publish your boarding room, homestay, apartment, or villa in under 3 minutes. Guests contact your WhatsApp directly with full rate transparency.' : 'Tayangkan kos, homestay, apartemen, atau vila Anda dalam hitungan menit. Calon penyewa langsung menghubungi WhatsApp Anda tanpa perantara dan tanpa potongan komisi.' ?></p>
        </div>
        <div class="editorial-host-actions">
          <a class="btn btn-primary" href="/daftar"><?= e(t('btn_first_post')) ?> →</a>
          <a class="btn" href="#destinasiNusantara"><?= $lang === 'en' ? 'Browse Curated Regions' : 'Lihat Kawasan Pilihan' ?></a>
        </div>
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
            <?php
              $propIsLiving = in_array((string)$p['category'], ['kos', 'apartemen'], true);
              $propPartnerOffer = match_destination_affiliate(['city' => (string)$p['city'], 'province' => (string)$p['province']], $affiliateOffers, $propIsLiving);
              $propPartnerLbl = $propIsLiving
                ? ($lang === 'en' ? 'Partner · Gear ↗' : 'Partner · Perlengkapan ↗')
                : ($lang === 'en' ? 'Partner · Tickets ↗' : 'Partner · Tiket ↗');
            ?>
            <div class="card-foot" style="flex-wrap:wrap;gap:8px;">
              <div class="price"><?= e(format_rupiah((int)$p['price_amount'])) ?> <small>/ <?= e($unitLabel) ?></small></div>
              <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                <a class="btn btn-sm" href="<?= e($propUrl) ?>"><?= e(t('btn_detail')) ?></a>
                <?php if ($propPartnerOffer !== null): ?>
                <a class="btn btn-sm" href="/partner/<?= (int)$propPartnerOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$propPartnerOffer['partner_name']) ?>" aria-label="<?= e((string)$propPartnerOffer['partner_name'] . ' — ' . ($lang === 'en' ? 'Sponsored partner link' : 'Tautan partner resmi')) ?>"><?= e($propPartnerLbl) ?></a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($affiliateOffers)): ?>
      <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
        <?= $lang === 'en'
          ? 'Direct host bookings carry 0% commission. Optional links labeled Partner are sponsored referral links that may earn a commission at no extra cost to you. '
          : 'Pemesanan langsung ke pemilik hunian 0% komisi. Tautan opsional berlabel Partner adalah tautan rujukan resmi yang dapat memberikan komisi tanpa biaya tambahan bagi Anda. ' ?>
        <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
      </p>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <?php
$destPartnerOffer = null;
$destPartnerLabel = $lang === 'en' ? 'Partner Tickets ↗' : 'Tiket & Promo Partner ↗';
if (!empty($affiliateOffers)) {
    if ($isLivingTab) {
        foreach ($affiliateOffers as $candAff) {
            $candCat = strtolower((string)($candAff['category'] ?? ''));
            if ($candCat === 'keperluan-hunian' || str_contains($candCat, 'hunian')) {
                $destPartnerOffer = $candAff;
                $destPartnerLabel = $cat === 'apartemen'
                    ? ($lang === 'en' ? 'Apartment Gear ↗' : 'Perlengkapan Apartemen ↗')
                    : ($lang === 'en' ? 'Boarding Gear ↗' : 'Perlengkapan Kos ↗');
                break;
            }
        }
    } else {
        foreach ($affiliateOffers as $candAff) {
            $candCat = strtolower((string)($candAff['category'] ?? ''));
            if (in_array($candCat, ['pesawat', 'kereta', 'hotel', 'atraksi', 'sewa-mobil', 'attractions', 'wisata', 'flight', 'train', 'transport'], true)) {
                $destPartnerOffer = $candAff;
                break;
            }
        }
    }
}
$destTotalCount = count($recPack['items']);
$destShowAllLabel = match ($cat) {
    'kos' => $lang === 'en' ? 'Show All Boarding Hubs (' . $destTotalCount . ')' : 'Tampilkan Semua Area Kos (' . $destTotalCount . ')',
    'apartemen' => $lang === 'en' ? 'Show All Apartment Areas (' . $destTotalCount . ')' : 'Tampilkan Semua Kawasan Apartemen (' . $destTotalCount . ')',
    'homestay' => $lang === 'en' ? 'Show All Tourism Villages (' . $destTotalCount . ')' : 'Tampilkan Semua Desa Wisata (' . $destTotalCount . ')',
    default => $lang === 'en' ? 'Show All Destinations (' . $destTotalCount . ')' : 'Tampilkan Semua Destinasi (' . $destTotalCount . ')',
};
?>
<section class="section reveal" id="destinasiNusantara">
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">02</span>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= e($recPack['pill']) ?></span>
        <h2 class="section-title"><?= e($recPack['title']) ?></h2>
        <p class="section-sub"><?= e($recPack['sub']) ?></p>
      </div>
      <button type="button" id="destShuffleBtn" class="btn btn-sm btn-surprise"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg><span><?= $isLivingTab ? ($lang === 'en' ? 'Random Area' : 'Acak Kawasan') : ($lang === 'en' ? 'Surprise Destination' : 'Acak Destinasi') ?></span></button>
    </div>

    <div class="chip-row" id="destRegionTabs" style="margin-bottom:18px;">
      <?php foreach ($recPack['tabs'] as $ti => $tb): ?>
        <button type="button" class="chip <?= $ti === 0 ? 'active' : '' ?>" data-region-filter="<?= e($tb['key']) ?>"><?= e($tb['label']) ?></button>
      <?php endforeach; ?>
    </div>

    <div class="grid-3" id="destGrid">
      <?php foreach ($recPack['items'] as $dIdx => $sp):
        $osmUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$sp['lat']) . '&mlon=' . rawurlencode((string)$sp['lon']) . '#map=15/' . rawurlencode((string)$sp['lat']) . '/' . rawurlencode((string)$sp['lon']);
        $stayHref = '/?cat=' . rawurlencode((string)$recPack['target_cat']) . '&city_slug=' . rawurlencode((string)$sp['city_slug']);
        $photoSlug = (string)($sp['photo'] ?? $sp['city_slug']);
        $spotSaveId = 'spot:' . ($cat !== '' ? $cat : 'all') . ':' . (string)$sp['city_slug'] . ':' . $dIdx;
        $destSlides = ['/assets/dest/' . $photoSlug . '.webp'];
        for ($sNo = 2; $sNo <= 6; $sNo++) {
            $candSlide = '/assets/dest/' . $photoSlug . '-' . $sNo . '.webp';
            if (is_file(__DIR__ . $candSlide)) {
                $destSlides[] = $candSlide;
            }
        }
        $hasMultiSlide = count($destSlides) > 1;
      ?>
      <article class="guide-card dest-card" data-region="<?= e($sp['region']) ?>">
        <div class="dest-media<?= $hasMultiSlide ? ' dest-slider' : '' ?>"<?= $hasMultiSlide ? ' data-dest-slider data-slide-count="' . count($destSlides) . '" role="region" aria-roledescription="carousel" aria-label="' . e($sp['name']) . '" tabindex="0"' : '' ?>>
          <?php if ($hasMultiSlide): ?>
          <div class="dest-track">
            <?php foreach ($destSlides as $slIdx => $slUrl): ?>
            <div class="dest-slide">
              <img src="<?= e($slUrl) ?>" alt="<?= e($sp['name'] . ' — ' . $sp['province'] . ' (' . ($slIdx + 1) . '/' . count($destSlides) . ')') ?>" loading="lazy" decoding="async" draggable="false" width="768" height="432">
            </div>
            <?php endforeach; ?>
          </div>
          <span class="dest-slide-count" aria-live="polite">1 / <?= count($destSlides) ?></span>
          <button type="button" class="dest-nav-btn prev" data-dest-prev aria-label="<?= $lang === 'en' ? 'Previous angle' : 'Sudut sebelumnya' ?>">‹</button>
          <button type="button" class="dest-nav-btn next" data-dest-next aria-label="<?= $lang === 'en' ? 'Next angle' : 'Sudut berikutnya' ?>">›</button>
          <div class="dest-dots" role="tablist" aria-label="<?= $lang === 'en' ? 'Photo angles' : 'Sudut foto' ?>">
            <?php foreach ($destSlides as $slIdx => $_): ?>
            <button type="button" role="tab" aria-selected="<?= $slIdx === 0 ? 'true' : 'false' ?>" class="dest-dot<?= $slIdx === 0 ? ' active' : '' ?>" data-dest-dot="<?= $slIdx ?>" aria-label="<?= ($slIdx + 1) ?> / <?= count($destSlides) ?>"></button>
            <?php endforeach; ?>
          </div>
          <?php else: ?>
          <img src="/assets/dest/<?= e($photoSlug) ?>.webp" alt="<?= e($sp['name'] . ' — ' . $sp['province']) ?>" loading="lazy" width="768" height="432">
          <?php endif; ?>
          <span class="dest-credit"><?= $lang === 'en' ? 'Open Photo Credit' : 'Foto Sumber Terbuka' ?></span>
          <?php if ($dIdx === $dailyPickIdx): ?>
            <span class="dest-near-badge"><?= $lang === 'en' ? 'Today’s Pick ✦' : 'Pilihan Hari Ini ✦' ?></span>
          <?php elseif (!empty($sp['is_near_selected'])): ?>
            <span class="dest-near-badge"><?= $lang === 'en' ? 'Near Selected Area' : 'Dekat Lokasi Pilihan' ?></span>
          <?php endif; ?>
          <button type="button" class="spot-save-btn" data-spot-save="<?= e($spotSaveId) ?>" data-spot-title="<?= e((string)$sp['name']) ?>" data-spot-city="<?= e((string)$sp['city']) ?>" data-spot-img="/assets/dest/<?= e($photoSlug) ?>.webp" data-spot-url="<?= e($stayHref) ?>" aria-label="<?= $lang === 'en' ? 'Save place' : 'Simpan tempat' ?>">♡</button>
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
            <?php $cardPartnerOffer = match_destination_affiliate($sp, $affiliateOffers, $isLivingTab) ?? $destPartnerOffer; ?>
            <?php if ($cardPartnerOffer): ?>
            <a class="btn btn-sm" href="/partner/<?= (int)$cardPartnerOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$cardPartnerOffer['partner_name']) ?>" aria-label="<?= e((string)$cardPartnerOffer['partner_name'] . ' — ' . $sp['name']) ?>"><?= e($destPartnerLabel) ?></a>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <div id="destMoreWrap" style="text-align:center;margin-top:18px;">
      <button type="button" id="destShowAllBtn" class="btn btn-sm"><?= e($destShowAllLabel) ?></button>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Location photos, maps, and encyclopedic descriptions use official commercial-safe open sources (Wikipedia & Wikivoyage CC BY-SA 4.0, Wikimedia Commons, OpenStreetMap). Partner links are clearly labeled and may earn a referral commission at no extra cost to you. '
        : 'Foto lokasi, peta, dan deskripsi destinasi menggunakan sumber terbuka komersil resmi (Wikipedia & Wikivoyage CC BY-SA 4.0, Wikimedia Commons, OpenStreetMap). Tautan partner resmi ditandai secara jelas dan dapat memberikan komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer#spesifikasi-terbuka" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'View open-source specifications' : 'Lihat tabel spesifikasi sumber terbuka' ?></a>
    </p>
  </section>


  <?php if ($isLivingTab || $isAllTab):
    $livingEssentials = kos_apartemen_essentials();
    $livingPill = match ($cat) {
        'kos' => $lang === 'en' ? 'Boarding Room Essentials · Official Partner' : 'Keperluan Pindah Kos · Partner Resmi',
        'apartemen' => $lang === 'en' ? 'Apartment Move-In Essentials · Official Partner' : 'Keperluan Pindah Apartemen · Partner Resmi',
        default => $lang === 'en' ? 'Move-In Essentials · Official Partner Ready' : 'Keperluan Pindah Kos & Apartemen · Partner Resmi',
    };
    $livingTitle = match ($cat) {
        'kos' => $lang === 'en' ? 'Boarding Room Essentials' : 'Perlengkapan Wajib Anak Kos',
        'apartemen' => $lang === 'en' ? 'Apartment Living Essentials' : 'Perlengkapan Wajib Penghuni Apartemen',
        default => $lang === 'en' ? 'Boarding Room & Apartment Essentials' : 'Perlengkapan Wajib Anak Kos & Apartemen',
    };
  ?>
  <section class="section reveal" id="keperluanHunian">
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= e($livingPill) ?></span>
        <h2 class="section-title"><?= e($livingTitle) ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Practical bedding, low-watt mini appliances, foldable desks, and daily room essentials available via official partner links.' : 'Kebutuhan harian praktis mulai dari sprei &amp; kasur lipat, rice cooker mini hemat listrik, meja laptop lipat, hingga pembersih kamar melalui partner resmi.' ?></p>
      </div>
    </div>
    <div class="grid-4">
      <?php foreach ($livingEssentials as $le):
        $matchedLiving = match_living_essential_affiliate($le, $affiliateOffers);
      ?>
      <article class="guide-card dest-card">
        <div class="dest-media">
          <img src="/assets/dest/<?= e($le['photo']) ?>.webp" alt="<?= e($lang === 'en' ? $le['name_en'] : $le['name_id']) ?>" loading="lazy" width="768" height="432">
          <span class="dest-credit"><?= $lang === 'en' ? 'Open Photo Credit' : 'Foto Sumber Terbuka' ?></span>
        </div>
        <span class="guide-meta"><?= e($lang === 'en' ? $le['tag_en'] : $le['tag_id']) ?></span>
        <h3><?= e($lang === 'en' ? $le['name_en'] : $le['name_id']) ?></h3>
        <p><?= e($lang === 'en' ? $le['desc_en'] : $le['desc_id']) ?></p>
        <div class="guide-foot" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:auto;">
          <?php if ($matchedLiving !== null): ?>
            <a class="btn btn-sm btn-primary" href="/partner/<?= (int)$matchedLiving['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$matchedLiving['partner_name']) ?>"><?= e((string)($matchedLiving['cta_label'] ?: ($lang === 'en' ? 'Shop on Partner' : 'Beli di Partner'))) ?> ↗</a>
          <?php else: ?>
            <a class="btn btn-sm" href="/?cat=<?= e($le['fallback_cat']) ?>"><?= $le['fallback_cat'] === 'kos' ? ($lang === 'en' ? 'Browse Boarding Rooms' : 'Lihat Daftar Kos') : ($lang === 'en' ? 'Browse Apartments' : 'Lihat Apartemen') ?></a>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Official partner links are clearly labeled and may earn a commission at no extra cost to you. '
        : 'Tautan partner resmi ditandai secara jelas dan dapat memberikan komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
    </p>
  </section>
  <?php endif; ?>

  <?php if ($isTravelTab || $isAllTab):
    $souvenirTotal = count($souvenirList);
    $kulinerCount = count(array_filter($souvenirList, static fn(array $x): bool => ($x['group'] ?? 'kuliner') === 'kuliner'));
    $wastraCount = count(array_filter($souvenirList, static fn(array $x): bool => ($x['group'] ?? 'kuliner') === 'wastra'));
  ?>
  <section class="section reveal" id="kulinerOlehOleh">
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Local Specialties & Heritage Crafts · Official Partner' : 'Oleh-Oleh, Kuliner &amp; Wastra Daerah · Partner Resmi' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Regional Food, Batik, Kebaya &amp; Crafts Across Indonesia' : 'Rekomendasi Oleh-Oleh, Kuliner &amp; Wastra Khas Nusantara' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Authentic regional treats, batik, kebaya, and handwoven crafts—available via transparent official partner links.' : 'Buah tangan makanan, kopi daerah, batik, kebaya, hingga tenun khas tiap wilayah yang praktis dipesan lewat tautan partner resmi.' ?></p>
      </div>
    </div>
    <div class="chip-row" id="souvenirTabs" style="margin-bottom:18px;">
      <button type="button" class="chip active" data-souvenir-filter="all"><?= $lang === 'en' ? 'All (' . $souvenirTotal . ')' : 'Semua (' . $souvenirTotal . ')' ?></button>
      <button type="button" class="chip" data-souvenir-filter="kuliner"><?= $lang === 'en' ? 'Food & Coffee (' . $kulinerCount . ')' : 'Kuliner & Minuman (' . $kulinerCount . ')' ?></button>
      <button type="button" class="chip" data-souvenir-filter="wastra"><?= $lang === 'en' ? 'Batik, Kebaya & Crafts (' . $wastraCount . ')' : 'Batik, Kebaya & Wastra (' . $wastraCount . ')' ?></button>
    </div>
    <div class="grid-4" id="souvenirGrid">
      <?php foreach ($souvenirList as $sv):
        $matchedAff = match_souvenir_affiliate($sv, $affiliateOffers);
        $svGroup = (string)($sv['group'] ?? 'kuliner');
      ?>
      <article class="guide-card dest-card" data-souvenir-group="<?= e($svGroup) ?>">
        <div class="dest-media">
          <img src="/assets/dest/<?= e($sv['photo']) ?>.webp" alt="<?= e($sv['name'] . ' — ' . $sv['province']) ?>" loading="lazy" width="768" height="432">
          <span class="dest-credit"><?= $lang === 'en' ? 'Open Photo Credit' : 'Foto Sumber Terbuka' ?></span>
          <?php if (!empty($sv['is_near_selected'])): ?>
            <span class="dest-near-badge"><?= $lang === 'en' ? 'Local Match' : 'Khas Lokasi Ini' ?></span>
          <?php endif; ?>
        </div>
        <span class="guide-meta"><?= e($lang === 'en' ? $sv['tag_en'] : $sv['tag_id']) ?></span>
        <h3><?= e($sv['name']) ?></h3>
        <div style="font-size:.78rem;font-weight:600;color:var(--accent);margin-bottom:4px;"><?= e($sv['city']) ?> · <?= e($sv['province']) ?></div>
        <p><?= e($lang === 'en' ? $sv['desc_en'] : $sv['desc_id']) ?></p>
        <div class="guide-foot" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:auto;">
          <?php if ($matchedAff !== null): ?>
            <a class="btn btn-sm btn-primary" href="/partner/<?= (int)$matchedAff['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$matchedAff['partner_name']) ?>"><?= e($lang === 'en' ? affiliate_cta_label_en((string)($matchedAff['category'] ?? 'oleh-oleh')) : (string)($matchedAff['cta_label'] ?: 'Cek Partner Resmi')) ?> ↗</a>
          <?php else: ?>
            <a class="btn btn-sm" href="/lokasi/<?= e($sv['city_slug']) ?>"><?= $lang === 'en' ? 'Explore ' . $sv['city'] : 'Jelajahi ' . $sv['city'] ?></a>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <div id="souvenirMoreWrap" style="text-align:center;margin-top:18px;">
      <button type="button" id="souvenirShowAllBtn" class="btn btn-sm"><?= $lang === 'en' ? 'Show All Specialties (' . $souvenirTotal . ')' : 'Tampilkan Semua Oleh-Oleh (' . $souvenirTotal . ')' ?></button>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Regional culinary photos use open public sources. Official partner links are clearly labeled and may earn a commission at no extra cost to you. '
        : 'Foto kuliner daerah menggunakan sumber publik terbuka. Tautan partner resmi ditandai secara jelas dan dapat memberikan komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer#spesifikasi-terbuka" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure & open-source table' : 'Baca ketentuan & tabel sumber terbuka' ?></a>
    </p>
  </section>
  <?php endif; ?>

  <?php
  $visibleAffiliateOffers = array_values(array_filter($affiliateOffers, static function (array $ao) use ($isLivingTab, $isTravelTab): bool {
      $c = strtolower((string)($ao['category'] ?? ''));
      $isLivingOffer = ($c === 'keperluan-hunian' || str_contains($c, 'hunian'));
      if ($isLivingTab) {
          return $isLivingOffer;
      }
      if ($isTravelTab) {
          return !$isLivingOffer;
      }
      return true;
  }));
  ?>
  <?php if (!empty($visibleAffiliateOffers)): ?>
  <section class="section reveal" id="partnerOffersSection">
    <div class="section-head">
      <div>
        <?php if ($isLivingTab): ?>
          <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Living Partners · Affiliate Links' : 'Partner Hunian · Tautan Afiliasi' ?></span>
          <h2 class="section-title"><?= $cat === 'apartemen' ? ($lang === 'en' ? 'Complete Your Apartment Setup' : 'Lengkapi Kebutuhan Apartemen Anda') : ($lang === 'en' ? 'Complete Your Boarding Room Setup' : 'Lengkapi Kebutuhan Kos Anda') ?></h2>
          <p class="section-sub"><?= $lang === 'en' ? 'Curated bedding, low-watt appliances, folding desks, and room essentials from official partners.' : 'Pilihan sprei, elektronik mini hemat listrik, meja lipat, dan perlengkapan harian kamar dari partner resmi.' ?></p>
        <?php else: ?>
          <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Travel Partners · Affiliate Links' : 'Partner Perjalanan · Tautan Afiliasi' ?></span>
          <h2 class="section-title"><?= $lang === 'en' ? 'Complete Your Indonesia Trip' : 'Lengkapi Perjalanan Anda' ?></h2>
          <p class="section-sub"><?= $lang === 'en' ? 'Flights, trains, attractions, and regional specialties from our official partners.' : 'Tiket pesawat, kereta api, atraksi wisata, serta oleh-oleh &amp; wastra khas daerah dari partner resmi.' ?></p>
        <?php endif; ?>
      </div>
    </div>
    <div class="<?= count($visibleAffiliateOffers) <= 2 ? 'grid-2' : 'grid-3' ?>">
      <?php foreach ($visibleAffiliateOffers as $ao): $aoImg = affiliate_smart_image_for_offer($ao); ?>
      <a class="guide-card dest-card" href="/partner/<?= (int)$ao['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$ao['partner_name']) ?>">
        <?php if ($aoImg !== ''): ?>
        <div class="dest-media">
          <img src="<?= e($aoImg) ?>" alt="<?= e((string)$ao['title']) ?>" loading="lazy" decoding="async">
          <span class="dest-credit"><?= e((string)$ao['partner_name']) ?></span>
        </div>
        <?php endif; ?>
        <span class="guide-meta"><?= e($lang === 'en' ? ((string)$ao['partner_name'] . ' · ' . affiliate_category_label_en((string)($ao['category'] ?? ''))) : (string)$ao['badge_text']) ?></span>
        <h3><?= e((string)$ao['title']) ?></h3>
        <p><?= e((string)$ao['subtitle']) ?></p>
        <div class="guide-foot" style="color:var(--accent);font-weight:700;"><?= e($lang === 'en' ? affiliate_cta_label_en((string)($ao['category'] ?? '')) : (string)$ao['cta_label']) ?> →</div>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="section reveal" id="panduanKawasan">
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">03</span>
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

  <section class="section reveal" id="faqVist">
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
  <div class="container footer-top">
    <div class="footer-brand-col">
      <a class="brand" href="/">
        <span class="brand-dot"></span>
        <span>VIST</span>
        <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
      </a>
      <p class="footer-tagline"><?= $lang === 'en'
        ? 'Direct Indonesian directory for boarding rooms, apartments, homestays, and stays across 38 provinces with 0% booking commission.'
        : 'Direktori langsung kos, apartemen, homestay, dan penginapan di 38 provinsi Indonesia tanpa komisi perantara.' ?></p>
    </div>
    <div class="footer-tags" aria-label="<?= $lang === 'en' ? 'Popular categories' : 'Kategori populer' ?>">
      <a class="footer-tag" href="/kategori/kos"><?= $lang === 'en' ? 'Boarding Rooms' : 'Kos' ?></a>
      <a class="footer-tag" href="/kategori/apartemen"><?= $lang === 'en' ? 'Apartments' : 'Apartemen' ?></a>
      <a class="footer-tag" href="/kategori/homestay">Homestay</a>
      <a class="footer-tag" href="/kategori/penginapan"><?= $lang === 'en' ? 'Stays & Villas' : 'Penginapan' ?></a>
      <a class="footer-tag" href="/#destinasiNusantara"><?= $lang === 'en' ? 'Destinations' : 'Destinasi Nusantara' ?></a>
      <a class="footer-tag" href="/masuk"><?= $lang === 'en' ? 'List Free' : 'Pasang Iklan Gratis' ?></a>
    </div>
  </div>

  <div class="container footer-trust-wrap">
    <div class="footer-trust-row" aria-label="<?= $lang === 'en' ? 'Active site protection' : 'Perlindungan situs aktif' ?>">
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Your browsing and personal data stay protected' : 'Koneksi aman dan data Anda tetap terlindungi' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><path d="M7.5 9V7.5a2.5 2.5 0 0 1 5 0V9" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/><rect x="6" y="9" width="8" height="5.5" rx="1.5" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Secure Connection' : 'Koneksi Aman' ?></strong><small><?= $lang === 'en' ? 'Protected Data' : 'Data Terlindungi' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Reliable access and continuous site protection' : 'Akses stabil dengan perlindungan situs aktif' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0369A1"/><path d="M6.5 13h7.2a2.3 2.3 0 0 0 .3-4.58A3.5 3.5 0 0 0 7.2 7.8 2.6 2.6 0 0 0 6.5 13Z" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Reliable Access' : 'Akses Stabil' ?></strong><small><?= $lang === 'en' ? 'Active Site Protection' : 'Perlindungan Situs Aktif' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Automated spam protection' : 'Perlindungan otomatis dari spam' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#047857"/><path d="M10 4.5 14.5 6.5v3.3c0 2.7-1.9 4.9-4.5 5.7-2.6-.8-4.5-3-4.5-5.7V6.5L10 4.5Z" fill="#FFFFFF"/><path d="m8 10.1 1.4 1.4 2.8-2.8" fill="none" stroke="#047857" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Human Verification' : 'Verifikasi Manusia' ?></strong><small><?= $lang === 'en' ? 'Spam-Free Browsing' : 'Bebas Spam Otomatis' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Two-step verification for host accounts' : 'Verifikasi dua langkah untuk akun pemilik' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><circle cx="8.2" cy="10" r="2.4" fill="none" stroke="#FFFFFF" stroke-width="1.7"/><path d="M10.6 10h4.2m-1.5 0v2m-1.5-2v1.4" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Account Security' : 'Keamanan Akun' ?></strong><small><?= $lang === 'en' ? 'Two-Step Verification' : 'Verifikasi Dua Langkah' ?></small></span>
      </span>
      <a class="sec-badge" href="/syarat-ketentuan#hak-cipta" style="text-decoration:none;color:inherit;" title="<?= $lang === 'en' ? 'Protected against site cloning under Copyright Law and DMCA' : 'Dilindungi dari kloning situs berdasarkan UU Hak Cipta dan DMCA' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F172A"/><circle cx="10" cy="10" r="4.6" fill="none" stroke="#FFFFFF" stroke-width="1.5"/><path d="M11.7 8.4a2.4 2.4 0 1 0 0 3.2" fill="none" stroke="#FFFFFF" stroke-width="1.5" stroke-linecap="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Copyright Protected' : 'Hak Cipta Dilindungi' ?></strong><small><?= $lang === 'en' ? 'Anti-Cloning &amp; DMCA' : 'Anti-Kloning &amp; DMCA' ?></small></span>
      </a>
    </div>
  </div>

  <div class="container footer-share">
    <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode(($lang === 'en' ? 'Discover curated stays, homestays, and apartments across Indonesia — ' : 'Temukan kos, homestay, apartemen, dan penginapan pilihan di Indonesia — ') . $base . '/') ?>" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?></a>
    <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
    <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= rawurlencode($lang === 'en' ? 'VIST — Visit My Indonesia: Curated Stays, Homestays & Apartments' : 'VIST — Kunjungi Indonesiaku: Direktori Penginapan & Homestay Pilihan') ?>&amp;url=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">X</a>
    <button type="button" class="social-pill" data-copy-link="<?= e($base . '/') ?>"><?= $lang === 'en' ? 'Copy Link' : 'Salin Tautan' ?></button>
    <?php foreach (['social_instagram' => 'Instagram', 'social_tiktok' => 'TikTok', 'social_facebook' => ($lang === 'en' ? 'Facebook Page' : 'Halaman FB'), 'social_youtube' => 'YouTube'] as $sk => $sl):
      $surl = trim((string)($cfg[$sk] ?? ''));
      if ($surl !== '' && str_starts_with($surl, 'https://')): ?>
        <a class="social-pill" href="<?= e($surl) ?>" target="_blank" rel="noopener noreferrer"><?= e($sl) ?></a>
    <?php endif; endforeach; ?>
  </div>
  <div class="container footer-bottom">
    <div class="footer-copy">
      &copy; <?= date('Y') ?> <strong>VIST</strong> — <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?> (vist.my.id). <?= $lang === 'en' ? 'All rights reserved.' : 'Seluruh hak cipta dilindungi.' ?>
    </div>
    <nav class="footer-legal" aria-label="<?= $lang === 'en' ? 'Legal links' : 'Tautan hukum' ?>">
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat &amp; Ketentuan' ?></a>
      <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a>
      <a href="/disclaimer">Disclaimer</a>
      <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a>
      <a href="/sitemap.xml">Sitemap</a>
    </nav>
  </div>
</footer>

<script id="vistSuggestData" type="application/json"><?= json_encode(build_autocomplete_items($locations, $lang), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<div id="partnerConsentModal" class="consent-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="partnerConsentTitle">
  <div class="consent-card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Official Partner Link' : 'Tautan Partner Resmi' ?></span>
        <h2 id="partnerConsentTitle" style="font-size:1.06rem;line-height:1.28;margin:0;"><?= $lang === 'en' ? 'Continue to Partner Site?' : 'Lanjut ke Situs Partner?' ?></h2>
      </div>
      <button type="button" id="partnerConsentClose" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">×</button>
    </div>
    <p id="partnerConsentTarget" style="font-size:.83rem;color:var(--muted);margin:8px 0 0;"></p>
    <div class="partner-consent-info">
      <?php if ($lang === 'en'): ?>
      <ul class="partner-consent-list">
        <li><span class="partner-consent-dot">•</span><span><strong>Referral link:</strong> VIST may earn a commission at no extra cost to you.</span></li>
        <li><span class="partner-consent-dot">•</span><span><strong>Handled by partner:</strong> Booking, payment, and refunds follow the partner's own terms.</span></li>
        <li><span class="partner-consent-dot">•</span><span><strong>Privacy protected:</strong> VIST does not process payments or store your transaction data.</span></li>
      </ul>
      <?php else: ?>
      <ul class="partner-consent-list">
        <li><span class="partner-consent-dot">•</span><span><strong>Tautan rujukan:</strong> VIST dapat menerima komisi tanpa biaya tambahan untuk Anda.</span></li>
        <li><span class="partner-consent-dot">•</span><span><strong>Transaksi di partner:</strong> Pemesanan, pembayaran, dan pengembalian dana mengikuti ketentuan partner.</span></li>
        <li><span class="partner-consent-dot">•</span><span><strong>Privasi terjaga:</strong> VIST tidak memproses pembayaran maupun menyimpan data transaksi Anda.</span></li>
      </ul>
      <?php endif; ?>
      <div class="partner-consent-links"><a href="/disclaimer" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Full Disclaimer' : 'Baca Disclaimer' ?></a> · <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Privacy Policy' : 'Kebijakan Privasi' ?></a></div>
    </div>
    <label class="consent-check">
      <input type="checkbox" id="partnerConsentAgree">
      <span><?= $lang === 'en'
        ? 'I understand and agree to continue to the partner site.'
        : 'Saya paham dan setuju melanjutkan ke situs partner.' ?></span>
    </label>
    <div class="consent-actions">
      <button type="button" id="partnerConsentCancel" class="btn btn-sm"><?= $lang === 'en' ? 'Cancel' : 'Batal' ?></button>
      <button type="button" id="partnerConsentProceed" class="btn btn-primary btn-sm" disabled><?= $lang === 'en' ? 'Continue to Partner ↗' : 'Lanjutkan ke Partner ↗' ?></button>
    </div>
  </div>
</div>

<div id="storyViewer" class="story-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="storyViewerTitle">
  <div class="story-sheet">
    <div id="storyProgressTrack" class="story-progress-track"></div>
    <div class="story-top">
      <span id="storyViewerBadge" class="glass-pill"></span>
      <button type="button" id="storyCloseBtn" class="story-close-btn" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">×</button>
    </div>
    <img id="storyViewerImg" class="story-bg-img" src="/assets/hero-beach.webp" alt="VIST Highlight">
    <button type="button" id="storyPrevZone" class="story-tap-zone story-tap-prev" aria-label="<?= $lang === 'en' ? 'Previous' : 'Sebelumnya' ?>"></button>
    <button type="button" id="storyNextZone" class="story-tap-zone story-tap-next" aria-label="<?= $lang === 'en' ? 'Next' : 'Berikutnya' ?>"></button>
    <div class="story-body">
      <div id="storyViewerSub" class="story-sub"></div>
      <h2 id="storyViewerTitle" class="story-title"></h2>
      <p id="storyViewerDesc" class="story-desc"></p>
      <div class="story-actions">
        <a id="storyViewerCta" class="btn btn-primary btn-sm" href="/"></a>
        <a id="storyViewerMap" class="btn btn-sm story-map-btn" href="#" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Open Map' : 'Peta Lokasi' ?></a>
      </div>
    </div>
  </div>
</div>

<div id="savedSpotsModal" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="savedSpotsTitle">
  <div class="modal-card" style="max-width:620px;">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 id="savedSpotsTitle" class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Saved Wishlist' : 'Daftar Impian Saya' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Destinations & areas you saved for later.' : 'Destinasi & kawasan yang Anda simpan untuk nanti.' ?></p>
      </div>
      <button type="button" id="closeSavedSpotsModal" class="btn btn-sm"><?= e(t('close')) ?> ×</button>
    </div>
    <div id="savedSpotsBody"></div>
  </div>
</div>

<nav id="mobileAppNav" class="mobile-app-nav" aria-label="<?= $lang === 'en' ? 'Bottom navigation' : 'Navigasi bawah' ?>">
  <a class="mnav-item active" href="/" data-mnav="home">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
    <span><?= $lang === 'en' ? 'Home' : 'Beranda' ?></span>
  </a>
  <button type="button" class="mnav-item" id="mnavExploreBtn" data-mnav="explore">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><polygon points="10 10 16 8 14 14 8 16 10 10"/></svg>
    <span><?= $lang === 'en' ? 'Explore' : 'Jelajah' ?></span>
  </button>
  <button type="button" class="mnav-item" id="mnavSavedBtn" data-mnav="saved">
    <span class="mnav-icon-wrap">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20.5 4.8 13.7a4.8 4.8 0 0 1 6.8-6.8L12 7.3l.4-.4a4.8 4.8 0 0 1 6.8 6.8L12 20.5Z"/></svg>
      <span id="mnavSavedBadge" class="mnav-badge hidden">0</span>
    </span>
    <span><?= $lang === 'en' ? 'Saved' : 'Tersimpan' ?></span>
  </button>
  <a class="mnav-item" href="<?= $user ? '/dashboard' : '/masuk' ?>" data-mnav="host">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
    <span><?= $user ? e(t('btn_dashboard')) : ($lang === 'en' ? 'Post' : 'Pasang') ?></span>
  </a>
</nav>

<script src="/assets/app.js?v=59" defer></script>
</body>
</html>
