<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/interactions.php';
boot_security();

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, private');

$pdo = db();
ensure_interactions_tables($pdo);
$visitorHash = interaction_visitor_hash();
$ip = client_ip();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

if ($method === 'GET') {
    $action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($_GET['action'] ?? '')))) ?? '';
    if ($action === 'summary') {
        $rawKeys = substr(trim((string)($_GET['keys'] ?? '')), 0, 2048);
        $keys = $rawKeys !== '' ? array_slice(explode(',', $rawKeys), 0, 60) : [];
        json_out(['ok' => true, 'items' => interaction_get_summary($pdo, $keys, $visitorHash)]);
    }
    if ($action === 'comments') {
        $cardKey = interaction_clean_card_key((string)($_GET['card_key'] ?? ''));
        if ($cardKey === '') {
            json_out(['ok' => false, 'error' => 'Kartu tidak valid.'], 400);
        }
        $perPage = VIST_COMMENTS_PER_PAGE;
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM card_comments WHERE card_key = ?');
        $cntStmt->execute([$cardKey]);
        $total = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare('SELECT id, author_hash, author_name, body, edit_count, created_at, updated_at FROM card_comments WHERE card_key = ? ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
        $stmt->bindValue(1, $cardKey, PDO::PARAM_STR);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $list = [];
        $mine = null;
        foreach ($rows as $r) {
            $isMine = hash_equals((string)$r['author_hash'], $visitorHash);
            $item = [
                'id' => (int)$r['id'],
                'author_name' => (string)$r['author_name'],
                'body' => (string)$r['body'],
                'edit_count' => (int)$r['edit_count'],
                'is_mine' => $isMine,
                'can_edit' => $isMine && ((int)$r['edit_count'] < 1),
                'created_at' => (string)$r['created_at'],
            ];
            if ($isMine) {
                $mine = $item;
            }
            $list[] = $item;
        }

        if ($mine === null) {
            $myStmt = $pdo->prepare('SELECT id, author_hash, author_name, body, edit_count, created_at FROM card_comments WHERE card_key = ? AND author_hash = ? LIMIT 1');
            $myStmt->execute([$cardKey, $visitorHash]);
            $myRow = $myStmt->fetch();
            if ($myRow) {
                $mine = [
                    'id' => (int)$myRow['id'],
                    'author_name' => (string)$myRow['author_name'],
                    'body' => (string)$myRow['body'],
                    'edit_count' => (int)$myRow['edit_count'],
                    'is_mine' => true,
                    'can_edit' => ((int)$myRow['edit_count'] < 1),
                    'created_at' => (string)$myRow['created_at'],
                ];
            }
        }

        json_out([
            'ok' => true,
            'card_key' => $cardKey,
            'comments' => $list,
            'mine' => $mine,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages,
            ],
        ]);
    }
    json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}
verify_same_origin();

// Verify CSRF from JSON body or header
$rawBody = file_get_contents('php://input');
if (is_string($rawBody) && strlen($rawBody) > 4096) {
    json_out(['ok' => false, 'error' => 'Ukuran permintaan terlalu besar.'], 413);
}
$input = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : $_POST;
if (!is_array($input)) {
    json_out(['ok' => false, 'error' => 'Format permintaan tidak valid.'], 400);
}
$hdrToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? ''));
if (!hash_equals(csrf_token(), $hdrToken)) {
    json_out(['ok' => false, 'error' => 'Halaman perlu dimuat ulang sebentar, lalu coba lagi ya.'], 403);
}

$action = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($input['action'] ?? '')))) ?? '';
$cardKey = interaction_clean_card_key((string)($input['card_key'] ?? ''));
if ($cardKey === '') {
    json_out(['ok' => false, 'error' => 'Identitas kartu tidak valid.'], 400);
}

