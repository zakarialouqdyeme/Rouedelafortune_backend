<?php

namespace App\Services;

use App\Helpers\Logger;
use PDO;
use PDOException;
use Throwable;

final class SpinService
{
    public function __construct(private PDO $pdo, private SettingService $settings, private PhoneNormalizer $phones) {}

    public function checkPhone(string $phone): array
    {
        $normalized = $this->phones->normalize($phone);
        $stmt = $this->pdo->prepare("SELECT 1 FROM participations WHERE phone_normalized=? AND status IN ('reserved','completed') LIMIT 1");
        $stmt->execute([$normalized]);
        return ['eligible' => !$stmt->fetchColumn(), 'normalized_phone' => $normalized];
    }

    public function spin(string $fullName, string $phoneOriginal, ?string $deviceUuid, ?string $ip, ?string $userAgent, ?int $locationId = null, ?string $site = null, ?string $receiptToken = null): array
    {
        if (!$this->settings->bool('campaign_active', true)) throw new SpinException('CAMPAIGN_INACTIVE', 'La campagne est actuellement inactive.', 403);
        $phone = $this->phones->normalize($phoneOriginal);
        if (trim((string)$receiptToken)==='') throw new SpinException('RECEIPT_REQUIRED','Un ticket de caisse téléversé est requis.',422);
        $this->pdo->beginTransaction();
        try {
            CampaignLockService::acquire($this->pdo);
            $location = $this->resolveLocation($locationId, $site);
            if(!$location)throw new SpinException('LOCATION_REQUIRED','Sélectionnez un point de vente.',422);
            $this->ensurePhoneEligible($phone);
            $receipts=new ReceiptService($this->pdo,$this->settings,$this->phones);
            $receipt=$receipts->lockForClaim((string)$receiptToken,$phone,(int)$location['id'],$deviceUuid);
            try {
                $selection = $this->settings->bool('prize_system_configured', false)
                    ? $this->selectCampaignAwards($location, date('Y-m-d')) : $this->selectLegacyGift(date('Y-m-d'));
            } catch (SpinException $e) {
                // A newly generated fixed batch must survive an unavailable allocated
                // gift so that the same position remains blocked until replenishment.
                // No participant, eligibility, spin, award, or stock mutation exists yet.
                if ($e->errorCode === 'INVENTORY_UNAVAILABLE' && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
                throw $e;
            }
            $deviceId = $this->resolveDevice($deviceUuid);
            $participantId = $this->upsertParticipant($fullName, $phoneOriginal, $phone);
            $participationId = $this->reserveParticipation($participantId, $phone, $deviceId, $location ? (int) $location['id'] : null);
            $receipts->claim((int)$receipt['id'],$participationId);

            $award = $this->singleWinningAward($selection);

            $agent = function_exists('mb_substr') ? mb_substr((string) $userAgent, 0, 500) : substr((string) $userAgent, 0, 500);
            $spin = $this->pdo->prepare('INSERT INTO spins (participant_id,participation_id,device_id,location_id,gift_id,result,distribution_mode,ip_address,user_agent,created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())');
            $spin->execute([$participantId, $participationId, $deviceId, $location['id'] ?? null, $selection['wheel_gift']['id'], $selection['result'], $selection['mode'], $ip, $agent]);
            $spinId = (int) $this->pdo->lastInsertId();

            if ($award !== null) {
                $deduct = $this->pdo->prepare('UPDATE gift_daily_stock SET remaining_stock=remaining_stock-?,updated_at=NOW() WHERE id=? AND remaining_stock>=?');
                $deduct->execute([1, $award['stock_id'], 1]);
                if ($deduct->rowCount() !== 1) throw new SpinException('INVENTORY_UNAVAILABLE', 'Le stock requis n’est plus disponible.', 409);
                $this->pdo->prepare("INSERT INTO spin_awards (spin_id,gift_id,quantity,collection_status,created_at,updated_at) VALUES (?,?,1,'pending',NOW(),NOW())")
                    ->execute([$spinId, $award['id']]);
            }

            $winnerData = null;
            if ($selection['result'] === 'winner') {
                $reference = $this->createWinner($spinId, $participantId, (int) $selection['wheel_gift']['id'], $location ? (int) $location['id'] : null);
                $winnerData = ['reference_code' => $reference];
            }
            if (!empty($selection['fixed_position_id'])) {
                $consume = $this->pdo->prepare('UPDATE fixed_batch_positions SET spin_id=?,consumed_at=NOW() WHERE id=? AND consumed_at IS NULL');
                $consume->execute([$spinId, $selection['fixed_position_id']]);
                if ($consume->rowCount() !== 1) throw new SpinException('SERVER_ERROR', 'Position de lot déjà utilisée.', 500);
                $this->pdo->prepare("UPDATE fixed_batches b SET status=IF((SELECT COUNT(*) FROM fixed_batch_positions p WHERE p.batch_id=b.id AND p.consumed_at IS NULL)=0,'completed','active'),completed_at=IF((SELECT COUNT(*) FROM fixed_batch_positions p WHERE p.batch_id=b.id AND p.consumed_at IS NULL)=0,NOW(),NULL),updated_at=NOW() WHERE b.id=?")
                    ->execute([$selection['fixed_batch_id']]);
            }
            $complete = $this->pdo->prepare("UPDATE participations SET status='completed',completed_at=NOW(),updated_at=NOW() WHERE id=? AND status='reserved'");
            $complete->execute([$participationId]);
            if ($complete->rowCount() !== 1) throw new SpinException('SERVER_ERROR', 'Impossible de finaliser la participation.', 500);
            $this->pdo->commit();
            return [
                'spin_id' => $spinId,
                'location_id' => $location ? (int) $location['id'] : null,
                'result' => $selection['result'],
                'distribution_mode' => $selection['mode'],
                'gift' => $this->giftPayload($selection['wheel_gift']),
                'awards' => array_map(fn(array $award): array => $this->giftPayload($award) + ['quantity' => (int) $award['quantity']], $selection['awards']),
                'winner' => $winnerData,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if (!$e instanceof SpinException) Logger::error('Spin transaction failed', $e, ['phone_hash' => hash('sha256', $phone)]);
            throw $e;
        }
    }

    private function resolveLocation(?int $locationId, ?string $site): ?array
    {
        $service = new LocationService($this->pdo, $this->settings);
        if (trim((string) $site) !== '') {
            $location = $service->resolveCode((string) $site, true);
            if ($locationId !== null && $locationId > 0 && $locationId !== (int) $location['id']) throw new SpinException('LOCATION_MISMATCH', 'Le lien ne correspond pas au point de vente envoyé.', 409);
            return $location;
        }
        if ($locationId !== null && $locationId > 0) return $service->resolveId($locationId, true);
        if ($this->settings->bool('prize_system_configured', false)) throw new SpinException('LOCATION_REQUIRED', 'Sélectionnez un point de vente.', 422);
        return null;
    }

    private function upsertParticipant(string $fullName, string $phoneOriginal, string $phone): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO participants (full_name,phone_original,phone_normalized,created_at,updated_at) VALUES (?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),full_name=VALUES(full_name),phone_original=VALUES(phone_original),updated_at=NOW()');
        $stmt->execute([$fullName, $phoneOriginal, $phone]);
        return (int) $this->pdo->lastInsertId();
    }

    private function reserveParticipation(int $participantId, string $phone, ?int $deviceId, ?int $locationId): int
    {
        try {
            $stmt = $this->pdo->prepare("INSERT INTO participations (participant_id,phone_normalized,status,device_id,location_id,reserved_at,created_at,updated_at) VALUES (?,?,'reserved',?,?,NOW(),NOW(),NOW())");
            $stmt->execute([$participantId, $phone, $deviceId, $locationId]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') throw new SpinException('PHONE_ALREADY_PLAYED', 'Ce numéro a déjà participé.', 409);
            throw $e;
        }
    }

    private function ensurePhoneEligible(string $phone): void
    {
        $stmt=$this->pdo->prepare("SELECT id FROM participations WHERE phone_normalized=? AND status IN ('reserved','completed') LIMIT 1 FOR UPDATE");$stmt->execute([$phone]);
        if($stmt->fetchColumn())throw new SpinException('PHONE_ALREADY_PLAYED','Ce numéro a déjà participé.',409);
    }

    private function selectCampaignAwards(?array $location, string $date): array
    {
        if (!$location) throw new SpinException('LOCATION_REQUIRED', 'Sélectionnez un point de vente.', 422);
        $probabilities = new GiftProbabilityService($this->pdo, $this->settings);
        try { $configuration=$probabilities->effectiveConfiguration((int)$location['id']);$analysis=$configuration['analysis']; }
        catch (\RuntimeException $e) { throw new SpinException('PRIZE_CONFIGURATION_INCOMPLETE', $e->getMessage(), 503); }
        $default = $analysis['guaranteed'];
        $mode = in_array($location['distribution_mode_override'], [PrizeDistributionService::RANDOM, PrizeDistributionService::FIXED], true)
            ? $location['distribution_mode_override'] : (string) $this->settings->get('campaign_prize_mode', PrizeDistributionService::RANDOM);
        if (!in_array($mode, [PrizeDistributionService::RANDOM, PrizeDistributionService::FIXED], true)) $mode = PrizeDistributionService::RANDOM;
        $selectedGiftId = GiftProbabilityService::draw($analysis); $fixed = [];
        if ($mode === PrizeDistributionService::FIXED) {
            $fixed = $this->nextFixedPosition((int) $location['id'], $analysis,$configuration['fingerprint'],$date); $selectedGiftId = $fixed['gift_id'] !== null ? (int) $fixed['gift_id'] : null;
            if (!empty($fixed['base_gift_id']) && (int)$fixed['base_gift_id'] !== (int)$default['gift_id']) $default=$this->physicalGift((int)$fixed['base_gift_id']);
        }
        if($selectedGiftId!==null&&!in_array($selectedGiftId,$configuration['enabled_gift_ids'],true)){
            if($mode===PrizeDistributionService::FIXED)throw new SpinException('FIXED_BATCH_RESET_REQUIRED','Les cadeaux de ce point de vente ont été modifiés. Un administrateur doit réinitialiser le lot de tirage avant de reprendre les participations.',409);
            throw new SpinException('PRIZE_CONFIGURATION_INCOMPLETE','Le cadeau sélectionné n’est pas autorisé pour ce point de vente.',503);
        }
        $defaultStock = $mode === PrizeDistributionService::FIXED
            ? ['id'=>(int)$fixed['stock_id'],'remaining_stock'=>(int)$fixed['remaining_stock']]
            : $this->stockFor((int) $location['id'], (int) $default['gift_id'], $date);
        if (!$defaultStock || (int) $defaultStock['remaining_stock'] < 1) throw new SpinException('INVENTORY_UNAVAILABLE', 'Le cadeau par défaut est épuisé dans ce point de vente.', 409);

        $selected = $default;
        $selectedStock = $defaultStock;
        if ($selectedGiftId !== null && $selectedGiftId !== (int) $default['gift_id']) {
            $special = null; foreach ($analysis['bonuses'] as $candidate) if ((int) $candidate['gift_id'] === $selectedGiftId) { $special=$candidate; break; }
            if (!$special && $mode===PrizeDistributionService::FIXED) $special=$this->physicalGift($selectedGiftId);
            if (!$special) throw new SpinException('PRIZE_CONFIGURATION_INCOMPLETE', 'Le cadeau spécial n’est plus configuré.', 503);
            $specialStock = $mode === PrizeDistributionService::FIXED
                ? ['id'=>(int)$fixed['stock_id'],'remaining_stock'=>(int)$fixed['remaining_stock']]
                : $this->stockFor((int) $location['id'], (int) $special['gift_id'], $date);
            if (!$specialStock || (int) $specialStock['remaining_stock'] < 1) {
                if ($mode === PrizeDistributionService::FIXED) throw new SpinException('INVENTORY_UNAVAILABLE', 'Le cadeau spécial requis par le lot garanti est épuisé.', 409);
            } else {
                $selected = $special;
                $selectedStock = $specialStock;
            }
        }
        $award = $selected + ['quantity' => 1, 'stock_id' => $selectedStock['id']];
        return ['result'=>'winner','mode'=>$mode,'wheel_gift'=>$selected,'awards'=>[$award],'fixed_position_id'=>$fixed['position_id']??null,'fixed_batch_id'=>$fixed['batch_id']??null];
    }

    private function stockFor(int $locationId, int $giftId, string $date): array|false
    {
        $stmt = $this->pdo->prepare('SELECT id,remaining_stock FROM gift_daily_stock WHERE location_id=? AND gift_id=? AND stock_date=? FOR UPDATE');
        $stmt->execute([$locationId, $giftId, $date]); return $stmt->fetch();
    }

    private function physicalGift(int $giftId): array
    {
        $stmt=$this->pdo->prepare('SELECT id,id gift_id,name,image_path FROM gifts WHERE id=? AND active=1 AND is_no_prize=0 AND deleted_at IS NULL');$stmt->execute([$giftId]);$gift=$stmt->fetch();if(!$gift)throw new SpinException('PRIZE_CONFIGURATION_INCOMPLETE','Un cadeau figé dans le lot n’existe plus.',503);return$gift;
    }

    private function nextFixedPosition(int $locationId,array $analysis,string$currentFingerprint,string$date): array
    {
        $batches=$this->pdo->prepare("SELECT id,batch_number,batch_length,configuration_snapshot FROM fixed_batches WHERE location_id=? AND status='active' ORDER BY batch_number,id FOR UPDATE");
        $batches->execute([$locationId]);$active=$batches->fetchAll();
        if(count($active)>1)throw new SpinException('FIXED_BATCH_STATE_CONFLICT','Plusieurs lots actifs existent pour ce point de vente. Aucun résultat ne sera attribué avant vérification.',503);
        if($active){
            $batch=$active[0];$this->assertFixedBatchIntegrity($batch);
            $snapshot=json_decode((string)$batch['configuration_snapshot'],true);$batchFingerprint=is_array($snapshot)?GiftProbabilityService::snapshotFingerprint($snapshot):null;
            if($batchFingerprint===null||!hash_equals($currentFingerprint,$batchFingerprint))throw new SpinException('FIXED_BATCH_RESET_REQUIRED','Les cadeaux de ce point de vente ont été modifiés. Un administrateur doit réinitialiser le lot de tirage avant de reprendre les participations.',409);
            $row=$this->availableFixedPosition($batch,$locationId,$date);if($row)return$row;
            $this->pdo->prepare("UPDATE fixed_batches SET status='completed',completed_at=COALESCE(completed_at,NOW()),updated_at=NOW() WHERE id=? AND status='active'")->execute([$batch['id']]);
        }
        $this->assertNewBatchStockCapacity($locationId,$date,$analysis);
        try { $sequence=GiftProbabilityService::fixedSequence($analysis); }
        catch (\RuntimeException $e) { throw new SpinException('FIXED_BATCH_TOO_LARGE',$e->getMessage(),422); }
        $number = $this->pdo->prepare('SELECT COALESCE(MAX(batch_number),0)+1 FROM fixed_batches WHERE location_id=?'); $number->execute([$locationId]);
        $defaultGiftId=(int)$analysis['guaranteed']['gift_id'];$giftQuotas=[$defaultGiftId=>(int)$analysis['base_units']];foreach($analysis['quotas']as$giftId=>$quota)$giftQuotas[(int)$giftId]=(int)$quota;ksort($giftQuotas);
        $fingerprint=GiftProbabilityService::configurationFingerprint($defaultGiftId,$giftQuotas);
        $snapshot=json_encode(['scale'=>$analysis['scale'],'guaranteed_gift_id'=>$defaultGiftId,'quotas'=>$analysis['quotas'],'gift_quotas'=>$giftQuotas,'configuration_fingerprint'=>$fingerprint],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $this->pdo->prepare("INSERT INTO fixed_batches (location_id,batch_number,configuration_version,batch_length,configuration_snapshot,status,created_at,updated_at) VALUES (?,?,?,?,?,'active',NOW(),NOW())")->execute([$locationId,(int)$number->fetchColumn(),(int)$this->settings->get('gift_probability_config_version',0),count($sequence),$snapshot]);
        $batchId=(int)$this->pdo->lastInsertId(); $insert=$this->pdo->prepare('INSERT INTO fixed_batch_positions (batch_id,position_number,outcome,gift_id,created_at) VALUES (?,?,?,?,NOW())');
        foreach($sequence as $index=>$giftId)$insert->execute([$batchId,$index+1,$giftId===null?'base':'bonus',$giftId===null?$defaultGiftId:$giftId]);
        $batch=['id'=>$batchId,'configuration_snapshot'=>$snapshot];
        return$this->availableFixedPosition($batch,$locationId,$date)?:throw new SpinException('SERVER_ERROR','Impossible de créer le lot garanti.',500);
    }

    private function availableFixedPosition(array $batch,int $locationId,string $date): array|false
    {
        $stmt=$this->pdo->prepare('SELECT id position_id,position_number,gift_id FROM fixed_batch_positions WHERE batch_id=? AND consumed_at IS NULL ORDER BY position_number FOR UPDATE');$stmt->execute([$batch['id']]);$positions=$stmt->fetchAll();
        $snapshot=json_decode((string)$batch['configuration_snapshot'],true);$baseGiftId=(int)($snapshot['guaranteed_gift_id']??0);$stocks=[];
        foreach($positions as$position){$giftId=$position['gift_id']===null?$baseGiftId:(int)$position['gift_id'];if(!array_key_exists($giftId,$stocks))$stocks[$giftId]=$this->stockFor($locationId,$giftId,$date);$stock=$stocks[$giftId];if($stock&&(int)$stock['remaining_stock']>0)return$position+['gift_id'=>$giftId,'batch_id'=>(int)$batch['id'],'base_gift_id'=>$baseGiftId,'stock_id'=>(int)$stock['id'],'remaining_stock'=>(int)$stock['remaining_stock']];}
        if($positions)throw new SpinException('INVENTORY_UNAVAILABLE','Aucun cadeau restant dans le lot garanti n’est actuellement disponible.',409);
        return false;
    }

    private function assertNewBatchStockCapacity(int $locationId,string $date,array $analysis): void
    {
        $required=[(int)$analysis['guaranteed']['gift_id']=>(int)$analysis['base_units']];foreach($analysis['quotas']as$giftId=>$quota)if((int)$quota>0)$required[(int)$giftId]=(int)$quota;ksort($required);
        $stmt=$this->pdo->prepare('SELECT s.remaining_stock,g.name FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.location_id=? AND s.stock_date=? WHERE g.id=? FOR UPDATE');
        foreach($required as$giftId=>$quantity){$stmt->execute([$locationId,$date,$giftId]);$stock=$stmt->fetch();if(!$stock||(int)($stock['remaining_stock']??0)<$quantity)throw new SpinException('INVENTORY_UNAVAILABLE','Le stock de '.($stock['name']??'ce cadeau').' ne permet pas de démarrer un nouveau lot garanti.',409);}
    }

    private function assertFixedBatchIntegrity(array $batch): void
    {
        $stmt=$this->pdo->prepare('SELECT position_number,gift_id,outcome,spin_id,consumed_at FROM fixed_batch_positions WHERE batch_id=? ORDER BY position_number FOR UPDATE');$stmt->execute([$batch['id']]);$positions=$stmt->fetchAll();
        $length=(int)$batch['batch_length'];
        if($length<1||count($positions)!==$length)throw new SpinException('FIXED_BATCH_STATE_CONFLICT','Le lot actif est incomplet. Aucun résultat ne sera attribué avant vérification.',503);
        foreach($positions as$index=>$position){
            if((int)$position['position_number']!==$index+1||(($position['spin_id']===null)!==($position['consumed_at']===null)))throw new SpinException('FIXED_BATCH_STATE_CONFLICT','Le lot actif contient une position incohérente. Aucun résultat ne sera attribué avant vérification.',503);
        }
        $snapshot=json_decode((string)$batch['configuration_snapshot'],true);
        if(!is_array($snapshot)||empty($snapshot['guaranteed_gift_id']))throw new SpinException('FIXED_BATCH_STATE_CONFLICT','L’instantané du lot actif est invalide. Aucun résultat ne sera attribué avant vérification.',503);
        // Current snapshots record every gift quota explicitly. Snapshots from the
        // immediately preceding implementation can be reconstructed from scale +
        // special quotas. Only the oldest legacy snapshots lack enough metadata.
        $snapshotQuotas=null;
        if(isset($snapshot['gift_quotas'])&&is_array($snapshot['gift_quotas']))$snapshotQuotas=$snapshot['gift_quotas'];
        elseif(isset($snapshot['scale'],$snapshot['quotas'])&&is_array($snapshot['quotas'])){$snapshotQuotas=[(int)$snapshot['guaranteed_gift_id']=>(int)$snapshot['scale']-array_sum(array_map('intval',$snapshot['quotas']))]+$snapshot['quotas'];}
        if($snapshotQuotas!==null){
            $actual=[];$baseId=(int)$snapshot['guaranteed_gift_id'];foreach($positions as$position){$giftId=$position['gift_id']===null?$baseId:(int)$position['gift_id'];$actual[$giftId]=($actual[$giftId]??0)+1;}ksort($actual);
            $expected=[];foreach($snapshotQuotas as$giftId=>$quota)if((int)$quota>0)$expected[(int)$giftId]=(int)$quota;ksort($expected);
            if($actual!==$expected||array_sum($expected)!==$length)throw new SpinException('FIXED_BATCH_STATE_CONFLICT','Les quotas persistés du lot actif sont incohérents. Aucun résultat ne sera attribué avant vérification.',503);
        }
    }

    private function selectLegacyGift(string $date): array
    {
        $stmt=$this->pdo->prepare("SELECT g.id,g.name,g.image_path,g.probability_weight,g.is_no_prize,s.id stock_id,s.remaining_stock FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.stock_date=? AND s.location_id IS NULL WHERE g.active=1 AND g.deleted_at IS NULL AND (g.is_no_prize=1 OR COALESCE(s.remaining_stock,0)>0) ORDER BY g.id FOR UPDATE");
        $stmt->execute([$date]); $gifts=$stmt->fetchAll(); if(!$gifts) throw new SpinException('NO_AVAILABLE_GIFTS','Aucun résultat n’est disponible pour le moment.',409);
        $total=array_sum(array_map(static fn(array $g):int=>max(0,(int)$g['probability_weight']),$gifts)); if($total<1) throw new SpinException('NO_AVAILABLE_GIFTS','Aucun résultat pondéré n’est disponible.',409);
        $pick=random_int(1,$total); $gift=null; foreach($gifts as $candidate){$pick-=max(0,(int)$candidate['probability_weight']);if($pick<=0){$gift=$candidate;break;}}
        if(!$gift) throw new SpinException('SERVER_ERROR','Sélection impossible.',500); $winner=!(bool)$gift['is_no_prize'];
        return ['result'=>$winner?'winner':'no_prize','mode'=>'legacy_weighted','wheel_gift'=>$gift,'awards'=>$winner?[$gift+['quantity'=>1]]:[]];
    }

    private function singleWinningAward(array $selection): ?array
    {
        $awards = array_values((array) ($selection['awards'] ?? []));
        if (($selection['result'] ?? null) !== 'winner') {
            if ($awards !== []) throw new SpinException('SERVER_ERROR', 'Un résultat non gagnant ne peut pas contenir de cadeau.', 500);
            return null;
        }
        if (count($awards) !== 1 || (int) ($awards[0]['quantity'] ?? 0) !== 1) {
            throw new SpinException('SERVER_ERROR', 'Une participation gagnante doit attribuer exactement un cadeau.', 500);
        }
        if ((int) ($selection['wheel_gift']['id'] ?? 0) !== (int) ($awards[0]['id'] ?? 0) || empty($awards[0]['stock_id'])) {
            throw new SpinException('SERVER_ERROR', 'Le cadeau attribué ne correspond pas au résultat de la roue.', 500);
        }
        return $awards[0];
    }

    private function resolveDevice(?string $uuid): ?int
    {
        $uuid=trim((string)$uuid);$enforced=$this->settings->bool('device_validation_enabled',false);
        if($uuid===''){if($enforced)throw new SpinException('INVALID_DEVICE','Appareil non autorisé.',403);return null;}
        if(!preg_match('/^[A-Za-z0-9._:-]{8,191}$/',$uuid))throw new SpinException('INVALID_DEVICE','Identifiant d’appareil invalide.',403);
        $find=$this->pdo->prepare('SELECT id,active FROM devices WHERE device_uuid=? FOR UPDATE');$find->execute([$uuid]);$device=$find->fetch();
        if(!$device){if($enforced)throw new SpinException('INVALID_DEVICE','Appareil non autorisé.',403);$this->pdo->prepare('INSERT INTO devices (device_uuid,active,last_seen_at,created_at,updated_at) VALUES (?,1,NOW(),NOW(),NOW())')->execute([$uuid]);return(int)$this->pdo->lastInsertId();}
        if(!(bool)$device['active'])throw new SpinException('INVALID_DEVICE','Appareil désactivé.',403);$this->pdo->prepare('UPDATE devices SET last_seen_at=NOW(),updated_at=NOW() WHERE id=?')->execute([$device['id']]);return(int)$device['id'];
    }

    private function createWinner(int $spinId,int $participantId,int $giftId,?int $locationId): string
    {
        $stmt=$this->pdo->prepare("INSERT INTO winners (spin_id,participant_id,gift_id,location_id,reference_code,status,won_at,created_at,updated_at) VALUES (?,?,?,?,?,'won',NOW(),NOW(),NOW())");
        for($attempt=0;$attempt<5;$attempt++){$reference='WIN-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));try{$stmt->execute([$spinId,$participantId,$giftId,$locationId,$reference]);return$reference;}catch(PDOException $e){if($e->getCode()!=='23000')throw$e;}}
        throw new SpinException('SERVER_ERROR','Impossible de générer une référence unique.',500);
    }

    private function giftPayload(array $gift): array
    {
        return ['gift_id'=>(int)$gift['id'],'id'=>(int)$gift['id'],'name'=>$gift['name'],'image_url'=>public_asset_url($gift['image_path']??null)];
    }
}
