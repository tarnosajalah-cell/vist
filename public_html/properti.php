<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();
track_page_visit('property');

$cfg = app_config();
$pdo = db();
$lang = current_lang();
$slug = sanitize_url_slug((string)($_GET['slug'] ?? ''));

$stmt = $pdo->prepare("SELECT p.*, u.name AS owner_name FROM properties p JOIN users u ON u.id = p.owner_id WHERE p.slug = ? AND p.status = 'published' LIMIT 1");
$stmt->execute([$slug]);
$prop = $stmt->fetch();

if (!$prop) {
    http_response_code(404);
    exit('Properti tidak ditemukan.');
}

$viewKey = 'viewed_' . (int)$prop['id'];
if (empty($_SESSION[$viewKey])) {
    $_SESSION[$viewKey] = true;
    $vStmt = $pdo->prepare('UPDATE properties SET views_count = views_count + 1 WHERE id = ?');
    $vStmt->execute([(int)$prop['id']]);
    $prop['views_count'] = (int)$prop['views_count'] + 1;
}

$pStmt = $pdo->prepare('SELECT id, file_path, is_cover FROM property_photos WHERE property_id = ? ORDER BY is_cover DESC, id ASC');
$pStmt->execute([(int)$prop['id']]);
$photos = $pStmt->fetchAll();

$relStmt = $pdo->prepare(
    "SELECT p.*, (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
     FROM properties p
     WHERE p.status = 'published' AND p.id <> ? AND (p.city_slug = ? OR p.category = ?)
     ORDER BY (p.city_slug = ?) DESC, p.is_featured DESC, p.created_at DESC
     LIMIT 3"
);
$relStmt->execute([(int)$prop['id'], $prop['city_slug'], $prop['category'], $prop['city_slug']]);
$related = $relStmt->fetchAll();

$base = seo_base_url();
$catLabel = seo_category_label((string)$prop['category']);
$unitLabel = seo_unit_label((string)$prop['price_unit']);
$canonical = $base . '/properti/' . $prop['slug'];
$ogImage = !empty($photos[0]['file_path']) ? ($base . '/' . ltrim((string)$photos[0]['file_path'], '/')) : ($base . '/assets/studio-vist.webp');
$waDigits = sanitize_whatsapp((string)$prop['whatsapp']);
$waText = 'Halo ' . $prop['owner_name'] . ', saya melihat ' . $prop['title'] . ' (' . format_rupiah((int)$prop['price_amount']) . '/' . $prop['price_unit'] . ') di VIST (vist.my.id). Apakah masih tersedia?';
$waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode($waText);
$facilities = array_filter(array_map('trim', explode(',', (string)($prop['facilities'] ?? ''))));
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $prop['title'] . ' — ' . $catLabel . ' ' . $prop['city'] . ' | VIST',
    'description' => mb_substr(strip_tags((string)$prop['description']), 0, 155),
    'canonical' => $canonical,
    'image' => $ogImage,
    'type' => 'article',
    'schemas' => seo_property_schemas($prop, $photos),
]) ?>
</head>
<body class="has-mobile-bar">
<div id="detailTrackData" class="hidden"
  data-cat="<?= e($prop['category']) ?>"
  data-city="<?= e($prop['city']) ?>"
  data-price="<?= (int)$prop['price_amount'] ?>"></div>

<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span>VIST</span>
    </a>
    <nav class="nav-actions">
      <div class="lang-pill">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="sharePropBtn" class="btn btn-sm"><?= e(t('share')) ?></button>
      <button type="button" class="btn btn-sm" data-fav-btn="<?= (int)$prop['id'] ?>">♡</button>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
    </nav>
  </div>
</header>

