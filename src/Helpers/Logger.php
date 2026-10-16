<?php

namespace App\Helpers;

use App\Config\Config;
use Throwable;

final class Logger
{
    public static function error(string $message, ?Throwable $e = null, array $context = []): void
    {
        $line = sprintf('[%s] %s', date('c'), $message);
        if ($e) {
            $line .= sprintf(' | %s at %s:%d', $e->getMessage(), $e->getFile(), $e->getLine());
            if (Config::get('app.env', 'production') !== 'production') {
                $line .= ' | trace: ' . str_replace(["\r", "\n"], [' ', ' <- '], $e->getTraceAsString());
            }
        }
        if ($context) {
            $line .= ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $dir = BASE_PATH . '/storage/logs';
        if (is_dir($dir) && is_writable($dir)) {
            error_log($line . PHP_EOL, 3, $dir . '/app-' . date('Y-m-d') . '.log');
        } else {
            error_log($line);
        }
    }
}
