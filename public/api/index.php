<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Controllers\ApiController;
use App\Helpers\JsonResponse;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Allow: GET, POST, OPTIONS');
    http_response_code(204);
    exit;
}

$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$apiPosition = strpos($path, '/api');
$route = $apiPosition === false ? '/' : substr($path, $apiPosition + 4);
$route = '/' . trim($route, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$controller = new ApiController();

match ([$method, $route]) {
    ['GET', '/wheel'] => $controller->wheel(),
    ['POST', '/check-phone'] => $controller->checkPhone(),
    ['POST', '/spin'] => $controller->spin(),
    default => JsonResponse::error('NOT_FOUND', 'Endpoint introuvable.', 404),
};
