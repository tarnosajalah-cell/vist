<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/newsletter.php';
boot_security();

$pdo = db();
ensure_newsletter_table($pdo);

$type = (string)($_GET['t'] ?? 'open');
$cid = (int)($_GET['c'] ?? 0);
$sid = (int)($_GET['s'] ?? 0);

if ($type === 'click') {
    $rawUrl = trim((string)($_GET['u'] ?? ''));
    $base = rtrim((string)(app_config()['app_url'] ?? 'https://vist.my.id'), '/');
    $dest = $base . '/';
    if (str_starts_with($rawUrl, $base . '/') || $rawUrl === $base) {
        $dest = $rawUrl;
    } elseif (str_starts_with($rawUrl, '/') && !str_starts_with($rawUrl, '//')) {
        $dest = $base . $rawUrl;
    }
    if ($cid > 0 && $sid > 0) {
        try {
            $ins = $pdo->prepare("INSERT INTO newsletter_events (campaign_id, subscriber_id, event_type, target_url) VALUES (?, ?, 'click', ?)");
            $ins->execute([$cid, $sid, substr($dest, 0, 250)]);
            $pdo->prepare('UPDATE newsletter_campaigns SET click_count = click_count + 1 WHERE id = ?')->execute([$cid]);
        } catch (Throwable $eC) {}
    }
    header('Location: ' . $dest, true, 302);
    exit;
}

if ($cid > 0 && $sid > 0) {
    try {
        $chk = $pdo->prepare("SELECT id FROM newsletter_events WHERE campaign_id = ? AND subscriber_id = ? AND event_type = 'open' LIMIT 1");
        $chk->execute([$cid, $sid]);
        if (!$chk->fetch()) {
            $pdo->prepare("INSERT INTO newsletter_events (campaign_id, subscriber_id, event_type) VALUES (?, ?, 'open')")->execute([$cid, $sid]);
            $pdo->prepare('UPDATE newsletter_campaigns SET open_count = open_count + 1 WHERE id = ?')->execute([$cid]);
        }
    } catch (Throwable $eO) {}
}

header('Content-Type: image/gif');
header('Cache-Control: no-store, no-cache, must-revalidate');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
exit;
