<?php

namespace App\Services;

use Closure;
use PDO;
use Throwable;

final class FixedBatchService
{
    public function __construct(private PDO $pdo,private SettingService $settings,private AuditService $audit,private ?Closure $failureHook=null){}

    public function state(int $locationId): array
    {
        $location=$this->location($locationId,false);$configuration=$this->configuration($locationId);$mode=$this->mode($location);
        $stmt=$this->pdo->prepare("SELECT b.*,COUNT(p.id) persisted_positions,SUM(p.id IS NOT NULL AND p.consumed_at IS NOT NULL) consumed_positions,SUM(p.id IS NOT NULL AND p.consumed_at IS NULL) remaining_positions,MIN(p.position_number) min_position,MAX(p.position_number) max_position,COUNT(DISTINCT p.position_number) distinct_positions,SUM(p.id IS NOT NULL AND ((p.spin_id IS NULL)<>(p.consumed_at IS NULL))) inconsistent_positions FROM fixed_batches b LEFT JOIN fixed_batch_positions p ON p.batch_id=b.id WHERE b.location_id=? AND b.status='active' GROUP BY b.id ORDER BY b.batch_number,b.id");$stmt->execute([$locationId]);$batches=$stmt->fetchAll();
        foreach($batches as&$batch){$snapshot=json_decode((string)$batch['configuration_snapshot'],true);$batch['fingerprint']=is_array($snapshot)?GiftProbabilityService::snapshotFingerprint($snapshot):null;$batch['persisted_positions']=(int)$batch['persisted_positions'];$batch['consumed_positions']=(int)$batch['consumed_positions'];$batch['remaining_positions']=(int)$batch['remaining_positions'];$batch['structurally_safe']=(int)$batch['batch_length']>0&&$batch['persisted_positions']===(int)$batch['batch_length']&&(int)$batch['min_position']===1&&(int)$batch['max_position']===(int)$batch['batch_length']&&(int)$batch['distinct_positions']===(int)$batch['batch_length']&&(int)$batch['inconsistent_positions']===0;$batch['matches_configuration']=$batch['structurally_safe']&&$batch['fingerprint']!==null&&hash_equals($configuration['fingerprint'],$batch['fingerprint']);}unset($batch);
        $multiple=count($batches)>1;$active=$batches[0]??null;$safe=!array_filter($batches,static fn(array$b):bool=>!$b['structurally_safe']);$matches=count($batches)===0||(count($batches)===1&&(bool)$active['matches_configuration']);
        return ['location'=>$location,'mode'=>$mode,'configuration'=>$configuration,'batches'=>$batches,'active_batch'=>$active,'multiple_active'=>$multiple,'structurally_safe'=>$safe,'matches_configuration'=>$matches,'reset_required'=>$mode===PrizeDistributionService::FIXED&&(!$matches||$multiple),'can_reset'=>$mode===PrizeDistributionService::FIXED&&count($batches)===1&&$safe];
    }

    public function reset(int $locationId): array
    {
        $this->pdo->beginTransaction();
        try{
            CampaignLockService::acquire($this->pdo);$result=$this->resetInTransaction($locationId,'manual_batch_reset','fixed_batch_manually_reset',true);
            $this->pdo->commit();return$result;
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }

    /** Close the authoritative active batch while the caller's transaction and campaign lock are held. */
    public function resetInTransaction(int $locationId,string $reason='automatic_configuration_change',string $auditAction='fixed_batch_automatically_reset',bool $requireFixedMode=false): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('La réinitialisation du lot doit appartenir à une transaction active.');
        $location=$this->location($locationId,true);
        if($this->mode($location)!==PrizeDistributionService::FIXED){
            if($requireFixedMode)throw new \RuntimeException('Ce point de vente n’utilise pas la répartition exacte par lot.');
            return ['reset'=>false,'location'=>$location,'batches'=>[],'configuration'=>null];
        }
        $configuration=$this->configuration($locationId);
        $stmt=$this->pdo->prepare("SELECT * FROM fixed_batches WHERE location_id=? AND status='active' ORDER BY batch_number,id FOR UPDATE");$stmt->execute([$locationId]);$batches=$stmt->fetchAll();
        if(count($batches)>1)throw new \RuntimeException('Plusieurs lots actifs existent pour ce point de vente. La configuration n’a pas été appliquée afin de préserver l’historique.');
        if(!$batches)return ['reset'=>false,'location'=>$location,'batches'=>[],'configuration'=>$configuration];
        $batch=$batches[0];$positions=$this->lockedPositions((int)$batch['id']);$this->assertStructurallySafe($batch,$positions);
        $details=[['id'=>(int)$batch['id'],'batch_number'=>(int)$batch['batch_number'],'batch_length'=>(int)$batch['batch_length'],'consumed_positions'=>count(array_filter($positions,static fn(array$p):bool=>$p['consumed_at']!==null)),'previous_status'=>(string)$batch['status']]];
        $update=$this->pdo->prepare("UPDATE fixed_batches SET status='cancelled',updated_at=NOW() WHERE id=? AND location_id=? AND status='active'");$update->execute([(int)$batch['id'],$locationId]);if($update->rowCount()!==1)throw new \RuntimeException('Le lot a changé pendant la réinitialisation. Réessayez.');
        if($this->failureHook!==null)($this->failureHook)($details);
        $this->audit->log($auditAction,'fixed_batch',(int)$batch['id'],['location_id'=>$locationId,'previous_batches'=>$details,'new_pending_configuration_fingerprint'=>$configuration['fingerprint'],'new_pending_configuration_version'=>$configuration['version'],'reset_reason'=>$reason,'status'=>'success']);
        return ['reset'=>true,'location'=>$location,'batches'=>$details,'configuration'=>$configuration];
    }

