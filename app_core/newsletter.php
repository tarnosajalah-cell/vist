<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_newsletter_table(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS newsletter_subscribers (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL DEFAULT "",
            lang VARCHAR(5) NOT NULL DEFAULT "id",
            status VARCHAR(20) NOT NULL DEFAULT "active",
            unsub_token CHAR(64) NOT NULL,
            ip_hash CHAR(64) NOT NULL DEFAULT "",
            subscribed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            unsubscribed_at DATETIME NULL DEFAULT NULL,
            INDEX idx_nl_status (status),
            INDEX idx_nl_token (unsub_token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $done = true;
}

function vist_newsletter_subscribe(PDO $pdo, string $email, string $name = '', string $lang = 'id'): array {
    ensure_newsletter_table($pdo);
    $isEn = ($lang === 'en');
    $email = strtolower(trim($email));
    $name = trim(strip_tags($name));
    if (mb_strlen($name) > 80) {
        $name = mb_substr($name, 0, 80);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 185) {
        return [
            'ok' => false,
            'error' => $isEn ? 'Please enter a valid email address.' : 'Mohon masukkan alamat email yang valid.',
        ];
    }
    if (!check_rate_limit('newsletter_sub', client_ip(), 8, 900)) {
        return [
            'ok' => false,
            'error' => $isEn ? 'Too many requests. Please try again in 15 minutes.' : 'Terlalu banyak permintaan. Silakan coba lagi dalam 15 menit.',
        ];
    }

    $token = hash('sha256', bin2hex(random_bytes(32)) . '|' . $email . '|' . microtime(true));
    $ipHash = hash('sha256', client_ip() . '|vist_nl_salt');
    $langVal = $isEn ? 'en' : 'id';

    $chk = $pdo->prepare('SELECT id, status, unsub_token FROM newsletter_subscribers WHERE email = ? LIMIT 1');
    $chk->execute([$email]);
    $existing = $chk->fetch();

    if ($existing && (string)$existing['status'] === 'active') {
        return [
            'ok' => true,
            'already' => true,
            'message' => $isEn
                ? 'This email is already subscribed to the VIST newsletter.'
                : 'Email ini sudah terdaftar sebagai pelanggan buletin VIST.',
        ];
    }

    if ($existing) {
        $upd = $pdo->prepare('UPDATE newsletter_subscribers SET status = "active", name = ?, lang = ?, unsub_token = ?, ip_hash = ?, subscribed_at = NOW(), unsubscribed_at = NULL WHERE id = ?');
        $upd->execute([$name, $langVal, $token, $ipHash, (int)$existing['id']]);
    } else {
        $ins = $pdo->prepare('INSERT INTO newsletter_subscribers (email, name, lang, status, unsub_token, ip_hash, subscribed_at) VALUES (?, ?, ?, "active", ?, ?, NOW())');
        $ins->execute([$email, $name, $langVal, $token, $ipHash]);
    }

    $cfg = app_config();
    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
    $unsubUrl = $baseUrl . '/newsletter?unsubscribe=' . rawurlencode($token);
    $greet = $name !== '' ? $name : ($isEn ? 'Traveler' : 'Sahabat VIST');

    try {
        $subj = $isEn
            ? 'Welcome to VIST Newsletter'
            : 'Selamat Datang di Buletin VIST';
        $body = $isEn
            ? "Hello " . $greet . ",\n\nThank you for subscribing to the VIST newsletter.\nYou will receive curated Indonesian stays, destination guides, and travel tips straight to your inbox.\n\nExplore VIST anytime:\n" . $baseUrl . "\n\nWant to stop receiving these emails? Unsubscribe in one click:\n" . $unsubUrl . "\n\nVIST Team"
            : "Halo " . $greet . ",\n\nTerima kasih telah berlangganan buletin VIST.\nAnda akan menerima rekomendasi hunian pilihan, panduan destinasi Nusantara, dan tips perjalanan terbaru langsung ke email Anda.\n\nJelajahi VIST kapan saja:\n" . $baseUrl . "\n\nIngin berhenti berlangganan kapan saja? Klik tautan berikut:\n" . $unsubUrl . "\n\nTim VIST";
        vist_send_email($email, $subj, $body);
    } catch (Throwable $eMail) {
        error_log('VIST newsletter welcome mail error: ' . $eMail->getMessage());
    }

    log_security_event(null, 'newsletter_subscribe', $email);
    return [
        'ok' => true,
        'already' => false,
        'message' => $isEn
            ? 'Subscribed! A confirmation email with a one-click unsubscribe link has been sent to your inbox.'
            : 'Berhasil berlangganan! Email konfirmasi beserta tautan berhenti berlangganan telah dikirim ke kotak masuk Anda.',
    ];
}

function vist_newsletter_unsubscribe(PDO $pdo, string $token, string $lang = 'id'): array {
    ensure_newsletter_table($pdo);
    $isEn = ($lang === 'en');
    $token = trim($token);
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return [
            'ok' => false,
            'error' => $isEn ? 'Invalid or expired unsubscribe link.' : 'Tautan berhenti berlangganan tidak valid atau sudah kedaluwarsa.',
        ];
    }
    $stmt = $pdo->prepare('SELECT id, email, name, lang, status FROM newsletter_subscribers WHERE unsub_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!$row) {
        return [
            'ok' => false,
            'error' => $isEn ? 'Subscription record was not found.' : 'Data langganan tidak ditemukan.',
        ];
    }
    $pdo->prepare('UPDATE newsletter_subscribers SET status = "unsubscribed", unsubscribed_at = NOW() WHERE id = ?')->execute([(int)$row['id']]);
    log_security_event(null, 'newsletter_unsubscribe', (string)$row['email']);

    try {
        $cfg = app_config();
        $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
        $rowEn = ((string)$row['lang'] === 'en') || $isEn;
        $subj = $rowEn ? 'You Have Unsubscribed from VIST Newsletter' : 'Anda Berhasil Berhenti dari Buletin VIST';
        $body = $rowEn
            ? "Hello,\n\nYour email (" . (string)$row['email'] . ") has been removed from the VIST newsletter list.\nYou will no longer receive promotional or digest emails from us.\n\nIf you ever change your mind, you can re-subscribe anytime at:\n" . $baseUrl . "/newsletter\n\nVIST Team"
            : "Halo,\n\nAlamat email Anda (" . (string)$row['email'] . ") telah dihapus dari daftar buletin VIST.\nAnda tidak akan lagi menerima email buletin dari kami.\n\nJika suatu saat ingin berlangganan kembali, Anda dapat mendaftar ulang kapan saja di:\n" . $baseUrl . "/newsletter\n\nTim VIST";
        vist_send_email((string)$row['email'], $subj, $body);
    } catch (Throwable $eU) {
        error_log('VIST newsletter unsubscribe mail error: ' . $eU->getMessage());
    }

    return [
        'ok' => true,
        'email' => (string)$row['email'],
        'message' => $isEn
            ? 'You have been unsubscribed. Your email will no longer receive VIST newsletters.'
            : 'Anda telah berhenti berlangganan. Email Anda tidak akan lagi menerima buletin dari VIST.',
    ];
}

function vist_newsletter_unsubscribe_by_email(PDO $pdo, string $email, string $lang = 'id'): array {
    ensure_newsletter_table($pdo);
    $isEn = ($lang === 'en');
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [
            'ok' => false,
            'error' => $isEn ? 'Please enter a valid email address.' : 'Mohon masukkan alamat email yang valid.',
        ];
    }
    $stmt = $pdo->prepare('SELECT unsub_token, status FROM newsletter_subscribers WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if (!$row || (string)$row['status'] !== 'active') {
        return [
            'ok' => true,
            'message' => $isEn
                ? 'If that email was subscribed, it has now been unsubscribed.'
                : 'Jika email tersebut terdaftar di buletin kami, status langganannya kini telah dihentikan.',
        ];
    }
    return vist_newsletter_unsubscribe($pdo, (string)$row['unsub_token'], $lang);
}

