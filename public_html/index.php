<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();

$cfg = app_config();
$pdo = db();
$user = current_user();

$q = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? ''));
$citySlug = trim((string)($_GET['city_slug'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'terbaru'));
$maxPrice = (int)($_GET['max_price'] ?? 0);

$allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan'];
if (!in_array($cat, $allowedCats, true)) {
    $cat = '';
}

$where = ["p.status = 'published'"];
$params = [];

if ($q !== '') {
    $where[] = '(p.title LIKE ? OR p.city LIKE ? OR p.province LIKE ? OR p.landmark LIKE ? OR p.facilities LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($cat !== '') {
    $where[] = 'p.category = ?';
    $params[] = $cat;
}
if ($citySlug !== '') {
    $where[] = 'p.city_slug = ?';
    $params[] = $citySlug;
}
if ($maxPrice > 0) {
    $where[] = 'p.price_amount <= ?';
    $params[] = $maxPrice;
}

$orderBy = match ($sort) {
    'termurah' => 'p.price_amount ASC, p.created_at DESC',
    'populer' => 'p.views_count DESC, p.is_featured DESC, p.created_at DESC',
    default => 'p.is_featured DESC, p.created_at DESC',
};

$sql = "SELECT p.*, (SELECT file_path FROM property_photos ph WHERE ph.property_id = p.id ORDER BY ph.is_cover DESC, ph.id ASC LIMIT 1) AS cover_photo
        FROM properties p
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $orderBy . "
        LIMIT 36";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$properties = $stmt->fetchAll();

$locations = $pdo->query('SELECT province, city, city_slug, landmark FROM locations ORDER BY id ASC LIMIT 8')->fetchAll();

$activeCityName = '';
if ($citySlug !== '') {
    $cStmt = $pdo->prepare('SELECT city FROM locations WHERE city_slug = ? LIMIT 1');
    $cStmt->execute([$citySlug]);
    $activeCityName = (string)($cStmt->fetchColumn() ?: ucwords(str_replace('-', ' ', $citySlug)));
}

$base = seo_base_url();
$pageTitle = $cfg['app_name'] . ' — ' . $cfg['app_tagline'];
$pageDesc = 'Temukan kos, homestay, apartemen, dan penginapan terverifikasi di seluruh Indonesia langsung dari pemilik tanpa perantara.';
$canonical = $base . '/';

if ($cat !== '' && $activeCityName !== '') {
    $pageTitle = seo_category_label($cat) . ' di ' . $activeCityName . ' — ' . $cfg['app_name'];
    $pageDesc = 'Daftar ' . strtolower(seo_category_label($cat)) . ' strategis di ' . $activeCityName . ' dengan foto asli dan kontak WhatsApp pengelola langsung.';
    $canonical = $base . '/lokasi/' . $citySlug . '?cat=' . $cat;
} elseif ($activeCityName !== '') {
    $pageTitle = 'Kos, Homestay & Penginapan di ' . $activeCityName . ' — ' . $cfg['app_name'];
    $pageDesc = 'Pilihan kos, homestay, apartemen, dan penginapan nyaman di ' . $activeCityName . ' lengkap dengan tarif terbaru dan kontak langsung.';
    $canonical = $base . '/lokasi/' . $citySlug;
} elseif ($cat !== '') {
    $pageTitle = seo_category_label($cat) . ' Pilihan Seluruh Indonesia — ' . $cfg['app_name'];
    $pageDesc = 'Cari ' . strtolower(seo_category_label($cat)) . ' nyaman di berbagai kota Indonesia langsung dari pemilik.';
    $canonical = $base . '/kategori/' . $cat;
}

$websiteSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => $cfg['app_name'],
    'url' => $base . '/',
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => $base . '/?q={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<?= seo_render_head([
    'title' => $pageTitle,
    'description' => $pageDesc,
    'canonical' => $canonical,
    'schemas' => [$websiteSchema],
]) ?>
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span><?= e($cfg['app_name']) ?></span>
    </a>
    <nav class="nav-actions">
      <button type="button" id="pwaInstallBtn" class="btn btn-sm hidden">Pasang App</button>
      <button type="button" id="favFilterBtn" class="btn btn-sm">Favorit <span id="favCountBadge" class="badge-count">0</span></button>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Ubah tema">☾</button>
      <?php if ($user): ?>
        <a class="btn btn-primary btn-sm" href="/dashboard.php">Dashboard Pemilik</a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="/auth.php">Pasang Iklan Gratis</a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<main class="container">
  <section class="hero">
    <span class="hero-eyebrow">Direktori Hunian Nasional</span>
    <?php if ($activeCityName !== ''): ?>
      <h1>Hunian pilihan di <?= e($activeCityName) ?>.</h1>
    <?php elseif ($cat !== ''): ?>
      <h1><?= e(seo_category_label($cat)) ?> nyaman di seluruh Indonesia.</h1>
    <?php else: ?>
      <h1>Temukan hunian tepat, langsung dari pemiliknya.</h1>
    <?php endif; ?>
    <p class="hero-sub">Jelajahi kos, homestay, apartemen, dan penginapan strategis dekat kampus, bandara, kawasan industri, hingga destinasi wisata tanpa perantara.</p>

    <form class="search-panel" method="get" action="/">
      <div class="search-grid">
        <div class="field-wrap">
          <input id="qInput" class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Cari kota, patokan, atau fasilitas (contoh: BSD, AC, Bandara)...">
          <button type="button" class="clear-btn hidden" data-clear-target="qInput" aria-label="Hapus pencarian">×</button>
        </div>
        <select class="select" name="cat" aria-label="Kategori hunian">
          <option value="">Semua Kategori</option>
          <?php foreach ($allowedCats as $c): ?>
            <option value="<?= e($c) ?>" <?= $cat === $c ? 'selected' : '' ?>><?= e(seo_category_label($c)) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="select" name="sort" aria-label="Urutkan">
          <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Unggulan & Terbaru</option>
          <option value="termurah" <?= $sort === 'termurah' ? 'selected' : '' ?>>Tarif Termurah</option>
          <option value="populer" <?= $sort === 'populer' ? 'selected' : '' ?>>Paling Banyak Dilihat</option>
        </select>
        <button class="btn btn-primary" type="submit">Cari Hunian</button>
      </div>
      <div class="chip-row">
        <a class="chip <?= $cat === '' && $citySlug === '' ? 'active' : '' ?>" href="/">Semua</a>
        <?php foreach ($allowedCats as $c): ?>
          <a class="chip <?= $cat === $c ? 'active' : '' ?>" href="/kategori/<?= e($c) ?>"><?= e(seo_category_label($c)) ?></a>
        <?php endforeach; ?>
        <?php foreach ($locations as $loc): ?>
          <a class="chip <?= $citySlug === $loc['city_slug'] ? 'active' : '' ?>" href="/lokasi/<?= e($loc['city_slug']) ?>"><?= e($loc['city']) ?></a>
        <?php endforeach; ?>
      </div>
    </form>
  </section>

  <section id="recShelf" class="rec-shelf hidden">
    <div class="section-head">
      <div>
        <h2 class="section-title">Rekomendasi Untuk Anda</h2>
        <p class="section-sub">Disesuaikan otomatis dengan kota, kategori, dan kisaran tarif yang baru saja Anda lihat.</p>
      </div>
    </div>
    <div id="recGrid" class="grid-3"></div>
  </section>

  <section class="section">
    <div class="section-head">
      <div>
        <h2 class="section-title">Katalog Hunian</h2>
        <p class="section-sub"><?= count($properties) ?> properti tersedia<?= $activeCityName !== '' ? ' di ' . e($activeCityName) : '' ?>.</p>
      </div>
      <?php if ($q !== '' || $cat !== '' || $citySlug !== '' || $maxPrice > 0): ?>
        <a class="btn btn-sm" href="/">Reset Filter</a>
      <?php endif; ?>
    </div>

    <?php if (empty($properties)): ?>
      <div class="panel">
        <p>Belum ada hunian yang cocok dengan pencarian Anda. Coba ubah kata kunci atau jadilah pemilik pertama yang memasang iklan di area ini.</p>
        <a class="btn btn-primary btn-sm" href="/auth.php">Pasang Iklan Sekarang</a>
      </div>
    <?php else: ?>
      <div class="grid-3">
        <?php foreach ($properties as $p):
          $propUrl = '/properti/' . $p['slug'];
          $priceText = format_rupiah((int)$p['price_amount']) . '/' . $p['price_unit'];
          $facs = array_slice(array_filter(array_map('trim', explode(',', (string)($p['facilities'] ?? '')))), 0, 3);
        ?>
        <article class="card"
          data-prop-card
          data-prop-id="<?= (int)$p['id'] ?>"
          data-cat="<?= e($p['category']) ?>"
          data-city="<?= e($p['city']) ?>"
          data-price="<?= (int)$p['price_amount'] ?>"
          data-featured="<?= (int)$p['is_featured'] ?>">
          <div class="card-media">
            <a href="<?= e($propUrl) ?>">
              <?php if (!empty($p['cover_photo'])): ?>
                <img src="/<?= e($p['cover_photo']) ?>" alt="<?= e($p['title']) ?>" loading="lazy" decoding="async">
              <?php else: ?>
                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--muted);font-weight:600;font-size:.85rem;">Belum ada foto</div>
              <?php endif; ?>
            </a>
            <div class="card-badges">
              <span class="pill"><?= e(seo_category_label((string)$p['category'])) ?></span>
              <?php if ((int)$p['is_featured'] === 1): ?>
                <span class="pill pill-accent">Unggulan</span>
              <?php endif; ?>
              <?php if ((int)$p['is_verified'] === 1): ?>
                <span class="pill pill-ok">Terverifikasi</span>
              <?php endif; ?>
            </div>
            <div class="card-tools">
              <button type="button" class="tool-fab" data-fav-btn="<?= (int)$p['id'] ?>" aria-label="Simpan favorit">♡</button>
              <button type="button" class="tool-fab"
                data-cmp-btn="<?= (int)$p['id'] ?>"
                data-title="<?= e($p['title']) ?>"
                data-cat="<?= e(seo_category_label((string)$p['category'])) ?>"
                data-city="<?= e($p['city']) ?>"
                data-landmark="<?= e($p['landmark']) ?>"
                data-price-text="<?= e($priceText) ?>"
                data-facilities="<?= e($p['facilities'] !== '' ? $p['facilities'] : '-') ?>"
                data-url="<?= e($propUrl) ?>"
                aria-label="Bandingkan">⇄</button>
            </div>
          </div>
          <div class="card-body">
            <div class="card-loc"><?= e($p['city']) ?>, <?= e($p['province']) ?> · <?= e($p['landmark']) ?></div>
            <h3 class="card-title"><a href="<?= e($propUrl) ?>"><?= e($p['title']) ?></a></h3>
            <?php if (!empty($facs)): ?>
              <div class="fac-list">
                <?php foreach ($facs as $f): ?>
                  <span class="fac-tag"><?= e($f) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="card-foot">
              <div class="price"><?= e(format_rupiah((int)$p['price_amount'])) ?> <small>/ <?= e($p['price_unit']) ?></small></div>
              <a class="btn btn-sm" href="<?= e($propUrl) ?>">Lihat Detail</a>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<div id="compareBar" class="compare-bar hidden">
  <span><strong id="compareBarCount">0</strong> properti dipilih</span>
  <button type="button" id="openCompareModal" class="btn btn-primary btn-sm">Bandingkan</button>
  <button type="button" id="clearCompareBtn" class="btn btn-sm">Reset</button>
</div>

<div id="compareModal" class="modal-backdrop hidden">
  <div class="modal-card">
    <div class="section-head">
      <h3 class="section-title">Perbandingan Hunian</h3>
      <button type="button" id="closeCompareModal" class="btn btn-sm">Tutup ×</button>
    </div>
    <div id="compareModalBody"></div>
  </div>
</div>

<footer class="footer">
  <div class="container footer-grid">
    <div>
      <strong><?= e($cfg['app_name']) ?></strong> — <?= e($cfg['app_tagline']) ?>
    </div>
    <div>
      <a href="/sitemap.xml">Sitemap XML</a> · <a href="/auth.php">Portal Pemilik</a>
    </div>
  </div>
</footer>

<script src="/assets/app.js?v=3" defer></script>
</body>
</html>
