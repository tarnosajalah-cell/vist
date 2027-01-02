<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/totp.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
boot_security();
send_no_cache_headers();
header('X-Robots-Tag: noindex, nofollow, noarchive');

$user = current_user();
if (!$user) {
    header('Location: /masuk');
    exit;
}

$cfg = app_config();
$lang = current_lang();
$userId = (int)$user['id'];
$rec = get_or_init_user_2fa($userId);
$isEnabled = (int)$rec['enabled'] === 1;
$defaultNext = (($user['role'] ?? '') === 'admin')
    ? ('/' . (string)($cfg['admin_secret_slug'] ?? 'v-ctrl-9x7k2m'))
    : '/dashboard';
$nextUrl = (string)($_SESSION['2fa_next'] ?? $defaultNext);
if (!str_starts_with($nextUrl, '/') || str_starts_with($nextUrl, '//')) {
    $nextUrl = $defaultNext;
}

if ($isEnabled && !empty($_SESSION['2fa_verified']) && empty($_SESSION['2fa_new_backups'])) {
    header('Location: ' . $nextUrl);
    exit;
}

$flashErr = '';
$newBackups = $_SESSION['2fa_new_backups'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot();
    $act = (string)($_POST['act'] ?? '');
    if ($act === 'ack_backups') {
        unset($_SESSION['2fa_new_backups'], $_SESSION['2fa_next']);
        header('Location: ' . $nextUrl);
        exit;
    }
    if (!check_rate_limit('2fa_verify', client_ip() . '|' . $userId, 8, 600)) {
        $flashErr = $lang === 'en' ? 'Too many attempts. Please wait 10 minutes.' : 'Terlalu banyak percobaan. Tunggu 10 menit.';
    } else {
        $code = trim((string)($_POST['totp_code'] ?? ''));
        if (!$isEnabled && $act === 'activate_2fa') {
            if (totp_verify_secret((string)$rec['secret'], $code, 1)) {
                $codes = activate_user_2fa($userId, (string)$rec['secret']);
                session_regenerate_id(true);
                $_SESSION['2fa_verified'] = true;
                $_SESSION['2fa_new_backups'] = $codes;
                $newBackups = $codes;
                $isEnabled = true;
            } else {
                log_security_event($userId, '2fa_setup_failed', client_ip());
                $flashErr = $lang === 'en' ? 'Invalid 6-digit code. Check your authenticator clock.' : 'Kode 6 digit tidak cocok. Pastikan jam ponsel sinkron otomatis.';
            }
        } elseif ($isEnabled && $act === 'verify_2fa') {
            if (verify_user_2fa_code($userId, $code)) {
                session_regenerate_id(true);
                $_SESSION['2fa_verified'] = true;
                unset($_SESSION['2fa_next']);
                log_security_event($userId, '2fa_verified', client_ip());
                header('Location: ' . $nextUrl);
                exit;
            } else {
                log_security_event($userId, '2fa_verify_failed', client_ip());
                $flashErr = $lang === 'en' ? 'Invalid authenticator or backup code.' : 'Kode Authenticator atau kode cadangan tidak valid.';
            }
        }
    }
}

$otpUri = totp_otpauth_uri((string)$user['email'], (string)$rec['secret']);
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => ($lang === 'en' ? 'Two-Step Verification' : 'Verifikasi Dua Langkah') . ' - VIST',
    'description' => $lang === 'en' ? 'Required two-step verification for all VIST accounts.' : 'Verifikasi dua langkah wajib untuk seluruh akun VIST.',
    'canonical' => seo_base_url() . '/2fa',
    'robots' => 'noindex, nofollow',
]) ?>
</head>
<body>
<a class="skip-link" href="#mainContent"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/"><span class="brand-dot"></span><span>VIST</span></a>
    <div class="nav-actions">
      <form method="post" action="/keluar" style="margin:0;">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit"><?= $lang === 'en' ? 'Sign Out' : 'Keluar' ?></button>
      </form>
    </div>
  </div>
</header>

