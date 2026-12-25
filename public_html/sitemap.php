<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$base = seo_base_url();
$pdo = db();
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

foreach (['kos', 'homestay', 'apartemen', 'penginapan'] as $cat) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/kategori/' . $cat) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
}

$cities = $pdo->query("SELECT DISTINCT city_slug FROM locations WHERE city_slug <> '' UNION SELECT DISTINCT city_slug FROM properties WHERE status = 'published' AND city_slug <> ''")->fetchAll(PDO::FETCH_COLUMN);
foreach ($cities as $cSlug) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/lokasi/' . $cSlug) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
}

$stmt = $pdo->query(
    "SELECT p.slug, p.title, p.updated_at,
     (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
     FROM properties p WHERE p.status = 'published' ORDER BY p.updated_at DESC LIMIT 5000"
);
foreach ($stmt->fetchAll() as $row) {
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

echo "</urlset>\n";
