<?php

namespace App\Services;

use PDO;

final class FixedBatchInventoryService
{
    public function __construct(private PDO $pdo) {}

    /** @return array{kind:string,batch_length:int,gift_quotas:array,stocks:array,configured_gift_quotas:array} */
    public function plan(int $locationId,string $date,array $configuredGiftQuotas,int $normalLength,bool $lock=true): array
    {
        $configured=[];foreach($configuredGiftQuotas as$giftId=>$quota)if((int)$giftId>0&&(int)$quota>0)$configured[(int)$giftId]=(int)$quota;ksort($configured);
        if(!$configured||$normalLength<1||array_sum($configured)!==$normalLength)throw new \RuntimeException('Les quotas configurés du lot garanti sont invalides.');
        $sql='SELECT g.id,g.name,s.id stock_id,COALESCE(s.remaining_stock,0) remaining_stock FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.location_id=? AND s.stock_date=? WHERE g.id=? AND g.active=1 AND g.is_no_prize=0 AND g.deleted_at IS NULL';if($lock)$sql.=' FOR UPDATE';$stmt=$this->pdo->prepare($sql);$stocks=[];$normal=true;
        foreach($configured as$giftId=>$quota){$stmt->execute([$locationId,$date,$giftId]);$row=$stmt->fetch();if(!$row)$row=['id'=>$giftId,'name'=>'Cadeau indisponible','stock_id'=>null,'remaining_stock'=>0];$row['id']=(int)$row['id'];$row['stock_id']=$row['stock_id']===null?null:(int)$row['stock_id'];$row['remaining_stock']=(int)$row['remaining_stock'];$stocks[$giftId]=$row;if($row['remaining_stock']<$quota)$normal=false;}
        if($normal)return['kind'=>'normal_exact','batch_length'=>$normalLength,'gift_quotas'=>$configured,'stocks'=>$stocks,'configured_gift_quotas'=>$configured];
        $eligible=[];$availableTotal=0;foreach($configured as$giftId=>$weight){$available=max(0,(int)$stocks[$giftId]['remaining_stock']);if($available>0){$eligible[$giftId]=['weight'=>$weight,'available'=>$available];$availableTotal+=$available;}}
        if(!$eligible)return['kind'=>'unavailable','batch_length'=>0,'gift_quotas'=>[],'stocks'=>$stocks,'configured_gift_quotas'=>$configured];
        $length=min($normalLength,$availableTotal);$weightTotal=array_sum(array_column($eligible,'weight'));$allocations=array_fill_keys(array_keys($eligible),0);
        for($slot=0;$slot<$length;$slot++){$chosen=null;$best=null;foreach($eligible as$giftId=>$gift){if($allocations[$giftId]>=$gift['available'])continue;$score=($slot+1)*$gift['weight']-$allocations[$giftId]*$weightTotal;if($chosen===null||$score>$best||($score===$best&&$giftId<$chosen)){$chosen=$giftId;$best=$score;}}if($chosen===null)throw new \RuntimeException('Impossible de calculer une répartition de stock réduite sûre.');$allocations[$chosen]++;}
        foreach($allocations as$giftId=>$quota)if($quota<1)unset($allocations[$giftId]);ksort($allocations);
        return['kind'=>'inventory_fallback','batch_length'=>$length,'gift_quotas'=>$allocations,'stocks'=>$stocks,'configured_gift_quotas'=>$configured];
    }

    public static function randomizedSequence(array $giftQuotas): array
    {
        $sequence=[];foreach($giftQuotas as$giftId=>$quota)for($i=0;$i<(int)$quota;$i++)$sequence[]=(int)$giftId;
        for($i=count($sequence)-1;$i>0;$i--){$j=random_int(0,$i);[$sequence[$i],$sequence[$j]]=[$sequence[$j],$sequence[$i]];}
        return$sequence;
    }
}
