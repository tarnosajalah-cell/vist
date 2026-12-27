<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/bot_assistant.php';
boot_security();

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, private');

function bot_json_out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    bot_json_out(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}
verify_same_origin();

$raw = file_get_contents('php://input');
if (is_string($raw) && strlen($raw) > 4096) {
    bot_json_out(['ok' => false, 'error' => 'Ukuran permintaan terlalu besar.'], 413);
}
$input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $_POST;
if (!is_array($input)) {
    bot_json_out(['ok' => false, 'error' => 'Format permintaan tidak valid.'], 400);
}

$hdrToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? ''));
if (!hash_equals(csrf_token(), $hdrToken)) {
    bot_json_out(['ok' => false, 'error' => 'Halaman perlu dimuat ulang sebentar, lalu coba kirim lagi ya.'], 403);
}

$ip = client_ip();
if (!check_rate_limit('vist_bot_ask', $ip, 15, 300)) {
    bot_json_out(['ok' => false, 'error' => 'Terlalu banyak pertanyaan dalam 5 menit. Tunggu sebentar ya.'], 429);
}

$pdo = db();
ensure_interactions_tables($pdo);

$rawQ = (string)($input['question'] ?? '');
$lang = ((string)($input['lang'] ?? 'id')) === 'en' ? 'en' : 'id';
$stripped = interaction_strip_and_detect_links($rawQ);
$cleanQ = $stripped['clean'];
$hadLink = (bool)$stripped['had_link'];

if (mb_strlen($cleanQ, 'UTF-8') < 2) {
    bot_json_out(['ok' => false, 'error' => 'Tulis pertanyaan minimal 2 karakter (tanpa tautan/link).'], 400);
}
if (mb_strlen($cleanQ, 'UTF-8') > VIST_BOT_MAX_QUESTION_CHARS) {
    bot_json_out(['ok' => false, 'error' => 'Pertanyaan maksimal ' . VIST_BOT_MAX_QUESTION_CHARS . ' karakter.'], 400);
}

$localMod = interaction_local_moderation_screen($cleanQ, $hadLink);
if (empty($localMod['allow'])) {
    if (!empty($localMod['ban_ip_permanent'])) {
        interaction_log_event($pdo, 'vist:bot', 'bot_banned', 'banned', 'Pengunjung', $ip, $cleanQ, (string)$localMod['reason']);
        interaction_enforce_permanent_ban($pdo, $ip, 'bot_spam', (string)$localMod['reason']);
        bot_json_out(['ok' => false, 'error' => 'Pesan spam/clickbait diblokir otomatis.'], 403);
    }
    interaction_log_event($pdo, 'vist:bot', 'bot_blocked', 'blocked', 'Pengunjung', $ip, $cleanQ, (string)$localMod['reason']);
    bot_json_out(['ok' => false, 'error' => 'Yuk gunakan bahasa yang sopan saat bertanya ya.'], 422);
}

$res = bot_ask_gemini($pdo, $cleanQ, $lang);
$user = current_user();
$actor = is_array($user) && !empty($user['name']) ? (string)$user['name'] : 'Pengunjung';
interaction_log_event($pdo, 'vist:bot', 'bot_ask', 'ok', $actor, $ip, $cleanQ, 'Bot (' . (string)($res['source'] ?? 'local') . ')');

bot_json_out($res, 200);
