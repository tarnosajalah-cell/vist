<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

header('Content-Type: application/rss+xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, follow');

$cfg = app_config();
$base = seo_base_url();
$rows = [];
try {
    $rows = db()->query(
        "SELECT title, slug, city, province, landmark, price_amount, price_unit, description, created_at
         FROM properties WHERE status = 'published' ORDER BY created_at DESC LIMIT 30"
    )->fetchAll();
} catch (Throwable $eFeedDb) {
    error_log('VIST feed.php db: ' . $eFeedDb->getMessage());
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<rss version="2.0">' . "\n";
echo "  <channel>\n";
echo '    <title>' . e($cfg['app_name'] . ' - Kunjungi Indonesiaku') . "</title>\n";
echo '    <link>' . e($base . '/') . "</link>\n";
echo '    <description>' . e($cfg['app_tagline']) . "</description>\n";
echo "    <language>id</language>\n";

foreach ($rows as $r) {
    $link = $base . '/properti/' . $r['slug'];
    $pub = date(DATE_RSS, strtotime((string)$r['created_at']) ?: time());
    $summary = $r['city'] . ', ' . $r['province'] . ' (' . $r['landmark'] . ') - ' . format_rupiah((int)$r['price_amount']) . '/' . $r['price_unit'] . '. ' . mb_substr(strip_tags((string)$r['description']), 0, 180);
    echo "    <item>\n";
    echo '      <title>' . e((string)$r['title']) . "</title>\n";
    echo '      <link>' . e($link) . "</link>\n";
    echo '      <guid>' . e($link) . "</guid>\n";
    echo '      <pubDate>' . $pub . "</pubDate>\n";
    echo '      <description>' . e($summary) . "</description>\n";
    echo "    </item>\n";
}

echo "  </channel>\n";
echo "</rss>\n";