if ($action === 'toggle_like') {
    if (!check_rate_limit('card_like', $ip, 30, 300)) {
        json_out(['ok' => false, 'error' => 'Terlalu banyak aktivitas suka. Coba sebentar lagi.'], 429);
    }
    $chk = $pdo->prepare('SELECT id FROM card_likes WHERE card_key = ? AND voter_hash = ? LIMIT 1');
    $chk->execute([$cardKey, $visitorHash]);
    $existId = $chk->fetchColumn();
    if ($existId) {
        $pdo->prepare('DELETE FROM card_likes WHERE id = ?')->execute([(int)$existId]);
        $liked = false;
    } else {
        $pdo->prepare('INSERT IGNORE INTO card_likes (card_key, voter_hash) VALUES (?, ?)')->execute([$cardKey, $visitorHash]);
        $liked = true;
    }
    $u = current_user();
    $actor = is_array($u) && !empty($u['name']) ? (string)$u['name'] : 'Pengunjung';
    interaction_log_event($pdo, $cardKey, $liked ? 'like' : 'unlike', 'ok', $actor, $ip, '', $liked ? 'Menyukai kartu' : 'Membatalkan suka');
    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM card_likes WHERE card_key = ?');
    $cntStmt->execute([$cardKey]);
    json_out(['ok' => true, 'card_key' => $cardKey, 'liked' => $liked, 'likes' => (int)$cntStmt->fetchColumn()]);
}

if ($action === 'track_share') {
    if (check_rate_limit('card_share', $ip . '|' . $cardKey, 15, 300)) {
        $u = current_user();
        $actor = is_array($u) && !empty($u['name']) ? (string)$u['name'] : 'Pengunjung';
        interaction_log_event($pdo, $cardKey, 'share', 'ok', $actor, $ip, '', 'Membagikan kartu');
    }
    json_out(['ok' => true, 'card_key' => $cardKey]);
}

if ($action === 'track_view') {
    if (check_rate_limit('card_view', $ip . '|' . $cardKey, 1, 300)) {
        interaction_log_event($pdo, $cardKey, 'view', 'ok', 'Pengunjung', $ip, '', 'Melihat kartu');
    }
    json_out(['ok' => true, 'card_key' => $cardKey]);
}

