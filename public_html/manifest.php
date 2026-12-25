<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/db.php';

$cfg = app_config();
header('Content-Type: application/manifest+json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

echo json_encode([
    'name' => $cfg['app_name'],
    'short_name' => $cfg['app_name'],
    'description' => $cfg['app_tagline'],
    'start_url' => '/',
    'display' => 'standalone',
    'background_color' => '#F7F6F3',
    'theme_color' => '#0D9488',
    'lang' => 'id',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
