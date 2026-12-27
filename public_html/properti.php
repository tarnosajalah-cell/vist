<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/inquiries.php';
boot_security();
track_page_visit('property');

$cfg = app_config();
$pdo = db();
$lang = current_lang();
ensure_property_plan_columns($pdo);
$slug = sanitize_url_slug((string)($_GET['slug'] ?? ''));
$shortParam = sanitize_short_slug((string)($_GET['short'] ?? ''));

if ($shortParam !== '') {
    $stmt = $pdo->prepare("SELECT p.*, u.name AS owner_name FROM properties p JOIN users u ON u.id = p.owner_id WHERE (p.short_slug = ? OR p.slug = ?) AND p.status = 'published' LIMIT 1");
    $stmt->execute([$shortParam, $shortParam]);
    $prop = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("SELECT p.*, u.name AS owner_name FROM properties p JOIN users u ON u.id = p.owner_id WHERE p.slug = ? AND p.status = 'published' LIMIT 1");
    $stmt->execute([$slug]);
    $prop = $stmt->fetch();
}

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
$shareUrl = !empty($prop['short_slug']) ? ($base . '/' . $prop['short_slug']) : $canonical;
$ogImage = !empty($photos[0]['file_path']) ? ($base . '/' . ltrim((string)$photos[0]['file_path'], '/')) : ($base . '/assets/studio-vist.webp');
$waDigits = sanitize_whatsapp((string)$prop['whatsapp']);
$waText = 'Halo ' . $prop['owner_name'] . ', saya melihat ' . $prop['title'] . ' (' . format_rupiah((int)$prop['price_amount']) . '/' . $prop['price_unit'] . ') di VIST (vist.my.id). Apakah masih tersedia?';
$waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode($waText);
$facilities = array_filter(array_map('trim', explode(',', (string)($prop['facilities'] ?? ''))));
$mainPhoto = !empty($photos[0]['file_path']) ? '/' . ltrim((string)$photos[0]['file_path'], '/') : '/assets/studio-vist.webp';

