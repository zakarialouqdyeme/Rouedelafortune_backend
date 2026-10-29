<?php

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;

final class ParticipantExportService
{
    public const HEADERS = [
        'ID participation','Nom complet','Téléphone','Point de vente','Date de participation',
        'Heure de participation','Cadeau gagné','Quantité gagnée','Référence gagnant',
        'Date du tirage','Statut de participation','Ticket de caisse disponible',
    ];

    public function __construct(private PDO $pdo) {}

    public function filters(?string $start, ?string $end, bool $completeHistory, array $locationIds): array
    {
        if ($completeHistory) return ['start'=>null,'end'=>null,'location_ids'=>$this->locationIds($locationIds)];
        $startDate=$this->date($start);$endDate=$this->date($end);
        if($startDate>$endDate)throw new RuntimeException('La date de début doit précéder la date de fin.');
        return ['start'=>$startDate->format('Y-m-d'),'end'=>$endDate->format('Y-m-d'),'location_ids'=>$this->locationIds($locationIds)];
    }

    public function rows(array $filters, ?int $onlyLocationId=null): \Generator
    {
        [$where,$args]=$this->where($filters,$onlyLocationId);
        $sql="SELECT pa.id participation_id,p.full_name,p.phone_original,
                    COALESCE(l.name,'Historique sans point de vente') location_name,
                    pa.created_at participation_at,s.created_at spin_at,pa.status,s.result,
                    COALESCE(a.gifts,CASE WHEN s.id IS NULL THEN '' WHEN s.result='winner' THEN g.name ELSE 'Sans gain' END) gifts,
                    COALESCE(a.total_quantity,CASE WHEN s.result='winner' AND g.id IS NOT NULL THEN 1 ELSE 0 END) total_quantity,
                    w.reference_code,IF(r.id IS NULL,'Non','Oui') receipt_available
              FROM participations pa
              JOIN participants p ON p.id=pa.participant_id
              LEFT JOIN spins s ON s.participation_id=pa.id
              LEFT JOIN locations l ON l.id=pa.location_id
              LEFT JOIN gifts g ON g.id=s.gift_id
              LEFT JOIN winners w ON w.spin_id=s.id
              LEFT JOIN receipts r ON r.participation_id=pa.id AND r.status='claimed'
              LEFT JOIN (
                  SELECT sa.spin_id,
                         GROUP_CONCAT(CONCAT(ag.name,' ×',sa.quantity) ORDER BY sa.id SEPARATOR ' + ') gifts,
                         SUM(sa.quantity) total_quantity
                    FROM spin_awards sa JOIN gifts ag ON ag.id=sa.gift_id GROUP BY sa.spin_id
              ) a ON a.spin_id=s.id
              {$where}
             ORDER BY COALESCE(l.name,'Historique sans point de vente'),pa.created_at,pa.id";
        $stmt=$this->pdo->prepare($sql);$stmt->execute($args);
        return (function()use($stmt):\Generator{while($row=$stmt->fetch())yield$row;})();
    }

    public function summary(array $filters): array
    {
        [$where,$args]=$this->where($filters);
        $totals=$this->pdo->prepare("SELECT COUNT(*) participants,COUNT(s.id) spins,COALESCE(SUM(s.result='winner'),0) winners,COALESCE(SUM(COALESCE(a.total_quantity,IF(s.result='winner' AND s.gift_id IS NOT NULL,1,0))),0) gifts FROM participations pa LEFT JOIN spins s ON s.participation_id=pa.id LEFT JOIN (SELECT spin_id,SUM(quantity) total_quantity FROM spin_awards GROUP BY spin_id)a ON a.spin_id=s.id LEFT JOIN locations l ON l.id=pa.location_id {$where}");
        $totals->execute($args);
        $byLocation=$this->pdo->prepare("SELECT pa.location_id,COALESCE(l.name,'Historique sans point de vente') location_name,COUNT(*) participants,COALESCE(SUM(COALESCE(a.total_quantity,IF(s.result='winner' AND s.gift_id IS NOT NULL,1,0))),0) gifts FROM participations pa LEFT JOIN spins s ON s.participation_id=pa.id LEFT JOIN locations l ON l.id=pa.location_id LEFT JOIN (SELECT spin_id,SUM(quantity) total_quantity FROM spin_awards GROUP BY spin_id)a ON a.spin_id=s.id {$where} GROUP BY pa.location_id,l.name ORDER BY location_name");
        $byLocation->execute($args);
        return ['totals'=>$totals->fetch(),'locations'=>$byLocation->fetchAll()];
    }

    public function locations(array $filters): array
    {
        [$where,$args]=$this->where($filters);
        $stmt=$this->pdo->prepare("SELECT DISTINCT pa.location_id,COALESCE(l.name,'Historique sans point de vente') name FROM participations pa LEFT JOIN locations l ON l.id=pa.location_id {$where} ORDER BY name");
        $stmt->execute($args);return$stmt->fetchAll();
    }

    public static function csvRow(array $row): array
    {
        $at=strtotime((string)$row['participation_at']);$spinAt=$row['spin_at']?strtotime((string)$row['spin_at']):null;$statuses=['reserved'=>'Réservé','completed'=>'Terminé','cancelled'=>'Réinitialisé'];
        return [(int)$row['participation_id'],$row['full_name'],$row['phone_original'],$row['location_name'],date('d/m/Y',$at),date('H:i:s',$at),$row['gifts']?:'',(int)$row['total_quantity'],$row['reference_code']?:'',$spinAt?date('d/m/Y H:i:s',$spinAt):'',$statuses[$row['status']]??$row['status'],$row['receipt_available']];
    }

    private function where(array $filters, ?int $onlyLocationId=null): array
    {
        $conditions=[];$args=[];
        if(!empty($filters['start'])){$conditions[]='pa.created_at>=?';$args[]=$filters['start'].' 00:00:00';}
        if(!empty($filters['end'])){$conditions[]='pa.created_at<DATE_ADD(?,INTERVAL 1 DAY)';$args[]=$filters['end'].' 00:00:00';}
        if($onlyLocationId!==null){$conditions[]=$onlyLocationId===0?'pa.location_id IS NULL':'pa.location_id=?';if($onlyLocationId!==0)$args[]=$onlyLocationId;}
        elseif(!empty($filters['location_ids'])){$conditions[]='pa.location_id IN ('.implode(',',array_fill(0,count($filters['location_ids']),'?')).')';array_push($args,...$filters['location_ids']);}
        return [$conditions?'WHERE '.implode(' AND ',$conditions):'',$args];
    }

    private function locationIds(array $ids): array{return array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int$id):bool=>$id>0)));}
    private function date(?string $value): DateTimeImmutable{$date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$value);if(!$date||$date->format('Y-m-d')!==$value)throw new RuntimeException('La période d’export est invalide.');return$date;}
}
