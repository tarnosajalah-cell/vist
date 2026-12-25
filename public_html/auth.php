<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();

if (current_user()) {
    header('Location: /dashboard.php');
    exit;
}

$cfg = app_config();
$error = '';
$mode = (string)($_GET['mode'] ?? 'login');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $action = (string)($_POST['action'] ?? 'login');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if ($action === 'register') {
        $mode = 'register';
        $name = trim((string)($_POST['name'] ?? ''));
        $wa = sanitize_whatsapp((string)($_POST['whatsapp'] ?? ''));

        if (!check_rate_limit('register', client_ip(), 5, 900)) {
            $error = 'Terlalu banyak percobaan pendaftaran. Coba 15 menit lagi.';
        } elseif (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 8 || strlen($wa) < 10) {
            $error = 'Lengkapi nama, email valid, nomor WhatsApp aktif, dan kata sandi minimal 8 karakter.';
        } else {
            $pdo = db();
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);
            if ($check->fetch()) {
                $error = 'Email sudah terdaftar. Silakan masuk.';
            } else {
                $hash = hash_password_secure($password);
                $ins = $pdo->prepare('INSERT INTO users (name, email, whatsapp, password_hash) VALUES (?, ?, ?, ?)');
                $ins->execute([$name, $email, $wa, $hash]);
                $newId = (int)$pdo->lastInsertId();
                session_regenerate_id(true);
                $_SESSION['user_id'] = $newId;
                $_SESSION['_last_seen'] = time();
                log_security_event($newId, 'register_success', $email);
                header('Location: /dashboard.php');
                exit;
            }
        }
    } else {
        $mode = 'login';
        if (!check_rate_limit('login', client_ip() . '|' . $email, 6, 900)) {
            $error = 'Terlalu banyak percobaan masuk. Coba 15 menit lagi.';
        } else {
            $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            if (!$row || !password_verify($password, (string)$row['password_hash'])) {
                log_security_event($row ? (int)$row['id'] : null, 'login_failed', $email);
                $error = 'Email atau kata sandi tidak sesuai.';
            } else {
                maybe_rehash_password((int)$row['id'], $password, (string)$row['password_hash']);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$row['id'];
                $_SESSION['_last_seen'] = time();
                log_security_event((int)$row['id'], 'login_success', $email);
                header('Location: /dashboard.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<?= seo_render_head([
    'title' => 'Portal Pemilik Properti — ' . $cfg['app_name'],
    'description' => 'Masuk atau daftar akun pemilik properti untuk memasang iklan kos, homestay, apartemen, dan penginapan.',
    'canonical' => seo_base_url() . '/auth.php',
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span><?= e($cfg['app_name']) ?></span></a>
    <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Ubah tema">☾</button>
  </div>
</header>

<main class="container section" style="max-width:480px;">
  <div class="panel">
    <div style="display:flex;gap:8px;margin-bottom:18px;">
      <a class="btn btn-sm <?= $mode === 'login' ? 'btn-primary' : '' ?>" style="flex:1;" href="/auth.php?mode=login">Masuk</a>
      <a class="btn btn-sm <?= $mode === 'register' ? 'btn-primary' : '' ?>" style="flex:1;" href="/auth.php?mode=register">Daftar Pemilik</a>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/auth.php?mode=<?= e($mode) ?>" style="display:flex;flex-direction:column;gap:12px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= e($mode) ?>">
      <input class="hp-field" type="text" name="hp_website" tabindex="-1" autocomplete="off">

      <?php if ($mode === 'register'): ?>
      <div>
        <label class="stat-label" for="authName">Nama Pemilik / Pengelola</label>
        <div class="field-wrap">
          <input id="authName" class="input" type="text" name="name" required placeholder="Contoh: Ibu Sari Kos">
          <button type="button" class="clear-btn hidden" data-clear-target="authName">×</button>
        </div>
      </div>
      <div>
        <label class="stat-label" for="authWa">Nomor WhatsApp Aktif</label>
        <div class="field-wrap">
          <input id="authWa" class="input" type="tel" name="whatsapp" required placeholder="0812xxxxxxxx">
          <button type="button" class="clear-btn hidden" data-clear-target="authWa">×</button>
        </div>
      </div>
      <?php endif; ?>

      <div>
        <label class="stat-label" for="authEmail">Email</label>
        <div class="field-wrap">
          <input id="authEmail" class="input" type="email" name="email" required placeholder="nama@email.com">
          <button type="button" class="clear-btn hidden" data-clear-target="authEmail">×</button>
        </div>
      </div>

      <div>
        <label class="stat-label" for="authPass">Kata Sandi</label>
        <input id="authPass" class="input" type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter">
      </div>

      <button class="btn btn-primary" type="submit" style="margin-top:6px;">
        <?= $mode === 'register' ? 'Buat Akun & Pasang Iklan' : 'Masuk ke Dashboard' ?>
      </button>
    </form>
  </div>
</main>
<script src="/assets/app.js?v=3" defer></script>
</body>
</html>
