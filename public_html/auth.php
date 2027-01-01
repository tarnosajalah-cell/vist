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
$mode = in_array($rawMode, ['register', 'forgot', 'reset'], true) ? $rawMode : 'login';
$resetToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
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
            $error = $lang === 'en' ? 'Too many requests. Please try again in 15 minutes.' : 'Terlalu banyak permintaan. Coba 15 menit lagi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($wa) < 10) {
            $error = $lang === 'en' ? 'Enter your registered email and active WhatsApp number.' : 'Masukkan email terdaftar dan nomor WhatsApp aktif Anda.';
        } else {
            $pdo = db();
            $pdo->exec('CREATE TABLE IF NOT EXISTS password_resets (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pr_token (token_hash),
                KEY idx_pr_user (user_id, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $uStmt = $pdo->prepare('SELECT id, name, email, whatsapp FROM users WHERE LOWER(email) = ? LIMIT 1');
            $uStmt->execute([$email]);
            $uRow = $uStmt->fetch();
            $mailSent = false;
            if ($uRow) {
                $dbWa = sanitize_whatsapp((string)($uRow['whatsapp'] ?? ''));
                $waMatched = ($dbWa === '' || $dbWa === $wa || substr($dbWa, -8) === substr($wa, -8));
                if ($waMatched) {
                    $rawToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $rawToken);
                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? OR expires_at < NOW()')->execute([(int)$uRow['id']]);
                    $insPr = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
                    $insPr->execute([(int)$uRow['id'], $tokenHash]);
                    $resetUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/') . '/masuk?mode=reset&token=' . rawurlencode($rawToken);
                    $mailSubj = $lang === 'en' ? 'VIST Password Recovery Link' : 'Tautan Pemulihan Kata Sandi VIST';
                    $mailBody = $lang === 'en'
                        ? "Hello " . (string)$uRow['name'] . ",\n\nWe received a password recovery request for your VIST account.\nClick the link below within 30 minutes to set a new password:\n\n" . $resetUrl . "\n\nIf you did not request this, you can safely ignore this email.\n\nVIST Team"
                        : "Halo " . (string)$uRow['name'] . ",\n\nKami menerima permintaan pemulihan kata sandi untuk akun VIST Anda.\nBuka tautan berikut dalam 30 menit untuk membuat kata sandi baru:\n\n" . $resetUrl . "\n\nJika Anda tidak merasa meminta ini, abaikan saja email ini.\n\nTim VIST";
                    $mailSent = vist_send_email((string)$uRow['email'], $mailSubj, $mailBody);
                    log_security_event((int)$uRow['id'], $mailSent ? 'password_reset_sent' : 'password_reset_mail_failed', $email . ' | WA ' . $wa);
                } else {
                    log_security_event((int)$uRow['id'], 'password_reset_wa_mismatch', $email . ' | WA ' . $wa);
                }
            } else {
                log_security_event(null, 'password_reset_unknown_email', $email);
            }
            $okMsg = $lang === 'en'
                ? 'If your email and WhatsApp number match our records, a password recovery link has been sent to your email (valid for 30 minutes). Please check your Inbox or Spam folder.'
                : 'Jika email dan nomor WhatsApp cocok dengan data akun Anda, tautan pemulihan kata sandi sudah dikirim ke email Anda (berlaku 30 menit). Silakan cek Kotak Masuk atau folder Spam.';
        }
    } elseif ($action === 'reset') {
        $mode = 'reset';
        $newPass = (string)($_POST['password'] ?? '');
        $confirmPass = (string)($_POST['password_confirm'] ?? '');
        if (!check_rate_limit('reset_pw', client_ip(), 8, 900)) {
            $error = $lang === 'en' ? 'Too many attempts. Please try again later.' : 'Terlalu banyak percobaan. Silakan coba beberapa saat lagi.';
        } elseif ($resetToken === '' || strlen($resetToken) < 32) {
            $error = $lang === 'en' ? 'Invalid or expired recovery link.' : 'Tautan pemulihan tidak valid atau sudah kedaluwarsa.';
        } elseif (mb_strlen($newPass) < 8) {
            $error = $lang === 'en' ? 'New password must be at least 8 characters.' : 'Kata sandi baru minimal 8 karakter.';
        } elseif ($newPass !== $confirmPass) {
            $error = $lang === 'en' ? 'Password confirmation does not match.' : 'Konfirmasi kata sandi tidak cocok.';
        } else {
            $pdo = db();
            $prStmt = $pdo->prepare('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
            $prStmt->execute([hash('sha256', $resetToken)]);
            $prRow = $prStmt->fetch();
            if (!$prRow) {
                $error = $lang === 'en' ? 'Recovery link has expired or was already used. Please request a new one.' : 'Tautan pemulihan sudah kedaluwarsa atau pernah dipakai. Silakan ajukan ulang.';
            } else {
                $newHash = hash_password_secure($newPass);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? LIMIT 1')->execute([$newHash, (int)$prRow['user_id']]);
                $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ? LIMIT 1')->execute([(int)$prRow['id']]);
                log_security_event((int)$prRow['user_id'], 'password_reset_completed', 'self_email_token');
                $okMsg = $lang === 'en' ? 'Your password has been updated. You can sign in with your new password now.' : 'Kata sandi Anda berhasil diperbarui. Silakan masuk menggunakan kata sandi baru.';
                $mode = 'login';
                $resetToken = '';
            }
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
                try {
                    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
                    $wSubj = $lang === 'en' ? 'Welcome to VIST Partner Portal' : 'Selamat Datang di Portal Mitra VIST';
                    $wBody = $lang === 'en'
                        ? "Hello " . $name . ",

Welcome to VIST! Your partner account is now active.
Complete your 2-step security setup and start listing your property here:
" . $baseUrl . "/dashboard

VIST Team"
                        : "Halo " . $name . ",

Selamat datang di VIST! Akun mitra Anda telah aktif.
Selesaikan pengaturan keamanan 2 langkah dan mulai pasang iklan properti Anda di:
" . $baseUrl . "/dashboard

Tim VIST";
                    vist_send_email($email, $wSubj, $wBody);
                } catch (Throwable $eRegMail) {
                    error_log('VIST register welcome mail error: ' . $eRegMail->getMessage());
                }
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
      <h1 class="section-title" style="margin-bottom:6px;"><?= $mode === 'register' ? ($lang === 'en' ? 'Register VIST Partner Account' : 'Daftar Akun Mitra VIST') : ($mode === 'forgot' ? ($lang === 'en' ? 'Recover Your Password' : 'Pulihkan Kata Sandi VIST') : ($mode === 'reset' ? ($lang === 'en' ? 'Create New Password' : 'Buat Kata Sandi Baru') : ($lang === 'en' ? 'Sign In to VIST' : 'Masuk ke Akun VIST'))) ?></h1>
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

    <form method="post" action="<?= $mode === 'register' ? '/daftar' : ($mode === 'forgot' ? '/masuk?mode=forgot' : ($mode === 'reset' ? '/masuk?mode=reset' : '/masuk')) ?>" style="display:flex;flex-direction:column;gap:14px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= e($mode) ?>"><?php if ($mode === 'reset'): ?><input type="hidden" name="token" value="<?= e($resetToken) ?>"><?php endif; ?>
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

      <?php if ($mode !== 'reset'): ?>
      <div>
        <label class="stat-label" for="authEmail">Email</label>
        <div class="field-wrap">
          <input id="authEmail" class="input" type="email" name="email" required autocomplete="email" value="<?= e((string)($_POST['email'] ?? '')) ?>" placeholder="<?= $lang === 'en' ? 'name@email.com' : 'nama@email.com' ?>">
          <button type="button" class="clear-btn hidden" data-clear-target="authEmail" aria-label="Bersihkan isian">×</button>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($mode !== 'forgot'): ?>
      <div>
        <label class="stat-label" for="authPass"><?= $mode === 'reset' ? ($lang === 'en' ? 'New Password' : 'Kata Sandi Baru') : ($lang === 'en' ? 'Password' : 'Kata Sandi') ?></label>
        <input id="authPass" class="input" type="password" name="password" required minlength="8" autocomplete="<?= ($mode === 'register' || $mode === 'reset') ? 'new-password' : 'current-password' ?>" placeholder="<?= $lang === 'en' ? 'Minimum 8 characters' : 'Minimal 8 karakter' ?>">
      </div>
      <?php endif; ?>

      <?php if ($mode === 'reset'): ?>
      <div>
        <label class="stat-label" for="authPassConfirm"><?= $lang === 'en' ? 'Confirm New Password' : 'Ulangi Kata Sandi Baru' ?></label>
        <input id="authPassConfirm" class="input" type="password" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="<?= $lang === 'en' ? 'Repeat new password' : 'Ulangi kata sandi baru' ?>">
      </div>
      <?php endif; ?>

      <?php if ($mode === 'register'): ?>
      <label class="consent-box">
        <input type="checkbox" name="accept_terms" value="1" required>
        <span><?= $lang === 'en' ? 'I agree to VIST&#39;s <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Terms &amp; Conditions</a> and <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer">Privacy Policy</a>, and confirm that my listing details and photos are lawful and accurate.' : 'Saya menyetujui <a href="/syarat-ketentuan" target="_blank" rel="noopener noreferrer">Syarat &amp; Ketentuan</a> serta <a href="/kebijakan-privasi" target="_blank" rel="noopener noreferrer">Kebijakan Privasi</a> VIST, dan menjamin data serta foto iklan hunian, toko oleh-oleh, atau rental kendaraan yang saya unggah adalah sah sesuai hukum.' ?></span>
      </label>
      <?php endif; ?>

      <button class="btn btn-primary" type="submit" style="margin-top:6px;">
        <?= $mode === 'register' ? ($lang === 'en' ? 'Create Account & List Stay' : 'Buat Akun & Pasang Iklan') : ($mode === 'forgot' ? ($lang === 'en' ? 'Send Recovery Link to Email' : 'Kirim Tautan Pemulihan ke Email') : ($mode === 'reset' ? ($lang === 'en' ? 'Save New Password' : 'Simpan Kata Sandi Baru') : ($lang === 'en' ? 'Sign In to Dashboard' : 'Masuk ke Dashboard'))) ?>
      </button>
    </form>
    <?php if ($mode === 'login'): ?>
    <div style="margin-top:12px;text-align:center;font-size:.82rem;">
      <a href="/masuk?mode=forgot" style="color:var(--accent);font-weight:600;"><?= $lang === 'en' ? 'Forgot password?' : 'Lupa kata sandi?' ?></a>
    </div>
    <?php elseif ($mode === 'forgot' || $mode === 'reset'): ?>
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
