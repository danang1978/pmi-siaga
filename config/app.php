<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    define('APP_BOOTSTRAPPED', true);
}

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// Autoload Composer (jika sudah di-install)
$autoloadPath = BASE_PATH . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
    if (class_exists(\Dotenv\Dotenv::class)) {
        \Dotenv\Dotenv::createImmutable(BASE_PATH)->safeLoad();
    }
} else {
    // Fallback parser .env sederhana jika vendor belum di-install
    $envFile = BASE_PATH . '/.env';
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v, " \t\n\r\0\x0B\"'");
                if (!array_key_exists($k, $_ENV)) {
                    $_ENV[$k] = $v;
                }
            }
        }
    }
}

function env_val(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    $val = getenv($key);
    return $val !== false ? $val : $default;
}

date_default_timezone_set('Asia/Jakarta');

$isDebug = filter_var(env_val('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
if ($isDebug) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Harden session cookie
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('SIMSDMPMI_SESSID');
    session_start();
}

function base_url(): string
{
    $configured = trim((string) env_val('APP_URL', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/public/index.php';
    $dir = str_replace('\\', '/', dirname($scriptName));
    $dir = rtrim($dir, '/');

    return $scheme . '://' . $host . ($dir !== '' ? $dir : '');
}

function url(string $path = ''): string
{
    $base = base_url();
    if ($path === '') {
        return $base;
    }
    return $base . '/' . ltrim($path, '/');
}

function route_url(string $route, array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return url('index.php') . '?' . http_build_query($query);
}

function redirect(string $targetUrl): never
{
    header('Location: ' . $targetUrl);
    exit;
}

require_once BASE_PATH . '/helpers/security.php';
require_once BASE_PATH . '/helpers/csrf.php';
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/config/auth.php';
