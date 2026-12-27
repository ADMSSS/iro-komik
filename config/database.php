<?php

declare(strict_types=1);

function iro_config(): array
{
    static $baseConfig = null;

    if ($baseConfig === null) {
        $envPath = __DIR__ . '/env.php';
        $examplePath = __DIR__ . '/env.example.php';
        $loaded = array();

        if (is_file($envPath)) {
            $raw = require $envPath;
            if (is_array($raw)) {
                $loaded = $raw;
            }
        } elseif (is_file($examplePath)) {
            $raw = require $examplePath;
            if (is_array($raw)) {
                $loaded = $raw;
            }
        }

        $baseConfig = array(
            'db_host' => (string) ($loaded['db_host'] ?? '127.0.0.1'),
            'db_port' => (int) ($loaded['db_port'] ?? 3306),
            'db_name' => (string) ($loaded['db_name'] ?? 'iro_komik'),
            'db_test_name' => (string) ($loaded['db_test_name'] ?? 'iro_komik_test'),
            'db_user' => (string) ($loaded['db_user'] ?? 'root'),
            'db_pass' => (string) ($loaded['db_pass'] ?? ''),
            'base_url' => (string) ($loaded['base_url'] ?? ''),
            'admin_login_key' => (string) ($loaded['admin_login_key'] ?? ''),
            'app_env' => (string) ($loaded['app_env'] ?? 'local'),
        );
    }

    $config = $baseConfig;
    $envDbName = getenv('IRO_DB_NAME');
    if ($envDbName !== false && trim((string) $envDbName) !== '') {
        $config['db_name'] = trim((string) $envDbName);
    }

    return $config;
}

function db(bool $reset = false): PDO
{
    static $pdo = null;

    if ($reset) {
        $pdo = null;
    }

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = iro_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );

    $options = array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    );

    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], $options);

    return $pdo;
}
