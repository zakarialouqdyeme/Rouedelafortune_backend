<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\Config;
use App\Database\Connection;
use App\Repositories\WinnerRepository;
use App\Services\AuditService;
use App\Services\FixedBatchService;
use App\Services\PhoneNormalizer;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;
function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertSingleGiftResponse(array $result, int $giftId): void
{
    assertSameValue('winner', $result['result'], 'Spin must be a winner.');
    assertSameValue($giftId, (int) $result['gift']['id'], 'Wheel gift mismatch.');
    assertSameValue(1, count($result['awards']), 'A spin must return exactly one award.');
    assertSameValue($giftId, (int) $result['awards'][0]['gift_id'], 'Award must match the wheel gift.');
    assertSameValue(1, (int) $result['awards'][0]['quantity'], 'Award quantity must be one.');
    if (empty($result['winner']['reference_code'])) {
        throw new RuntimeException('A winning spin must return one winner reference.');
    }
}

function receiptToken(PDO $pdo,int $locationId,string $phone): string
{
    $token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$normalized=(new PhoneNormalizer())->normalize($phone);
    $pdo->prepare("INSERT INTO receipts(public_id,token_hash,private_path,mime_type,file_size,phone_normalized,location_id,status,expires_at,uploaded_at) VALUES (?,?,?,?,?,?,?,'pending',DATE_ADD(NOW(),INTERVAL 15 MINUTE),NOW())")->execute([bin2hex(random_bytes(16)),hash('sha256',$token),bin2hex(random_bytes(24)).'.png','image/png',1,$normalized,$locationId]);return$token;
}

if (($argv[1] ?? '') === '--worker') {
    try {
        $workerPdo = new PDO(
            'mysql:host=' . Config::get('database.host') . ';port=' . Config::get('database.port', '3306') . ';dbname=' . (string) $argv[2] . ';charset=' . Config::get('database.charset', 'utf8mb4'),
            (string) Config::get('database.user'),
            (string) Config::get('database.password'),
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
        );
        $workerPdo->exec('SET time_zone=' . $workerPdo->quote((new DateTimeImmutable())->format('P')));
        $workerLocation=$workerPdo->prepare('SELECT id FROM locations WHERE web_link_code=?');$workerLocation->execute([(string)$argv[3]]);$workerLocationId=(int)$workerLocation->fetchColumn();$token=receiptToken($workerPdo,$workerLocationId,(string)$argv[4]);
        (new SpinService($workerPdo,new SettingService($workerPdo),new PhoneNormalizer()))->spin('Concurrent Test',(string)$argv[4],null,'127.0.0.1','single-gift-concurrency',null,(string)$argv[3],$token);
        fwrite(STDOUT,"success\n");
    } catch (SpinException $e) {
        fwrite(STDOUT,$e->errorCode."\n");
    }
    exit;
}

try{$control=Connection::get();}catch(Throwable $e){fwrite(STDERR,"MariaDB unavailable: ".$e->getMessage()."\n");exit(2);}
$database = 'rafiaa_codex_single_gift_' . getmypid();
if (!preg_match('/^[a-z0-9_]+$/', $database)) {
    throw new RuntimeException('Unsafe temporary database name.');
}

