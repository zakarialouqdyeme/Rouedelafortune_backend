<?php

namespace App\Services;

use PDO;

final class SettingService
{
    private ?array $cache = null;

    public function __construct(private PDO $pdo) {}

    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach ($this->pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $row) {
                $this->cache[$row['setting_key']] = $row['setting_value'];
            }
        }
        return $this->cache;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
    }

    public function save(array $values): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()');
        foreach ($values as $key => $value) {
            $stmt->execute([$key, (string) $value]);
        }
        $this->cache = null;
    }

    public function clearCache(): void
    {
        $this->cache = null;
    }
}
