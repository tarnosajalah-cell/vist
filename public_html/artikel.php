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
        ? 'Human-crafted guides on Indonesian stays, tourism villages, souvenirs, and vehicle rentals curated by VIST Editorial.'
        : 'Artikel mendalam seputar wisata Nusantara, kos, apartemen, oleh-oleh, dan rental kendaraan pilihan Redaksi VIST.');

$canonicalUrl = $article ? ($base . '/artikel/' . (string)$article['slug']) : ($base . '/artikel');
$ogImg = $article && !empty($article['cover_image']) ? ($base . (string)$article['cover_image']) : ($base . '/assets/og-default.webp');
$csrfToken = csrf_token();
$currentUser = current_user();
$prefillName = is_array($currentUser) && !empty($currentUser['name']) ? (string)$currentUser['name'] : '';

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
<meta name="csrf-token" content="<?= e($csrfToken) ?>">
<style>
.art-social-dock{margin-top:24px;padding:14px 16px;border-radius:16px;background:var(--surface-2);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
.art-social-group{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.art-pill-btn{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:999px;border:1px solid var(--line);background:var(--surface);color:var(--ink);font-size:.86rem;font-weight:600;cursor:pointer;transition:transform .16s ease,border-color .16s ease,background .16s ease,color .16s ease}
.art-pill-btn:hover{border-color:var(--accent);transform:translateY(-1px)}
.art-pill-btn.is-active{background:rgba(13,148,136,.14);border-color:var(--accent);color:var(--accent)}
.art-discuss-card{max-width:860px;margin:24px auto 0;padding:clamp(18px,3.5vw,30px);border-radius:18px;background:var(--surface);border:1px solid var(--line)}
.art-starter-row{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 12px}
.art-starter-chip{font-size:.78rem;padding:5px 11px;border-radius:999px;border:1px dashed var(--line);background:var(--surface-2);color:var(--muted);cursor:pointer;transition:border-color .15s,color .15s}
.art-starter-chip:hover{border-color:var(--accent);color:var(--ink)}
.art-comment-item{padding:14px 16px;border-radius:14px;background:var(--surface-2);border:1px solid var(--line);margin-bottom:10px}
.art-comment-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;font-size:.84rem}
.art-comment-author{font-weight:700;color:var(--ink);display:inline-flex;align-items:center;gap:6px}
.art-comment-meta{color:var(--muted);font-size:.78rem}
.art-comment-body{margin:0;font-size:.94rem;line-height:1.62;color:var(--ink);white-space:pre-wrap;word-break:break-word}
.art-toast{position:fixed;bottom:22px;left:50%;transform:translateX(-50%) translateY(16px);background:#0f172a;color:#fff;padding:10px 18px;border-radius:999px;font-size:.86rem;font-weight:600;box-shadow:0 12px 30px rgba(0,0,0,.28);opacity:0;pointer-events:none;transition:opacity .2s ease,transform .2s ease;z-index:1200}
.art-toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.art-hp-field{position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none}
</style>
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
      <a class="btn btn-sm" href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
      <a class="btn btn-sm" href="/laundry">Laundry</a>
      <a class="btn btn-sm" href="/artikel"><?= $lang === 'en' ? 'All Articles' : 'Semua Artikel' ?></a>
      <a class="btn btn-primary btn-sm" href="/"><?= $lang === 'en' ? 'Explore VIST' : 'Jelajahi VIST' ?></a>
    </nav>
  </div>
</header>

<main id="mainContent" class="container" style="padding-top:24px;padding-bottom:48px;">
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
              <?= $lang === 'en' ? 'Trending Topic:' : 'Topik Populer:' ?> <?= e((string)$article['trend_keyword']) ?>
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
               href="https://wa.me/?text=<?= rawurlencode($artTitle . ' — ' . $canonicalUrl) ?>"
               target="_blank" rel="noopener noreferrer">
              <span>WhatsApp</span>
            </a>
          </div>
        </div>

        <div style="margin-top:16px;padding:16px 18px;border-radius:14px;background:var(--surface-2);border:1px solid var(--line);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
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
                 style="width:100%;padding:10px 14px;border-radius:12px;border:1px solid var(--line);background:var(--surface-2);color:var(--ink);font-size:.92rem;">
          <textarea id="artCommentBody" rows="3" maxlength="400" required
                    placeholder="<?= $lang === 'en' ? 'Write a helpful comment or question (no external links)...' : 'Tulis tanggapan, tips perjalanan, atau pertanyaan (tanpa tautan/link)...' ?>"
                    style="width:100%;padding:12px 14px;border-radius:12px;border:1px solid var(--line);background:var(--surface-2);color:var(--ink);font-size:.94rem;resize:vertical;"></textarea>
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

      loadSummary();
      loadComments(1);
      apiPost({ action: 'track_view' }).catch(function(){});
    })();
    </script>

  <?php else: ?>
    <div class="section-head" style="margin-bottom:20px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'VIST Editorial · Indonesia Trends' : 'Jurnal VIST · Tren Nusantara' ?></span>
        <h1 class="section-title" style="font-size:clamp(1.45rem,3vw,2rem);"><?= $lang === 'en' ? 'VIST Travel &amp; Living Journal' : 'Jurnal Wisata, Hunian &amp; Gaya Hidup VIST' ?></h1>
        <p class="section-sub"><?= $lang === 'en' ? 'Practical stories written in a natural editorial voice covering travel, stays, local culinary, and mobility across Indonesia.' : 'Bacaan ringan dan praktis dari Redaksi VIST seputar liburan, kos, kuliner daerah, dan transportasi Nusantara.' ?></p>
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
<footer class="footer">
  <?= render_verified_security_emblems($lang) ?>
  <div class="container footer-bottom">
    <div class="footer-copy"><strong>VIST</strong> · <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></div>
    <nav class="footer-legal" aria-label="<?= $lang === 'en' ? 'Legal links' : 'Tautan hukum' ?>">
      <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a>
      <a href="/olahraga-urban"><?= $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban' ?></a>
      <a href="/laundry">Laundry</a>
      <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a>
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat' ?></a>
      <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a>
    </nav>
  </div>
</footer>
<script src="/assets/app.js?v=102" defer></script>
</body>
</html>