<main class="container section">
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="/"><?= e(t('home')) ?></a><span>/</span>
    <a href="/kategori/<?= e($prop['category']) ?>"><?= e($catLabel) ?></a><span>/</span>
    <a href="/lokasi/<?= e($prop['city_slug']) ?>"><?= e($prop['city']) ?></a><span>/</span>
    <span><?= e($prop['title']) ?></span>
  </nav>

  <div class="detail-grid">
    <div>
      <div class="gallery-main">
        <?php if (!empty($photos[0]['file_path'])): ?>
          <img id="galleryMainImg" src="/<?= e($photos[0]['file_path']) ?>" alt="<?= e($prop['title']) ?>">
        <?php else: ?>
          <img id="galleryMainImg" src="/assets/studio-vist.webp" alt="<?= e($prop['title']) ?>">
        <?php endif; ?>
      </div>

      <?php if (count($photos) > 1): ?>
      <div class="thumb-row">
        <?php foreach ($photos as $idx => $ph): ?>
          <button type="button" class="thumb-btn <?= $idx === 0 ? 'active' : '' ?>" data-thumb-src="/<?= e($ph['file_path']) ?>">
            <img src="/<?= e($ph['file_path']) ?>" alt="Foto <?= $idx + 1 ?> <?= e($prop['title']) ?>" loading="lazy">
          </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="panel" style="margin-top:20px;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <span class="pill"><?= e($catLabel) ?></span>
          <?php if ((int)$prop['is_verified'] === 1): ?>
            <span class="pill pill-ok">✓ <?= e(t('badge_verified')) ?></span>
          <?php else: ?>
            <span class="pill">Belum Terverifikasi</span>
          <?php endif; ?>
          <span class="fac-tag"><?= e(t('views_label')) ?> <?= (int)$prop['views_count'] ?>×</span>
          <span class="fac-tag"><?= e(t('updated_label')) ?> <?= e(format_date_indo((string)$prop['updated_at'])) ?></span>
        </div>

        <h1 class="section-title" style="font-size:1.7rem;margin-bottom:6px;"><?= e($prop['title']) ?></h1>
        <p class="section-sub" style="margin-bottom:16px;"><?= e($prop['city']) ?>, <?= e($prop['province']) ?> · <?= e($prop['landmark']) ?></p>

        <?php if (!empty($facilities)): ?>
        <div class="fac-list" style="margin-bottom:18px;">
          <?php foreach ($facilities as $fac): ?>
            <span class="fac-tag"><?= e($fac) ?></span>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div style="white-space:pre-line;font-size:.96rem;"><?= e($prop['description']) ?></div>

        <div style="margin-top:24px;">
          <h2 class="section-title" style="font-size:1.15rem;margin-bottom:8px;"><?= e(t('faq_title')) ?></h2>
          <details class="faq-item" open>
            <summary><?= $lang === 'en' ? 'What is the starting rate at ' . e($prop['title']) . '?' : 'Berapa tarif sewa di ' . e($prop['title']) . '?' ?></summary>
            <p><?= e(t('start_from')) ?> <?= e(format_rupiah((int)$prop['price_amount'])) ?> / <?= e($unitLabel) ?>.</p>
          </details>
          <details class="faq-item">
            <summary><?= $lang === 'en' ? 'Where is it located?' : 'Di mana lokasi dan patokan terdekatnya?' ?></summary>
            <p><?= e($prop['city']) ?>, <?= e($prop['province']) ?> · <?= e($prop['landmark']) ?>.</p>
          </details>
        </div>
      </div>
    </div>

    <aside class="panel sticky-box">
      <div class="stat-label"><?= e(t('start_from')) ?></div>
      <div class="price" style="font-size:1.75rem;margin:4px 0 14px;">
        <?= e(format_rupiah((int)$prop['price_amount'])) ?> <small>/ <?= e($unitLabel) ?></small>
      </div>

      <div style="margin-bottom:14px;">
        <label for="surveyDateInput" class="stat-label" style="display:block;margin-bottom:6px;"><?= e(t('survey_label')) ?></label>
        <input id="surveyDateInput" class="input" type="date">
      </div>

      <a class="btn btn-wa" style="width:100%;margin-bottom:10px;" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-track="<?= (int)$prop['id'] ?>">
        <?= e(t('wa_cta')) ?>
      </a>
            <button type="button" class="btn" style="width:100%;" data-fav-btn="<?= (int)$prop['id'] ?>"><?= e(t('save_fav')) ?></button>

      <?php
        $shareText = $prop['title'] . ' di ' . $prop['city'] . ' — ' . format_rupiah((int)$prop['price_amount']) . ' / ' . $unitLabel;
        $encUrl = rawurlencode($canonical);
        $encText = rawurlencode($shareText);
      ?>
      <div class="social-share-box">
        <div class="stat-label" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Share this stay' : 'Bagikan Hunian Ini' ?></div>
        <div class="social-share-row">
          <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode($shareText . ' ' . $canonical) ?>" target="_blank" rel="noopener noreferrer" aria-label="Bagikan ke WhatsApp">WhatsApp</a>
          <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="Bagikan ke Facebook">Facebook</a>
          <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= $encText ?>&amp;url=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="Bagikan ke X">X</a>
          <a class="social-pill" href="https://t.me/share/url?url=<?= $encUrl ?>&amp;text=<?= $encText ?>" target="_blank" rel="noopener noreferrer" aria-label="Bagikan ke Telegram">Telegram</a>
          <button type="button" class="social-pill" data-copy-link="<?= e($canonical) ?>"><?= $lang === 'en' ? 'Copy Link' : 'Salin Tautan' ?></button>
          <button type="button" class="social-pill" data-native-share data-share-title="<?= e($prop['title']) ?>" data-share-text="<?= e($shareText) ?>" data-share-url="<?= e($canonical) ?>"><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></button>
        </div>
      </div>

      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line);font-size:.84rem;color:var(--muted);">
        <div><?= e(t('host_label')) ?>: <strong style="color:var(--ink);"><?= e($prop['owner_name']) ?></strong></div>
        <div style="margin-top:4px;"><?= e(t('safety_tip')) ?></div>
        <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--line);display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:.76rem;">
          <a href="/disclaimer" style="text-decoration:underline;"><?= $lang === 'en' ? 'Safety Guide' : 'Panduan Aman' ?></a>
          <a href="/laporkan?ref=<?= e($prop['slug']) ?>" style="color:var(--accent);text-decoration:underline;"><?= $lang === 'en' ? 'Report Listing' : 'Laporkan Iklan Ini' ?></a>
        </div>
      </div>
    </aside>
  </div>

  <?php if (!empty($related)): ?>
  <section class="section" style="margin-top:24px;">
    <div class="section-head">
      <h2 class="section-title"><?= e(t('related_title')) ?></h2>
    </div>
    <div class="grid-3">
      <?php foreach ($related as $r):
        $rCover = !empty($r['cover_photo']) ? '/' . ltrim((string)$r['cover_photo'], '/') : '/assets/studio-vist.webp';
      ?>
      <article class="card">
        <a class="card-media" href="/properti/<?= e($r['slug']) ?>">
          <img src="<?= e($rCover) ?>" alt="<?= e($r['title']) ?>" loading="lazy">
        </a>
        <div class="card-body">
          <div class="card-loc"><?= e($r['city']) ?> · <?= e($r['landmark']) ?></div>
          <h3 class="card-title"><a href="/properti/<?= e($r['slug']) ?>"><?= e($r['title']) ?></a></h3>
          <div class="card-foot">
            <div class="price"><?= e(format_rupiah((int)$r['price_amount'])) ?> <small>/ <?= e(seo_unit_label((string)$r['price_unit'])) ?></small></div>
            <a class="btn btn-sm" href="/properti/<?= e($r['slug']) ?>"><?= e(t('btn_detail')) ?></a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<div class="mobile-bar">
  <div>
    <div class="stat-label"><?= e(t('start_from')) ?></div>
    <div class="price"><?= e(format_rupiah((int)$prop['price_amount'])) ?><small>/<?= e($unitLabel) ?></small></div>
  </div>
  <a class="btn btn-wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-track="<?= (int)$prop['id'] ?>"><?= e(t('wa_short')) ?></a>
</div>

<div id="lightboxModal" class="modal-backdrop hidden">
  <img id="lightboxImg" class="lightbox-img" src="" alt="Preview">
</div>

<script src="/assets/app.js?v=34" defer></script>
</body>
</html>
