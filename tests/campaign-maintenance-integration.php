<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\Config;
use App\Database\Connection;
use App\Services\AuditService;
use App\Services\CampaignResetService;
use App\Services\CampaignLockService;
use App\Services\LocationService;
use App\Services\PhoneNormalizer;
use App\Services\SafeDeletionService;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;

function maintenanceAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function operationalFixture(PDO $pdo, int $giftId, int $locationId, string $phone): void
{
    $pdo->prepare('INSERT INTO participants (full_name,phone_original,phone_normalized,created_at,updated_at) VALUES (?,?,?,NOW(),NOW())')->execute(['Reset Test',$phone,$phone]);
    $participantId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO participations (participant_id,phone_normalized,status,location_id,reserved_at,completed_at,created_at,updated_at) VALUES (?,?,'completed',?,NOW(),NOW(),NOW(),NOW())")->execute([$participantId,$phone,$locationId]);
    $participationId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO spins (participant_id,participation_id,location_id,gift_id,result,distribution_mode,created_at) VALUES (?,?,?,?,'winner','random_probability',NOW())")->execute([$participantId,$participationId,$locationId,$giftId]);
    $spinId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO winners (spin_id,participant_id,gift_id,location_id,reference_code,status,won_at,created_at,updated_at) VALUES (?,?,?,?,?,'won',NOW(),NOW(),NOW())")->execute([$spinId,$participantId,$giftId,$locationId,'TEST-'.bin2hex(random_bytes(5))]);
    $pdo->prepare("INSERT INTO spin_awards (spin_id,gift_id,quantity,collection_status,created_at,updated_at) VALUES (?,?,1,'pending',NOW(),NOW())")->execute([$spinId,$giftId]);
    $pdo->prepare("INSERT INTO fixed_batches (location_id,batch_number,batch_length,configuration_snapshot,status,created_at,updated_at) VALUES (?,1,1,?,'completed',NOW(),NOW())")->execute([$locationId,json_encode(['guaranteed_gift_id'=>$giftId],JSON_THROW_ON_ERROR)]);
    $batchId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO fixed_batch_positions (batch_id,position_number,outcome,gift_id,spin_id,consumed_at,created_at) VALUES (?,1,'bonus',?,?,NOW(),NOW())")->execute([$batchId,$giftId,$spinId]);
    $pdo->prepare('INSERT INTO gift_daily_stock (gift_id,location_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,CURRENT_DATE,2,1,NOW(),NOW())')->execute([$giftId,$locationId]);
}

