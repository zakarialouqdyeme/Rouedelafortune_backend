<?php

namespace App\Controllers;

use App\Auth\Csrf;
use App\Auth\Session;
use App\Database\Connection;
use App\Helpers\Logger;
use App\Helpers\Paginator;
use App\Middleware\AdminMiddleware;
use App\Repositories\WinnerRepository;
use App\Services\AuditService;
use App\Services\CampaignResetService;
use App\Services\CampaignLockService;
use App\Services\CsvService;
use App\Services\ExcelXmlWriter;
use App\Services\FixedBatchService;
use App\Services\GlobalStockService;
use App\Services\LocationService;
use App\Services\ParticipantExportService;
use App\Services\PrizeDistributionService;
use App\Services\ReceiptStorage;
use App\Services\SafeDeletionService;
use App\Services\SettingService;
use App\Services\UploadService;
use App\Validation\Validator;
use App\Views\View;
use PDO;
use Throwable;

final class AdminController
{
    private PDO $pdo;
    private AuditService $audit;

    public function __construct()
    {
        $this->pdo = Connection::get();
        $this->audit = new AuditService($this->pdo);
    }

    public function login(): void
    {
        if (Session::check()) redirect('/admin');
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            $email = Validator::email($_POST['email'] ?? '');
            $_SESSION['_old']['email'] = (string) ($_POST['email'] ?? '');
            $stmt = $this->pdo->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
            $stmt->execute([$email ?: '']);
            $admin = $stmt->fetch();
            if ($admin && (bool) $admin['active'] && password_verify((string) ($_POST['password'] ?? ''), $admin['password_hash'])) {
                Session::login($admin);
                unset($_SESSION['_old']);
                $this->pdo->prepare('UPDATE admins SET last_login_at = NOW(), updated_at = NOW() WHERE id = ?')->execute([$admin['id']]);
                redirect('/admin');
            }
            Logger::error('Failed admin login', null, ['email' => $email ?: 'invalid', 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
            usleep(350000);
            $error = 'Identifiants incorrects ou compte inactif.';
        }
        View::render('admin/login', compact('error'), false);
    }

    public function logout(): never
    {
        AdminMiddleware::requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
        $this->csrf();
        Session::logout();
        redirect('/admin/login');
    }

    public function dashboard(): void
    {
        AdminMiddleware::requireLogin();
        $metrics = $this->pdo->query("SELECT
            (SELECT COUNT(*) FROM participations WHERE DATE(created_at)=CURRENT_DATE AND status='completed') participations_today,
            (SELECT COUNT(*) FROM winners WHERE DATE(won_at)=CURRENT_DATE AND status<>'cancelled') winners_today,
            (SELECT COUNT(*) FROM spins WHERE DATE(created_at)=CURRENT_DATE AND result='no_prize') no_prize_today,
            (SELECT COALESCE(SUM(sa.quantity),0) FROM spin_awards sa JOIN winners aw ON aw.spin_id=sa.spin_id WHERE aw.status<>'cancelled') distributed,
            (SELECT COALESCE(SUM(ds.remaining_stock),0) FROM gift_daily_stock ds JOIN gifts dg ON dg.id=ds.gift_id LEFT JOIN locations dl ON dl.id=ds.location_id WHERE ds.stock_date=CURRENT_DATE AND dg.deleted_at IS NULL AND (ds.location_id IS NULL OR dl.deleted_at IS NULL)) remaining,
            (SELECT COUNT(*) FROM winners WHERE status='collected') collected")->fetch();
        $stock = $this->pdo->query("SELECT g.name,SUM(s.initial_stock) initial_stock,SUM(s.remaining_stock) remaining_stock FROM gift_daily_stock s JOIN gifts g ON g.id=s.gift_id LEFT JOIN locations l ON l.id=s.location_id WHERE s.stock_date=CURRENT_DATE AND g.deleted_at IS NULL AND (s.location_id IS NULL OR l.deleted_at IS NULL) GROUP BY g.id,g.name,g.display_order ORDER BY g.display_order")->fetchAll();
        $recentWinners = $this->pdo->query("SELECT w.reference_code,w.status,w.won_at,p.full_name,COALESCE(a.awards,g.name) gift_name FROM winners w JOIN participants p ON p.id=w.participant_id JOIN gifts g ON g.id=w.gift_id LEFT JOIN (SELECT sa.spin_id,GROUP_CONCAT(CONCAT(ga.name,' ×',sa.quantity) ORDER BY sa.id SEPARATOR ' + ') awards FROM spin_awards sa JOIN gifts ga ON ga.id=sa.gift_id GROUP BY sa.spin_id)a ON a.spin_id=w.spin_id ORDER BY w.won_at DESC LIMIT 8")->fetchAll();
        $recentSpins = $this->pdo->query("SELECT s.id,s.result,s.created_at,p.full_name,g.name gift_name FROM spins s JOIN participants p ON p.id=s.participant_id LEFT JOIN gifts g ON g.id=s.gift_id ORDER BY s.created_at DESC LIMIT 8")->fetchAll();
        $topGifts = $this->pdo->query("SELECT g.name,SUM(sa.quantity) total FROM spin_awards sa JOIN gifts g ON g.id=sa.gift_id JOIN winners w ON w.spin_id=sa.spin_id WHERE w.status<>'cancelled' GROUP BY g.id,g.name ORDER BY total DESC LIMIT 5")->fetchAll();
        View::render('admin/dashboard', compact('metrics','stock','recentWinners','recentSpins','topGifts') + ['title' => 'Tableau de bord', 'subtitle' => 'Vue d’ensemble de la campagne']);
    }

    public function gifts(): void
    {
        AdminMiddleware::requireManager();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            $id = (int) ($_POST['id'] ?? 0);
            $action = (string) ($_POST['action'] ?? 'toggle');
            if ($action === 'delete') {
                AdminMiddleware::requireSuperAdmin();
                try {
                    $result = (new SafeDeletionService($this->pdo, $this->audit))->removeGift($id);
                    if ($result['mode'] === 'delete' && !empty($result['image_path'])) {
                        $shared = $this->pdo->prepare('SELECT COUNT(*) FROM gifts WHERE image_path=?');
                        $shared->execute([$result['image_path']]);
                        if ((int) $shared->fetchColumn() === 0) {
                            (new UploadService())->deleteManagedImage((string) $result['image_path'], 'gifts');
                        }
                    }
                    flash('success', $result['message']);
                } catch (Throwable $e) {
                    flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'Impossible de supprimer ce cadeau.');
                }
            } else {
                try{$this->pdo->beginTransaction();CampaignLockService::acquire($this->pdo);$before=$this->fixedConfigurationFingerprints();$stmt=$this->pdo->prepare('UPDATE gifts SET active = NOT active, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL');$stmt->execute([$id]);if($stmt->rowCount()!==1)throw new \RuntimeException('Cadeau introuvable.');$resets=$this->resetChangedFixedBatches($before,'gift_activation_change');$this->audit->log('gift_toggled','gift',$id,['affected_locations'=>$resets['changed'],'automatically_reset_locations'=>$resets['reset']]);$this->pdo->commit();flash('success',$resets['changed']?'Statut du cadeau mis à jour. Les lots concernés ont été réinitialisés automatiquement.':'Statut du cadeau mis à jour.');}catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de modifier le cadeau.');}
            }
            redirect('/admin/gifts');
        }
        $gifts = $this->pdo->query("SELECT g.*,COALESCE(st.initial_stock,0) initial_stock,COALESCE(st.remaining_stock,0) remaining_stock,COALESCE(r.campaign_role,'disabled') campaign_role,COALESCE(r.numerator,0) numerator,COALESCE(r.denominator,1) denominator,COALESCE(r.active,0) probability_active FROM gifts g LEFT JOIN (SELECT gift_id,SUM(initial_stock) initial_stock,SUM(remaining_stock) remaining_stock FROM gift_daily_stock WHERE stock_date=CURRENT_DATE GROUP BY gift_id)st ON st.gift_id=g.id LEFT JOIN gift_probability_rules r ON r.gift_id=g.id AND r.location_id IS NULL WHERE g.deleted_at IS NULL ORDER BY g.display_order,g.id")->fetchAll();
        $deletion = new SafeDeletionService($this->pdo, $this->audit);
        foreach ($gifts as &$gift) {
            if (!(bool) $gift['active']) $gift['deletion'] = $deletion->giftDisposition((int) $gift['id']);
        }
        unset($gift);
        View::render('admin/gifts', compact('gifts') + ['title' => 'Cadeaux']);
    }

