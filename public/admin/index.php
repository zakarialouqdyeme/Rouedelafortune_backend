<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Auth\Session;
use App\Controllers\AdminController;

Session::start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH), '/');
$position = strpos($path, '/admin');
$route = $position === false ? '/' : substr($path, $position + 6);
$route = '/' . trim($route, '/');
$controller = new AdminController();

match ($route) {
    '/', '' => $controller->dashboard(),
    '/login' => $controller->login(),
    '/logout' => $controller->logout(),
    '/gifts' => $controller->gifts(),
    '/probabilities' => $controller->probabilities(),
    '/probabilities/reset-batch' => $controller->resetFixedBatch(),
    '/gift-form' => $controller->giftForm(),
    '/stock' => $controller->stock(),
    '/locations' => $controller->locations(),
    '/location' => $controller->location(),
    '/locations/export' => $controller->exportLocations(),
    '/participants' => $controller->participants(),
    '/participants/export' => $controller->exportParticipants(),
    '/winners' => $controller->winners(),
    '/winners/export' => $controller->exportWinners(),
    '/receipts/image' => $controller->receiptImage(),
    '/winner' => $controller->winner(),
    '/spins' => $controller->spins(),
    '/devices' => $controller->devices(),
    '/statistics' => $controller->statistics(),
    '/admins' => $controller->admins(),
    '/settings' => $controller->settings(),
    '/settings/reset' => $controller->campaignReset(),
    default => (static function (): void { http_response_code(404); echo 'Page introuvable.'; })(),
};
