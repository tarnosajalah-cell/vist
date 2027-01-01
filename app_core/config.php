<?php
declare(strict_types=1);

$base = [
    'app_name' => 'VIST',
    'app_tagline' => 'Kunjungi Indonesiaku - Direktori Penginapan, Homestay, Kos & Apartemen',
    'app_url' => 'https://vist.my.id',
    'admin_secret_slug' => 'v-ctrl-9x7k2m',
    'app_key' => 'vist_hmac_key_ganti_di_config_local_2026_9f8e7d6c5b4a',
    'env' => 'production',
    'timezone' => 'Asia/Jakarta',
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => 'visp3535_vist',
    'db_user' => 'visp3535_vist',
    'db_pass' => '',
    'google_site_verification' => '',
    'bing_site_verification' => '',
    'gemini_api_key' => '',
    'gemini_model' => 'gemini-4-hydrogen',
    'social_instagram' => '',
    'social_tiktok' => '',
    'social_facebook' => '',
    'social_youtube' => '',
    'indexnow_key' => 'vistmyid2026indexnowkey98a7b6c5d4',
    'max_photos_per_property' => 6,
    'max_photos_per_owner' => 30,
    'max_upload_bytes' => 3 * 1024 * 1024,
    'session_idle_seconds' => 7200,
    'upload_dir' => dirname(__DIR__) . '/public_html/uploads/properti',
    'turnstile_site_key' => '',
    'turnstile_secret_key' => '',
    'mail_from' => 'noreply@vist.my.id',
    'mail_from_name' => 'VIST',
    'smtp_host' => '',
    'smtp_port' => 465,
    'smtp_user' => '',
    'smtp_pass' => '',
];

$localPath = __DIR__ . '/config.local.php';
if (is_file($localPath)) {
    $override = require $localPath;
    if (is_array($override)) {
        $base = array_merge($base, $override);
    }
}

return $base;
