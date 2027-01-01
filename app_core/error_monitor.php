<?php
declare(strict_types=1);

function ensure_error_monitor_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS app_error_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            fingerprint CHAR(40) NOT NULL UNIQUE,
            source VARCHAR(16) NOT NULL DEFAULT "php",
            level VARCHAR(24) NOT NULL DEFAULT "error",
            message VARCHAR(500) NOT NULL,
            file_path VARCHAR(255) NOT NULL DEFAULT "",
            line_no INT UNSIGNED NOT NULL DEFAULT 0,
            stack_trace TEXT NULL,
            request_url VARCHAR(255) NOT NULL DEFAULT "",
            http_method VARCHAR(12) NOT NULL DEFAULT "GET",
            user_agent VARCHAR(200) NOT NULL DEFAULT "",
            ip_hash CHAR(64) NOT NULL DEFAULT "",
            occurrences INT UNSIGNED NOT NULL DEFAULT 1,
            status VARCHAR(16) NOT NULL DEFAULT "open",
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            alerted_at DATETIME NULL DEFAULT NULL,
            INDEX idx_err_status_last (status, last_seen),
            INDEX idx_err_source_last (source, last_seen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $done = true;
}

function vist_error_scrub_pii(string $text): string
{
    $text = preg_replace('/(password|passwd|pwd|secret|token|apikey|api_key|authorization|cookie)\s*[:=]\s*[^\s&;,]+/i', '$1=[REDACTED]', $text) ?? $text;
    $text = preg_replace('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', '[EMAIL]', $text) ?? $text;
    $homeDir = dirname(__DIR__);
    if ($homeDir !== '' && $homeDir !== '/') {
        $text = str_replace($homeDir, '', $text);
    }
    return $text;
}

