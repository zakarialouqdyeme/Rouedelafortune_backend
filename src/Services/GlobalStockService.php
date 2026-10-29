<?php

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class GlobalStockService
{
    public function __construct(private PDO $pdo,private AuditService $audit){}

    public function preview(string$date,array$locationIds,array$quantities,string$operation,string$existingPolicy):array
    {
        $date=$this->date($date);$operation=$this->operation($operation);$existingPolicy=$this->policy($existingPolicy);if($operation==='add')$existingPolicy='overwrite';
        $locations=$this->locations($locationIds);$gifts=$this->gifts($quantities);
        if(!$locations)throw new RuntimeException('Aucun point de vente actif n’a été sélectionné.');
        if(!$gifts)throw new RuntimeException('Saisissez au moins une quantité pour un cadeau actif.');
        $rows=[];$existingCount=0;$changedCount=0;$totals=[];
        $find=$this->pdo->prepare('SELECT initial_stock,remaining_stock FROM gift_daily_stock WHERE location_id=? AND gift_id=? AND stock_date=?');
        foreach($locations as$location)foreach($gifts as$gift){$find->execute([$location['id'],$gift['id'],$date]);$current=$find->fetch();$existing=(bool)$current;if($existing)$existingCount++;$initial=$existing?(int)$current['initial_stock']:0;$remaining=$existing?(int)$current['remaining_stock']:0;$distributed=$initial-$remaining;$quantity=$gift['quantity'];$skip=$existing&&$operation==='set'&&$existingPolicy==='skip';if($skip){$newInitial=$initial;$newRemaining=$remaining;}elseif($operation==='set'){$newInitial=$quantity;$newRemaining=$quantity-$distributed;if($newRemaining<0)throw new RuntimeException("Le stock de {$gift['name']} à {$location['name']} ne peut pas être inférieur aux {$distributed} unités déjà distribuées.");}else{$newInitial=$initial+$quantity;$newRemaining=$remaining+$quantity;}if(!$skip)$changedCount++;$totals[$gift['id']]=($totals[$gift['id']]??['name'=>$gift['name'],'quantity'=>$quantity,'locations'=>0,'total'=>0]);if(!$skip){$totals[$gift['id']]['locations']++;$totals[$gift['id']]['total']+=$operation==='set'?$newInitial:$quantity;}$rows[]=['location_id'=>(int)$location['id'],'location_name'=>$location['name'],'gift_id'=>(int)$gift['id'],'gift_name'=>$gift['name'],'quantity'=>$quantity,'existing'=>$existing,'skipped'=>$skip,'previous_initial'=>$initial,'previous_remaining'=>$remaining,'distributed'=>$distributed,'new_initial'=>$newInitial,'new_remaining'=>$newRemaining];}
        return ['date'=>$date,'operation'=>$operation,'existing_policy'=>$existingPolicy,'locations'=>$locations,'gifts'=>$gifts,'rows'=>$rows,'existing_count'=>$existingCount,'changed_count'=>$changedCount,'totals'=>array_values($totals)];
    }

    public function apply(string$date,array$locationIds,array$quantities,string$operation,string$existingPolicy):array
    {
        $this->pdo->beginTransaction();
        try{CampaignLockService::acquire($this->pdo);$preview=$this->preview($date,$locationIds,$quantities,$operation,$existingPolicy);$find=$this->pdo->prepare('SELECT initial_stock,remaining_stock FROM gift_daily_stock WHERE location_id=? AND gift_id=? AND stock_date=? FOR UPDATE');$insert=$this->pdo->prepare('INSERT INTO gift_daily_stock(location_id,gift_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW())');$update=$this->pdo->prepare('UPDATE gift_daily_stock SET initial_stock=?,remaining_stock=?,updated_at=NOW() WHERE location_id=? AND gift_id=? AND stock_date=?');$changes=[];foreach($preview['rows']as$row){$find->execute([$row['location_id'],$row['gift_id'],$preview['date']]);$current=$find->fetch();$exists=(bool)$current;if($exists&&$preview['operation']==='set'&&$preview['existing_policy']==='skip')continue;$initial=$exists?(int)$current['initial_stock']:0;$remaining=$exists?(int)$current['remaining_stock']:0;$distributed=$initial-$remaining;if($preview['operation']==='set'){$newInitial=(int)$row['quantity'];$newRemaining=$newInitial-$distributed;if($newRemaining<0)throw new RuntimeException('Une quantité distribuée a changé pendant la confirmation; rechargez l’aperçu.');}else{$newInitial=$initial+(int)$row['quantity'];$newRemaining=$remaining+(int)$row['quantity'];}if($exists)$update->execute([$newInitial,$newRemaining,$row['location_id'],$row['gift_id'],$preview['date']]);else$insert->execute([$row['location_id'],$row['gift_id'],$preview['date'],$newInitial,$newRemaining]);$changes[]=['location_id'=>$row['location_id'],'gift_id'=>$row['gift_id'],'previous_initial'=>$initial,'previous_remaining'=>$remaining,'new_initial'=>$newInitial,'new_remaining'=>$newRemaining];}$this->audit->log('global_stock_applied','stock',null,['date'=>$preview['date'],'operation'=>$preview['operation'],'existing_policy'=>$preview['existing_policy'],'locations'=>array_column($preview['locations'],'id'),'gifts'=>array_column($preview['gifts'],'id'),'changes'=>$changes]);$this->pdo->commit();$preview['applied_count']=count($changes);return$preview;}catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }

    private function locations(array$ids):array{$ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int$id):bool=>$id>0)));$sql='SELECT id,name FROM locations WHERE active=1 AND deleted_at IS NULL';$args=[];if($ids){$sql.=' AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')';$args=$ids;}$sql.=' ORDER BY name';$stmt=$this->pdo->prepare($sql);$stmt->execute($args);return$stmt->fetchAll();}
    private function gifts(array$quantities):array{$clean=[];foreach($quantities as$id=>$value){if($value==='')continue;$quantity=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($quantity===false)throw new RuntimeException('Les quantités doivent être des entiers positifs.');$clean[(int)$id]=(int)$quantity;}if(!$clean)return[];$stmt=$this->pdo->prepare('SELECT id,name FROM gifts WHERE active=1 AND is_no_prize=0 AND deleted_at IS NULL AND id IN ('.implode(',',array_fill(0,count($clean),'?')).') ORDER BY display_order,id');$stmt->execute(array_keys($clean));$rows=$stmt->fetchAll();foreach($rows as&$row)$row['quantity']=$clean[(int)$row['id']];unset($row);return$rows;}
    private function date(string$value):string{$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$date||$date->format('Y-m-d')!==$value)throw new RuntimeException('La date de stock est invalide.');$today=new DateTimeImmutable('today');if($date<$today)throw new RuntimeException('Les modifications globales des jours passés sont bloquées. Utilisez le stock individuel après validation métier.');return$value;}
    private function operation(string$value):string{if(!in_array($value,['set','add'],true))throw new RuntimeException('Opération de stock invalide.');return$value;}
    private function policy(string$value):string{if(!in_array($value,['skip','overwrite'],true))throw new RuntimeException('Mode de remplacement invalide.');return$value;}
}
