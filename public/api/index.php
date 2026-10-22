<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Controllers\ApiController;
use App\Helpers\JsonResponse;
use App\Middleware\CorsMiddleware;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
CorsMiddleware::handle();

$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$apiPosition = strpos($path, '/api');
$route = $apiPosition === false ? '/' : substr($path, $apiPosition + 4);
$route = '/' . trim($route, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$controller = new ApiController();

match ([$method, $route]) {
    ['GET', '/wheel'] => $controller->wheel(),
    ['GET', '/locations'] => $controller->locations(),
    ['GET', '/locations/resolve'] => $controller->resolveLocation(),
    ['POST', '/check-phone'] => $controller->checkPhone(),
    ['POST', '/receipts'] => $controller->receipt(),
    ['POST', '/spin'] => $controller->spin(),
    default => JsonResponse::error('NOT_FOUND', 'Endpoint introuvable.', 404),
};
