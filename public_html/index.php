<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/affiliates.php';
require_once dirname(__DIR__) . '/app_core/destinations.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
require_once dirname(__DIR__) . '/app_core/editorial_trends.php';
boot_security();
track_page_visit('home');

$cfg = app_config();
$pdo = db();
$user = current_user();
$lang = current_lang();
$affiliateOffers = active_affiliate_offers($pdo, 24);
require_once dirname(__DIR__) . '/app_core/interactions.php';
$autoSpotlights = interaction_get_top_spotlights($pdo, array_merge(homestay_village_recommendations(), nusantara_destinations()), $affiliateOffers);
$uiCardSettings = get_ui_card_settings($pdo);
$uiCardResolved = resolve_active_card_style($uiCardSettings);
$uiCardStyle = (string)$uiCardResolved['key'];
$holidayCardState = get_holiday_card_theme($pdo);
$sectionThemeAttr = !empty($holidayCardState['is_active'])
    ? ' data-holiday-theme="' . e((string)$holidayCardState['key']) . '"'
    : ' data-card-style="' . e($uiCardStyle) . '"';
$holidayGreeting = !empty($holidayCardState['is_active']) ? (string)($lang === 'en' ? $holidayCardState['greeting_en'] : $holidayCardState['greeting_id']) : '';
$liveGpsEnabled = ($uiCardSettings['live_gps_enabled'] ?? '1') === '1';
$liveGpsRadiusKm = (int)($uiCardSettings['live_gps_radius_km'] ?? 15);
seed_nusantara_locations($pdo);
seed_verified_kost89_property($pdo);
seed_kost89_suite_data($pdo);
sweep_expired_paid_plans($pdo);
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
$maxPrice = max(0, (int)($_GET['max_price'] ?? 0));
$minPrice = max(0, (int)($_GET['min_price'] ?? 0));
$facFilter = strtolower(trim((string)($_GET['fac'] ?? '')));
$allowedFacFilters = ['putra', 'putri', 'campur', 'ac', 'km-dalam', 'wifi', 'parkir', 'dapur', 'furnished', 'dekat-stasiun', 'chse', 'ramah-difabel'];
if (!in_array($facFilter, $allowedFacFilters, true)) {
    $facFilter = '';
}

$allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental'];
if (!in_array($cat, $allowedCats, true)) {
    $cat = '';
}
$isAllTab = ($cat === '');
$isLivingTab = in_array($cat, ['kos', 'apartemen'], true);
$isTravelTab = in_array($cat, ['homestay', 'penginapan', 'oleh-oleh', 'rental'], true);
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
    'kos' => $lang === 'en' ? 'Search boarding rooms, campus, city...' : 'Cari kos, kampus, atau kota...',
    'apartemen' => $lang === 'en' ? 'Search apartments, CBD, or city...' : 'Cari apartemen, CBD, atau kota...',
    'homestay' => $lang === 'en' ? 'Search homestay, village, or city...' : 'Cari homestay, desa wisata, kota...',
    'penginapan' => $lang === 'en' ? 'Search lodging, destination, city...' : 'Cari penginapan, wisata, atau kota...',
    'oleh-oleh' => $lang === 'en' ? 'Search souvenirs, batik, coffee, city...' : 'Cari bakpia, batik, kopi, atau toko oleh-oleh...',
    'rental' => $lang === 'en' ? 'Search car/motorbike rental, city...' : 'Cari rental mobil, motor, hiace, atau kota...',
    default => $lang === 'en' ? 'Search stays, tourism, or city...' : 'Cari wisata, kos, apartemen, kota...',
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
if ($facFilter !== '') {
    $facSqlMap = [
        'putra' => ['(p.title LIKE ? OR p.facilities LIKE ?)', ['%putra%', '%putra%']],
        'putri' => ['(p.title LIKE ? OR p.facilities LIKE ?)', ['%putri%', '%putri%']],
        'campur' => ['(p.title LIKE ? OR p.facilities LIKE ?)', ['%campur%', '%campur%']],
        'ac' => ['(p.facilities LIKE ? OR p.title LIKE ?)', ['%ac%', '%ac%']],
        'km-dalam' => ['(p.facilities LIKE ? OR p.facilities LIKE ? OR p.title LIKE ?)', ['%km dalam%', '%kamar mandi dalam%', '%km dalam%']],
        'wifi' => ['(p.facilities LIKE ? OR p.facilities LIKE ?)', ['%wi-fi%', '%wifi%']],
        'parkir' => ['(p.facilities LIKE ? OR p.title LIKE ?)', ['%parkir%', '%parkir%']],
        'dapur' => ['(p.facilities LIKE ? OR p.title LIKE ?)', ['%dapur%', '%dapur%']],
    'chse' => ['(p.facilities LIKE ? OR p.description LIKE ?)', ['%chse%', '%chse%']],
    'ramah-difabel' => ['(p.facilities LIKE ? OR p.description LIKE ?)', ['%difabel%', '%aksesibel%']],
        'furnished' => ['(p.facilities LIKE ? OR p.title LIKE ?)', ['%furnished%', '%furnished%']],
        'dekat-stasiun' => ['(p.landmark LIKE ? OR p.landmark LIKE ? OR p.landmark LIKE ? OR p.title LIKE ?)', ['%stasiun%', '%krl%', '%mrt%', '%stasiun%']],
    ];
    if (isset($facSqlMap[$facFilter])) {
        $where[] = $facSqlMap[$facFilter][0];
        foreach ($facSqlMap[$facFilter][1] as $fp) {
            $params[] = $fp;
        }
    }
}
if ($minPrice > 0 && $maxPrice > 0 && $minPrice > $maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
}
$effectivePriceExpr = $isLivingTab
    ? "CASE WHEN LOWER(p.price_unit) IN ('tahun','year') THEN ROUND(p.price_amount / 12) WHEN LOWER(p.price_unit) IN ('minggu','week') THEN p.price_amount * 4 WHEN LOWER(p.price_unit) IN ('malam','hari','night','day') THEN p.price_amount * 30 ELSE p.price_amount END"
    : ($isTravelTab
        ? "CASE WHEN LOWER(p.price_unit) IN ('bulan','month') THEN ROUND(p.price_amount / 30) WHEN LOWER(p.price_unit) IN ('tahun','year') THEN ROUND(p.price_amount / 365) WHEN LOWER(p.price_unit) IN ('minggu','week') THEN ROUND(p.price_amount / 7) ELSE p.price_amount END"
        : "p.price_amount");
$baseWhereNoPrice = $where;
$baseParamsNoPrice = $params;
if ($minPrice > 0 && $maxPrice > 0) {
    $where[] = "($effectivePriceExpr) >= ? AND ($effectivePriceExpr) <= ?";
    $params[] = $minPrice;
    $params[] = $maxPrice;
} elseif ($minPrice > 0) {
    $where[] = "($effectivePriceExpr) > ?";
    $params[] = $minPrice;
} elseif ($maxPrice > 0) {
    $where[] = "($effectivePriceExpr) < ?";
    $params[] = $maxPrice;
}

$orderBy = match ($sort) {
    'termurah' => '(' . $effectivePriceExpr . ') ASC, p.created_at DESC',
    'populer' => 'p.views_count DESC, p.created_at DESC',
    default => "CASE WHEN p.plan_tier = 'pro' AND p.is_featured = 1 THEN 0 WHEN p.plan_tier = 'featured' AND p.is_featured = 1 THEN 1 WHEN p.is_verified = 1 THEN 2 ELSE 3 END ASC, p.updated_at DESC, p.created_at DESC",
};

$perPage = 24;
$page = max(1, (int)($_GET['page'] ?? 1));
$countSql = "SELECT COUNT(*) FROM properties p WHERE " . implode(' AND ', $where);
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalProperties = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalProperties / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$sql = "SELECT p.*, (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
        FROM properties p
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $orderBy . "
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$properties = $stmt->fetchAll();

