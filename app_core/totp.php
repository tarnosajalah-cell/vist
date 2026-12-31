<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_2fa_schema(): void {
    $stamp = sys_get_temp_dir() . '/vist_2fa_v79.ok';
    if (is_file($stamp)) {
        return;
    }
    $pdo = db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS user_2fa (
            user_id INT PRIMARY KEY,
            secret VARCHAR(64) NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            backup_hashes TEXT DEFAULT NULL,
            enabled_at DATETIME DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    @file_put_contents($stamp, '1');
}

function totp_base32_encode(string $bytes): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $len = strlen($bytes);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function totp_base32_decode(string $b32): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32) ?? '');
    $bits = '';
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $clean[$i]);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_generate_secret(): string {
    return substr(totp_base32_encode(random_bytes(20)), 0, 32);
}

function totp_code(string $secret, ?int $timestamp = null): string {
    $time = $timestamp ?? time();
    $counter = intdiv($time, 30);
    $key = totp_base32_decode($secret);
    $binCounter = pack('N*', 0, $counter);
    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $value = (
        ((ord($hash[$offset]) & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) << 8) |
        (ord($hash[$offset + 3]) & 0xFF)
    );
    return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify_secret(string $secret, string $input, int $window = 1): bool {
    $clean = preg_replace('/\D/', '', $input) ?? '';
    if (strlen($clean) !== 6) {
        return false;
    }
    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(totp_code($secret, $now + ($i * 30)), $clean)) {
            return true;
        }
    }
    return false;
}

function totp_otpauth_uri(string $email, string $secret): string {
    $issuer = 'VIST';
    $label = rawurlencode($issuer . ':' . $email);
    return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

function get_or_init_user_2fa(int $userId): array {
    ensure_2fa_schema();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM user_2fa WHERE user_id = ? LIMIT 1');
    $st->execute([$userId]);
    $row = $st->fetch();
    if ($row) {
        return $row;
    }
    $secret = totp_generate_secret();
    $ins = $pdo->prepare('INSERT INTO user_2fa (user_id, secret, enabled) VALUES (?, ?, 0)');
    $ins->execute([$userId, $secret]);
    return [
        'user_id' => $userId,
        'secret' => $secret,
        'enabled' => 0,
        'backup_hashes' => null,
    ];
}

function activate_user_2fa(int $userId, string $secret): array {
    ensure_2fa_schema();
    $plainCodes = [];
    $hashes = [];
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $appKey = (string)(app_config()['app_key'] ?? 'vist-key');
    for ($n = 0; $n < 8; $n++) {
        $code = '';
        for ($c = 0; $c < 8; $c++) {
            $code .= $alphabet[random_int(0, $max)];
        }
        $formatted = substr($code, 0, 4) . '-' . substr($code, 4, 4);
        $plainCodes[] = $formatted;
        $pqKey = function_exists('pq_derive_subkey') ? pq_derive_subkey('totp_backup') : $appKey;
        $hashes[] = hash_hmac('sha512', 'bk|' . $userId . '|' . $code, $pqKey);
    }
    $pdo = db();
    $upd = $pdo->prepare('UPDATE user_2fa SET secret = ?, enabled = 1, backup_hashes = ?, enabled_at = NOW() WHERE user_id = ?');
    $upd->execute([$secret, json_encode($hashes), $userId]);
    log_security_event($userId, '2fa_enabled', 'totp_activated');
    return $plainCodes;
}

function verify_user_2fa_code(int $userId, string $input): bool {
    $rec = get_or_init_user_2fa($userId);
    if ((int)$rec['enabled'] !== 1) {
        return false;
    }
    if (totp_verify_secret((string)$rec['secret'], $input, 1)) {
        return true;
    }
    $norm = strtoupper(preg_replace('/[^A-Z0-9]/', '', $input) ?? '');
    if (strlen($norm) === 8 && !empty($rec['backup_hashes'])) {
        $hashes = json_decode((string)$rec['backup_hashes'], true);
        if (is_array($hashes)) {
            $appKey = (string)(app_config()['app_key'] ?? 'vist-key');
            $pqKey = function_exists('pq_derive_subkey') ? pq_derive_subkey('totp_backup') : $appKey;
    $cand = hash_hmac('sha512', 'bk|' . $userId . '|' . $norm, $pqKey);
    $candLegacy = hash_hmac('sha256', 'bk|' . $userId . '|' . $norm, $appKey);
            foreach ($hashes as $idx => $h) {
                if (is_string($h) && (hash_equals($h, $cand) || hash_equals($h, $candLegacy))) {
                    unset($hashes[$idx]);
                    $upd = db()->prepare('UPDATE user_2fa SET backup_hashes = ? WHERE user_id = ?');
                    $upd->execute([json_encode(array_values($hashes)), $userId]);
                    log_security_event($userId, '2fa_backup_used', 'remaining=' . count($hashes));
                    return true;
                }
            }
        }
    }
    return false;
}

function admin_reset_user_2fa(int $userId): void {
    ensure_2fa_schema();
    db()->prepare('DELETE FROM user_2fa WHERE user_id = ?')->execute([$userId]);
}

function totp_verify_and_consume(PDO $pdo, int $userId, string $secret, string $input, int $window = 1): bool {
    if (!totp_verify_secret($secret, $input, $window)) {
        return false;
    }
    $clean = preg_replace('/\D/', '', $input) ?? '';
    $slot = (int)floor(time() / 30);
    $key = 'totp_used:' . $userId . ':' . $slot . ':' . $clean;
    if (function_exists('check_rate_limit')) {
        return check_rate_limit('totp_replay_guard', $key, 1, 95);
    }
    return true;
}
