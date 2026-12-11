<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Derive the app's root path from the requested script so root and subfolder installs both work.
$scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
$segments = array_values(array_filter(explode('/', trim($scriptDir, '/')), static fn($part) => $part !== ''));
if ($segments !== [] && in_array(end($segments), ['admin', 'auth', 'api'], true)) {
    array_pop($segments);
}
$basePath = $segments === [] ? '' : '/' . implode('/', $segments);
if (!defined('BASE_URL')) {
    define('BASE_URL', $basePath);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_DATABASE') ?: 'nexatech_retail_os';
    $user = getenv('DB_USERNAME') ?: 'root';
    $pass = getenv('DB_PASSWORD') ?: '';
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);
    return $pdo;
}
