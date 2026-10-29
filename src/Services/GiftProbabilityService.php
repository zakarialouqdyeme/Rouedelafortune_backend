<?php

namespace App\Services;

use PDO;

final class GiftProbabilityService
{
    public const MAX_VALUE = 1_000_000;
    public const DEFAULT_MAX_BATCH = 10_000;

    public function __construct(private PDO $pdo, private SettingService $settings) {}

    public function effectiveRules(?int $locationId = null): array
    {
        $useLocation = false;
        if ($locationId) {
            $stmt = $this->pdo->prepare('SELECT probability_rules_override FROM locations WHERE id=?');
            $stmt->execute([$locationId]);
            $useLocation = (bool) $stmt->fetchColumn();
        }
        $scope = $useLocation ? $locationId : null;
        $stmt = $scope === null
            ? $this->pdo->prepare('SELECT r.id rule_id,r.location_id,r.gift_id,r.campaign_role,r.numerator,r.denominator,r.active,g.id,g.name,g.image_path,g.display_order FROM gift_probability_rules r JOIN gifts g ON g.id=r.gift_id WHERE r.location_id IS NULL AND g.active=1 AND g.deleted_at IS NULL AND g.is_no_prize=0 ORDER BY g.display_order,g.id')
            : $this->pdo->prepare('SELECT r.id rule_id,r.location_id,r.gift_id,r.campaign_role,r.numerator,r.denominator,r.active,g.id,g.name,g.image_path,g.display_order FROM gift_probability_rules r JOIN gifts g ON g.id=r.gift_id WHERE r.location_id=? AND g.active=1 AND g.deleted_at IS NULL AND g.is_no_prize=0 ORDER BY g.display_order,g.id');
        $stmt->execute($scope === null ? [] : [$scope]);
        return $stmt->fetchAll();
    }

