<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/security.php';
boot_security();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = current_user();
    if ($user) {
        log_security_event((int)$user['id'], 'logout', 'Manual logout');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

header('Location: /');
exit;