function vist_capture_error(array $data): bool
{
    static $inCapture = false;
    if ($inCapture) {
        return false;
    }
    $inCapture = true;
    try {
        if (!function_exists('db')) {
            return false;
        }
        $pdo = db();
        ensure_error_monitor_table($pdo);

        $source = strtolower(trim((string)($data['source'] ?? 'php')));
        if (!in_array($source, ['php', 'js'], true)) {
            $source = 'php';
        }
        $level = strtolower(trim((string)($data['level'] ?? 'error')));
        if (!in_array($level, ['fatal', 'exception', 'error', 'warning', 'unhandledrejection'], true)) {
            $level = 'error';
        }

        $rawMsg = trim((string)($data['message'] ?? 'Unknown error'));
        if ($rawMsg === '') {
            $rawMsg = 'Unknown error';
        }
        $message = mb_substr(vist_error_scrub_pii($rawMsg), 0, 490);
        $filePath = mb_substr(vist_error_scrub_pii(trim((string)($data['file'] ?? ''))), 0, 250);
        $lineNo = max(0, (int)($data['line'] ?? 0));
        $trace = mb_substr(vist_error_scrub_pii(trim((string)($data['trace'] ?? ''))), 0, 4000);
        $reqUrl = mb_substr(vist_error_scrub_pii(trim((string)($data['url'] ?? (string)($_SERVER['REQUEST_URI'] ?? '')))), 0, 250);
        $method = strtoupper(substr(preg_replace('/[^A-Z]/i', '', (string)($data['method'] ?? (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))), 0, 10));
        if ($method === '') {
            $method = 'GET';
        }
        $ua = mb_substr(trim((string)($data['ua'] ?? (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))), 0, 195);
        $ipRaw = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $ipHash = hash('sha256', $ipRaw . '|vist_err_salt');

        $normMsg = preg_replace('/\b\d+\b/', '#', $message) ?? $message;
        $fingerprint = sha1($source . '|' . $level . '|' . $filePath . '|' . $lineNo . '|' . mb_substr($normMsg, 0, 180));

        $chk = $pdo->prepare('SELECT id, status, occurrences, alerted_at FROM app_error_events WHERE fingerprint = ? LIMIT 1');
        $chk->execute([$fingerprint]);
        $existing = $chk->fetch();

        $shouldAlert = false;
        $isNew = false;

        if ($existing) {
            $wasResolved = ((string)$existing['status'] === 'resolved');
            $nextStatus = ((string)$existing['status'] === 'ignored') ? 'ignored' : 'open';
            $upd = $pdo->prepare(
                'UPDATE app_error_events
                 SET occurrences = occurrences + 1,
                     last_seen = NOW(),
                     status = ?,
                     request_url = ?,
                     user_agent = ?,
                     stack_trace = CASE WHEN ? <> "" THEN ? ELSE stack_trace END
                 WHERE id = ?'
            );
            $upd->execute([$nextStatus, $reqUrl, $ua, $trace, $trace, (int)$existing['id']]);
            if ($wasResolved && in_array($level, ['fatal', 'exception', 'error'], true)) {
                $shouldAlert = true;
            } elseif ($nextStatus === 'open' && in_array($level, ['fatal', 'exception'], true)) {
                $lastAlertTs = !empty($existing['alerted_at']) ? strtotime((string)$existing['alerted_at']) : 0;
                if ($lastAlertTs === 0 || (time() - $lastAlertTs) >= 21600) {
                    $shouldAlert = true;
                }
            }
            $eventId = (int)$existing['id'];
        } else {
            $isNew = true;
            $ins = $pdo->prepare(
                'INSERT INTO app_error_events
                 (fingerprint, source, level, message, file_path, line_no, stack_trace, request_url, http_method, user_agent, ip_hash, occurrences, status, first_seen, last_seen)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, "open", NOW(), NOW())'
            );
            $ins->execute([$fingerprint, $source, $level, $message, $filePath, $lineNo, $trace, $reqUrl, $method, $ua, $ipHash]);
            $eventId = (int)$pdo->lastInsertId();
            if (in_array($level, ['fatal', 'exception', 'error', 'unhandledrejection'], true)) {
                $shouldAlert = true;
            }
        }

        if ($shouldAlert && function_exists('vist_send_email') && function_exists('app_config')) {
            $allowMail = true;
            if (function_exists('check_rate_limit')) {
                $allowMail = check_rate_limit('err_monitor_mail', 'global_admin', 10, 3600);
            }
            if ($allowMail) {
                $cfg = app_config();
                $admEmail = trim((string)($cfg['admin_email'] ?? ''));
                if ($admEmail === '') {
                    $admRow = $pdo->query('SELECT email FROM users WHERE role = "admin" ORDER BY id ASC LIMIT 1')->fetch();
                    $admEmail = trim((string)($admRow['email'] ?? ''));
                }
                if ($admEmail !== '' && filter_var($admEmail, FILTER_VALIDATE_EMAIL)) {
                    $baseUrl = rtrim((string)($cfg['app_url'] ?? 'https://vist.my.id'), '/');
                    $tag = $isNew ? 'Error Baru' : 'Error Muncul Kembali';
                    $srcLabel = $source === 'js' ? 'Browser (JS)' : 'Server (PHP)';
                    $subj = '[VIST Monitor] ' . $tag . ' (' . strtoupper($level) . ' - ' . $srcLabel . ')';
                    $body = "Halo Admin VIST,\n\n"
                        . "Sistem pemantau error VIST mendeteksi gangguan pada situs:\n\n"
                        . "Sumber: {$srcLabel}\n"
                        . "Tingkat: " . strtoupper($level) . "\n"
                        . "Pesan: {$message}\n"
                        . "Lokasi: " . ($filePath !== '' ? $filePath . ($lineNo > 0 ? ':' . $lineNo : '') : '-') . "\n"
                        . "Halaman: " . ($reqUrl !== '' ? $reqUrl : '-') . "\n"
                        . "Waktu: " . date('d-m-Y H:i:s') . "\n\n"
                        . "Periksa detail lengkap & stack trace di Panel Admin:\n"
                        . $baseUrl . "/admin\n";
                    if (@vist_send_email($admEmail, $subj, $body)) {
                        $pdo->prepare('UPDATE app_error_events SET alerted_at = NOW() WHERE id = ?')->execute([$eventId]);
                    }
                }
            }
        }
        return true;
    } catch (Throwable $e) {
        @error_log('VIST error_monitor internal: ' . $e->getMessage());
        return false;
    } finally {
        $inCapture = false;
    }
}

