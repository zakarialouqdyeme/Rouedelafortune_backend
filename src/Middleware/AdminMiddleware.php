<?php

namespace App\Middleware;

use App\Auth\Session;

final class AdminMiddleware
{
    public static function requireLogin(): void
    {
        if (!Session::check()) {
            redirect('/admin/login');
        }
    }

    public static function requireSuperAdmin(): void
    {
        self::requireLogin();
        if (!Session::isSuperAdmin()) {
            http_response_code(403);
            exit('Accès interdit.');
        }
    }

    public static function requireManager(): void
    {
        self::requireLogin();
        if (!Session::hasRole(['super_admin', 'admin'])) {
            http_response_code(403);
            exit('Accès interdit.');
        }
    }
}
