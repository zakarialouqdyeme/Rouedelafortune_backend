<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/bootstrap.php';

use App\Config\Config;
use App\Database\Connection;
use App\Services\AuditService;
use App\Services\CampaignResetService;
use App\Services\PhoneNormalizer;
use App\Services\ReceiptService;
use App\Services\ReceiptStorage;
use App\Services\SettingService;
use App\Services\SpinException;
use App\Services\SpinService;

function receiptAssert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}

try{$control=Connection::get();}catch(Throwable $e){fwrite(STDERR,"MariaDB unavailable: ".$e->getMessage()."\n");exit(2);}$database='rafiaa_codex_receipts_'.getmypid();
if(!preg_match('/^[a-z0-9_]+$/',$database))throw new RuntimeException('Unsafe temporary database name.');
$control->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$failure=null;$fixture=null;
try{
    $pdo=new PDO('mysql:host='.Config::get('database.host').';port='.Config::get('database.port','3306').';dbname='.$database.';charset='.Config::get('database.charset','utf8mb4'),(string)Config::get('database.user'),(string)Config::get('database.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec((string)file_get_contents(BASE_PATH.'/database/schema.sql'));$pdo->exec((string)file_get_contents(BASE_PATH.'/database/seed.sql'));
    $giftId=(int)$pdo->query('SELECT id FROM gifts WHERE is_no_prize=0 ORDER BY id LIMIT 1')->fetchColumn();$locations=$pdo->query('SELECT id,web_link_code FROM locations ORDER BY id LIMIT 2')->fetchAll();$location=$locations[0];
    $pdo->exec("UPDATE settings SET setting_value='1' WHERE setting_key IN ('campaign_active','prize_system_configured')");
    $pdo->prepare("INSERT INTO gift_probability_rules(location_id,gift_id,campaign_role,numerator,denominator,active,created_at,updated_at) VALUES(NULL,?,'guaranteed',0,1,1,NOW(),NOW())")->execute([$giftId]);
    $pdo->prepare('INSERT INTO gift_daily_stock(gift_id,location_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,CURRENT_DATE,10,10,NOW(),NOW())')->execute([$giftId,$location['id']]);
    $fixture=tempnam(sys_get_temp_dir(),'receipt-fixture-');file_put_contents($fixture,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    $storage=new ReceiptStorage(static fn(string$source,string$target):bool=>copy($source,$target));$settings=new SettingService($pdo);$receipts=new ReceiptService($pdo,$settings,new PhoneNormalizer(),$storage);
    $file=static fn():array=>['error'=>UPLOAD_ERR_OK,'tmp_name'=>$fixture,'size'=>filesize($fixture),'name'=>'ticket.png','type'=>'image/png'];
    $upload=$receipts->upload($file(),'0600000001',null,$location['web_link_code'],'device-receipt-1','127.0.0.1');
    receiptAssert(isset($upload['receipt_token'],$upload['receipt_id'],$upload['expires_at'],$upload['location_id']),'Upload response contract is incomplete.');
    $stored=$pdo->prepare('SELECT * FROM receipts WHERE public_id=?');$stored->execute([$upload['receipt_id']]);$receipt=$stored->fetch();receiptAssert($receipt&&$storage->absolutePath($receipt['private_path'])!==null,'Receipt was not stored privately.');
    $before=(int)$pdo->query('SELECT remaining_stock FROM gift_daily_stock WHERE location_id='.(int)$location['id'].' AND gift_id='.$giftId)->fetchColumn();
    $result=(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Receipt Test','0600000001','device-receipt-1','127.0.0.1','receipt-test',null,$location['web_link_code'],$upload['receipt_token']);
    receiptAssert(count($result['awards'])===1&&(int)$result['awards'][0]['quantity']===1,'Spin did not award exactly one gift.');
    $stored->execute([$upload['receipt_id']]);$claimed=$stored->fetch();receiptAssert($claimed['status']==='claimed'&&$claimed['participation_id']!==null,'Receipt was not attached and claimed.');
    receiptAssert((int)$pdo->query('SELECT remaining_stock FROM gift_daily_stock WHERE location_id='.(int)$location['id'].' AND gift_id='.$giftId)->fetchColumn()===$before-1,'Spin did not deduct exactly one unit.');
    try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Missing','0600000009','device-receipt-9','127.0.0.1','receipt-test',null,$location['web_link_code'],null);throw new RuntimeException('Missing receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_REQUIRED','Wrong missing-receipt error.');}
    try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Reuse','0600000006','device-receipt-1','127.0.0.1','receipt-test',null,$location['web_link_code'],$upload['receipt_token']);throw new RuntimeException('Used receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_ALREADY_USED','Wrong reused-receipt error.');}
    $owner=$receipts->upload($file(),'0600000002',null,$location['web_link_code'],null,'127.0.0.1');try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Owner','0600000003',null,'127.0.0.1','receipt-test',null,$location['web_link_code'],$owner['receipt_token']);throw new RuntimeException('Cross-participant receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_OWNER_MISMATCH','Wrong owner error.');}
    $expired=$receipts->upload($file(),'0600000004',null,$location['web_link_code'],null,'127.0.0.1');$pdo->prepare('UPDATE receipts SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE public_id=?')->execute([$expired['receipt_id']]);try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Expired','0600000004',null,'127.0.0.1','receipt-test',null,$location['web_link_code'],$expired['receipt_token']);throw new RuntimeException('Expired receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_EXPIRED','Wrong expired-receipt error.');}
    $wrongLocation=$receipts->upload($file(),'0600000005',null,$location['web_link_code'],null,'127.0.0.1');try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Location','0600000005',null,'127.0.0.1','receipt-test',(int)$locations[1]['id'],null,$wrongLocation['receipt_token']);throw new RuntimeException('Cross-location receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_LOCATION_MISMATCH','Wrong location error.');}
    $stored->execute([$expired['receipt_id']]);$expiredRow=$stored->fetch();receiptAssert($expiredRow['status']==='expired'&&$storage->absolutePath($expiredRow['private_path'])===null,'Expired pending receipt cleanup failed.');
    $wrongDevice=$receipts->upload($file(),'0600000008',null,$location['web_link_code'],'device-receipt-8','127.0.0.1');try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Device','0600000008','other-device-8','127.0.0.1','receipt-test',null,$location['web_link_code'],$wrongDevice['receipt_token']);throw new RuntimeException('Cross-device receipt was accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_DEVICE_MISMATCH','Wrong device error.');}
    for($rateAttempt=0;$rateAttempt<5;$rateAttempt++)$receipts->upload($file(),'0600000010',null,$location['web_link_code'],null,'10.0.0.10');try{$receipts->upload($file(),'0600000010',null,$location['web_link_code'],null,'10.0.0.10');throw new RuntimeException('Receipt phone rate limit was not enforced.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_RATE_LIMITED','Wrong receipt rate-limit error.');}
    $rollback=$receipts->upload($file(),'0600000007',null,$location['web_link_code'],null,'127.0.0.1');$pdo->prepare('UPDATE gift_daily_stock SET remaining_stock=0 WHERE location_id=?')->execute([$location['id']]);try{(new SpinService($pdo,$settings,new PhoneNormalizer()))->spin('Rollback','0600000007',null,'127.0.0.1','receipt-test',null,$location['web_link_code'],$rollback['receipt_token']);throw new RuntimeException('No-stock spin succeeded.');}catch(SpinException$e){receiptAssert($e->errorCode==='INVENTORY_UNAVAILABLE','Wrong rollback error.');}$stored->execute([$rollback['receipt_id']]);receiptAssert($stored->fetch()['status']==='pending','Failed spin consumed its receipt.');
    $invalid=tempnam(sys_get_temp_dir(),'receipt-invalid-');file_put_contents($invalid,'not an image');try{$storage->store(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$invalid]);throw new RuntimeException('Invalid receipt image accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_INVALID_IMAGE','Wrong invalid-image error.');}unlink($invalid);
    $oversized=tempnam(sys_get_temp_dir(),'receipt-oversized-');$oversizedHandle=fopen($oversized,'wb');ftruncate($oversizedHandle,(int)Config::get('app.receipt_upload_max_bytes',8388608)+1);fclose($oversizedHandle);try{$storage->store(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$oversized]);throw new RuntimeException('Oversized receipt accepted.');}catch(SpinException$e){receiptAssert($e->errorCode==='RECEIPT_TOO_LARGE','Wrong oversized-image error.');}unlink($oversized);
    $pdo->prepare("INSERT INTO participants(full_name,phone_original,phone_normalized,created_at,updated_at) VALUES('Historical','0600000099','212600000099',NOW(),NOW())")->execute();$historicalParticipant=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO participations(participant_id,phone_normalized,status,location_id,reserved_at,completed_at,created_at,updated_at) VALUES (?,?,'completed',?,NOW(),NOW(),NOW(),NOW())")->execute([$historicalParticipant,'212600000099',$location['id']]);receiptAssert((int)$pdo->query('SELECT COUNT(*) FROM participations pa LEFT JOIN receipts r ON r.participation_id=pa.id WHERE pa.participant_id='.$historicalParticipant.' AND r.id IS NULL')->fetchColumn()===1,'Historical participation without receipt is not preserved.');
    $paths=$pdo->query('SELECT private_path FROM receipts')->fetchAll(PDO::FETCH_COLUMN);(new CampaignResetService($pdo,new AuditService($pdo),null,$storage))->reset();receiptAssert((int)$pdo->query('SELECT COUNT(*) FROM receipts')->fetchColumn()===0,'Reset did not clear receipts.');foreach($paths as$path)receiptAssert($storage->absolutePath((string)$path)===null,'Reset did not remove a receipt file after commit.');
    fwrite(STDOUT,"Receipt upload/claim/reset MariaDB integration tests passed.\n");
}catch(Throwable$e){$failure=$e;}finally{if(is_string($fixture)&&is_file($fixture))@unlink($fixture);$control->exec("DROP DATABASE IF EXISTS `{$database}`");}
if($failure){fwrite(STDERR,$failure::class.': '.$failure->getMessage()."\n".$failure->getTraceAsString()."\n");exit(1);}
