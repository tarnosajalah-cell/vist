<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/hero_story.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/newsletter.php';
boot_security();
track_page_visit('newsletter');

$cfg = app_config();
$pdo = db();
$lang = current_lang();
$isEn = ($lang === 'en');
ensure_newsletter_table($pdo);

$isAjax = (
    strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch'
    || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
);

$okMsg = '';
$errMsg = '';
$mode = ((string)($_GET['mode'] ?? '') === 'unsubscribe') ? 'unsubscribe' : 'subscribe';

if (isset($_GET['unsubscribe']) && trim((string)$_GET['unsubscribe']) !== '') {
    $mode = 'unsubscribe';
    $res = vist_newsletter_unsubscribe($pdo, (string)$_GET['unsubscribe'], $lang);
    if (!empty($res['ok'])) {
        $okMsg = (string)$res['message'];
    } else {
        $errMsg = (string)$res['error'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot('hp_website', false);
    $act = (string)($_POST['act'] ?? 'subscribe');
    $email = trim((string)($_POST['email'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));

    if ($act === 'unsubscribe') {
        $mode = 'unsubscribe';
        $res = vist_newsletter_unsubscribe_by_email($pdo, $email, $lang);
    } else {
        $mode = 'subscribe';
        $res = vist_newsletter_subscribe($pdo, $email, $name, $lang);
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'ok' => !empty($res['ok']),
            'message' => (string)($res['message'] ?? $res['error'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!empty($res['ok'])) {
        $okMsg = (string)$res['message'];
    } else {
        $errMsg = (string)$res['error'];
    }
}

$pageTitle = $isEn ? 'VIST Newsletter & Subscription Settings' : 'Buletin VIST & Pengaturan Langganan';
$pageDesc = $isEn
    ? 'Subscribe to curated Indonesian stays and travel updates, or unsubscribe in one click anytime.'
    : 'Berlangganan rekomendasi hunian dan destinasi pilihan Nusantara, atau berhenti berlangganan kapan saja dalam satu klik.';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $pageTitle . ' | ' . $cfg['app_name'],
    'description' => $pageDesc,
    'canonical' => seo_base_url() . '/newsletter',
]) ?>
<link rel="stylesheet" href="/assets/vist-hero-story.css?v=5">
</head>
<body class="has-bottom-nav">
<a class="skip-link" href="#mainContent"><?= $isEn ? 'Skip to main content' : 'Langsung ke isi utama' ?></a>
<?= vist_render_topbar($lang, current_user(), ['active' => '']) ?>

<main id="mainContent" class="container" style="max-width:720px;margin:28px auto 48px;">
  <?= vist_render_menu_story_intro('newsletter', isset($lang) ? (string)$lang : 'id') ?>

  <section class="panel" style="padding:24px;">
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
      <a class="btn btn-sm <?= $mode === 'subscribe' ? 'btn-primary' : 'btn-ghost' ?>" href="/newsletter"><?= $isEn ? 'Subscribe' : 'Berlangganan' ?></a>
      <a class="btn btn-sm <?= $mode === 'unsubscribe' ? 'btn-primary' : 'btn-ghost' ?>" href="/newsletter?mode=unsubscribe"><?= $isEn ? 'Unsubscribe' : 'Berhenti Berlangganan' ?></a>
    </div>

    <h1 style="margin:0 0 8px;font-size:1.55rem;">
      <?= $mode === 'unsubscribe'
        ? ($isEn ? 'Unsubscribe from VIST Newsletter' : 'Berhenti Berlangganan Buletin VIST')
        : ($isEn ? 'Subscribe to VIST Newsletter' : 'Berlangganan Buletin VIST') ?>
    </h1>
    <p style="margin:0 0 18px;color:var(--muted);line-height:1.6;">
      <?= $mode === 'unsubscribe'
        ? ($isEn ? 'Enter your email below to immediately stop receiving VIST newsletter emails.' : 'Masukkan alamat email Anda di bawah ini untuk langsung berhenti menerima email buletin VIST.')
        : ($isEn ? 'Get curated Indonesian boarding rooms, homestays, destinations, and travel guides. No spam, unsubscribe in one click anytime.' : 'Dapatkan kurasi kos, homestay, destinasi wisata, dan panduan perjalanan pilihan Nusantara. Bebas spam, bisa berhenti kapan saja dalam satu klik.') ?>
    </p>

    <?php if ($okMsg !== ''): ?>
      <div class="alert alert-ok" role="status" style="margin-bottom:16px;"><?= e($okMsg) ?></div>
    <?php endif; ?>
    <?php if ($errMsg !== ''): ?>
      <div class="alert alert-err" role="alert" style="margin-bottom:16px;"><?= e($errMsg) ?></div>
    <?php endif; ?>

    <form method="post"<?= $okMsg !== '' ? ' data-submit-success="1"' : '' ?> action="/newsletter<?= $mode === 'unsubscribe' ? '?mode=unsubscribe' : '' ?>" style="display:flex;flex-direction:column;gap:12px;">
      <?= csrf_field() ?>
      <?= honeypot_field() ?>
      <input type="hidden" name="act" value="<?= $mode === 'unsubscribe' ? 'unsubscribe' : 'subscribe' ?>">

      <?php if ($mode === 'subscribe'): ?>
        <div>
          <label class="stat-label" for="nlName"><?= $isEn ? 'Name (optional)' : 'Nama (opsional)' ?></label>
          <input id="nlName" class="input" type="text" name="name" maxlength="80" placeholder="<?= $isEn ? 'Your name' : 'Nama Anda' ?>">
        </div>
      <?php endif; ?>

      <div>
        <label class="stat-label" for="nlEmail"><?= $isEn ? 'Email Address' : 'Alamat Email' ?></label>
        <input id="nlEmail" class="input" type="email" name="email" required maxlength="185" placeholder="nama@email.com">
      </div>

      <button type="submit" class="btn <?= $mode === 'unsubscribe' ? 'btn-ghost' : 'btn-primary' ?>" style="align-self:flex-start;">
        <?= $mode === 'unsubscribe'
          ? ($isEn ? 'Confirm Unsubscribe' : 'Konfirmasi Berhenti Berlangganan')
          : ($isEn ? 'Subscribe Now' : 'Berlangganan Sekarang') ?>
      </button>
    </form>
  </section>

  <?= vist_render_menu_story_outro('newsletter', isset($lang) ? (string)$lang : 'id') ?>
</main>

<?= render_site_footer($lang, $cfg) ?>
<?= vist_render_mobile_nav($lang, current_user(), '') ?>
<script src="/assets/app.js?v=114" defer></script>
<script src="/assets/hero-story.js?v=5" defer></script>
</body>
</html>