$priceTierDefs = $isLivingTab ? [
    ['label' => $lang === 'en' ? 'Any Budget' : 'Semua Harga', 'min' => 0, 'max' => 0],
    ['label' => $lang === 'en' ? 'Under Rp1.5M' : '< Rp1,5 jt', 'min' => 0, 'max' => 1500000],
    ['label' => 'Rp1,5–3 jt', 'min' => 1500000, 'max' => 3000000],
    ['label' => $lang === 'en' ? 'Above Rp3M' : '> Rp3 jt', 'min' => 3000000, 'max' => 0],
] : ($isTravelTab ? [
    ['label' => $lang === 'en' ? 'Any Price' : 'Semua Harga', 'min' => 0, 'max' => 0],
    ['label' => $lang === 'en' ? 'Under Rp300K' : '< Rp300 rb', 'min' => 0, 'max' => 300000],
    ['label' => 'Rp300–750 rb', 'min' => 300000, 'max' => 750000],
    ['label' => $lang === 'en' ? 'Above Rp750K' : '> Rp750 rb', 'min' => 750000, 'max' => 0],
] : [
    ['label' => $lang === 'en' ? 'Any Price' : 'Semua Harga', 'min' => 0, 'max' => 0],
    ['label' => $lang === 'en' ? 'Under Rp500K' : '< Rp500 rb', 'min' => 0, 'max' => 500000],
    ['label' => 'Rp500 rb–2 jt', 'min' => 500000, 'max' => 2000000],
    ['label' => $lang === 'en' ? 'Above Rp2M' : '> Rp2 jt', 'min' => 2000000, 'max' => 0],
]);
$priceTierCounts = [];
try {
    $cSql = "SELECT
        COUNT(*) AS t0,
        SUM(CASE WHEN ($effectivePriceExpr) < ? THEN 1 ELSE 0 END) AS t1,
        SUM(CASE WHEN ($effectivePriceExpr) >= ? AND ($effectivePriceExpr) <= ? THEN 1 ELSE 0 END) AS t2,
        SUM(CASE WHEN ($effectivePriceExpr) > ? THEN 1 ELSE 0 END) AS t3
      FROM properties p WHERE " . implode(' AND ', $baseWhereNoPrice);
    $cStmt = $pdo->prepare($cSql);
    $cStmt->execute(array_merge([
        $priceTierDefs[1]['max'],
        $priceTierDefs[2]['min'],
        $priceTierDefs[2]['max'],
        $priceTierDefs[3]['min'],
    ], $baseParamsNoPrice));
    $cRow = $cStmt->fetch() ?: [];
    $priceTierCounts = [
        (int)($cRow['t0'] ?? 0),
        (int)($cRow['t1'] ?? 0),
        (int)($cRow['t2'] ?? 0),
        (int)($cRow['t3'] ?? 0),
    ];
} catch (Throwable $e) {
    $priceTierCounts = [0, 0, 0, 0];
}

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
    ['q' => 'What does VIST (vist.my.id) mean?', 'a' => 'VIST stands for "Visit My Indonesia" (Kunjungi Indonesiaku), an open directory connecting travelers, students, and workers directly with homestays, boarding rooms, apartments, and lodges across Indonesia.'],
    ['q' => 'Are there booking commissions on VIST?', 'a' => 'No. VIST connects guests directly to property owners via WhatsApp with 0% booking commission, so you get transparent local rates.'],
    ['q' => 'How can property owners list their stay on VIST?', 'a' => 'Create a free host account, enter your city, nearest landmark, and amenities, and upload photos directly from your phone — automatically optimized for fast loading.'],
] : [
    ['q' => 'Apa itu VIST (vist.my.id)?', 'a' => 'VIST berarti Kunjungi Indonesiaku (Visit My Indonesia), direktori hunian dan penginapan seluruh Indonesia yang menghubungkan pencari kos, homestay, apartemen, dan vila langsung dengan pemiliknya.'],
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
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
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
        <a class="btn btn-primary btn-sm" href="/masuk" data-open-monetize-modal="1">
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
            <img src="<?= $chi === $cmsSlideIdx ? e($chImg) : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="<?= e($chImg) ?>" alt="<?= e((string)($ch['image_alt'] ?: $ch['title'])) ?>"<?= $chi === $cmsSlideIdx ? ' fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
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
                <h1><?= $lang === 'en' ? 'Stays in ' . e($activeCityName) . '.' : 'Tempat tinggal di ' . e($activeCityName) . '.' ?></h1>
              <?php elseif ($cat !== ''): ?>
                <h1><?= e(seo_category_label($cat)) ?> <?= $lang === 'en' ? 'across Indonesia.' : 'pilihan di seluruh Indonesia.' ?></h1>
              <?php else: ?>
                <h1><?= e(trim((string)($ch['title'] ?? '')) !== '' ? (string)$ch['title'] : t('hero_title')) ?></h1>
              <?php endif; ?>
            <?php else: ?>
              <h2><?= e((string)$ch['title']) ?></h2>
            <?php endif; ?>
            <?php if (!empty($ch['subtitle'])): ?><p><?= e((string)$ch['subtitle']) ?></p><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="hero-slide<?= $initialSlide === 8 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 8 ? '/assets/sport-padel-jakarta.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/sport-padel-jakarta.webp" alt="Arena Olahraga Urban Padel, Mini Soccer, dan Badminton Terjadwal ISO" <?= $initialSlide === 8 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Urban Sports Booking' : 'Wahana Olahraga Urban' ?></span>
          <span class="glass-pill">Padel · Mini Soccer · Badminton · ISO</span>
        </div>
        <h2><?= $lang === 'en' ? 'Book panoramic padel &amp; urban sports courts.' : 'Booking lapangan padel &amp; olahraga urban anti-bentrok.' ?></h2>
        <p><?= $lang === 'en' ? 'Reserve padel, FIFA turf mini soccer, bouldering, and tennis arenas with atomic slot locking and split-bill.' : 'Pesan lapangan padel, mini soccer FIFA, wall climbing, dan badminton dengan kunci slot atomik dan hitung patungan.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 9 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 9 ? '/assets/laundry-dryclean-studio.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/laundry-dryclean-studio.webp" alt="Studio Laundry Profesional dan Dry Clean Jemput Antar Terjadwal" <?= $initialSlide === 9 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'ISO 3758 Laundry Hub' : 'Tempat Laundry Profesional' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Auto Pickup & Delivery' : 'Jemput & Antar Terjadwal' ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Hygienic laundry picked up right on schedule.' : 'Laundry higienis jemput-antar tepat jadwal.' ?></h2>
        <p><?= $lang === 'en' ? '1-machine-1-customer wash, dry clean, and sneaker spa with auto-calculated return delivery.' : 'Cuci 1 mesin 1 pelanggan, dry clean ISO 3758, dan spa sepatu dengan jadwal pengantaran otomatis.' ?></p>
      </div>

      <div class="carousel-dots" id="heroDots">
          <?php foreach ($cmsHeroes as $chi => $ch): ?>
            <button type="button" class="carousel-dot<?= $chi === $cmsSlideIdx ? ' active' : '' ?>" data-slide-to="<?= $chi ?>" aria-label="Slide <?= $chi + 1 ?>"></button>
          <?php endforeach; ?>
          <?php $cmsHeroCount = count($cmsHeroes); ?>
          <button type="button" class="carousel-dot" data-slide-to="<?= $cmsHeroCount ?>" aria-label="Slide <?= $cmsHeroCount + 1 ?>"></button>
          <button type="button" class="carousel-dot" data-slide-to="<?= $cmsHeroCount + 1 ?>" aria-label="Slide <?= $cmsHeroCount + 2 ?>"></button>
        </div>
      <?php else: ?>
      <div class="hero-slide<?= $initialSlide === 0 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 0 ? ($cat === 'oleh-oleh' ? '/assets/cat-oleholeh-bakpia.webp' : ($cat === 'rental' ? '/assets/cat-rental-mpv-bali.webp' : '/assets/hero-beach.webp')) : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-beach.webp" alt="Pantai dan Vila Tropis Indonesia — VIST Kunjungi Indonesiaku" <?= $initialSlide === 0 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill">VIST · <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
          <span class="glass-pill"><?= $activeCityName !== '' ? ($lang === 'en' ? 'Explore ' . e($activeCityName) : 'Jelajah ' . e($activeCityName)) : ($lang === 'en' ? 'Beachfront & Villas' : 'Pantai & Vila Tropis') ?></span>
        </div>
        <?php if ($activeCityName !== ''): ?>
          <h1><?= $lang === 'en' ? 'Stays in ' . e($activeCityName) . '.' : 'Tempat tinggal di ' . e($activeCityName) . '.' ?></h1>
        <?php elseif ($cat !== ''): ?>
          <h1><?= e(seo_category_label($cat)) ?> <?= $lang === 'en' ? 'across Indonesia.' : 'pilihan di seluruh Indonesia.' ?></h1>
        <?php else: ?>
          <h1><?= e(t('hero_title')) ?></h1>
        <?php endif; ?>
        <p><?= e($cat === 'oleh-oleh' ? ($lang === 'en' ? 'Discover trusted regional souvenir shops, local coffee, batik, and culinary specialties directly from local artisans with 0% commission.' : 'Temukan toko oleh-oleh, jajanan khas, kopi daerah, dan batik langsung dari pengrajin lokal tanpa komisi perantara.') : ($cat === 'rental' ? ($lang === 'en' ? 'Rent well-maintained cars, motorbikes, and tour minibuses directly from verified local operators with transparent daily rates.' : 'Sewa mobil, motor, dan minibus wisata terawat langsung dari pengelola lokal dengan tarif harian transparan tanpa perantara.') : t('hero_sub'))) ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 1 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 1 ? '/assets/hero-bedroom.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-bedroom.webp" alt="Kamar Tidur Penginapan & Homestay Modern Indonesia" <?= $initialSlide === 1 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Boutique Rooms' : 'Kamar Tidur Pilihan' ?></span>
          <span class="glass-pill"><?= e(t('hero_badge_1')) ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Clean rooms, direct from the host.' : 'Kamar bersih, langsung dari pemiliknya.' ?></h2>
        <p><?= $lang === 'en' ? 'Modern rooms, private balconies, and direct WhatsApp booking with local hosts.' : 'Kamar rapi dengan fasilitas lengkap — langsung chat pemilik tanpa perantara.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 2 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 2 ? '/assets/hero-indonesia.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-indonesia.webp" alt="Panorama Destinasi Wisata Indonesia — Raja Ampat, Bali, Bromo" <?= $initialSlide === 2 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Popular Spots' : 'Tujuan Liburan' ?></span>
          <span class="glass-pill">Bali · Lombok · Jogja · Raja Ampat</span>
        </div>
        <h2><?= $lang === 'en' ? 'Stay right near your favorite spots.' : 'Menginap dekat tempat wisata favorit.' ?></h2>
        <p><?= $lang === 'en' ? 'Homestays and lodges near beaches, mountains, temples, and local food spots across Indonesia.' : 'Homestay dan penginapan dekat pantai, gunung, candi, dan kuliner lokal di 38 provinsi.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 3 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 3 ? '/assets/studio-vist.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/studio-vist.webp" alt="Apartemen dan Kos Eksklusif Modern Perkotaan" <?= $initialSlide === 3 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'City Stays & Studios' : 'Kos & Apartemen Kota' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Daily · Monthly · Yearly' : 'Harian · Bulanan · Tahunan' ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Easy stays near campuses & offices.' : 'Kos & apartemen dekat kampus dan kantor.' ?></h2>
        <p><?= $lang === 'en' ? 'Boarding rooms and apartments near MRT/KRL stations, airports, offices, and campuses.' : 'Kos dan apartemen dekat stasiun KRL/MRT, bandara, kantor, dan kampus.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 4 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 4 ? '/assets/hero-ubud-villa.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-ubud-villa.webp" alt="Vila Kolam Infinity Ubud Bali dan Panorama Sawah Terasering" <?= $initialSlide === 4 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Private Pool Villas' : 'Vila & Kolam Infinity' ?></span>
          <span class="glass-pill">Ubud · Canggu · Uluwatu</span>
        </div>
        <h2><?= $lang === 'en' ? 'Quiet villas overlooking rice fields.' : 'Vila tenang dengan pemandangan sawah.' ?></h2>
        <p><?= $lang === 'en' ? 'Private teak villas with green views, booked straight from the owner.' : 'Vila privat bernuansa kayu jati dengan pemandangan sawah, langsung hubungi pemiliknya.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 5 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 5 ? '/assets/hero-homestay-terrace.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-homestay-terrace.webp" alt="Teras Homestay Tropis Modern dan Nyaman untuk Keluarga" <?= $initialSlide === 5 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Warm Homestays' : 'Homestay Keluarga' ?></span>
          <span class="glass-pill"><?= $lang === 'en' ? 'Tropical Garden Living' : 'Teras Asri & Nyaman' ?></span>
        </div>
        <h2><?= $lang === 'en' ? 'Homestays that feel like home.' : 'Homestay nyaman serasa di rumah.' ?></h2>
        <p><?= $lang === 'en' ? 'Bright porches, green yards, and friendly local hosts across Indonesia.' : 'Teras adem, ruang bersih, dan pemilik rumah yang ramah di berbagai kota.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 6 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 6 ? '/assets/hero-apartemen-skyline.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-apartemen-skyline.webp" alt="Apartemen Modern Minimalis dengan Panorama Langit Kota" <?= $initialSlide === 6 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Executive Apartments' : 'Apartemen Eksekutif' ?></span>
          <span class="glass-pill">Jakarta · Surabaya · Bandung</span>
        </div>
        <h2><?= $lang === 'en' ? 'City apartments ready to move in.' : 'Apartemen siap huni di tengah kota.' ?></h2>
        <p><?= $lang === 'en' ? 'Move-in ready units with fast Wi-Fi and easy access to city centers.' : 'Unit siap huni dengan interior terang, Wi-Fi kencang, dan dekat pusat kota.' ?></p>
      </div>

      <div class="hero-slide<?= $initialSlide === 7 ? ' active' : '' ?>">
        <img src="<?= $initialSlide === 7 ? '/assets/hero-raja-ampat-resort.webp' : 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ?>" data-src="/assets/hero-raja-ampat-resort.webp" alt="Resor Eco Atas Air Laguna Biru Raja Ampat Indonesia" <?= $initialSlide === 7 ? 'fetchpriority="high"' : '' ?> decoding="async" width="640" height="400">
        <div class="hero-badges">
          <span class="glass-pill"><?= $lang === 'en' ? 'Island Eco-Resorts' : 'Resor Pulau & Laguna' ?></span>
          <span class="glass-pill">Raja Ampat · Labuan Bajo · Belitung</span>
        </div>
        <h2><?= $lang === 'en' ? 'Beachfront bungalows & island stays.' : 'Penginapan tepi pantai & pulau.' ?></h2>
        <p><?= $lang === 'en' ? 'Overwater bungalows and coastal stays across Indonesia’s islands.' : 'Penginapan tepi laut dan resor atas air dari barat sampai timur Indonesia.' ?></p>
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
        <button type="button" class="carousel-dot<?= $initialSlide === 8 ? ' active' : '' ?>" data-slide-to="8" aria-label="Slide 9"></button>
        <button type="button" class="carousel-dot<?= $initialSlide === 9 ? ' active' : '' ?>" data-slide-to="9" aria-label="Slide 10"></button>
      </div>
            <?php endif; ?>
      <div class="carousel-controls"><span class="hero-counter" id="heroCounter" aria-live="off">01</span>
        <button type="button" class="carousel-btn" id="heroPrev" aria-label="Sebelumnya">‹</button>
        <button type="button" class="carousel-btn" id="heroNext" aria-label="Berikutnya">›</button>
      </div>
    </div>

    <form class="search-panel" method="get" action="/">
      <nav class="search-tabs" aria-label="Kategori hunian">
        <a class="search-tab <?= $isAllTab ? 'active' : '' ?>" href="<?= $citySlug !== '' ? '/lokasi/' . e($citySlug) : '/' ?>"><?= e(t('btn_all')) ?></a>
        <?php foreach ($allowedCats as $c):
          $tabHref = $citySlug !== '' ? '/?cat=' . rawurlencode($c) . '&city_slug=' . rawurlencode($citySlug) : '/kategori/' . rawurlencode($c);
        ?>
          <a class="search-tab <?= $cat === $c ? 'active' : '' ?>" href="<?= e($tabHref) ?>"><?= e(seo_category_label($c)) ?></a>
        <?php endforeach; ?>
        <a class="search-tab" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
        <a class="search-tab" href="/laundry">Laundry</a>
        <a class="search-tab" href="/artikel"><?= $lang === 'en' ? 'Journal' : 'Jurnal' ?></a>
      </nav>
      <div class="search-grid">
        <div class="field-wrap suggest-wrap">
          <input id="qInput" class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="<?= e($searchPlaceholder) ?>" aria-label="<?= e($searchPlaceholder) ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="qSuggest" aria-expanded="false">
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
        <?php if ($minPrice > 0): ?><input type="hidden" name="min_price" value="<?= (int)$minPrice ?>"><?php endif; ?>
        <?php if ($maxPrice > 0): ?><input type="hidden" name="max_price" value="<?= (int)$maxPrice ?>"><?php endif; ?>
        <?php if ($facFilter !== ''): ?><input type="hidden" name="fac" value="<?= e($facFilter) ?>"><?php endif; ?>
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
      <a class="qj-pill active" href="#katalogHunian" data-qj-target="katalogHunian"><?= $cat === 'oleh-oleh' ? ($lang === 'en' ? 'Souvenir Shops' : 'Katalog Oleh-Oleh') : ($cat === 'rental' ? ($lang === 'en' ? 'Vehicle Rentals' : 'Katalog Rental') : ($lang === 'en' ? 'Listings' : 'Katalog Hunian')) ?></a>
      <a class="qj-pill" href="#archipelagoMapSection" data-qj-target="archipelagoMapSection"><?= $lang === 'en' ? 'Indonesia Map' : 'Peta Wilayah' ?></a>
      <?php if ($liveGpsEnabled && ($isTravelTab || $isAllTab)): ?>
      <a class="qj-pill" href="#wisataSekitarGps" data-qj-target="wisataSekitarGps"><?= $lang === 'en' ? 'Near Me (GPS)' : 'Wisata Sekitar' ?></a>
      <?php endif; ?>
      <a class="qj-pill" href="#destinasiNusantara" data-qj-target="destinasiNusantara"><?= $isLivingTab ? ($lang === 'en' ? 'Top Areas' : 'Kawasan Pilihan') : ($lang === 'en' ? 'Explore' : 'Jelajah') ?></a>
      <a class="qj-pill" href="#partnerHub" data-qj-target="partnerHub"><?= $lang === 'en' ? 'Partners &amp; Gear' : 'Partner &amp; Oleh-Oleh' ?></a>
      <a class="qj-pill" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports Booking' : 'Olahraga Urban' ?></a>
      <a class="qj-pill" href="/laundry"><?= $lang === 'en' ? 'Laundry Pickup' : 'Laundry Jemput-Antar' ?></a>
      <a class="qj-pill" href="#jurnalVist" data-qj-target="jurnalVist"><?= $lang === 'en' ? 'VIST Journal' : 'Jurnal VIST' ?></a>
      <a class="qj-pill" href="#faqVist" data-qj-target="faqVist">FAQ</a>
    </nav>
    <div id="storyRail" class="story-rail" aria-label="<?= $lang === 'en' ? 'Daily highlights' : 'Sorotan hari ini' ?>">
      <?php
        $seenStoryLabels = [];
        $storyShownSlugs = [];
        foreach ($storyItems as $sIdx => $st):
        $stSlugKey = strtolower((string)($st['photo'] ?? $st['city_slug'] ?? ''));
        if ($stSlugKey !== '') { $storyShownSlugs[$stSlugKey] = true; }
        $stPhoto = '/assets/dest/' . (string)($st['photo'] ?? $st['city_slug']) . '.webp';
        $stHref = '/?cat=' . rawurlencode((string)$recPack['target_cat']) . '&city_slug=' . rawurlencode((string)$st['city_slug']);
        $stMap = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$st['lat']) . '&mlon=' . rawurlencode((string)$st['lon']) . '#map=15/' . rawurlencode((string)$st['lat']) . '/' . rawurlencode((string)$st['lon']);
        $stKey = ($cat !== '' ? $cat : 'all') . ':' . (string)$st['city_slug'] . ':' . $sIdx;
        $rawCityLbl = trim((string)($st['city'] ?? ''));
        $rawAreaLbl = trim(explode('·', explode('–', explode('-', (string)($st['name'] ?? ''))[0])[0])[0]);
        $chosenLbl = ($isLivingTab && $rawAreaLbl !== '') ? $rawAreaLbl : $rawCityLbl;
        if (isset($seenStoryLabels[strtolower($chosenLbl)]) && $rawAreaLbl !== '') {
            $chosenLbl = $rawAreaLbl;
        }
        $seenStoryLabels[strtolower($chosenLbl)] = true;
        $stShort = mb_strlen($chosenLbl) > 13 ? mb_substr($chosenLbl, 0, 12) . '…' : $chosenLbl;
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
          <img src="<?= e($stPhoto) ?>" alt="<?= e((string)$st['name']) ?>" width="64" height="64" loading="<?= $sIdx < 14 ? 'eager' : 'lazy' ?>"<?= $sIdx < 4 ? ' fetchpriority="high"' : '' ?> decoding="async">
          <?php if ($sIdx === ($dailyPickIdx % max(1, count($storyItems)))): ?>
            <span class="story-live-dot" aria-hidden="true">✦</span>
          <?php endif; ?>
        </span>
        <span class="story-lbl"><?= e($stShort) ?></span>
      </button>
      <?php endforeach; ?>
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

  <section id="recentShelf" class="rec-shelf hidden" aria-label="<?= $lang === 'en' ? 'Recently viewed stays' : 'Terakhir Anda lihat' ?>">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Recently Viewed' : 'Terakhir Anda Lihat' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Pick up where you left off.' : 'Unit yang baru sempat Anda lihat.' ?></p>
      </div>
      <button type="button" id="clearRecentBtn" class="btn btn-sm"><?= $lang === 'en' ? 'Clear' : 'Bersihkan' ?></button>
    </div>
    <div id="recentStrip" class="recent-strip"></div>
  </section>

  <?php if (!empty($cmsCurated)): ?>
    <?php if (count($cmsCurated) >= 2): ?><section class="section reveal" id="cmsCuratedSection" aria-labelledby="cmsCuratedHeading">
      <div class="section-head">
        <div>
          <h2 id="cmsCuratedHeading" class="section-title"><?= $lang === 'en' ? 'Editor Picks' : 'Pilihan Minggu Ini' ?></h2>
          <p class="section-sub"><?= $lang === 'en' ? 'Handpicked stays and promos from our team.' : 'Unit dan promo pilihan langsung dari tim VIST.' ?></p>
        </div>
      </div>
      <div class="cms-card-grid">
        <?php foreach ($cmsCurated as $cc): ?>
          <article class="card cms-card">
            <?php if (!empty($cc['image_path'])): ?>
              <div class="cms-card-media">
                <img src="<?= e((string)$cc['image_path']) ?>" alt="<?= e((string)($cc['image_alt'] ?: $cc['title'])) ?>" loading="lazy" decoding="async" width="640" height="400">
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
    </section><?php endif; ?>
  <?php endif; ?>

  <?php $hasActiveFilter = ($q !== '' || $cat !== '' || $citySlug !== '' || $minPrice > 0 || $maxPrice > 0 || $facFilter !== ''); ?>
  <section class="section reveal" id="katalogHunian">
    <?php if (!empty($properties) || $hasActiveFilter): ?>
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">01</span>
        <h2 class="section-title"><?= e(t('catalog_title')) ?></h2>
        <p class="section-sub"><?= count($properties) ?> <?= e(t('catalog_available')) ?><?= $activeCityName !== '' ? ' · ' . e($activeCityName) : '' ?>.</p>
      </div>
      <?php if ($hasActiveFilter): ?>
        <a class="btn btn-sm" href="<?= $cat !== '' ? '/kategori/' . rawurlencode($cat) : '/' ?>"><?= e(t('reset_filter')) ?></a>
      <?php endif; ?>
    </div>

    <?php if (in_array($cat, ['oleh-oleh', 'rental'], true)):
      $catVisuals = $cat === 'oleh-oleh'
        ? [
            ['img' => '/assets/cat-oleholeh-bakpia.webp', 'title' => $lang === 'en' ? 'Regional Pastries & Woven Gift Boxes' : 'Bakpia Hangat & Kemasan Besek Khas'],
            ['img' => '/assets/cat-oleholeh-kopi-batik.webp', 'title' => $lang === 'en' ? 'Hand-Drawn Batik & Nusantara Coffee' : 'Batik Tulis & Kopi Single-Origin Nusantara'],
            ['img' => '/assets/cat-oleholeh-kue-tradisional.webp', 'title' => $lang === 'en' ? 'Artisanal Cakes & Local Snacks' : 'Lapis Legit & Jajanan Tradisional Pilihan'],
          ]
        : [
            ['img' => '/assets/cat-rental-mpv-bali.webp', 'title' => $lang === 'en' ? 'Family MPV Cars · Self-Drive or Driver' : 'Mobil MPV Keluarga · Lepas Kunci atau Supir'],
            ['img' => '/assets/cat-rental-motor-scooter.webp', 'title' => $lang === 'en' ? 'Clean Daily Scooters · Villa Delivery' : 'Motor Matik Terawat · Antar ke Penginapan'],
            ['img' => '/assets/cat-rental-hiace-wisata.webp', 'title' => $lang === 'en' ? 'Executive Tour Minibus · Group Trips' : 'Minibus Wisata Eksekutif · Rombongan & Keluarga'],
          ];
    ?>
    <div class="grid-3 m-rail" style="margin-bottom:20px;" aria-label="<?= $lang === 'en' ? 'Category visual showcase' : 'Galeri kategori pilihan' ?>">
      <?php foreach ($catVisuals as $cv): ?>
      <figure class="card" style="margin:0;overflow:hidden;">
        <div style="aspect-ratio:16/9;overflow:hidden;background:var(--surface-2);">
          <img src="<?= e($cv['img']) ?>" alt="<?= e($cv['title']) ?>" width="960" height="540" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;display:block;">
        </div>
        <figcaption style="padding:10px 14px;font-size:.86rem;font-weight:600;color:var(--ink);"><?= e($cv['title']) ?></figcaption>
      </figure>
      <?php endforeach; ?>
    </div>
    <div style="margin:-8px 0 20px;padding:12px 16px;border-radius:14px;background:var(--surface-2);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;font-size:.86rem;"><span><?= $cat === 'oleh-oleh' ? ($lang === 'en' ? 'Own a regional souvenir or local culinary shop? List free with 0% commission.' : 'Punya toko oleh-oleh atau kuliner khas daerah? Tayangkan gratis (0% komisi).') : ($lang === 'en' ? 'Operate a legal car, motorbike, or tour rental? List your fleet free with 0% commission.' : 'Punya usaha rental mobil, motor, atau minibus wisata berizin? Tayangkan gratis (0% komisi).') ?></span><a class="btn btn-primary btn-sm" href="#pasangIklanSorotan" data-open-monetize-modal="1"><?= $lang === 'en' ? 'Register Free →' : 'Daftarkan Usaha Gratis →' ?></a></div>
    <?php endif; ?>

    <?php endif; ?>
    <?php
      $spotShowCards = [];
      if ($isLivingTab && !empty($autoSpotlights['kos_apartemen'])) {
          $spotShowCards[] = ['label' => ($lang === 'en' ? 'Most Visited · Kos & Apartment' : 'Sorotan Paling Ramai · Kos & Apartemen'), 'row' => $autoSpotlights['kos_apartemen']];
      } elseif (in_array($cat, ['penginapan', 'homestay'], true) && !empty($autoSpotlights['penginapan'])) {
          $spotShowCards[] = ['label' => ($lang === 'en' ? 'Most Visited · Lodging & Homestay' : 'Sorotan Paling Ramai · Penginapan & Homestay'), 'row' => $autoSpotlights['penginapan']];
      } elseif ($isAllTab) {
          if (!empty($autoSpotlights['kos_apartemen'])) {
              $spotShowCards[] = ['label' => ($lang === 'en' ? 'Most Visited · Kos & Apartment' : 'Paling Banyak Dikunjungi · Kos & Apartemen'), 'row' => $autoSpotlights['kos_apartemen']];
          }
          if (!empty($autoSpotlights['penginapan'])) {
              $spotShowCards[] = ['label' => ($lang === 'en' ? 'Most Visited · Lodging & Homestay' : 'Paling Banyak Dikunjungi · Penginapan & Homestay'), 'row' => $autoSpotlights['penginapan']];
          }
      }
      if (!empty($spotShowCards) && !$hasActiveFilter):
    ?>
    <div class="auto-spot-grid<?= count($spotShowCards) === 1 ? ' is-single' : '' ?>" aria-label="<?= $lang === 'en' ? 'Most visited stays spotlight' : 'Sorotan hunian paling banyak dikunjungi' ?>">
      <?php foreach ($spotShowCards as $sc):
        $sp = $sc['row'];
        $spCatKey = (string)($sp['category'] ?? 'kos');
        $spFallbackMap = [
          'kos' => '/assets/card-kos.webp',
          'apartemen' => '/assets/hero-apartemen-skyline.webp',
          'homestay' => '/assets/card-homestay.webp',
          'penginapan' => '/assets/hero-homestay-terrace.webp',
        ];
        $spImg = !empty($sp['cover_photo']) ? '/' . ltrim((string)$sp['cover_photo'], '/') : ($spFallbackMap[$spCatKey] ?? '/assets/card-kos.webp');
        $spViews = (int)($sp['views_count'] ?? 0);
      ?>
      <article class="auto-spot-card">
        <div class="auto-spot-media ptz-stage" data-ptz-stage="1">
          <img class="ptz-img" src="<?= e($spImg) ?>" alt="<?= e((string)$sp['title']) ?>" width="480" height="300" loading="lazy" decoding="async" draggable="false">
          <div class="ptz-controls" role="group" aria-label="<?= $lang === 'en' ? 'Image zoom controls' : 'Kontrol perbesar gambar' ?>">
            <button type="button" class="ptz-btn" data-ptz-out aria-label="<?= $lang === 'en' ? 'Zoom out' : 'Perkecil' ?>">−</button>
            <button type="button" class="ptz-btn ptz-reset" data-ptz-reset aria-label="<?= $lang === 'en' ? 'Reset zoom' : 'Ukuran normal' ?>">1×</button>
            <button type="button" class="ptz-btn" data-ptz-in aria-label="<?= $lang === 'en' ? 'Zoom in' : 'Perbesar' ?>">+</button>
            <button type="button" class="ptz-btn" data-ptz-full aria-label="<?= $lang === 'en' ? 'Full screen view' : 'Layar penuh' ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg></button>
          </div>
        </div>
        <div class="auto-spot-body">
          <span class="auto-spot-badge"><?= e($sc['label']) ?></span>
          <div class="auto-spot-meta">
            <span><?= e((string)$sp['city']) ?>, <?= e((string)$sp['province']) ?></span>
            <span><?= $spViews > 0 ? (number_format($spViews, 0, ',', '.') . ' ' . ($lang === 'en' ? 'views' : 'kunjungan')) : ($lang === 'en' ? 'New Listing' : 'Pilihan Baru') ?></span>
          </div>
          <h3><a href="/properti/<?= e((string)$sp['slug']) ?>"><?= e(prop_localized_field($sp, 'title', $lang)) ?></a></h3>
          <div class="auto-spot-foot">
            <strong class="price">Rp <?= number_format((int)$sp['price_amount'], 0, ',', '.') ?> <small>/<?= e(seo_unit_label((string)$sp['price_unit'])) ?></small></strong>
            <a class="btn btn-primary btn-sm" href="/properti/<?= e((string)$sp['slug']) ?>"><?= $lang === 'en' ? 'View Details' : 'Lihat Detail' ?></a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php
      $buildLivingUrl = static function (array $overrides) use ($cat, $citySlug, $q, $sort, $minPrice, $maxPrice, $facFilter): string {
          $qp = array_merge([
              'cat' => $cat,
              'city_slug' => $citySlug,
              'q' => $q,
              'sort' => $sort !== 'terbaru' ? $sort : '',
              'min_price' => $minPrice > 0 ? (string)$minPrice : '',
              'max_price' => $maxPrice > 0 ? (string)$maxPrice : '',
              'fac' => $facFilter,
          ], $overrides);
          $qp = array_filter($qp, static fn($v): bool => $v !== '' && $v !== null);
          return '/?' . http_build_query($qp) . '#katalogHunian';
      };
      $priceLabelHead = $isLivingTab
          ? ($lang === 'en' ? 'Monthly Budget' : 'Pilih Harga / Bln')
          : ($isTravelTab ? ($lang === 'en' ? 'Nightly Price' : 'Pilih Harga / Mlm') : ($lang === 'en' ? 'Filter by Price' : 'Pilih Harga'));
      $livingFacs = $cat === 'apartemen' ? [
          'furnished' => 'Furnished',
          'ac' => 'AC',
          'wifi' => 'Wi-Fi',
          'parkir' => $lang === 'en' ? 'Parking' : 'Parkir',
          'dapur' => $lang === 'en' ? 'Kitchen' : 'Dapur',
          'chse' => 'SNI CHSE',
          'ramah-difabel' => $lang === 'en' ? 'Accessible' : 'Ramah Difabel',
          'dekat-stasiun' => $lang === 'en' ? 'Near MRT/KRL' : 'Dekat KRL/MRT',
      ] : ($isLivingTab ? [
          'putra' => $lang === 'en' ? 'Male Only' : 'Kos Putra',
          'putri' => $lang === 'en' ? 'Female Only' : 'Kos Putri',
          'campur' => $lang === 'en' ? 'Mixed' : 'Kos Campur',
          'ac' => 'AC',
          'km-dalam' => $lang === 'en' ? 'En-suite Bath' : 'KM Dalam',
          'wifi' => 'Wi-Fi',
          'parkir' => $lang === 'en' ? 'Parking' : 'Parkir',
          'dekat-stasiun' => $lang === 'en' ? 'Near MRT/KRL' : 'Dekat KRL/MRT',
      ] : [
          'ac' => 'AC',
          'wifi' => 'Wi-Fi',
          'parkir' => $lang === 'en' ? 'Parking' : 'Parkir',
          'dapur' => $lang === 'en' ? 'Kitchen' : 'Dapur',
          'chse' => 'SNI CHSE',
          'ramah-difabel' => $lang === 'en' ? 'Accessible' : 'Ramah Difabel',
      ]);
      $livingHubs = ['UI Depok', 'UGM Jogja', 'ITB Bandung', 'BSD', 'Sudirman', 'ITS Surabaya', 'UB Malang', 'Cikarang'];
    ?>
    <div class="living-filter-bar" id="livingFilterBar" role="region" aria-label="<?= $lang === 'en' ? 'Price and facility filters' : 'Filter harga dan fasilitas' ?>">
      <div class="lf-row">
        <span class="lf-label"><?= e($priceLabelHead) ?></span>
        <div class="lf-chips">
          <?php foreach ($priceTierDefs as $ti => $pt):
            $isPriceOn = ($minPrice === (int)$pt['min'] && $maxPrice === (int)$pt['max']);
            $tCnt = (int)($priceTierCounts[$ti] ?? 0);
          ?>
            <a class="lf-chip<?= $isPriceOn ? ' active' : '' ?>" href="<?= e($buildLivingUrl(['min_price' => $pt['min'] > 0 ? (string)$pt['min'] : '', 'max_price' => $pt['max'] > 0 ? (string)$pt['max'] : ''])) ?>"<?= $isPriceOn ? ' aria-current="true"' : '' ?>><?= e($pt['label']) ?> <span class="lf-cnt">(<?= $tCnt ?>)</span></a>
          <?php endforeach; ?>
        </div>
      </div>
      <form class="lf-price-form" method="get" action="/#katalogHunian">
        <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
        <?php if ($citySlug !== ''): ?><input type="hidden" name="city_slug" value="<?= e($citySlug) ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <?php if ($sort !== 'terbaru'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
        <?php if ($facFilter !== ''): ?><input type="hidden" name="fac" value="<?= e($facFilter) ?>"><?php endif; ?>
        <input class="lf-price-input" type="number" name="min_price" min="0" step="50000" inputmode="numeric" value="<?= $minPrice > 0 ? (int)$minPrice : '' ?>" placeholder="<?= $lang === 'en' ? 'Min Rp' : 'Min Rp' ?>" aria-label="<?= $lang === 'en' ? 'Minimum price' : 'Harga minimal' ?>">
        <span class="lf-price-sep" aria-hidden="true">–</span>
        <input class="lf-price-input" type="number" name="max_price" min="0" step="50000" inputmode="numeric" value="<?= $maxPrice > 0 ? (int)$maxPrice : '' ?>" placeholder="<?= $lang === 'en' ? 'Max Rp' : 'Maks Rp' ?>" aria-label="<?= $lang === 'en' ? 'Maximum price' : 'Harga maksimal' ?>">
        <button type="submit" class="btn btn-sm btn-primary"><?= $lang === 'en' ? 'Apply' : 'Terapkan' ?></button>
        <?php if ($minPrice > 0 || $maxPrice > 0): ?>
          <a class="btn btn-sm" href="<?= e($buildLivingUrl(['min_price' => '', 'max_price' => ''])) ?>"><?= $lang === 'en' ? 'Reset' : 'Reset' ?></a>
        <?php endif; ?>
      </form>
      <div class="lf-row">
        <span class="lf-label"><?= $lang === 'en' ? 'Facilities' : 'Fasilitas' ?></span>
        <div class="lf-chips">
          <?php foreach ($livingFacs as $fKey => $fLbl):
            $isFacOn = ($facFilter === $fKey);
          ?>
            <a class="lf-chip<?= $isFacOn ? ' active' : '' ?>" href="<?= e($buildLivingUrl(['fac' => $isFacOn ? '' : $fKey])) ?>"<?= $isFacOn ? ' aria-current="true"' : '' ?>><?= e($fLbl) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php if ($isLivingTab): ?>
      <div class="lf-row">
        <span class="lf-label"><?= $lang === 'en' ? 'Near Campus &amp; Hub' : 'Dekat Kampus/Kerja' ?></span>
        <div class="lf-chips">
          <?php foreach ($livingHubs as $hub):
            $isHubOn = (strtolower($q) === strtolower($hub));
          ?>
            <a class="lf-chip lf-chip-hub<?= $isHubOn ? ' active' : '' ?>" href="<?= e($buildLivingUrl(['q' => $isHubOn ? '' : $hub, 'city_slug' => ''])) ?>"<?= $isHubOn ? ' aria-current="true"' : '' ?>><?= e($hub) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <?php if ($citySlug !== '' && !empty($affiliateOffers)):
      $cityAffList = [];
      $seenAffIds = [];
      $primaryCityAff = match_destination_affiliate(['city' => $activeCityName, 'province' => ''], $affiliateOffers, $isLivingTab);
      if ($primaryCityAff !== null) {
          $cityAffList[] = $primaryCityAff;
          $seenAffIds[(int)$primaryCityAff['id']] = true;
      }
      foreach ($affiliateOffers as $aoCand) {
          if (count($cityAffList) >= 3) break;
          $cid = (int)($aoCand['id'] ?? 0);
          if ($cid <= 0 || isset($seenAffIds[$cid])) continue;
          $effC = affiliate_effective_category($aoCand);
          if ($isLivingTab) {
              if ($effC === 'keperluan-hunian' || str_contains($effC, 'hunian') || $effC === 'elektronik' || $effC === 'rumah') {
                  $cityAffList[] = $aoCand;
                  $seenAffIds[$cid] = true;
              }
          } else {
              if (in_array($effC, ['hotel', 'penginapan', 'pesawat', 'kereta', 'bus', 'atraksi', 'sewa-mobil', 'wisata', 'flight', 'train', 'transport'], true)) {
                  $cityAffList[] = $aoCand;
                  $seenAffIds[$cid] = true;
              }
          }
      }
      if (empty($cityAffList)) {
          $cityAffList = array_slice($affiliateOffers, 0, 2);
      }
    ?>
    <aside class="city-partner-strip" aria-label="<?= $lang === 'en' ? 'Partner deals for ' . e($activeCityName) : 'Promo partner untuk ' . e($activeCityName) ?>">
      <div class="city-partner-copy">
        <span class="pill pill-accent"><?= $lang === 'en' ? 'Partner Deals · ' . e($activeCityName) : 'Promo Partner · ' . e($activeCityName) ?></span>
        <h3><?= $isLivingTab
          ? ($lang === 'en' ? 'Room Essentials & Deals for ' . e($activeCityName) : 'Perlengkapan Kos & Hunian di ' . e($activeCityName))
          : ($lang === 'en' ? 'Hotels, Tickets & Promo Deals in ' . e($activeCityName) : 'Cek Hotel, Tiket & Promo di ' . e($activeCityName)) ?></h3>
        <p><?= $lang === 'en'
          ? 'Compare verified partner rates for stays, transport, or essentials while exploring ' . e($activeCityName) . '. Sponsored links carry no extra cost to you.'
          : 'Bandingkan tarif hotel, tiket perjalanan, atau perlengkapan pilihan dari partner resmi saat merencanakan kunjungan ke ' . e($activeCityName) . '. Tanpa biaya tambahan bagi Anda.' ?></p>
      </div>
      <div class="city-partner-actions">
        <?php foreach ($cityAffList as $ca):
          $caPartner = (string)($ca['partner_name'] ?? 'Partner Resmi');
          $caLabel = affiliate_consistent_cta_label($ca, $lang);
        ?>
        <a class="btn btn-primary btn-sm" href="/partner/<?= (int)$ca['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($caPartner) ?>"><?= e($caLabel) ?> ↗</a>
        <?php endforeach; ?>
        <a class="btn btn-sm" href="#pasangIklanSorotan" data-open-monetize-modal="1"><?= $lang === 'en' ? 'Promote Your Property' : 'Promosikan Properti Anda' ?></a>
      </div>
    </aside>
    <?php endif; ?>

    <?php if (empty($properties)): ?>
      <div class="editorial-host-cta">
        <div class="editorial-host-copy">
          <span class="guide-meta"><?= $lang === 'en' ? 'Direct Host · 0% Fee' : 'Langsung Pemilik · 0% Komisi' ?></span>
          <h3><?= $lang === 'en' ? 'Own a Place Here? List It First' : 'Punya Kos atau Penginapan di Area Ini?' ?></h3>
          <p><?= $lang === 'en' ? 'List your boarding room, homestay, apartment, or villa in minutes. Guests chat your WhatsApp directly with zero commission.' : 'Pasang iklan kos, homestay, apartemen, atau vila dalam hitungan menit. Penyewa langsung chat WhatsApp Anda tanpa potongan komisi.' ?></p>
        </div>
        <div class="editorial-host-actions">
          <?php if (($minPrice > 0 || $maxPrice > 0) && $cat !== ''): ?>
            <a class="btn btn-primary" href="<?= e($buildLivingUrl(['cat' => ''])) ?>"><?= $lang === 'en' ? 'Check This Price in All Categories' : 'Cek Harga Ini di Semua Kategori' ?></a>
          <?php endif; ?>
          <a class="btn<?= ($minPrice > 0 || $maxPrice > 0) && $cat !== '' ? '' : ' btn-primary' ?>" href="/daftar" data-open-monetize-modal="1"><?= e(t('btn_first_post')) ?> →</a>
          <a class="btn" href="#destinasiNusantara"><?= $lang === 'en' ? 'See Popular Areas' : 'Lihat Area Populer' ?></a>
        </div>
      </div>
    <?php else: ?>
      <div id="compareBar" class="compare-bar hidden" role="region" aria-live="polite">
        <span><strong id="compareBarCount">0</strong> <?= e(t('compare_selected')) ?></span>
        <button type="button" id="openCompareModal" class="btn btn-primary btn-sm"><?= e(t('compare_btn')) ?></button>
        <button type="button" id="clearCompareBtn" class="btn btn-sm">Reset</button>
      </div>
      <div class="grid-3">
        <?php foreach ($properties as $p):
          $propUrl = '/properti/' . $p['slug'];
          $unitLabel = seo_unit_label((string)$p['price_unit']);
          $priceText = format_rupiah((int)$p['price_amount']) . '/' . $unitLabel;
          $locFacStr = prop_localized_field($p, 'facilities', $lang);
          $locTitle = prop_localized_field($p, 'title', $lang);
          $locLandmark = prop_localized_field($p, 'landmark', $lang);
          $facs = array_slice(array_filter(array_map('trim', explode(',', $locFacStr))), 0, 4);
          $catFallbackMap = [
            'kos' => '/assets/card-kos.webp',
            'apartemen' => '/assets/hero-apartemen-skyline.webp',
            'homestay' => '/assets/card-homestay.webp',
            'penginapan' => '/assets/hero-homestay-terrace.webp',
          ];
          $coverSrc = !empty($p['cover_photo']) ? '/' . ltrim((string)$p['cover_photo'], '/') : ($catFallbackMap[(string)($p['category'] ?? 'kos')] ?? '/assets/card-kos.webp');
        ?>
        <article class="card reveal<?= ((int)$p['is_featured'] === 1 && (string)($p['plan_tier'] ?? '') === 'pro') ? ' is-pro-card' : '' ?>"
          data-prop-card
          data-prop-id="<?= (int)$p['id'] ?>"
          data-cat="<?= e($p['category']) ?>"
          data-city="<?= e($p['city']) ?>"
          data-price="<?= (int)$p['price_amount'] ?>"
          data-featured="<?= (int)$p['is_featured'] ?>">
          <div class="card-media">
            <a href="<?= e($propUrl) ?>">
              <img src="<?= e($coverSrc) ?>" alt="<?= e($p['title']) ?>" loading="lazy" decoding="async" width="640" height="400">
            </a>
            <div class="card-badges">
              <span class="pill"><?= e(seo_category_label((string)$p['category'])) ?></span>
              <?php if ((int)$p['is_featured'] === 1 && (string)($p['plan_tier'] ?? '') === 'pro'): ?>
                <span class="pill pill-pro">Pro Video</span>
              <?php elseif ((int)$p['is_featured'] === 1): ?>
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
            <div class="card-loc"><?= e($p['city']) ?>, <?= e($p['province']) ?> · <?= e($locLandmark) ?></div>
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
            <div class="living-direct-note"><?= $lang === 'en' ? '0% fee · Direct host WhatsApp' : '0% komisi · Langsung WhatsApp pemilik' ?></div>
            <div class="card-foot" style="flex-wrap:wrap;gap:8px;">
              <div class="price"><?= e(format_rupiah((int)$p['price_amount'])) ?> <small>/ <?= e($unitLabel) ?></small></div>
              <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                <a class="btn btn-sm" href="<?= e($propUrl) ?>"><?= e(t('btn_detail')) ?></a>
                <?php if ($propPartnerOffer !== null): ?>
                <a class="btn btn-sm" href="/partner/<?= (int)$propPartnerOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$propPartnerOffer['partner_name']) ?>" aria-label="<?= e((string)$propPartnerOffer['partner_name'] . ' — ' . ($lang === 'en' ? 'Sponsored partner link' : 'Tautan partner resmi')) ?>"><?= e($propPartnerLbl) ?></a>
                <?php endif; ?>
              </div>
            </div>
            <div class="card-interact-bar" data-interact-key="<?= e('prop:' . (int)$p['id']) ?>" data-interact-title="<?= e((string)$p['title']) ?>" data-interact-url="<?= e($propUrl) ?>">
              <button type="button" class="ci-btn ci-like" data-ci-like aria-pressed="false" aria-label="<?= $lang === 'en' ? 'Like ' . e((string)$p['title']) : 'Sukai ' . e((string)$p['title']) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                <span class="ci-count" data-ci-likes>0</span>
              </button>
              <button type="button" class="ci-btn ci-comment" data-ci-comment aria-label="<?= $lang === 'en' ? 'Comments for ' . e((string)$p['title']) : 'Komentar untuk ' . e((string)$p['title']) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span class="ci-count" data-ci-comments>0</span>
              </button>
              <button type="button" class="ci-btn ci-share" data-ci-share aria-label="<?= $lang === 'en' ? 'Share ' . e((string)$p['title']) : 'Bagikan ' . e((string)$p['title']) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                <span><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></span>
              </button>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <?php if ($totalPages > 1):
        $buildPageUrl = static function (int $targetPage) use ($buildLivingUrl): string {
            $u = $buildLivingUrl([]);
            if ($targetPage <= 1) return $u;
            return $u . (str_contains($u, '?') ? '&' : '?') . 'page=' . $targetPage . '#katalogHunian';
        };
        $winStart = max(1, $page - 2);
        $winEnd = min($totalPages, $page + 2);
      ?>
      <nav class="vist-pagination" aria-label="<?= $lang === 'en' ? 'Catalog pagination' : 'Navigasi halaman katalog' ?>">
        <span class="vist-page-summary">
          <?= $lang === 'en'
            ? ('Page ' . number_format($page, 0, ',', '.') . ' of ' . number_format($totalPages, 0, ',', '.') . ' · ' . number_format($totalProperties, 0, ',', '.') . ' listings')
            : ('Halaman ' . number_format($page, 0, ',', '.') . ' dari ' . number_format($totalPages, 0, ',', '.') . ' · ' . number_format($totalProperties, 0, ',', '.') . ' hunian') ?>
        </span>
        <div class="vist-page-btns">
          <?php if ($page > 1): ?>
            <a class="btn btn-sm" href="<?= e($buildPageUrl($page - 1)) ?>" rel="prev">← <?= $lang === 'en' ? 'Prev' : 'Sebelumnya' ?></a>
          <?php endif; ?>
          <?php if ($winStart > 1): ?>
            <a class="btn btn-sm" href="<?= e($buildPageUrl(1)) ?>">1</a>
            <?php if ($winStart > 2): ?><span class="vist-page-dots">…</span><?php endif; ?>
          <?php endif; ?>
          <?php for ($pg = $winStart; $pg <= $winEnd; $pg++): ?>
            <a class="btn btn-sm<?= $pg === $page ? ' btn-primary' : '' ?>" href="<?= e($buildPageUrl($pg)) ?>"<?= $pg === $page ? ' aria-current="page"' : '' ?>><?= $pg ?></a>
          <?php endfor; ?>
          <?php if ($winEnd < $totalPages): ?>
            <?php if ($winEnd < $totalPages - 1): ?><span class="vist-page-dots">…</span><?php endif; ?>
            <a class="btn btn-sm" href="<?= e($buildPageUrl($totalPages)) ?>"><?= $totalPages ?></a>
          <?php endif; ?>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-sm" href="<?= e($buildPageUrl($page + 1)) ?>" rel="next"><?= $lang === 'en' ? 'Next' : 'Berikutnya' ?> →</a>
          <?php endif; ?>
        </div>
      </nav>
      <?php endif; ?>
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


  <section class="section reveal arch-section" id="archipelagoMapSection" aria-label="<?= $lang === 'en' ? 'Interactive Indonesian Archipelago Explorer' : 'Peta Eksplorasi Interaktif Nusantara' ?>">
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">02</span>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Interactive Map · 7 Regions' : 'Peta Wilayah · 7 Area Utama' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Pick a Region in Indonesia' : 'Pilih Wilayah Tujuan Anda' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Tap any pin on the map to preview the area and browse direct local hosts.' : 'Ketuk titik di peta untuk lihat gambaran area dan daftar tempat tinggalnya.' ?></p>
      </div>
    </div>
    <div class="arch-grid">
      <div class="arch-map-stage">
        <svg class="arch-svg" viewBox="0 0 800 320" role="group" aria-label="<?= $lang === 'en' ? 'Interactive flat map of Indonesia showing seven signature regions' : 'Peta flat interaktif Indonesia menampilkan tujuh kawasan utama' ?>">
          <defs>
            <linearGradient id="archLand" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#0F766E" stop-opacity="0.24"/>
              <stop offset="100%" stop-color="#0369A1" stop-opacity="0.34"/>
            </linearGradient>
          </defs>
          <g class="arch-gridlines" pointer-events="none" stroke="currentColor" stroke-opacity="0.06" stroke-width="1">
            <line x1="0" y1="80" x2="800" y2="80"/><line x1="0" y1="160" x2="800" y2="160"/><line x1="0" y1="240" x2="800" y2="240"/>
            <line x1="160" y1="0" x2="160" y2="320"/><line x1="320" y1="0" x2="320" y2="320"/><line x1="480" y1="0" x2="480" y2="320"/><line x1="640" y1="0" x2="640" y2="320"/>
          </g>
          <g class="arch-islands" pointer-events="none" fill="url(#archLand)" stroke="#0F766E" stroke-opacity="0.52" stroke-width="0.95" stroke-linejoin="round" stroke-linecap="round">
            <path d="M69.5 95.6L78.7 104.6L77.0 111.1L74.8 110.6L73.5 106.8L70.3 105.0L65.1 97.4L67.8 97.4Z M98.4 148.5L93.0 145.8L89.4 139.2L90.6 135.6L94.7 135.3L100.0 146.1L100.1 147.8Z M378.1 253.0L374.9 260.7L376.0 261.8L370.5 262.2L364.4 260.2L367.9 259.5L367.6 254.6L373.1 250.9Z M357.9 250.1L362.0 254.1L356.1 257.4L353.0 261.2L351.6 256.8L344.6 253.7L342.2 250.3L349.8 250.6L353.2 248.7Z M205.9 144.1L213.1 159.4L220.3 161.1L217.1 166.3L217.9 169.1L207.3 165.2L203.9 154.9L193.5 152.7L197.3 149.0L198.7 145.2L200.7 144.5L202.5 147.7L202.8 144.6Z M481.1 192.7L481.3 197.0L479.1 195.8L477.8 202.0L480.6 203.4L481.2 205.1L477.7 206.3L475.2 210.5L472.6 210.4L471.6 207.6L474.5 203.2L475.9 193.7L479.4 190.0Z M472.6 204.1L471.3 206.0L466.8 204.9L468.6 200.9L468.2 196.1L473.5 193.7L474.4 198.8L472.1 202.0Z M244.2 61.3L240.8 61.1L243.1 59.4L240.6 58.7L239.2 56.7L243.1 52.9L245.4 56.6Z M243.8 165.2L240.1 171.6L236.9 169.3L233.0 171.3L232.2 166.7L233.9 161.0L236.6 160.5L242.6 163.1Z M675.6 130.5L683.7 131.7L691.4 137.6L688.0 139.5L684.0 138.9L681.4 133.3L679.8 134.2L676.3 132.4Z M677.0 145.5L688.6 146.5L699.6 148.8L689.0 150.3L677.2 146.7Z M602.7 120.2L610.1 122.5L611.1 124.8L609.2 126.1L605.8 125.9L599.7 121.5L601.9 124.8L604.1 125.6L604.1 126.8L601.7 127.2L600.8 124.9L598.6 126.0L597.7 124.4L593.6 123.5L595.6 121.3Z M565.1 87.4L562.6 87.7L561.4 83.5L563.2 80.8L567.5 78.7L568.9 80.7L567.8 84.7Z M560.3 146.6L550.9 147.7L548.3 145.5L552.3 141.4Z M526.9 159.2L523.9 153.2L524.8 151.6L525.9 152.2Z M516.3 149.5L531.3 149.2L517.7 151.1Z M500.8 146.6L513.1 147.4L515.1 150.1L500.8 152.1L499.4 149.8Z M610.9 247.6L607.5 247.6L607.9 242.6L616.0 233.5L617.4 234.8L616.0 235.9L616.7 238.7L615.7 241.7Z M535.8 240.8L539.0 243.5L535.2 244.6L533.6 246.8L526.7 245.8L522.8 247.4L525.6 242.3L529.4 243.0Z M503.3 249.9L503.7 250.8L510.9 250.5L512.2 252.8L500.2 254.2L501.0 250.5Z M605.7 141.1L602.2 140.1L600.5 135.4L606.2 134.8Z M50.1 35.8L72.6 37.2L83.8 49.8L84.7 54.9L107.4 69.4L120.0 85.3L125.8 89.1L124.9 84.4L128.4 84.2L135.2 93.2L140.1 94.3L143.9 97.2L149.8 106.7L157.1 108.7L160.0 110.9L159.6 113.5L152.3 116.7L157.8 115.7L164.9 112.0L170.2 115.5L172.0 119.4L166.3 123.2L166.0 125.9L167.6 127.6L166.5 129.3L171.0 134.3L181.2 136.7L183.7 149.1L188.9 153.5L188.6 155.7L185.7 158.9L185.8 161.5L190.9 157.9L197.7 158.1L200.6 159.9L208.0 169.6L204.8 177.7L206.2 181.2L204.6 186.5L205.5 200.0L203.3 212.9L201.2 212.6L196.9 208.6L192.7 211.7L185.6 208.1L186.3 214.0L185.0 214.2L172.7 201.1L152.1 186.3L145.6 177.5L136.8 170.6L125.9 156.0L125.3 151.0L116.6 133.3L109.5 125.1L106.4 119.4L98.3 114.5L92.5 96.3L89.3 90.4L75.0 82.6L73.3 74.8L70.1 72.7L63.4 63.2L55.0 59.3L41.2 45.8L35.3 35.9L35.6 31.5L42.0 30.7Z M474.8 257.4L456.7 262.0L453.0 260.6L451.6 262.2L446.9 262.5L439.2 260.4L432.3 260.0L429.0 261.3L427.4 258.7L428.4 254.3L440.1 251.5L453.4 256.8L461.8 254.9L467.4 257.6L475.8 252.5L476.9 251.2L474.4 250.6L476.9 249.3L478.3 252.9L475.2 255.3Z M429.5 268.4L435.1 273.9L439.3 275.0L442.9 278.8L443.2 281.2L437.4 284.2L434.5 283.4L424.1 275.9L415.8 274.8L413.8 271.8L419.2 269.4L427.2 269.6Z M402.4 252.7L408.3 252.1L409.9 254.2L410.5 252.9L413.3 252.4L416.5 258.3L414.6 259.6L410.4 259.4L411.8 260.9L406.2 261.3L404.6 258.4L401.6 261.0L383.6 265.1L379.2 263.7L380.0 256.1L385.2 253.5L391.6 254.4L395.5 259.0L398.1 259.2L402.3 257.1L395.6 253.1L394.6 250.0L400.4 249.6Z M513.8 96.2L501.0 112.6L490.2 115.3L482.5 114.9L478.2 112.3L446.6 113.1L439.6 111.7L436.0 113.0L433.5 115.9L430.6 123.3L431.4 129.0L434.3 134.0L438.7 136.7L441.1 142.0L446.9 142.6L448.7 141.5L455.5 133.3L461.8 135.0L466.8 132.2L476.5 132.2L475.5 130.6L481.0 129.2L484.3 130.5L485.1 132.5L484.2 136.1L479.0 134.0L476.7 134.5L466.3 144.9L460.0 147.1L456.7 150.3L452.0 150.1L455.5 154.4L458.6 155.9L463.6 164.0L466.9 166.5L468.6 171.1L466.3 177.8L471.5 182.0L473.3 185.2L475.8 184.9L476.2 190.1L473.8 189.3L473.8 190.4L464.1 192.5L462.9 197.1L455.7 196.0L454.1 193.1L456.2 185.4L444.6 176.2L447.2 170.6L447.2 164.0L444.4 162.3L440.8 162.6L434.6 167.1L437.4 179.2L436.2 185.3L437.1 193.7L434.9 202.1L437.3 209.2L429.6 209.0L425.9 210.9L423.4 209.6L420.2 204.8L423.9 192.2L424.4 184.4L421.9 176.1L420.3 175.3L414.4 176.5L412.4 174.3L411.0 163.5L415.9 159.7L417.2 154.2L419.6 150.9L419.4 142.6L422.6 134.6L425.8 131.0L427.9 133.9L426.0 121.5L428.3 119.5L427.4 116.3L429.0 113.0L434.7 104.7L437.0 106.6L440.0 106.5L444.2 100.2L447.7 99.0L452.8 100.3L455.8 103.1L469.2 103.9L475.6 106.7L479.3 105.1L493.1 106.6L502.7 100.5L503.7 97.9L506.7 96.7L509.3 93.5L511.9 93.3Z M224.0 214.2L233.9 219.2L244.4 220.3L250.0 228.4L277.8 230.9L284.4 222.5L286.5 222.7L289.9 226.7L295.6 226.1L304.3 230.0L311.5 230.5L313.3 235.2L315.6 236.5L315.6 240.5L319.1 242.2L326.8 243.2L335.9 241.8L341.3 244.3L341.0 254.1L344.1 259.9L322.9 252.2L313.7 254.2L295.1 252.5L280.7 250.0L271.7 245.9L259.6 242.9L251.0 242.3L246.4 244.4L237.9 243.2L227.8 239.2L214.6 237.6L213.9 235.5L215.6 232.5L210.5 230.5L195.4 229.1L197.3 226.3L199.1 228.2L201.8 223.2L203.9 223.0L205.2 217.6L208.5 214.4L220.5 217.3L223.4 215.9Z M265.1 87.8L263.7 89.9L265.5 94.4L279.1 106.4L288.6 103.4L299.9 104.0L304.2 101.9L305.9 97.2L310.5 95.3L318.0 95.2L319.0 97.3L328.8 100.4L333.2 97.3L343.0 97.0L348.0 88.6L347.3 84.3L353.6 79.9L352.0 78.2L352.6 74.0L354.7 71.9L358.0 71.8L359.8 65.2L359.8 57.4L361.6 53.3L364.5 50.8L367.0 51.8L370.4 50.6L384.2 51.0L391.8 53.7L390.0 55.2L395.0 61.3L392.6 62.2L390.7 60.7L389.8 62.3L383.5 62.4L388.1 65.5L388.2 69.2L392.3 71.3L392.8 73.1L391.7 73.5L393.7 74.1L392.8 75.1L395.1 76.4L399.6 83.2L395.2 87.8L414.2 104.5L412.8 106.0L407.1 107.2L401.7 106.2L397.1 102.6L398.0 106.0L394.5 108.5L390.9 116.4L390.0 125.3L391.6 132.4L386.4 134.9L381.2 139.6L379.4 139.0L378.5 136.8L378.7 141.3L371.1 148.6L373.4 148.6L373.9 150.8L371.7 154.2L375.1 155.3L375.7 156.8L375.1 160.1L371.7 160.8L372.7 161.2L371.9 166.4L369.3 166.9L370.8 170.0L367.6 173.5L366.0 177.4L345.9 186.6L343.2 173.9L341.9 175.6L340.3 175.0L340.3 171.7L338.6 173.7L336.1 172.4L330.1 175.2L328.6 171.1L324.3 171.9L319.4 166.9L318.4 170.9L315.0 173.1L312.5 174.3L307.5 173.1L300.7 176.7L300.1 168.9L298.1 166.2L297.0 167.6L292.8 166.9L285.9 169.1L284.3 167.9L285.4 166.5L282.3 168.3L280.2 166.2L275.1 167.4L272.6 152.0L270.4 149.8L271.6 144.5L270.8 140.5L267.7 136.3L259.2 133.0L261.1 130.3L257.0 126.4L259.2 119.6L254.2 114.5L253.8 105.6L254.5 102.1L257.2 100.2L255.3 100.4L256.3 96.3L261.1 89.5Z M553.6 106.6L556.0 106.9L557.4 103.5L560.5 101.7L561.5 97.8L568.9 95.1L569.1 102.5L562.7 106.2L562.1 108.4L567.6 111.4L568.9 114.4L572.2 116.7L557.6 112.6L556.1 115.4L557.6 124.1L564.7 134.4L558.6 131.4L553.0 124.0L553.3 115.5L550.5 110.4L551.7 106.6L548.8 102.0L552.0 90.8L558.5 85.1L556.1 90.9L558.1 93.0L558.1 98.9L552.4 104.0Z M581.6 164.5L589.5 167.6L595.8 167.8L598.9 170.0L600.5 174.2L603.5 177.0L602.6 181.6L587.3 173.2L582.0 173.2L581.3 175.2L571.7 171.7L566.1 175.1L560.0 170.5L556.4 175.9L556.0 171.5L561.1 165.8L573.7 165.2L576.6 166.9Z M539.8 169.3L545.6 174.2L545.6 178.0L537.0 181.1L529.5 177.6L526.9 174.7L527.4 169.6Z M508.9 262.6L509.1 264.4L512.5 264.2L511.7 266.6L509.5 267.0L511.2 271.7L509.5 274.2L501.0 281.9L491.9 285.0L488.5 284.5L488.0 282.9L489.6 280.8L487.6 279.0L489.5 273.4L494.7 269.0L496.0 270.3L499.3 270.2L501.2 266.6Z M665.4 211.1L664.9 220.5L663.7 221.6L660.6 221.1L656.0 216.8L658.3 215.9L659.0 213.1L656.8 211.1L659.0 211.2L662.6 206.6Z M662.1 222.8L658.7 229.3L656.7 230.2L655.0 229.0L655.2 223.3L656.6 223.1L655.5 222.6L655.4 218.8Z M729.8 248.6L722.0 254.1L711.7 253.8L718.6 240.7L722.0 238.7L729.5 237.9L733.0 242.8Z M764.7 161.7L764.7 221.3L762.9 227.6L764.7 230.2L764.7 265.5L749.2 250.7L751.0 246.4L748.1 249.2L739.4 250.6L737.2 247.3L731.5 251.4L730.9 249.9L734.6 241.1L729.2 235.7L731.1 234.9L734.2 235.3L736.0 234.7L730.8 233.9L726.9 230.7L731.1 229.4L724.3 221.2L722.0 214.9L723.2 213.3L720.5 212.7L722.7 210.6L718.7 211.1L718.2 207.2L705.8 199.0L704.5 199.7L695.3 196.9L685.1 192.3L672.6 191.1L664.4 185.1L664.8 183.2L667.7 182.9L657.8 183.0L655.9 180.6L653.1 181.0L648.4 175.6L648.7 171.9L651.0 168.8L648.8 169.3L648.0 173.8L645.8 174.5L644.0 182.3L641.6 184.9L636.2 184.8L633.7 179.2L635.5 176.7L633.6 172.6L627.2 167.6L622.5 166.6L621.2 164.6L625.3 162.9L633.2 164.6L638.1 159.8L640.6 159.0L648.7 162.0L649.6 159.2L652.0 158.2L651.9 156.9L650.2 156.7L652.3 153.6L637.0 156.4L626.6 155.9L622.0 151.9L620.5 145.0L610.4 142.3L605.7 142.8L608.8 138.7L609.8 133.8L618.5 131.4L627.9 125.8L635.3 126.8L645.1 131.7L653.1 132.0L655.3 133.6L654.7 136.1L657.7 141.9L655.2 147.6L656.6 156.9L660.9 165.3L661.2 161.3L663.5 160.6L664.7 166.9L667.0 166.5L667.7 171.3L673.5 173.8L677.2 173.4L683.2 167.9L685.6 163.7L689.3 161.3L691.6 156.4L702.5 153.7L704.1 152.4L703.3 149.5L714.2 143.8L727.6 148.7L745.8 157.6L759.1 159.1L761.1 161.7Z M731.5 253.8L726.7 253.6L726.3 252.6L730.0 250.4Z M137.8 86.2L139.9 89.2L139.1 91.6L135.6 92.5L134.2 87.9Z M150.4 104.4L148.0 103.0L147.6 97.9L150.6 100.5Z M151.4 96.9L151.5 98.9L144.8 96.3L143.9 94.5Z M159.9 108.2L151.4 106.5L151.6 102.8L152.3 102.1L159.5 106.4Z M162.1 106.3L154.7 103.3L155.1 101.7L159.5 103.1Z M164.0 111.5L161.7 111.4L162.5 109.0L164.2 110.4Z M175.8 101.3L177.7 101.6L176.5 104.4L174.4 103.1Z M184.8 100.8L186.0 103.4L184.6 106.9L182.3 104.9L182.4 103.4L179.4 104.0L181.2 101.3Z M187.8 122.9L188.9 122.4L191.5 124.6L190.0 125.3L182.6 123.2L184.1 119.9Z M183.0 125.5L184.8 127.6L181.2 130.6L179.5 127.5Z M171.2 125.7L169.2 126.2L166.8 125.8L168.2 123.8Z M266.4 139.0L262.5 140.5L262.7 135.8L267.0 136.7Z M332.3 233.4L320.9 235.3L314.5 232.9L316.8 230.1L319.9 229.8L334.4 229.7L336.0 231.1Z M669.4 136.6L667.3 137.9L666.7 135.7L667.7 135.1Z M546.0 128.0L543.9 128.4L544.0 124.6L546.6 124.7Z M551.0 125.2L552.8 127.6L551.6 129.9L556.0 133.0L554.1 134.2L551.9 132.3L549.3 133.0L549.4 130.4L546.8 128.1L547.2 125.5L549.2 126.6Z M639.5 209.0L635.1 215.6L639.8 204.9Z M634.5 213.4L633.5 214.9L632.5 214.4L631.7 209.5Z M562.3 178.7L557.6 180.2L556.7 179.1L563.2 176.2Z M539.0 55.9L537.3 55.3L539.0 52.3L537.5 50.9L538.1 47.7L540.7 51.8Z M520.6 65.4L518.3 65.0L517.6 60.6L518.8 61.6Z M608.5 249.7L602.1 253.2L606.0 249.1Z M587.2 246.9L585.2 248.3L583.3 246.3L583.6 244.5L586.8 244.8Z M555.1 249.2L559.5 249.8L559.8 250.4L558.3 251.7L555.1 250.7Z M595.4 147.1L596.5 151.6L593.7 152.8L588.0 151.8L585.6 149.9Z M149.4 207.4L148.1 207.5L145.3 205.0L149.5 205.7Z M118.9 168.0L119.1 173.2L114.9 167.7L114.8 164.5Z M114.9 162.8L111.9 165.1L111.5 160.4Z M109.2 157.5L105.4 156.1L104.9 152.4L106.7 153.0Z M87.1 128.6L84.7 128.6L86.6 123.7L85.0 120.2L86.4 120.4L88.5 124.2Z M55.3 82.5L44.9 77.8L43.4 75.1L44.9 73.7L46.3 74.1L54.6 80.1Z M463.0 206.8L462.0 207.2L459.2 203.9L460.9 201.0L462.9 202.4Z M481.6 138.8L482.0 142.3L485.2 139.8L486.9 141.5L486.4 143.2L484.1 144.2L482.6 143.0L481.0 145.9L480.6 140.9L476.5 145.4L475.2 143.0L476.8 139.0Z M460.1 126.6L460.4 128.1L456.8 128.5L458.3 126.6Z M439.2 215.3L438.2 223.2L438.0 212.2Z M359.4 230.7L354.2 230.9L354.6 229.5L357.3 229.1Z M371.5 181.8L368.2 184.7L367.6 184.0L367.7 175.2L371.0 171.9Z M477.4 294.0L475.5 293.8L475.8 291.6L484.1 287.1L484.9 289.9Z M498.7 252.9L496.5 256.1L493.0 254.8L498.0 250.9Z M493.0 252.0L490.7 252.4L487.0 256.7L481.9 256.1L485.8 252.8L484.5 252.1L487.8 252.3L490.6 250.7Z M483.6 251.9L483.0 254.0L478.6 253.9L481.7 251.4Z M487.7 147.3L485.9 146.9L486.6 144.1L488.0 146.1Z M482.1 185.7L479.4 187.5L477.7 184.4L481.6 183.8Z M421.9 259.4L420.6 259.4L421.6 254.5L423.4 255.9Z M392.9 53.7L396.7 53.4L397.3 55.5L394.3 56.3Z M391.5 253.5L390.4 253.2L390.4 250.6L393.2 250.0Z M604.2 132.5L603.0 133.9L596.2 134.9L597.5 133.4Z"/>
          </g>
          <g class="arch-routes" pointer-events="none" fill="none" stroke="#0F766E" stroke-opacity="0.34" stroke-width="1.25" stroke-dasharray="4 5" stroke-linecap="round">
            <path d="M97.3 85.1 Q159.1 170.1 220.9 219.1"/>
            <path d="M220.9 219.1 Q248.9 221.8 276.8 244.4"/>
            <path d="M276.8 244.4 Q315.3 259.3 353.8 254.2"/>
            <path d="M353.8 254.2 Q391.1 264.8 428.5 255.4"/>
            <path d="M353.8 254.2 Q393.7 198.6 433.6 171.1"/>
            <path d="M433.6 171.1 Q515.7 132.1 597.8 129.1"/>
            <path d="M428.5 255.4 Q513.1 208.2 597.8 129.1"/>
          </g>
          <g class="arch-pins">
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Sumatra" data-arch-id="sumatra" transform="translate(97.3,85.1)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="16" y="4">Sumatra</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Jakarta" data-arch-id="jakarta" transform="translate(220.9,219.1)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="-8" y="-14">Jakarta</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Yogyakarta" data-arch-id="jogja" transform="translate(276.8,244.4)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="-26" y="24">Yogyakarta</text>
            </g>
            <g class="arch-pin is-active" tabindex="0" role="button" aria-pressed="true" aria-label="Bali" data-arch-id="bali" transform="translate(353.8,254.2)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="16"/><circle class="arch-dot" r="6"/>
              <text x="0" y="26">Bali</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Labuan Bajo" data-arch-id="komodo" transform="translate(428.5,255.4)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="14" y="24">Labuan Bajo</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Sulawesi" data-arch-id="sulawesi" transform="translate(433.6,171.1)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="16" y="4">Sulawesi</text>
            </g>
            <g class="arch-pin" tabindex="0" role="button" aria-pressed="false" aria-label="Raja Ampat" data-arch-id="papua" transform="translate(597.8,129.1)">
              <circle class="arch-hit" r="22" fill="transparent"/><circle class="arch-pulse" r="14"/><circle class="arch-dot" r="5.5"/>
              <text x="16" y="-10">Raja Ampat</text>
            </g>
          </g>
        </svg>
        <div class="arch-pills" role="group" aria-label="<?= $lang === 'en' ? 'Select Indonesian region' : 'Pilih kawasan Indonesia' ?>">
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
        <h3 class="arch-title" id="archTitle"><?= $lang === 'en' ? 'Bali: Ubud Terraces & Coastal Villas' : 'Bali: Vila Tropis Ubud & Pesisir Selatan' ?></h3>
        <p class="arch-desc" id="archDesc"><?= $lang === 'en' ? 'Homestays by the rice fields in Ubud and coastal villas in Canggu and Uluwatu. Message local hosts directly with 0% commission.' : 'Homestay di pinggir sawah Ubud sampai vila pantai di Canggu dan Uluwatu, langsung chat pemilik tanpa komisi.' ?></p>
        <div class="arch-meta-row">
          <div><small><?= $lang === 'en' ? 'Best For' : 'Cocok Untuk' ?></small><strong id="archBest"><?= $lang === 'en' ? 'Villas, Homestays & Remote Work' : 'Vila, Homestay & Workation' ?></strong></div>
          <div><small><?= $lang === 'en' ? 'Typical Range' : 'Kisaran Tarif' ?></small><strong id="archRate"><?= $lang === 'en' ? 'Rp 350K – Rp 1.8M / night' : 'Rp350 rb – Rp1,8 jt / malam' ?></strong></div>
        </div>
        <a class="btn btn-primary" id="archCta" href="/lokasi/bali"><?= $lang === 'en' ? 'See Bali Stays →' : 'Lihat Unit di Bali →' ?></a>
      </aside>
    </div>
  </section>

  <?php
