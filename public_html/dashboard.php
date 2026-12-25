<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/indexnow.php';
boot_security();

$user = require_auth();
$cfg = app_config();
$pdo = db();
$flashOk = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'create_property') {
        $cat = (string)($_POST['category'] ?? 'kos');
        $title = trim((string)($_POST['title'] ?? ''));
        $province = trim((string)($_POST['province'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $landmark = trim((string)($_POST['landmark'] ?? ''));
        $price = (int)($_POST['price_amount'] ?? 0);
        $unit = (string)($_POST['price_unit'] ?? 'bulan');
        $wa = sanitize_whatsapp((string)($_POST['whatsapp'] ?? $user['whatsapp']));
        $facilities = trim((string)($_POST['facilities'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        $allowedCats = ['kos', 'homestay', 'apartemen', 'penginapan'];
        $allowedUnits = ['malam', 'bulan', 'tahun'];

        if (!in_array($cat, $allowedCats, true) || !in_array($unit, $allowedUnits, true)) {
            $flashErr = 'Kategori atau satuan harga tidak valid.';
        } elseif (mb_strlen($title) < 6 || $city === '' || $province === '' || $landmark === '' || $price < 10000) {
            $flashErr = 'Lengkapi judul, provinsi, kota, patokan terdekat, dan harga yang valid.';
        } else {
            $citySlug = make_slug($city);
            $slug = make_slug($title . '-' . $city) . '-' . substr(bin2hex(random_bytes(3)), 0, 6);

            $ins = $pdo->prepare(
                'INSERT INTO properties (owner_id, category, title, slug, province, city, city_slug, landmark, price_amount, price_unit, whatsapp, facilities, description)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                (int)$user['id'],
                $cat,
                $title,
                $slug,
                $province,
                $city,
                $citySlug,
                $landmark,
                $price,
                $unit,
                $wa,
                mb_substr($facilities, 0, 255),
                $desc,
            ]);
            log_security_event((int)$user['id'], 'property_created', $slug);
            $base = seo_base_url();
            ping_indexnow_urls([
                $base . '/properti/' . $slug,
                $base . '/lokasi/' . $citySlug,
                $base . '/kategori/' . $cat,
            ]);
            $flashOk = 'Properti berhasil diterbitkan dan dikirim ke mesin pencari (IndexNow). Sekarang Anda bisa mengunggah foto dari HP.';
        }
    } elseif ($act === 'delete_property') {
        $propId = (int)($_POST['property_id'] ?? 0);
        require_owned_property($propId, (int)$user['id']);
        $del = $pdo->prepare('DELETE FROM properties WHERE id = ? AND owner_id = ?');
        $del->execute([$propId, (int)$user['id']]);
        log_security_event((int)$user['id'], 'property_deleted', 'id=' . $propId);
        $flashOk = 'Listing properti berhasil dihapus.';
    }
}

$stmt = $pdo->prepare('SELECT * FROM properties WHERE owner_id = ? ORDER BY created_at DESC');
$stmt->execute([(int)$user['id']]);
$myProps = $stmt->fetchAll();

$totalViews = 0;
$totalWa = 0;
$photosByProp = [];
foreach ($myProps as $mp) {
    $totalViews += (int)$mp['views_count'];
    $totalWa += (int)$mp['wa_clicks'];
    $ps = $pdo->prepare('SELECT id, file_path, is_cover FROM property_photos WHERE property_id = ? ORDER BY is_cover DESC, id ASC');
    $ps->execute([(int)$mp['id']]);
    $photosByProp[(int)$mp['id']] = $ps->fetchAll();
}

$logStmt = $pdo->prepare('SELECT event_type, ip_address, detail, created_at FROM security_logs WHERE user_id = ? ORDER BY id DESC LIMIT 8');
$logStmt->execute([(int)$user['id']]);
$recentLogs = $logStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<?= seo_render_head([
    'title' => 'Dashboard Pemilik — VIST',
    'description' => 'Kelola iklan hunian, pantau performa klik WhatsApp, dan unggah foto WebP.',
    'canonical' => seo_base_url() . '/dashboard.php',
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span>VIST</span></a>
    <div class="nav-actions">
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
      <a class="btn btn-sm" href="/">Direktori</a>
      <form method="post" action="/logout.php" style="margin:0;">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit">Keluar</button>
      </form>
    </div>
  </div>
</header>

<main class="container section">
  <div class="section-head">
    <div>
      <h1 class="section-title">Halo, <?= e($user['name']) ?></h1>
      <p class="section-sub">Kelola listing properti, optimasi skor SEO, dan pantau klik WhatsApp calon penyewa.</p>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat-card">
      <div class="stat-label">Total Properti Aktif</div>
      <div class="stat-val"><?= count($myProps) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Total Dilihat</div>
      <div class="stat-val"><?= $totalViews ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label">Klik Tombol WhatsApp</div>
      <div class="stat-val" style="color:var(--ok);"><?= $totalWa ?></div>
    </div>
  </div>

  <?php if ($flashOk !== ''): ?><div class="alert alert-ok"><?= e($flashOk) ?></div><?php endif; ?>
  <?php if ($flashErr !== ''): ?><div class="alert alert-err"><?= e($flashErr) ?></div><?php endif; ?>

  <div class="panel" style="margin-bottom:26px;">
    <div class="section-head" style="margin-bottom:14px;">
      <div>
        <h2 class="section-title" style="font-size:1.25rem;">Pasang Iklan Hunian Baru</h2>
        <p class="section-sub">Setiap iklan baru otomatis diindeks ke sitemap, RSS feed, dan IndexNow.</p>
      </div>
      <div style="min-width:170px;">
        <div style="display:flex;justify-content:space-between;font-size:.78rem;font-weight:700;">
          <span>Skor SEO</span><span id="seoScoreText">0%</span>
        </div>
        <div class="seo-meter"><div id="seoScoreFill" class="seo-meter-fill"></div></div>
      </div>
    </div>

    <form method="post" action="/dashboard.php" style="display:flex;flex-direction:column;gap:12px;">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="create_property">
      <input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">

      <div class="grid-2">
        <div>
          <label class="stat-label" for="f_category">Kategori</label>
          <select id="f_category" class="select" name="category">
            <option value="kos">Kos</option>
            <option value="homestay">Homestay</option>
            <option value="apartemen">Apartemen</option>
            <option value="penginapan">Penginapan</option>
          </select>
        </div>
        <div>
          <label class="stat-label" for="f_title">Judul Properti</label>
          <div class="field-wrap">
            <input id="f_title" class="input" type="text" name="title" required placeholder="Contoh: Vila Tropis Canggu Dekat Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_title">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_province">Provinsi</label>
          <div class="field-wrap">
            <input id="f_province" class="input" type="text" name="province" required placeholder="Contoh: Bali">
            <button type="button" class="clear-btn hidden" data-clear-target="f_province">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_city">Kota / Kabupaten</label>
          <div class="field-wrap">
            <input id="f_city" class="input" type="text" name="city" required placeholder="Contoh: Badung">
            <button type="button" class="clear-btn hidden" data-clear-target="f_city">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_landmark">Patokan Terdekat (Kunci SEO)</label>
          <div class="field-wrap">
            <input id="f_landmark" class="input" type="text" name="landmark" required placeholder="Contoh: 5 menit ke Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_landmark">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_facilities">Fasilitas (pisahkan dengan koma)</label>
          <div class="field-wrap">
            <input id="f_facilities" class="input" type="text" name="facilities" placeholder="AC, WiFi 50Mbps, KM Dalam, Parkir">
            <button type="button" class="clear-btn hidden" data-clear-target="f_facilities">×</button>
          </div>
        </div>
        <div class="grid-2" style="gap:10px;">
          <div>
            <label class="stat-label" for="f_price">Tarif (Rp)</label>
            <input id="f_price" class="input" type="number" name="price_amount" min="10000" required placeholder="450000">
          </div>
          <div>
            <label class="stat-label" for="f_unit">Per Satuan</label>
            <select id="f_unit" class="select" name="price_unit">
              <option value="malam">Malam</option>
              <option value="bulan">Bulan</option>
              <option value="tahun">Tahun</option>
            </select>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_wa">Nomor WhatsApp</label>
          <div class="field-wrap">
            <input id="f_wa" class="input" type="tel" name="whatsapp" value="<?= e($user['whatsapp']) ?>" required>
            <button type="button" class="clear-btn hidden" data-clear-target="f_wa">×</button>
          </div>
        </div>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
          <label class="stat-label" for="f_description">Deskripsi Properti</label>
          <button type="button" id="generateSeoBtn" class="btn btn-sm">Rapikan Deskripsi SEO Otomatis</button>
        </div>
        <textarea id="f_description" class="textarea" name="description" required placeholder="Jelaskan keunggulan unit, akses transportasi, dan aturan hunian..."></textarea>
        <div id="seoAssistantStatus" class="stat-label" style="margin-top:4px;"></div>
      </div>

      <div>
        <button class="btn btn-primary" type="submit">Terbitkan Properti</button>
      </div>
    </form>
  </div>

  <section style="margin-bottom:28px;">
    <h2 class="section-title" style="margin-bottom:14px;">Properti Anda (<?= count($myProps) ?>)</h2>
    <?php if (empty($myProps)): ?>
      <div class="panel">Belum ada properti yang diterbitkan.</div>
    <?php else: ?>
      <div class="grid-2">
        <?php foreach ($myProps as $p):
          $pPhotos = $photosByProp[(int)$p['id']] ?? [];
        ?>
        <div class="panel">
          <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
            <div>
              <span class="fac-tag"><?= e(seo_category_label((string)$p['category'])) ?></span>
              <h3 style="margin:6px 0 4px;font-size:1.05rem;">
                <a href="/properti/<?= e($p['slug']) ?>" target="_blank"><?= e($p['title']) ?></a>
              </h3>
              <div class="card-loc"><?= e($p['city']) ?> · <?= e(format_rupiah((int)$p['price_amount'])) ?>/<?= e($p['price_unit']) ?></div>
              <div class="card-loc" style="margin-top:4px;">Dilihat <?= (int)$p['views_count'] ?>× · Klik WA <?= (int)$p['wa_clicks'] ?>× · <?= e(format_date_indo((string)$p['created_at'])) ?></div>
            </div>
            <form method="post" action="/dashboard.php" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="delete_property">
              <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-sm" type="submit">Hapus</button>
            </form>
          </div>

          <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line);">
            <label class="stat-label" style="display:block;margin-bottom:6px;">Unggah Foto dari HP (Otomatis WebP · Maks <?= (int)$cfg['max_photos_per_property'] ?> foto)</label>
            <input class="photo-input input" type="file" accept="image/jpeg,image/png,image/webp" data-upload-prop="<?= (int)$p['id'] ?>">
            <div id="status_<?= (int)$p['id'] ?>" class="stat-label" style="margin-top:6px;"></div>

            <?php if (!empty($pPhotos)): ?>
            <div class="thumb-row">
              <?php foreach ($pPhotos as $ph): ?>
              <div style="position:relative;">
                <img src="/<?= e($ph['file_path']) ?>" alt="Foto properti" style="width:76px;height:58px;object-fit:cover;border-radius:8px;">
                <form method="post" action="/delete_photo.php" style="position:absolute;top:2px;right:2px;margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
                  <button type="submit" style="width:20px;height:20px;border:none;border-radius:999px;background:rgba(20,20,20,.8);color:#fff;font-size:.75rem;cursor:pointer;">×</button>
                </form>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Log Aktivitas Keamanan Akun</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Tanggal</th><th>Aktivitas</th><th>IP</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
          <?php foreach ($recentLogs as $lg): ?>
          <tr>
            <td><?= e(format_date_indo((string)$lg['created_at'])) ?></td>
            <td><?= e($lg['event_type']) ?></td>
            <td><?= e($lg['ip_address']) ?></td>
            <td><?= e($lg['detail']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<script src="/assets/app.js?v=5" defer></script>
</body>
</html>
