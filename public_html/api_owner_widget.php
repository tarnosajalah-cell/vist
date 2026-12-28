<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_core/security.php';
require_once dirname(__DIR__) . '/app_core/interactions.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
verify_host_header(app_config());
waf_inspect_request();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function widget_json_out(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    widget_json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$ip = client_ip();
if (!check_rate_limit('owner_widget', $ip, 60, 600)) {
    widget_json_out(['ok' => false, 'error' => 'Rate limit exceeded'], 429);
}

$pdo = db();
ensure_site_settings_table($pdo);
ensure_interactions_tables($pdo);

$storedToken = trim((string)cms_get_setting($pdo, 'owner_widget_token', ''));
$providedToken = trim((string)($_SERVER['HTTP_X_VIST_WIDGET_TOKEN'] ?? ''));

if ($storedToken === '' || $providedToken === '' || !hash_equals($storedToken, $providedToken)) {
    log_security_event(null, 'owner_widget_auth_fail', 'ip=' . $ip);
    widget_json_out(['ok' => false, 'error' => 'Unauthorized'], 401);
}

$views24h = 0;
$interactions24h = 0;
$pendingProps = 0;
$wafBlocks24h = 0;
$partnerClicks = 0;

try {
    $pendingProps = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status = 'pending'")->fetchColumn();
} catch (Throwable $e) {
}

try {
    $views24h = (int)$pdo->query(
        "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type = 'view' AND created_at >= (NOW() - INTERVAL 24 HOUR)"
    )->fetchColumn();
    $interactions24h = (int)$pdo->query(
        "SELECT COUNT(*) FROM card_interaction_logs WHERE event_type IN ('like','comment_add','comment_edit','share','bot_ask') AND created_at >= (NOW() - INTERVAL 24 HOUR)"
    )->fetchColumn();
} catch (Throwable $e) {
}

try {
    $wafBlocks24h = (int)$pdo->query(
        "SELECT COUNT(*) FROM security_logs WHERE (event_type LIKE 'waf_%' OR event_type LIKE '%ban%' OR event_type LIKE '%blocked%') AND created_at >= (NOW() - INTERVAL 24 HOUR)"
    )->fetchColumn();
} catch (Throwable $e) {
}

try {
    $partnerClicks = (int)$pdo->query("SELECT COALESCE(SUM(clicks_count), 0) FROM affiliate_offers")->fetchColumn();
} catch (Throwable $e) {
}

$dt = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
widget_json_out([
    'ok' => true,
    'views_24h' => $views24h,
    'interactions_24h' => $interactions24h,
    'pending_props' => $pendingProps,
    'waf_blocks_24h' => $wafBlocks24h,
    'partner_clicks' => $partnerClicks,
    'updated_at' => $dt->format('H:i') . ' WIB',
]);
