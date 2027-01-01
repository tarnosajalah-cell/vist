<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/property_suite.php';
boot_security();
send_no_cache_headers();

if (current_user()) {
    header('Location: /2fa');
    exit;
}

$cfg = app_config();
$lang = current_lang();
$error = '';
$okMsg = '';
$rawMode = (string)($_GET['mode'] ?? 'login');
$mode = in_array($rawMode, ['register', 'forgot'], true) ? $rawMode : 'login';
$dummyHash = '$2y$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMUW';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot('hp_website', true);
    $action = (string)($_POST['action'] ?? 'login');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if ($action === 'forgot') {
        $mode = 'forgot';
        $wa = sanitize_whatsapp((string)($_POST['whatsapp'] ?? ''));
        if (!check_rate_limit('forgot_pw', client_ip(), 5, 900)) {
            $error = 'Terlalu banyak permintaan. Coba 15 menit lagi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $wa === '') {
            $error = 'Masukkan email terdaftar dan nomor WhatsApp aktif Anda.';
        } else {
            log_security_event(null, 'password_reset_request', $email . ' | WA ' . $wa);
            $okMsg = 'Jika email terdaftar, permintaan pemulihan kata sandi telah dicatat. Admin akan memverifikasi via WhatsApp terdaftar.';
        }
    } elseif ($action === 'register') {
        $mode = 'register';
        $name = trim((string)($_POST['name'] ?? ''));
        $wa = sanitize_whatsapp((string)($_POST['whatsapp'] ?? ''));
        $acceptTerms = (string)($_POST['accept_terms'] ?? '') === '1';

        if (!check_rate_limit('register', client_ip(), 5, 900)) {
            $error = 'Terlalu banyak percobaan pendaftaran. Coba 15 menit lagi.';
        } elseif (!$acceptTerms) {
            $error = 'Anda wajib menyetujui Syarat & Ketentuan serta Kebijakan Privasi untuk mendaftar.';
        } elseif (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 8 || strlen($wa) < 10) {
            $error = 'Lengkapi nama, email valid, nomor WhatsApp aktif, dan kata sandi minimal 8 karakter.';
        } else {
            $pdo = db();
            if (is_permanently_banned_tenant($pdo, $email, $wa)) { $error = 'Akun atau nomor WhatsApp ini diblokir permanen karena tagihan paket tidak dikonfirmasi hingga H+7.'; } elseif (true) { /* continue */ }
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);
            if ($error !== '') { /* blocked */ } elseif ($check->fetch()) {
                $error = 'Email sudah terdaftar. Silakan masuk.';
            } else {
                $hash = hash_password_secure($password);
                $ins = $pdo->prepare('INSERT INTO users (name, email, whatsapp, password_hash) VALUES (?, ?, ?, ?)');
                $ins->execute([$name, $email, $wa, $hash]);
                $newId = (int)$pdo->lastInsertId();
                $now = time();
                session_regenerate_id(true);
                $_SESSION['user_id'] = $newId;
                $_SESSION['2fa_verified'] = false;
                $_SESSION['2fa_next'] = '/dashboard';
                $_SESSION['_last_seen'] = $now;
                $_SESSION['_created_at'] = $now;
                $_SESSION['_rotated_at'] = $now;
                log_security_event($newId, 'register_success', $email);
                log_security_event($newId, 'legal_consent', 'terms_v2026-12-25|email=' . $email);
                header('Location: /2fa');
                exit;
            }
        }
    } else {
        $mode = 'login';
        if (!check_rate_limit('login', client_ip() . '|' . $email, 6, 900)) {
            $error = 'Terlalu banyak percobaan masuk. Coba 15 menit lagi.';
        } else {
            if (function_exists('is_permanently_banned_tenant') && is_permanently_banned_tenant(db(), $email, '')) {
                $error = 'Akun ini diblokir permanen karena melewati batas konfirmasi pembayaran H+7.';
            } else {
            $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            $targetHash = $row ? (string)$row['password_hash'] : $dummyHash;
            $valid = password_verify($password, $targetHash);
            if (!$row || !$valid) {
                log_security_event($row ? (int)$row['id'] : null, 'login_failed', $email);
                $error = 'Email atau kata sandi tidak sesuai.';
            } else {
                maybe_rehash_password((int)$row['id'], $password, (string)$row['password_hash']);
                $now = time();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$row['id'];
                    $_SESSION['2fa_verified'] = false;
                    $_SESSION['2fa_next'] = '/dashboard';
                $_SESSION['_last_seen'] = $now;
                $_SESSION['_created_at'] = $now;
                $_SESSION['_rotated_at'] = $now;
                log_security_event((int)$row['id'], 'login_success', $email);
                header('Location: /2fa');
                exit;
            }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => ($lang === 'en' ? 'Host Portal - ' : 'Portal Pemilik Properti - ') . $cfg['app_name'],
    'description' => $lang === 'en' ? 'Sign in or create a free host account to list boarding rooms, homestays, apartments, and lodges on VIST.' : 'Masuk atau daftar akun pemilik properti untuk memasang iklan kos, homestay, apartemen, dan penginapan.',
    'canonical' => seo_base_url() . ($mode === 'register' ? '/daftar' : '/masuk'),
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span><?= e($cfg['app_name']) ?></span><span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span></a>
    <div class="nav-actions">
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="<?= $lang === 'en' ? 'Toggle dark mode' : 'Ubah mode gelap' ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></button>
    </div>
  </div>
</header>

<main id="mainContent" class="container section" style="max-width:460px;">
  <div class="panel">
      <h1 class="section-title" style="margin-bottom:6px;"><?= $mode === 'register' ? ($lang === 'en' ? 'Register VIST Partner Account' : 'Daftar Akun Mitra VIST') : ($mode === 'forgot' ? ($lang === 'en' ? 'Recover Your Password' : 'Pulihkan Kata Sandi VIST') : ($lang === 'en' ? 'Sign In to VIST' : 'Masuk ke Akun VIST')) ?></h1>
    <div style="display:flex;gap:8px;margin-bottom:20px;">
      <a class="btn btn-sm <?= $mode === 'login' ? 'btn-primary' : '' ?>" style="flex:1;" href="/masuk"><?= $lang === 'en' ? 'Sign In' : 'Masuk' ?></a>
      <a class="btn btn-sm <?= $mode === 'register' ? 'btn-primary' : '' ?>" style="flex:1;" href="/daftar"><?= $lang === 'en' ? 'Register Host' : 'Daftar Pemilik' ?></a>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-err" role="status" aria-live="polite"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($okMsg !== ''): ?>
      <div class="alert alert-ok" role="status" aria-live="polite"><?= e($okMsg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $mode === 'register' ? '/daftar' : ($mode === 'forgot' ? '/masuk?mode=forgot' : '/masuk') ?>" style="display:flex;flex-direction:column;gap:14px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= e($mode) ?>">
      <?= honeypot_field() ?><?= turnstile_widget() ?>

      <?php if ($mode === 'register'): ?>
      <div>
        <label class="stat-label" for="authName"><?= $lang === 'en' ? 'Host / Property Name' : 'Nama Pemilik / Pengelola' ?></label>
        <div class="field-wrap">
          <input id="authName" class="input" type="text" name="name" required placeholder="<?= $lang === 'en' ? 'Example: Villa Sari Ubud' : 'Contoh: Vila Sari / Bakpia 25 / Bali Trans Rental' ?>">
          <button type="button" class="clear-btn hidden" data-clear-target="authName" aria-label="Bersihkan isian">×</button>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($mode === 'register' || $mode === 'forgot'): ?>
      <div>
        <label class="stat-label" for="authWa"><?= $lang === 'en' ? 'Registered Active WhatsApp Number' : 'Nomor WhatsApp Aktif Terdaftar' ?></label>
        <div class="field-wrap">
          <input id="authWa" class="input" type="tel" name="whatsapp" required autocomplete="tel" value="<?= e((string)($_POST['whatsapp'] ?? '')) ?>" placeholder="0812xxxxxxxx">
          <button type="button" class="clear-btn hidden" data-clear-target="authWa" aria-label="Bersihkan isian">×</button>
        </div>
      </div>
      <?php endif; ?>

      <div>
        <label class="stat-label" for="authEmail">Email</label>
        <div class="field-wrap">
          <input id="authEmail" class="input" type="email" name="email" required autocomplete="email" value="<?= e((string)($_POST['email'] ?? '')) ?>" placeholder="<?= $lang === 'en' ? 'name@email.com' : 'nama@email.com' ?>">
          <button type="button" class="clear-btn hidden" data-clear-target="authEmail" aria-label="Bersihkan isian">×</button>
        </div>
      </div>

      <?php if ($mode !== 'forgot'): ?>
      <div>
        <label class="stat-label" for="authPass"><?= $lang === 'en' ? 'Password' : 'Kata Sandi' ?></label>
        <input id="authPass" class="input" type="password" name="password" required minlength="8" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>" placeholder="<?= $lang === 'en' ? 'Minimum 8 characters' : 'Minimal 8 karakter' ?>">
      </div>
      <?php endif; ?>

      <?php if ($mode === 'register'): ?>
      <label class="consent-box">
        <input type="checkbox" name="accept_terms" value="1" required>
        <span><?= $lang === 'en' ? 'I agree to VIST&#39;s <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Terms &amp; Conditions</a> and <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer">Privacy Policy</a>, and confirm that my listing details and photos are lawful and accurate.' : 'Saya menyetujui <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Syarat &amp; Ketentuan</a> serta <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer">Kebijakan Privasi</a> VIST, dan menjamin data serta foto iklan hunian, toko oleh-oleh, atau rental kendaraan yang saya unggah adalah sah sesuai hukum.' ?></span>
      </label>
      <?php endif; ?>

      <button class="btn btn-primary" type="submit" style="margin-top:6px;">
        <?= $mode === 'register' ? ($lang === 'en' ? 'Create Account & List Stay' : 'Buat Akun & Pasang Iklan') : ($mode === 'forgot' ? ($lang === 'en' ? 'Request Password Recovery' : 'Ajukan Pemulihan Sandi') : ($lang === 'en' ? 'Sign In to Dashboard' : 'Masuk ke Dashboard')) ?>
      </button>
    </form>
    <?php if ($mode === 'login'): ?>
    <div style="margin-top:12px;text-align:center;font-size:.82rem;">
      <a href="/masuk?mode=forgot" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Forgot password?' : 'Lupa kata sandi?' ?></a>
    </div>
    <?php elseif ($mode === 'forgot'): ?>
    <div style="margin-top:12px;text-align:center;font-size:.82rem;">
      <a href="/masuk" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Back to Sign In' : 'Kembali ke Halaman Masuk' ?></a>
    </div>
    <?php endif; ?>

    <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--line);font-size:.78rem;color:var(--muted);text-align:center;">
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat & Ketentuan' ?></a> · <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a> · <a href="/disclaimer">Disclaimer</a>
    </div>
  </div>
</main>
<script src="/assets/app.js?v=108" defer></script>
</body>
</html>
