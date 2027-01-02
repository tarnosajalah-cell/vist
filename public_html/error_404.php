<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();
http_response_code(404);

$cfg = app_config();
$lang = current_lang();
$isEn = ($lang === 'en');
$title = $isEn ? 'Page Not Found (404)' : 'Halaman Tidak Ditemukan (404)';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $title . ' | ' . $cfg['app_name'],
    'description' => $isEn ? 'The page you are looking for could not be found on VIST.' : 'Halaman yang Anda cari tidak ditemukan di VIST.',
    'canonical' => seo_base_url() . '/',
    'noindex' => true,
]) ?>
</head>
<body class="has-bottom-nav">
<a class="skip-link" href="#mainContent"><?= $isEn ? 'Skip to main content' : 'Langsung ke isi utama' ?></a>
<?= vist_render_topbar($lang, current_user(), ['active' => '']) ?>

<main id="mainContent" class="container" style="max-width:720px;margin:36px auto 56px;text-align:center;">
  <section class="panel" style="padding:32px 24px;">
    <div style="font-size:3rem;font-weight:800;line-height:1;color:var(--accent);margin-bottom:8px;">404</div>
    <h1 style="margin:0 0 10px;font-size:1.6rem;">
      <?= $isEn ? 'Oops, This Page Could Not Be Found' : 'Maaf, Halaman Tidak Ditemukan' ?>
    </h1>
    <p style="margin:0 auto 20px;max-width:520px;color:var(--muted);line-height:1.6;">
      <?= $isEn
        ? 'The link may have moved, expired, or been typed incorrectly. Try searching below or jump straight to our main categories.'
        : 'Tautan mungkin sudah dipindahkan, kedaluwarsa, atau salah ketik. Coba cari tujuan Anda di bawah ini atau pilih kategori utama.' ?>
    </p>

    <form method="get" action="/" style="display:flex;gap:8px;max-width:460px;margin:0 auto 20px;flex-wrap:wrap;justify-content:center;">
      <label class="sr-only" for="q404"><?= $isEn ? 'Search VIST' : 'Cari di VIST' ?></label>
      <input id="q404" class="input" type="search" name="q" style="flex:1;min-width:210px;" placeholder="<?= $isEn ? 'Search city, kos, homestay, destination...' : 'Cari kota, kos, homestay, destinasi...' ?>">
      <button type="submit" class="btn btn-primary"><?= $isEn ? 'Search' : 'Cari' ?></button>
    </form>

    <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:center;">
      <a class="btn btn-sm btn-primary" href="/"><?= $isEn ? 'Back to Home' : 'Kembali ke Beranda' ?></a>
      <a class="btn btn-sm btn-ghost" href="/kategori/kos"><?= $isEn ? 'Boarding Rooms' : 'Kos' ?></a>
      <a class="btn btn-sm btn-ghost" href="/kategori/homestay">Homestay</a>
      <a class="btn btn-sm btn-ghost" href="/artikel"><?= $isEn ? 'Articles' : 'Artikel' ?></a>
      <a class="btn btn-sm btn-ghost" href="/olahraga-urban"><?= $isEn ? 'Urban Sports' : 'Olahraga Urban' ?></a>
      <a class="btn btn-sm btn-ghost" href="/laundry">Laundry</a>
      <a class="btn btn-sm btn-ghost" href="/kontak"><?= $isEn ? 'Contact Us' : 'Hubungi Kami' ?></a>
    </div>
  </section>
</main>

<?= render_site_footer($lang, $cfg) ?>
<?= vist_render_mobile_nav($lang, current_user(), '') ?>
<script src="/assets/app.js?v=109" defer></script>
</body>
</html>
