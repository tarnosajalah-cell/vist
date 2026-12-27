<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$base = seo_base_url();
echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /auth.php\n";
echo "Disallow: /dashboard.php\n";
echo "Disallow: /dashboard\n";
echo "Disallow: /masuk\n";
echo "Disallow: /daftar\n";
echo "Disallow: /2fa\n";
echo "Disallow: /2fa.php\n";
echo "Disallow: /keluar\n";
echo "Disallow: /logout.php\n";
echo "Disallow: /partner/\n";
echo "Disallow: /go.php\n";
echo "Disallow: /upload_photo.php\n";
echo "Disallow: /delete_photo.php\n";
echo "Disallow: /track.php\n";
echo "Disallow: /api_\n";
echo "Disallow: /feed.xml\n";
echo "Disallow: /*?*cat=\n";
echo "Disallow: /*?*city_slug=\n";
echo "Disallow: /*?*q=\n";
echo "Disallow: /*?*min_price=\n";
echo "Disallow: /*?*max_price=\n";
echo "Disallow: /*?*sort=\n\n";
foreach (['Bytespider', 'PetalBot', 'AhrefsBot', 'SemrushBot', 'DotBot', 'MJ12bot', 'BLEXBot', 'HTTrack'] as $bot) {
    echo "User-agent: " . $bot . "\n";
    echo "Disallow: /\n\n";
}
echo "Sitemap: " . $base . "/sitemap.xml\n";
