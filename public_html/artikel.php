<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/security.php';
require_once dirname(__DIR__) . '/app_core/hero_story.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/editorial_trends.php';
require_once dirname(__DIR__) . '/app_core/editorial_commerce.php';

boot_security();
$pdo = db();
$lang = current_lang();
$base = seo_base_url();

// Lightweight background auto-refresh endpoint (non-blocking, rate-limited 1x / 24h)
if (isset($_GET['auto_refresh']) && (string)$_GET['auto_refresh'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    $ip = client_ip();
    if (!check_rate_limit('editorial_bg_refresh', $ip, 12, 3600)) {
        echo json_encode(['ok' => true, 'skipped' => true]);
        exit;
    }
    $res = editorial_generate_from_trends($pdo, false, 1);
    echo json_encode(['ok' => !empty($res['ok']), 'skipped' => !empty($res['skipped'])], JSON_UNESCAPED_UNICODE);
    exit;
}

$slug = sanitize_url_slug((string)($_GET['slug'] ?? ''));
$article = $slug !== '' ? editorial_get_by_slug($pdo, $slug) : null;
$latestList = editorial_get_latest($pdo, 12);

if ($slug !== '' && !$article) {
    http_response_code(404);
}

$pageTitle = $article
    ? (($lang === 'en' && !empty($article['title_en']) ? (string)$article['title_en'] : (string)$article['title_id']) . ' - Artikel VIST')
    : ($lang === 'en' ? 'VIST Articles - Indonesia Travel & Living Insights' : 'Artikel VIST - Artikel Wisata, Hunian & Tren Indonesia');

$pageDesc = $article
    ? ($lang === 'en' && !empty($article['excerpt_en']) ? (string)$article['excerpt_en'] : (string)$article['excerpt_id'])
    : ($lang === 'en'
        ? 'Human-crafted guides on Indonesian stays, tourism villages, souvenirs, and vehicle rentals curated by VIST Editorial.'
        : 'Artikel mendalam seputar wisata Nusantara, kos, apartemen, oleh-oleh, dan rental kendaraan pilihan Redaksi VIST.');

$canonicalUrl = $article ? ($base . '/artikel/' . (string)$article['slug']) : ($base . '/artikel');
$ogImg = $article && !empty($article['cover_image']) ? ($base . (string)$article['cover_image']) : ($base . '/assets/og-default.webp');
$csrfToken = csrf_token();
$currentUser = current_user();
$prefillName = is_array($currentUser) && !empty($currentUser['name']) ? (string)$currentUser['name'] : '';
$activeCalMoment = function_exists('editorial_active_calendar_moment') ? editorial_active_calendar_moment() : [];
$isFireworksEdition = false;
if ($article) {
    $fwHay = (string)($article['slug'] ?? '') . ' ' . (string)($article['title_id'] ?? '') . ' ' . (string)($article['trend_keyword'] ?? '') . ' ' . (string)($article['trend_source_ref'] ?? '');
    $isFireworksEdition = (bool)preg_match('/(tahun[-\s]*baru|new[-\s]*year|kembang[-\s]*api|nataru)/i', $fwHay);
} else {
    $isFireworksEdition = (($activeCalMoment['moment_key'] ?? '') === 'new_year');
}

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
        'publisher' => ['@type' => 'Organization', 'name' => 'VIST - Kunjungi Indonesiaku', 'url' => $base],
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
<meta name="csrf-token" content="<?= e($csrfToken) ?>">
<style>
.art-social-dock{margin-top:24px;padding:14px 16px;border-radius:16px;background:var(--surface-alt);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
.art-social-group{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.art-pill-btn{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:999px;border:1px solid var(--line);background:var(--surface);color:var(--ink);font-size:.86rem;font-weight:600;cursor:pointer;transition:transform .16s ease,border-color .16s ease,background .16s ease,color .16s ease}
.art-pill-btn:hover{border-color:var(--accent);transform:translateY(-1px)}
.art-pill-btn.is-active{background:rgba(13,148,136,.14);border-color:var(--accent);color:var(--accent)}
.art-discuss-card{max-width:860px;margin:24px auto 0;padding:clamp(18px,3.5vw,30px);border-radius:18px;background:var(--surface);border:1px solid var(--line)}
.art-starter-row{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 12px}
.art-starter-chip{font-size:.78rem;padding:5px 11px;border-radius:999px;border:1px dashed var(--line);background:var(--surface-alt);color:var(--muted);cursor:pointer;transition:border-color .15s,color .15s}
.art-starter-chip:hover{border-color:var(--accent);color:var(--ink)}
.art-comment-item{padding:14px 16px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);margin-bottom:10px}
.art-comment-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;font-size:.84rem}
.art-comment-author{font-weight:700;color:var(--ink);display:inline-flex;align-items:center;gap:6px}
.art-comment-meta{color:var(--muted);font-size:.78rem}
.art-comment-body{margin:0;font-size:.94rem;line-height:1.62;color:var(--ink);white-space:pre-wrap;word-break:break-word}
.art-toast{position:fixed;bottom:22px;left:50%;transform:translateX(-50%) translateY(16px);background:#0f172a;color:#fff;padding:10px 18px;border-radius:999px;font-size:.86rem;font-weight:600;box-shadow:0 12px 30px rgba(0,0,0,.28);opacity:0;pointer-events:none;transition:opacity .2s ease,transform .2s ease;z-index:1200}
.art-toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.art-hp-field{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
.med-progress-track{position:fixed;top:0;left:0;right:0;height:3px;z-index:1300;background:transparent;pointer-events:none}
.med-progress-bar{height:100%;width:0;background:var(--accent);transition:width .08s linear}
.med-article-shell{max-width:860px;margin:0 auto;overflow:hidden}
.med-prose-wrap{max-width:700px;margin:0 auto}
.med-byline{display:flex;align-items:center;gap:12px;padding:12px 0 18px;margin-bottom:22px;border-bottom:1px solid var(--line)}
.med-avatar{width:40px;height:40px;border-radius:999px;background:rgba(13,148,136,.14);color:var(--accent);display:grid;place-items:center;font-weight:800;font-size:.95rem;flex-shrink:0}
.med-toc{margin:0 0 26px;padding:16px 18px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line)}
.med-toc-title{font-size:.78rem;text-transform:uppercase;letter-spacing:.08em;font-weight:700;color:var(--muted);margin:0 0 10px}
.med-toc-list{margin:0;padding-left:18px;display:grid;gap:6px;font-size:.92rem}
.med-toc-list a{color:var(--ink);text-decoration:none;transition:color .15s ease}
.med-toc-list a:hover{color:var(--accent);text-decoration:underline}
.editorial-pro-body{font-size:clamp(1.04rem,1.25vw,1.14rem);line-height:1.88;color:var(--ink);display:grid;gap:20px;letter-spacing:-0.003em}
.editorial-pro-body h2{margin:22px 0 0;font-size:clamp(1.28rem,2.3vw,1.56rem);line-height:1.3;letter-spacing:-0.018em;scroll-margin-top:86px;color:var(--ink)}
.editorial-pro-body h3{margin:14px 0 0;font-size:clamp(1.08rem,2vw,1.26rem);line-height:1.36;letter-spacing:-0.01em;color:var(--ink)}
.editorial-pro-body p{margin:0;text-wrap:pretty}
.med-quote{margin:8px 0;padding:16px 20px;border-left:3px solid var(--accent);background:var(--surface-alt);border-radius:0 12px 12px 0;font-size:clamp(1.06rem,1.4vw,1.18rem);line-height:1.7;font-style:italic;color:var(--ink)}
body.art-fireworks-mode{background:radial-gradient(circle at 50% 0%,#101d3a 0%,#070d1d 55%,#040812 100%);min-height:100vh}
.art-fw-canvas{position:fixed;inset:0;width:100%;height:100%;z-index:0;pointer-events:none;opacity:.92}
body.art-fireworks-mode main,body.art-fireworks-mode footer,body.art-fireworks-mode .site-footer{position:relative;z-index:1}
body.art-fireworks-mode .med-article-shell,body.art-fireworks-mode .art-discuss-card{box-shadow:0 24px 64px rgba(2,6,23,.58);border-color:rgba(255,209,102,.28)}
body.art-fireworks-mode nav[aria-label="Breadcrumb"],body.art-fireworks-mode nav[aria-label="Breadcrumb"] a,body.art-fireworks-mode nav[aria-label="Breadcrumb"] span{color:#f1f5f9 !important}
body.art-fireworks-mode .us-subnav-tabs .search-tab{background:rgba(15,23,42,.78);color:#f8fafc;border-color:rgba(255,255,255,.24)}
body.art-fireworks-mode .us-subnav-tabs .search-tab:hover{background:rgba(30,41,59,.92);color:#ffffff}
body.art-fireworks-mode .us-subnav-tabs .search-tab.active{background:#0d9488;color:#ffffff;border-color:#14b8a6}
body.art-fireworks-mode .section-head{background:rgba(7,13,29,.68);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);padding:18px 20px;border-radius:18px;border:1px solid rgba(255,255,255,.14)}
body.art-fireworks-mode .section-head .pill{background:rgba(13,148,136,.32);color:#ccfbf1;border:1px solid rgba(153,246,228,.4)}
body.art-fireworks-mode .section-head .section-title{color:#ffffff;text-shadow:0 2px 18px rgba(2,6,23,.75)}
body.art-fireworks-mode .section-head .section-sub{color:#e2e8f0}
</style>
<link rel="stylesheet" href="/assets/vist-hero-story.css?v=4">
</head>
<body class="has-bottom-nav<?= $isFireworksEdition ? ' art-fireworks-mode' : '' ?>">
<?php if ($isFireworksEdition): ?><canvas id="vistFireworksCanvas" class="art-fw-canvas" aria-hidden="true"></canvas><?php endif; ?>
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<?= vist_render_topbar($lang, current_user()) ?>

<main id="mainContent" class="container" style="padding-top:24px;padding-bottom:48px;">
  <?= vist_render_menu_story_intro('artikel', isset($lang) ? (string)$lang : 'id') ?>

  <?= vist_render_service_tabs($lang, 'artikel') ?>
  <?php if ($article):
    $artId = (int)$article['id'];
    $cardKey = 'art-' . $artId;
    $artTitle = ($lang === 'en' && !empty($article['title_en'])) ? (string)$article['title_en'] : (string)$article['title_id'];
    $artExcerpt = ($lang === 'en' && !empty($article['excerpt_en'])) ? (string)$article['excerpt_en'] : (string)$article['excerpt_id'];
    $artBody = ($lang === 'en' && !empty($article['body_en'])) ? (string)$article['body_en'] : (string)$article['body_id'];
    $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\r?\n\r?\n+/', $artBody) ?: [])));
    $catBadge = editorial_category_badge((string)$article['category_tag'], $lang);
    $pubDate = date('d M Y', strtotime((string)$article['created_at']) ?: time());
  ?>
    <nav aria-label="Breadcrumb" style="font-size:.86rem;margin-bottom:16px;display:flex;gap:8px;flex-wrap:wrap;">
      <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a><span>/</span>
      <a href="/artikel"><?= $lang === 'en' ? 'VIST Articles' : 'Artikel VIST' ?></a><span>/</span>
      <span><?= e($catBadge) ?></span>
    </nav>

    <div class="med-progress-track" aria-hidden="true"><div class="med-progress-bar" id="artReadProgress"></div></div>
    <?php
      $tocItems = [];
      $secCounter = 0;
      foreach ($paragraphs as $pCheck) {
          if (str_starts_with($pCheck, '## ')) {
              $secCounter++;
              $tocItems[] = ['id' => 'bagian-' . $secCounter, 'label' => trim(substr($pCheck, 3))];
          }
      }
      $artCharCount = editorial_strlen($artBody);
      $readMinutesDisp = max((int)$article['read_minutes'], editorial_calc_read_minutes($artBody));
    ?>
    <article class="card med-article-shell" id="medArticleRoot">
      <div style="width:100%;height:clamp(220px,38vw,440px);overflow:hidden;background:var(--surface-alt);">
        <?php $detailUsedCovers = []; $detailCover = editorial_resolve_article_cover($article, $detailUsedCovers); ?><img src="<?= e($detailCover) ?>" alt="<?= e($artTitle) ?>" width="960" height="540" style="width:100%;height:100%;object-fit:cover;display:block;">
      </div>
      <div class="card-body" style="padding:clamp(22px,4.5vw,48px);">
        <div class="med-prose-wrap">
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;">
            <span class="pill pill-ok"><?= e($catBadge) ?></span>
            <?php if (!empty($article['trend_keyword'])): ?>
              <span class="pill" style="background:rgba(13,148,136,.08);color:var(--accent);">
                <?= $lang === 'en' ? 'Topic:' : 'Topik:' ?> <?= e(editorial_clean_trend_badge((string)$article['trend_keyword'], (string)($article['category_tag'] ?? 'wisata'), $lang)) ?>
              </span>
            <?php endif; ?>
          </div>

          <h1 style="font-size:clamp(1.65rem,3.4vw,2.35rem);line-height:1.22;letter-spacing:-0.022em;margin:0 0 14px;text-wrap:balance;"><?= e($artTitle) ?></h1>
          <p style="font-size:clamp(1.04rem,1.4vw,1.16rem);line-height:1.65;color:var(--muted);margin:0 0 18px;font-weight:400;"><?= e($artExcerpt) ?></p>

          <div class="med-byline">
            <div class="med-avatar" aria-hidden="true">V</div>
            <div style="font-size:.86rem;line-height:1.45;">
              <div style="font-weight:700;color:var(--ink);"><?= $lang === 'en' ? 'VIST Editorial' : 'Redaksi VIST' ?></div>
              <div style="color:var(--muted);"><?= e($pubDate) ?> · <?= $readMinutesDisp ?> <?= $lang === 'en' ? 'min read' : 'mnt baca' ?> · <?= number_format($artCharCount, 0, ',', '.') ?> <?= $lang === 'en' ? 'chars' : 'karakter' ?></div>
            </div>
          </div>

          <?php if (count($tocItems) >= 3): ?>
            <nav class="med-toc" aria-label="<?= $lang === 'en' ? 'Table of contents' : 'Daftar isi artikel' ?>">
              <div class="med-toc-title"><?= $lang === 'en' ? 'In this essay' : 'Dalam esai ini' ?></div>
              <ol class="med-toc-list">
                <?php foreach ($tocItems as $ti): ?>
                  <li><a href="#<?= e($ti['id']) ?>"><?= e($ti['label']) ?></a></li>
                <?php endforeach; ?>
              </ol>
            </nav>
          <?php endif; ?>

          <?= ec_render_article_disclosure($lang) ?>
          <div class="editorial-pro-body">
            <?php $h2Idx = 0; foreach ($paragraphs as $para): ?>
              <?php if (str_starts_with($para, '### ')): ?>
                <h3><?= e(trim(substr($para, 4))) ?></h3>
              <?php elseif (str_starts_with($para, '## ')): $h2Idx++; ?>
                <h2 id="bagian-<?= $h2Idx ?>"><?= e(trim(substr($para, 3))) ?></h2>
              <?php elseif (str_starts_with($para, '> ')): ?>
                <blockquote class="med-quote"><?= nl2br(e(trim(substr($para, 2)))) ?></blockquote>
              <?php else: ?>
                <p><?= nl2br(e($para)) ?></p>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>

        <?= ec_render_article_commerce($pdo, $article, $lang) ?>

        <div class="art-social-dock" id="artSocialDock"
             data-card-key="<?= e($cardKey) ?>"
             data-title="<?= e($artTitle) ?>"
             data-url="<?= e($canonicalUrl) ?>"
             data-lang="<?= e($lang) ?>">
          <div class="art-social-group">
            <button type="button" class="art-pill-btn" id="artLikeBtn" aria-pressed="false">
              <span id="artLikeIcon" aria-hidden="true">♡</span>
              <span><?= $lang === 'en' ? 'Helpful' : 'Bermanfaat' ?></span>
              <span id="artLikeCount">0</span>
            </button>
            <a href="#diskusiArtikel" class="art-pill-btn" id="artJumpDiscussBtn">
              <span aria-hidden="true">💬</span>
              <span><?= $lang === 'en' ? 'Discussion' : 'Diskusi' ?></span>
              <span id="artCommentCount">0</span>
            </a>
            <button type="button" class="art-pill-btn" id="artSaveBtn" aria-pressed="false">
              <span id="artSaveIcon" aria-hidden="true">☆</span>
              <span id="artSaveLabel"><?= $lang === 'en' ? 'Save' : 'Simpan' ?></span>
            </button>
          </div>
          <div class="art-social-group">
            <button type="button" class="art-pill-btn" id="artShareBtn">
              <span aria-hidden="true">↗</span>
              <span><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></span>
            </button>
            <a class="art-pill-btn" id="artWaShareBtn"
               href="https://wa.me/?text=<?= rawurlencode($artTitle . ' - ' . $canonicalUrl) ?>"
               target="_blank" rel="noopener noreferrer">
              <span>WhatsApp</span>
            </a>
          </div>
        </div>

        <div style="margin-top:16px;padding:16px 18px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
          <div style="font-size:.86rem;color:var(--muted);">
            <strong style="color:var(--ink);"><?= $lang === 'en' ? 'VIST Editorial' : 'Redaksi VIST' ?></strong>
            · <?= $lang === 'en' ? 'Indonesia Travel &amp; Living Insights' : 'Kurasi Wisata, Hunian &amp; Gaya Hidup Nusantara' ?>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn btn-sm btn-primary" href="/kategori/penginapan"><?= $lang === 'en' ? 'Find Stays' : 'Cari Penginapan' ?></a>
            <a class="btn btn-sm" href="/kategori/kos"><?= $lang === 'en' ? 'Boarding Rooms' : 'Cari Kos' ?></a>
            <a class="btn btn-sm" href="/kategori/oleh-oleh"><?= $lang === 'en' ? 'Souvenirs' : 'Oleh-Oleh' ?></a>
            <a class="btn btn-sm" href="/kategori/rental"><?= $lang === 'en' ? 'Rentals' : 'Rental Kendaraan' ?></a>
            <a class="btn btn-sm" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
            <a class="btn btn-sm" href="/laundry">Laundry</a>
          </div>
        </div>
      </div>
    </article>

    <section class="art-discuss-card" id="diskusiArtikel" aria-labelledby="diskusiHeading">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:14px;">
        <div>
          <h2 id="diskusiHeading" style="font-size:1.18rem;margin:0;"><?= $lang === 'en' ? 'Reader Discussion' : 'Diskusi Pembaca' ?></h2>
          <p style="font-size:.84rem;color:var(--muted);margin:4px 0 0;">
            <?= $lang === 'en'
              ? 'Safe, link-free community space. Share tips or ask fellow travelers.'
              : 'Ruang berbagi aman tanpa spam tautan. Bagikan pengalaman atau tanya sesama pelancong.' ?>
          </p>
        </div>
        <span class="pill" style="background:rgba(13,148,136,.1);color:var(--accent);font-size:.76rem;">
          <?= $lang === 'en' ? 'Protected Community' : 'Komunitas Terjaga' ?>
        </span>
      </div>

      <form id="artCommentForm" novalidate style="margin-bottom:18px;">
        <input type="text" name="website_hp" id="artHpField" class="art-hp-field" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div style="display:grid;gap:10px;">
          <input type="text" id="artAuthorInput" maxlength="48" value="<?= e($prefillName) ?>"
                 placeholder="<?= $lang === 'en' ? 'Your name (optional)' : 'Nama panggilan kamu (opsional)' ?>"
                 style="width:100%;padding:10px 14px;border-radius:12px;border:1px solid var(--line);background:var(--surface-alt);color:var(--ink);font-size:.92rem;">
          <textarea id="artCommentBody" rows="3" maxlength="400" required
                    placeholder="<?= $lang === 'en' ? 'Write a helpful comment or question (no external links)...' : 'Tulis tanggapan, tips perjalanan, atau pertanyaan (tanpa tautan/link)...' ?>"
                    style="width:100%;padding:12px 14px;border-radius:12px;border:1px solid var(--line);background:var(--surface-alt);color:var(--ink);font-size:.94rem;resize:vertical;"></textarea>
        </div>

        <div class="art-starter-row" aria-label="<?= $lang === 'en' ? 'Quick comment ideas' : 'Ide komentar cepat' ?>">
          <?php
          $starters = $lang === 'en'
            ? ['Very helpful travel tips!', 'Any recommended area to stay nearby?', 'Great guide for a family trip!']
            : ['Tips perjalanannya sangat membantu!', 'Ada rekomendasi area menginap yang nyaman?', 'Cocok banget buat rencana liburan keluarga!'];
          foreach ($starters as $st): ?>
            <button type="button" class="art-starter-chip" data-starter="<?= e($st) ?>">+ <?= e($st) ?></button>
          <?php endforeach; ?>
        </div>

        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
          <label style="display:inline-flex;align-items:center;gap:8px;font-size:.82rem;color:var(--muted);cursor:pointer;">
            <input type="checkbox" id="artTermsCheck" required>
            <span><?= $lang === 'en' ? 'I agree to VIST Community Guidelines (respectful &amp; link-free).' : 'Saya setuju menjaga diskusi tetap sopan &amp; tanpa tautan spam.' ?></span>
          </label>
          <div style="display:flex;align-items:center;gap:10px;">
            <span id="artCharCounter" style="font-size:.78rem;color:var(--muted);">0/400</span>
            <button type="submit" class="btn btn-primary btn-sm" id="artSubmitCommentBtn">
              <?= $lang === 'en' ? 'Post Comment' : 'Kirim Tanggapan' ?>
            </button>
          </div>
        </div>
        <div id="artCommentFeedback" role="status" aria-live="polite" style="font-size:.84rem;margin-top:8px;"></div>
      </form>

      <div id="artCommentList" aria-live="polite"></div>
      <div id="artCommentPager" style="display:none;justify-content:space-between;align-items:center;margin-top:12px;">
        <button type="button" class="btn btn-sm" id="artPrevPageBtn"><?= $lang === 'en' ? 'Previous' : 'Sebelumnya' ?></button>
        <span id="artPageInfo" style="font-size:.82rem;color:var(--muted);"></span>
        <button type="button" class="btn btn-sm" id="artNextPageBtn"><?= $lang === 'en' ? 'Next' : 'Berikutnya' ?></button>
      </div>
    </section>

    <section class="section" style="max-width:860px;margin:32px auto 0;">
      <div class="section-head">
        <h2 class="section-title" style="font-size:1.2rem;"><?= $lang === 'en' ? 'More from VIST Articles' : 'Artikel Lainnya di Artikel VIST' ?></h2>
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
              <?php $relCov = editorial_resolve_article_cover($rel, $detailUsedCovers); ?><img src="<?= e($relCov) ?>" alt="<?= e($rt) ?>" width="640" height="400" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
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

    <div id="artToast" class="art-toast" role="status" aria-live="polite"></div>

    <script nonce="<?= e(csp_nonce()) ?>">
    (function(){
      var dock = document.getElementById('artSocialDock');
      if (!dock) return;
      var cardKey = dock.getAttribute('data-card-key') || '';
      var artTitle = dock.getAttribute('data-title') || document.title;
      var artUrl = dock.getAttribute('data-url') || location.href;
      var isEn = (dock.getAttribute('data-lang') || 'id') === 'en';
      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';

      var likeBtn = document.getElementById('artLikeBtn');
      var likeIcon = document.getElementById('artLikeIcon');
      var likeCountEl = document.getElementById('artLikeCount');
      var commentCountEl = document.getElementById('artCommentCount');
      var saveBtn = document.getElementById('artSaveBtn');
      var saveIcon = document.getElementById('artSaveIcon');
      var saveLabel = document.getElementById('artSaveLabel');
      var shareBtn = document.getElementById('artShareBtn');
      var waBtn = document.getElementById('artWaShareBtn');
      var toastEl = document.getElementById('artToast');

      var form = document.getElementById('artCommentForm');
      var hpField = document.getElementById('artHpField');
      var authorInput = document.getElementById('artAuthorInput');
      var bodyInput = document.getElementById('artCommentBody');
      var termsCheck = document.getElementById('artTermsCheck');
      var charCounter = document.getElementById('artCharCounter');
      var submitBtn = document.getElementById('artSubmitCommentBtn');
      var feedbackEl = document.getElementById('artCommentFeedback');
      var listEl = document.getElementById('artCommentList');
      var pagerEl = document.getElementById('artCommentPager');
      var prevBtn = document.getElementById('artPrevPageBtn');
      var nextBtn = document.getElementById('artNextPageBtn');
      var pageInfoEl = document.getElementById('artPageInfo');

      var currentPage = 1;
      var editMode = false;
      var toastTimer = null;

      function showToast(msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function(){ toastEl.classList.remove('show'); }, 2600);
      }

      function setFeedback(msg, isErr) {
        if (!feedbackEl) return;
        feedbackEl.textContent = msg || '';
        feedbackEl.style.color = isErr ? '#ef4444' : 'var(--accent)';
      }

      function apiPost(payload) {
        payload.card_key = cardKey;
        payload.csrf_token = csrf;
        return fetch('/api_interactions.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify(payload)
        }).then(function(r){ return r.json(); });
      }

      function loadSummary() {
        fetch('/api_interactions.php?action=summary&keys=' + encodeURIComponent(cardKey), { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(d){
            if (!d || !d.ok || !d.items || !d.items[cardKey]) return;
            var it = d.items[cardKey];
            if (likeCountEl) likeCountEl.textContent = String(it.likes || 0);
            if (commentCountEl) commentCountEl.textContent = String(it.comments || 0);
            var liked = !!it.liked;
            if (likeBtn) {
              likeBtn.classList.toggle('is-active', liked);
              likeBtn.setAttribute('aria-pressed', liked ? 'true' : 'false');
            }
            if (likeIcon) likeIcon.textContent = liked ? '♥' : '♡';
          }).catch(function(){});
      }

      // Bookmark state (100% local, zero tracker)
      var saveKey = 'vist_saved_art_' + cardKey;
      function syncBookmarkUI() {
        var saved = false;
        try { saved = localStorage.getItem(saveKey) === '1'; } catch (e) {}
        if (saveBtn) {
          saveBtn.classList.toggle('is-active', saved);
          saveBtn.setAttribute('aria-pressed', saved ? 'true' : 'false');
        }
        if (saveIcon) saveIcon.textContent = saved ? '★' : '☆';
        if (saveLabel) saveLabel.textContent = saved ? (isEn ? 'Saved' : 'Tersimpan') : (isEn ? 'Save' : 'Simpan');
      }
      syncBookmarkUI();

      if (saveBtn) {
        saveBtn.addEventListener('click', function(){
          var next = true;
          try {
            next = localStorage.getItem(saveKey) !== '1';
            if (next) localStorage.setItem(saveKey, '1'); else localStorage.removeItem(saveKey);
          } catch (e) {}
          syncBookmarkUI();
          showToast(next ? (isEn ? 'Article saved to this device' : 'Artikel disimpan di perangkat ini') : (isEn ? 'Removed from saved' : 'Dihapus dari daftar simpan'));
        });
      }

      if (likeBtn) {
        likeBtn.addEventListener('click', function(){
          likeBtn.disabled = true;
          apiPost({ action: 'toggle_like' }).then(function(d){
            likeBtn.disabled = false;
            if (!d || !d.ok) { showToast((d && d.error) || (isEn ? 'Please try again.' : 'Coba lagi sebentar ya.')); return; }
            if (likeCountEl) likeCountEl.textContent = String(d.likes || 0);
            var liked = !!d.liked;
            likeBtn.classList.toggle('is-active', liked);
            likeBtn.setAttribute('aria-pressed', liked ? 'true' : 'false');
            if (likeIcon) likeIcon.textContent = liked ? '♥' : '♡';
          }).catch(function(){ likeBtn.disabled = false; });
        });
      }

      if (shareBtn) {
        shareBtn.addEventListener('click', function(){
          apiPost({ action: 'track_share' }).catch(function(){});
          if (navigator.share) {
            navigator.share({ title: artTitle, url: artUrl }).catch(function(){});
          } else if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(artUrl).then(function(){
              showToast(isEn ? 'Article link copied!' : 'Tautan artikel berhasil disalin!');
            }).catch(function(){});
          } else {
            showToast(artUrl);
          }
        });
      }

      if (waBtn) {
        waBtn.addEventListener('click', function(){
          apiPost({ action: 'track_share' }).catch(function(){});
        });
      }

      if (bodyInput && charCounter) {
        bodyInput.addEventListener('input', function(){
          charCounter.textContent = bodyInput.value.length + '/400';
        });
      }

      document.querySelectorAll('.art-starter-chip').forEach(function(btn){
        btn.addEventListener('click', function(){
          if (!bodyInput) return;
          bodyInput.value = btn.getAttribute('data-starter') || '';
          bodyInput.focus();
          if (charCounter) charCounter.textContent = bodyInput.value.length + '/400';
        });
      });

      function renderComments(data) {
        if (!listEl) return;
        listEl.innerHTML = '';
        var rows = (data && data.comments) || [];
        var pg = (data && data.pagination) || { page: 1, total: 0, total_pages: 1, has_prev: false, has_next: false };
        if (commentCountEl) commentCountEl.textContent = String(pg.total || 0);

        if (data && data.mine) {
          if (data.mine.can_edit) {
            editMode = true;
            if (submitBtn) submitBtn.textContent = isEn ? 'Update Comment (1x)' : 'Perbarui Tanggapan (1x)';
            if (bodyInput && !bodyInput.value) {
              bodyInput.value = data.mine.body || '';
              if (charCounter) charCounter.textContent = bodyInput.value.length + '/400';
            }
          } else {
            editMode = false;
            if (submitBtn) {
              submitBtn.disabled = true;
              submitBtn.textContent = isEn ? 'Comment Posted' : 'Tanggapan Terkirim';
            }
          }
        }

        if (!rows.length) {
          var emptyP = document.createElement('p');
          emptyP.style.cssText = 'font-size:.88rem;color:var(--muted);margin:6px 0 0;';
          emptyP.textContent = isEn ? 'No comments yet. Be the first to share your thoughts!' : 'Belum ada tanggapan. Jadilah pembaca pertama yang berbagi cerita!';
          listEl.appendChild(emptyP);
        } else {
          rows.forEach(function(c){
            var item = document.createElement('div');
            item.className = 'art-comment-item';

            var head = document.createElement('div');
            head.className = 'art-comment-head';

            var author = document.createElement('span');
            author.className = 'art-comment-author';
            author.textContent = c.author_name || (isEn ? 'Reader' : 'Pembaca VIST');
            if (c.is_mine) {
              var badge = document.createElement('span');
              badge.className = 'fac-tag';
              badge.textContent = isEn ? 'You' : 'Kamu';
              author.appendChild(badge);
            }

            var meta = document.createElement('span');
            meta.className = 'art-comment-meta';
            meta.textContent = (c.created_at || '').slice(0, 16) + (c.edit_count > 0 ? (isEn ? ' · edited' : ' · diedit') : '');

            head.appendChild(author);
            head.appendChild(meta);

            var body = document.createElement('p');
            body.className = 'art-comment-body';
            body.textContent = c.body || '';

            item.appendChild(head);
            item.appendChild(body);
            listEl.appendChild(item);
          });
        }

        if (pagerEl) {
          if (pg.total_pages > 1) {
            pagerEl.style.display = 'flex';
            if (prevBtn) prevBtn.disabled = !pg.has_prev;
            if (nextBtn) nextBtn.disabled = !pg.has_next;
            if (pageInfoEl) pageInfoEl.textContent = pg.page + ' / ' + pg.total_pages;
          } else {
            pagerEl.style.display = 'none';
          }
        }
      }

      function loadComments(page) {
        currentPage = page || 1;
        fetch('/api_interactions.php?action=comments&card_key=' + encodeURIComponent(cardKey) + '&page=' + currentPage, { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(d){ if (d && d.ok) renderComments(d); })
          .catch(function(){});
      }

      if (prevBtn) prevBtn.addEventListener('click', function(){ if (currentPage > 1) loadComments(currentPage - 1); });
      if (nextBtn) nextBtn.addEventListener('click', function(){ loadComments(currentPage + 1); });

      if (form) {
        form.addEventListener('submit', function(ev){
          ev.preventDefault();
          var text = (bodyInput ? bodyInput.value : '').trim();
          if (text.length < 3) {
            setFeedback(isEn ? 'Please write at least 3 characters.' : 'Tulis minimal 3 karakter ya.', true);
            return;
          }
          if (!editMode && termsCheck && !termsCheck.checked) {
            setFeedback(isEn ? 'Please accept the community guidelines first.' : 'Centang persetujuan diskusi sopan terlebih dahulu.', true);
            return;
          }
          if (submitBtn) submitBtn.disabled = true;
          setFeedback(isEn ? 'Sending...' : 'Mengirim tanggapan...', false);
          apiPost({
            action: editMode ? 'edit_comment' : 'add_comment',
            author_name: authorInput ? authorInput.value.trim() : '',
            body: text,
            terms_accepted: termsCheck && termsCheck.checked ? 1 : 0,
            website_hp: hpField ? hpField.value : ''
          }).then(function(d){
            if (submitBtn) submitBtn.disabled = false;
            if (!d || !d.ok) {
              setFeedback((d && d.error) || (isEn ? 'Unable to post comment.' : 'Tanggapan belum dapat diterbitkan.'), true);
              return;
            }
            setFeedback(d.notice || (isEn ? 'Comment published.' : 'Tanggapan berhasil diterbitkan.'), false);
            if (!editMode && bodyInput) {
              bodyInput.value = '';
              if (charCounter) charCounter.textContent = '0/400';
            }
            loadSummary();
            loadComments(1);
          }).catch(function(){
            if (submitBtn) submitBtn.disabled = false;
            setFeedback(isEn ? 'Connection error. Please try again.' : 'Koneksi terganggu. Coba lagi sebentar ya.', true);
          });
        });
      }

      var progBar = document.getElementById('artReadProgress');
      var artRoot = document.getElementById('medArticleRoot');
      if (progBar && artRoot) {
        var syncProg = function() {
          var rect = artRoot.getBoundingClientRect();
          var total = Math.max(1, artRoot.offsetHeight - window.innerHeight * 0.6);
          var passed = Math.max(0, -rect.top);
          var pct = Math.max(0, Math.min(100, (passed / total) * 100));
          progBar.style.width = pct.toFixed(1) + '%';
        };
        window.addEventListener('scroll', syncProg, { passive: true });
        syncProg();
      }

      loadSummary();
      loadComments(1);
      apiPost({ action: 'track_view' }).catch(function(){});
      (function(){
        var artSlug = <?= json_encode((string)($article['slug'] ?? '')) ?>;
        if (!artSlug || !navigator.sendBeacon) return;
        var startedAt = Date.now();
        var maxScroll = 0;
        var sent = false;
        var visitKey = 'vist_ec_seen_' + artSlug;
        var isReturning = false;
        try {
          isReturning = localStorage.getItem(visitKey) === '1';
          localStorage.setItem(visitKey, '1');
        } catch (e) {}
        function trackScroll(){
          var h = document.documentElement;
          var maxY = Math.max(1, h.scrollHeight - window.innerHeight);
          var pct = Math.min(100, Math.max(0, Math.round((window.scrollY / maxY) * 100)));
          if (pct > maxScroll) maxScroll = pct;
        }
        window.addEventListener('scroll', trackScroll, { passive: true });
        function flushTelemetry(){
          if (sent) return;
          sent = true;
          trackScroll();
          var sec = Math.min(1800, Math.max(1, Math.round((Date.now() - startedAt) / 1000)));
          var payload = JSON.stringify({
            slug: artSlug,
            read_seconds: sec,
            max_scroll_pct: maxScroll,
            is_returning: isReturning
          });
          navigator.sendBeacon('/api_article_telemetry.php', new Blob([payload], { type: 'application/json' }));
        }
        window.addEventListener('pagehide', flushTelemetry);
        document.addEventListener('visibilitychange', function(){ if (document.visibilityState === 'hidden') flushTelemetry(); });
      })();
    })();
    </script>

  <?php else: ?>
    <div class="section-head" style="margin-bottom:20px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'VIST Editorial · Indonesia Trends' : 'Artikel VIST · Tren Nusantara' ?></span>
        <h1 class="section-title" style="font-size:clamp(1.45rem,3vw,2rem);"><?= $lang === 'en' ? 'VIST Travel &amp; Living Articles' : 'Artikel Wisata, Hunian &amp; Gaya Hidup VIST' ?></h1>
        <p class="section-sub"><?= $lang === 'en' ? 'Long-form essays, travel dispatches, and urban living analyses crafted by VIST Editorial.' : 'Esai mendalam, laporan perjalanan, dan analisis gaya hidup Nusantara dari Redaksi VIST.' ?></p>
      </div>
    </div>
    <div class="grid-3">
      <?php
        $usedCovers = [];
        foreach ($latestList as $art):
          $at = ($lang === 'en' && !empty($art['title_en'])) ? (string)$art['title_en'] : (string)$art['title_id'];
          $ae = ($lang === 'en' && !empty($art['excerpt_en'])) ? (string)$art['excerpt_en'] : (string)$art['excerpt_id'];
          $cov = editorial_resolve_article_cover($art, $usedCovers);
          $cleanKw = editorial_clean_trend_badge((string)($art['trend_keyword'] ?? ''), (string)($art['category_tag'] ?? 'wisata'), $lang);
      ?>
        <article class="card" style="display:flex;flex-direction:column;">
          <a href="/artikel/<?= e((string)$art['slug']) ?>" style="display:block;aspect-ratio:16/10;overflow:hidden;">
            <img src="<?= e($cov) ?>" alt="<?= e($at) ?>" width="640" height="400" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
          </a>
          <div class="card-body" style="display:flex;flex-direction:column;flex:1;">
            <div style="display:flex;gap:6px;align-items:center;margin-bottom:8px;min-width:0;">
              <span class="fac-tag" style="flex-shrink:0;"><?= e(editorial_category_badge((string)$art['category_tag'], $lang)) ?></span>
              <?php if (!empty($art['trend_keyword'])): ?>
                <span style="font-size:.76rem;color:var(--accent);font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;">↗ <?= e($cleanKw) ?></span>
              <?php endif; ?>
            </div>
            <h2 class="card-title"><a href="/artikel/<?= e((string)$art['slug']) ?>"><?= e($at) ?></a></h2>
            <p style="font-size:.88rem;color:var(--muted);margin:8px 0 12px;line-height:1.55;"><?= e($ae) ?></p>
            <div style="display:flex;justify-content:space-between;align-items:center;font-size:.82rem;color:var(--muted);margin-top:auto;padding-top:8px;">
              <span><?= (int)$art['read_minutes'] ?> <?= $lang === 'en' ? 'min read' : 'mnt baca' ?></span>
              <a href="/artikel/<?= e((string)$art['slug']) ?>" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Read article →' : 'Baca selengkapnya →' ?></a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?= vist_render_menu_story_outro('artikel', isset($lang) ? (string)$lang : 'id') ?>
</main>
<?= render_site_footer($lang, $cfg ?? []) ?>
<?= vist_render_mobile_nav($lang, current_user(), 'artikel') ?>
<script src="/assets/app.js?v=110" defer></script>
<?php if ($isFireworksEdition): ?><script src="/assets/fireworks-editorial.js?v=105" defer></script><?php endif; ?>
<script src="/assets/hero-story.js?v=4" defer></script>
</body>
</html>