$inqOk = '';
$inqErr = '';
$activeToken = trim((string)($_GET['pesan'] ?? ''));
if ($activeToken === '' && !empty($_SESSION['vist_inquiry_tokens'][(int)$prop['id']])) {
    $activeToken = (string)$_SESSION['vist_inquiry_tokens'][(int)$prop['id']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $inqAct = (string)($_POST['act'] ?? '');
    if ($inqAct === 'create_inquiry') {
        $res = create_property_inquiry($pdo, $prop, $_POST);
        if (!empty($res['ok'])) {
            header('Location: /properti/' . rawurlencode((string)$prop['slug']) . '?pesan=' . rawurlencode((string)$res['thread_token']) . '&sent=1#tanyaPemilik');
            exit;
        }
        $inqErr = (string)($res['error'] ?? 'Gagal mengirim pesan.');
    } elseif ($inqAct === 'guest_reply_inquiry') {
        $postTok = trim((string)($_POST['thread_token'] ?? ''));
        $res = add_guest_inquiry_reply($pdo, (int)$prop['id'], $postTok, (string)($_POST['reply_message'] ?? ''));
        if (!empty($res['ok'])) {
            header('Location: /properti/' . rawurlencode((string)$prop['slug']) . '?pesan=' . rawurlencode($postTok) . '&replied=1#tanyaPemilik');
            exit;
        }
        $inqErr = (string)($res['error'] ?? 'Gagal mengirim balasan.');
        $activeToken = $postTok;
    }
}

if (isset($_GET['sent']) && $_GET['sent'] === '1') {
    $inqOk = $lang === 'en'
        ? 'Your private message has been sent directly to the property owner. Save this private link to check replies anytime.'
        : 'Pesan pribadi Anda berhasil dikirim langsung ke pemilik properti. Simpan tautan ruang pesan di bawah untuk mengecek balasan kapan saja.';
} elseif (isset($_GET['replied']) && $_GET['replied'] === '1') {
    $inqOk = $lang === 'en' ? 'Your follow-up message has been sent to the owner.' : 'Balasan lanjutan Anda berhasil dikirim ke pemilik.';
}

$activeInquiry = $activeToken !== '' ? get_inquiry_by_token($pdo, (int)$prop['id'], $activeToken) : null;
$propTier = normalize_plan_tier((string)($prop['plan_tier'] ?? ''), (int)($prop['is_featured'] ?? 0));
$propYtId = ($propTier === 'pro') ? extract_youtube_video_id((string)($prop['youtube_url'] ?? '')) : null;
$inqDurations = inquiry_allowed_durations($lang);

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
        $encUrl = rawurlencode($shareUrl);
        $encText = rawurlencode($shareText);
      ?>
      <div class="social-share-box">
        <div class="stat-label" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Share this stay' : 'Bagikan Hunian Ini' ?></div>
        <div class="social-share-row">
          <a class="social-pill" href="https://wa.me/?text=<?= rawurlencode($shareText . ' ' . $shareUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp' ?>">WhatsApp</a>
          <a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Facebook' : 'Bagikan ke Facebook' ?>">Facebook</a>
          <a class="social-pill" href="https://twitter.com/intent/tweet?text=<?= $encText ?>&amp;url=<?= $encUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on X' : 'Bagikan ke X' ?>">X</a>
          <a class="social-pill" href="https://t.me/share/url?url=<?= $encUrl ?>&amp;text=<?= $encText ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $lang === 'en' ? 'Share on Telegram' : 'Bagikan ke Telegram' ?>">Telegram</a>
          <button type="button" class="social-pill" data-copy-link="<?= e($shareUrl) ?>"><?= $lang === 'en' ? 'Copy Link' : 'Salin Tautan' ?></button>
          <button type="button" class="social-pill" data-native-share data-share-title="<?= e($prop['title']) ?>" data-share-text="<?= e($shareText) ?>" data-share-url="<?= e($shareUrl) ?>"><?= $lang === 'en' ? 'Share' : 'Bagikan' ?></button>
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

  <?php if ($propYtId !== null): ?>
  <section class="section yt-tour-section" id="videoTurProperti" aria-labelledby="ytTourHeading">
    <div class="section-head" style="margin-bottom:12px;">
      <div>
        <span class="pill pill-accent" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Pro Property Video Tour' : 'Video Tur Properti · Paket Pro' ?></span>
        <h2 id="ytTourHeading" class="section-title" style="font-size:1.22rem;"><?= $lang === 'en' ? 'Watch Video Tour' : 'Lihat Video Tur Lokasi & Kamar' ?></h2>
        <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en' ? 'Click play to load the YouTube tour on demand (privacy-enhanced, zero page slowdown).' : 'Klik tombol putar untuk menonton video YouTube langsung tanpa memperlambat halaman.' ?></p>
      </div>
    </div>
    <div class="yt-facade" data-yt-id="<?= e($propYtId) ?>" data-yt-title="<?= e($prop['title']) ?>">
      <img src="https://i.ytimg.com/vi/<?= e($propYtId) ?>/hqdefault.jpg" alt="<?= e(($lang === 'en' ? 'Video tour of ' : 'Cuplikan video tur ') . $prop['title']) ?>" loading="lazy" decoding="async">
      <button type="button" class="yt-play-btn" aria-label="<?= e(($lang === 'en' ? 'Play YouTube video tour for ' : 'Putar video tur YouTube ') . $prop['title']) ?>">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
        <span><?= $lang === 'en' ? 'Play Video Tour' : 'Putar Video Tur' ?></span>
      </button>
    </div>
  </section>
  <?php endif; ?>

  <section class="section inq-panel" id="tanyaPemilik" aria-labelledby="tanyaPemilikHeading">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <span class="pill pill-ok" style="margin-bottom:6px;"><?= $lang === 'en' ? 'Private Inquiry · Guest & Owner Only' : 'Pesan Pribadi · Hanya Anda & Pemilik' ?></span>
        <h2 id="tanyaPemilikHeading" class="section-title" style="font-size:1.25rem;"><?= $lang === 'en' ? 'Message the Property Owner Privately' : 'Tanya Langsung ke Pemilik Properti' ?></h2>
        <p class="section-sub" style="margin:4px 0 0;"><?= $lang === 'en'
          ? 'Ask about room availability, survey schedules, or monthly rates. Your WhatsApp number and chat stay private.'
          : 'Tanyakan ketersediaan kamar, jadwal survei lokasi, atau rincian biaya. Nomor WhatsApp dan isi pesan Anda bersifat pribadi serta tidak tampil di publik.' ?></p>
      </div>
    </div>

    <?php if ($inqOk !== ''): ?><div class="alert alert-ok" role="status"><?= e($inqOk) ?></div><?php endif; ?>
    <?php if ($inqErr !== ''): ?><div class="alert alert-err" role="alert"><?= e($inqErr) ?></div><?php endif; ?>

    <?php if ($activeInquiry !== null):
      $privateThreadUrl = $canonical . '?pesan=' . rawurlencode((string)$activeInquiry['thread_token']) . '#tanyaPemilik';
      $inqSt = (string)$activeInquiry['status'];
      $inqStLbl = match ($inqSt) {
          'replied' => $lang === 'en' ? 'Owner Replied' : 'Sudah Dibalas Pemilik',
          'closed' => $lang === 'en' ? 'Completed' : 'Selesai',
          default => $lang === 'en' ? 'Waiting for Owner Reply' : 'Menunggu Balasan Pemilik',
      };
    ?>
    <div class="inq-card">
      <div class="inq-card-head">
        <div>
          <strong><?= e((string)$activeInquiry['guest_name']) ?></strong>
          <span class="inq-meta-line">
            <?php if (!empty($activeInquiry['checkin_date'])): ?><?= $lang === 'en' ? 'Planned check-in: ' : 'Rencana masuk: ' ?><?= e((string)$activeInquiry['checkin_date']) ?> · <?php endif; ?>
            <?= e($inqDurations[(string)$activeInquiry['stay_duration']] ?? (string)$activeInquiry['stay_duration']) ?>
          </span>
        </div>
        <span class="pill<?= $inqSt === 'replied' ? ' pill-ok' : '' ?>"><?= e($inqStLbl) ?></span>
      </div>

      <div class="inq-thread" aria-live="polite">
        <?php foreach ($activeInquiry['messages'] as $msg):
          $isOwnerMsg = ($msg['sender_role'] ?? '') === 'owner';
        ?>
        <div class="inq-bubble <?= $isOwnerMsg ? 'is-owner' : 'is-guest' ?>">
          <div class="inq-bubble-meta">
            <strong><?= e((string)$msg['sender_name']) ?><?= $isOwnerMsg ? ($lang === 'en' ? ' (Owner)' : ' (Pemilik)') : '' ?></strong>
            <time datetime="<?= e((string)$msg['created_at']) ?>"><?= e(format_date_indo((string)$msg['created_at'])) ?></time>
          </div>
          <p><?= nl2br(e((string)$msg['body'])) ?></p>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="inq-privacy-bar">
        <span><?= $lang === 'en' ? 'Bookmark or copy this private link to read owner replies later:' : 'Salin tautan ruang pesan pribadi ini agar Anda bisa mengecek balasan pemilik nanti:' ?></span>
        <button type="button" class="btn btn-sm" data-copy-link="<?= e($privateThreadUrl) ?>"><?= $lang === 'en' ? 'Copy Private Link' : 'Salin Tautan Pribadi' ?></button>
      </div>

      <?php if ($inqSt !== 'closed'): ?>
      <form method="post" action="<?= e($canonical) ?>#tanyaPemilik" class="inq-reply-form">
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <input type="hidden" name="act" value="guest_reply_inquiry">
        <input type="hidden" name="thread_token" value="<?= e((string)$activeInquiry['thread_token']) ?>">
        <label class="stat-label" for="guestReplyBody"><?= $lang === 'en' ? 'Send a follow-up message' : 'Kirim pesan lanjutan ke pemilik' ?></label>
        <div class="inq-reply-row">
          <textarea id="guestReplyBody" class="textarea" name="reply_message" rows="2" maxlength="1000" required placeholder="<?= $lang === 'en' ? 'Write your follow-up question...' : 'Tulis pertanyaan lanjutan Anda di sini...' ?>"></textarea>
          <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Send Reply' : 'Kirim Balasan' ?></button>
        </div>
      </form>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <form method="post" action="<?= e($canonical) ?>#tanyaPemilik" class="inq-card inq-form">
      <?= csrf_field() ?>
      <?= honeypot_field() ?>
      <input type="hidden" name="act" value="create_inquiry">
      <div class="inq-form-grid">
        <div>
          <label class="stat-label" for="inqGuestName"><?= $lang === 'en' ? 'Your Name' : 'Nama Anda' ?> *</label>
          <input id="inqGuestName" class="input" type="text" name="guest_name" maxlength="80" autocomplete="name" required placeholder="<?= $lang === 'en' ? 'Example: Budi Santoso' : 'Contoh: Budi Santoso' ?>">
        </div>
        <div>
          <label class="stat-label" for="inqGuestWa"><?= $lang === 'en' ? 'Active WhatsApp Number' : 'Nomor WhatsApp Aktif' ?> *</label>
          <input id="inqGuestWa" class="input" type="tel" name="guest_whatsapp" maxlength="20" autocomplete="tel" required placeholder="0812xxxxxxxx">
        </div>
        <div>
          <label class="stat-label" for="inqCheckin"><?= $lang === 'en' ? 'Planned Move-in / Survey Date' : 'Rencana Tanggal Masuk / Survei' ?></label>
          <input id="inqCheckin" class="input" type="date" name="checkin_date">
        </div>
        <div>
          <label class="stat-label" for="inqDuration"><?= $lang === 'en' ? 'Estimated Stay Duration' : 'Perkiraan Lama Sewa / Inap' ?></label>
          <select id="inqDuration" class="select" name="stay_duration">
            <?php foreach ($inqDurations as $dk => $dl): ?>
              <option value="<?= e($dk) ?>"><?= e($dl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="stat-label" for="inqMessage"><?= $lang === 'en' ? 'Private Message to Owner' : 'Pesan Pribadi untuk Pemilik' ?> *</label>
        <textarea id="inqMessage" class="textarea" name="inquiry_message" rows="3" maxlength="1000" required placeholder="<?= $lang === 'en' ? 'Hello, is this room available for next month? Can I schedule a viewing?' : 'Halo, apakah kamar ini masih tersedia untuk bulan depan? Apakah boleh survei lokasi?' ?>"></textarea>
      </div>
      <div class="inq-form-foot">
        <span class="stat-label"><?= $lang === 'en' ? 'Protected against spam · Delivered directly to the owner dashboard.' : 'Dilindungi dari spam · Terkirim langsung ke dashboard pribadi pemilik.' ?></span>
        <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Send Private Message' : 'Kirim Pesan Pribadi' ?> →</button>
      </div>
    </form>
    <?php endif; ?>
  </section>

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

<script src="/assets/app.js?v=89" defer></script>
</body>
</html>