    public function probabilities(): void
    {
        AdminMiddleware::requireManager();$settings=new SettingService($this->pdo);$service=new \App\Services\GiftProbabilityService($this->pdo,$settings);$locationId=isset($_GET['location_id'])?(int)$_GET['location_id']:(isset($_POST['location_id'])?(int)$_POST['location_id']:null);if($locationId===0)$locationId=null;
        if($locationId!==null){$check=$this->pdo->prepare('SELECT 1 FROM locations WHERE id=? AND deleted_at IS NULL');$check->execute([$locationId]);if(!$check->fetchColumn()){http_response_code(404);exit('Point de vente introuvable.');}}
        if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$inherit=$locationId!==null&&isset($_POST['inherit']);$legacyRecoveryConfirmed=hash_equals('CONFIRMER LA RECUPERATION',(string)($_POST['legacy_recovery_confirmation']??''));$this->pdo->beginTransaction();try{CampaignLockService::acquire($this->pdo);if($locationId!==null){$locationLock=$this->pdo->prepare('SELECT id FROM locations WHERE id=? FOR UPDATE');$locationLock->execute([$locationId]);}$before=$this->fixedConfigurationFingerprints($locationId,$locationId===null);$legacyRecoveryIds=$this->recoverableBatchLocationIds(array_keys($before));$analysis=$service->save($locationId,(array)($_POST['rules']??[]),$inherit);$mode=(string)$settings->get('campaign_prize_mode',PrizeDistributionService::RANDOM);if($locationId!==null){$stmt=$this->pdo->prepare('SELECT distribution_mode_override FROM locations WHERE id=?');$stmt->execute([$locationId]);$mode=$stmt->fetchColumn()?:$mode;}elseif($mode!==PrizeDistributionService::FIXED){$fixedOverrides=(int)$this->pdo->query("SELECT COUNT(*) FROM locations WHERE probability_rules_override=0 AND distribution_mode_override='fixed_quota'")->fetchColumn();if($fixedOverrides>0)$mode=PrizeDistributionService::FIXED;}if($mode===PrizeDistributionService::FIXED&&!$analysis['fixed_batch_allowed'])throw new \RuntimeException('Cette configuration dépasse la taille maximale du lot exact. Utilisez le mode aléatoire ou modifiez les dénominateurs.');$resets=$this->resetChangedFixedBatches($before,'winning_configuration_change',$legacyRecoveryIds,$legacyRecoveryConfirmed);$this->audit->log('gift_probabilities_updated','probability_configuration',$locationId,['scope'=>$locationId?'location':'global','inherit'=>$inherit,'version'=>$analysis['version']??null,'changed'=>$analysis['changed']??true,'affected_locations'=>$resets['changed'],'automatically_reset_locations'=>$resets['reset'],'legacy_recovery_locations'=>$resets['recovered']]);$this->pdo->commit();if(!($analysis['changed']??false))flash('success','Aucune modification détectée. Le lot actuel a été conservé.');elseif($resets['recovered'])flash('success','Configuration enregistrée. Ancien lot clôturé. Nouveau lot : 0/'.(int)$analysis['scale'].' — prêt à démarrer.');elseif($resets['changed'])flash('success','Configuration enregistrée. Le lot de tirage a été réinitialisé automatiquement.');else flash('success',$inherit?'Le point de vente utilise désormais la configuration globale. Le lot actuel a été conservé.':'Configuration des gains enregistrée. Le lot actuel a été conservé.');}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible d’enregistrer la configuration.');}redirect('/admin/probabilities'.($locationId?'?location_id='.$locationId:''));}
        $locations=$this->pdo->query('SELECT id,name FROM locations WHERE deleted_at IS NULL ORDER BY name')->fetchAll();$usesOverride=$locationId!==null?$service->locationUsesOverride($locationId):true;$activeMode=(string)$settings->get('campaign_prize_mode',PrizeDistributionService::RANDOM);if($locationId!==null){$modeStmt=$this->pdo->prepare('SELECT distribution_mode_override FROM locations WHERE id=?');$modeStmt->execute([$locationId]);$activeMode=$modeStmt->fetchColumn()?:$activeMode;}$rules=$service->editableRules($locationId!==null&&$usesOverride?$locationId:null);$stockSql='SELECT gift_id,SUM(remaining_stock) remaining FROM gift_daily_stock WHERE stock_date=CURRENT_DATE'.($locationId!==null?' AND location_id=?':' AND location_id IS NOT NULL').' GROUP BY gift_id';$stockStmt=$this->pdo->prepare($stockSql);$stockStmt->execute($locationId!==null?[$locationId]:[]);$stocks=[];foreach($stockStmt->fetchAll()as$stock)$stocks[(int)$stock['gift_id']] = (int)$stock['remaining'];foreach($rules as&$rule)$rule['stock_remaining']=$stocks[(int)$rule['gift_id']]??0;unset($rule);$analysis=null;try{$analysis=\App\Services\GiftProbabilityService::analyse(array_map(static fn(array$r):array=>['gift_id'=>$r['gift_id'],'campaign_role'=>$r['campaign_role'],'numerator'=>$r['numerator'],'denominator'=>$r['denominator'],'active'=>$r['active']],$rules),(int)$settings->get('fixed_max_batch_size',10000));}catch(\RuntimeException){}
        $batchState=null;$batchStateError=null;$outdatedLocations=[];$recoveryLocations=[];$batchService=new FixedBatchService($this->pdo,$settings,$this->audit);
        if($locationId!==null){try{$batchState=$batchService->state($locationId);if($batchState['recovery_required'])$recoveryLocations[]=['id'=>$locationId,'name'=>$batchState['location']['name'],'batch_ids'=>array_column($batchState['batches'],'id')];}catch(\RuntimeException$e){$batchStateError=$e->getMessage();}}
        else{foreach($locations as$location){try{$state=$batchService->state((int)$location['id']);if(!$state['configuration']['uses_override']&&$state['reset_required'])$outdatedLocations[]=['id'=>(int)$location['id'],'name'=>$location['name'],'batch_ids'=>array_column($state['batches'],'id')];if(!$state['configuration']['uses_override']&&$state['recovery_required'])$recoveryLocations[]=['id'=>(int)$location['id'],'name'=>$location['name'],'batch_ids'=>array_column($state['batches'],'id')];}catch(\RuntimeException){}}}
        View::render('admin/probabilities',compact('locations','locationId','usesOverride','activeMode','rules','analysis','batchState','batchStateError','outdatedLocations','recoveryLocations')+['title'=>'Configuration des gains']);
    }

    public function resetFixedBatch(): never
    {
        AdminMiddleware::requireSuperAdmin();if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}$this->csrf();$locationId=(int)($_POST['location_id']??0);if($locationId<1){flash('error','Point de vente invalide.');redirect('/admin/probabilities');}
        $recoveryConfirmed=hash_equals('CLOTURER LE LOT INCOHERENT',(string)($_POST['recovery_confirmation']??''));try{$result=(new FixedBatchService($this->pdo,new SettingService($this->pdo),$this->audit))->reset($locationId,$recoveryConfirmed);if(!$result['reset'])flash('success','Aucun lot actif à réinitialiser.');elseif($result['recovered_quota_inconsistency']??false)flash('success','Ancien lot clôturé. Nouveau lot : 0/'.(int)$result['configuration']['analysis']['scale'].' — prêt à démarrer.');else flash('success','Le lot actuel a été clôturé. Le prochain tirage démarrera un nouveau lot à zéro.');}catch(Throwable$e){Logger::error('Manual fixed batch reset failed',$e,['location_id'=>$locationId]);try{$this->audit->log('fixed_batch_manual_reset_failed','fixed_batch',null,['location_id'=>$locationId,'reset_reason'=>'manual_batch_reset','status'=>'failure']);}catch(Throwable){}flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de réinitialiser le lot.');}
        redirect('/admin/probabilities?location_id='.$locationId);
    }

