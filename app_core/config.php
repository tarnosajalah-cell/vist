<?php
declare(strict_types=1);

$base = [
    'app_name' => 'HunianNusantara',
    'app_tagline' => 'Direktori Kos, Homestay, Apartemen & Penginapan Seluruh Indonesia',
    'app_url' => 'https://domainanda.com',
    'env' => 'production',
    'timezone' => 'Asia/Jakarta',
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'u123456_hunian',
    'db_user' => 'u123456_admin',
    'db_pass' => '',
    'max_photos_per_property' => 8,
    'max_upload_bytes' => 5 * 1024 * 1024,
    'session_idle_seconds' => 7200,
    'upload_dir' => dirname(__DIR__) . '/public_html/uploads/properti',
];

$localPath = __DIR__ . '/config.local.php';
if (is_file($localPath)) {
    $override = require $localPath;
    if (is_array($override)) {
        $base = array_merge($base, $override);
    }
}

return $base;
