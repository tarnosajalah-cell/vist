<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$base = seo_base_url();
$pdo = db();
$today = date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

echo "  <url>\n";
echo '    <loc>' . e($base . '/') . "</loc>\n";
echo '    <lastmod>' . $today . "</lastmod>\n";
echo "    <changefreq>daily</changefreq>\n";
echo "    <priority>1.0</priority>\n";
echo "  </url>\n";

foreach (['kos', 'homestay', 'apartemen', 'penginapan'] as $cat) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/kategori/' . $cat) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

$cities = $pdo->query("SELECT DISTINCT city_slug FROM locations WHERE city_slug <> '' UNION SELECT DISTINCT city_slug FROM properties WHERE status = 'published' AND city_slug <> ''")->fetchAll(PDO::FETCH_COLUMN);
foreach ($cities as $cSlug) {
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/lokasi/' . $cSlug) . "</loc>\n";
    echo '    <lastmod>' . $today . "</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

$stmt = $pdo->query("SELECT slug, updated_at FROM properties WHERE status = 'published' ORDER BY updated_at DESC LIMIT 5000");
foreach ($stmt->fetchAll() as $row) {
    $lastmod = date('Y-m-d', strtotime((string)$row['updated_at']) ?: time());
    echo "  <url>\n";
    echo '    <loc>' . e($base . '/properti/' . $row['slug']) . "</loc>\n";
    echo '    <lastmod>' . $lastmod . "</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.9</priority>\n";
    echo "  </url>\n";
}

echo "</urlset>\n";