$destPartnerOffer = null;
$destPartnerLabel = $lang === 'en' ? 'Partner Tickets ↗' : 'Tiket & Promo Partner ↗';
if (!empty($affiliateOffers)) {
    if ($isLivingTab) {
        foreach ($affiliateOffers as $candAff) {
            $candCat = affiliate_effective_category($candAff);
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
            $candCat = affiliate_effective_category($candAff);
            if (in_array($candCat, ['bus', 'pesawat', 'kereta', 'hotel', 'atraksi', 'sewa-mobil', 'attractions', 'wisata', 'flight', 'train', 'transport'], true)) {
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

<?php if ($liveGpsEnabled && ($isAllTab || $isTravelTab)):
  $gpsTitle = trim((string)($uiCardSettings['live_gps_title'] ?? ''));
  if ($gpsTitle === '') {
      $gpsTitle = $lang === 'en' ? 'Nearby Spots Around You (Live GPS)' : 'Wisata Sekitar Posisimu Saat Ini';
  }
  $gpsSub = trim((string)($uiCardSettings['live_gps_sub'] ?? ''));
  if ($gpsSub === '') {
      $gpsSub = $lang === 'en'
        ? 'Tap once to discover real attractions within ' . $liveGpsRadiusKm . ' km of your phone and sort VIST destinations by distance. Coordinates stay in your browser and are never stored.'
        : 'Tekan sekali untuk melihat tempat wisata nyata dalam radius ' . $liveGpsRadiusKm . ' km dari lokasi Anda sekaligus mengurutkan destinasi VIST terdekat. Lokasi diproses di browser saja, tidak disimpan di server.';
  }
?>
<section class="section reveal live-gps-section" id="wisataSekitarGps"<?= $sectionThemeAttr ?> data-gps-radius="<?= (int)$liveGpsRadiusKm ?>" data-lang="<?= e($lang) ?>" aria-labelledby="liveGpsHeading">
  <div class="live-gps-shell">
    <div class="live-gps-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Live GPS · Privacy First' : 'Live GPS · Privasi Aman' ?></span>
        <h2 class="section-title" id="liveGpsHeading"><?= e($gpsTitle) ?></h2>
        <p class="section-sub"><?= e($gpsSub) ?></p>
      </div>
      <div class="live-gps-actions">
        <button type="button" id="liveGpsTriggerBtn" class="btn btn-primary live-gps-btn">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/><circle cx="12" cy="12" r="7"/></svg>
          <span><?= $lang === 'en' ? 'Find Spots Near Me' : 'Cari Wisata Sekitar Saya' ?></span>
        </button>
      </div>
    </div>
    <p class="live-gps-status" id="liveGpsStatus" aria-live="polite"></p>
    <div class="live-gps-results hidden" id="liveGpsResults">
      <div class="live-gps-subhead">
        <h3><?= $lang === 'en' ? 'Real Places Within ' . $liveGpsRadiusKm . ' km' : 'Titik Wisata Nyata dalam Radius ' . $liveGpsRadiusKm . ' km' ?></h3>
        <span class="live-gps-osm-note"><?= $lang === 'en' ? 'Map data © OpenStreetMap contributors (ODbL)' : 'Data peta © Kontributor OpenStreetMap (ODbL)' ?></span>
      </div>
      <div class="live-gps-grid" id="liveGpsGrid"></div>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section reveal" id="destinasiNusantara"<?= $sectionThemeAttr ?>>
    <div class="section-head">
      <div>
          <span class="pill pill-ok" style="margin-bottom:8px;"><?= e($recPack['pill']) ?></span>
        <h2 class="section-title"><?= e($recPack['title']) ?></h2>
        <p class="section-sub"><?= e($recPack['sub']) ?></p>
      </div>
      <button type="button" id="destShuffleBtn" class="btn btn-sm btn-surprise"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg><span><?= $isLivingTab ? ($lang === 'en' ? 'Random Area' : 'Acak Kawasan') : ($lang === 'en' ? 'Surprise Destination' : 'Acak Destinasi') ?></span></button>
    </div>

    <?php if ($holidayGreeting !== ''): ?>
    <div class="holiday-greeting-bar" role="note" aria-label="<?= e($holidayGreeting) ?>">
      <span class="holiday-greeting-dot" aria-hidden="true">✦</span>
      <span><?= e($holidayGreeting) ?></span>
    </div>
    <?php endif; ?>
    <div class="chip-row" id="destRegionTabs" style="margin-bottom:18px;">
      <?php foreach ($recPack['tabs'] as $ti => $tb): ?>
        <button type="button" class="chip <?= $ti === 0 ? 'active' : '' ?>" data-region-filter="<?= e($tb['key']) ?>"><?= e($tb['label']) ?></button>
      <?php endforeach; ?>
    </div>

    <div class="grid-3 m-rail" id="destGrid" data-mobile-carousel="auto">
      <?php $destFresh = array_values(array_filter($recPack['items'], static function(array $x) use ($storyShownSlugs): bool {
          $k = strtolower((string)($x['photo'] ?? $x['city_slug'] ?? ''));
          return $k === '' || empty($storyShownSlugs[$k]);
      }));
      $destDisplay = count($destFresh) >= 4 ? array_slice($destFresh, 0, 6) : array_slice($recPack['items'], 0, 6);
      foreach ($destDisplay as $dIdx => $sp):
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
      <article class="guide-card dest-card" data-region="<?= e($sp['region']) ?>" data-lat="<?= e((string)$sp['lat']) ?>" data-lon="<?= e((string)$sp['lon']) ?>" data-name="<?= e((string)$sp['name']) ?>" data-city="<?= e((string)$sp['city']) ?>" data-province="<?= e((string)$sp['province']) ?>" data-photo="/assets/dest/<?= e($photoSlug) ?>.webp" data-stay-href="<?= e($stayHref) ?>">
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
          <div class="card-interact-bar" data-interact-key="<?= e('dest:' . (string)$sp['city_slug'] . ':' . $photoSlug) ?>" data-interact-title="<?= e((string)$sp['name']) ?>" data-interact-url="<?= e($stayHref) ?>">
            <button type="button" class="ci-btn ci-like" data-ci-like aria-pressed="false" aria-label="<?= $lang === 'en' ? 'Like ' . e((string)$sp['name']) : 'Sukai ' . e((string)$sp['name']) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
              <span class="ci-count" data-ci-likes>0</span>
            </button>
            <button type="button" class="ci-btn ci-comment" data-ci-comment aria-label="<?= $lang === 'en' ? 'Comments for ' . e((string)$sp['name']) : 'Komentar untuk ' . e((string)$sp['name']) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              <span class="ci-count" data-ci-comments>0</span>
            </button>
            <button type="button" class="ci-btn ci-share" data-ci-share aria-label="<?= $lang === 'en' ? 'Share ' . e((string)$sp['name']) : 'Bagikan ' . e((string)$sp['name']) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
              <span><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></span>
            </button>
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

  <?php if ($isTravelTab || $isAllTab):
    $topW = $autoSpotlights['wisata'] ?? null;
    $topWHits = (int)($autoSpotlights['wisata_hits'] ?? 0);
    $isPancohTop = ($topW === null || (string)($topW['photo'] ?? '') === 'pancoh-sleman' || (string)($topW['city_slug'] ?? '') === 'sleman');
  ?>
  <details class="section reveal" id="sorotanPancoh"<?= $sectionThemeAttr ?> style="border:1px solid var(--line);border-radius:18px;padding:16px 20px;background:var(--surface);"><summary style="cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:12px;font-weight:700;font-size:1.05rem;color:var(--ink);"><span><?= $lang === 'en' ? '✦ Featured Tourism Village Spotlight' : '✦ Buka Sorotan Desa Wisata Pilihan' ?></span><span class="btn btn-sm"><?= $lang === 'en' ? 'Expand' : 'Lihat Sorotan' ?></span></summary><div style="margin-top:18px;">
  <?php if (!$isPancohTop && is_array($topW)):
    $twName = (string)($topW['name'] ?? 'Destinasi Populer');
    $twCity = (string)($topW['city'] ?? '');
    $twProv = (string)($topW['province'] ?? '');
    $twSlug = (string)($topW['city_slug'] ?? '');
    $twPhotoSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower((string)($topW['photo'] ?? 'danau-toba'))) ?: 'danau-toba';
    $twPhoto = '/assets/dest/' . $twPhotoSlug . '.webp';
    $twDesc = $lang === 'en' ? (string)($topW['desc_en'] ?? $topW['desc_id'] ?? '') : (string)($topW['desc_id'] ?? '');
    $twLand = (string)($topW['landmark'] ?? '');
    $twSeason = $lang === 'en' ? (string)($topW['season_en'] ?? '') : (string)($topW['season_id'] ?? '');
    $twAccess = $lang === 'en' ? (string)($topW['access_en'] ?? '') : (string)($topW['access_id'] ?? '');
    $twKey = 'dest:' . ($twSlug !== '' ? strtolower($twSlug) . ':' . $twPhotoSlug : $twPhotoSlug);
    $twUrl = $twSlug !== '' ? '/lokasi/' . rawurlencode($twSlug) : '/#destinasiNusantara';
  ?>
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Most Visited Destination Spotlight' : 'Sorotan Wisata Paling Banyak Dikunjungi' ?><?= $topWHits > 0 ? ' · ' . number_format($topWHits, 0, ',', '.') . ($lang === 'en' ? ' visits' : ' kunjungan') : '' ?></span>
        <h2 class="section-title" id="pancohHeading"><?= e($twName) ?></h2>
        <p class="section-sub"><?= e($twCity) ?><?= $twProv !== '' ? ', ' . e($twProv) : '' ?></p>
      </div>
    </div>
    <div class="pancoh-spotlight-grid">
      <div class="pancoh-media-col">
        <figure class="pancoh-photo-card ptz-stage" data-ptz-stage="1">
          <img class="ptz-img" src="<?= e($twPhoto) ?>" alt="<?= e($twName) ?>" width="1020" height="612" loading="lazy" decoding="async" draggable="false">
          <div class="ptz-controls" role="group" aria-label="<?= $lang === 'en' ? 'Image zoom controls' : 'Kontrol perbesar gambar' ?>">
            <button type="button" class="ptz-btn" data-ptz-out aria-label="<?= $lang === 'en' ? 'Zoom out' : 'Perkecil' ?>">−</button>
            <button type="button" class="ptz-btn ptz-reset" data-ptz-reset aria-label="<?= $lang === 'en' ? 'Reset zoom' : 'Ukuran normal' ?>">1×</button>
            <button type="button" class="ptz-btn" data-ptz-in aria-label="<?= $lang === 'en' ? 'Zoom in' : 'Perbesar' ?>">+</button>
            <button type="button" class="ptz-btn" data-ptz-full aria-label="<?= $lang === 'en' ? 'Full screen view' : 'Layar penuh' ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg></button>
          </div>
          <figcaption class="pancoh-photo-cap">
            <span><?= e($twCity) ?><?= $twProv !== '' ? ', ' . e($twProv) : '' ?></span>
            <span class="pancoh-rating-pill"><?= $lang === 'en' ? 'Top Visited' : 'Paling Ramai' ?></span>
          </figcaption>
        </figure>
      </div>
      <div class="pancoh-copy-col">
        <p class="pancoh-lead"><?= e($twDesc) ?></p>
        <div class="pancoh-facts-grid">
          <?php if ($twLand !== ''): ?><div class="pancoh-fact"><span class="pancoh-fact-k"><?= $lang === 'en' ? 'Highlights' : 'Daya Tarik' ?></span><strong class="pancoh-fact-v"><?= e($twLand) ?></strong></div><?php endif; ?>
          <?php if ($twSeason !== ''): ?><div class="pancoh-fact"><span class="pancoh-fact-k"><?= $lang === 'en' ? 'Best Time' : 'Waktu Terbaik' ?></span><strong class="pancoh-fact-v"><?= e($twSeason) ?></strong></div><?php endif; ?>
          <?php if ($twAccess !== ''): ?><div class="pancoh-fact"><span class="pancoh-fact-k"><?= $lang === 'en' ? 'Access' : 'Akses' ?></span><strong class="pancoh-fact-v"><?= e($twAccess) ?></strong></div><?php endif; ?>
        </div>
        <div class="pancoh-cta-row">
          <a class="btn btn-primary" href="<?= e($twUrl) ?>"><?= $lang === 'en' ? 'Explore Stays Nearby' : 'Lihat Penginapan Sekitar' ?></a>
          <a class="btn" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($twName . ' ' . $twCity) ?>" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Open Google Maps ↗' : 'Buka Google Maps ↗' ?></a>
        </div>
        <div class="card-interact-bar" data-interact-key="<?= e($twKey) ?>" data-interact-title="<?= e($twName) ?>" data-interact-url="<?= e($twUrl) ?>">
          <button type="button" class="ci-btn ci-like" data-ci-like aria-pressed="false" aria-label="Sukai <?= e($twName) ?>">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
            <span class="ci-count" data-ci-likes>0</span>
          </button>
          <button type="button" class="ci-btn ci-comment" data-ci-comment aria-label="Komentar untuk <?= e($twName) ?>">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span class="ci-count" data-ci-comments>0</span>
          </button>
          <button type="button" class="ci-btn ci-share" data-ci-share aria-label="Bagikan <?= e($twName) ?>">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
            <span><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></span>
          </button>
        </div>
      </div>
    </div>
  <?php else: ?>
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Most Visited Spotlight · Sleman' : 'Sorotan Wisata Paling Ramai · Sleman, DIY' ?><?= $topWHits > 0 ? ' · ' . number_format($topWHits, 0, ',', '.') . ($lang === 'en' ? ' visits' : ' kunjungan') : '' ?></span>
        <h2 class="section-title" id="pancohHeading"><?= $lang === 'en' ? 'Desa Ekowisata Pancoh, Living with Merapi’s Rhythm' : 'Desa Ekowisata Pancoh, Lereng Merapi yang Hidup Bersama Warga' ?></h2>
        <p class="section-sub"><?= $lang === 'en'
          ? 'About 45 minutes north of central Yogyakarta, Dusun Pancoh in Girikerto, Turi keeps a cool ~20°C breeze and community-led village life going strong since rebuilding after the 2010 Merapi eruption.'
          : 'Sekitar 45 menit ke utara dari pusat Kota Yogyakarta, Dusun Pancoh di Girikerto, Turi menjaga udara sejuk sekitar 20°C dan kegiatan desa yang dikelola langsung oleh warganya sejak bangkit pasca erupsi Merapi 2010.' ?></p>
      </div>
    </div>

    <div class="pancoh-spotlight-grid">
      <div class="pancoh-media-col">
        <figure class="pancoh-photo-card ptz-stage" data-ptz-stage="1">
          <img class="ptz-img" src="/assets/dest/pancoh-sleman.webp" alt="<?= $lang === 'en' ? 'Desa Ekowisata Pancoh landmark sign and bamboo tower in Girikerto, Turi, Sleman' : 'Tugu Desa Ekowisata Pancoh dan menara bambu di Girikerto, Turi, Sleman' ?>" width="1020" height="612" loading="lazy" decoding="async" draggable="false">
          <div class="ptz-controls" role="group" aria-label="<?= $lang === 'en' ? 'Image zoom controls' : 'Kontrol perbesar gambar' ?>">
            <button type="button" class="ptz-btn" data-ptz-out aria-label="<?= $lang === 'en' ? 'Zoom out' : 'Perkecil' ?>">−</button>
            <button type="button" class="ptz-btn ptz-reset" data-ptz-reset aria-label="<?= $lang === 'en' ? 'Reset zoom' : 'Ukuran normal' ?>">1×</button>
            <button type="button" class="ptz-btn" data-ptz-in aria-label="<?= $lang === 'en' ? 'Zoom in' : 'Perbesar' ?>">+</button>
            <button type="button" class="ptz-btn" data-ptz-full aria-label="<?= $lang === 'en' ? 'Full screen view' : 'Layar penuh' ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg></button>
          </div>
          <figcaption class="pancoh-photo-cap">
            <span><?= $lang === 'en' ? 'Dusun Pancoh, Girikerto, Turi, Sleman' : 'Dusun Pancoh, Girikerto, Turi, Sleman' ?></span>
            <span class="pancoh-rating-pill" aria-label="<?= $lang === 'en' ? 'Rating 4.5 out of 5 from 553 reviews' : 'Rating 4,5 dari 5 berdasarkan 553 ulasan' ?>">★ 4,5 · 553 <?= $lang === 'en' ? 'reviews' : 'ulasan' ?></span>
          </figcaption>
        </figure>

        <div class="pancoh-video-wrap">
          <div class="yt-facade" data-yt-embed="F7hs3ALNKME" data-yt-title="<?= $lang === 'en' ? 'Official video: River trekking in Desa Ekowisata Pancoh, Sleman' : 'Video resmi: Menyusuri Keindahan Alam Desa Ekowisata Pancoh Dengan Susur Sungai' ?>">
            <img src="/assets/dest/pancoh-sleman-video.webp" alt="<?= $lang === 'en' ? 'Official YouTube video preview of river trekking at Desa Ekowisata Pancoh' : 'Pratinjau video YouTube resmi susur sungai di Desa Ekowisata Pancoh' ?>" width="960" height="540" loading="lazy" decoding="async">
            <button type="button" class="yt-play-btn" aria-label="<?= $lang === 'en' ? 'Play official YouTube video of Desa Ekowisata Pancoh' : 'Putar video resmi Desa Ekowisata Pancoh di YouTube' ?>">
              <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M8 5.14v14l11-7-11-7z"/></svg>
            </button>
            <div class="yt-meta-bar">
              <span class="yt-badge"><?= $lang === 'en' ? 'Official YouTube' : 'YouTube Resmi' ?></span>
              <span class="yt-title-txt">Desa Ekowisata Pancoh · 02:55</span>
            </div>
          </div>
        </div>
      </div>

      <div class="pancoh-copy-col">
        <p class="pancoh-lead"><?= $lang === 'en'
          ? 'Arrive in the morning and you can walk a 400-meter clear-water stream trail beside rows of salak pondoh orchards, pick fresh fruit straight from residents’ gardens, try plowing rice fields, catch fish to cook on-site, or sit down with local artisans for batik, caping painting, bamboo surthong crafts, and gamelan.'
          : 'Datang sejak pagi, Anda bisa langsung ikut susur sungai sepanjang ±400 meter di sela kebun salak pondoh, memetik buah langsung dari kebun warga, belajar membajak sawah, tangkap ikan lalu dimasak di tempat, sampai duduk bareng warga belajar membatik, melukis caping, anyaman bambu surthong, dan gamelan.' ?></p>
        <p class="pancoh-lead"><?= $lang === 'en'
          ? 'For families, schools, or teams who want more than a day trip, over 60 resident homes are ready as homestays, complete with traditional snacks, Embung Pancoh views toward Merapi, and biogas & dairy goat learning corners.'
          : 'Kalau datang bersama keluarga, rombongan sekolah, atau rekan kerja dan ingin menginap, ada lebih dari 60 rumah warga yang dibuka sebagai homestay, lengkap dengan jajanan tradisional, pemandangan Embung Pancoh ke arah Merapi, serta edukasi biogas dan peternakan kambing etawa.' ?></p>

        <div class="pancoh-facts-grid">
          <div class="pancoh-fact">
            <span class="pancoh-fact-k"><?= $lang === 'en' ? 'Location' : 'Lokasi' ?></span>
            <strong class="pancoh-fact-v">Jl. Turgo Raya, Girikerto, Turi, Sleman, DIY</strong>
          </div>
          <div class="pancoh-fact">
            <span class="pancoh-fact-k"><?= $lang === 'en' ? 'Hours & Air' : 'Jam Buka & Udara' ?></span>
            <strong class="pancoh-fact-v"><?= $lang === 'en' ? 'Daily 08:00–16:00 WIB · Cool ±20°C' : 'Setiap hari 08.00–16.00 WIB · Sejuk ±20°C' ?></strong>
          </div>
          <div class="pancoh-fact">
            <span class="pancoh-fact-k"><?= $lang === 'en' ? 'Typical Rates' : 'Kisaran Biaya' ?></span>
            <strong class="pancoh-fact-v"><?= $lang === 'en' ? 'Village entry free · Activities Rp10k–Rp35k · Packages Rp95k–Rp335k' : 'Masuk desa gratis · Atraksi Rp10rb–Rp35rb · Paket Surthong Rp95rb–Rp335rb' ?></strong>
          </div>
          <div class="pancoh-fact">
            <span class="pancoh-fact-k"><?= $lang === 'en' ? 'Stay & Live-In' : 'Homestay & Menginap' ?></span>
            <strong class="pancoh-fact-v"><?= $lang === 'en' ? '60+ resident homestays · Camping & 2D1N live-in' : '60+ homestay warga · Camping & live-in 2H1M' ?></strong>
          </div>
        </div>

        <div class="pancoh-social-block">
          <span class="pancoh-social-label"><?= $lang === 'en' ? 'Official Channels & Contact' : 'Kanal Resmi & Media Sosial Pengelola' ?></span>
          <div class="pancoh-social-row">
            <a class="pancoh-soc-btn" href="https://www.instagram.com/desaekowisatapancoh/" target="_blank" rel="noopener noreferrer" aria-label="Instagram resmi @desaekowisatapancoh">
              <span>Instagram</span><small>@desaekowisatapancoh</small>
            </a>
            <a class="pancoh-soc-btn" href="https://www.youtube.com/channel/UCKUJO7G9PaPMP8wfgSVfG0Q" target="_blank" rel="noopener noreferrer" aria-label="YouTube resmi Desa Ekowisata Pancoh">
              <span>YouTube</span><small>Desa Ekowisata Pancoh</small>
            </a>
            <a class="pancoh-soc-btn" href="https://www.facebook.com/search/pages/?q=Desa%20Ekowisata%20Pancoh" target="_blank" rel="noopener noreferrer" aria-label="Facebook Desa Ekowisata Pancoh">
              <span>Facebook</span><small>Ekowisata Pancoh</small>
            </a>
            <a class="pancoh-soc-btn" href="https://girikertosid.slemankab.go.id/home/desa-ekowisata-pancoh/" target="_blank" rel="noopener noreferrer" aria-label="Portal resmi Kalurahan Girikerto Sleman untuk Desa Ekowisata Pancoh">
              <span>Portal Desa</span><small>Kalurahan Girikerto</small>
            </a>
            <a class="pancoh-soc-btn" href="https://wa.me/6281802652540" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp pengelola Desa Ekowisata Pancoh 0818-0265-2540">
              <span>WhatsApp</span><small>0818-0265-2540</small>
            </a>
            <a class="pancoh-soc-btn" href="https://www.google.com/maps/search/?api=1&amp;query=Desa+Ekowisata+Pancoh+Girikerto+Turi+Sleman" target="_blank" rel="noopener noreferrer" aria-label="Buka lokasi Desa Ekowisata Pancoh di Google Maps">
              <span>Google Maps</span><small>Turi, Sleman</small>
            </a>
          </div>
        </div>

        <div class="pancoh-cta-row">
          <a class="btn btn-primary" href="/?cat=homestay&amp;city_slug=sleman"><?= $lang === 'en' ? 'Browse Homestays in Sleman' : 'Cari Homestay & Penginapan Sleman' ?></a>
          <a class="btn" href="https://www.youtube.com/watch?v=F7hs3ALNKME" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Watch on YouTube ↗' : 'Tonton di YouTube ↗' ?></a>
        </div>
        <div class="card-interact-bar" data-interact-key="spot:desa-ekowisata-pancoh" data-interact-title="Desa Ekowisata Pancoh, Sleman" data-interact-url="/#sorotanPancoh">
          <button type="button" class="ci-btn ci-like" data-ci-like aria-pressed="false" aria-label="Sukai Desa Ekowisata Pancoh">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
            <span class="ci-count" data-ci-likes>0</span>
          </button>
          <button type="button" class="ci-btn ci-comment" data-ci-comment aria-label="Komentar untuk Desa Ekowisata Pancoh">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span class="ci-count" data-ci-comments>0</span>
          </button>
          <button type="button" class="ci-btn ci-share" data-ci-share aria-label="Bagikan Desa Ekowisata Pancoh">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
            <span><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></span>
          </button>
        </div>

      </div>
    </div>
  <?php endif; ?>
  </div></details>
  <?php endif; ?>



  <?php
  $souvenirCats = ['oleh-oleh', 'kerajinan', 'kuliner'];
  $livingAffiliateOffers = array_values(array_filter($affiliateOffers, static function (array $ao): bool {
      $c = affiliate_effective_category($ao);
      return $c === 'keperluan-hunian' || str_contains($c, 'hunian');
  }));
  $souvenirAffiliateOffers = array_values(array_filter($affiliateOffers, static function (array $ao) use ($souvenirCats): bool {
      $c = affiliate_effective_category($ao);
      return in_array($c, $souvenirCats, true);
  }));
  $travelAffiliateOffers = array_values(array_filter($affiliateOffers, static function (array $ao) use ($souvenirCats): bool {
      $c = affiliate_effective_category($ao);
      return !($c === 'keperluan-hunian' || str_contains($c, 'hunian')) && !in_array($c, $souvenirCats, true);
  }));
  ?>
  <section class="section reveal" id="partnerHub" aria-labelledby="partnerHubHeading">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <span class="ed-num" aria-hidden="true">03</span>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Travel &amp; Living Partners' : 'Partner Perjalanan &amp; Hunian' ?></span>
        <h2 class="section-title" id="partnerHubHeading"><?= $lang === 'en' ? 'Tickets, Local Treats &amp; Room Gear' : 'Tiket, Oleh-Oleh &amp; Keperluan Hunian' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Switch tabs below to browse without endless scrolling.' : 'Pilih tab di bawah agar lebih ringkas tanpa perlu menggulir panjang.' ?></p>
      </div>
    </div>
    <div class="chip-row" id="partnerHubTabs" role="tablist" style="margin-bottom:18px;">
      <button type="button" class="chip active" role="tab" aria-selected="true" data-hub-tab="tiket"><?= $lang === 'en' ? 'Tickets &amp; Hotels' : 'Tiket &amp; Hotel' ?></button>
      <button type="button" class="chip" role="tab" aria-selected="false" data-hub-tab="oleholeh"><?= $lang === 'en' ? 'Souvenirs &amp; Crafts' : 'Oleh-Oleh &amp; Wastra' ?></button>
      <button type="button" class="chip" role="tab" aria-selected="false" data-hub-tab="hunian"><?= $lang === 'en' ? 'Room Essentials' : 'Keperluan Hunian' ?></button>
    </div>
    <?php if (($isTravelTab || $isAllTab) && !empty($travelAffiliateOffers)): ?>
  <div class="vist-hub-panel" id="partnerOffersSection" data-hub-panel="tiket">
    <div class="section-head">
      <div>
        
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Travel Partners' : 'Partner Perjalanan' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Book Tickets &amp; Hotels' : 'Sekalian Cek Tiket &amp; Hotel' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Flights, trains, hotels, and attraction tickets from our partners.' : 'Tiket pesawat, kereta, hotel, dan tiket wisata dari partner resmi.' ?></p>
      </div>
    </div>
    <?php
      $topAffOffer = null;
      $bestAffClicks = -1;
      foreach ($travelAffiliateOffers as $candAff) {
          $cc = (int)($candAff['clicks_count'] ?? 0);
          if ($cc > $bestAffClicks) {
              $bestAffClicks = $cc;
              $topAffOffer = $candAff;
          }
      }
      if (is_array($topAffOffer) && count($travelAffiliateOffers) > 1):
        $taImg = affiliate_smart_image_for_offer($topAffOffer);
        $taPartner = (string)($topAffOffer['partner_name'] ?? 'Partner Resmi');
        $taTitle = trim((string)($topAffOffer['title'] ?? ''));
        $taSub = trim((string)($topAffOffer['subtitle'] ?? ''));
        $taCta = affiliate_consistent_cta_label($topAffOffer, $lang);
        $taClicks = (int)($topAffOffer['clicks_count'] ?? 0);
    ?>
    <div class="auto-spot-grid is-single" style="margin-bottom:16px;">
      <article class="auto-spot-card auto-spot-partner">
        <div class="auto-spot-media ptz-stage" data-ptz-stage="1">
          <?php if ($taImg !== ''): ?><img class="ptz-img" src="<?= e($taImg) ?>" alt="<?= e($taTitle !== '' ? $taTitle : $taCta) ?>" width="480" height="300" loading="lazy" decoding="async" draggable="false"><?php endif; ?>
          <div class="ptz-controls" role="group" aria-label="<?= $lang === 'en' ? 'Image zoom controls' : 'Kontrol perbesar gambar' ?>">
            <button type="button" class="ptz-btn" data-ptz-out aria-label="<?= $lang === 'en' ? 'Zoom out' : 'Perkecil' ?>">−</button>
            <button type="button" class="ptz-btn ptz-reset" data-ptz-reset aria-label="<?= $lang === 'en' ? 'Reset zoom' : 'Ukuran normal' ?>">1×</button>
            <button type="button" class="ptz-btn" data-ptz-in aria-label="<?= $lang === 'en' ? 'Zoom in' : 'Perbesar' ?>">+</button>
            <button type="button" class="ptz-btn" data-ptz-full aria-label="<?= $lang === 'en' ? 'Full screen view' : 'Layar penuh' ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg></button>
          </div>
        </div>
        <div class="auto-spot-body">
          <span class="auto-spot-badge"><?= $lang === 'en' ? 'Most Visited Partner' : 'Sorotan Paling Ramai' ?> · <?= e($taPartner) ?></span>
          <div class="auto-spot-meta">
            <span>Partner · <?= e($taPartner) ?></span>
            <?php if ($taClicks > 0): ?><span><?= number_format($taClicks, 0, ',', '.') ?> <?= $lang === 'en' ? 'visits' : 'kunjungan' ?></span><?php endif; ?>
          </div>
          <h3><a href="/partner/<?= (int)$topAffOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($taPartner) ?>"><?= e($taTitle !== '' ? $taTitle : $taCta) ?></a></h3>
          <?php if ($taSub !== ''): ?><p class="auto-spot-sub"><?= e($taSub) ?></p><?php endif; ?>
          <div class="auto-spot-foot">
            <a class="btn btn-primary btn-sm" href="/partner/<?= (int)$topAffOffer['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($taPartner) ?>"><?= e($taCta) ?> →</a>
          </div>
        </div>
      </article>
    </div>
    <?php endif; ?>
    <div class="aff-stage-rail<?= count($travelAffiliateOffers) === 1 ? ' is-single' : '' ?>" id="affStageRail" data-mobile-carousel="auto" aria-label="<?= $lang === 'en' ? 'Official travel partner offers' : 'Penawaran partner perjalanan resmi' ?>">
      <?php foreach ($travelAffiliateOffers as $ao):
        $aoImg = affiliate_smart_image_for_offer($ao);
        $aoPoster = affiliate_is_poster_mode($ao);
        $aoEffCat = affiliate_effective_category($ao);
        $aoCtaText = affiliate_consistent_cta_label($ao, $lang);
        $aoPartner = (string)($ao['partner_name'] ?? 'Partner Resmi');
        $aoTitle = trim((string)($ao['title'] ?? ''));
      ?>
      <a class="aff-story-card<?= $aoPoster ? ' is-poster' : '' ?>" href="/partner/<?= (int)$ao['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($aoPartner) ?>" aria-label="<?= e($aoPartner . ' — ' . $aoCtaText) ?>">
        <?php if ($aoImg !== ''): ?>
          <img class="aff-story-img" src="<?= e($aoImg) ?>" alt="<?= e($aoTitle !== '' ? $aoTitle : ($aoCtaText . ' — ' . $aoPartner)) ?>" loading="lazy" decoding="async" width="640" height="400">
        <?php endif; ?>
        <span class="aff-hero-badge">Partner · <?= e($aoPartner) ?></span>
        <div class="aff-story-scrim">
          <?php if (!$aoPoster && $aoTitle !== ''): ?>
            <h3 class="aff-story-title"><?= e($aoTitle) ?></h3>
          <?php endif; ?>
          <span class="aff-story-cta"><span><?= e($aoCtaText) ?></span><span class="aff-arrow" aria-hidden="true">→</span></span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Partner links may earn us a commission at no extra cost to you. '
        : 'Tautan partner bisa memberi kami komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
    </p>
  </div>
  <?php endif; ?>

  <?php if ($isTravelTab || $isAllTab):
    $souvenirTotal = count($souvenirList);
    $kulinerCount = count(array_filter($souvenirList, static fn(array $x): bool => ($x['group'] ?? 'kuliner') === 'kuliner'));
    $wastraCount = count(array_filter($souvenirList, static fn(array $x): bool => ($x['group'] ?? 'kuliner') === 'wastra'));
  ?>
  <div class="vist-hub-panel" id="kulinerOlehOleh" data-hub-panel="oleholeh" hidden>
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Local Food & Crafts' : 'Oleh-Oleh & Kerajinan' ?></span>
        <h2 class="section-title"><?= $lang === 'en' ? 'Regional Treats, Coffee &amp; Batik' : 'Oleh-Oleh, Kopi &amp; Batik Khas Daerah' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Order regional snacks, local coffee, batik, and handwoven crafts via partner stores.' : 'Bisa langsung pesan makanan khas, kopi lokal, batik, atau tenun lewat toko partner.' ?></p>
      </div>
    </div>
    <?php if (!empty($souvenirAffiliateOffers)):
      $topSouvenirAffId = 0; $topSouvenirClicks = 0;
      foreach ($souvenirAffiliateOffers as $sao) {
          if ((int)($sao['clicks_count'] ?? 0) > $topSouvenirClicks) {
              $topSouvenirClicks = (int)$sao['clicks_count'];
              $topSouvenirAffId = (int)$sao['id'];
          }
      }
    ?>
    <div class="aff-stage-rail<?= count($souvenirAffiliateOffers) === 1 ? ' is-single' : '' ?>" id="souvenirAffStageRail" data-mobile-carousel="auto" aria-label="<?= $lang === 'en' ? 'Regional souvenirs and culinary partner offers' : 'Penawaran partner oleh-oleh, kuliner, dan wastra daerah' ?>">
      <?php foreach ($souvenirAffiliateOffers as $ao):
        $aoImg = affiliate_smart_image_for_offer($ao);
        $aoPoster = affiliate_is_poster_mode($ao);
        $aoEffCat = affiliate_effective_category($ao);
        $aoCtaText = affiliate_consistent_cta_label($ao, $lang);
        $aoPartner = (string)($ao['partner_name'] ?? 'Partner Resmi');
        $aoTitle = trim((string)($ao['title'] ?? ''));
      ?>
      <a class="aff-story-card<?= $aoPoster ? ' is-poster' : '' ?>" href="/partner/<?= (int)$ao['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($aoPartner) ?>" aria-label="<?= e($aoPartner . ' — ' . $aoCtaText) ?>">
        <?php if ($aoImg !== ''): ?>
          <img class="aff-story-img" src="<?= e($aoImg) ?>" alt="<?= e($aoTitle !== '' ? $aoTitle : ($aoCtaText . ' — ' . $aoPartner)) ?>" loading="lazy" decoding="async" width="640" height="400">
        <?php endif; ?>
        <span class="aff-hero-badge">Partner · <?= e($aoPartner) ?></span>
        <?php if ($topSouvenirAffId > 0 && (int)$ao['id'] === $topSouvenirAffId): ?><span class="aff-top-pill"><?= $lang === 'en' ? 'Most Popular' : 'Paling Ramai' ?></span><?php endif; ?>
        <div class="aff-story-scrim">
          <?php if (!$aoPoster && $aoTitle !== ''): ?>
            <h3 class="aff-story-title"><?= e($aoTitle) ?></h3>
          <?php endif; ?>
          <span class="aff-story-cta"><span><?= e($aoCtaText) ?></span><span class="aff-arrow" aria-hidden="true">→</span></span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="chip-row" id="souvenirTabs" style="margin-bottom:18px;">
      <button type="button" class="chip active" data-souvenir-filter="all"><?= $lang === 'en' ? 'All (' . $souvenirTotal . ')' : 'Semua (' . $souvenirTotal . ')' ?></button>
      <button type="button" class="chip" data-souvenir-filter="kuliner"><?= $lang === 'en' ? 'Food & Coffee (' . $kulinerCount . ')' : 'Kuliner & Minuman (' . $kulinerCount . ')' ?></button>
      <button type="button" class="chip" data-souvenir-filter="wastra"><?= $lang === 'en' ? 'Batik, Kebaya & Crafts (' . $wastraCount . ')' : 'Batik, Kebaya & Wastra (' . $wastraCount . ')' ?></button>
    </div>
    <div class="grid-4 m-rail" id="souvenirGrid" data-mobile-carousel="auto">
      <?php foreach (array_slice($souvenirList, 0, 4) as $sv):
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
            <a class="btn btn-sm btn-primary" href="/partner/<?= (int)$matchedAff['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$matchedAff['partner_name']) ?>"><?= e(affiliate_consistent_cta_label($matchedAff, $lang)) ?> ↗</a>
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
    <?php endif; ?>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?php if (!empty($souvenirAffiliateOffers)): ?>
        <?= $lang === 'en'
          ? 'Partner links may earn us a commission at no extra cost to you. '
          : 'Tautan partner bisa memberi kami komisi tanpa biaya tambahan bagi Anda. ' ?>
        <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
      <?php else: ?>
        <?= $lang === 'en'
          ? 'Regional culinary photos use open public sources. Partner links may earn us a commission at no extra cost to you. '
          : 'Foto memakai sumber terbuka. Tautan partner bisa memberi kami komisi tanpa biaya tambahan bagi Anda. ' ?>
        <a href="/disclaimer#spesifikasi-terbuka" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure &amp; open-source table' : 'Baca ketentuan &amp; tabel sumber terbuka' ?></a>
      <?php endif; ?>
    </p>
  </div>
  <?php endif; ?>

  <?php if ($isLivingTab || $isAllTab):
    $livingEssentials = kos_apartemen_essentials();
    $livingPill = match ($cat) {
        'kos' => $lang === 'en' ? 'Boarding Room Gear' : 'Keperluan Kos',
        'apartemen' => $lang === 'en' ? 'Apartment Gear' : 'Keperluan Apartemen',
        default => $lang === 'en' ? 'Room & Apartment Gear' : 'Keperluan Kos & Apartemen',
    };
    $livingTitle = match ($cat) {
        'kos' => $lang === 'en' ? 'Moving Into a Boarding Room?' : 'Baru Pindah Kos? Ini yang Biasa Dicari',
        'apartemen' => $lang === 'en' ? 'Setting Up Your Apartment?' : 'Kebutuhan Harian Apartemen',
        default => $lang === 'en' ? 'Room & Apartment Essentials' : 'Kebutuhan Harian Kos & Apartemen',
    };
  ?>
  <div class="vist-hub-panel" id="keperluanHunian" data-hub-panel="hunian" hidden>
    <div class="section-head">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= e($livingPill) ?></span>
        <h2 class="section-title"><?= e($livingTitle) ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Bedding, low-watt cookers, folding desks, and smart-room gear from partner stores.' : 'Sprei, kasur lipat, rice cooker mini, sampai meja laptop dari toko partner.' ?></p>
      </div>
    </div>
    <?php if (!empty($livingAffiliateOffers)):
      $topLivingAffId = 0; $topLivingClicks = 0;
      foreach ($livingAffiliateOffers as $lao) {
          if ((int)($lao['clicks_count'] ?? 0) > $topLivingClicks) {
              $topLivingClicks = (int)$lao['clicks_count'];
              $topLivingAffId = (int)$lao['id'];
          }
      }
    ?>
    <div class="aff-stage-rail<?= count($livingAffiliateOffers) === 1 ? ' is-single' : '' ?>" id="livingAffStageRail" data-mobile-carousel="auto" aria-label="<?= $lang === 'en' ? 'Boarding room and apartment partner offers' : 'Penawaran partner perlengkapan kos dan apartemen' ?>">
      <?php foreach ($livingAffiliateOffers as $ao):
        $aoImg = affiliate_smart_image_for_offer($ao);
        $aoPoster = affiliate_is_poster_mode($ao);
        $aoEffCat = affiliate_effective_category($ao);
        $aoCtaText = affiliate_consistent_cta_label($ao, $lang);
        $aoPartner = (string)($ao['partner_name'] ?? 'Partner Resmi');
        $aoTitle = trim((string)($ao['title'] ?? ''));
      ?>
      <a class="aff-story-card<?= $aoPoster ? ' is-poster' : '' ?>" href="/partner/<?= (int)$ao['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e($aoPartner) ?>" aria-label="<?= e($aoPartner . ' — ' . $aoCtaText) ?>">
        <?php if ($aoImg !== ''): ?>
          <img class="aff-story-img" src="<?= e($aoImg) ?>" alt="<?= e($aoTitle !== '' ? $aoTitle : ($aoCtaText . ' — ' . $aoPartner)) ?>" loading="lazy" decoding="async" width="640" height="400">
        <?php endif; ?>
        <span class="aff-hero-badge">Partner · <?= e($aoPartner) ?></span>
        <?php if ($topLivingAffId > 0 && (int)$ao['id'] === $topLivingAffId): ?><span class="aff-top-pill"><?= $lang === 'en' ? 'Most Popular' : 'Paling Ramai' ?></span><?php endif; ?>
        <div class="aff-story-scrim">
          <?php if (!$aoPoster && $aoTitle !== ''): ?>
            <h3 class="aff-story-title"><?= e($aoTitle) ?></h3>
          <?php endif; ?>
          <span class="aff-story-cta"><span><?= e($aoCtaText) ?></span><span class="aff-arrow" aria-hidden="true">→</span></span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="grid-4 m-rail" data-mobile-carousel="auto">
      <?php foreach (array_slice($livingEssentials, 0, 4) as $le):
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
            <a class="btn btn-sm btn-primary" href="/partner/<?= (int)$matchedLiving['id'] ?>" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="<?= e((string)$matchedLiving['partner_name']) ?>"><?= e(affiliate_consistent_cta_label($matchedLiving, $lang)) ?> ↗</a>
          <?php else: ?>
            <a class="btn btn-sm" href="/?cat=<?= e($le['fallback_cat']) ?>"><?= $le['fallback_cat'] === 'kos' ? ($lang === 'en' ? 'Browse Boarding Rooms' : 'Lihat Daftar Kos') : ($lang === 'en' ? 'Browse Apartments' : 'Lihat Apartemen') ?></a>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p style="font-size:.76rem;color:var(--muted);margin-top:12px;">
      <?= $lang === 'en'
        ? 'Official partner links are clearly labeled and may earn a commission at no extra cost to you. '
        : 'Tautan partner bisa memberi kami komisi tanpa biaya tambahan bagi Anda. ' ?>
      <a href="/disclaimer" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read disclosure' : 'Baca ketentuan' ?></a>
    </p>
  </div>
  <?php endif; ?>

  
  </section>
  <script nonce="<?= e(csp_nonce()) ?>">
  (function(){
    var tabs = document.querySelectorAll('#partnerHubTabs [data-hub-tab]');
    var panels = document.querySelectorAll('#partnerHub [data-hub-panel]');
    if (!tabs.length || !panels.length) return;
    function activate(key) {
      var found = false;
      panels.forEach(function(p){
        var match = p.getAttribute('data-hub-panel') === key;
        p.hidden = !match;
        if (match) found = true;
      });
      if (!found && panels[0]) {
        panels[0].hidden = false;
        key = panels[0].getAttribute('data-hub-panel');
      }
      tabs.forEach(function(t){
        var on = t.getAttribute('data-hub-tab') === key;
        t.classList.toggle('active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    }
    tabs.forEach(function(t){
      t.addEventListener('click', function(){ activate(t.getAttribute('data-hub-tab')); });
    });
    activate(panels[0].getAttribute('data-hub-panel'));
  })();
  </script>
  <?php
  $editorialArticles = [];
  try {
      $editorialArticles = editorial_get_latest($pdo, 3);
  } catch (Throwable $eEd) {
  }
  ?>
  <?php if (!empty($editorialArticles)): ?>
  <section class="section reveal" id="jurnalVist" aria-labelledby="jurnalVistHeading">
    <div class="section-head">
      <div>
        <span class="ed-num" aria-hidden="true">04</span>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'VIST Editorial · Indonesia Trends' : 'Jurnal VIST · Tren Nusantara' ?></span>
        <h2 class="section-title" id="jurnalVistHeading"><?= $lang === 'en' ? 'Indonesia Travel &amp; Living Journal' : 'Jurnal Tren Wisata &amp; Hunian Indonesia' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Editorial stories curated by VIST Editorial—practical insights for stays, boarding rooms, souvenirs, and local travel.' : 'Bacaan santai dan praktis dari Redaksi VIST seputar wisata, hunian, oleh-oleh, dan perjalanan Nusantara.' ?></p>
      </div>
      <a class="btn btn-sm" href="/artikel"><?= $lang === 'en' ? 'All Articles →' : 'Semua Artikel →' ?></a>
    </div>
    <div class="grid-3 m-rail" data-mobile-carousel="auto">
      <?php foreach ($editorialArticles as $ea):
        $eaTitle = ($lang === 'en' && !empty($ea['title_en'])) ? (string)$ea['title_en'] : (string)$ea['title_id'];
        $eaEx = ($lang === 'en' && !empty($ea['excerpt_en'])) ? (string)$ea['excerpt_en'] : (string)$ea['excerpt_id'];
        $eaTag = editorial_category_badge((string)($ea['category_tag'] ?? 'wisata'), $lang);
        $eaUrl = '/artikel/' . (string)$ea['slug'];
      ?>
      <article class="card">
        <a href="<?= e($eaUrl) ?>" class="card-media" style="display:block;aspect-ratio:16/10;overflow:hidden;">
          <img src="<?= e((string)$ea['cover_image']) ?>" alt="<?= e($eaTitle) ?>" width="640" height="400" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
        </a>
        <div class="card-body">
          <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:8px;">
            <span class="fac-tag"><?= e($eaTag) ?></span>
            <?php if (!empty($ea['trend_keyword'])): ?>
              <span style="font-size:.76rem;color:var(--accent);font-weight:600;">↗ <?= e((string)$ea['trend_keyword']) ?></span>
            <?php endif; ?>
          </div>
          <h3 class="card-title"><a href="<?= e($eaUrl) ?>"><?= e($eaTitle) ?></a></h3>
          <p style="font-size:.88rem;color:var(--muted);margin:8px 0 12px;line-height:1.58;"><?= e($eaEx) ?></p>
          <div class="card-foot" style="font-size:.82rem;color:var(--muted);">
            <span><?= (int)($ea['read_minutes'] ?? 3) ?> <?= $lang === 'en' ? 'min read' : 'mnt baca' ?></span>
            <a href="<?= e($eaUrl) ?>" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read story →' : 'Baca artikel →' ?></a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="section reveal" id="panduanKawasan" style="padding-top:8px;">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
      <span style="font-size:.84rem;font-weight:700;color:var(--muted);margin-right:4px;"><?= $lang === 'en' ? 'Quick Area Guides:' : 'Panduan Cepat Kawasan:' ?></span>
      <?php foreach ($regionalGuides as $g): ?>
        <a class="chip" href="<?= e($g['href']) ?>"><?= e($g['title']) ?></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section reveal">
    <div class="grid-3 m-rail m-rail-compact" data-mobile-carousel="auto">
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

<div id="compareModal" class="modal-backdrop hidden">
  <div class="modal-card">
    <div class="section-head">
      <h2 class="section-title"><?= e(t('compare_title')) ?></h2>
      <button type="button" id="closeCompareModal" class="btn btn-sm" aria-label="Tutup"><?= e(t('close')) ?> ×</button>
    </div>
    <div id="compareModalBody"></div>
  </div>
</div>

<?php
$monetCfg = function_exists('cms_get_monetization_settings') ? cms_get_monetization_settings($pdo) : ['sponsor_enabled' => '1', 'sponsor_whatsapp' => '', 'sponsor_payment_note' => ''];
if (($monetCfg['sponsor_enabled'] ?? '1') === '1'):
  $sponsorWa = (string)($monetCfg['sponsor_whatsapp'] ?? '');
  $sponsorPayNote = (string)($monetCfg['sponsor_payment_note'] ?? '');
  $waSorotanUrl = $sponsorWa !== ''
    ? 'https://wa.me/' . $sponsorWa . '?text=' . rawurlencode($lang === 'en'
        ? 'Hello VIST, I would like to book a Featured Listing (Rp35.000/30 days) for my property.'
        : 'Halo VIST, saya ingin pesan paket Iklan Sorotan (Rp35.000/30 hari) untuk properti saya.')
    : '/daftar';
  $waTerimaBeresUrl = $sponsorWa !== ''
    ? 'https://wa.me/' . $sponsorWa . '?text=' . rawurlencode($lang === 'en'
        ? 'Hello VIST, I would like the Full Setup + Featured Listing package (Rp75.000) for my property.'
        : 'Halo VIST, saya ingin pesan paket Pro Video + Terima Beres (Rp75.000/30 hari) untuk properti saya.')
    : '/daftar';
  $waSponsorUrl = $sponsorWa !== ''
    ? 'https://wa.me/' . $sponsorWa . '?text=' . rawurlencode($lang === 'en'
        ? 'Hello VIST, I would like to discuss a local tourism or brand sponsorship on vist.my.id.'
        : 'Halo VIST, saya tertarik kerja sama sponsor wisata lokal atau promosi UMKM di vist.my.id.')
    : '/daftar';
  $waCustomWebUrl = $sponsorWa !== ''
    ? 'https://wa.me/' . $sponsorWa . '?text=' . rawurlencode($lang === 'en'
        ? 'Hello VIST, I am interested in a Custom Brand Website (Turnkey fast server, search-engine friendly, 24/7 Smart Guest Concierge, Security, starting from Rp4.9 million). Could we discuss details?'
        : 'Halo VIST, saya tertarik jasa pembuatan Website Brand Sendiri terima beres (server cepat, ramah mesin pencari, pemandu tamu otomatis 24 jam, keamanan lengkap, mulai Rp4,9 juta). Boleh konsultasi detailnya?')
    : '/daftar';
  $waExtAttr = $sponsorWa !== '' ? ' target="_blank" rel="noopener noreferrer"' : '';
?>
<span id="pasangIklanSorotan" aria-hidden="true"></span>
<div id="monetizeModal" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="monetizeModalHeading">
  <div class="modal-card monetize-modal-card">
    <div class="section-head" style="margin-bottom:10px;align-items:flex-start;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'For Property Owners & Partners' : 'Untuk Pemilik Properti & Mitra Wisata' ?></span>
        <h2 id="monetizeModalHeading" class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'List Your Stay, Souvenir Shop, or Vehicle Rental on VIST' : 'Pasang Iklan Hunian, Toko Oleh-Oleh, atau Rental di VIST' ?></h2>
        <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en' ? 'Fair, transparent UMKM rates with 0% booking commission for Stays (Kos, Villa, Homestay, Apartment), Souvenir Shops, and Vehicle Rentals. Every listing must comply with ' : 'Tarif wajar ramah UMKM dengan 0% komisi transaksi—berlaku untuk Hunian (Kos, Villa, Homestay, Apartemen), Toko Oleh-Oleh, dan Rental Kendaraan. Seluruh mitra wajib mematuhi ' ?><a href="/syarat-ketentuan#ketentuan-mitra-usaha" style="color:var(--accent);text-decoration:underline;font-weight:600;"><?= $lang === 'en' ? 'VIST Strict Legal Terms' : 'Syarat &amp; Ketentuan Ketat VIST' ?></a>.</p>
      </div>
      <button type="button" id="closeMonetizeModal" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">×</button>
    </div>

    <div class="monetize-grid">
      <article class="monetize-card">
        <span class="monetize-tier"><?= $lang === 'en' ? 'Tier 1 · Starter' : 'Paket 1 · Mandiri' ?></span>
        <h3><?= $lang === 'en' ? 'Free Listing' : 'Gratis' ?></h3>
        <div class="monetize-price"><strong>Rp0</strong><span>/ <?= $lang === 'en' ? 'forever' : 'selamanya' ?></span></div>
        <ul class="monetize-list">
          <li><?= $lang === 'en' ? 'Up to 4 photos + custom short link (vist.my.id/your_brand)' : 'Hingga 4 foto + tautan singkat usaha (vist.my.id/nama_usaha)' ?></li>
          <li><?= $lang === 'en' ? 'Up to 2 room / product / fleet types + rate estimator & map route' : 'Hingga 2 tipe kamar / paket oleh-oleh / unit armada + rute peta' ?></li>
          <li><?= $lang === 'en' ? 'Direct WhatsApp, private inbox & basic view stats' : 'Chat WA langsung, kotak masuk pribadi & ringkasan kunjungan' ?></li>
          <li><?= $lang === 'en' ? '0% transaction commission forever' : '0% komisi transaksi selamanya' ?></li>
        </ul>
        <a class="btn" href="/daftar"><?= $lang === 'en' ? 'List for Free' : 'Daftar & Pasang Gratis' ?></a>
        <a class="monetize-login-link" href="/masuk"><?= $lang === 'en' ? 'Already have an account? Sign in' : 'Sudah punya akun? Masuk pemilik' ?></a>
      </article>

      <article class="monetize-card is-featured">
        <span class="monetize-tier is-featured"><?= $lang === 'en' ? 'Tier 2 · Most Popular' : 'Paket 2 · Paling Diminati' ?></span>
        <h3><?= $lang === 'en' ? 'Featured' : 'Sorotan' ?></h3>
        <div class="monetize-price"><strong>Rp35.000</strong><span>/ <?= $lang === 'en' ? '30 days' : '30 hari' ?></span></div>
        <ul class="monetize-list">
          <li><?= $lang === 'en' ? 'All Free features + up to 8 photos & 4 room / product / fleet types' : 'Semua fitur Gratis + hingga 8 foto & 4 tipe kamar / paket / unit armada' ?></li>
          <li><?= $lang === 'en' ? '14-day owner analytics chart & WA conversion rate' : 'Grafik analitik pemilik 14 hari & rasio konversi WA' ?></li>
          <li><?= $lang === 'en' ? 'Priority ranking in city & category search' : 'Prioritas tampil teratas di pencarian kota & kategori' ?></li>
          <li><?= $lang === 'en' ? 'Featured badge on catalog & city pages' : 'Lencana Sorotan di katalog utama & halaman kota' ?></li>
        </ul>
        <a class="btn btn-primary" href="<?= e($waSorotanUrl) ?>"<?= $waExtAttr ?>><?= $sponsorWa !== '' ? ($lang === 'en' ? 'Upgrade via WhatsApp' : 'Pilih Paket Sorotan') : ($lang === 'en' ? 'Register Property' : 'Daftar & Aktifkan') ?> →</a>
      </article>

      <article class="monetize-card is-pro">
        <span class="monetize-tier is-pro"><?= $lang === 'en' ? 'Tier 3 · All-In Video' : 'Paket 3 · Paling Lengkap' ?></span>
        <h3><?= $lang === 'en' ? 'Pro Video + Setup' : 'Pro Video + Terima Beres' ?></h3>
        <div class="monetize-price"><strong>Rp75.000</strong><span>/ <?= $lang === 'en' ? '30 days' : '30 hari' ?></span></div>
        <ul class="monetize-list">
          <li><?= $lang === 'en' ? 'All Featured perks + up to 12 photos & 6 room / product / fleet types' : 'Semua fitur Sorotan + hingga 12 foto & 6 tipe kamar / paket / unit armada' ?></li>
          <li><?= $lang === 'en' ? 'Full 14-day analytics & per-listing performance funnel' : 'Analitik 14 hari lengkap & performa per listing usaha' ?></li>
          <li><?= $lang === 'en' ? 'Lightweight video tour embed (loads on click, stays fast)' : 'Video tur usaha/armada ringan (dimuat saat diklik, tetap cepat)' ?></li>
          <li><?= $lang === 'en' ? 'Done-for-you photo, rate list & search-friendly setup via WA' : 'Terima Beres: dibantu rapikan foto, daftar harga & deskripsi via WA' ?></li>
        </ul>
        <a class="btn btn-primary" href="<?= e($waTerimaBeresUrl) ?>"<?= $waExtAttr ?>><?= $sponsorWa !== '' ? ($lang === 'en' ? 'Order Pro Video via WA' : 'Pilih Paket Pro Video') : ($lang === 'en' ? 'Register Host' : 'Daftar Pemilik') ?> →</a>
      </article>
    </div>

    <article class="monetize-enterprise-card">
      <div class="monetize-enterprise-copy">
        <span class="monetize-tier is-pro"><?= $lang === 'en' ? 'Enterprise · Turnkey Brand Website' : 'Eksklusif · Website Brand Sendiri' ?></span>
        <h3><?= $lang === 'en' ? 'Build Your Own Turnkey Website: Search-Friendly &amp; Modern Security' : 'Jasa Buat Website Brand Sendiri: Ramah Mesin Pencari, Aman &amp; Terima Beres' ?></h3>
        <p><?= $lang === 'en'
          ? 'Own a fast, modern website under your own brand domain on dedicated high-speed hosting with search-friendly structure, 24/7 smart guest concierge, layered security, and a complete management panel, ready to use.'
          : 'Miliki website profesional dengan domain brand Anda sendiri di server cepat, lengkap dengan struktur ramah mesin pencari, pemandu tamu 24 jam terintegrasi, keamanan berlapis, dan panel kelola yang langsung siap pakai.' ?></p>
        <ul class="monetize-enterprise-tags">
          <li><?= $lang === 'en' ? 'Custom Domain &amp; Fast VPS' : 'Domain Sendiri &amp; Server VPS Cepat' ?></li>
          <li><?= $lang === 'en' ? '24/7 Smart Guest Concierge' : 'Pemandu Tamu 24 Jam' ?></li>
          <li><?= $lang === 'en' ? 'Search-Engine Ready' : 'Ramah Mesin Pencari' ?></li>
          <li><?= $lang === 'en' ? 'Layered Security &amp; 2FA' : 'Keamanan Berlapis &amp; 2FA' ?></li>
          <li><?= $lang === 'en' ? 'Turnkey · Custom Scale' : 'Terima Beres · Bisa Disesuaikan' ?></li>
        </ul>
      </div>
      <div class="monetize-enterprise-cta">
        <div class="monetize-price">
          <small style="font-size:.78rem;color:var(--muted);display:block;"><?= $lang === 'en' ? 'Starting from' : 'Mulai dari' ?></small>
          <strong>Rp4,9 jt</strong><span>/ <?= $lang === 'en' ? 'turnkey' : 'terima beres' ?></span>
        </div>
        <a class="btn btn-primary" href="<?= e($waCustomWebUrl) ?>"<?= $waExtAttr ?>><?= $lang === 'en' ? 'Consult via WhatsApp' : 'Konsultasi via WhatsApp' ?> →</a>
      </div>
    </article>

    <div class="monetize-sponsor-bar">
      <div>
        <strong><?= $lang === 'en' ? 'Local Tourism, Tour Operator, or Culinary Brand?' : 'Pengelola Wisata Lokal, Travel, atau Kuliner Daerah?' ?></strong>
        <p><?= $lang === 'en'
          ? 'Sponsor a city guide or place a native highlight card for trip planners.'
          : 'Tampilkan usaha Anda di panduan kota atau kartu sorotan bagi calon wisatawan.' ?>
          <?php if ($sponsorPayNote !== ''): ?> <span class="monetize-pay-note"><?= e($sponsorPayNote) ?></span><?php endif; ?>
        </p>
      </div>
      <a class="btn btn-sm" href="<?= e($waSponsorUrl) ?>"<?= $waExtAttr ?>><?= $lang === 'en' ? 'Discuss Sponsorship' : 'Tanya Kerja Sama Sponsor' ?> →</a>
    </div>
  </div>
</div>
<?php endif; ?>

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
        <a class="footer-tag" href="/kategori/oleh-oleh"><?= $lang === 'en' ? 'Souvenir Shops' : 'Toko Oleh-Oleh' ?></a>
        <a class="footer-tag" href="/kategori/rental"><?= $lang === 'en' ? 'Vehicle Rental' : 'Rental Kendaraan' ?></a>
        <a class="footer-tag" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
        <a class="footer-tag" href="/laundry"><?= $lang === 'en' ? 'Laundry Delivery' : 'Tempat Laundry' ?></a>
      <a class="footer-tag" href="/#destinasiNusantara"><?= $lang === 'en' ? 'Destinations' : 'Destinasi Nusantara' ?></a>
      <a class="footer-tag" href="/masuk" data-open-monetize-modal="1"><?= $lang === 'en' ? 'List Free' : 'Pasang Iklan Gratis' ?></a>
      <a class="footer-tag" href="/#pasangIklanSorotan" data-open-monetize-modal="1"><?= $lang === 'en' ? 'Featured Ads' : 'Iklan Sorotan' ?></a>
    </div>
  </div>

  <?= render_verified_security_emblems($lang) ?>

  <div class="container footer-share">
    <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode(($lang === 'en' ? 'Discover curated stays, homestays, and apartments across Indonesia — ' : 'Temukan kos, homestay, apartemen, dan penginapan pilihan di Indonesia: ') . $base . '/') ?>" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?></a>
    <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
    <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= rawurlencode($lang === 'en' ? 'VIST — Visit My Indonesia: Curated Stays, Homestays & Apartments' : 'VIST, Kunjungi Indonesiaku: Direktori Penginapan & Homestay Pilihan') ?>&amp;url=<?= rawurlencode($base . '/') ?>" target="_blank" rel="noopener noreferrer">X</a>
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

<script id="vistSuggestData" type="application/json"><?= json_encode(build_autocomplete_items($locations, $lang), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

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
    <img id="storyViewerImg" class="story-bg-img" src="/assets/hero-beach.webp" alt="VIST Highlight" width="640" height="400">
    <button type="button" id="storyPrevZone" class="story-tap-zone story-tap-prev" aria-label="<?= $lang === 'en' ? 'Previous' : 'Sebelumnya' ?>"></button>
    <button type="button" id="storyNextZone" class="story-tap-zone story-tap-next" aria-label="<?= $lang === 'en' ? 'Next' : 'Berikutnya' ?>"></button>
    <div class="story-body">
      <div id="storyViewerSub" class="story-sub"></div>
      <h2 id="storyViewerTitle" class="story-title"></h2>
      <p id="storyViewerDesc" class="story-desc"></p>
      <div class="story-actions">
        <a id="storyViewerCta" class="btn btn-primary btn-sm" href="/" aria-label="<?= $lang === 'en' ? 'View destination' : 'Lihat destinasi' ?>"></a>
        <a id="storyViewerMap" class="btn btn-sm story-map-btn" href="https://www.openstreetmap.org/" target="_blank" rel="noopener noreferrer"><?= $lang === 'en' ? 'Open Map' : 'Peta Lokasi' ?></a>
      </div>
    </div>
  </div>
</div>

<div id="savedSpotsModal" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="savedSpotsTitle">
  <div class="modal-card" style="max-width:620px;">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 id="savedSpotsTitle" class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Saved Places' : 'Disimpan' ?></h2>
        <p class="section-sub"><?= $lang === 'en' ? 'Places and areas you bookmarked.' : 'Daftar tempat dan area yang sempat Anda simpan.' ?></p>
      </div>
      <button type="button" id="closeSavedSpotsModal" class="btn btn-sm" aria-label="Tutup"><?= e(t('close')) ?> ×</button>
    </div>
    <div id="savedSpotsBody"></div>
  </div>
</div>

<nav id="mobileAppNav" class="mobile-app-nav" aria-label="<?= $lang === 'en' ? 'Bottom navigation' : 'Navigasi bawah' ?>">
  <a class="mnav-item active" href="/" data-mnav="home">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
    <span><?= $lang === 'en' ? 'Home' : 'Beranda' ?></span>
  </a>
  <button type="button" class="mnav-item" id="mnavExploreBtn" data-mnav="explore">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="10 10 16 8 14 14 8 16 10 10"/></svg>
    <span><?= $lang === 'en' ? 'Explore' : 'Jelajah' ?></span>
  </button>
  <a class="mnav-item" href="/olahraga-urban" data-mnav="sports">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/></svg>
    <span><?= $lang === 'en' ? 'Sports' : 'Olahraga' ?></span>
  </a>
  <button type="button" class="mnav-item" id="mnavSavedBtn" data-mnav="saved">
    <span class="mnav-icon-wrap">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20.5 4.8 13.7a4.8 4.8 0 0 1 6.8-6.8L12 7.3l.4-.4a4.8 4.8 0 0 1 6.8 6.8L12 20.5Z"/></svg>
      <span id="mnavSavedBadge" class="mnav-badge hidden">0</span>
    </span>
    <span><?= $lang === 'en' ? 'Saved' : 'Tersimpan' ?></span>
  </button>
  <a class="mnav-item" href="<?= $user ? '/dashboard' : '/masuk' ?>" data-mnav="host"<?= $user ? '' : ' data-open-monetize-modal="1"' ?>>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
    <span><?= $user ? e(t('btn_dashboard')) : ($lang === 'en' ? 'Post' : 'Pasang') ?></span>
  </a>
</nav>


<div id="vistCommentModal" class="consent-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="vcmTitle">
  <div class="consent-card vcm-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:4px;"><?= $lang === 'en' ? 'Visitor Notes' : 'Ruang Komentar' ?></span>
        <h3 id="vcmTitle" style="margin:0;font-size:1.05rem;">Komentar Pengunjung</h3>
      </div>
      <button type="button" id="vcmClose" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Close comments' : 'Tutup komentar' ?>">✕</button>
    </div>

    <div id="vcmList" class="vcm-list" aria-live="polite"></div>

    <nav id="vcmPager" class="vcm-pager hidden" aria-label="<?= $lang === 'en' ? 'Comment pages' : 'Navigasi halaman komentar' ?>">
      <button type="button" id="vcmPrevBtn" class="btn btn-sm" disabled>&lsaquo; Prev</button>
      <span id="vcmPageInfo" class="vcm-page-info">1 / 1</span>
      <button type="button" id="vcmNextBtn" class="btn btn-sm" disabled>Next &rsaquo;</button>
    </nav>

    <div id="vcmGateBox" class="vcm-gate-box">
      <label class="consent-check" for="vcmTermsAgree">
        <input type="checkbox" id="vcmTermsAgree">
        <span><?= $lang === 'en'
          ? 'I agree to VIST <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Terms &amp; Conditions</a>: max 160 characters, no links, keep it polite and respectful, 1 comment per card (1 edit), and no spam.'
          : 'Saya menyetujui <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Syarat &amp; Ketentuan</a> VIST: maksimal 160 karakter, tanpa tautan/link, gunakan bahasa yang sopan, 1 komentar per kartu (edit 1×), dan tanpa spam.' ?></span>
      </label>
    </div>

    <form id="vcmForm" class="vcm-form hidden" novalidate>
      <input type="hidden" id="vcmCardKey" value="">
      <input type="hidden" id="vcmMode" value="add">
      <div id="vcmNameWrap" style="margin-bottom:8px;">
        <label class="sr-only" for="vcmAuthorName"><?= $lang === 'en' ? 'Your name (optional)' : 'Nama singkat (opsional)' ?></label>
        <input type="text" id="vcmAuthorName" class="input" maxlength="48" placeholder="<?= $lang === 'en' ? 'Display name (optional)' : 'Nama singkat (opsional, tanpa tautan)' ?>">
      </div>
      <label class="sr-only" for="vcmBody"><?= $lang === 'en' ? 'Write a respectful comment' : 'Tulis komentar sopan' ?></label>
      <textarea id="vcmBody" class="textarea" rows="3" maxlength="160" style="min-height:76px;" placeholder="<?= $lang === 'en' ? 'Share a short, respectful note (max 160 chars, no links)...' : 'Tulis komentar singkat & sopan (maks. 160 karakter, tanpa tautan)...' ?>"></textarea>
      <div class="vcm-meta-row">
        <small class="vcm-hint"><?= $lang === 'en' ? 'No links/URLs allowed.' : 'Tanpa tautan/link apa pun.' ?></small>
        <span id="vcmCharCount" class="vcm-char-count" aria-live="polite">0 / 160</span>
      </div>
      <div class="vcm-form-foot">
        <small id="vcmStatus" class="vcm-status" aria-live="polite"></small>
        <button type="submit" id="vcmSubmitBtn" class="btn btn-primary btn-sm"><?= $lang === 'en' ? 'Post Comment' : 'Kirim Komentar' ?></button>
      </div>
    </form>
  </div>
</div>


<div id="vistBotWrap" class="vist-bot-wrap" data-lang="<?= e($lang) ?>">
  <button type="button" id="vistBotFab" class="vist-bot-fab" aria-label="<?= $lang === 'en' ? 'Ask VIST Guide' : 'Tanya Pemandu VIST' ?>" aria-expanded="false" aria-controls="vistBotPanel" title="<?= $lang === 'en' ? 'Ask about tourism, kos, apartments & hotels' : 'Tanya wisata, kos, apartemen & hotel' ?>">
    <span class="vist-bot-orb" aria-hidden="true">
      <svg class="vist-bot-svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/><path d="M12 8.2l.95 2.35L15.3 11.5l-2.35.95L12 14.8l-.95-2.35-2.35-.95 2.35-.95L12 8.2z"/></svg>
    </span>
    <span class="vist-bot-dot" aria-hidden="true"></span>
  </button>

  <section id="vistBotPanel" class="vist-bot-panel hidden" role="dialog" aria-modal="false" aria-labelledby="vistBotTitle">
    <div class="vist-bot-head">
      <div class="vist-bot-head-id">
        <span class="vist-bot-mini-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/><path d="M12 8.2l.95 2.35L15.3 11.5l-2.35.95L12 14.8l-.95-2.35-2.35-.95 2.35-.95L12 8.2z"/></svg></span>
        <div>
          <h3 id="vistBotTitle"><?= $lang === 'en' ? 'VIST Guide' : 'Pemandu VIST' ?></h3>
          <small><?= $lang === 'en' ? 'Tourism · Kos · Apartments · Hotels' : 'Wisata · Kos · Apartemen · Hotel' ?></small>
        </div>
      </div>
      <button type="button" id="vistBotClose" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Close' : 'Tutup' ?>">✕</button>
    </div>

    <div id="vistBotMessages" class="vist-bot-messages" aria-live="polite">
      <div class="vist-bot-msg is-bot">
        <p><?= $lang === 'en'
          ? 'Hi! Ask me anything about tourism spots, kos, apartments, homestays, or hotels on VIST.'
          : 'Halo! Mau tanya apa soal wisata, desa wisata, kos, apartemen, homestay, atau hotel di VIST?' ?></p>
      </div>
    </div>

    <div class="vist-bot-chips" aria-label="<?= $lang === 'en' ? 'Quick topics' : 'Topik cepat' ?>">
      <button type="button" class="vist-bot-chip" data-bot-q="<?= $lang === 'en' ? 'Popular tourism spots in VIST?' : 'Rekomendasi wisata populer di VIST?' ?>"><?= $lang === 'en' ? 'Tourism' : 'Wisata populer' ?></button>
      <button type="button" class="vist-bot-chip" data-bot-q="<?= $lang === 'en' ? 'Available kos on VIST?' : 'Cari kos tersedia di VIST' ?>"><?= $lang === 'en' ? 'Kos' : 'Cari kos' ?></button>
      <button type="button" class="vist-bot-chip" data-bot-q="<?= $lang === 'en' ? 'Apartments and hotels on VIST?' : 'Pilihan apartemen dan hotel di VIST' ?>"><?= $lang === 'en' ? 'Apartments & Hotels' : 'Apartemen & Hotel' ?></button>
      <button type="button" class="vist-bot-chip" data-bot-q="<?= $lang === 'en' ? 'Tell me about Desa Ekowisata Pancoh Sleman' : 'Info Desa Ekowisata Pancoh Sleman' ?>">Desa Pancoh</button>
    </div>

    <form id="vistBotForm" class="vist-bot-form" novalidate>
      <label class="sr-only" for="vistBotInput"><?= $lang === 'en' ? 'Type your question' : 'Tulis pertanyaan Anda' ?></label>
      <input type="text" id="vistBotInput" class="input vist-bot-input" maxlength="240" autocomplete="off" placeholder="<?= $lang === 'en' ? 'Ask about tourism, kos, apartments, hotels...' : 'Tanya wisata, kos, apartemen, atau hotel...' ?>">
      <button type="submit" id="vistBotSend" class="btn btn-primary btn-sm"><?= $lang === 'en' ? 'Send' : 'Kirim' ?></button>
    </form>
  </section>
</div>

<script src="/assets/app.js?v=102" defer></script>
<script nonce="<?= e(csp_nonce()) ?>">
(function(){
  function openMonetizeHash(){
    if (location.hash === '#pasangIklanSorotan') {
      var m = document.getElementById('monetizeModal');
      if (m) { m.classList.remove('hidden'); document.body.style.overflow = 'hidden'; }
    }
  }
  window.addEventListener('hashchange', openMonetizeHash);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openMonetizeHash); else openMonetizeHash();
})();
</script>
</body>
</html>