function vist_register_error_monitor(): void
{
    static $registered = false;
    if ($registered || PHP_SAPI === 'cli') {
        return;
    }
    $registered = true;

    set_error_handler(static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): bool {
        if ((error_reporting() & $errno) === 0) {
            return false;
        }
        $level = in_array($errno, [E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true) ? 'error' : 'warning';
        vist_capture_error([
            'source' => 'php',
            'level' => $level,
            'message' => $errstr,
            'file' => $errfile,
            'line' => $errline,
            'trace' => '',
        ]);
        return false;
    });

    set_exception_handler(static function (Throwable $ex): void {
        vist_capture_error([
            'source' => 'php',
            'level' => 'exception',
            'message' => get_class($ex) . ': ' . $ex->getMessage(),
            'file' => $ex->getFile(),
            'line' => $ex->getLine(),
            'trace' => $ex->getTraceAsString(),
        ]);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Gangguan Sementara - VIST</title></head>'
            . '<body style="margin:0;background:#071918;color:#F8FAFC;font-family:system-ui,-apple-system,sans-serif;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:20px;">'
            . '<div style="max-width:460px;background:#0F2927;border:1px solid rgba(45,212,191,0.28);border-radius:18px;padding:28px;text-align:center;">'
            . '<div style="font-size:20px;font-weight:800;color:#5EEAD4;margin-bottom:8px;">VIST</div>'
            . '<h1 style="font-size:18px;margin:0 0 10px;">Halaman sedang mengalami gangguan sementara</h1>'
            . '<p style="font-size:14px;line-height:1.6;color:#CBD5E1;margin:0 0 18px;">Laporan teknis telah tercatat otomatis untuk segera diperiksa tim kami. Silakan muat ulang atau kembali ke beranda.</p>'
            . '<a href="/" style="display:inline-block;background:#0D9488;color:#FFFFFF;text-decoration:none;font-weight:700;padding:10px 22px;border-radius:999px;font-size:14px;">Kembali ke Beranda</a>'
            . '</div></body></html>';
    });

    register_shutdown_function(static function (): void {
        $last = error_get_last();
        if (!is_array($last)) {
            return;
        }
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
        if (!in_array((int)($last['type'] ?? 0), $fatalTypes, true)) {
            return;
        }
        vist_capture_error([
            'source' => 'php',
            'level' => 'fatal',
            'message' => (string)($last['message'] ?? 'Fatal PHP Error'),
            'file' => (string)($last['file'] ?? ''),
            'line' => (int)($last['line'] ?? 0),
            'trace' => '',
        ]);
    });
}

function vist_error_monitor_stats(PDO $pdo, int $limit = 15): array
{
    ensure_error_monitor_table($pdo);
    $openCount = (int)$pdo->query('SELECT COUNT(*) FROM app_error_events WHERE status = "open"')->fetchColumn();
    $resolvedCount = (int)$pdo->query('SELECT COUNT(*) FROM app_error_events WHERE status = "resolved"')->fetchColumn();
    $last24h = (int)$pdo->query('SELECT COALESCE(SUM(occurrences), 0) FROM app_error_events WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 24 HOUR)')->fetchColumn();
    $phpOpen = (int)$pdo->query('SELECT COUNT(*) FROM app_error_events WHERE status = "open" AND source = "php"')->fetchColumn();
    $jsOpen = (int)$pdo->query('SELECT COUNT(*) FROM app_error_events WHERE status = "open" AND source = "js"')->fetchColumn();
    $stmt = $pdo->prepare('SELECT * FROM app_error_events ORDER BY FIELD(status, "open", "resolved", "ignored"), last_seen DESC LIMIT ?');
    $stmt->bindValue(1, max(1, min(50, $limit)), PDO::PARAM_INT);
    $stmt->execute();
    $issues = $stmt->fetchAll();

    return [
        'open' => $openCount,
        'resolved' => $resolvedCount,
        'last_24h' => $last24h,
        'php_open' => $phpOpen,
        'js_open' => $jsOpen,
        'issues' => $issues,
    ];
}

function vist_error_monitor_update_status(PDO $pdo, int $id, string $action): bool
{
    ensure_error_monitor_table($pdo);
    if ($id <= 0) {
        return false;
    }
    if ($action === 'delete') {
        $st = $pdo->prepare('DELETE FROM app_error_events WHERE id = ?');
        return $st->execute([$id]);
    }
    $map = ['resolve' => 'resolved', 'reopen' => 'open', 'ignore' => 'ignored'];
    if (!isset($map[$action])) {
        return false;
    }
    $st = $pdo->prepare('UPDATE app_error_events SET status = ? WHERE id = ?');
    return $st->execute([$map[$action], $id]);
}

function vist_error_monitor_purge_resolved(PDO $pdo): int
{
    ensure_error_monitor_table($pdo);
    $st = $pdo->prepare('DELETE FROM app_error_events WHERE status IN ("resolved", "ignored")');
    $st->execute();
    return $st->rowCount();
}