    public function editableRules(?int $locationId = null): array
    {
        $sql = 'SELECT g.id gift_id,g.name,g.image_path,g.active gift_active,g.is_no_prize,g.display_order,
                       COALESCE(r.campaign_role,\'disabled\') campaign_role,COALESCE(r.numerator,0) numerator,
                       COALESCE(r.denominator,1) denominator,COALESCE(r.active,0) active
                FROM gifts g LEFT JOIN gift_probability_rules r ON r.gift_id=g.id AND ';
        $sql .= $locationId === null ? 'r.location_id IS NULL' : 'r.location_id=?';
        $sql .= ' WHERE g.deleted_at IS NULL ORDER BY g.display_order,g.id';
        $stmt=$this->pdo->prepare($sql);$stmt->execute($locationId===null?[]:[$locationId]);return$stmt->fetchAll();
    }

    public function locationUsesOverride(int $locationId): bool
    {
        $stmt=$this->pdo->prepare('SELECT probability_rules_override FROM locations WHERE id=?');$stmt->execute([$locationId]);return(bool)$stmt->fetchColumn();
    }

    public function effectiveConfiguration(int $locationId): array
    {
        $rules=$this->effectiveRules($locationId);
        $analysis=self::analyse($rules,(int)$this->settings->get('fixed_max_batch_size',self::DEFAULT_MAX_BATCH));
        $defaultId=(int)$analysis['guaranteed']['gift_id'];$giftQuotas=[$defaultId=>(int)$analysis['base_units']];$enabled=[];
        $enabled[$defaultId]=$analysis['guaranteed'];
        foreach($analysis['bonuses']as$bonus){$giftId=(int)$bonus['gift_id'];$quota=(int)($analysis['quotas'][$giftId]??0);$giftQuotas[$giftId]=$quota;if($quota>0)$enabled[$giftId]=$bonus;}
        ksort($giftQuotas);ksort($enabled);
        $fingerprint=self::configurationFingerprint($defaultId,$giftQuotas);
        return ['rules'=>$rules,'analysis'=>$analysis,'enabled_gifts'=>array_values($enabled),'enabled_gift_ids'=>array_keys($enabled),'gift_quotas'=>$giftQuotas,'fingerprint'=>$fingerprint,'version'=>(int)$this->settings->get('gift_probability_config_version',0),'uses_override'=>$this->locationUsesOverride($locationId)];
    }

    public static function configurationFingerprint(int $defaultGiftId,array $giftQuotas): string
    {
        $normalized=[];foreach($giftQuotas as$giftId=>$quota)if((int)$quota>0)$normalized[(int)$giftId]=(int)$quota;ksort($normalized);
        return hash('sha256',json_encode(['guaranteed_gift_id'=>$defaultGiftId,'gift_quotas'=>$normalized],JSON_THROW_ON_ERROR));
    }

    public static function snapshotFingerprint(array $snapshot): ?string
    {
        if(!empty($snapshot['configuration_fingerprint'])&&is_string($snapshot['configuration_fingerprint']))return$snapshot['configuration_fingerprint'];
        $defaultId=(int)($snapshot['guaranteed_gift_id']??0);if($defaultId<1)return null;
        $quotas=null;if(isset($snapshot['gift_quotas'])&&is_array($snapshot['gift_quotas']))$quotas=$snapshot['gift_quotas'];
        elseif(isset($snapshot['scale'],$snapshot['quotas'])&&is_array($snapshot['quotas']))$quotas=[$defaultId=>(int)$snapshot['scale']-array_sum(array_map('intval',$snapshot['quotas']))]+$snapshot['quotas'];
        return$quotas===null?null:self::configurationFingerprint($defaultId,$quotas);
    }

    public function save(?int $locationId, array $input, bool $inherit = false): array
    {
        if ($locationId !== null && $inherit) {
            $stmt=$this->pdo->prepare('SELECT probability_rules_override,(SELECT COUNT(*) FROM gift_probability_rules WHERE location_id=?) rule_count FROM locations WHERE id=? FOR UPDATE');
            $stmt->execute([$locationId,$locationId]);$state=$stmt->fetch();
            if(!$state)throw new \RuntimeException('Point de vente introuvable.');
            $changed=(bool)$state['probability_rules_override']||(int)$state['rule_count']>0;
            if($changed){
                $this->pdo->prepare('DELETE FROM gift_probability_rules WHERE location_id=?')->execute([$locationId]);
                $this->pdo->prepare('UPDATE locations SET probability_rules_override=0,updated_at=NOW() WHERE id=?')->execute([$locationId]);
            }
            $analysis=self::analyse($this->effectiveRules(null),(int)$this->settings->get('fixed_max_batch_size',self::DEFAULT_MAX_BATCH));
            $version=$changed?$this->nextConfigurationVersion():(int)$this->settings->get('gift_probability_config_version',0);
            return$analysis+['version'=>$version,'changed'=>$changed];
        }
        $gifts=$this->pdo->query('SELECT id,is_no_prize,active FROM gifts WHERE deleted_at IS NULL ORDER BY id')->fetchAll();$rules=[];
        foreach($gifts as$gift){$id=(int)$gift['id'];$row=(array)($input[$id]??[]);$role=in_array($row['role']??'', ['guaranteed','bonus','disabled'],true)?$row['role']:'disabled';$active=isset($row['active'])&&$role!=='disabled';$numerator=0;$denominator=1;if($role==='bonus'){$numerator=filter_var($row['numerator']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>self::MAX_VALUE]]);$denominator=filter_var($row['denominator']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>self::MAX_VALUE]]);if($numerator===false||$denominator===false||$numerator>$denominator)throw new \RuntimeException('Chaque cadeau spécial doit avoir des valeurs entières sûres, avec gagnants ≤ participations.');}if((bool)$gift['is_no_prize']&&$role!=='disabled')throw new \RuntimeException('Un résultat « sans gain » ne peut pas être utilisé dans la campagne à cadeau systématique.');if($active&&!(bool)$gift['active'])throw new \RuntimeException('Un cadeau désactivé dans le catalogue ne peut pas être actif dans la campagne.');$rules[]=['gift_id'=>$id,'campaign_role'=>$role,'numerator'=>(int)$numerator,'denominator'=>(int)$denominator,'active'=>$active?1:0];}
        $analysis=self::analyse($rules,(int)$this->settings->get('fixed_max_batch_size',self::DEFAULT_MAX_BATCH));
        $existing=$this->storedRules($locationId);$changed=$existing!==$rules;
        if($locationId!==null){$override=$this->locationUsesOverride($locationId);$changed=$changed||!$override;}
        if($locationId===null&&!$this->settings->bool('prize_system_configured',false))$changed=true;
        if($changed){
            $delete=$this->pdo->prepare($locationId===null?'DELETE FROM gift_probability_rules WHERE location_id IS NULL':'DELETE FROM gift_probability_rules WHERE location_id=?');$delete->execute($locationId===null?[]:[$locationId]);
            $insert=$this->pdo->prepare('INSERT INTO gift_probability_rules (location_id,gift_id,campaign_role,numerator,denominator,active,created_at,updated_at) VALUES (?,?,?,?,?,?,NOW(),NOW())');
            foreach($rules as$rule)$insert->execute([$locationId,$rule['gift_id'],$rule['campaign_role'],$rule['numerator'],$rule['denominator'],$rule['active']]);
            if($locationId!==null)$this->pdo->prepare('UPDATE locations SET probability_rules_override=1,updated_at=NOW() WHERE id=?')->execute([$locationId]);
            if($locationId===null)$this->settings->save(['prize_system_configured'=>'1']);
        }
        $version=$changed?$this->nextConfigurationVersion():(int)$this->settings->get('gift_probability_config_version',0);
        return $analysis+['version'=>$version,'changed'=>$changed];
    }

    private function storedRules(?int $locationId): array
    {
        $sql='SELECT gift_id,campaign_role,numerator,denominator,active FROM gift_probability_rules WHERE '.($locationId===null?'location_id IS NULL':'location_id=?').' ORDER BY gift_id';
        $stmt=$this->pdo->prepare($sql);$stmt->execute($locationId===null?[]:[$locationId]);
        return array_map(static fn(array$row):array=>['gift_id'=>(int)$row['gift_id'],'campaign_role'=>(string)$row['campaign_role'],'numerator'=>(int)$row['numerator'],'denominator'=>(int)$row['denominator'],'active'=>(int)$row['active']],$stmt->fetchAll());
    }

    private function nextConfigurationVersion(): int
    {
        $stmt=$this->pdo->prepare("INSERT INTO settings (setting_key,setting_value,updated_at) VALUES ('gift_probability_config_version','1',NOW()) ON DUPLICATE KEY UPDATE setting_value=CAST(setting_value AS UNSIGNED)+1,updated_at=NOW()");
        $stmt->execute();
        $version=(int)$this->pdo->query("SELECT setting_value FROM settings WHERE setting_key='gift_probability_config_version'")->fetchColumn();
        $this->settings->clearCache();
        return $version;
    }

    public static function analyse(array $rules, int $fixedMaximum = self::DEFAULT_MAX_BATCH): array
    {
        $guaranteed=[];$bonuses=[];
        foreach($rules as$rule){$role=(string)($rule['campaign_role']??$rule['role']??'disabled');$active=(bool)($rule['active']??false);if($role==='guaranteed'&&$active)$guaranteed[]=$rule;if($role!=='bonus'||!$active)continue;$n=filter_var($rule['numerator']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>self::MAX_VALUE]]);$d=filter_var($rule['denominator']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>self::MAX_VALUE]]);if($n===false||$d===false||$n>$d)throw new \RuntimeException('Chaque cadeau spécial doit avoir des valeurs entières sûres, avec gagnants ≤ participations.');$g=self::gcd($n,$d);$bonuses[]=$rule+['numerator'=>(int)$n,'denominator'=>(int)$d,'reduced_numerator'=>(int)($n/$g),'reduced_denominator'=>(int)($d/$g)];}
        if(count($guaranteed)!==1)throw new \RuntimeException('Sélectionnez exactement un cadeau par défaut actif.');
        $scale=1;foreach($bonuses as$bonus)$scale=self::lcm($scale,$bonus['reduced_denominator'],PHP_INT_MAX);
        $used=0;$quotas=[];foreach($bonuses as$bonus){$factor=intdiv($scale,$bonus['reduced_denominator']);if($bonus['reduced_numerator']>intdiv(PHP_INT_MAX,$factor))throw new \RuntimeException('L’échelle de probabilité dépasse les limites sûres.');$units=$bonus['reduced_numerator']*$factor;if($units>$scale-$used)throw new \RuntimeException('La somme des probabilités des cadeaux spéciaux dépasse 100 %.');$used+=$units;$quotas[(int)$bonus['gift_id']]=$units;}
        return ['guaranteed'=>$guaranteed[0],'bonuses'=>$bonuses,'scale'=>$scale,'bonus_units'=>$used,'base_units'=>$scale-$used,'quotas'=>$quotas,'fixed_batch_allowed'=>$scale<=$fixedMaximum,'fixed_maximum'=>$fixedMaximum];
    }

    public static function draw(array $analysis, ?int $roll = null): ?int
    {
        $scale=(int)$analysis['scale'];$roll??=random_int(1,$scale);if($roll<1||$roll>$scale)throw new \InvalidArgumentException('Tirage hors plage.');$cursor=0;$bonuses=$analysis['bonuses'];usort($bonuses,static fn(array$a,array$b):int=>(int)$a['gift_id']<=>(int)$b['gift_id']);foreach($bonuses as$bonus){$cursor+=(int)$analysis['quotas'][(int)$bonus['gift_id']];if($roll<=$cursor)return(int)$bonus['gift_id'];}return null;
    }

    public static function fixedSequence(array $analysis): array
    {
        if(!$analysis['fixed_batch_allowed'])throw new \RuntimeException('Le plus petit lot exact dépasse la limite de '.$analysis['fixed_maximum'].' participations. Modifiez les dénominateurs ou utilisez le mode aléatoire.');$items=array_fill(0,(int)$analysis['base_units'],null);foreach($analysis['quotas']as$giftId=>$quota)for($i=0;$i<$quota;$i++)$items[]=(int)$giftId;for($i=count($items)-1;$i>0;$i--){$j=random_int(0,$i);[$items[$i],$items[$j]]=[$items[$j],$items[$i]];}return$items;
    }

    private static function gcd(int $a,int $b): int{$a=abs($a);$b=abs($b);if($a===0)return$b?:1;while($b!==0){[$a,$b]=[$b,$a%$b];}return$a?:1;}
    private static function lcm(int $a,int $b,int $maximum): int{$reduced=intdiv($a,self::gcd($a,$b));if($reduced>intdiv($maximum,$b))throw new \RuntimeException('Les dénominateurs produisent une échelle de probabilité trop grande.');return$reduced*$b;}
}
