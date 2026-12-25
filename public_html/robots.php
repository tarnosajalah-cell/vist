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
echo "Disallow: /admin.php\n";
echo "Disallow: /panel-admin\n";
echo "Disallow: /dashboard\n";
echo "Disallow: /masuk\n";
echo "Disallow: /daftar\n";
echo "Disallow: /upload_photo.php\n";
echo "Disallow: /delete_photo.php\n";
echo "Disallow: /track.php\n";
echo "Disallow: /logout.php\n";
echo "Sitemap: " . $base . "/sitemap.xml\n";
