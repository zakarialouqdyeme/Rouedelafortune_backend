<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Database\Connection;
use App\Config\Config;
use App\Services\AuditService;
use App\Services\CampaignResetService;
use App\Services\GiftProbabilityService;
use App\Services\FixedBatchService;
use App\Services\PhoneNormalizer;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;

function fqAssert(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
function fqPdo(string $database): PDO
{
    $pdo=new PDO('mysql:host='.Config::get('database.host').';port='.Config::get('database.port','3306').';dbname='.$database.';charset='.Config::get('database.charset','utf8mb4'),(string)Config::get('database.user'),(string)Config::get('database.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('SET time_zone='.$pdo->quote((new DateTimeImmutable())->format('P')));return$pdo;
}
function fqReceipt(PDO $pdo,int $locationId,string $phone): string
{
    $token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$normalized=(new PhoneNormalizer())->normalize($phone);
    $pdo->prepare("INSERT INTO receipts(public_id,token_hash,private_path,mime_type,file_size,phone_normalized,location_id,status,expires_at,uploaded_at) VALUES (?,?,?,?,?,?,?,'pending',DATE_ADD(NOW(),INTERVAL 15 MINUTE),NOW())")->execute([bin2hex(random_bytes(16)),hash('sha256',$token),bin2hex(random_bytes(24)).'.png','image/png',1,$normalized,$locationId]);return$token;
}
function fqSpin(PDO $pdo,int $locationId,string $phone): array
{
    return(new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->spin('Fixed Quota Test',$phone,null,'127.0.0.1','fixed-quota-integrity',$locationId,null,fqReceipt($pdo,$locationId,$phone));
}
function fqRules(PDO $pdo,int $defaultId,int $capId,int $vestId,int $capNumerator=1,int $vestNumerator=1): array
{
    $input=[];foreach($pdo->query('SELECT id FROM gifts WHERE deleted_at IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)as$id)$input[(int)$id]=['role'=>'disabled','numerator'=>0,'denominator'=>1];
    $input[$defaultId]=['role'=>'guaranteed','numerator'=>0,'denominator'=>1,'active'=>'1'];
    $input[$capId]=['role'=>'bonus','numerator'=>$capNumerator,'denominator'=>20,'active'=>'1'];
    $input[$vestId]=['role'=>'bonus','numerator'=>$vestNumerator,'denominator'=>20,'active'=>'1'];return$input;
}
function fqSave(PDO $pdo,?int $locationId,array $rules,bool $inherit=false): array
{
    $pdo->beginTransaction();try{$result=(new GiftProbabilityService($pdo,new SettingService($pdo)))->save($locationId,$rules,$inherit);$pdo->commit();return$result;}catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
function fqBatch(PDO $pdo,int $locationId,string $status='active'): array|false
{
    $stmt=$pdo->prepare('SELECT * FROM fixed_batches WHERE location_id=? AND status=? ORDER BY batch_number DESC LIMIT 1');$stmt->execute([$locationId,$status]);return$stmt->fetch();
}
function fqCounts(PDO $pdo,int $batchId): array
{
    $stmt=$pdo->prepare("SELECT COALESCE(p.gift_id,JSON_UNQUOTE(JSON_EXTRACT(b.configuration_snapshot,'$.guaranteed_gift_id'))) gift_id,COUNT(*) total FROM fixed_batch_positions p JOIN fixed_batches b ON b.id=p.batch_id WHERE p.batch_id=? GROUP BY gift_id ORDER BY gift_id");$stmt->execute([$batchId]);$counts=[];foreach($stmt->fetchAll()as$row)$counts[(int)$row['gift_id']]=(int)$row['total'];return$counts;
}

if(($argv[1]??'')==='--worker'){
    try{$pdo=fqPdo((string)$argv[2]);$result=fqSpin($pdo,(int)$argv[3],(string)$argv[4]);fwrite(STDOUT,(string)$result['spin_id']);}catch(Throwable$e){fwrite(STDERR,$e->getMessage());exit(1);}exit;
}

try{$control=Connection::get();}catch(Throwable$e){fwrite(STDERR,"MariaDB unavailable: {$e->getMessage()}\n");exit(2);}
$database='rafiaa_codex_fixed_quota_'.getmypid();if(!preg_match('/^[a-z0-9_]+$/',$database))throw new RuntimeException('Unsafe temporary database name.');
$control->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$failure=null;
try{
    $pdo=fqPdo($database);$pdo->exec((string)file_get_contents(BASE_PATH.'/database/schema.sql'));$pdo->exec((string)file_get_contents(BASE_PATH.'/database/seed.sql'));
    $giftIds=array_map('intval',$pdo->query('SELECT id FROM gifts WHERE is_no_prize=0 ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN));[$defaultId,$capId,$vestId]=$giftIds;
    $locations=$pdo->query('SELECT id FROM locations ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);[$globalLocation,$localLocation,$otherLocation]=array_map('intval',$locations);
    $pdo->exec("UPDATE settings SET setting_value='1' WHERE setting_key IN ('campaign_active','prize_system_configured')");$pdo->exec("UPDATE settings SET setting_value='fixed_quota' WHERE setting_key='campaign_prize_mode'");
    $stock=$pdo->prepare('INSERT INTO gift_daily_stock(gift_id,location_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,CURRENT_DATE,500,500,NOW(),NOW())');foreach($locations as$locationId)foreach($giftIds as$giftId)$stock->execute([$giftId,$locationId]);

    $rules=fqRules($pdo,$defaultId,$capId,$vestId);$globalSave=fqSave($pdo,null,$rules);fqAssert($globalSave['scale']===20&&$globalSave['base_units']===18,'Global 18/1/1 analysis failed.');
    $localSave=fqSave($pdo,$localLocation,$rules);fqAssert($localSave['scale']===20&&$localSave['base_units']===18,'Location 18/1/1 analysis failed.');
    $version=(int)$pdo->query("SELECT setting_value FROM settings WHERE setting_key='gift_probability_config_version'")->fetchColumn();$same=fqSave($pdo,$localLocation,$rules);fqAssert($same['changed']===false&&(int)$same['version']===$version,'Unchanged local save bumped the configuration version.');

    $counts=[$defaultId=>0,$capId=>0,$vestId=>0];$firstBatchId=0;$beforeTotal=(int)$pdo->query("SELECT SUM(remaining_stock) FROM gift_daily_stock WHERE location_id={$localLocation} AND stock_date=CURRENT_DATE")->fetchColumn();
    for($i=0;$i<20;$i++){$result=fqSpin($pdo,$localLocation,sprintf('061100%04d',$i));fqAssert(count($result['awards'])===1&&(int)$result['awards'][0]['quantity']===1,'A successful spin did not produce exactly one gift.');$counts[(int)$result['gift']['id']]++;if($i===0)$firstBatchId=(int)fqBatch($pdo,$localLocation)['id'];}
    fqAssert($counts===[$defaultId=>18,$capId=>1,$vestId=>1],'Location batch did not complete with 18/1/1.');fqAssert(fqCounts($pdo,$firstBatchId)===$counts,'Persisted position quotas differ from awarded 18/1/1 quotas.');
    fqAssert((int)$pdo->query("SELECT COUNT(*) FROM fixed_batch_positions WHERE batch_id={$firstBatchId} AND gift_id IS NULL")->fetchColumn()===0,'A newly generated position has no gift ID.');
    $afterTotal=(int)$pdo->query("SELECT SUM(remaining_stock) FROM gift_daily_stock WHERE location_id={$localLocation} AND stock_date=CURRENT_DATE")->fetchColumn();fqAssert($beforeTotal-$afterTotal===20,'Twenty spins did not deduct exactly twenty stock units.');

    $secondCounts=[$defaultId=>0,$capId=>0,$vestId=>0];for($i=0;$i<20;$i++){$result=fqSpin($pdo,$localLocation,sprintf('061200%04d',$i));$secondCounts[(int)$result['gift']['id']]++;}fqAssert($secondCounts===$counts,'Second completed batch did not preserve 18/1/1.');

    // A location inheriting global rules starts a frozen batch. Midnight must not
    // replace it, while a changed local configuration must block it until reset.
    for($i=0;$i<4;$i++)fqSpin($pdo,$globalLocation,sprintf('062100%04d',$i));$frozen=fqBatch($pdo,$globalLocation);$frozenId=(int)$frozen['id'];$frozenVersion=(int)$frozen['configuration_version'];
    $pdo->prepare('UPDATE fixed_batches SET created_at=DATE_SUB(NOW(),INTERVAL 1 DAY) WHERE id=?')->execute([$frozenId]);fqSpin($pdo,$globalLocation,'0621999999');fqAssert((int)fqBatch($pdo,$globalLocation)['id']===$frozenId,'Crossing midnight replaced an unfinished batch.');
    $changedRules=fqRules($pdo,$defaultId,$capId,$vestId,2,1);$changed=fqSave($pdo,$globalLocation,$changedRules);fqAssert($changed['changed']===true&&(int)$changed['version']>$frozenVersion,'Changed local configuration did not advance its version.');
    try{fqSpin($pdo,$globalLocation,'0621000005');throw new RuntimeException('Incompatible frozen batch was consumed.');}catch(SpinException$e){fqAssert($e->errorCode==='FIXED_BATCH_RESET_REQUIRED','Changed configuration returned the wrong batch error.');}
    $reset=(new FixedBatchService($pdo,new SettingService($pdo),new AuditService($pdo)))->reset($globalLocation);fqAssert($reset['reset']===true&&(string)$pdo->query('SELECT status FROM fixed_batches WHERE id='.$frozenId)->fetchColumn()==='cancelled','Manual reset did not supersede the frozen batch.');fqAssert(fqCounts($pdo,$frozenId)===[$defaultId=>18,$capId=>1,$vestId=>1],'Manual reset mutated persisted frozen quotas.');
    for($i=0;$i<20;$i++)fqSpin($pdo,$globalLocation,sprintf('062200%04d',$i));$newBatch=fqBatch($pdo,$globalLocation,'completed');fqAssert(fqCounts($pdo,(int)$newBatch['id'])===[$defaultId=>17,$capId=>2,$vestId=>1],'New batch did not adopt changed 17/2/1 local quotas.');

    // Simultaneous locations must keep independent batches and stock.
    $otherBefore=(int)$pdo->query("SELECT SUM(remaining_stock) FROM gift_daily_stock WHERE location_id={$otherLocation} AND stock_date=CURRENT_DATE")->fetchColumn();fqSpin($pdo,$localLocation,'0631000001');fqAssert((int)$pdo->query("SELECT SUM(remaining_stock) FROM gift_daily_stock WHERE location_id={$otherLocation} AND stock_date=CURRENT_DATE")->fetchColumn()===$otherBefore,'A spin changed another location stock.');fqSpin($pdo,$otherLocation,'0631000002');fqAssert((int)fqBatch($pdo,$otherLocation)['location_id']===$otherLocation,'Another location reused the wrong batch.');

    // Cancellation is historical/custody state only: it neither restores stock
    // nor releases the already consumed fixed position.
    $special=$pdo->query("SELECT w.id,w.spin_id,s.location_id,sa.gift_id,st.remaining_stock,p.id position_id FROM winners w JOIN spins s ON s.id=w.spin_id JOIN spin_awards sa ON sa.spin_id=s.id JOIN fixed_batch_positions p ON p.spin_id=s.id JOIN gift_daily_stock st ON st.location_id=s.location_id AND st.gift_id=sa.gift_id AND st.stock_date=CURRENT_DATE WHERE s.location_id={$localLocation} AND sa.gift_id={$capId} ORDER BY w.id LIMIT 1")->fetch();
    $pdo->prepare("UPDATE winners SET status='cancelled',cancelled_at=NOW(),updated_at=NOW() WHERE id=?")->execute([$special['id']]);$pdo->prepare("UPDATE spin_awards SET collection_status='cancelled',updated_at=NOW() WHERE spin_id=?")->execute([$special['spin_id']]);
    fqAssert((int)$pdo->query('SELECT COUNT(*) FROM fixed_batch_positions WHERE id='.(int)$special['position_id']." AND spin_id=".(int)$special['spin_id'].' AND consumed_at IS NOT NULL')->fetchColumn()===1,'Special cancellation released its fixed position.');fqAssert((int)$pdo->query('SELECT remaining_stock FROM gift_daily_stock WHERE location_id='.(int)$special['location_id'].' AND gift_id='.(int)$special['gift_id'].' AND stock_date=CURRENT_DATE')->fetchColumn()===(int)$special['remaining_stock'],'Special cancellation restored stock unexpectedly.');
    $defaultWinner=$pdo->query("SELECT w.id,w.spin_id,p.id position_id FROM winners w JOIN spins s ON s.id=w.spin_id JOIN fixed_batch_positions p ON p.spin_id=s.id WHERE s.location_id={$localLocation} AND s.gift_id={$defaultId} ORDER BY w.id LIMIT 1")->fetch();$pdo->prepare("UPDATE winners SET status='cancelled',cancelled_at=NOW(),updated_at=NOW() WHERE id=?")->execute([$defaultWinner['id']]);fqAssert((int)$pdo->query('SELECT COUNT(*) FROM fixed_batch_positions WHERE id='.(int)$defaultWinner['position_id'].' AND consumed_at IS NOT NULL')->fetchColumn()===1,'Default cancellation released its fixed position.');

    try{(new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->spin('No Receipt','0641000001',null,'127.0.0.1','fixed-quota-integrity',$localLocation);throw new RuntimeException('Receipt-free spin was accepted.');}catch(SpinException$e){fqAssert($e->errorCode==='RECEIPT_REQUIRED','Unexpected missing-receipt error.');}

    // Two separate PHP processes must serialize and consume distinct positions.
    $workers=[];foreach(['0642000001','0642000002']as$phone){$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--worker',$database,(string)$localLocation,$phone],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);fqAssert(is_resource($process),'Unable to start concurrent worker.');fclose($pipes[0]);$workers[]=[$process,$pipes];}
    $spinIds=[];foreach($workers as[$process,$pipes]){$out=trim((string)stream_get_contents($pipes[1]));$err=trim((string)stream_get_contents($pipes[2]));fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);fqAssert($exit===0&&$err===''&&ctype_digit($out),'Concurrent worker failed: '.$err);$spinIds[]=(int)$out;}fqAssert(count(array_unique($spinIds))===2,'Concurrent requests produced duplicate spin IDs.');$placeholders=implode(',',array_fill(0,2,'?'));$stmt=$pdo->prepare("SELECT COUNT(DISTINCT id) FROM fixed_batch_positions WHERE spin_id IN ({$placeholders})");$stmt->execute($spinIds);fqAssert((int)$stmt->fetchColumn()===2,'Concurrent requests reused a fixed position.');

    // Force the next frozen gift out of stock; the request must not consume its
    // receipt, phone, or position, and replenishment must resume that position.
    $batch=fqBatch($pdo,$localLocation);$next=$pdo->query('SELECT p.id,p.gift_id FROM fixed_batch_positions p WHERE p.batch_id='.(int)$batch['id'].' AND p.consumed_at IS NULL ORDER BY p.position_number LIMIT 1')->fetch();$pdo->prepare('UPDATE gift_daily_stock SET remaining_stock=0 WHERE location_id=? AND gift_id=? AND stock_date=CURRENT_DATE')->execute([$localLocation,$next['gift_id']]);$blockedPhone='0643000001';$token=fqReceipt($pdo,$localLocation,$blockedPhone);
    try{(new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->spin('Blocked Stock',$blockedPhone,null,'127.0.0.1','fixed-quota-integrity',$localLocation,null,$token);throw new RuntimeException('Exhausted frozen gift was awarded.');}catch(SpinException$e){fqAssert($e->errorCode==='INVENTORY_UNAVAILABLE','Unexpected exhausted-stock error.');}
    fqAssert((int)$pdo->query('SELECT COUNT(*) FROM fixed_batch_positions WHERE id='.(int)$next['id'].' AND consumed_at IS NULL')->fetchColumn()===1,'Stock exhaustion consumed the fixed position.');$pdo->prepare('UPDATE gift_daily_stock SET initial_stock=500,remaining_stock=500 WHERE location_id=? AND gift_id=? AND stock_date=CURRENT_DATE')->execute([$localLocation,$next['gift_id']]);$resumed=(new SpinService($pdo,new SettingService($pdo),new PhoneNormalizer()))->spin('Blocked Stock',$blockedPhone,null,'127.0.0.1','fixed-quota-integrity',$localLocation,null,$token);fqAssert((int)$resumed['gift']['id']===(int)$next['gift_id'],'Replenishment did not resume the frozen position.');

    // Deliberately introduce a second active batch. The engine must fail closed
    // and leave both historical records untouched for controlled remediation.
    $active=fqBatch($pdo,$localLocation);$pdo->prepare("INSERT INTO fixed_batches(location_id,batch_number,configuration_version,batch_length,configuration_snapshot,status,created_at,updated_at) VALUES (?,?,?,1,?,'active',NOW(),NOW())")->execute([$localLocation,9999,$active['configuration_version'],json_encode(['guaranteed_gift_id'=>$defaultId,'source'=>'conflict-test'],JSON_THROW_ON_ERROR)]);$conflictId=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO fixed_batch_positions(batch_id,position_number,outcome,gift_id,created_at) VALUES (?,1,'base',?,NOW())")->execute([$conflictId,$defaultId]);
    try{fqSpin($pdo,$localLocation,'0644000001');throw new RuntimeException('Multiple active batches were consumed.');}catch(SpinException$e){fqAssert($e->errorCode==='FIXED_BATCH_STATE_CONFLICT','Multiple active batches did not fail closed.');}fqAssert((int)$pdo->query("SELECT COUNT(*) FROM fixed_batches WHERE location_id={$localLocation} AND status='active'")->fetchColumn()===2,'Conflict handling rewrote active history.');$pdo->prepare("UPDATE fixed_batches SET status='cancelled',updated_at=NOW() WHERE id=?")->execute([$conflictId]);

    $rulesBefore=(int)$pdo->query('SELECT COUNT(*) FROM gift_probability_rules')->fetchColumn();$reset=(new CampaignResetService($pdo,new AuditService($pdo)))->reset();fqAssert($reset['fixed_batches']>0&&(int)$pdo->query('SELECT COUNT(*) FROM fixed_batches')->fetchColumn()===0,'Campaign reset did not clear fixed batches.');fqAssert((int)$pdo->query('SELECT COUNT(*) FROM gift_probability_rules')->fetchColumn()===$rulesBefore,'Campaign reset removed probability configuration.');
    fwrite(STDOUT,"Fixed-quota integrity integration tests passed (18/1/1 global/local, two batches, switch/save/change, freeze, locations, midnight, cancellations, concurrency/restart, stock, receipts, reset).\n");
}catch(Throwable$e){$failure=$e;}finally{$control->exec("DROP DATABASE IF EXISTS `{$database}`");}
if($failure){fwrite(STDERR,$failure::class.': '.$failure->getMessage()."\n".$failure->getTraceAsString()."\n");exit(1);}
