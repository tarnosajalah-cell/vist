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
    'background_color' => '#FFFFFF',
    'theme_color' => '#0F766E',
    'lang' => 'id',
    'icons' => [
        ['src' => '/assets/icon-192.png?v=3', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => '/assets/icon-512.png?v=3', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => '/assets/icon.svg?v=3', 'sizes' => 'any', 'type' => 'image/svg+xml'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
