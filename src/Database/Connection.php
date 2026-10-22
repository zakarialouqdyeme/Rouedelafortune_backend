<?php

namespace App\Database;

use App\Config\Config;
use PDO;
use Throwable;

final class Connection
{
    private static ?PDO $pdo = null;

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            $host = Config::get('database.host');
            $port = Config::get('database.port', '3306');
            $name = Config::get('database.name');
            $charset = Config::get('database.charset', 'utf8mb4');
            self::$pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset={$charset}",
                (string) Config::get('database.user'),
                (string) Config::get('database.password'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            // Keep PHP and MySQL date boundaries aligned for daily stock/reporting.
            try {
                $timezone = (string) self::$pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'timezone' LIMIT 1")->fetchColumn();
                if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
                    date_default_timezone_set($timezone);
                }
            } catch (Throwable) {
                // The settings table may not exist yet during initial installation.
            }
            $offset = (new \DateTimeImmutable())->format('P');
            self::$pdo->exec("SET time_zone = " . self::$pdo->quote($offset));
        }
        return self::$pdo;
    }

    public static function setForTests(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }
}
