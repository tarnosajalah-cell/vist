<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/security.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/editorial_trends.php';

boot_security();
$pdo = db();
$lang = current_lang();
$base = seo_base_url();

// Lightweight background auto-refresh endpoint (non-blocking, rate-limited 1x / 24h)
if (isset($_GET['auto_refresh']) && (string)$_GET['auto_refresh'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    $ip = client_ip();
    if (!check_rate_limit('editorial_bg_refresh', $ip, 2, 3600)) {
        echo json_encode(['ok' => true, 'skipped' => true]);
        exit;
    }
    $res = editorial_generate_from_trends($pdo, false);
    echo json_encode(['ok' => !empty($res['ok']), 'skipped' => !empty($res['skipped'])], JSON_UNESCAPED_UNICODE);
    exit;
}

$slug = sanitize_url_slug((string)($_GET['slug'] ?? ''));
$article = $slug !== '' ? editorial_get_by_slug($pdo, $slug) : null;
$latestList = editorial_get_latest($pdo, 9);

if ($slug !== '' && !$article) {
    http_response_code(404);
}

$pageTitle = $article
    ? (($lang === 'en' && !empty($article['title_en']) ? (string)$article['title_en'] : (string)$article['title_id']) . ' — Jurnal VIST')
    : ($lang === 'en' ? 'VIST Editorial Journal — Indonesia Travel & Living Insights' : 'Jurnal VIST — Artikel Wisata, Hunian & Tren Indonesia');

$pageDesc = $article
    ? ($lang === 'en' && !empty($article['excerpt_en']) ? (string)$article['excerpt_en'] : (string)$article['excerpt_id'])
    : ($lang === 'en'
        ? 'Human-crafted guides on Indonesian stays, tourism villages, souvenirs, and vehicle rentals inspired by live Google Trends Indonesia.'
        : 'Artikel mendalam seputar wisata Nusantara, kos, apartemen, oleh-oleh, dan rental kendaraan dengan referensi Google Trends Indonesia.');

$canonicalUrl = $article ? ($base . '/artikel/' . (string)$article['slug']) : ($base . '/artikel');
$ogImg = $article && !empty($article['cover_image']) ? ($base . (string)$article['cover_image']) : ($base . '/assets/og-default.webp');

$schemas = [];
if ($article) {
    $schemas[] = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $lang === 'en' && !empty($article['title_en']) ? (string)$article['title_en'] : (string)$article['title_id'],
        'description' => $pageDesc,
        'image' => [$ogImg],
        'datePublished' => date('c', strtotime((string)$article['created_at']) ?: time()),
        'dateModified' => date('c', strtotime((string)$article['updated_at']) ?: time()),
        'author' => ['@type' => 'Organization', 'name' => 'Redaksi VIST'],
        'publisher' => ['@type' => 'Organization', 'name' => 'VIST — Kunjungi Indonesiaku', 'url' => $base],
        'mainEntityOfPage' => $canonicalUrl,
    ];
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $pageTitle,
    'description' => $pageDesc,
    'canonical' => $canonicalUrl,
    'image' => $ogImg,
    'type' => $article ? 'article' : 'website',
    'schemas' => $schemas,
]) ?>
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span>VIST</span>
      <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
    </a>
    <nav class="nav-actions">
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <a class="btn btn-sm" href="/artikel"><?= $lang === 'en' ? 'All Articles' : 'Semua Artikel' ?></a>
      <a class="btn btn-primary btn-sm" href="/"><?= $lang === 'en' ? 'Explore VIST' : 'Jelajahi VIST' ?></a>
    </nav>
  </div>
</header>

