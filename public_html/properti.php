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
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<div id="detailTrackData" class="hidden"
  data-cat="<?= e($prop['category']) ?>"
  data-city="<?= e($prop['city']) ?>"
  data-price="<?= (int)$prop['price_amount'] ?>"
  data-title="<?= e($prop['title']) ?>"
  data-url="/properti/<?= e($prop['slug']) ?>"
  data-photo="<?= e($mainPhoto) ?>"
  data-price-text="<?= e(format_rupiah((int)$prop['price_amount']) . '/' . $unitLabel) ?>"></div>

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
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
    </nav>
  </div>
</header>

<main id="mainContent" class="container section">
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
            <span class="pill"><?= $lang === 'en' ? 'Unverified' : 'Belum Terverifikasi' ?></span>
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
          <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode($shareText . ' ' . $canonical) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?>">WhatsApp</a>
          <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Facebook' : 'Bagikan ke Facebook' ?>">Facebook</a>
          <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= $encText ?>&amp;url=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on X' : 'Bagikan ke X' ?>">X</a>
          <a class="social-pill" href="https://t.me/share/url?url=<?= $encUrl ?>&amp;text=<?= $encText ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Telegram' : 'Bagikan ke Telegram' ?>">Telegram</a>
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

<footer class="footer">
  <div class="container footer-top">
    <div class="footer-brand-col">
      <a class="brand" href="/">
        <span class="brand-dot"></span>
        <span>VIST</span>
        <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
      </a>
      <p class="footer-tagline"><?= $lang === 'en'
        ? 'Direct Indonesian directory for boarding rooms, apartments, homestays, and stays across 38 provinces with 0% booking commission.'
        : 'Direktori langsung kos, apartemen, homestay, dan penginapan di 38 provinsi Indonesia tanpa komisi perantara.' ?></p>
    </div>
    <div class="footer-tags" aria-label="<?= $lang === 'en' ? 'Popular categories' : 'Kategori populer' ?>">
      <a class="footer-tag" href="/kategori/kos"><?= $lang === 'en' ? 'Boarding Rooms' : 'Kos' ?></a>
      <a class="footer-tag" href="/kategori/apartemen"><?= $lang === 'en' ? 'Apartments' : 'Apartemen' ?></a>
      <a class="footer-tag" href="/kategori/homestay">Homestay</a>
      <a class="footer-tag" href="/kategori/penginapan"><?= $lang === 'en' ? 'Stays & Villas' : 'Penginapan' ?></a>
      <a class="footer-tag" href="/#destinasiNusantara"><?= $lang === 'en' ? 'Destinations' : 'Destinasi Nusantara' ?></a>
      <a class="footer-tag" href="/masuk"><?= $lang === 'en' ? 'List Free' : 'Pasang Iklan Gratis' ?></a>
    </div>
  </div>

  <div class="container footer-trust-wrap">
    <div class="footer-trust-row" aria-label="<?= $lang === 'en' ? 'Active site protection' : 'Perlindungan situs aktif' ?>">
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Your browsing and personal data stay protected' : 'Koneksi aman dan data Anda tetap terlindungi' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><path d="M7.5 9V7.5a2.5 2.5 0 0 1 5 0V9" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/><rect x="6" y="9" width="8" height="5.5" rx="1.5" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Secure Connection' : 'Koneksi Aman' ?></strong><small><?= $lang === 'en' ? 'Protected Data' : 'Data Terlindungi' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Reliable access and continuous site protection' : 'Akses stabil dengan perlindungan situs aktif' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0369A1"/><path d="M6.5 13h7.2a2.3 2.3 0 0 0 .3-4.58A3.5 3.5 0 0 0 7.2 7.8 2.6 2.6 0 0 0 6.5 13Z" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Reliable Access' : 'Akses Stabil' ?></strong><small><?= $lang === 'en' ? 'Active Site Protection' : 'Perlindungan Situs Aktif' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Automated spam protection' : 'Perlindungan otomatis dari spam' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#047857"/><path d="M10 4.5 14.5 6.5v3.3c0 2.7-1.9 4.9-4.5 5.7-2.6-.8-4.5-3-4.5-5.7V6.5L10 4.5Z" fill="#FFFFFF"/><path d="m8 10.1 1.4 1.4 2.8-2.8" fill="none" stroke="#047857" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Human Verification' : 'Verifikasi Manusia' ?></strong><small><?= $lang === 'en' ? 'Spam-Free Browsing' : 'Bebas Spam Otomatis' ?></small></span>
      </span>
      <span class="sec-badge" title="<?= $lang === 'en' ? 'Two-step verification for host accounts' : 'Verifikasi dua langkah untuk akun pemilik' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><circle cx="8.2" cy="10" r="2.4" fill="none" stroke="#FFFFFF" stroke-width="1.7"/><path d="M10.6 10h4.2m-1.5 0v2m-1.5-2v1.4" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Account Security' : 'Keamanan Akun' ?></strong><small><?= $lang === 'en' ? 'Two-Step Verification' : 'Verifikasi Dua Langkah' ?></small></span>
      </span>
      <a class="sec-badge" href="/syarat-ketentuan#hak-cipta" style="text-decoration:none;color:inherit;" title="<?= $lang === 'en' ? 'Protected against site cloning under Copyright Law and DMCA' : 'Dilindungi dari kloning situs berdasarkan UU Hak Cipta dan DMCA' ?>">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F172A"/><circle cx="10" cy="10" r="4.6" fill="none" stroke="#FFFFFF" stroke-width="1.5"/><path d="M11.7 8.4a2.4 2.4 0 1 0 0 3.2" fill="none" stroke="#FFFFFF" stroke-width="1.5" stroke-linecap="round"/></svg>
        <span class="sec-badge-text"><strong><?= $lang === 'en' ? 'Copyright Protected' : 'Hak Cipta Dilindungi' ?></strong><small><?= $lang === 'en' ? 'Anti-Cloning &amp; DMCA' : 'Anti-Kloning &amp; DMCA' ?></small></span>
      </a>
    </div>
  </div>

  <div class="container footer-bottom">
    <div class="footer-copy">
      &copy; <?= date('Y') ?> <strong>VIST</strong> — <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?> (vist.my.id). <?= $lang === 'en' ? 'All rights reserved.' : 'Seluruh hak cipta dilindungi.' ?>
    </div>
    <nav class="footer-legal" aria-label="<?= $lang === 'en' ? 'Legal links' : 'Tautan hukum' ?>">
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat &amp; Ketentuan' ?></a>
      <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a>
      <a href="/disclaimer">Disclaimer</a>
      <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a>
      <a href="/sitemap.xml">Sitemap</a>
    </nav>
  </div>
</footer>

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

<script src="/assets/app.js?v=47" defer></script>
</body>
</html>
