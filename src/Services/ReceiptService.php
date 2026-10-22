<?php

namespace App\Services;

use App\Config\Config;
use PDO;
use Throwable;

final class ReceiptService
{
    public function __construct(private PDO $pdo,private SettingService $settings,private PhoneNormalizer $phones,private ?ReceiptStorage $storage=null){$this->storage??=new ReceiptStorage();}

    public function upload(array $file,string $phoneOriginal,?int $locationId,?string $site,?string $deviceUuid,?string $ip): array
    {
        $phone=$this->phones->normalize($phoneOriginal);$device=$this->validateDevice($deviceUuid);$stored=null;$expiredPaths=[];
        $this->pdo->beginTransaction();
        try{
            CampaignLockService::acquire($this->pdo);$location=$this->resolveLocation($locationId,$site);
            $expired=$this->pdo->query("SELECT id,private_path FROM receipts WHERE status='pending' AND expires_at<=NOW() ORDER BY id LIMIT 100 FOR UPDATE")->fetchAll();
            if($expired){$ids=array_column($expired,'id');$this->pdo->exec("UPDATE receipts SET status='expired' WHERE id IN (".implode(',',array_map('intval',$ids)).")");$expiredPaths=array_column($expired,'private_path');}
            $ipHash=$ip?hash('sha256',$ip):null;
            $phoneRate=$this->pdo->prepare('SELECT COUNT(*) FROM receipts WHERE phone_normalized=? AND uploaded_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)');$phoneRate->execute([$phone]);
            if((int)$phoneRate->fetchColumn()>=5)throw new SpinException('RECEIPT_RATE_LIMITED','Trop de tickets ont été envoyés pour ce numéro. Réessayez plus tard.',429);
            if($ipHash!==null){$ipRate=$this->pdo->prepare('SELECT COUNT(*) FROM receipts WHERE request_ip_hash=? AND uploaded_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)');$ipRate->execute([$ipHash]);if((int)$ipRate->fetchColumn()>=20)throw new SpinException('RECEIPT_RATE_LIMITED','Trop de tickets ont été envoyés. Réessayez plus tard.',429);}
            $stored=$this->storage->store($file);$token=$this->token();$publicId=bin2hex(random_bytes(16));$ttl=max(60,min(3600,(int)Config::get('app.receipt_token_ttl_seconds',900)));$expires=(new \DateTimeImmutable("+{$ttl} seconds"));
            $this->pdo->prepare("INSERT INTO receipts(public_id,token_hash,private_path,mime_type,file_size,phone_normalized,location_id,device_uuid,request_ip_hash,status,expires_at,uploaded_at) VALUES (?,?,?,?,?,?,?,?,?,'pending',?,NOW())")->execute([$publicId,hash('sha256',$token),$stored['path'],$stored['mime_type'],$stored['file_size'],$phone,$location['id'],$device,$ipHash,$expires->format('Y-m-d H:i:s')]);
            $this->pdo->commit();foreach($expiredPaths as$path)$this->storage->delete((string)$path);
            return ['receipt_id'=>$publicId,'receipt_token'=>$token,'expires_at'=>$expires->format(DATE_ATOM),'location_id'=>(int)$location['id']];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($stored!==null)$this->storage->delete($stored['path']);throw$e;}
    }

    public function lockForClaim(string $token,string $phone,int $locationId,?string $deviceUuid): array
    {
        if(!preg_match('/^[A-Za-z0-9_-]{43}$/',$token))throw new SpinException('RECEIPT_INVALID','Ticket invalide.',422);
        $stmt=$this->pdo->prepare('SELECT * FROM receipts WHERE token_hash=? LIMIT 1 FOR UPDATE');$stmt->execute([hash('sha256',$token)]);$receipt=$stmt->fetch();
        if(!$receipt)throw new SpinException('RECEIPT_INVALID','Ticket invalide.',422);
        if($receipt['status']!=='pending')throw new SpinException('RECEIPT_ALREADY_USED','Ce ticket a déjà été utilisé.',409);
        if(strtotime((string)$receipt['expires_at'])<=time())throw new SpinException('RECEIPT_EXPIRED','Le ticket téléversé a expiré. Téléversez-le à nouveau.',410);
        if(!hash_equals((string)$receipt['phone_normalized'],$phone))throw new SpinException('RECEIPT_OWNER_MISMATCH','Ce ticket appartient à un autre participant.',403);
        if((int)$receipt['location_id']!==$locationId)throw new SpinException('RECEIPT_LOCATION_MISMATCH','Ce ticket appartient à un autre point de vente.',409);
        $device=$this->validateDevice($deviceUuid);if($receipt['device_uuid']!==null&&!hash_equals((string)$receipt['device_uuid'],(string)$device))throw new SpinException('RECEIPT_DEVICE_MISMATCH','Ce ticket appartient à un autre appareil.',409);
        return $receipt;
    }

    public function claim(int $receiptId,int $participationId): void
    {
        $stmt=$this->pdo->prepare("UPDATE receipts SET participation_id=?,status='claimed',claimed_at=NOW() WHERE id=? AND status='pending'");$stmt->execute([$participationId,$receiptId]);if($stmt->rowCount()!==1)throw new SpinException('RECEIPT_ALREADY_USED','Ce ticket a déjà été utilisé.',409);
    }

    private function resolveLocation(?int $locationId,?string $site): array
    {
        $service=new LocationService($this->pdo,$this->settings);if(trim((string)$site)!==''){$location=$service->resolveCode((string)$site,true);if($locationId!==null&&$locationId>0&&$locationId!==(int)$location['id'])throw new SpinException('LOCATION_MISMATCH','Le lien ne correspond pas au point de vente envoyé.',409);return$location;}return$service->resolveId((int)$locationId,true);
    }

    private function validateDevice(?string $uuid): ?string{$uuid=trim((string)$uuid);if($uuid==='')return null;if(!preg_match('/^[A-Za-z0-9._:-]{8,191}$/',$uuid))throw new SpinException('INVALID_DEVICE','Identifiant d’appareil invalide.',403);return$uuid;}
    private function token(): string{return rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');}
}
