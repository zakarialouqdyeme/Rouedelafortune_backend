<?php

namespace App\Services;

use App\Config\Config;
use PDO;

final class LocationService
{
    public function __construct(private PDO $pdo, private SettingService $settings) {}

    public function resolveCode(string $code, bool $lock = false): array
    {
        $code = trim($code);
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $code)) {
            throw new SpinException('INVALID_LOCATION_LINK', 'Lien de point de vente invalide.', 422);
        }
        $sql = 'SELECT id,name,slug,web_link_code,active,distribution_mode_override FROM locations WHERE web_link_code=? AND deleted_at IS NULL LIMIT 1';
        if ($lock) $sql .= ' FOR UPDATE';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$code]);
        $location = $stmt->fetch();
        if (!$location) throw new SpinException('LOCATION_NOT_FOUND', 'Point de vente introuvable.', 404);
        if (!(bool) $location['active']) throw new SpinException('LOCATION_INACTIVE', 'Ce point de vente est inactif.', 403);
        return $location;
    }

    public function resolveId(int $id, bool $lock = false): array
    {
        if ($id < 1) throw new SpinException('INVALID_LOCATION', 'Point de vente invalide.', 422);
        $sql = 'SELECT id,name,slug,web_link_code,active,distribution_mode_override FROM locations WHERE id=? AND deleted_at IS NULL LIMIT 1';
        if ($lock) $sql .= ' FOR UPDATE';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $location = $stmt->fetch();
        if (!$location) throw new SpinException('LOCATION_NOT_FOUND', 'Point de vente introuvable.', 404);
        if (!(bool) $location['active']) throw new SpinException('LOCATION_INACTIVE', 'Ce point de vente est inactif.', 403);
        return $location;
    }

    public function createCode(): string
    {
        do {
            $code = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
            $stmt = $this->pdo->prepare('SELECT 1 FROM locations WHERE web_link_code=?');
            $stmt->execute([$code]);
        } while ($stmt->fetchColumn());
        return $code;
    }

    public function publicUrl(string $code): string
    {
        $base = (string) $this->settings->get('web_frontend_base_url', '');
        return $base === '' ? '' : $base . '?site=' . rawurlencode($code);
    }

    public static function normalizeFrontendUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('Saisissez une URL HTTP/HTTPS absolue valide.');
        }
        $parts = parse_url($value);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new \InvalidArgumentException('Seules les URL HTTP et HTTPS sont autorisées.');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('L’URL ne doit contenir ni identifiants, ni paramètres, ni fragment.');
        }
        $host = strtolower((string) $parts['host']);
        $localName = $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
        $localIp = filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $local = $localName || $localIp;
        if ($scheme !== 'https' && Config::get('app.env', 'production') === 'production' && !$local) {
            throw new \InvalidArgumentException('HTTPS est obligatoire en production.');
        }
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = trim(preg_replace('#/+#', '/', (string) ($parts['path'] ?? '/')) ?: '/', '/');
        $path = $path === '' ? '/' : '/' . $path . '/';
        return $scheme . '://' . $host . $port . $path;
    }

    public static function slugify(string $name): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name;
        $value = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value));
        return trim($value, '-') ?: 'point-de-vente';
    }
}
