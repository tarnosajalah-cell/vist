<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/app_core/newsletter.php';

$pdo = db();
$res = vist_newsletter_run_auto_digest($pdo, false);
echo '[VIST Auto-Digest] ' . json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;
