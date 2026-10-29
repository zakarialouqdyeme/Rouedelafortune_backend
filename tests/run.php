<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Services\PhoneNormalizer;
use App\Services\CsvService;
use App\Services\LocationService;
use App\Services\GiftProbabilityService;
use App\Services\SpinException;
use App\Services\SpinService;
use App\Services\ReceiptStorage;
use App\Services\ExcelXmlWriter;
use App\Services\ParticipantExportService;
use App\Auth\Session;

$normalizer = new PhoneNormalizer();
$cases = [
    ['0612345678', '212612345678'],
    ['06 12 34 56 78', '212612345678'],
    ['+212612345678', '212612345678'],
    ['00212612345678', '212612345678'],
    ['212612345678', '212612345678'],
    ['0712345678', '212712345678'],
];
$failures = 0;
foreach ($cases as [$input, $expected]) {
    $actual = $normalizer->normalize($input);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL {$input}: expected {$expected}, got {$actual}\n");
        $failures++;
    }
}
foreach (['', '123', '0512345678', '212812345678', '06123456789', 'abc0612345678'] as $invalid) {
    try {
        $normalizer->normalize($invalid);
        fwrite(STDERR, "FAIL invalid accepted: {$invalid}\n");
        $failures++;
    } catch (InvalidArgumentException) {
    }
}
if ($failures) {
    fwrite(STDERR, "{$failures} test(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "Phone normalization tests passed (" . (count($cases) + 6) . " assertions).\n");

$csvCases = [
    '=1+1' => "'=1+1",
    '+SUM(A1:A2)' => "'+SUM(A1:A2)",
    '-2+3' => "'-2+3",
    '@danger' => "'@danger",
    '  =cmd' => "'  =cmd",
    'Élodie' => 'Élodie',
    '212612345678' => '212612345678',
];
foreach ($csvCases as $input => $expected) {
    if (CsvService::spreadsheetSafe($input) !== $expected) {
        fwrite(STDERR, "FAIL CSV sanitization: {$input}\n");
        exit(1);
    }
}
fwrite(STDOUT, "CSV sanitization tests passed (" . count($csvCases) . " assertions).\n");

$makeRules=static fn(array$fractions):array=>array_merge([['gift_id'=>1,'campaign_role'=>'guaranteed','numerator'=>0,'denominator'=>1,'active'=>1]],array_map(static fn(int$id,array$f):array=>['gift_id'=>$id,'campaign_role'=>'bonus','numerator'=>$f[0],'denominator'=>$f[1],'active'=>1],array_keys($fractions),array_values($fractions)));
foreach([[1,20,20,1],[1,30,30,1],[2,50,25,1],[1,500,500,1]]as[$n,$d,$scale,$quota]){$single=GiftProbabilityService::analyse($makeRules([2=>[$n,$d]]));if($single['scale']!==$scale||$single['quotas'][2]!==$quota){fwrite(STDERR,"FAIL fraction {$n}/{$d} analysis.\n");exit(1);}}
$analysis=GiftProbabilityService::analyse($makeRules([2=>[1,20],3=>[1,30]]));
if($analysis['scale']!==60||$analysis['quotas']!==[2=>3,3=>2]||$analysis['base_units']!==55){fwrite(STDERR,"FAIL 1/20 + 1/30 analysis.\n");exit(1);}
foreach([1=>2,3=>2,4=>3,5=>3,6=>null,60=>null]as$roll=>$giftId)if(GiftProbabilityService::draw($analysis,$roll)!==$giftId){fwrite(STDERR,"FAIL exact random boundary {$roll}.\n");exit(1);}
$batch=GiftProbabilityService::fixedSequence($analysis);$counts=array_count_values(array_map(static fn($id)=>$id===null?'base':(string)$id,$batch));if(count($batch)!==60||($counts['base']??0)!==55||($counts['2']??0)!==3||($counts['3']??0)!==2){fwrite(STDERR,"FAIL dynamic 60-position batch.\n");exit(1);}
$twenty=GiftProbabilityService::analyse($makeRules([2=>[1,10],3=>[1,20]]));if($twenty['scale']!==20||$twenty['quotas']!==[2=>2,3=>1]||$twenty['base_units']!==17){fwrite(STDERR,"FAIL dynamic 20-position batch.\n");exit(1);}
$exact=GiftProbabilityService::analyse($makeRules([2=>[1,2],3=>[1,2]]));if($exact['base_units']!==0){fwrite(STDERR,"FAIL exact 100 percent total.\n");exit(1);}
$zero=GiftProbabilityService::analyse($makeRules([2=>[0,20]]));if($zero['bonus_units']!==0||$zero['base_units']!==1){fwrite(STDERR,"FAIL zero numerator.\n");exit(1);}
try{GiftProbabilityService::analyse($makeRules([2=>[3,4],3=>[1,2]]));fwrite(STDERR,"FAIL total above 100 percent accepted.\n");exit(1);}catch(RuntimeException){}
try{GiftProbabilityService::analyse($makeRules([2=>[21,20]]));fwrite(STDERR,"FAIL numerator above denominator accepted.\n");exit(1);}catch(RuntimeException){}
$large=GiftProbabilityService::analyse($makeRules([2=>[1,997],3=>[1,991]]),10000);if($large['fixed_batch_allowed']){fwrite(STDERR,"FAIL oversized fixed batch accepted.\n");exit(1);}
$url = LocationService::normalizeFrontendUrl('https://example.com/deployment/subfolder');
if ($url !== 'https://example.com/deployment/subfolder/') { fwrite(STDERR,"FAIL frontend URL normalization.\n"); exit(1); }
if (LocationService::normalizeFrontendUrl('https://example.com/') !== 'https://example.com/') { fwrite(STDERR,"FAIL root frontend URL normalization.\n"); exit(1); }
if (LocationService::normalizeFrontendUrl('http://localhost:8080/app') !== 'http://localhost:8080/app/') { fwrite(STDERR,"FAIL local HTTP frontend URL.\n"); exit(1); }
if (LocationService::normalizeFrontendUrl('http://192.168.1.25/app/') !== 'http://192.168.1.25/app/') { fwrite(STDERR,"FAIL private-network HTTP frontend URL.\n"); exit(1); }
foreach (['javascript:alert(1)','https://user:pass@example.com/','https://example.com/?x=1','https://example.com/#x'] as $invalidUrl) {
    try { LocationService::normalizeFrontendUrl($invalidUrl); fwrite(STDERR,"FAIL unsafe URL accepted.\n"); exit(1); } catch (InvalidArgumentException) {}
}
if (App\Config\Config::get('app.env', 'production') === 'production') {
    try { LocationService::normalizeFrontendUrl('http://example.com/app'); fwrite(STDERR,"FAIL production HTTP URL accepted.\n"); exit(1); } catch (InvalidArgumentException) {}
}
$spinReflection = new ReflectionClass(SpinService::class);
$spinWithoutDatabase = $spinReflection->newInstanceWithoutConstructor();
$singleAward = $spinReflection->getMethod('singleWinningAward');
$gift = ['id'=>2,'gift_id'=>2,'name'=>'Mug','quantity'=>1,'stock_id'=>22];
$validatedAward = $singleAward->invoke($spinWithoutDatabase, ['result'=>'winner','wheel_gift'=>$gift,'awards'=>[$gift]]);
if ((int)$validatedAward['id'] !== 2 || (int)$validatedAward['quantity'] !== 1) { fwrite(STDERR,"FAIL one-gift invariant rejected a valid award.\n"); exit(1); }
foreach ([
    ['result'=>'winner','wheel_gift'=>$gift,'awards'=>[$gift,array_merge($gift,['id'=>3,'gift_id'=>3,'stock_id'=>23])]],
    ['result'=>'winner','wheel_gift'=>$gift,'awards'=>[array_merge($gift,['quantity'=>2])]],
    ['result'=>'winner','wheel_gift'=>$gift,'awards'=>[array_merge($gift,['id'=>3,'gift_id'=>3])]],
] as $invalidSelection) {
    try { $singleAward->invoke($spinWithoutDatabase, $invalidSelection); fwrite(STDERR,"FAIL invalid multi-gift selection accepted.\n"); exit(1); } catch (SpinException) {}
}
fwrite(STDOUT,"Configurable probability, dynamic batch, and frontend URL tests passed.\n");

$seedSql = file_get_contents(BASE_PATH . '/database/seed.sql');
preg_match_all("/\('Marjane [^']+','[^']+','([A-Za-z0-9_-]{24})',1,NOW\(\),NOW\(\)\)/u", (string) $seedSql, $seedLocations);
if (count($seedLocations[1] ?? []) !== 10 || count(array_unique($seedLocations[1])) !== 10) {
    fwrite(STDERR,"FAIL ten unique seeded location codes.\n"); exit(1);
}
fwrite(STDOUT,"Location seed test passed (10 unique codes).\n");

$totals = ['participants' => 0, 'spins' => 0, 'winners' => 0, 'no_prize' => 0, 'collected' => 0, 'remaining' => 0];
$byDay = [];
$byGift = [];
$byDevice = [];
$byLocation = [];
$locations = [];
$statisticsLocationId = 0;
$probabilityStats = [];
$fixedProgress = null;
$statisticsMode = 'random_probability';
ob_start();
require BASE_PATH . '/src/Views/admin/statistics.php';
$statisticsHtml = ob_get_clean();
if (!str_contains($statisticsHtml, '0 %') || !str_contains($statisticsHtml, 'Aucune donnée disponible pour le moment.')) {
    fwrite(STDERR, "FAIL empty statistics rendering.\n");
    exit(1);
}
fwrite(STDOUT, "Empty statistics rendering test passed.\n");

$settings=['campaign_name'=>'Test','campaign_description'=>'','timezone'=>'Africa/Casablanca','web_frontend_base_url'=>'https://example.com/','campaign_prize_mode'=>'random_probability','fixed_max_batch_size'=>'10000','campaign_active'=>'1','device_validation_enabled'=>'0','allow_admin_reset'=>'1','primary_color'=>'#0f766e'];
$probabilityAnalysis=null;$resetCounts=['participants'=>0,'participations'=>0,'spins'=>0,'winners'=>0,'receipts'=>0,'fixed_batches'=>0,'gift_daily_stock'=>0];
$_SESSION['admin']=['id'=>1,'name'=>'Super','email'=>'super@example.test','role'=>'super_admin'];ob_start();require BASE_PATH.'/src/Views/admin/settings.php';$superSettings=ob_get_clean();
$_SESSION['admin']['role']='admin';ob_start();require BASE_PATH.'/src/Views/admin/settings.php';$adminSettings=ob_get_clean();
if(!str_contains($superSettings,'Zone dangereuse')||!str_contains($superSettings,'EFFACER TOUT')||str_contains($adminSettings,'Zone dangereuse')){fwrite(STDERR,"FAIL reset danger-zone role visibility.\n");exit(1);}
unset($_SESSION['admin']);
fwrite(STDOUT,"Campaign reset role visibility rendering test passed.\n");

$errors=[];$gift=['id'=>7,'name'=>'Cadeau test','description'=>'Description','image_path'=>null,'probability_weight'=>73,'is_no_prize'=>1,'display_order'=>4,'active'=>1];
ob_start();require BASE_PATH.'/src/Views/admin/gift-form.php';$giftFormHtml=ob_get_clean();
if(str_contains($giftFormHtml,'name="probability_weight"')||str_contains($giftFormHtml,'name="is_no_prize"')){fwrite(STDERR,"FAIL legacy prize controls remain in gift form.\n");exit(1);}
foreach(['name="name"','name="description"','name="image"','name="display_order"','name="active"','Configuration des gains']as$required)if(!str_contains($giftFormHtml,$required)){fwrite(STDERR,"FAIL gift form is missing {$required}.\n");exit(1);}
fwrite(STDOUT,"Gift form legacy-field cleanup rendering test passed.\n");

$receiptFixture=tempnam(sys_get_temp_dir(),'receipt-unit-');
$receiptInvalid=tempnam(sys_get_temp_dir(),'receipt-unit-invalid-');
$receiptOversized=tempnam(sys_get_temp_dir(),'receipt-unit-large-');
try{
    file_put_contents($receiptFixture,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    file_put_contents($receiptInvalid,'not an image');
    $largeHandle=fopen($receiptOversized,'wb');ftruncate($largeHandle,(int)App\Config\Config::get('app.receipt_upload_max_bytes',8388608)+1);fclose($largeHandle);
    $receiptStorage=new ReceiptStorage(static fn(string$source,string$target):bool=>copy($source,$target));
    $storedReceipt=$receiptStorage->store(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$receiptFixture]);
    if($storedReceipt['mime_type']!=='image/png'||$receiptStorage->absolutePath($storedReceipt['path'])===null){fwrite(STDERR,"FAIL valid private receipt storage.\n");exit(1);}
    if($receiptStorage->absolutePath('../config/config.php')!==null){fwrite(STDERR,"FAIL receipt path traversal protection.\n");exit(1);}
    try{$receiptStorage->store(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$receiptInvalid]);fwrite(STDERR,"FAIL invalid receipt image accepted.\n");exit(1);}catch(SpinException$e){if($e->errorCode!=='RECEIPT_INVALID_IMAGE')throw$e;}
    try{$receiptStorage->store(['error'=>UPLOAD_ERR_OK,'tmp_name'=>$receiptOversized]);fwrite(STDERR,"FAIL oversized receipt image accepted.\n");exit(1);}catch(SpinException$e){if($e->errorCode!=='RECEIPT_TOO_LARGE')throw$e;}
    $receiptStorage->delete($storedReceipt['path']);
    if($receiptStorage->absolutePath($storedReceipt['path'])!==null){fwrite(STDERR,"FAIL private receipt deletion.\n");exit(1);}
}finally{
    foreach([$receiptFixture,$receiptInvalid,$receiptOversized]as$tempReceipt)if(is_string($tempReceipt)&&is_file($tempReceipt))unlink($tempReceipt);
}
fwrite(STDOUT,"Private receipt validation/storage tests passed.\n");

$exportReflection=new ReflectionClass(ParticipantExportService::class);$exportWithoutDatabase=$exportReflection->newInstanceWithoutConstructor();
$exportFilters=$exportWithoutDatabase->filters('2026-10-01','2026-10-23',false,['2','2','0']);
if($exportFilters!==['start'=>'2026-10-01','end'=>'2026-10-23','location_ids'=>[2]]){fwrite(STDERR,"FAIL participant export filters.\n");exit(1);}
try{$exportWithoutDatabase->filters('2026-10-23','2026-10-01',false,[]);fwrite(STDERR,"FAIL reversed export dates accepted.\n");exit(1);}catch(RuntimeException){}
$excelStream=fopen('php://temp','w+b');$excel=new ExcelXmlWriter($excelStream);$excel->begin();$excel->sheet('Magasin / très long nom [test] identique',[['Nom','=formule'],['Élodie','0612345678']],[180,120]);$excel->sheet('Magasin / très long nom [test] identique',[['Nom'],['Deuxième']]);$excel->end();rewind($excelStream);$excelXml=stream_get_contents($excelStream);fclose($excelStream);
if(!str_contains($excelXml,'<Workbook')||!str_contains($excelXml,'Élodie')||substr_count($excelXml,'<Worksheet ')!==2||!str_contains($excelXml,'<Column ')||!str_contains($excelXml,'<FreezePanes')||str_contains($excelXml,'ss:Formula')){fwrite(STDERR,"FAIL safe Excel XML generation.\n");exit(1);}
fwrite(STDOUT,"Global export validation and Excel workbook tests passed.\n");

$_GET=[];$rows=[];$p=new App\Helpers\Paginator();$total=0;$locations=[['id'=>1,'name'=>'Actif','active'=>1,'deleted_at'=>null],['id'=>2,'name'=>'Archivé','active'=>0,'deleted_at'=>'2026-01-01 00:00:00']];$exportStart='2026-10-01';$exportEnd='2026-10-23';ob_start();require BASE_PATH.'/src/Views/admin/participants.php';$participantsHtml=ob_get_clean();
if(!str_contains($participantsHtml,'Export global des participations')||!str_contains($participantsHtml,'/admin/participants/export')||!str_contains($participantsHtml,'Excel XML multi-feuilles')||!str_contains($participantsHtml,'Archivé')){fwrite(STDERR,"FAIL global participant export UI rendering.\n");exit(1);}
$date='2026-10-23';$locationId=1;$stocks=[];$locations=[['id'=>1,'name'=>'Actif']];$globalLocations=$locations;$globalGifts=[['id'=>7,'name'=>'Tablier']];$globalPreview=null;$globalInput=['global_date'=>$date,'target_scope'=>'all','location_ids'=>[],'operation'=>'set','existing_policy'=>'skip','global_stock'=>[]];ob_start();require BASE_PATH.'/src/Views/admin/stock.php';$stockHtml=ob_get_clean();
if(!str_contains($stockHtml,'Stock global journalier')||!str_contains($stockHtml,'Afficher l’aperçu')||!str_contains($stockHtml,'Définir le stock journalier')||!str_contains($stockHtml,'Ajouter du stock')){fwrite(STDERR,"FAIL global stock UI rendering.\n");exit(1);}
fwrite(STDOUT,"Global export and stock UI rendering tests passed.\n");

$locations=[['id'=>13,'name'=>'Atacadao Agadir']];$locationId=13;$usesOverride=true;$activeMode='fixed_quota';$rules=[['gift_id'=>6,'name'=>'Ramassé monnaie','image_path'=>null,'gift_active'=>1,'is_no_prize'=>0,'display_order'=>0,'campaign_role'=>'guaranteed','numerator'=>0,'denominator'=>1,'active'=>1,'stock_remaining'=>79],['gift_id'=>7,'name'=>'Gilet Rafiaa Express','image_path'=>null,'gift_active'=>1,'is_no_prize'=>0,'display_order'=>0,'campaign_role'=>'bonus','numerator'=>1,'denominator'=>20,'active'=>1,'stock_remaining'=>15]];$analysis=['scale'=>20,'base_units'=>19,'quotas'=>[7=>1],'fixed_batch_allowed'=>true,'fixed_maximum'=>10000];$batchStateError=null;$outdatedLocations=[];$recoveryLocations=[];$batchState=['location'=>['id'=>13,'name'=>'Atacadao Agadir'],'mode'=>'fixed_quota','configuration'=>['analysis'=>$analysis,'enabled_gifts'=>array_map(static fn(array$r):array=>$r+['id'=>$r['gift_id']],$rules),'gift_quotas'=>[6=>19,7=>1]],'batches'=>[['id'=>44]],'active_batch'=>['id'=>44,'consumed_positions'=>8,'remaining_positions'=>12,'batch_length'=>20,'created_at'=>'2026-10-29 00:00:00','configuration_version'=>9,'fingerprint'=>str_repeat('a',64),'distribution_kind'=>'normal_exact'],'multiple_active'=>false,'structurally_safe'=>true,'matches_configuration'=>false,'reset_required'=>true,'can_reset'=>true,'inventory_plan'=>['kind'=>'normal_exact','batch_length'=>20],'inventory_fallback'=>false];
$_SESSION['admin']=['id'=>1,'name'=>'Super','email'=>'super@example.test','role'=>'super_admin'];ob_start();require BASE_PATH.'/src/Views/admin/probabilities.php';$superProbabilityHtml=ob_get_clean();$batchState['active_batch']['distribution_kind']='inventory_fallback';$batchState['active_batch']['quota_expected']=[7=>3];$batchState['active_batch']['batch_length']=3;$batchState['inventory_fallback']=true;$batchState['reset_required']=false;ob_start();require BASE_PATH.'/src/Views/admin/probabilities.php';$fallbackProbabilityHtml=ob_get_clean();$batchState['recovery_required']=true;$recoveryLocations=[['id'=>13,'name'=>'Atacadao Agadir','batch_ids'=>[44]]];ob_start();require BASE_PATH.'/src/Views/admin/probabilities.php';$recoveryProbabilityHtml=ob_get_clean();$_SESSION['admin']['role']='admin';ob_start();require BASE_PATH.'/src/Views/admin/probabilities.php';$adminProbabilityHtml=ob_get_clean();unset($_SESSION['admin']);
if(!str_contains($superProbabilityHtml,'Gestion du lot de tirage')||!str_contains($superProbabilityHtml,'Réinitialiser le lot')||!str_contains($superProbabilityHtml,'/admin/probabilities/reset-batch')||!str_contains($superProbabilityHtml,'name="_csrf"')||!str_contains($fallbackProbabilityHtml,'Mode stock réduit')||!str_contains($fallbackProbabilityHtml,'Répartition normale')||!str_contains($fallbackProbabilityHtml,'Répartition temporaire')||!str_contains($recoveryProbabilityHtml,'Lot incohérent détecté')||!str_contains($recoveryProbabilityHtml,'CLOTURER LE LOT INCOHERENT')||!str_contains($recoveryProbabilityHtml,'configurationRecoveryModal')||!str_contains($recoveryProbabilityHtml,'Enregistrer et clôturer le lot')||str_contains($adminProbabilityHtml,'Clôturer et conserver l’historique')){fwrite(STDERR,"FAIL fixed-batch reset/fallback rendering.\n");exit(1);}fwrite(STDOUT,"Fixed-batch reset authorization and fallback rendering tests passed.\n");
