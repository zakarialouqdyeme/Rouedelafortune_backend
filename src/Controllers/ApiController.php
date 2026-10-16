<?php

namespace App\Controllers;

use App\Database\Connection;
use App\Helpers\JsonResponse;
use App\Services\PhoneNormalizer;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;
use App\Validation\Validator;
use InvalidArgumentException;
use Throwable;

final class ApiController
{
    private \PDO $pdo;
    private SettingService $settings;

    public function __construct()
    {
        $this->pdo = Connection::get();
        $this->settings = new SettingService($this->pdo);
    }

    public function wheel(): never
    {
        $stmt = $this->pdo->query('SELECT id, name, image_path, display_order FROM gifts WHERE active = 1 ORDER BY display_order, id');
        $gifts = array_map(static fn(array $gift): array => [
            'id' => (int) $gift['id'],
            'name' => $gift['name'],
            'image_url' => public_asset_url($gift['image_path']),
            'display_order' => (int) $gift['display_order'],
        ], $stmt->fetchAll());
        JsonResponse::success(['campaign_name' => $this->settings->get('campaign_name', 'Roue de la Fortune'), 'gifts' => $gifts]);
    }

    public function checkPhone(): never
    {
        $data = $this->input();
        try {
            $result = $this->service()->checkPhone((string) ($data['phone'] ?? ''));
            $response = ['eligible' => $result['eligible']];
            if (!$result['eligible']) {
                $response['reason'] = 'PHONE_ALREADY_PLAYED';
            }
            JsonResponse::success($response);
        } catch (InvalidArgumentException $e) {
            JsonResponse::error('VALIDATION_ERROR', $e->getMessage(), 422, ['phone' => $e->getMessage()]);
        }
    }

    public function spin(): never
    {
        $data = $this->input();
        $name = Validator::name($data['full_name'] ?? null);
        if (!$name) {
            JsonResponse::error('VALIDATION_ERROR', 'Le nom complet doit contenir entre 2 et 120 caractères.', 422, ['full_name' => 'Nom invalide.']);
        }
        try {
            $result = $this->service()->spin(
                $name,
                (string) ($data['phone'] ?? ''),
                isset($data['device_uuid']) ? (string) $data['device_uuid'] : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null
            );
            JsonResponse::success($result, 201);
        } catch (InvalidArgumentException $e) {
            JsonResponse::error('VALIDATION_ERROR', $e->getMessage(), 422, ['phone' => $e->getMessage()]);
        } catch (SpinException $e) {
            JsonResponse::error($e->errorCode, $e->getMessage(), $e->httpStatus);
        } catch (Throwable) {
            JsonResponse::error('SERVER_ERROR', 'Une erreur interne est survenue.', 500);
        }
    }

    private function service(): SpinService
    {
        return new SpinService($this->pdo, $this->settings, new PhoneNormalizer());
    }

    private function input(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (!str_contains(strtolower($contentType), 'application/json')) {
            JsonResponse::error('UNSUPPORTED_MEDIA_TYPE', 'Content-Type application/json requis.', 415);
        }
        try {
            $data = json_decode(file_get_contents('php://input') ?: '', true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            JsonResponse::error('INVALID_JSON', 'Corps JSON invalide.', 400);
        }
        if (!is_array($data)) {
            JsonResponse::error('INVALID_JSON', 'Un objet JSON est requis.', 400);
        }
        return $data;
    }
}
