<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');

$base = preg_replace('/^http:\/\//i', 'https://', seo_base_url()) ?: 'https://vist.my.id';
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
echo "Disallow: /api_owner_\n";
echo "Disallow: /api_bot.php\n\n";

foreach (['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'YouBot'] as $aiSearchBot) {
    echo "User-agent: " . $aiSearchBot . "\n";
    echo "Allow: /\n\n";
}

foreach (['GPTBot', 'ClaudeBot', 'Claude-Web', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'Meta-ExternalAgent', 'Amazonbot', 'CCBot', 'Bytespider', 'Omgilibot', 'Diffbot', 'HTTrack', 'Scrapy', 'MJ12bot', 'BLEXBot', 'DotBot'] as $blockedBot) {
    echo "User-agent: " . $blockedBot . "\n";
    echo "Disallow: /\n\n";
}

echo "Sitemap: " . $base . "/sitemap.xml\n";