    private function configuration(int $locationId): array
    {
        try{return(new GiftProbabilityService($this->pdo,$this->settings))->effectiveConfiguration($locationId);}catch(\RuntimeException$e){throw new \RuntimeException('La configuration effective des cadeaux est invalide : '.$e->getMessage(),0,$e);}
    }

    private function location(int $locationId,bool $lock): array
    {
        $sql='SELECT id,name,distribution_mode_override,probability_rules_override FROM locations WHERE id=? AND deleted_at IS NULL';if($lock)$sql.=' FOR UPDATE';$stmt=$this->pdo->prepare($sql);$stmt->execute([$locationId]);$location=$stmt->fetch();if(!$location)throw new \RuntimeException('Point de vente introuvable.');return$location;
    }

    private function mode(array $location): string
    {
        $override=(string)($location['distribution_mode_override']??'');return in_array($override,[PrizeDistributionService::RANDOM,PrizeDistributionService::FIXED],true)?$override:(string)$this->settings->get('campaign_prize_mode',PrizeDistributionService::RANDOM);
    }

    private function lockedPositions(int $batchId): array
    {
        $stmt=$this->pdo->prepare('SELECT id,position_number,gift_id,spin_id,consumed_at FROM fixed_batch_positions WHERE batch_id=? ORDER BY position_number FOR UPDATE');$stmt->execute([$batchId]);return$stmt->fetchAll();
    }

    private function assertStructurallySafe(array $batch,array $positions): void
    {
        $length=(int)$batch['batch_length'];if($length<1||count($positions)!==$length)throw new \RuntimeException('Le lot #'.(int)$batch['id'].' est incomplet et nécessite une réparation contrôlée séparée.');
        foreach($positions as$index=>$position)if((int)$position['position_number']!==$index+1||(($position['spin_id']===null)!==($position['consumed_at']===null)))throw new \RuntimeException('Le lot #'.(int)$batch['id'].' contient une position incohérente et nécessite une réparation contrôlée séparée.');
        $snapshot=json_decode((string)$batch['configuration_snapshot'],true);if(!is_array($snapshot)||empty($snapshot['guaranteed_gift_id']))throw new \RuntimeException('Le lot #'.(int)$batch['id'].' ne possède pas un instantané vérifiable et nécessite une réparation contrôlée séparée.');
        $snapshotQuotas=null;if(isset($snapshot['gift_quotas'])&&is_array($snapshot['gift_quotas']))$snapshotQuotas=$snapshot['gift_quotas'];elseif(isset($snapshot['scale'],$snapshot['quotas'])&&is_array($snapshot['quotas']))$snapshotQuotas=[(int)$snapshot['guaranteed_gift_id']=>(int)$snapshot['scale']-array_sum(array_map('intval',$snapshot['quotas']))]+$snapshot['quotas'];
        if($snapshotQuotas!==null){$actual=[];foreach($positions as$position){$giftId=(int)$position['gift_id'];$actual[$giftId]=($actual[$giftId]??0)+1;}ksort($actual);$expected=[];foreach($snapshotQuotas as$giftId=>$quota)if((int)$quota>0)$expected[(int)$giftId]=(int)$quota;ksort($expected);if($actual!==$expected||array_sum($expected)!==$length)throw new \RuntimeException('Le lot #'.(int)$batch['id'].' contient des quotas incohérents et nécessite une réparation contrôlée séparée.');}
    }
}
