<?php

namespace App\Helpers;

final class JsonResponse
{
    public static function success(array $data, int $status = 200): never
    {
        self::send(['success' => true, 'data' => $data], $status);
    }

    public static function error(string $code, string $message, int $status = 400, array $details = []): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details) {
            $error['details'] = $details;
        }
        self::send(['success' => false, 'error' => $error], $status);
    }

    private static function send(array $payload, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