if (($argv[1] ?? '') === '--reset-worker') {
    try {
        $worker=new PDO('mysql:host='.Config::get('database.host').';port='.Config::get('database.port','3306').';dbname='.(string)$argv[2].';charset='.Config::get('database.charset','utf8mb4'),(string)Config::get('database.user'),(string)Config::get('database.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        (new CampaignResetService($worker,new AuditService($worker)))->reset();
        fwrite(STDOUT,"success\n");
    } catch(Throwable $e) {fwrite(STDERR,$e->getMessage()."\n");exit(1);}
    exit;
}

try{$control=Connection::get();}catch(Throwable $e){fwrite(STDERR,"MariaDB unavailable: ".$e->getMessage()."\n");exit(2);}
$database='rafiaa_codex_maintenance_'.getmypid();
if(!preg_match('/^[a-z0-9_]+$/',$database))throw new RuntimeException('Unsafe temporary database name.');
$control->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failure=null;
try {
    $pdo=new PDO('mysql:host='.Config::get('database.host').';port='.Config::get('database.port','3306').';dbname='.$database.';charset='.Config::get('database.charset','utf8mb4'),(string)Config::get('database.user'),(string)Config::get('database.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec((string)file_get_contents(BASE_PATH.'/database/schema.sql'));
    $pdo->exec((string)file_get_contents(BASE_PATH.'/database/seed.sql'));
    $audit=new AuditService($pdo);
    $giftId=(int)$pdo->query('SELECT id FROM gifts WHERE is_no_prize=0 ORDER BY id LIMIT 1')->fetchColumn();
    $location=$pdo->query('SELECT id,web_link_code FROM locations ORDER BY id LIMIT 1')->fetch();
    $locationId=(int)$location['id'];
    $pdo->exec("INSERT INTO admins(name,email,password_hash,role,active,created_at,updated_at) VALUES('Test','maintenance@example.test','x','super_admin',1,NOW(),NOW())");
    $pdo->exec("INSERT INTO devices(device_uuid,name,active,created_at,updated_at) VALUES('maintenance-device','Test',1,NOW(),NOW())");
    operationalFixture($pdo,$giftId,$locationId,'212600000001');

    $preserved=[
        'gifts'=>(int)$pdo->query('SELECT COUNT(*) FROM gifts')->fetchColumn(),
        'locations'=>(int)$pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn(),
        'rules'=>(int)$pdo->query('SELECT COUNT(*) FROM gift_probability_rules')->fetchColumn(),
        'admins'=>(int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn(),
        'devices'=>(int)$pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn(),
        'code'=>(string)$location['web_link_code'],
    ];
    $reset=new CampaignResetService($pdo,$audit);
    $preview=$reset->preview();
    maintenanceAssert($preview['participants']===1&&$preview['spins']===1&&$preview['winners']===1&&$preview['fixed_batches']===1,'Reset preview counts are incorrect.');
    $deleted=$reset->reset();
    foreach(['receipts','spin_awards','fixed_batch_positions','fixed_batches','winners','spins','participations','participants','gift_daily_stock']as$table)maintenanceAssert((int)$pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn()===0,"{$table} was not cleared.");
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM gifts')->fetchColumn()===$preserved['gifts'],'Gifts were not preserved.');
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn()===$preserved['locations'],'Locations were not preserved.');
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM gift_probability_rules')->fetchColumn()===$preserved['rules'],'Probability rules were not preserved.');
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn()===$preserved['admins'],'Admins were not preserved.');
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn()===$preserved['devices'],'Devices were not preserved.');
    maintenanceAssert((string)$pdo->query('SELECT web_link_code FROM locations WHERE id='.$locationId)->fetchColumn()===$preserved['code'],'Location code changed.');
    maintenanceAssert((new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->checkPhone('0600000001')['eligible'],'Reset phone did not become eligible.');
    maintenanceAssert($deleted===$preview,'Committed reset counts do not match the locked preview.');

    operationalFixture($pdo,$giftId,$locationId,'212600000002');
    $before=(new CampaignResetService($pdo,$audit))->preview();
    try {
        (new CampaignResetService($pdo,$audit,static function(string $table):void{if($table==='spins')throw new RuntimeException('simulated failure');}))->reset();
        throw new RuntimeException('Simulated reset failure did not fail.');
    } catch (RuntimeException $e) {
        maintenanceAssert($e->getMessage()==='simulated failure','Unexpected rollback test exception.');
    }
    maintenanceAssert((new CampaignResetService($pdo,$audit))->preview()===$before,'Failed reset did not roll back completely.');
    $pdo->beginTransaction();CampaignLockService::acquire($pdo);
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--reset-worker',$database],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Unable to start reset concurrency worker.');fclose($pipes[0]);
    usleep(250000);maintenanceAssert(proc_get_status($process)['running'],'Reset did not wait for the shared spin/reset lock.');
    $pdo->commit();$workerOutput=trim((string)stream_get_contents($pipes[1]));$workerError=trim((string)stream_get_contents($pipes[2]));fclose($pipes[1]);fclose($pipes[2]);$workerExit=proc_close($process);
    maintenanceAssert($workerExit===0&&$workerOutput==='success'&&$workerError==='','Concurrent reset worker failed: '.$workerError);
    maintenanceAssert((int)$pdo->query('SELECT COUNT(*) FROM spins')->fetchColumn()===0,'Serialized reset did not clear operational data.');

    $remove=new SafeDeletionService($pdo,$audit);
    $pdo->exec("INSERT INTO gifts(name,probability_weight,is_no_prize,active,display_order,created_at,updated_at) VALUES('Temporary',1,0,0,99,NOW(),NOW())");
    $temporaryGift=(int)$pdo->lastInsertId();
    maintenanceAssert($remove->removeGift($temporaryGift)['mode']==='delete','Dependency-free gift was not permanently deleted.');
    maintenanceAssert(!(bool)$pdo->query('SELECT COUNT(*) FROM gifts WHERE id='.$temporaryGift)->fetchColumn(),'Permanently deleted gift remains.');
    try{$remove->removeGift($giftId);throw new RuntimeException('Active gift deletion was accepted.');}catch(RuntimeException $e){maintenanceAssert(str_contains($e->getMessage(),'actif'),'Unexpected active gift error.');}

    $pdo->exec("INSERT INTO gifts(name,probability_weight,is_no_prize,active,display_order,created_at,updated_at) VALUES('Pending batch gift',1,0,0,100,NOW(),NOW())");
    $pendingGift=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO fixed_batches(location_id,batch_number,batch_length,configuration_snapshot,status,created_at,updated_at) VALUES (?,1,1,?,'active',NOW(),NOW())")->execute([$locationId,json_encode(['guaranteed_gift_id'=>$pendingGift],JSON_THROW_ON_ERROR)]);
    $pendingBatch=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO fixed_batch_positions(batch_id,position_number,outcome,gift_id,created_at) VALUES (?,1,'bonus',?,NOW())")->execute([$pendingBatch,$pendingGift]);
    try{$remove->removeGift($pendingGift);throw new RuntimeException('Gift with an unfinished batch was removed.');}catch(RuntimeException $e){maintenanceAssert(str_contains($e->getMessage(),'lot de tirage actif'),'Unexpected pending-batch error.');}
    $pdo->prepare('DELETE FROM fixed_batch_positions WHERE batch_id=?')->execute([$pendingBatch]);$pdo->prepare('DELETE FROM fixed_batches WHERE id=?')->execute([$pendingBatch]);
    $remove->removeGift($pendingGift);

    operationalFixture($pdo,$giftId,$locationId,'212600000003');
    $pdo->prepare('UPDATE gifts SET active=0 WHERE id=?')->execute([$giftId]);
    maintenanceAssert($remove->removeGift($giftId)['mode']==='archive','Historical gift was not archived.');
    maintenanceAssert((bool)$pdo->query('SELECT deleted_at IS NOT NULL FROM gifts WHERE id='.$giftId)->fetchColumn(),'Archived gift is missing deleted_at.');

    $pdo->exec("INSERT INTO locations(name,slug,web_link_code,active,created_at,updated_at) VALUES('Temporary','temporary','temporary-location-code-1234',0,NOW(),NOW())");
    $temporaryLocation=(int)$pdo->lastInsertId();
    maintenanceAssert($remove->removeLocation($temporaryLocation)['mode']==='delete','Dependency-free location was not permanently deleted.');
    $pdo->prepare('UPDATE locations SET active=0 WHERE id=?')->execute([$locationId]);
    maintenanceAssert($remove->removeLocation($locationId)['mode']==='archive','Historical location was not archived.');
    try{(new LocationService($pdo,new SettingService($pdo)))->resolveCode($preserved['code']);throw new RuntimeException('Archived location code resolved.');}catch(SpinException $e){maintenanceAssert($e->errorCode==='LOCATION_NOT_FOUND','Archived location returned the wrong API error.');}
    maintenanceAssert((int)$pdo->query("SELECT COUNT(*) FROM admin_audit_logs WHERE action IN ('campaign_data_reset','gift_removed','location_removed')")->fetchColumn()>=4,'Maintenance audit records are missing.');
    fwrite(STDOUT,"Campaign maintenance MariaDB integration tests passed.\n");
} catch(Throwable $e) {$failure=$e;} finally {$control->exec("DROP DATABASE IF EXISTS `{$database}`");}
if($failure!==null){fwrite(STDERR,$failure::class.': '.$failure->getMessage()."\n".$failure->getTraceAsString()."\n");exit(1);}
