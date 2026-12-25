<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/db.php';

header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
echo trim((string)(app_config()['indexnow_key'] ?? ''));