$control->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failure = null;
try {
    $pdo = new PDO(
        'mysql:host=' . Config::get('database.host') . ';port=' . Config::get('database.port', '3306') . ';dbname=' . $database . ';charset=' . Config::get('database.charset', 'utf8mb4'),
        (string) Config::get('database.user'),
        (string) Config::get('database.password'),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
    );
    $pdo->exec('SET time_zone=' . $pdo->quote((new DateTimeImmutable())->format('P')));
    $pdo->exec((string) file_get_contents(BASE_PATH . '/database/schema.sql'));
    $pdo->exec((string) file_get_contents(BASE_PATH . '/database/seed.sql'));

    $physical = $pdo->query('SELECT id FROM gifts WHERE is_no_prize=0 ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
    if (count($physical) !== 3) throw new RuntimeException('Three physical gifts are required for this test.');
    [$defaultId, $mugId, $airpodsId] = array_map('intval', $physical);
    $locations = $pdo->query('SELECT id,web_link_code FROM locations ORDER BY id LIMIT 2')->fetchAll();
    [$firstLocation, $secondLocation] = $locations;

    $pdo->exec("UPDATE settings SET setting_value='1' WHERE setting_key IN ('campaign_active','prize_system_configured')");
    $pdo->exec("UPDATE settings SET setting_value='random_probability' WHERE setting_key='campaign_prize_mode'");
    $stock = $pdo->prepare('INSERT INTO gift_daily_stock (gift_id,location_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,CURRENT_DATE,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE initial_stock=VALUES(initial_stock),remaining_stock=VALUES(remaining_stock),updated_at=NOW()');
    foreach ($locations as $location) foreach ([$defaultId,$mugId,$airpodsId] as $giftId) $stock->execute([$giftId,$location['id'],100,100]);

    $configure = static function (PDO $pdo, int $defaultId, array $specials): void {
        $pdo->exec('DELETE FROM gift_probability_rules WHERE location_id IS NULL');
        $insert = $pdo->prepare('INSERT INTO gift_probability_rules (location_id,gift_id,campaign_role,numerator,denominator,active,created_at,updated_at) VALUES (NULL,?,?,?,?,1,NOW(),NOW())');
        $insert->execute([$defaultId,'guaranteed',0,1]);
        foreach ($specials as $giftId => [$numerator,$denominator]) $insert->execute([(int)$giftId,'bonus',$numerator,$denominator]);
        $pdo->exec("UPDATE settings SET setting_value=CAST(setting_value AS UNSIGNED)+1 WHERE setting_key='gift_probability_config_version'");
    };
    $spin = static function (PDO $pdo, array $location, string $phone): array {
        return (new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->spin('Integration Test',$phone,null,'127.0.0.1','single-gift-integration',null,$location['web_link_code'],receiptToken($pdo,(int)$location['id'],$phone));
    };
    $remaining = static function (PDO $pdo, int $locationId, int $giftId): int {
        $stmt=$pdo->prepare('SELECT remaining_stock FROM gift_daily_stock WHERE location_id=? AND gift_id=? AND stock_date=CURRENT_DATE');$stmt->execute([$locationId,$giftId]);return(int)$stmt->fetchColumn();
    };
    $assertStoredAward = static function (PDO $pdo, int $spinId, int $giftId): void {
        $stmt=$pdo->prepare('SELECT gift_id,quantity FROM spin_awards WHERE spin_id=?');$stmt->execute([$spinId]);$rows=$stmt->fetchAll();assertSameValue(1,count($rows),'Stored spin must have exactly one award row.');assertSameValue($giftId,(int)$rows[0]['gift_id'],'Stored award gift mismatch.');assertSameValue(1,(int)$rows[0]['quantity'],'Stored award quantity mismatch.');
    };

    $configure($pdo,$defaultId,[]);
    $before=$remaining($pdo,(int)$firstLocation['id'],$defaultId);$result=$spin($pdo,$firstLocation,'0600000001');assertSingleGiftResponse($result,$defaultId);$assertStoredAward($pdo,(int)$result['spin_id'],$defaultId);assertSameValue($before-1,$remaining($pdo,(int)$firstLocation['id'],$defaultId),'Default stock must decrease by one.');

    $configure($pdo,$defaultId,[$mugId=>[1,1]]);
    $defaultBefore=$remaining($pdo,(int)$firstLocation['id'],$defaultId);$specialBefore=$remaining($pdo,(int)$firstLocation['id'],$mugId);$result=$spin($pdo,$firstLocation,'0600000002');assertSingleGiftResponse($result,$mugId);$assertStoredAward($pdo,(int)$result['spin_id'],$mugId);assertSameValue($defaultBefore,$remaining($pdo,(int)$firstLocation['id'],$defaultId),'Default stock changed for a special win.');assertSameValue($specialBefore-1,$remaining($pdo,(int)$firstLocation['id'],$mugId),'Selected special stock must decrease by one.');

    $configure($pdo,$defaultId,[$airpodsId=>[1,1]]);
    $defaultBefore=$remaining($pdo,(int)$firstLocation['id'],$defaultId);$specialBefore=$remaining($pdo,(int)$firstLocation['id'],$airpodsId);$result=$spin($pdo,$firstLocation,'0600000003');assertSingleGiftResponse($result,$airpodsId);assertSameValue($defaultBefore,$remaining($pdo,(int)$firstLocation['id'],$defaultId),'Default stock changed for an AirPods win.');assertSameValue($specialBefore-1,$remaining($pdo,(int)$firstLocation['id'],$airpodsId),'AirPods stock must decrease by one.');

    $configure($pdo,$defaultId,[$mugId=>[1,1]]);$pdo->prepare('UPDATE gift_daily_stock SET remaining_stock=0 WHERE location_id=? AND gift_id=? AND stock_date=CURRENT_DATE')->execute([$firstLocation['id'],$mugId]);
    $defaultBefore=$remaining($pdo,(int)$firstLocation['id'],$defaultId);$result=$spin($pdo,$firstLocation,'0600000004');assertSingleGiftResponse($result,$defaultId);assertSameValue($defaultBefore-1,$remaining($pdo,(int)$firstLocation['id'],$defaultId),'Unavailable random special must fall back to default.');

    $pdo->exec("UPDATE settings SET setting_value='fixed_quota' WHERE setting_key='campaign_prize_mode'");
    $blockedBatchCount=(int)$pdo->query('SELECT COUNT(*) FROM fixed_batches WHERE location_id='.(int)$firstLocation['id'])->fetchColumn();
    try{$spin($pdo,$firstLocation,'0600000005');throw new RuntimeException('Unavailable fixed special was awarded.');}catch(SpinException $e){assertSameValue('INVENTORY_UNAVAILABLE',$e->errorCode,'Unexpected fixed-stock error.');}
    assertSameValue($blockedBatchCount,(int)$pdo->query('SELECT COUNT(*) FROM fixed_batches WHERE location_id='.(int)$firstLocation['id'])->fetchColumn(),'Insufficient special stock persisted a new fixed batch.');
    $reserved=$pdo->prepare("SELECT COUNT(*) FROM participations WHERE phone_normalized='212600000005' AND status IN ('reserved','completed')");$reserved->execute();assertSameValue(0,(int)$reserved->fetchColumn(),'Failed stock check consumed phone eligibility.');
    $pdo->prepare('UPDATE gift_daily_stock SET remaining_stock=10 WHERE location_id=? AND gift_id=? AND stock_date=CURRENT_DATE')->execute([$firstLocation['id'],$mugId]);$result=$spin($pdo,$firstLocation,'0600000005');assertSingleGiftResponse($result,$mugId);$completedBatch=$pdo->query("SELECT id,status FROM fixed_batches WHERE location_id=".(int)$firstLocation['id']." ORDER BY id DESC LIMIT 1")->fetch();assertSameValue('completed',(string)$completedBatch['status'],'Replenishment did not allow a new fixed batch to start and complete.');

    $legacySnapshot=json_encode(['source'=>'legacy_fixed_quota_20','batch_length'=>1,'guaranteed_gift_id'=>$defaultId],JSON_THROW_ON_ERROR);$legacyBatchInsert=$pdo->prepare("INSERT INTO fixed_batches (location_id,batch_number,configuration_version,batch_length,configuration_snapshot,status,created_at,updated_at) VALUES (?,99,1,1,?,'active',NOW(),NOW())");$legacyBatchInsert->execute([$firstLocation['id'],$legacySnapshot]);$legacyBatchId=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO fixed_batch_positions (batch_id,position_number,outcome,gift_id,created_at) VALUES (?,1,'apron',?,NOW())")->execute([$legacyBatchId,$mugId]);try{$spin($pdo,$firstLocation,'0600000006');throw new RuntimeException('Legacy batch without a comparable fingerprint was consumed.');}catch(SpinException$e){assertSameValue('FIXED_BATCH_RESET_REQUIRED',$e->errorCode,'Legacy batch returned the wrong compatibility error.');}(new FixedBatchService($pdo,new SettingService($pdo),new AuditService($pdo)))->reset((int)$firstLocation['id']);assertSameValue('cancelled',(string)$pdo->query('SELECT status FROM fixed_batches WHERE id='.$legacyBatchId)->fetchColumn(),'Legacy fixed batch was not safely superseded.');

    $configure($pdo,$defaultId,[$mugId=>[1,20],$airpodsId=>[1,10]]);$pdo->exec("UPDATE settings SET setting_value='fixed_quota' WHERE setting_key='campaign_prize_mode'");foreach([$defaultId,$mugId,$airpodsId]as$giftId)$stock->execute([$giftId,$firstLocation['id'],100,100]);
    $counts=[$defaultId=>0,$mugId=>0,$airpodsId=>0];$activeBatchId=null;
    for($i=0;$i<20;$i++){$result=$spin($pdo,$firstLocation,sprintf('061000%04d',$i));assertSameValue(1,count($result['awards']),'Fixed spin returned multiple awards.');$counts[(int)$result['gift']['id']]++;if($i===0)$activeBatchId=(int)$pdo->query("SELECT id FROM fixed_batches WHERE status='active' ORDER BY id DESC LIMIT 1")->fetchColumn();if($i===1)assertSameValue($activeBatchId,(int)$pdo->query("SELECT id FROM fixed_batches WHERE status='active' ORDER BY id DESC LIMIT 1")->fetchColumn(),'Fixed batch did not persist.');if($i===1){$pdo->exec("UPDATE settings SET setting_value='random_probability' WHERE setting_key='campaign_prize_mode'");$spin($pdo,$firstLocation,'0620000001');$pdo->exec("UPDATE settings SET setting_value='fixed_quota' WHERE setting_key='campaign_prize_mode'");}}
    assertSameValue(17,$counts[$defaultId],'Fixed default quota mismatch.');assertSameValue(1,$counts[$mugId],'Fixed Mug quota mismatch.');assertSameValue(2,$counts[$airpodsId],'Fixed AirPods quota mismatch.');

    try{$spin($pdo,$firstLocation,'0600000001');throw new RuntimeException('Global phone uniqueness was not enforced.');}catch(SpinException $e){assertSameValue('PHONE_ALREADY_PLAYED',$e->errorCode,'Unexpected duplicate-phone error.');}
    $firstStocks=[$remaining($pdo,(int)$firstLocation['id'],$defaultId),$remaining($pdo,(int)$firstLocation['id'],$mugId),$remaining($pdo,(int)$firstLocation['id'],$airpodsId)];$spin($pdo,$secondLocation,'0630000001');assertSameValue($firstStocks,[$remaining($pdo,(int)$firstLocation['id'],$defaultId),$remaining($pdo,(int)$firstLocation['id'],$mugId),$remaining($pdo,(int)$firstLocation['id'],$airpodsId)],'A second location changed first-location stock.');

    $configure($pdo,$defaultId,[]);$pdo->exec("UPDATE settings SET setting_value='random_probability' WHERE setting_key='campaign_prize_mode'");
    $workers=[];
    for($i=0;$i<2;$i++){
        $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--worker',$database,$firstLocation['web_link_code'],'0640000001'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Unable to start concurrent spin worker.');fclose($pipes[0]);$workers[]=[$process,$pipes];
    }
    $workerResults=[];
    foreach($workers as[$process,$pipes]){$workerResults[]=trim((string)stream_get_contents($pipes[1]));$workerError=trim((string)stream_get_contents($pipes[2]));fclose($pipes[1]);fclose($pipes[2]);$exitCode=proc_close($process);if($exitCode!==0||$workerError!=='')throw new RuntimeException('Concurrent worker failed: '.$workerError);}
    sort($workerResults);assertSameValue(['PHONE_ALREADY_PLAYED','success'],$workerResults,'Concurrent duplicate spins were not serialized safely.');

    $invalidNewSpins=(int)$pdo->query("SELECT COUNT(*) FROM (SELECT s.id FROM spins s JOIN spin_awards a ON a.spin_id=s.id GROUP BY s.id HAVING COUNT(*)<>1 OR SUM(a.quantity)<>1 OR MIN(a.gift_id)<>MAX(s.gift_id) OR MAX(a.gift_id)<>MAX(s.gift_id)) invalid")->fetchColumn();assertSameValue(0,$invalidNewSpins,'A test spin violated the single-gift invariant.');
    foreach((new WinnerRepository($pdo))->allForExport([])as$exportRow){if(str_contains((string)$exportRow['awards'],' + '))throw new RuntimeException('A new CSV export row contains multiple gifts.');if(!str_ends_with((string)$exportRow['awards'],' ×1'))throw new RuntimeException('A new CSV export row does not show quantity one.');}
    fwrite(STDOUT,"Single-gift MariaDB integration tests passed.\n");
} catch (\Throwable $e) {
    $failure = $e;
} finally {
    $control->exec("DROP DATABASE IF EXISTS `{$database}`");
}
if ($failure !== null) {
    fwrite(STDERR, $failure::class . ': ' . $failure->getMessage() . "\n" . $failure->getTraceAsString() . "\n");
    exit(1);
}
