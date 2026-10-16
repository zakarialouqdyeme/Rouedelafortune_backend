<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$configFile = BASE_PATH . '/config/config.php';
$config = require (is_file($configFile) ? $configFile : BASE_PATH . '/config/config.example.php');
$corsConfigFile = BASE_PATH . '/config/cors.php';
if (is_file($corsConfigFile)) {
    $config['cors'] = require $corsConfigFile;
}
\App\Config\Config::load($config);

date_default_timezone_set((string) \App\Config\Config::get('app.timezone', 'Africa/Casablanca'));

$production = \App\Config\Config::get('app.env', 'production') === 'production';
ini_set('display_errors', $production ? '0' : '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);

set_exception_handler(static function (Throwable $e) use ($production): void {
    \App\Helpers\Logger::error('Unhandled exception', $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => ['code' => 'SERVER_ERROR', 'message' => 'Une erreur interne est survenue.']], JSON_UNESCAPED_UNICODE);
    } else {
        echo $production ? 'Une erreur interne est survenue.' : '<pre>' . htmlspecialchars((string) $e) . '</pre>';
    }
});

require_once BASE_PATH . '/src/Helpers/functions.php';
