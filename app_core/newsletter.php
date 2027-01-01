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
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS newsletter_campaigns (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            subject VARCHAR(190) NOT NULL,
            preheader VARCHAR(220) NOT NULL DEFAULT "",
            body_html MEDIUMTEXT NOT NULL,
            cta_label VARCHAR(80) NOT NULL DEFAULT "",
            cta_url VARCHAR(255) NOT NULL DEFAULT "",
            segment VARCHAR(30) NOT NULL DEFAULT "all",
            campaign_type VARCHAR(30) NOT NULL DEFAULT "manual",
            total_recipients INT UNSIGNED NOT NULL DEFAULT 0,
            sent_count INT UNSIGNED NOT NULL DEFAULT 0,
            open_count INT UNSIGNED NOT NULL DEFAULT 0,
            click_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME NULL DEFAULT NULL,
            INDEX idx_nlc_type_sent (campaign_type, sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS newsletter_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campaign_id BIGINT UNSIGNED NOT NULL,
            subscriber_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(16) NOT NULL,
            target_url VARCHAR(255) NOT NULL DEFAULT "",
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_nle_camp (campaign_id, event_type),
            INDEX idx_nle_unique (campaign_id, subscriber_id, event_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $done = true;
}

function vist_newsletter_build_html(array $opts): string {
    $opts['is_newsletter'] = true;
    return vist_build_branded_email_html($opts);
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
    $greet = htmlspecialchars($name !== '' ? $name : ($isEn ? 'Traveler' : 'Sahabat VIST'), ENT_QUOTES, 'UTF-8');

    try {
        $subj = $isEn ? 'Welcome to VIST Newsletter' : 'Selamat Datang di Buletin VIST';
        $contentHtml = $isEn
            ? '<p style="margin:0 0 12px;">Hello <strong>' . $greet . '</strong>,</p><p style="margin:0 0 12px;">Thank you for subscribing to VIST. Every week, we automatically send curated Indonesian stays, destination guides, and travel tips straight to your inbox.</p>'
            : '<p style="margin:0 0 12px;">Halo <strong>' . $greet . '</strong>,</p><p style="margin:0 0 12px;">Terima kasih telah berlangganan buletin VIST. Setiap pekan, kami otomatis mengirimkan kurasi hunian pilihan, panduan destinasi Nusantara, dan artikel terbaru langsung ke kotak masuk Anda.</p>';
        $html = vist_newsletter_build_html([
            'title' => $subj,
            'preheader' => $isEn ? 'Curated Indonesian stays & weekly travel digest' : 'Kurasi hunian & destinasi pilihan Nusantara setiap pekan',
            'content_html' => $contentHtml,
            'cta_label' => $isEn ? 'Explore VIST Now' : 'Jelajahi VIST Sekarang',
            'cta_url' => $baseUrl . '/',
            'unsub_url' => $unsubUrl,
            'is_en' => $isEn,
        ]);
        vist_send_html_email($email, $subj, $html, '', $unsubUrl);
    } catch (Throwable $eMail) {
        error_log('VIST newsletter welcome mail error: ' . $eMail->getMessage());
    }

    log_security_event(null, 'newsletter_subscribe', $email);
    return [
        'ok' => true,
        'already' => false,
        'message' => $isEn
            ? 'Subscribed! A welcome email with a one-click unsubscribe link has been sent to your inbox.'
            : 'Berhasil berlangganan! Email selamat datang beserta tautan berhenti berlangganan telah dikirim ke kotak masuk Anda.',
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
            ? "Hello,\n\nYour email (" . (string)$row['email'] . ") has been removed from the VIST newsletter list.\nYou will no longer receive digest or promotional emails from us.\n\nRe-subscribe anytime: " . $baseUrl . "/newsletter\n\nVIST Team"
            : "Halo,\n\nAlamat email Anda (" . (string)$row['email'] . ") telah dihapus dari daftar buletin VIST.\nAnda tidak akan lagi menerima email buletin dari kami.\n\nIngin berlangganan lagi nanti? " . $baseUrl . "/newsletter\n\nTim VIST";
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

function vist_newsletter_send_campaign(PDO $pdo, array $opts): array {
    ensure_newsletter_table($pdo);
    $subject = trim(strip_tags((string)($opts['subject'] ?? '')));
    $preheader = trim(strip_tags((string)($opts['preheader'] ?? '')));
    $bodyHtml = trim((string)($opts['body_html'] ?? ''));
    $bodyText = trim((string)($opts['body_text'] ?? ''));
    $ctaLabel = trim(strip_tags((string)($opts['cta_label'] ?? '')));
    $ctaUrl = trim((string)($opts['cta_url'] ?? ''));
    $segment = in_array((string)($opts['segment'] ?? 'all'), ['all', 'id', 'en'], true) ? (string)$opts['segment'] : 'all';
    $ctype = in_array((string)($opts['campaign_type'] ?? 'manual'), ['manual', 'auto_digest', 'auto_article'], true) ? (string)$opts['campaign_type'] : 'manual';

    if ($bodyHtml === '' && $bodyText !== '') {
        $bodyHtml = '<p style="margin:0 0 12px;">' . nl2br(htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8')) . '</p>';
    }
    if (mb_strlen($subject) < 3 || mb_strlen(strip_tags($bodyHtml)) < 10) {
        return ['ok' => false, 'error' => 'Judul minimal 3 karakter dan isi kampanye minimal 10 karakter.', 'sent' => 0, 'total' => 0];
    }

    if ($segment === 'id' || $segment === 'en') {
        $stmt = $pdo->prepare("SELECT id, email, name, lang, unsub_token FROM newsletter_subscribers WHERE status = 'active' AND lang = ? ORDER BY id ASC");
        $stmt->execute([$segment]);
        $rows = $stmt->fetchAll();
    } else {
        $rows = $pdo->query("SELECT id, email, name, lang, unsub_token FROM newsletter_subscribers WHERE status = 'active' ORDER BY id ASC")->fetchAll();
    }

    $insC = $pdo->prepare('INSERT INTO newsletter_campaigns (subject, preheader, body_html, cta_label, cta_url, segment, campaign_type, total_recipients, sent_count, sent_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())');
    $insC->execute([$subject, $preheader, $bodyHtml, $ctaLabel, $ctaUrl, $segment, $ctype, count($rows)]);
    $campaignId = (int)$pdo->lastInsertId();

    $cfg = app_config();
    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
    $sent = 0;

    foreach ($rows as $r) {
        $to = (string)$r['email'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $subId = (int)$r['id'];
        $isEn = ((string)$r['lang'] === 'en');
        $unsubUrl = $baseUrl . '/newsletter?unsubscribe=' . rawurlencode((string)$r['unsub_token']);
        $openPixel = $baseUrl . '/nl-track?t=open&c=' . $campaignId . '&s=' . $subId;
        $trackedCta = '';
        if ($ctaUrl !== '') {
            $trackedCta = $baseUrl . '/nl-track?t=click&c=' . $campaignId . '&s=' . $subId . '&u=' . rawurlencode($ctaUrl);
        }
        $personalizedHtml = str_replace('{{NAME}}', htmlspecialchars((string)($r['name'] !== '' ? $r['name'] : ($isEn ? 'Traveler' : 'Sahabat VIST')), ENT_QUOTES, 'UTF-8'), $bodyHtml);
        $fullHtml = vist_newsletter_build_html([
            'title' => $subject,
            'preheader' => $preheader,
            'content_html' => $personalizedHtml,
            'cta_label' => $ctaLabel,
            'cta_url' => $trackedCta,
            'unsub_url' => $unsubUrl,
            'open_pixel_url' => $openPixel,
            'is_en' => $isEn,
        ]);
        if (vist_send_html_email($to, $subject, $fullHtml, '', $unsubUrl)) {
            $sent++;
        }
    }

    $pdo->prepare('UPDATE newsletter_campaigns SET sent_count = ?, sent_at = NOW() WHERE id = ?')->execute([$sent, $campaignId]);
    return ['ok' => true, 'campaign_id' => $campaignId, 'sent' => $sent, 'total' => count($rows)];
}

function vist_newsletter_run_auto_digest(PDO $pdo, bool $force = false): array {
    ensure_newsletter_table($pdo);
    $activeCount = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'active'")->fetchColumn() ?: 0);
    if ($activeCount <= 0) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Belum ada pelanggan buletin aktif.', 'sent' => 0, 'total' => 0];
    }

    if (!$force) {
        $lastSent = (string)($pdo->query("SELECT sent_at FROM newsletter_campaigns WHERE campaign_type = 'auto_digest' ORDER BY id DESC LIMIT 1")->fetchColumn() ?: '');
        if ($lastSent !== '' && (time() - strtotime($lastSent)) < (7 * 86400)) {
            return ['ok' => true, 'skipped' => true, 'message' => 'Auto-digest mingguan sudah terkirim dalam 7 hari terakhir.', 'sent' => 0, 'total' => $activeCount];
        }
    }

    $cfg = app_config();
    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
    $props = [];
    try {
        $props = $pdo->query("SELECT title, city, province, price_amount, price_unit, slug FROM properties WHERE status = 'published' ORDER BY is_featured DESC, id DESC LIMIT 3")->fetchAll();
    } catch (Throwable $eP) {}

    $articles = [];
    try {
        $articles = $pdo->query("SELECT title, slug FROM editorial_articles WHERE status = 'published' ORDER BY id DESC LIMIT 3")->fetchAll();
    } catch (Throwable $eA) {}

    $html = '<p style="margin:0 0 14px;">Halo <strong>{{NAME}}</strong>,</p>'
        . '<p style="margin:0 0 16px;">Berikut rangkuman otomatis hunian pilihan dan bacaan destinasi terbaru minggu ini di <strong>VIST</strong>:</p>';

    if (!empty($props)) {
        $html .= '<h3 style="margin:18px 0 10px;font-size:15px;color:#0F172A;">Hunian &amp; Layanan Pilihan</h3><ul style="margin:0 0 16px;padding-left:18px;">';
        foreach ($props as $pr) {
            $pUrl = $baseUrl . '/properti/' . rawurlencode((string)$pr['slug']);
            $priceTxt = 'Rp ' . number_format((int)$pr['price_amount'], 0, ',', '.') . '/' . htmlspecialchars((string)$pr['price_unit'], ENT_QUOTES, 'UTF-8');
            $html .= '<li style="margin-bottom:8px;"><a href="' . htmlspecialchars($pUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#0D9488;font-weight:700;text-decoration:none;">'
                . htmlspecialchars((string)$pr['title'], ENT_QUOTES, 'UTF-8') . '</a> &mdash; '
                . htmlspecialchars((string)$pr['city'], ENT_QUOTES, 'UTF-8') . ' (' . $priceTxt . ')</li>';
        }
        $html .= '</ul>';
    }

    if (!empty($articles)) {
        $html .= '<h3 style="margin:18px 0 10px;font-size:15px;color:#0F172A;">Artikel &amp; Panduan Wisata Terbaru</h3><ul style="margin:0 0 16px;padding-left:18px;">';
        foreach ($articles as $ar) {
            $aUrl = $baseUrl . '/artikel/' . rawurlencode((string)$ar['slug']);
            $html .= '<li style="margin-bottom:8px;"><a href="' . htmlspecialchars($aUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#0D9488;font-weight:700;text-decoration:none;">'
                . htmlspecialchars((string)$ar['title'], ENT_QUOTES, 'UTF-8') . '</a></li>';
        }
        $html .= '</ul>';
    }

    $subj = 'Kurasi Mingguan VIST: Hunian & Destinasi Pilihan (' . date('d M Y') . ')';
    return vist_newsletter_send_campaign($pdo, [
        'subject' => $subj,
        'preheader' => 'Rekomendasi hunian dan panduan perjalanan pilihan minggu ini di VIST',
        'body_html' => $html,
        'cta_label' => 'Lihat Semua di VIST',
        'cta_url' => $baseUrl . '/',
        'segment' => 'all',
        'campaign_type' => 'auto_digest',
    ]);
}

function vist_newsletter_stats(PDO $pdo): array {
    ensure_newsletter_table($pdo);
    $active = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'active'")->fetchColumn() ?: 0);
    $unsub = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'unsubscribed'")->fetchColumn() ?: 0);
    $campaigns = (int)($pdo->query("SELECT COUNT(*) FROM newsletter_campaigns")->fetchColumn() ?: 0);
    $totals = $pdo->query("SELECT COALESCE(SUM(sent_count),0) AS s, COALESCE(SUM(open_count),0) AS o, COALESCE(SUM(click_count),0) AS c FROM newsletter_campaigns")->fetch() ?: ['s' => 0, 'o' => 0, 'c' => 0];
    $sentSum = (int)$totals['s'];
    $openSum = (int)$totals['o'];
    $clickSum = (int)$totals['c'];
    $openRate = $sentSum > 0 ? round(($openSum / $sentSum) * 100, 1) : 0.0;
    $lastDigest = (string)($pdo->query("SELECT sent_at FROM newsletter_campaigns WHERE campaign_type = 'auto_digest' ORDER BY id DESC LIMIT 1")->fetchColumn() ?: '');
    $recent = $pdo->query("SELECT id, subject, segment, campaign_type, sent_count, open_count, click_count, sent_at FROM newsletter_campaigns ORDER BY id DESC LIMIT 5")->fetchAll();
    return [
        'active' => $active,
        'unsubscribed' => $unsub,
        'total' => $active + $unsub,
        'campaigns' => $campaigns,
        'open_rate' => $openRate,
        'total_clicks' => $clickSum,
        'last_digest' => $lastDigest,
        'recent' => $recent,
    ];
}

function vist_newsletter_broadcast(PDO $pdo, string $subject, string $bodyText): array {
    return vist_newsletter_send_campaign($pdo, [
        'subject' => $subject,
        'body_text' => $bodyText,
        'segment' => 'all',
        'campaign_type' => 'manual',
    ]);
}
