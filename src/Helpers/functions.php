<?php

use App\Config\Config;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string) Config::get('app.url', ''), '/') . '/' . ltrim($path, '/');
}

function public_asset_url(?string $relativePath): ?string
{
    $relativePath = str_replace('\\', '/', trim((string) $relativePath));
    $relativePath = ltrim($relativePath, '/');
    if (str_starts_with($relativePath, 'public/')) {
        $relativePath = substr($relativePath, 7);
    }
    if ($relativePath === '' || str_contains($relativePath, '..') || !preg_match('#^[A-Za-z0-9/_\-.]+$#', $relativePath)) {
        return null;
    }
    $absolutePath = BASE_PATH . '/public/' . $relativePath;
    if (!is_file($absolutePath)) {
        return null;
    }
    return url('/' . $relativePath);
}

function redirect(string $path): never
{
    header('Location: ' . url($path), true, 302);
    exit;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $result = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $result;
}