<main id="mainContent" class="container section" style="max-width:480px;margin-top:28px;">
  <div class="panel">
    <span class="pill pill-ok" style="margin-bottom:8px;"><?= $lang === 'en' ? 'Required Account Security' : 'Keamanan Akun Wajib' ?></span>

    <?php if (is_array($newBackups)): ?>
      <h1 class="section-title" style="font-size:1.3rem;margin-bottom:8px;"><?= $lang === 'en' ? 'Save Your 8 Recovery Codes' : 'Simpan 8 Kode Cadangan Pemulihan' ?></h1>
      <p class="section-sub" style="margin-bottom:14px;"><?= $lang === 'en' ? 'Two-step verification is now active. Store these 8 single-use backup codes safely in case you lose access to your phone.' : 'Verifikasi dua langkah sudah aktif. Simpan 8 kode cadangan sekali pakai ini di tempat aman jika suatu saat ponsel Anda hilang.' ?></p>
      <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:16px;">
        <?php foreach ($newBackups as $bc): ?>
          <code style="padding:8px 10px;border:1px solid var(--line);border-radius:8px;text-align:center;font-weight:700;background:var(--bg-soft);"><?= e($bc) ?></code>
        <?php endforeach; ?>
      </div>
      <form method="post" style="margin:0;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <input type="hidden" name="act" value="ack_backups">
        <button type="submit" class="btn btn-primary" style="width:100%;"><?= $lang === 'en' ? 'I Saved Them - Continue' : 'Sudah Saya Simpan - Lanjutkan' ?></button>
      </form>

    <?php elseif (!$isEnabled): ?>
      <h1 class="section-title" style="font-size:1.3rem;margin-bottom:8px;"><?= $lang === 'en' ? 'Enable Two-Step Verification to Continue' : 'Aktifkan Verifikasi Dua Langkah' ?></h1>
      <p class="section-sub" style="margin-bottom:14px;"><?= $lang === 'en' ? 'All VIST accounts use a verification app (such as Google Authenticator, Microsoft Authenticator, or Authy) to keep your account safe.' : 'Seluruh akun VIST menggunakan aplikasi pengaman akun (seperti Google Authenticator, Microsoft Authenticator, atau Authy) agar akun Anda tetap terlindungi.' ?></p>
      <?php if ($flashErr !== ''): ?>
        <div class="alert alert-err"><?= e($flashErr) ?></div>
      <?php endif; ?>
      <div style="padding:12px;border:1px solid var(--line);border-radius:12px;background:var(--bg-soft);margin-bottom:14px;">
        <div style="font-size:.82rem;color:var(--muted);margin-bottom:6px;"><?= $lang === 'en' ? 'Step 1: Add this account to your verification app' : 'Langkah 1: Tambahkan akun ke aplikasi pengaman Anda' ?></div>
        <a class="btn btn-primary btn-sm" href="<?= e($otpUri) ?>" style="margin-bottom:10px;display:inline-flex;"><?= $lang === 'en' ? 'Open Verification App' : 'Buka Aplikasi Pengaman' ?></a>
        <div style="font-size:.78rem;color:var(--muted);margin-bottom:4px;"><?= $lang === 'en' ? 'Or copy the manual setup key:' : 'Atau salin kunci pengaturan manual:' ?></div>
        <div style="display:flex;gap:8px;align-items:center;">
          <code id="totpSecretText" style="flex:1;padding:8px;border:1px solid var(--line);border-radius:8px;background:var(--surface);font-size:.82rem;word-break:break-all;"><?= e((string)$rec['secret']) ?></code>
          <button type="button" class="btn btn-sm" data-copy-secret="totpSecretText"><?= $lang === 'en' ? 'Copy' : 'Salin' ?></button>
        </div>
        <div id="copySecretStatus" class="stat-label" style="margin-top:4px;"></div>
      </div>
      <form method="post" style="display:grid;gap:10px;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <input type="hidden" name="act" value="activate_2fa">
        <label for="totpCodeInput" style="font-size:.86rem;font-weight:600;"><?= $lang === 'en' ? 'Step 2: Enter 6-digit code from app' : 'Langkah 2: Masukkan kode 6 digit dari aplikasi' ?></label>
        <input id="totpCodeInput" class="input" type="text" name="totp_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" required>
        <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Enable Verification & Continue' : 'Aktifkan & Lanjutkan' ?></button>
      </form>

    <?php else: ?>
      <h1 class="section-title" style="font-size:1.3rem;margin-bottom:8px;"><?= $lang === 'en' ? 'Enter Security Code' : 'Masukkan Kode Keamanan' ?></h1>
      <p class="section-sub" style="margin-bottom:14px;"><?= $lang === 'en' ? 'Open your verification app and enter the 6-digit code (or one of your 8-character backup codes).' : 'Buka aplikasi pengaman akun Anda lalu masukkan kode 6 digit (atau salah satu kode cadangan 8 karakter).' ?></p>
      <?php if ($flashErr !== ''): ?>
        <div class="alert alert-err"><?= e($flashErr) ?></div>
      <?php endif; ?>
      <form method="post" style="display:grid;gap:10px;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <input type="hidden" name="act" value="verify_2fa">
        <input class="input" type="text" name="totp_code" autocomplete="one-time-code" maxlength="12" placeholder="123456" required autofocus>
        <button type="submit" class="btn btn-primary"><?= $lang === 'en' ? 'Verify & Sign In' : 'Verifikasi & Masuk' ?></button>
      </form>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/app.js?v=116" defer></script>
</body>
</html>
