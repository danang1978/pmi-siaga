<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login();
require_once BASE_PATH . '/helpers/notifikasi.php';

$user     = current_user();
$userId   = (int) ($user['id'] ?? 0);
$fallback = route_url(dashboard_route_for_role(current_role() ?? 'personil'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'read_all')) {
    require_csrf();
    mark_all_notifications_read($user);
    $back = trim((string) ($_POST['back'] ?? ''));
    if ($back !== '' && str_starts_with($back, base_url())) {
        redirect($back);
    }
    redirect($fallback);
}

$key = trim((string) ($_GET['key'] ?? ''));
$to  = trim((string) ($_GET['to'] ?? ''));

if ($key !== '' && $userId > 0) {
    mark_notification_read($userId, $key);
}

if ($to !== '' && str_starts_with($to, base_url())) {
    redirect($to);
}

redirect($fallback);