if ($action === 'add_comment' || $action === 'edit_comment') {
    if (trim((string)($input['website_hp'] ?? '')) !== '') {
        json_out(['ok' => true, 'notice' => 'Terima kasih atas partisipasi kamu.']);
    }
    if (!check_rate_limit('card_comment', $ip, 10, 300)) {
        json_out(['ok' => false, 'error' => 'Terlalu banyak percobaan komentar. Tunggu beberapa menit.'], 429);
    }
    if ($action === 'add_comment' && empty($input['terms_accepted'])) {
        json_out(['ok' => false, 'error' => 'Kamu wajib menyetujui Syarat & Ketentuan VIST sebelum mengirim komentar.'], 400);
    }

    $rawComment = (string)($input['body'] ?? '');
    $stripped = interaction_strip_and_detect_links($rawComment);
    $cleanBody = $stripped['clean'];
    $hadLink = (bool)$stripped['had_link'];

    if (mb_strlen($cleanBody, 'UTF-8') < 3) {
        if ($hadLink) {
            interaction_log_event($pdo, $cardKey, 'comment_banned', 'banned', (string)($input['author_name'] ?? 'Pengunjung'), $ip, $rawComment, 'Tautan spam terlarang -> Ban IP permanen');
            interaction_enforce_permanent_ban($pdo, $ip, 'spam', 'Menulis tautan terlarang di kolom komentar');
            json_out([
                'ok' => false,
                'banned' => true,
                'error' => 'Tautan tidak diperbolehkan di kolom komentar dan akses dibatasi karena spam.',
            ], 403);
        }
        json_out(['ok' => false, 'error' => 'Komentar minimal 3 karakter (tanpa tautan/link).'], 400);
    }
    if (mb_strlen($cleanBody, 'UTF-8') > VIST_COMMENT_MAX_CHARS) {
        json_out(['ok' => false, 'error' => 'Komentar maksimal ' . VIST_COMMENT_MAX_CHARS . ' karakter.'], 400);
    }
    $cleanBody = mb_substr($cleanBody, 0, VIST_COMMENT_MAX_CHARS, 'UTF-8');

    // Background AI Gemini + local shield moderation
    $mod = interaction_moderate_with_gemini($cleanBody, $hadLink);
    if (empty($mod['allow'])) {
        $actorRaw = trim((string)($input['author_name'] ?? 'Pengunjung'));
        if (!empty($mod['ban_ip_permanent'])) {
            interaction_log_event($pdo, $cardKey, 'comment_banned', 'banned', $actorRaw, $ip, $cleanBody, 'AI Gemini (' . (string)$mod['category'] . '): ' . (string)$mod['reason']);
            interaction_enforce_permanent_ban($pdo, $ip, (string)$mod['category'], (string)$mod['reason']);
            json_out([
                'ok' => false,
                'banned' => true,
                'error' => 'Komentar tidak dapat diterbitkan karena terdeteksi sebagai spam.',
            ], 403);
        }
        interaction_log_event($pdo, $cardKey, 'comment_blocked', 'blocked', $actorRaw, $ip, $cleanBody, 'AI Gemini (' . (string)$mod['category'] . '): ' . (string)$mod['reason']);
        log_security_event(null, 'comment_blocked_toxic', 'cat=' . (string)$mod['category'] . ';card=' . $cardKey);
        json_out([
            'ok' => false,
            'error' => (string)$mod['reason'] !== '' ? (string)$mod['reason'] : 'Komentar ditolak otomatis karena tidak sopan, kasar, menghina, atau provokatif.',
        ], 422);
    }

    if ($action === 'add_comment') {
        $chk = $pdo->prepare('SELECT id FROM card_comments WHERE card_key = ? AND author_hash = ? LIMIT 1');
        $chk->execute([$cardKey, $visitorHash]);
        if ($chk->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Setiap pengguna hanya diperbolehkan menulis 1 komentar per kartu. Gunakan tombol Edit (maksimal 1 kali edit).'], 409);
        }
        $user = current_user();
        $rawName = is_array($user) && !empty($user['name'])
            ? (string)$user['name']
            : trim(strip_tags((string)($input['author_name'] ?? '')));
        $nameClean = interaction_strip_and_detect_links($rawName)['clean'];
        $authorName = mb_strlen($nameClean) >= 2 ? mb_substr($nameClean, 0, 48) : 'Pengunjung VIST';

        $ins = $pdo->prepare('INSERT INTO card_comments (card_key, author_hash, author_name, body, edit_count, terms_accepted, ip_address) VALUES (?, ?, ?, ?, 0, 1, ?)');
        $ins->execute([$cardKey, $visitorHash, $authorName, $cleanBody, substr($ip, 0, 45)]);
        interaction_log_event($pdo, $cardKey, 'comment_add', 'ok', $authorName, $ip, $cleanBody, $hadLink ? 'Lolos AI (tautan dihapus otomatis)' : 'Lolos moderasi AI Gemini');
        $notice = $hadLink ? 'Komentar terbit. Segala bentuk tautan otomatis dihapus.' : 'Komentar kamu berhasil diterbitkan.';
        json_out(['ok' => true, 'notice' => $notice, 'id' => (int)$pdo->lastInsertId()]);
    }

    // edit_comment: strictly max 1 edit per user per card
    $stmt = $pdo->prepare('SELECT id, edit_count FROM card_comments WHERE card_key = ? AND author_hash = ? LIMIT 1');
    $stmt->execute([$cardKey, $visitorHash]);
    $row = $stmt->fetch();
    if (!$row) {
        json_out(['ok' => false, 'error' => 'Komentar kamu di kartu ini tidak ditemukan.'], 404);
    }
    if ((int)$row['edit_count'] >= 1) {
        json_out(['ok' => false, 'error' => 'Batas edit tercapai: komentar hanya dapat diedit 1 kali.'], 403);
    }
    $upd = $pdo->prepare('UPDATE card_comments SET body = ?, edit_count = edit_count + 1, ip_address = ? WHERE id = ?');
    $upd->execute([$cleanBody, substr($ip, 0, 45), (int)$row['id']]);
    $uEd = current_user();
    $edActor = is_array($uEd) && !empty($uEd['name']) ? (string)$uEd['name'] : 'Pengunjung';
    interaction_log_event($pdo, $cardKey, 'comment_edit', 'ok', $edActor, $ip, $cleanBody, $hadLink ? 'Edit 1/1 lolos AI (tautan dihapus)' : 'Edit 1/1 lolos moderasi AI Gemini');
    $notice = $hadLink ? 'Komentar diperbarui (1/1 edit terpakai). Segala tautan otomatis dihapus.' : 'Komentar berhasil diperbarui (batas 1/1 edit terpakai).';
    json_out(['ok' => true, 'notice' => $notice]);
}

json_out(['ok' => false, 'error' => 'Aksi tidak valid.'], 400);
