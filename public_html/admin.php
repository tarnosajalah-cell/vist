<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/indexnow.php';
boot_security();
send_no_cache_headers();
header('X-Robots-Tag: noindex, nofollow, noarchive');

$cfg = app_config();
$secretSlug = (string)($cfg['admin_secret_slug'] ?? 'v-ctrl-9x7k2m');
$gate = (string)($_GET['gate'] ?? '');
if ($gate === '' || !hash_equals($secretSlug, $gate)) {
    http_response_code(404);
    exit('404 Not Found');
}

$adminPath = '/' . $secretSlug;
$adminUser = current_user();
if (!$adminUser) {
    $loginErr = '';
    $dummyHash = '$2y$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMUW';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['act'] ?? '') === 'admin_login') {
        verify_csrf();
        verify_honeypot();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if (!check_rate_limit('admin_login', client_ip() . '|' . $email, 5, 900)) {
            $loginErr = 'Terlalu banyak percobaan. Coba 15 menit lagi.';
        } else {
            $stmt = db()->prepare("SELECT id, password_hash, role FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            $targetHash = $row ? (string)$row['password_hash'] : $dummyHash;
            $valid = password_verify($password, $targetHash);
            if (!$row || !$valid || ($row['role'] ?? '') !== 'admin') {
                log_security_event($row ? (int)$row['id'] : null, 'admin_login_failed', $email);
                $loginErr = 'Kredensial tidak sah.';
            } else {
                maybe_rehash_password((int)$row['id'], $password, (string)$row['password_hash']);
                $now = time();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$row['id'];
                $_SESSION['_last_seen'] = $now;
                $_SESSION['_created_at'] = $now;
                $_SESSION['_rotated_at'] = $now;
                log_security_event((int)$row['id'], 'admin_login_success', $email);
                header('Location: ' . $adminPath);
                exit;
            }
        }
    }
    echo '<!DOCTYPE html><html lang="id"><head>' . seo_render_head([
        'title' => 'Control Gate',
        'description' => 'Restricted',
        'canonical' => seo_base_url() . $adminPath,
        'robots' => 'noindex, nofollow',
    ]) . '</head><body><main class="container section" style="max-width:420px;margin-top:48px;"><div class="panel">';
    echo '<h1 class="section-title" style="font-size:1.3rem;margin-bottom:14px;">Admin Sign-In</h1>';
    if ($loginErr !== '') {
        echo '<div class="alert alert-err">' . e($loginErr) . '</div>';
    }
    echo '<form method="post" action="' . e($adminPath) . '" style="display:flex;flex-direction:column;gap:12px;">';
    echo csrf_field();
    echo '<input type="hidden" name="act" value="admin_login">';
    echo '<input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">';
    echo '<input class="input" type="email" name="email" required autocomplete="email" placeholder="Email Admin">';
    echo '<input class="input" type="password" name="password" required autocomplete="current-password" placeholder="Kata Sandi">';
    echo '<button class="btn btn-primary" type="submit">Masuk</button>';
    echo '</form></div></main><script src="/assets/app.js?v=7" defer></script></body></html>';
    exit;
}

