<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

if (ob_get_level() > 0) { @ob_clean(); }
header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');

$base = preg_replace('/^http:\/\//i', 'https://', seo_base_url()) ?: 'https://vist.my.id';
$pdo = null;
try {
    $pdo = db();
} catch (Throwable $eDbSm) {
    error_log('VIST sitemap.php db: ' . $eDbSm->getMessage());
}
$today = date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

echo "  <url>\n";
echo '    <loc>' . e($base . '/') . "</loc>\n";
echo '    <lastmod>' . $today . "</lastmod>\n";
echo "    <changefreq>daily</changefreq>\n";
echo "    <priority>1.0</priority>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-beach.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-bedroom.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-indonesia.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-ubud-villa.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-homestay-terrace.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-apartemen-skyline.webp') . "</image:loc></image:image>\n";
echo "    <image:image><image:loc>" . e($base . '/assets/hero-raja-ampat-resort.webp') . "</image:loc></image:image>\n";
echo "  </url>\n";

foreach (['syarat-ketentuan', 'kebijakan-privasi', 'disclaimer', 'laporkan'] as $legalSlug) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/' . $legalSlug) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>monthly</changefreq>\n";
    echo "    <priority>0.4</priority>\n";
    echo "  </url>\n";
}

foreach (['kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental'] as $cat) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/kategori/' . $cat) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
}

$cities = [];
if ($pdo instanceof PDO) {
    try {
        $cities = $pdo->query("SELECT DISTINCT city_slug FROM locations WHERE city_slug <> '' UNION SELECT DISTINCT city_slug FROM properties WHERE status = 'published' AND city_slug <> ''")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $eCitySm) {
        $cities = [];
    }
}
foreach ($cities as $cSlug) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/lokasi/' . $cSlug) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
}

$propRows = [];
if ($pdo instanceof PDO) {
    try {
        $stmt = $pdo->query(
            "SELECT p.slug, p.title, p.updated_at,
             (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
             FROM properties p WHERE p.status = 'published' ORDER BY p.updated_at DESC LIMIT 20000"
        );
        $propRows = $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable $ePropSm) {
        $propRows = [];
    }
}
foreach ($propRows as $row) {
    $lastmod = date('Y-m-d', strtotime((string)$row['updated_at']) ?: time());
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/properti/' . $row['slug']) . "</loc>\n";
    echo '    <lastmod>' . $lastmod . "</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.9</priority>\n";
    if (!empty($row['cover_photo'])) {
        echo "    <image:image>\n";
        echo '      <image:loc>' . e($base . '/' . ltrim((string)$row['cover_photo'], '/')) . "</image:loc>\n";
        echo '      <image:title>' . e((string)$row['title']) . "</image:title>\n";
        echo "    </image:image>\n";
    }
    echo "  </url>\n";
}

try {
    require_once dirname(__DIR__) . '/app_core/editorial_trends.php';
    $artRows = ($pdo instanceof PDO) ? editorial_get_latest($pdo, 30) : [];
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/artikel') . "</loc>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
    foreach ($artRows as $ar) {
        echo "  <url>\n";
        echo '    <loc>' . e($base . '/artikel/' . (string)$ar['slug']) . "</loc>\n";
        echo '    <lastmod>' . date('Y-m-d', strtotime((string)($ar['updated_at'] ?? $ar['created_at'])) ?: time()) . "</lastmod>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.75</priority>\n";
        echo "  </url>\n";
    }
} catch (Throwable $eArtSm) {
}

try {
    require_once dirname(__DIR__) . '/app_core/urban_sports.php';
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/olahraga-urban') . "</loc>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
    foreach (urban_sports_catalog() as $usv) {
        echo "  <url>\n";
        echo '    <loc>' . e($base . '/olahraga-urban/' . (string)$usv['slug']) . "</loc>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.8</priority>\n";
        if (!empty($usv['cover'])) {
            echo "    <image:image>\n";
            echo '      <image:loc>' . e($base . (string)$usv['cover']) . "</image:loc>\n";
            echo '      <image:title>' . e((string)$usv['name']) . "</image:title>\n";
            echo "    </image:image>\n";
        }
        echo "  </url>\n";
    }
} catch (Throwable $eUsSm) {
}

try {
    require_once dirname(__DIR__) . '/app_core/laundry_hub.php';
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/laundry') . "</loc>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
    foreach (laundry_hub_catalog() as $ldo) {
        echo "  <url>\n";
        echo '    <loc>' . e($base . '/laundry/' . (string)$ldo['slug']) . "</loc>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.8</priority>\n";
        if (!empty($ldo['cover'])) {
            echo "    <image:image>\n";
            echo '      <image:loc>' . e($base . (string)$ldo['cover']) . "</image:loc>\n";
            echo '      <image:title>' . e((string)$ldo['name']) . "</image:title>\n";
            echo "    </image:image>\n";
        }
        echo "  </url>\n";
    }
} catch (Throwable $eLdSm) {
}
echo "</urlset>\n";
