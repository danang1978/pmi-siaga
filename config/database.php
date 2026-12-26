<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

final class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host   = trim((string) env_val('DB_HOST', '127.0.0.1'));
        $port   = trim((string) env_val('DB_PORT', '3306'));
        $socket = trim((string) env_val('DB_SOCKET', ''));
        $name   = (string) (env_val('DB_NAME') ?? env_val('DB_DATABASE', 'sim_sdm_pmi'));
        $user   = (string) (env_val('DB_USER') ?? env_val('DB_USERNAME', 'root'));
        $pass   = (string) (env_val('DB_PASS') ?? env_val('DB_PASSWORD', ''));

        if ($socket !== '' && file_exists($socket)) {
            $dsn = "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4";
        } else {
            if (strtolower($host) === 'localhost') {
                $host = '127.0.0.1';
            }
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        }
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            $debug = filter_var(env_val('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
            if ($debug) {
                throw $e;
            }
            http_response_code(500);
            exit('Koneksi database gagal. Silakan hubungi administrator.');
        }

        return self::$instance;
    }
}

function db(): PDO
{
    return Database::getConnection();
}