if (($adminUser['role'] ?? '') !== 'admin') {
    log_security_event((int)$adminUser['id'], 'admin_access_denied', $gate);
    http_response_code(404);
    exit('404 Not Found');
}
$admin = $adminUser;
$pdo = db();
$flashOk = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = (string)($_POST['act'] ?? '');
    $targetId = (string)($_POST['target_id'] ?? '');
    $sig = (string)($_POST['sig'] ?? '');

    if ($act === 'add_location') {
        $prov = trim((string)($_POST['province'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $land = trim((string)($_POST['landmark'] ?? ''));
        if ($prov === '' || $city === '' || $land === '') {
            $flashErr = 'Isi provinsi, kota, dan patokan.';
        } else {
            $citySlug = make_slug($city);
            $slug = make_slug($prov . '-' . $city . '-' . $land);
            $ins = $pdo->prepare('INSERT IGNORE INTO locations (province, city, city_slug, landmark, slug) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$prov, $city, $citySlug, $land, $slug]);
            log_security_event((int)$admin['id'], 'admin_add_location', $citySlug);
            ping_indexnow_urls([seo_base_url() . '/lokasi/' . $citySlug]);
            $flashOk = 'Lokasi SEO baru berhasil ditambahkan.';
        }
    } elseif ($act === 'ban_ip') {
        $ip = trim((string)($_POST['ip_address'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? 'Manual Admin Ban'));
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $flashErr = 'Format alamat IP tidak valid.';
        } elseif ($ip === client_ip()) {
            $flashErr = 'Tidak dapat memblokir IP Anda sendiri.';
        } else {
            waf_ban_ip($ip, $reason, 0);
            log_security_event((int)$admin['id'], 'admin_ban_ip', $ip);
            $flashOk = 'IP ' . $ip . ' berhasil diblokir.';
        }
    } elseif (!verify_signed_action($act, $targetId, $sig)) {
        http_response_code(403);
        exit('Tanda tangan aksi keamanan tidak valid.');
    } elseif ($act === 'toggle_verified') {
        $pid = (int)$targetId;
        $pdo->prepare('UPDATE properties SET is_verified = IF(is_verified = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_toggle_verified', 'prop=' . $pid);
        $flashOk = 'Status verifikasi properti diperbarui.';
    } elseif ($act === 'toggle_featured') {
        $pid = (int)$targetId;
        $pdo->prepare('UPDATE properties SET is_featured = IF(is_featured = 1, 0, 1) WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_toggle_featured', 'prop=' . $pid);
        $flashOk = 'Status unggulan properti diperbarui.';
    } elseif ($act === 'set_status') {
        $pid = (int)$targetId;
        $newStatus = (string)($_POST['status'] ?? 'published');
        if (in_array($newStatus, ['published', 'pending', 'rejected'], true)) {
            $pdo->prepare('UPDATE properties SET status = ? WHERE id = ?')->execute([$newStatus, $pid]);
            log_security_event((int)$admin['id'], 'admin_set_status', 'prop=' . $pid . ':' . $newStatus);
            if ($newStatus === 'published') {
                $s = $pdo->prepare('SELECT slug FROM properties WHERE id = ? LIMIT 1');
                $s->execute([$pid]);
                $slug = (string)$s->fetchColumn();
                if ($slug !== '') {
                    ping_indexnow_urls([seo_base_url() . '/properti/' . $slug]);
                }
            }
            $flashOk = 'Status tayang properti diubah menjadi ' . $newStatus . '.';
        }
    } elseif ($act === 'admin_delete_prop') {
        $pid = (int)$targetId;
        $phStmt = $pdo->prepare('SELECT file_path FROM property_photos WHERE property_id = ?');
        $phStmt->execute([$pid]);
        $baseDir = realpath((string)app_config()['upload_dir']);
        foreach ($phStmt->fetchAll(PDO::FETCH_COLUMN) as $rel) {
            $targetFile = realpath(dirname(__DIR__) . '/public_html/' . ltrim((string)$rel, '/'));
            if ($baseDir && $targetFile && str_starts_with($targetFile, $baseDir) && is_file($targetFile)) {
                @unlink($targetFile);
            }
        }
        $pdo->prepare('DELETE FROM properties WHERE id = ?')->execute([$pid]);
        log_security_event((int)$admin['id'], 'admin_delete_prop', 'prop=' . $pid);
        $flashOk = 'Properti dan fotonya berhasil dihapus permanen.';
    } elseif ($act === 'unban_ip') {
        $bid = (int)$targetId;
        $pdo->prepare('DELETE FROM blocked_ips WHERE id = ?')->execute([$bid]);
        log_security_event((int)$admin['id'], 'admin_unban_ip', 'id=' . $bid);
        $flashOk = 'Blokir IP berhasil dibuka.';
    }
}

$kpiUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$kpiProps = (int)$pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn();
$kpiViews = (int)$pdo->query('SELECT COALESCE(SUM(views_count), 0) FROM properties')->fetchColumn();
$kpiWa = (int)$pdo->query('SELECT COALESCE(SUM(wa_clicks), 0) FROM properties')->fetchColumn();

$blockedIps = [];
try {
    $blockedIps = $pdo->query('SELECT * FROM blocked_ips ORDER BY id DESC LIMIT 20')->fetchAll();
} catch (Throwable $e) {
}

$allProps = $pdo->query(
    'SELECT p.*, u.name AS owner_name, u.email AS owner_email
     FROM properties p JOIN users u ON u.id = p.owner_id
     ORDER BY p.created_at DESC LIMIT 60'
)->fetchAll();

$allUsers = $pdo->query(
    'SELECT u.id, u.name, u.email, u.whatsapp, u.role, u.created_at,
     (SELECT COUNT(*) FROM properties p WHERE p.owner_id = u.id) AS total_props
     FROM users u ORDER BY u.id DESC LIMIT 40'
)->fetchAll();

$secLogs = $pdo->query(
    'SELECT id, user_id, event_type, ip_address, detail, created_at
     FROM security_logs ORDER BY id DESC LIMIT 30'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<?= seo_render_head([
    'title' => 'Panel Super Admin — VIST',
    'description' => 'Pusat kendali moderasi properti, monetisasi unggulan, dan firewall keamanan VIST.',
    'canonical' => seo_base_url() . $adminPath,
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span>VIST</span><span class="brand-sub">Super Admin</span></a>
    <div class="nav-actions">
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
      <a class="btn btn-sm" href="/dashboard">Dashboard</a>
      <a class="btn btn-sm" href="/">Situs</a>
    </div>
  </div>
</header>

<main class="container section">
  <div class="section-head">
    <div>
      <h1 class="section-title">Pusat Kendali Super Admin</h1>
      <p class="section-sub">Moderasi properti, aktivasi slot unggulan & verifikasi, lokasi SEO, dan firewall WAF.</p>
    </div>
  </div>

  <?php if ($flashOk !== ''): ?><div class="alert alert-ok"><?= e($flashOk) ?></div><?php endif; ?>
  <?php if ($flashErr !== ''): ?><div class="alert alert-err"><?= e($flashErr) ?></div><?php endif; ?>

  <div class="stat-row" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));">
    <div class="stat-card"><div class="stat-label">Total Pengguna</div><div class="stat-val"><?= $kpiUsers ?></div></div>
    <div class="stat-card"><div class="stat-label">Total Properti</div><div class="stat-val"><?= $kpiProps ?></div></div>
    <div class="stat-card"><div class="stat-label">Total Dilihat</div><div class="stat-val"><?= $kpiViews ?></div></div>
    <div class="stat-card"><div class="stat-label">Total Klik WA</div><div class="stat-val" style="color:var(--ok);"><?= $kpiWa ?></div></div>
    <div class="stat-card"><div class="stat-label">IP Diblokir WAF</div><div class="stat-val" style="color:var(--accent);"><?= count($blockedIps) ?></div></div>
  </div>

  <section class="panel" style="margin-bottom:24px;">
    <h2 class="section-title" style="font-size:1.2rem;margin-bottom:12px;">Moderasi & Monetisasi Properti</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Properti</th><th>Pemilik</th><th>Status</th><th>Badge</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <?php foreach ($allProps as $p):
            $pid = (string)$p['id'];
          ?>
          <tr>
            <td>
              <a href="/properti/<?= e($p['slug']) ?>" target="_blank"><strong><?= e($p['title']) ?></strong></a><br>
              <span class="card-loc"><?= e($p['city']) ?> · <?= e(format_rupiah((int)$p['price_amount'])) ?>/<?= e($p['price_unit']) ?> · <?= (int)$p['views_count'] ?>× view · <?= (int)$p['wa_clicks'] ?>× WA</span>
            </td>
            <td><?= e($p['owner_name']) ?><br><span class="card-loc"><?= e($p['owner_email']) ?></span></td>
            <td><span class="fac-tag"><?= e($p['status']) ?></span></td>
            <td>
              <?php if ((int)$p['is_verified'] === 1): ?><span class="pill pill-ok">Verified</span><?php endif; ?>
              <?php if ((int)$p['is_featured'] === 1): ?><span class="pill pill-accent">Unggulan</span><?php endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="toggle_verified">
                  <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                  <input type="hidden" name="sig" value="<?= e(sign_action('toggle_verified', $pid)) ?>">
                  <button class="btn btn-sm" type="submit"><?= (int)$p['is_verified'] === 1 ? 'Cabut Verified' : 'Verifikasi' ?></button>
                </form>
                <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="toggle_featured">
                  <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                  <input type="hidden" name="sig" value="<?= e(sign_action('toggle_featured', $pid)) ?>">
                  <button class="btn btn-sm" type="submit"><?= (int)$p['is_featured'] === 1 ? 'Turunkan' : 'Unggulkan' ?></button>
                </form>
                <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="set_status">
                  <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                  <input type="hidden" name="sig" value="<?= e(sign_action('set_status', $pid)) ?>">
                  <input type="hidden" name="status" value="<?= $p['status'] === 'published' ? 'rejected' : 'published' ?>">
                  <button class="btn btn-sm" type="submit"><?= $p['status'] === 'published' ? 'Nonaktifkan' : 'Tayangkan' ?></button>
                </form>
                <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="admin_delete_prop">
                  <input type="hidden" name="target_id" value="<?= e($pid) ?>">
                  <input type="hidden" name="sig" value="<?= e(sign_action('admin_delete_prop', $pid)) ?>">
                  <button class="btn btn-sm" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <div class="grid-2" style="margin-bottom:24px;">
    <section class="panel">
      <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Tambah Destinasi SEO Baru</h2>
      <form method="post" action="<?= e($adminPath) ?>" style="display:flex;flex-direction:column;gap:10px;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="add_location">
        <input class="input" type="text" name="province" required placeholder="Provinsi (contoh: NTT)">
        <input class="input" type="text" name="city" required placeholder="Kota / Kabupaten (contoh: Labuan Bajo)">
        <input class="input" type="text" name="landmark" required placeholder="Patokan Wisata (contoh: Dekat Pelabuhan Komodo)">
        <button class="btn btn-primary btn-sm" type="submit">Simpan & Ping IndexNow</button>
      </form>
    </section>

    <section class="panel">
      <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Firewall Blokir IP Manual</h2>
      <form method="post" action="<?= e($adminPath) ?>" style="display:flex;flex-direction:column;gap:10px;margin-bottom:14px;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="ban_ip">
        <input class="input" type="text" name="ip_address" required placeholder="Alamat IP penyerang (contoh: 103.x.x.x)">
        <input class="input" type="text" name="reason" placeholder="Alasan blokir (contoh: Spam iklan)">
        <button class="btn btn-primary btn-sm" type="submit">Blokir IP Permanen</button>
      </form>
      <?php if (!empty($blockedIps)): ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>IP</th><th>Alasan</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($blockedIps as $b): $bid = (string)$b['id']; ?>
            <tr>
              <td><?= e($b['ip_address']) ?></td>
              <td><?= e($b['reason']) ?></td>
              <td>
                <form method="post" action="<?= e($adminPath) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="unban_ip">
                  <input type="hidden" name="target_id" value="<?= e($bid) ?>">
                  <input type="hidden" name="sig" value="<?= e(sign_action('unban_ip', $bid)) ?>">
                  <button class="btn btn-sm" type="submit">Buka</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
  </div>

  <section class="panel" style="margin-bottom:24px;">
    <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Daftar Pemilik Properti</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Nama</th><th>Email</th><th>WhatsApp</th><th>Role</th><th>Iklan</th><th>Daftar</th></tr></thead>
        <tbody>
          <?php foreach ($allUsers as $u): ?>
          <tr>
            <td><?= e($u['name']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= e($u['whatsapp']) ?></td>
            <td><span class="fac-tag"><?= e($u['role']) ?></span></td>
            <td><?= (int)$u['total_props'] ?></td>
            <td><?= e(format_date_indo((string)$u['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel">
    <h2 class="section-title" style="font-size:1.15rem;margin-bottom:10px;">Audit Log Keamanan Global (30 Terbaru)</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Tanggal</th><th>Event</th><th>IP</th><th>Detail</th></tr></thead>
        <tbody>
          <?php foreach ($secLogs as $lg): ?>
          <tr>
            <td><?= e(format_date_indo((string)$lg['created_at'])) ?></td>
            <td><span class="fac-tag"><?= e($lg['event_type']) ?></span></td>
            <td><?= e($lg['ip_address']) ?></td>
            <td><?= e($lg['detail']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<script src="/assets/app.js?v=7" defer></script>
</body>
</html>
