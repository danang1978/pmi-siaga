<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
}
generate_csrf_token();
flash_set('success', 'Anda telah keluar dari sistem.');
redirect(url('index.php'));
