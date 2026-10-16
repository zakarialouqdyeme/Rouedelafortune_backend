<?php

namespace App\Middleware;

use App\Config\Config;

final class CorsMiddleware
{
    public static function handle(): void
    {
        header('Vary: Origin');

        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $allowedOrigins = Config::get('cors.allowed_origins', []);
        if (is_string($allowedOrigins)) {
            $allowedOrigins = array_map('trim', explode(',', $allowedOrigins));
        }
        $allowedOrigins = array_values(array_filter(
            is_array($allowedOrigins) ? $allowedOrigins : [],
            static fn(mixed $value): bool => is_string($value) && $value !== ''
        ));

        if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
            self::reject();
        }

        if ($origin !== '') {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept');
            header('Access-Control-Max-Age: 86400');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            header('Allow: GET, POST, OPTIONS');
            http_response_code(204);
            exit;
        }
    }

    private static function reject(): never
    {
        http_response_code(403);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'OPTIONS') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => [
                    'code' => 'CORS_ORIGIN_DENIED',
                    'message' => 'Origine non autorisée.',
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
}
