<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/indexnow.php';
require_once dirname(__DIR__) . '/app_core/verification.php';
boot_security();

$user = require_auth();
$cfg = app_config();
$lang = current_lang();
$pdo = db();
$flashOk = '';
$flashErr = '';
$editProp = null;

if (!empty($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $eStmt = $pdo->prepare('SELECT * FROM properties WHERE id = ? AND owner_id = ? LIMIT 1');
    $eStmt->execute([$editId, (int)$user['id']]);
    $editProp = $eStmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'create_property' || $act === 'update_property') {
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

        $legalAck = (string)($_POST['listing_legal_ack'] ?? '') === '1';
        if (!$legalAck) {
            $flashErr = 'Centang pernyataan keabsahan data dan hak cipta foto terlebih dahulu.';
        } elseif (!in_array($cat, $allowedCats, true) || !in_array($unit, $allowedUnits, true)) {
            $flashErr = 'Kategori atau satuan harga tidak valid.';
        } elseif (mb_strlen($title) < 6 || $city === '' || $province === '' || $landmark === '' || $price < 10000) {
            $flashErr = 'Lengkapi judul, provinsi, kota, patokan terdekat, dan harga yang valid.';
        } elseif ($act === 'update_property') {
            $propId = (int)($_POST['property_id'] ?? 0);
            $owned = require_owned_property($propId, (int)$user['id']);
            $citySlug = make_slug($city);
            $upd = $pdo->prepare(
                'UPDATE properties SET category = ?, title = ?, province = ?, city = ?, city_slug = ?, landmark = ?, price_amount = ?, price_unit = ?, whatsapp = ?, facilities = ?, description = ?
                 WHERE id = ? AND owner_id = ?'
            );
            $upd->execute([
                $cat,
                $title,
                $province,
                $city,
                $citySlug,
                $landmark,
                $price,
                $unit,
                $wa,
                mb_substr($facilities, 0, 255),
                $desc,
                $propId,
                (int)$user['id'],
            ]);
            log_security_event((int)$user['id'], 'property_updated', (string)$owned['slug']);
            $base = seo_base_url();
            ping_indexnow_urls([$base . '/properti/' . $owned['slug']]);
            $editProp = null;
            $flashOk = 'Perubahan properti berhasil disimpan.';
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
            $flashOk = 'Properti berhasil diterbitkan. Sekarang Anda bisa mengunggah foto dari HP.';
        }
    } elseif ($act === 'delete_property') {
        $propId = (int)($_POST['property_id'] ?? 0);
        require_owned_property($propId, (int)$user['id']);
        $del = $pdo->prepare('DELETE FROM properties WHERE id = ? AND owner_id = ?');
        $del->execute([$propId, (int)$user['id']]);
        log_security_event((int)$user['id'], 'property_deleted', 'id=' . $propId);
        $flashOk = 'Listing properti berhasil dihapus.';
    } elseif ($act === 'submit_verification') {
        $propId = (int)($_POST['property_id'] ?? 0);
        $gpsCoords = trim((string)($_POST['gps_coords'] ?? ''));
        $mapsUrl = trim((string)($_POST['maps_url'] ?? ''));
        $res = submit_property_verification($propId, (int)$user['id'], $_FILES['verify_photo'] ?? [], $gpsCoords, $mapsUrl);
        if (!empty($res['ok'])) {
            $flashOk = 'Bukti verifikasi terkirim (kode ' . $res['code'] . '). Menunggu peninjauan admin tanpa perlu KTP atau video call.';
        } else {
            $flashErr = (string)($res['error'] ?? 'Gagal mengirim bukti verifikasi.');
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM properties WHERE owner_id = ? ORDER BY created_at DESC');
$stmt->execute([(int)$user['id']]);
$myProps = $stmt->fetchAll();

$totalViews = 0;
$totalWa = 0;
$photosByProp = [];
$verifyByProp = [];
foreach ($myProps as $mp) {
    $totalViews += (int)$mp['views_count'];
    $totalWa += (int)$mp['wa_clicks'];
    $ps = $pdo->prepare('SELECT id, file_path, is_cover FROM property_photos WHERE property_id = ? ORDER BY is_cover DESC, id ASC');
    $ps->execute([(int)$mp['id']]);
    $photosByProp[(int)$mp['id']] = $ps->fetchAll();
    $verifyByProp[(int)$mp['id']] = get_or_create_property_verification((int)$mp['id'], (int)$user['id']);
}

$logStmt = $pdo->prepare('SELECT event_type, ip_address, detail, created_at FROM security_logs WHERE user_id = ? AND event_type NOT LIKE "admin_%" ORDER BY id DESC LIMIT 8');
$logStmt->execute([(int)$user['id']]);
$recentLogs = $logStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => 'Dashboard Pemilik — VIST',
    'description' => 'Kelola iklan hunian, perbarui detail properti, pantau pesan WhatsApp, dan unggah foto.',
    'canonical' => seo_base_url() . '/dashboard.php',
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<a class="skip-link" href="#mainContent">Lewati ke konten utama</a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span>VIST</span></a>
    <div class="nav-actions">
      <?php if (($user['role'] ?? '') === 'admin'): ?>
        <a class="btn btn-primary btn-sm" href="/<?= e((string)($cfg['admin_secret_slug'] ?? 'v-ctrl-9x7k2m')) ?>">Panel Admin</a>
      <?php endif; ?>
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
      <a class="btn btn-sm" href="/"><?= $lang === 'en' ? 'Directory' : 'Direktori' ?></a>
      <form method="post" action="/keluar" style="margin:0;">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit"><?= $lang === 'en' ? 'Sign Out' : 'Keluar' ?></button>
      </form>
    </div>
  </div>
</header>

<main id="mainContent" class="container section">
  <div class="section-head">
    <div>
      <h1 class="section-title"><?= $lang === 'en' ? 'Hello,' : 'Halo,' ?> <?= e($user['name']) ?></h1>
      <p class="section-sub"><?= $lang === 'en' ? 'Manage your listings, complete stay details, and track WhatsApp inquiries from guests.' : 'Kelola daftar properti, lengkapi informasi hunian, dan pantau pesan WhatsApp calon tamu.' ?></p>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat-card">
      <div class="stat-label"><?= $lang === 'en' ? 'Active Listings' : 'Total Properti Aktif' ?></div>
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
        <h2 class="section-title" style="font-size:1.25rem;">
          <?= $editProp ? 'Edit Properti: ' . e($editProp['title']) : 'Pasang Iklan Hunian Baru' ?>
        </h2>
        <p class="section-sub">Setiap iklan baru atau diperbarui langsung tampil di pencarian dan halaman destinasi.</p>
      </div>
      <div style="min-width:170px;">
        <div style="display:flex;justify-content:space-between;font-size:.78rem;font-weight:700;">
          <span>Kelengkapan Info</span><span id="seoScoreText">0%</span>
        </div>
        <div class="seo-meter"><div id="seoScoreFill" class="seo-meter-fill"></div></div>
      </div>
    </div>

    <form method="post" action="/dashboard" style="display:flex;flex-direction:column;gap:12px;">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="<?= $editProp ? 'update_property' : 'create_property' ?>">
      <?php if ($editProp): ?>
        <input type="hidden" name="property_id" value="<?= (int)$editProp['id'] ?>">
      <?php endif; ?>
      <input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">

      <div class="grid-2">
        <div>
          <label class="stat-label" for="f_category">Kategori</label>
          <select id="f_category" class="select" name="category">
            <?php $curCat = (string)($editProp['category'] ?? 'kos'); ?>
            <option value="kos" <?= $curCat === 'kos' ? 'selected' : '' ?>>Kos</option>
            <option value="homestay" <?= $curCat === 'homestay' ? 'selected' : '' ?>>Homestay</option>
            <option value="apartemen" <?= $curCat === 'apartemen' ? 'selected' : '' ?>>Apartemen</option>
            <option value="penginapan" <?= $curCat === 'penginapan' ? 'selected' : '' ?>>Penginapan</option>
          </select>
        </div>
        <div>
          <label class="stat-label" for="f_title">Judul Properti</label>
          <div class="field-wrap">
            <input id="f_title" class="input" type="text" name="title" required value="<?= e((string)($editProp['title'] ?? '')) ?>" placeholder="Contoh: Vila Tropis Canggu Dekat Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_title">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_province">Provinsi</label>
          <div class="field-wrap">
            <input id="f_province" class="input" type="text" name="province" required value="<?= e((string)($editProp['province'] ?? '')) ?>" placeholder="Contoh: Bali">
            <button type="button" class="clear-btn hidden" data-clear-target="f_province">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_city">Kota / Kabupaten</label>
          <div class="field-wrap">
            <input id="f_city" class="input" type="text" name="city" required value="<?= e((string)($editProp['city'] ?? '')) ?>" placeholder="Contoh: Badung">
            <button type="button" class="clear-btn hidden" data-clear-target="f_city">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_landmark">Patokan Terdekat (Stasiun, Wisata, atau Kampus)</label>
          <div class="field-wrap">
            <input id="f_landmark" class="input" type="text" name="landmark" required value="<?= e((string)($editProp['landmark'] ?? '')) ?>" placeholder="Contoh: 5 menit ke Pantai Batu Bolong">
            <button type="button" class="clear-btn hidden" data-clear-target="f_landmark">×</button>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_facilities">Fasilitas (pisahkan dengan koma)</label>
          <div class="field-wrap">
            <input id="f_facilities" class="input" type="text" name="facilities" value="<?= e((string)($editProp['facilities'] ?? '')) ?>" placeholder="AC, WiFi 50Mbps, KM Dalam, Parkir">
            <button type="button" class="clear-btn hidden" data-clear-target="f_facilities">×</button>
          </div>
        </div>
        <div class="grid-2" style="gap:10px;">
          <div>
            <label class="stat-label" for="f_price">Tarif (Rp)</label>
            <input id="f_price" class="input" type="number" name="price_amount" min="10000" required value="<?= e((string)($editProp['price_amount'] ?? '')) ?>" placeholder="450000">
          </div>
          <div>
            <label class="stat-label" for="f_unit">Per Satuan</label>
            <?php $curUnit = (string)($editProp['price_unit'] ?? 'malam'); ?>
            <select id="f_unit" class="select" name="price_unit">
              <option value="malam" <?= $curUnit === 'malam' ? 'selected' : '' ?>>Malam</option>
              <option value="bulan" <?= $curUnit === 'bulan' ? 'selected' : '' ?>>Bulan</option>
              <option value="tahun" <?= $curUnit === 'tahun' ? 'selected' : '' ?>>Tahun</option>
            </select>
          </div>
        </div>
        <div>
          <label class="stat-label" for="f_wa">Nomor WhatsApp</label>
          <div class="field-wrap">
            <input id="f_wa" class="input" type="tel" name="whatsapp" value="<?= e((string)($editProp['whatsapp'] ?? $user['whatsapp'])) ?>" required>
            <button type="button" class="clear-btn hidden" data-clear-target="f_wa">×</button>
          </div>
        </div>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
          <label class="stat-label" for="f_description">Deskripsi Properti</label>
          <button type="button" id="generateSeoBtn" class="btn btn-sm">Rapikan Deskripsi Otomatis</button>
        </div>
        <textarea id="f_description" class="textarea" name="description" required placeholder="Jelaskan keunggulan unit, akses transportasi, dan aturan hunian..."><?= e((string)($editProp['description'] ?? '')) ?></textarea>
        <div id="seoAssistantStatus" class="stat-label" style="margin-top:4px;"></div>
      </div>

      <label class="consent-box">
        <input type="checkbox" name="listing_legal_ack" value="1" required>
        <span>Saya menyatakan data properti ini akurat, saya berwenang menayangkannya, dan foto yang diunggah tidak melanggar hak cipta pihak lain sesuai <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Syarat & Ketentuan</a>.</span>
      </label>

      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button class="btn btn-primary" type="submit"><?= $editProp ? 'Simpan Perubahan' : 'Terbitkan Properti' ?></button>
        <?php if ($editProp): ?>
          <a class="btn" href="/dashboard">Batal Edit</a>
        <?php endif; ?>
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
              <span class="fac-tag"><?= e($p['status']) ?></span>
              <h3 style="margin:6px 0 4px;font-size:1.05rem;">
                <a href="/properti/<?= e($p['slug']) ?>" target="_blank" rel="noopener noreferrer"><?= e($p['title']) ?></a>
              </h3>
              <div class="card-loc"><?= e($p['city']) ?> · <?= e(format_rupiah((int)$p['price_amount'])) ?>/<?= e($p['price_unit']) ?></div>
              <div class="card-loc" style="margin-top:4px;">Dilihat <?= (int)$p['views_count'] ?>× · Klik WA <?= (int)$p['wa_clicks'] ?>× · <?= e(format_date_indo((string)$p['created_at'])) ?></div>
            </div>
            <div style="display:flex;gap:6px;">
              <a class="btn btn-sm" href="/dashboard?edit=<?= (int)$p['id'] ?>">Edit</a>
              <form method="post" action="/dashboard" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="delete_property">
                <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-sm" type="submit">Hapus</button>
              </form>
            </div>
          </div>

          <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line);">
            <label class="stat-label" style="display:block;margin-bottom:6px;">Unggah Foto dari HP (Otomatis Dioptimalkan · Maks <?= (int)$cfg['max_photos_per_property'] ?> foto)</label>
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

            <?php $pv = $verifyByProp[(int)$p['id']] ?? null; ?>
            <div style="margin-top:14px;padding:12px;border:1px solid var(--line);border-radius:12px;background:var(--bg-soft);">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                <strong style="font-size:.88rem;">Verifikasi Properti Tanpa KTP</strong>
                <?php if ((int)$p['is_verified'] === 1 || ($pv && $pv['status'] === 'verified')): ?>
                  <span class="pill pill-ok">✓ Terverifikasi</span>
                <?php elseif ($pv && $pv['status'] === 'pending'): ?>
                  <span class="pill">Menunggu Peninjauan</span>
                <?php elseif ($pv && $pv['status'] === 'rejected'): ?>
                  <span class="pill pill-warn">Perlu Foto Ulang</span>
                <?php else: ?>
                  <span class="pill">Opsional · Lencana Kepercayaan</span>
                <?php endif; ?>
              </div>
              <?php if ((int)$p['is_verified'] === 1 || ($pv && $pv['status'] === 'verified')): ?>
                <p class="stat-label" style="margin:0;">Lencana Terverifikasi aktif di halaman publik. Foto bukti sementara telah dihapus otomatis demi privasi Anda.</p>
              <?php elseif ($pv && $pv['status'] === 'pending'): ?>
                <p class="stat-label" style="margin:0;">Bukti berkode <strong><?= e((string)$pv['challenge_code']) ?></strong> sedang ditinjau admin. Tidak perlu KTP atau video call.</p>
              <?php else: ?>
                <?php if ($pv && !empty($pv['admin_note'])): ?>
                  <p class="stat-label" style="margin:0 0 8px;color:var(--danger);"><?= e((string)$pv['admin_note']) ?></p>
                <?php endif; ?>
                <p class="stat-label" style="margin:0 0 8px;">Tulis kode <strong style="color:var(--accent);font-size:.95rem;"><?= e((string)($pv['challenge_code'] ?? 'VIST-CODE')) ?></strong> di kertas, lalu foto langsung depan bangunan/kamar bersama kertas kode tersebut.</p>
                <form method="post" enctype="multipart/form-data" style="display:grid;gap:8px;margin:0;">
                  <?= csrf_field() ?>
                  <?= honeypot_field() ?>
                  <input type="hidden" name="act" value="submit_verification">
                  <input type="hidden" name="property_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="gps_coords" id="gps_<?= (int)$p['id'] ?>" value="">
                  <input class="input" type="file" name="verify_photo" accept="image/*" capture="environment" required style="padding:8px;">
                  <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input class="input" type="url" name="maps_url" placeholder="Tautan Google Maps properti (opsional)" style="flex:1;min-width:180px;">
                    <button type="button" class="btn btn-sm" data-gps-btn="<?= (int)$p['id'] ?>">Ambil GPS</button>
                  </div>
                  <div id="gps_status_<?= (int)$p['id'] ?>" class="stat-label" style="margin:0;"></div>
                  <button type="submit" class="btn btn-primary btn-sm" style="justify-self:start;">Kirim Bukti Verifikasi</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Riwayat Keamanan Akun</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Tanggal</th><th>Aktivitas</th><th>Alamat Akses</th><th>Keterangan</th></tr>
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
<script src="/assets/app.js?v=56" defer></script>
</body>
</html>