    public function giftForm(): void
    {
        AdminMiddleware::requireManager();
        $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        $gift = null;
        if ($id) {
            $stmt = $this->pdo->prepare('SELECT * FROM gifts WHERE id=? AND deleted_at IS NULL'); $stmt->execute([$id]); $gift = $stmt->fetch();
            if (!$gift) { http_response_code(404); exit('Cadeau introuvable.'); }
        }
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            $name = trim((string) ($_POST['name'] ?? ''));
            $nameLength = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
            if ($name === '' || $nameLength > 160) $errors[] = 'Le nom est requis (160 caractères maximum).';
            $oldImagePath = $gift['image_path'] ?? null;
            $imagePath = $oldImagePath;
            $uploadedImagePath = null;
            if (!$errors && isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $uploadedImagePath = (new UploadService())->giftImage($_FILES['image']);
                    $imagePath = $uploadedImagePath;
                } catch (\RuntimeException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            if (!$errors) {
                $values = [$name, trim((string) ($_POST['description'] ?? '')) ?: null, $imagePath, isset($_POST['active']) ? 1 : 0, (int) ($_POST['display_order'] ?? 0)];
                try {
                    $this->pdo->beginTransaction();
                    CampaignLockService::acquire($this->pdo);
                    $before=$this->fixedConfigurationFingerprints();
                    if ($id) {
                        $this->pdo->prepare('UPDATE gifts SET name=?,description=?,image_path=?,active=?,display_order=?,updated_at=NOW() WHERE id=?')->execute([...$values,$id]);
                        $action = 'gift_updated';
                    } else {
                        $this->pdo->prepare('INSERT INTO gifts (name,description,image_path,active,display_order,created_at,updated_at) VALUES (?,?,?,?,?,NOW(),NOW())')->execute($values);
                        $id = (int) $this->pdo->lastInsertId();
                        $action = 'gift_created';
                    }
                    $resets=$this->resetChangedFixedBatches($before,'gift_activation_change');
                    $this->audit->log($action, 'gift', $id,['affected_locations'=>$resets['changed'],'automatically_reset_locations'=>$resets['reset']]);
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    if ($uploadedImagePath !== null) {
                        (new UploadService())->deleteManagedImage($uploadedImagePath, 'gifts');
                    }
                    Logger::error('Gift save failed', $e, ['gift_id' => $id ?: null]);
                    $errors[] = $e instanceof \RuntimeException ? $e->getMessage() : 'Impossible d’enregistrer le cadeau.';
                }
                if (!$errors) {
                    if ($uploadedImagePath !== null && $oldImagePath && $oldImagePath !== $uploadedImagePath) {
                        $shared = $this->pdo->prepare('SELECT COUNT(*) FROM gifts WHERE image_path = ? AND id <> ?');
                        $shared->execute([$oldImagePath, $id]);
                        if ((int) $shared->fetchColumn() === 0) {
                            (new UploadService())->deleteManagedImage($oldImagePath, 'gifts');
                        }
                    }
                    flash('success', 'Cadeau enregistré.');
                    redirect('/admin/gifts');
                }
            }
            $gift = array_merge($gift ?: [], $_POST, ['image_path' => $imagePath]);
        }
        View::render('admin/gift-form', compact('gift','errors') + ['title' => $id ? 'Modifier le cadeau' : 'Ajouter un cadeau']);
    }