function vist_newsletter_stats(PDO $pdo): array {
    ensure_newsletter_table($pdo);
    $active = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'active'")->fetchColumn() ?: 0);
    $unsub = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'unsubscribed'")->fetchColumn() ?: 0);
    return ['active' => $active, 'unsubscribed' => $unsub, 'total' => $active + $unsub];
}

function vist_newsletter_broadcast(PDO $pdo, string $subject, string $bodyText): array {
    ensure_newsletter_table($pdo);
    $subject = trim(strip_tags($subject));
    $bodyText = trim($bodyText);
    if (mb_strlen($subject) < 3 || mb_strlen($bodyText) < 10) {
        return ['ok' => false, 'error' => 'Judul minimal 3 karakter dan isi buletin minimal 10 karakter.', 'sent' => 0, 'total' => 0];
    }
    $rows = $pdo->query("SELECT email, name, lang, unsub_token FROM newsletter_subscribers WHERE status = 'active' ORDER BY id ASC")->fetchAll();
    $cfg = app_config();
    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
    $sent = 0;
    foreach ($rows as $r) {
        $to = (string)$r['email'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $unsubUrl = $baseUrl . '/newsletter?unsubscribe=' . rawurlencode((string)$r['unsub_token']);
        $isEn = ((string)$r['lang'] === 'en');
        $footer = $isEn
            ? "\n\n---\nYou received this email because you subscribed to VIST (" . $baseUrl . ").\nUnsubscribe anytime: " . $unsubUrl
            : "\n\n---\nAnda menerima email ini karena berlangganan buletin VIST (" . $baseUrl . ").\nBerhenti berlangganan kapan saja: " . $unsubUrl;
        if (vist_send_email($to, $subject, $bodyText . $footer)) {
            $sent++;
        }
    }
    return ['ok' => true, 'sent' => $sent, 'total' => count($rows)];
}
