<?php

namespace App\Controllers;

use App\Database\Connection;
use App\Helpers\JsonResponse;
use App\Services\PhoneNormalizer;
use App\Services\LocationService;
use App\Services\GiftProbabilityService;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;
use App\Services\ReceiptService;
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
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');header('Pragma: no-cache');
        $locationId=null;
        if ($this->settings->bool('prize_system_configured', false)) {
            try{if(!empty($_GET['site']))$locationId=(int)(new LocationService($this->pdo,$this->settings))->resolveCode((string)$_GET['site'])['id'];elseif(!empty($_GET['location_id']))$locationId=(int)(new LocationService($this->pdo,$this->settings))->resolveId((int)$_GET['location_id'])['id'];}catch(SpinException $e){JsonResponse::error($e->errorCode,$e->getMessage(),$e->httpStatus);}
            try{$probabilities=new GiftProbabilityService($this->pdo,$this->settings);if($locationId){$configuration=$probabilities->effectiveConfiguration($locationId);$ids=$configuration['enabled_gift_ids'];}else{$rules=$probabilities->effectiveRules(null);$analysis=GiftProbabilityService::analyse($rules,(int)$this->settings->get('fixed_max_batch_size',GiftProbabilityService::DEFAULT_MAX_BATCH));$ids=[(int)$analysis['guaranteed']['gift_id']];foreach($analysis['quotas']as$giftId=>$quota)if((int)$quota>0)$ids[]=(int)$giftId;}}catch(\RuntimeException$e){JsonResponse::error('PRIZE_CONFIGURATION_INCOMPLETE',$e->getMessage(),503);}if(!$ids)JsonResponse::error('PRIZE_CONFIGURATION_INCOMPLETE','La configuration des cadeaux est incomplète.',503);$ids=array_values(array_unique(array_map('intval',$ids)));$placeholders=implode(',',array_fill(0,count($ids),'?'));
            $stockFilter=$locationId?' AND EXISTS (SELECT 1 FROM gift_daily_stock s WHERE s.gift_id=gifts.id AND s.location_id=? AND s.stock_date=CURRENT_DATE AND s.remaining_stock>0)':'';$stmt = $this->pdo->prepare("SELECT id,name,image_path,display_order FROM gifts WHERE active=1 AND deleted_at IS NULL AND is_no_prize=0 AND id IN ($placeholders){$stockFilter} ORDER BY display_order,id");
            $stmt->execute($locationId?[...$ids,$locationId]:$ids);
        } else {
            $stmt = $this->pdo->query('SELECT id,name,image_path,display_order FROM gifts WHERE active=1 AND deleted_at IS NULL ORDER BY display_order,id');
        }
        $gifts = array_map(static fn(array $gift): array => [
            'id' => (int) $gift['id'],
            'name' => $gift['name'],
            'image_url' => public_asset_url($gift['image_path']),
            'display_order' => (int) $gift['display_order'],
        ], $stmt->fetchAll());if($locationId!==null&&$gifts===[])JsonResponse::error('INVENTORY_UNAVAILABLE','Aucun cadeau activé n’est disponible dans ce point de vente.',409);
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

    public function locations(): never
    {
        $rows = $this->pdo->query('SELECT id,name,slug FROM locations WHERE active=1 AND deleted_at IS NULL ORDER BY name,id')->fetchAll();
        JsonResponse::success(['locations' => array_map(static fn(array $row): array => [
            'id' => (int) $row['id'], 'name' => $row['name'], 'slug' => $row['slug'],
        ], $rows)]);
    }

    public function resolveLocation(): never
    {
        try {
            $location = (new LocationService($this->pdo, $this->settings))->resolveCode((string) ($_GET['site'] ?? ''));
            JsonResponse::success(['location' => ['id'=>(int)$location['id'],'name'=>$location['name'],'slug'=>$location['slug']]]);
        } catch (SpinException $e) {
            JsonResponse::error($e->errorCode, $e->getMessage(), $e->httpStatus);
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
                $_SERVER['HTTP_USER_AGENT'] ?? null,
                isset($data['location_id']) ? (int) $data['location_id'] : null,
                isset($data['site']) ? (string) $data['site'] : null,
                isset($data['receipt_token']) ? (string) $data['receipt_token'] : null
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

    public function receipt(): never
    {
        if(!str_contains(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'multipart/form-data'))JsonResponse::error('UNSUPPORTED_MEDIA_TYPE','Content-Type multipart/form-data requis.',415);
        try{
            $result=(new ReceiptService($this->pdo,$this->settings,new PhoneNormalizer()))->upload(
                (array)($_FILES['receipt']??[]),(string)($_POST['phone']??''),isset($_POST['location_id'])?(int)$_POST['location_id']:null,isset($_POST['site'])?(string)$_POST['site']:null,isset($_POST['device_uuid'])?(string)$_POST['device_uuid']:null,$_SERVER['REMOTE_ADDR']??null
            );
            JsonResponse::success($result,201);
        }catch(InvalidArgumentException $e){JsonResponse::error('VALIDATION_ERROR',$e->getMessage(),422,['phone'=>$e->getMessage()]);}
        catch(SpinException $e){JsonResponse::error($e->errorCode,$e->getMessage(),$e->httpStatus);}
        catch(Throwable){JsonResponse::error('SERVER_ERROR','Une erreur interne est survenue.',500);}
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