    public function stock(): void
    {
        AdminMiddleware::requireManager();
        $date = $_GET['date'] ?? $_POST['date'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
        $locations = $this->pdo->query('SELECT id,name FROM locations WHERE deleted_at IS NULL ORDER BY active DESC,name')->fetchAll();
        $locationId = (int) ($_GET['location_id'] ?? $_POST['location_id'] ?? ($locations[0]['id'] ?? 0));
        $globalLocations=$this->pdo->query('SELECT id,name FROM locations WHERE active=1 AND deleted_at IS NULL ORDER BY name')->fetchAll();
        $globalGifts=$this->pdo->query('SELECT id,name FROM gifts WHERE active=1 AND is_no_prize=0 AND deleted_at IS NULL ORDER BY display_order,id')->fetchAll();
        $globalPreview=null;$globalInput=['global_date'=>date('Y-m-d'),'target_scope'=>'all','location_ids'=>[],'operation'=>'set','existing_policy'=>'skip','global_stock'=>[]];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            if(($_POST['form_type']??'location_stock')==='global_stock'){
                $globalInput=['global_date'=>(string)($_POST['global_date']??''),'target_scope'=>(string)($_POST['target_scope']??'all'),'location_ids'=>(array)($_POST['location_ids']??[]),'operation'=>(string)($_POST['operation']??'set'),'existing_policy'=>(string)($_POST['existing_policy']??'skip'),'global_stock'=>(array)($_POST['global_stock']??[])];
                $targetIds=$globalInput['target_scope']==='selected'?$globalInput['location_ids']:[];$service=new GlobalStockService($this->pdo,$this->audit);
                try{
                    if(!in_array($globalInput['target_scope'],['all','selected'],true))throw new \RuntimeException('Cible de stock invalide.');
                    if($globalInput['target_scope']==='selected'&&!$targetIds)throw new \RuntimeException('Sélectionnez au moins un point de vente.');
                    if(($_POST['global_action']??'preview')==='apply'){
                        if(($_POST['confirmation']??'')!=='APPLIQUER')throw new \RuntimeException('La confirmation APPLIQUER est requise.');
                        $applied=$service->apply($globalInput['global_date'],$targetIds,$globalInput['global_stock'],$globalInput['operation'],$globalInput['existing_policy']);
                        if((int)$applied['applied_count']===0)flash('success','Aucune modification détectée. Le lot actuel a été conservé.');elseif($applied['reset_location_ids'])flash('success','Stock enregistré. Le lot de tirage a été réinitialisé pour '.count($applied['reset_location_ids']).' point(s) de vente.');else flash('success',number_format((int)$applied['applied_count'],0,',',' ').' lignes de stock ont été mises à jour sans modifier les quantités déjà distribuées.');redirect('/admin/stock?date='.$applied['date'].'&location_id='.$locationId);
                    }
                    $globalPreview=$service->preview($globalInput['global_date'],$targetIds,$globalInput['global_stock'],$globalInput['operation'],$globalInput['existing_policy']);
                }catch(Throwable$e){flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de préparer le stock global.');}
            }else{
                $this->pdo->beginTransaction();
                try {
                    CampaignLockService::acquire($this->pdo);
                    (new LocationService($this->pdo, new SettingService($this->pdo)))->resolveId($locationId, true);
                    $find = $this->pdo->prepare('SELECT initial_stock,remaining_stock FROM gift_daily_stock WHERE location_id=? AND gift_id=? AND stock_date=? FOR UPDATE');
                    $insert = $this->pdo->prepare('INSERT INTO gift_daily_stock (location_id,gift_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,?,?,?,NOW(),NOW())');
                    $update = $this->pdo->prepare('UPDATE gift_daily_stock SET initial_stock=?,remaining_stock=?,updated_at=NOW() WHERE location_id=? AND gift_id=? AND stock_date=?');
                    $changes=[];foreach ((array) ($_POST['stock'] ?? []) as $giftId => $raw) {
                        $newInitial = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                        if ($newInitial === false) throw new \RuntimeException('Les stocks doivent être des entiers positifs.');
                        $find->execute([$locationId,(int)$giftId,$date]); $row=$find->fetch();
                        if ($row) {$distributed=(int)$row['initial_stock']-(int)$row['remaining_stock'];if ($newInitial < $distributed) throw new \RuntimeException("Le stock ne peut pas être inférieur aux {$distributed} cadeaux déjà distribués.");$newRemaining=$newInitial-$distributed;if($newInitial===(int)$row['initial_stock']&&$newRemaining===(int)$row['remaining_stock'])continue;$update->execute([$newInitial,$newRemaining,$locationId,(int)$giftId,$date]);$changes[]=['gift_id'=>(int)$giftId,'previous_initial'=>(int)$row['initial_stock'],'previous_remaining'=>(int)$row['remaining_stock'],'new_initial'=>$newInitial,'new_remaining'=>$newRemaining];}
                        elseif($newInitial>0){$insert->execute([$locationId,(int)$giftId,$date,$newInitial,$newInitial]);$changes[]=['gift_id'=>(int)$giftId,'previous_initial'=>0,'previous_remaining'=>0,'new_initial'=>$newInitial,'new_remaining'=>$newInitial];}
                    }
                    $reset=false;$today=(string)$this->pdo->query('SELECT CURRENT_DATE')->fetchColumn();if($changes&&$date===$today)$reset=(new FixedBatchService($this->pdo,new SettingService($this->pdo),$this->audit))->resetInTransaction($locationId,'current_day_location_stock_change')['reset'];
                    $this->audit->log('stock_updated','stock',null,['date'=>$date,'location_id'=>$locationId,'changes'=>$changes,'batch_automatically_reset'=>$reset]); $this->pdo->commit();
                    if(!$changes)flash('success','Aucune modification détectée. Le lot actuel a été conservé.');elseif($date===$today)flash('success','Stock enregistré. Le lot de tirage a été réinitialisé pour ce point de vente.');else flash('success','Stock enregistré. Le lot actuel a été conservé car la date modifiée est future.');redirect('/admin/stock?date='.$date.'&location_id='.$locationId);
                } catch (Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de mettre à jour le stock.'); }
            }
        }
        $stmt=$this->pdo->prepare('SELECT g.id,g.name,COALESCE(s.initial_stock,0) initial_stock,COALESCE(s.remaining_stock,0) remaining_stock FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.location_id=? AND s.stock_date=? WHERE g.is_no_prize=0 AND g.deleted_at IS NULL ORDER BY g.display_order,g.id');$stmt->execute([$locationId,$date]);$stocks=$stmt->fetchAll();
        View::render('admin/stock',compact('date','stocks','locations','locationId','globalLocations','globalGifts','globalPreview','globalInput')+['title'=>'Stock journalier']);
    }

    public function locations(): void
    {
        AdminMiddleware::requireManager();
        $settings = new SettingService($this->pdo); $service = new LocationService($this->pdo, $settings);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf(); $action=(string)($_POST['action']??'save'); $id=(int)($_POST['id']??0);
            if ($action === 'delete') {
                AdminMiddleware::requireSuperAdmin();
                try {
                    $result=(new SafeDeletionService($this->pdo,$this->audit))->removeLocation($id);
                    flash('success',$result['message']);
                } catch (Throwable $e) {
                    flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de supprimer ce point de vente.');
                }
                redirect('/admin/locations');
            }
            try {
                $this->pdo->beginTransaction();
                if ($action === 'regenerate') {
                    $code=$service->createCode();$stmt=$this->pdo->prepare('UPDATE locations SET web_link_code=?,updated_at=NOW() WHERE id=?');$stmt->execute([$code,$id]);
                    if(!$stmt->rowCount())throw new \RuntimeException('Point de vente introuvable.');
                    $this->audit->log('location_link_regenerated','location',$id);flash('success','Le lien a été régénéré. L’ancien lien est désormais invalide.');
                } elseif ($action === 'toggle') {
                    $this->pdo->prepare('UPDATE locations SET active=NOT active,updated_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([$id]);$this->audit->log('location_toggled','location',$id);flash('success','Statut du point de vente mis à jour.');
                } else {
                    $name=trim((string)($_POST['name']??'')); if($name==='' || (function_exists('mb_strlen')?mb_strlen($name):strlen($name))>160)throw new \RuntimeException('Le nom est requis (160 caractères maximum).');
                    $override=in_array($_POST['distribution_mode_override']??'', [PrizeDistributionService::RANDOM,PrizeDistributionService::FIXED],true)?$_POST['distribution_mode_override']:null;
                    if($override===PrizeDistributionService::FIXED){$probabilityService=new \App\Services\GiftProbabilityService($this->pdo,$settings);$analysis=\App\Services\GiftProbabilityService::analyse($probabilityService->effectiveRules($id?:null),(int)$settings->get('fixed_max_batch_size',10000));if(!$analysis['fixed_batch_allowed'])throw new \RuntimeException('Ces probabilités produisent un lot exact trop grand pour activer ce mode.');}
                    if($id){$this->pdo->prepare('UPDATE locations SET name=?,active=?,distribution_mode_override=?,updated_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([$name,isset($_POST['active'])?1:0,$override,$id]);$event='location_updated';}
                    else{$slug=LocationService::slugify($name);$base=$slug;$n=2;while($this->slugExists($slug))$slug=$base.'-'.$n++;$this->pdo->prepare('INSERT INTO locations (name,slug,web_link_code,active,distribution_mode_override,created_at,updated_at) VALUES (?,?,?,?,?,NOW(),NOW())')->execute([$name,$slug,$service->createCode(),isset($_POST['active'])?1:0,$override]);$id=(int)$this->pdo->lastInsertId();$event='location_created';}
                    $this->audit->log($event,'location',$id,['mode_override'=>$override]);flash('success','Point de vente enregistré.');
                }
                $this->pdo->commit();
            } catch (Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de mettre à jour le point de vente.'); }
            redirect('/admin/locations');
        }
        $rows=$this->pdo->query("SELECT l.*,COALESCE(st.remaining,0) remaining,COALESCE(x.spins_today,0) spins_today,COALESCE(x.spins_total,0) spins_total,fb.batch_number,fb.batch_length,fb.used_positions FROM locations l LEFT JOIN (SELECT location_id,SUM(remaining_stock) remaining FROM gift_daily_stock WHERE stock_date=CURRENT_DATE GROUP BY location_id) st ON st.location_id=l.id LEFT JOIN (SELECT location_id,SUM(DATE(created_at)=CURRENT_DATE) spins_today,COUNT(*) spins_total FROM spins WHERE location_id IS NOT NULL GROUP BY location_id)x ON x.location_id=l.id LEFT JOIN (SELECT b.location_id,b.batch_number,b.batch_length,SUM(p.consumed_at IS NOT NULL) used_positions FROM fixed_batches b JOIN fixed_batch_positions p ON p.batch_id=b.id WHERE b.status='active' GROUP BY b.id,b.location_id,b.batch_number,b.batch_length)fb ON fb.location_id=l.id WHERE l.deleted_at IS NULL ORDER BY l.name")->fetchAll();
        $deletion=new SafeDeletionService($this->pdo,$this->audit);foreach($rows as&$row){$row['public_url']=$service->publicUrl($row['web_link_code']);if(!(bool)$row['active'])$row['deletion']=$deletion->locationDisposition((int)$row['id']);}unset($row);
        View::render('admin/locations',compact('rows')+['title'=>'Points de vente']);
    }

    public function location(): void
    {
        AdminMiddleware::requireManager();$id=(int)($_GET['id']??0);$settings=new SettingService($this->pdo);$service=new LocationService($this->pdo,$settings);
        $stmt=$this->pdo->prepare("SELECT l.*,COALESCE(SUM(s.remaining_stock),0) remaining FROM locations l LEFT JOIN gift_daily_stock s ON s.location_id=l.id AND s.stock_date=CURRENT_DATE WHERE l.id=? AND l.deleted_at IS NULL GROUP BY l.id");$stmt->execute([$id]);$location=$stmt->fetch();if(!$location){http_response_code(404);exit('Point de vente introuvable.');}
        $stats=$this->pdo->prepare("SELECT COUNT(*) spins,SUM(DATE(created_at)=CURRENT_DATE) spins_today FROM spins WHERE location_id=?");$stats->execute([$id]);$stats=$stats->fetch();
        $batch=$this->pdo->prepare("SELECT b.batch_number,b.batch_length,SUM(p.consumed_at IS NOT NULL) used_positions FROM fixed_batches b JOIN fixed_batch_positions p ON p.batch_id=b.id WHERE b.location_id=? AND b.status='active' GROUP BY b.id,b.batch_number,b.batch_length LIMIT 1");$batch->execute([$id]);$batch=$batch->fetch();
        $publicUrl=$service->publicUrl($location['web_link_code']);View::render('admin/location',compact('location','stats','batch','publicUrl')+['title'=>$location['name']]);
    }

    public function exportLocations(): never
    {
        AdminMiddleware::requireManager();$service=new LocationService($this->pdo,new SettingService($this->pdo));$rows=$this->pdo->query('SELECT name,slug,active,web_link_code FROM locations WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="points-de-vente-'.date('Y-m-d-His').'.csv"');header('Cache-Control: no-store');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Point de vente','Slug','Statut','URL publique'],';');foreach($rows as$row)fputcsv($out,array_map([CsvService::class,'spreadsheetSafe'],[$row['name'],$row['slug'],$row['active']?'Actif':'Inactif',$service->publicUrl($row['web_link_code'])]),';');fclose($out);exit;
    }

    public function participants(): void
    {
        AdminMiddleware::requireLogin();
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            AdminMiddleware::requireManager();
            $this->csrf(); if (!(new SettingService($this->pdo))->bool('allow_admin_reset',true)) { flash('error','La réinitialisation est désactivée.'); redirect('/admin/participants'); }
            $id=(int)($_POST['participation_id']??0);$this->pdo->beginTransaction();
            try{$stmt=$this->pdo->prepare("UPDATE participations SET status='cancelled',cancelled_at=NOW(),updated_at=NOW() WHERE id=? AND status IN ('reserved','completed')");$stmt->execute([$id]);if($stmt->rowCount()!==1)throw new \RuntimeException('Participation déjà réinitialisée ou introuvable.');$this->audit->log('participation_reset','participation',$id);$this->pdo->commit();flash('success','Participation réinitialisée. L’historique a été conservé.');}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();flash('error',$e->getMessage());}redirect('/admin/participants');
        }
        $p=new Paginator();$where=[];$args=[];$q=trim((string)($_GET['q']??''));if($q!==''){$where[]='(p.full_name LIKE ? OR p.phone_original LIKE ? OR p.phone_normalized LIKE ?)';$like="%{$q}%";array_push($args,$like,$like,$like);}if(!empty($_GET['date'])){$where[]='DATE(pa.created_at)=?';$args[]=$_GET['date'];}if(!empty($_GET['status'])){$where[]='pa.status=?';$args[]=$_GET['status'];}if(!empty($_GET['result'])){$where[]='s.result=?';$args[]=$_GET['result'];}if(!empty($_GET['location_id'])){$where[]='pa.location_id=?';$args[]=(int)$_GET['location_id'];}$sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';
        $count=$this->pdo->prepare("SELECT COUNT(*) FROM participations pa JOIN participants p ON p.id=pa.participant_id LEFT JOIN spins s ON s.participation_id=pa.id {$sqlWhere}");$count->execute($args);$total=(int)$count->fetchColumn();
        $stmt=$this->pdo->prepare("SELECT pa.id participation_id,pa.status,pa.created_at played_at,p.full_name,p.phone_original,p.phone_normalized,s.result,g.name gift_name,d.name device_name,d.device_uuid,l.name location_name,r.public_id receipt_id FROM participations pa JOIN participants p ON p.id=pa.participant_id LEFT JOIN spins s ON s.participation_id=pa.id LEFT JOIN gifts g ON g.id=s.gift_id LEFT JOIN devices d ON d.id=pa.device_id LEFT JOIN locations l ON l.id=pa.location_id LEFT JOIN receipts r ON r.participation_id=pa.id AND r.status='claimed' {$sqlWhere} ORDER BY pa.created_at DESC LIMIT {$p->perPage} OFFSET {$p->offset()}");$stmt->execute($args);$rows=$stmt->fetchAll();$locations=$this->pdo->query('SELECT id,name,active,deleted_at FROM locations ORDER BY name')->fetchAll();$exportStart=(new \DateTimeImmutable('-29 days'))->format('Y-m-d');$exportEnd=date('Y-m-d');
        View::render('admin/participants',compact('rows','p','total','locations','exportStart','exportEnd')+['title'=>'Participants']);
    }

    public function exportParticipants(): never
    {
        AdminMiddleware::requireLogin();if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}$this->csrf();
        try{$service=new ParticipantExportService($this->pdo);$filters=$service->filters((string)($_POST['date_from']??''),(string)($_POST['date_to']??''),isset($_POST['complete_history']),(array)($_POST['location_ids']??[]));$format=(string)($_POST['format']??'csv');if(!in_array($format,['csv','excel'],true))throw new \RuntimeException('Format d’export invalide.');$summary=$service->summary($filters);$count=(int)$summary['totals']['participants'];$exportRows=$service->rows($filters);$this->audit->log('participants_global_exported','participation',null,['date_from'=>$filters['start'],'date_to'=>$filters['end'],'complete_history'=>$filters['start']===null,'location_ids'=>$filters['location_ids'],'format'=>$format,'record_count'=>$count]);$stamp=date('Y-m-d-His');header('Cache-Control: private, no-store, no-cache, must-revalidate');header('Pragma: no-cache');header('X-Content-Type-Options: nosniff');if($format==='csv'){header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="participations-globales-'.$stamp.'.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,ParticipantExportService::HEADERS,';');foreach($exportRows as$row)fputcsv($out,array_map([CsvService::class,'spreadsheetSafe'],ParticipantExportService::csvRow($row)),';');fclose($out);exit;}header('Content-Type: application/vnd.ms-excel; charset=UTF-8');header('Content-Disposition: attachment; filename="participations-globales-'.$stamp.'.xml"');$out=fopen('php://output','wb');$writer=new ExcelXmlWriter($out);$writer->begin();$period=$filters['start']===null?'Historique complet':$filters['start'].' au '.$filters['end'];$summaryRows=[['Récapitulatif global','Valeur'],['Période',$period],['Participations',(int)$summary['totals']['participants']],['Tours',(int)$summary['totals']['spins']],['Gagnants',(int)$summary['totals']['winners']],['Cadeaux distribués',(int)$summary['totals']['gifts']],[],['Point de vente','Participations','Cadeaux distribués']];foreach($summary['locations']as$location)$summaryRows[]=[$location['location_name'],(int)$location['participants'],(int)$location['gifts']];$writer->sheet('Récapitulatif global',$summaryRows,[220,120,140]);$columns=[90,180,120,180,100,90,220,90,140,150,130,120];$all=(function()use($exportRows){yield ParticipantExportService::HEADERS;foreach($exportRows as$row)yield ParticipantExportService::csvRow($row);})();$writer->sheet('Toutes les participations',$all,$columns);foreach($service->locations($filters)as$location){$id=$location['location_id']===null?0:(int)$location['location_id'];$locationRows=(function()use($service,$filters,$id){yield ParticipantExportService::HEADERS;foreach($service->rows($filters,$id)as$row)yield ParticipantExportService::csvRow($row);})();$writer->sheet((string)$location['name'],$locationRows,$columns);}$writer->end();fclose($out);exit;}catch(\RuntimeException$e){flash('error',$e->getMessage());redirect('/admin/participants');}
    }

    public function winners(): void
    {
        AdminMiddleware::requireLogin();
        $p = new Paginator();
        $repository = new WinnerRepository($this->pdo);
        $total = $repository->count($_GET);
        $rows = $repository->paginated($_GET, $p->perPage, $p->offset());
        $gifts = $this->pdo->query('SELECT id,name FROM gifts WHERE is_no_prize=0 ORDER BY name')->fetchAll();
        $locations=$this->pdo->query('SELECT id,name FROM locations ORDER BY name')->fetchAll();
        View::render('admin/winners',compact('rows','p','total','gifts','locations')+['title'=>'Gagnants']);
    }

    public function exportWinners(): never
    {
        AdminMiddleware::requireLogin();
        $rows = (new WinnerRepository($this->pdo))->allForExport($_GET);
        $filename = 'gagnants-' . date('Y-m-d-His') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new \RuntimeException('Impossible de générer le fichier CSV.');
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Référence','Participant','Téléphone','Point de vente','Résultat roue','Cadeaux attribués','Mode de tirage','Statut','Date du gain','Date de confirmation','Date de récupération','Appareil','ID gagnant','ID participation'], ';');
        $statuses = ['won' => 'Gagné', 'confirmed' => 'Confirmé', 'collected' => 'Récupéré', 'cancelled' => 'Annulé'];
        foreach ($rows as $row) {
            fputcsv($output, array_map([CsvService::class, 'spreadsheetSafe'], [
                $row['reference_code'],
                $row['full_name'],
                $row['phone_original'],
                $row['location_name'],
                $row['gift_name'],
                $row['awards'],
                $row['distribution_mode'],
                $statuses[$row['status']] ?? $row['status'],
                $row['won_at'],
                $row['confirmed_at'],
                $row['collected_at'],
                $row['device_name'],
                $row['id'],
                $row['participation_id'],
            ]), ';');
        }
        fclose($output);
        exit;
    }

    public function receiptImage(): never
    {
        AdminMiddleware::requireLogin();$publicId=(string)($_GET['id']??'');
        if(!preg_match('/^[a-f0-9]{32}$/',$publicId)){http_response_code(404);exit('Ticket introuvable.');}
        $stmt=$this->pdo->prepare("SELECT private_path,mime_type,file_size FROM receipts WHERE public_id=? AND status='claimed' LIMIT 1");$stmt->execute([$publicId]);$receipt=$stmt->fetch();
        $file=$receipt?(new ReceiptStorage())->absolutePath((string)$receipt['private_path']):null;
        if(!$receipt||$file===null){http_response_code(404);exit('Ticket introuvable.');}
        header('Content-Type: '.$receipt['mime_type']);header('Content-Length: '.filesize($file));header('Content-Disposition: inline; filename="ticket.'.pathinfo($file,PATHINFO_EXTENSION).'"');header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');readfile($file);exit;
    }

    public function winner(): void
    {
        AdminMiddleware::requireLogin();$id=(int)($_GET['id']??$_POST['id']??0);
        if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$action=$_POST['action']??'';$map=['confirm'=>['confirmed','confirmed_at',"status='won'"],'collect'=>['collected','collected_at',"status IN ('won','confirmed')"],'cancel'=>['cancelled','cancelled_at',"status IN ('won','confirmed')"]];if(isset($map[$action])){[$status,$dateCol,$allowed]=$map[$action];$stmt=$this->pdo->prepare("UPDATE winners SET status=?,{$dateCol}=NOW(),updated_at=NOW() WHERE id=? AND {$allowed}");$stmt->execute([$status,$id]);if($stmt->rowCount()){if($action==='collect')$this->pdo->prepare("UPDATE spin_awards sa JOIN winners w ON w.spin_id=sa.spin_id SET sa.collection_status='collected',sa.collected_at=NOW(),sa.updated_at=NOW() WHERE w.id=?")->execute([$id]);if($action==='cancel')$this->pdo->prepare("UPDATE spin_awards sa JOIN winners w ON w.spin_id=sa.spin_id SET sa.collection_status='cancelled',sa.updated_at=NOW() WHERE w.id=?")->execute([$id]);$this->audit->log('winner_'.$action,'winner',$id);flash('success','Statut du gagnant mis à jour.');}else flash('error','Cette action n’est pas autorisée ou a déjà été effectuée.');}redirect('/admin/winner?id='.$id);}
        $stmt=$this->pdo->prepare("SELECT w.*,p.full_name,p.phone_original,p.phone_normalized,g.name gift_name,d.name device_name,d.device_uuid,l.name location_name,s.distribution_mode FROM winners w JOIN participants p ON p.id=w.participant_id JOIN gifts g ON g.id=w.gift_id JOIN spins s ON s.id=w.spin_id LEFT JOIN devices d ON d.id=s.device_id LEFT JOIN locations l ON l.id=w.location_id WHERE w.id=?");$stmt->execute([$id]);$winner=$stmt->fetch();if(!$winner){http_response_code(404);exit('Gagnant introuvable.');}$awardsStmt=$this->pdo->prepare('SELECT g.name,sa.quantity,sa.collection_status FROM spin_awards sa JOIN gifts g ON g.id=sa.gift_id WHERE sa.spin_id=? ORDER BY sa.id');$awardsStmt->execute([$winner['spin_id']]);$awards=$awardsStmt->fetchAll();View::render('admin/winner',compact('winner','awards')+['title'=>'Détail du gagnant']);
    }

    public function spins(): void
    {
        AdminMiddleware::requireLogin();$p=new Paginator();$where=[];$args=[];foreach(['gift'=>'s.gift_id','result'=>'s.result','device'=>'s.device_id','location_id'=>'s.location_id'] as$key=>$col)if(!empty($_GET[$key])){$where[]="$col=?";$args[]=$_GET[$key];}if(!empty($_GET['date'])){$where[]='DATE(s.created_at)=?';$args[]=$_GET['date'];}$sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';$count=$this->pdo->prepare("SELECT COUNT(*) FROM spins s {$sqlWhere}");$count->execute($args);$total=(int)$count->fetchColumn();$stmt=$this->pdo->prepare("SELECT s.*,p.full_name,p.phone_normalized,g.name gift_name,d.name device_name,d.device_uuid,l.name location_name,COALESCE(a.awards,g.name) awards FROM spins s JOIN participants p ON p.id=s.participant_id LEFT JOIN gifts g ON g.id=s.gift_id LEFT JOIN devices d ON d.id=s.device_id LEFT JOIN locations l ON l.id=s.location_id LEFT JOIN (SELECT sa.spin_id,GROUP_CONCAT(CONCAT(ga.name,' ×',sa.quantity) ORDER BY sa.id SEPARATOR ' + ') awards FROM spin_awards sa JOIN gifts ga ON ga.id=sa.gift_id GROUP BY sa.spin_id)a ON a.spin_id=s.id {$sqlWhere} ORDER BY s.created_at DESC LIMIT {$p->perPage} OFFSET {$p->offset()}");$stmt->execute($args);$rows=$stmt->fetchAll();$gifts=$this->pdo->query('SELECT id,name FROM gifts ORDER BY name')->fetchAll();$devices=$this->pdo->query('SELECT id,COALESCE(name,device_uuid) name FROM devices ORDER BY name')->fetchAll();$locations=$this->pdo->query('SELECT id,name FROM locations ORDER BY name')->fetchAll();View::render('admin/spins',compact('rows','p','total','gifts','devices','locations')+['title'=>'Historique des tours']);
    }

    public function devices(): void
    {
        AdminMiddleware::requireManager();if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$id=(int)($_POST['id']??0);$this->pdo->prepare('UPDATE devices SET name=?,active=?,updated_at=NOW() WHERE id=?')->execute([trim((string)($_POST['name']??''))?:null,isset($_POST['active'])?1:0,$id]);$this->audit->log('device_updated','device',$id);flash('success','Appareil mis à jour.');redirect('/admin/devices');}$rows=$this->pdo->query("SELECT d.*,COALESCE(x.total_spins,0) total_spins,COALESCE(x.spins_today,0) spins_today FROM devices d LEFT JOIN (SELECT device_id,COUNT(*) total_spins,SUM(DATE(created_at)=CURRENT_DATE) spins_today FROM spins WHERE device_id IS NOT NULL GROUP BY device_id) x ON x.device_id=d.id ORDER BY d.created_at DESC")->fetchAll();View::render('admin/devices',compact('rows')+['title'=>'Appareils']);
    }

    public function statistics(): void
    {
        AdminMiddleware::requireLogin();
        $totals = $this->pdo->query("SELECT
            COALESCE((SELECT COUNT(*) FROM participants), 0) AS participants,
            COALESCE((SELECT COUNT(*) FROM spins), 0) AS spins,
            COALESCE((SELECT COUNT(*) FROM winners WHERE status <> 'cancelled'), 0) AS winners,
            COALESCE((SELECT COUNT(*) FROM spins WHERE result = 'no_prize'), 0) AS no_prize,
            COALESCE((SELECT COUNT(*) FROM winners WHERE status = 'collected'), 0) AS collected,
            COALESCE((SELECT SUM(ds.remaining_stock) FROM gift_daily_stock ds JOIN gifts dg ON dg.id=ds.gift_id LEFT JOIN locations dl ON dl.id=ds.location_id WHERE ds.stock_date=CURRENT_DATE AND dg.deleted_at IS NULL AND (ds.location_id IS NULL OR dl.deleted_at IS NULL)), 0) AS remaining")->fetch() ?: [];
        $totals = array_merge(['participants' => 0, 'spins' => 0, 'winners' => 0, 'no_prize' => 0, 'collected' => 0, 'remaining' => 0], $totals);
        $byDay = $this->pdo->query("SELECT DATE(created_at) AS day,
            COUNT(*) AS spins,
            COALESCE(SUM(CASE WHEN result = 'winner' THEN 1 ELSE 0 END), 0) AS winners
            FROM spins
            WHERE created_at >= CURRENT_DATE - INTERVAL 13 DAY
            GROUP BY DATE(created_at)
            ORDER BY day")->fetchAll();
        $byGift = $this->pdo->query("SELECT g.name,
            COALESCE(SUM(sa.quantity),0) AS won,
            COALESCE(SUM(CASE WHEN sa.collection_status = 'collected' THEN sa.quantity ELSE 0 END), 0) AS collected
            FROM gifts g
            LEFT JOIN spin_awards sa ON sa.gift_id = g.id AND sa.collection_status <> 'cancelled'
            WHERE g.is_no_prize = 0
            GROUP BY g.id, g.name
            ORDER BY won DESC, g.name")->fetchAll();
        $byDevice = $this->pdo->query("SELECT COALESCE(NULLIF(d.name, ''), d.device_uuid, 'Sans appareil') AS name,
            COUNT(*) AS spins,
            COALESCE(SUM(CASE WHEN s.result = 'winner' THEN 1 ELSE 0 END), 0) AS winners
            FROM spins s
            LEFT JOIN devices d ON d.id = s.device_id
            GROUP BY d.id, d.name, d.device_uuid
            ORDER BY spins DESC, name")->fetchAll();
        $byLocation=$this->pdo->query("SELECT l.name,COUNT(s.id) spins,COALESCE(SUM(s.result='winner'),0) winners,COALESCE(st.remaining,0) remaining FROM locations l LEFT JOIN spins s ON s.location_id=l.id LEFT JOIN (SELECT location_id,SUM(remaining_stock) remaining FROM gift_daily_stock WHERE stock_date=CURRENT_DATE GROUP BY location_id)st ON st.location_id=l.id GROUP BY l.id,l.name,st.remaining ORDER BY spins DESC,l.name")->fetchAll();
        $locations=$this->pdo->query('SELECT id,name FROM locations ORDER BY name')->fetchAll();$statisticsLocationId=(int)($_GET['location_id']??0);$probabilityStats=[];$fixedProgress=null;$statisticsMode=(string)(new SettingService($this->pdo))->get('campaign_prize_mode',PrizeDistributionService::RANDOM);try{$probabilityService=new \App\Services\GiftProbabilityService($this->pdo,new SettingService($this->pdo));$effective=$probabilityService->effectiveRules($statisticsLocationId?:null);if($statisticsLocationId){$modeStmt=$this->pdo->prepare('SELECT distribution_mode_override FROM locations WHERE id=?');$modeStmt->execute([$statisticsLocationId]);$statisticsMode=$modeStmt->fetchColumn()?:$statisticsMode;}$probabilityAnalysis=\App\Services\GiftProbabilityService::analyse($effective,(int)(new SettingService($this->pdo))->get('fixed_max_batch_size',10000));$spinCountStmt=$this->pdo->prepare('SELECT COUNT(*) FROM spins'.($statisticsLocationId?' WHERE location_id=?':''));$spinCountStmt->execute($statisticsLocationId?[$statisticsLocationId]:[]);$observedSpins=(int)$spinCountStmt->fetchColumn();$awardStmt=$this->pdo->prepare('SELECT sa.gift_id,COALESCE(SUM(sa.quantity),0) total FROM spin_awards sa JOIN spins s ON s.id=sa.spin_id'.($statisticsLocationId?' WHERE s.location_id=?':'').' GROUP BY sa.gift_id');$awardStmt->execute($statisticsLocationId?[$statisticsLocationId]:[]);$awarded=[];foreach($awardStmt->fetchAll()as$a)$awarded[(int)$a['gift_id']]=(int)$a['total'];$stockStmt=$this->pdo->prepare('SELECT gift_id,COALESCE(SUM(remaining_stock),0) remaining FROM gift_daily_stock WHERE stock_date=CURRENT_DATE'.($statisticsLocationId?' AND location_id=?':' AND location_id IS NOT NULL').' GROUP BY gift_id');$stockStmt->execute($statisticsLocationId?[$statisticsLocationId]:[]);$remaining=[];foreach($stockStmt->fetchAll()as$s)$remaining[(int)$s['gift_id']]=(int)$s['remaining'];foreach($effective as$rule)if((bool)$rule['active']&&in_array($rule['campaign_role'],['guaranteed','bonus'],true)){$configured=$rule['campaign_role']==='guaranteed'?1:(int)$rule['numerator']/(int)$rule['denominator'];$probabilityStats[]=$rule+['configured_fraction'=>$rule['campaign_role']==='guaranteed'?'1/1':$rule['numerator'].'/'.$rule['denominator'],'configured_percent'=>$configured*100,'awarded'=>$awarded[(int)$rule['gift_id']]??0,'observed_percent'=>$observedSpins?($awarded[(int)$rule['gift_id']]??0)/$observedSpins*100:0,'remaining'=>$remaining[(int)$rule['gift_id']]??0,'quota'=>$rule['campaign_role']==='bonus'?($probabilityAnalysis['quotas'][(int)$rule['gift_id']]??0):$probabilityAnalysis['scale']];}if($statisticsLocationId){$progress=$this->pdo->prepare("SELECT b.batch_number,b.batch_length,SUM(p.consumed_at IS NOT NULL) used_positions FROM fixed_batches b JOIN fixed_batch_positions p ON p.batch_id=b.id WHERE b.location_id=? AND b.status='active' GROUP BY b.id,b.batch_number,b.batch_length LIMIT 1");$progress->execute([$statisticsLocationId]);$fixedProgress=$progress->fetch();}}catch(\RuntimeException){}
        View::render('admin/statistics',compact('totals','byDay','byGift','byDevice','byLocation','locations','statisticsLocationId','probabilityStats','fixedProgress','statisticsMode')+['title'=>'Statistiques']);
    }

    public function admins(): void
    {
        AdminMiddleware::requireSuperAdmin();$edit=null;if(!empty($_GET['id'])){$stmt=$this->pdo->prepare('SELECT id,name,email,role,active FROM admins WHERE id=?');$stmt->execute([(int)$_GET['id']]);$edit=$stmt->fetch();}
        if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$email=Validator::email($_POST['email']??'');$role=in_array($_POST['role']??'', ['super_admin','admin','staff'],true)?$_POST['role']:null;$password=(string)($_POST['password']??'');if(!$name||!$email||!$role||(!$id&&strlen($password)<12)||($password!==''&&strlen($password)<12)){flash('error','Vérifiez les champs. Un nouveau mot de passe doit contenir au moins 12 caractères.');redirect('/admin/admins'.($id?'?id='.$id:''));}try{if($id){$sql='UPDATE admins SET name=?,email=?,role=?,active=?,updated_at=NOW()'.($password!==''?',password_hash=?':'').' WHERE id=?';$args=[$name,$email,$role,isset($_POST['active'])?1:0];if($password!=='')$args[]=password_hash($password,PASSWORD_DEFAULT);$args[]=$id;$this->pdo->prepare($sql)->execute($args);$action='admin_updated';}else{$this->pdo->prepare('INSERT INTO admins (name,email,password_hash,role,active,created_at,updated_at) VALUES (?,?,?,?,1,NOW(),NOW())')->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);$id=(int)$this->pdo->lastInsertId();$action='admin_created';}$this->audit->log($action,'admin',$id);flash('success','Administrateur enregistré.');}catch(Throwable){flash('error','Cet email est peut-être déjà utilisé.');}redirect('/admin/admins');}
        $rows=$this->pdo->query('SELECT id,name,email,role,active,last_login_at,created_at FROM admins ORDER BY created_at DESC')->fetchAll();View::render('admin/admins',compact('rows','edit')+['title'=>'Administrateurs']);
    }

    public function settings(): void
    {
        AdminMiddleware::requireManager();
        $service = new SettingService($this->pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            try {
                $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_POST['primary_color'] ?? '')) ? $_POST['primary_color'] : '#0f766e';
                $frontend = LocationService::normalizeFrontendUrl((string) ($_POST['web_frontend_base_url'] ?? ''));
                $logoPath = (string) $service->get('logo_path', '');
                if (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $logoPath = (new UploadService())->image($_FILES['logo'], 'branding');
                $mode = in_array($_POST['campaign_prize_mode'] ?? '', [PrizeDistributionService::RANDOM, PrizeDistributionService::FIXED], true) ? $_POST['campaign_prize_mode'] : PrizeDistributionService::RANDOM;
                $fixedMax=filter_var($_POST['fixed_max_batch_size']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if($fixedMax===false)throw new \RuntimeException('La taille maximale d’un lot doit être comprise entre 1 et 100 000.');
                if ($mode === PrizeDistributionService::FIXED) {
                    $probabilities=new \App\Services\GiftProbabilityService($this->pdo,$service);$global=\App\Services\GiftProbabilityService::analyse($probabilities->effectiveRules(),(int)$fixedMax);if(!$global['fixed_batch_allowed'])throw new \RuntimeException('La configuration globale dépasse la taille maximale du lot exact. Modifiez les ratios avant d’activer la répartition garantie.');
                    $customLocations=$this->pdo->query("SELECT id FROM locations WHERE deleted_at IS NULL AND probability_rules_override=1 AND (distribution_mode_override IS NULL OR distribution_mode_override='fixed_quota')")->fetchAll();foreach($customLocations as$custom){$analysis=\App\Services\GiftProbabilityService::analyse($probabilities->effectiveRules((int)$custom['id']),(int)$fixedMax);if(!$analysis['fixed_batch_allowed'])throw new \RuntimeException('Une configuration spécifique de point de vente dépasse la taille maximale du lot exact.');}
                }
                $oldMode = (string) $service->get('campaign_prize_mode', '');
                $values = [
                    'campaign_name'=>trim((string)($_POST['campaign_name']??'')), 'campaign_description'=>trim((string)($_POST['campaign_description']??'')),
                    'campaign_active'=>isset($_POST['campaign_active'])?'1':'0', 'timezone'=>in_array($_POST['timezone']??'',timezone_identifiers_list(),true)?$_POST['timezone']:'Africa/Casablanca',
                    'max_spins_per_phone'=>'1', 'allow_admin_reset'=>isset($_POST['allow_admin_reset'])?'1':'0', 'device_validation_enabled'=>isset($_POST['device_validation_enabled'])?'1':'0',
                    'primary_color'=>$color, 'logo_path'=>$logoPath, 'web_frontend_base_url'=>$frontend, 'campaign_prize_mode'=>$mode,'fixed_max_batch_size'=>(string)$fixedMax,
                ];
                $this->pdo->beginTransaction();
                $service->save($values);
                $this->audit->log('settings_updated','settings',null,['old_mode'=>$oldMode,'new_mode'=>$mode]);
                $this->pdo->commit();
                flash('success','Paramètres enregistrés. Les liens des points de vente utilisent désormais l’URL configurée.');
            } catch (\PDOException $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                Logger::error('Settings database update failed', $e);
                flash('error','Impossible d’enregistrer les paramètres pour le moment. Réessayez plus tard.');
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                flash('error',$e->getMessage());
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                Logger::error('Settings update failed', $e);
                flash('error','Impossible d’enregistrer les paramètres pour le moment. Réessayez plus tard.');
            }
            redirect('/admin/settings');
        }
        $settings=$service->all();
        $probabilityAnalysis=null;try{$probabilityAnalysis=\App\Services\GiftProbabilityService::analyse((new \App\Services\GiftProbabilityService($this->pdo,$service))->effectiveRules(),(int)$service->get('fixed_max_batch_size',10000));}catch(\RuntimeException){}
        $resetCounts=Session::isSuperAdmin()?(new CampaignResetService($this->pdo,$this->audit))->preview():null;
        View::render('admin/settings',compact('settings','probabilityAnalysis','resetCounts')+['title'=>'Paramètres']);
    }

    public function campaignReset(): void
    {
        AdminMiddleware::requireSuperAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit('Méthode non autorisée.');
        }
        $this->csrf();
        if (!hash_equals('EFFACER TOUT', (string) ($_POST['confirmation'] ?? ''))) {
            flash('error', 'Saisissez exactement EFFACER TOUT pour confirmer.');
            redirect('/admin/settings');
        }
        $adminId=(int)(Session::user()['id']??0);
        $stmt=$this->pdo->prepare("SELECT password_hash FROM admins WHERE id=? AND active=1 AND role='super_admin' LIMIT 1");
        $stmt->execute([$adminId]);
        $hash=$stmt->fetchColumn();
        if (!$hash || !password_verify((string)($_POST['password']??''),(string)$hash)) {
            usleep(350000);
            flash('error', 'Mot de passe administrateur incorrect.');
            redirect('/admin/settings');
        }
        $resetService=new CampaignResetService($this->pdo,$this->audit);
        $targetCounts=$resetService->preview();
        try {
            $resetService->reset();
            flash('success','Données de campagne réinitialisées avec succès.');
        } catch (Throwable $e) {
            Logger::error('Campaign reset failed',$e,['admin_id'=>$adminId]);
            try {$this->audit->log('campaign_data_reset','campaign',null,['status'=>'failure','deleted_counts'=>array_fill_keys(array_keys($targetCounts),0),'target_counts'=>$targetCounts]);} catch (Throwable) {}
            flash('error','La réinitialisation a échoué. Aucune donnée n’a été supprimée.');
        }
        redirect('/admin/settings');
    }

    private function slugExists(string $slug): bool
    {
        $stmt=$this->pdo->prepare('SELECT 1 FROM locations WHERE slug=?');$stmt->execute([$slug]);return(bool)$stmt->fetchColumn();
    }

    /** @return array<int,string> Effective fixed-quota fingerprints keyed by location. */
    private function fixedConfigurationFingerprints(?int $locationId=null,bool $globalInheritorsOnly=false): array
    {
        $settings=new SettingService($this->pdo);$globalMode=(string)$settings->get('campaign_prize_mode',PrizeDistributionService::RANDOM);
        $sql='SELECT id,distribution_mode_override,probability_rules_override FROM locations WHERE deleted_at IS NULL';$args=[];
        if($locationId!==null){$sql.=' AND id=?';$args[]=$locationId;}elseif($globalInheritorsOnly)$sql.=' AND probability_rules_override=0';
        $sql.=' ORDER BY id';$stmt=$this->pdo->prepare($sql);$stmt->execute($args);$probabilities=new \App\Services\GiftProbabilityService($this->pdo,$settings);$fingerprints=[];
        foreach($stmt->fetchAll()as$location){$mode=(string)($location['distribution_mode_override']?:$globalMode);if($mode!==PrizeDistributionService::FIXED)continue;$configuration=$probabilities->effectiveConfiguration((int)$location['id']);$fingerprints[(int)$location['id']]=$configuration['fingerprint'];}
        return$fingerprints;
    }

    /** @param array<int> $locationIds @return array<int> */
    private function recoverableBatchLocationIds(array $locationIds): array
    {
        if(!$locationIds)return[];$batchService=new FixedBatchService($this->pdo,new SettingService($this->pdo),$this->audit);$recoverable=[];sort($locationIds);foreach($locationIds as$locationId){$state=$batchService->state((int)$locationId);if($state['recovery_required'])$recoverable[]=(int)$locationId;}return$recoverable;
    }

    /** @param array<int,string> $before @param array<int> $legacyRecoveryIds @return array{changed:array<int>,reset:array<int>,recovered:array<int>} */
    private function resetChangedFixedBatches(array $before,string $reason,array $legacyRecoveryIds=[],bool $legacyRecoveryConfirmed=false): array
    {
        if(!$before)return['changed'=>[],'reset'=>[],'recovered'=>[]];$settings=new SettingService($this->pdo);$probabilities=new \App\Services\GiftProbabilityService($this->pdo,$settings);$batchService=new FixedBatchService($this->pdo,$settings,$this->audit);$changed=[];$reset=[];$recovered=[];
        foreach($before as$locationId=>$fingerprint){$current=$probabilities->effectiveConfiguration((int)$locationId);if(!hash_equals($fingerprint,$current['fingerprint']))$changed[]=(int)$locationId;}$required=array_values(array_intersect($changed,$legacyRecoveryIds));if($required&&!$legacyRecoveryConfirmed)throw new \RuntimeException('Lot incohérent détecté pour '.count($required).' point(s) de vente. Confirmez l’enregistrement et la clôture de l’ancien lot.');
        foreach($changed as$locationId){$legacy=in_array($locationId,$required,true);$resetReason=$legacy?'configuration_save_legacy_batch_recovery':$reason;$result=$batchService->resetInTransaction($locationId,$resetReason,'fixed_batch_automatically_reset',false,$legacy,$legacyRecoveryConfirmed);if($result['reset'])$reset[]=$locationId;if($result['recovered_quota_inconsistency']??false)$recovered[]=$locationId;}
        return['changed'=>$changed,'reset'=>$reset,'recovered'=>$recovered];
    }

    private function csrf(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) { http_response_code(419); exit('Jeton CSRF invalide. Rechargez la page.'); }
    }

}
