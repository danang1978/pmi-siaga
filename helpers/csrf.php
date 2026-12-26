<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function generate_csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

function verify_csrf_token(?string $token = null): bool
{
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($sessionToken === '' || !is_string($submitted) || $submitted === '') {
        return false;
    }
    return hash_equals($sessionToken, $submitted);
}

function require_csrf(): void
{
    if (!verify_csrf_token()) {
        http_response_code(403);
        exit('Token keamanan (CSRF) tidak valid atau sesi kedaluwarsa. Silakan muat ulang halaman.');
    }
}