<main id="mainContent" class="container" style="padding-top:24px;padding-bottom:48px;">
  <?php if ($article):
    $artTitle = ($lang === 'en' && !empty($article['title_en'])) ? (string)$article['title_en'] : (string)$article['title_id'];
    $artExcerpt = ($lang === 'en' && !empty($article['excerpt_en'])) ? (string)$article['excerpt_en'] : (string)$article['excerpt_id'];
    $artBody = ($lang === 'en' && !empty($article['body_en'])) ? (string)$article['body_en'] : (string)$article['body_id'];
    $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\r?\n\r?\n+/', $artBody) ?: [])));
    $catBadge = editorial_category_badge((string)$article['category_tag'], $lang);
    $pubDate = date('d M Y', strtotime((string)$article['created_at']) ?: time());
  ?>
    <nav aria-label="Breadcrumb" style="font-size:.86rem;color:var(--muted);margin-bottom:16px;display:flex;gap:8px;flex-wrap:wrap;">
      <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a><span>/</span>
      <a href="/artikel"><?= $lang === 'en' ? 'VIST Journal' : 'Jurnal VIST' ?></a><span>/</span>
      <span><?= e($catBadge) ?></span>
    </nav>

    <article class="card" style="max-width:860px;margin:0 auto;overflow:hidden;">
      <div style="aspect-ratio:16/9;max-height:420px;overflow:hidden;background:var(--surface-2);">
        <img src="<?= e((string)$article['cover_image']) ?>" alt="<?= e($artTitle) ?>" width="960" height="540" style="width:100%;height:100%;object-fit:cover;display:block;">
      </div>
      <div class="card-body" style="padding:clamp(20px,4vw,38px);">
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;">
          <span class="pill pill-ok"><?= e($catBadge) ?></span>
          <?php if (!empty($article['trend_keyword'])): ?>
            <span class="pill" style="background:rgba(13,148,136,.08);color:var(--accent);">
              <?= $lang === 'en' ? 'Trend Ref:' : 'Referensi Tren:' ?> <?= e((string)$article['trend_keyword']) ?>
              <?= !empty($article['trend_traffic']) ? ' · ' . e((string)$article['trend_traffic']) : '' ?>
            </span>
          <?php endif; ?>
          <span style="font-size:.84rem;color:var(--muted);"><?= e($pubDate) ?> · <?= (int)$article['read_minutes'] ?> <?= $lang === 'en' ? 'min read' : 'mnt baca' ?></span>
        </div>

        <h1 style="font-size:clamp(1.5rem,3vw,2.15rem);line-height:1.25;margin:0 0 14px;"><?= e($artTitle) ?></h1>
        <p style="font-size:1.05rem;line-height:1.65;color:var(--muted);margin:0 0 22px;font-weight:500;"><?= e($artExcerpt) ?></p>

        <div style="font-size:1.02rem;line-height:1.82;color:var(--ink);display:grid;gap:16px;">
          <?php foreach ($paragraphs as $para): ?>
            <p style="margin:0;"><?= nl2br(e($para)) ?></p>
          <?php endforeach; ?>
        </div>

        <div style="margin-top:28px;padding:16px 18px;border-radius:14px;background:var(--surface-2);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
          <div style="font-size:.86rem;color:var(--muted);">
            <strong style="color:var(--ink);"><?= $lang === 'en' ? 'Source Reference:' : 'Referensi Topik:' ?></strong>
            <?= e((string)$article['trend_source_ref']) ?> · <?= $lang === 'en' ? 'Curated by VIST Editorial AI' : 'Disusun oleh Redaksi Gemini Internal VIST' ?>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn btn-sm btn-primary" href="/kategori/penginapan"><?= $lang === 'en' ? 'Find Stays' : 'Cari Penginapan' ?></a>
            <a class="btn btn-sm" href="/kategori/kos"><?= $lang === 'en' ? 'Boarding Rooms' : 'Cari Kos' ?></a>
            <a class="btn btn-sm" href="/kategori/oleh-oleh"><?= $lang === 'en' ? 'Souvenirs' : 'Oleh-Oleh' ?></a>
            <a class="btn btn-sm" href="/kategori/rental"><?= $lang === 'en' ? 'Rentals' : 'Rental Kendaraan' ?></a>
          </div>
        </div>
      </div>
    </article>

    <section class="section" style="max-width:860px;margin:32px auto 0;">
      <div class="section-head">
        <h2 class="section-title" style="font-size:1.2rem;"><?= $lang === 'en' ? 'More from VIST Journal' : 'Artikel Lainnya di Jurnal VIST' ?></h2>
        <a class="btn btn-sm" href="/artikel"><?= $lang === 'en' ? 'View All' : 'Lihat Semua' ?></a>
      </div>
      <div class="grid-3">
        <?php foreach (array_slice($latestList, 0, 3) as $rel):
          if ((string)$rel['slug'] === (string)$article['slug']) continue;
          $rt = ($lang === 'en' && !empty($rel['title_en'])) ? (string)$rel['title_en'] : (string)$rel['title_id'];
          $re = ($lang === 'en' && !empty($rel['excerpt_en'])) ? (string)$rel['excerpt_en'] : (string)$rel['excerpt_id'];
        ?>
          <article class="card">
            <a href="/artikel/<?= e((string)$rel['slug']) ?>" style="display:block;aspect-ratio:16/10;overflow:hidden;">
              <img src="<?= e((string)$rel['cover_image']) ?>" alt="<?= e($rt) ?>" width="640" height="400" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
            </a>
            <div class="card-body">
              <span class="fac-tag"><?= e(editorial_category_badge((string)$rel['category_tag'], $lang)) ?></span>
              <h3 class="card-title" style="margin-top:8px;"><a href="/artikel/<?= e((string)$rel['slug']) ?>"><?= e($rt) ?></a></h3>
              <p style="font-size:.88rem;color:var(--muted);margin:6px 0 0;"><?= e($re) ?></p>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

  <?php else: ?>
    <div class="section-head" style="margin-bottom:20px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Google Trends · VIST Editorial' : 'Referensi Google Trends · Jurnal VIST' ?></span>
        <h1 class="section-title" style="font-size:clamp(1.45rem,3vw,2rem);"><?= $lang === 'en' ? 'VIST Travel & Living Journal' : 'Jurnal Wisata, Hunian & Gaya Hidup VIST' ?></h1>
        <p class="section-sub"><?= $lang === 'en' ? 'Practical stories written in a natural editorial voice from live Indonesian search trends.' : 'Bacaan ringan dan praktis seputar liburan, kos, kuliner daerah, dan transportasi berdasarkan tren pencarian Indonesia.' ?></p>
      </div>
    </div>
    <div class="grid-3">
      <?php foreach ($latestList as $art):
        $at = ($lang === 'en' && !empty($art['title_en'])) ? (string)$art['title_en'] : (string)$art['title_id'];
        $ae = ($lang === 'en' && !empty($art['excerpt_en'])) ? (string)$art['excerpt_en'] : (string)$art['excerpt_id'];
      ?>
        <article class="card">
          <a href="/artikel/<?= e((string)$art['slug']) ?>" style="display:block;aspect-ratio:16/10;overflow:hidden;">
            <img src="<?= e((string)$art['cover_image']) ?>" alt="<?= e($at) ?>" width="640" height="400" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
          </a>
          <div class="card-body">
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:8px;">
              <span class="fac-tag"><?= e(editorial_category_badge((string)$art['category_tag'], $lang)) ?></span>
              <?php if (!empty($art['trend_keyword'])): ?>
                <span style="font-size:.76rem;color:var(--accent);font-weight:600;">↗ <?= e((string)$art['trend_keyword']) ?></span>
              <?php endif; ?>
            </div>
            <h2 class="card-title"><a href="/artikel/<?= e((string)$art['slug']) ?>"><?= e($at) ?></a></h2>
            <p style="font-size:.88rem;color:var(--muted);margin:8px 0 12px;line-height:1.55;"><?= e($ae) ?></p>
            <div style="display:flex;justify-content:space-between;align-items:center;font-size:.82rem;color:var(--muted);">
              <span><?= (int)$art['read_minutes'] ?> <?= $lang === 'en' ? 'min read' : 'mnt baca' ?></span>
              <a href="/artikel/<?= e((string)$art['slug']) ?>" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read article →' : 'Baca selengkapnya →' ?></a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<script src="/assets/app.js?v=101" defer></script>
</body>
</html>
