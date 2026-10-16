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
use App\Services\CsvService;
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
            (SELECT COUNT(*) FROM winners WHERE status<>'cancelled') distributed,
            (SELECT COALESCE(SUM(remaining_stock),0) FROM gift_daily_stock WHERE stock_date=CURRENT_DATE) remaining,
            (SELECT COUNT(*) FROM winners WHERE status='collected') collected")->fetch();
        $stock = $this->pdo->query("SELECT g.name,s.initial_stock,s.remaining_stock FROM gift_daily_stock s JOIN gifts g ON g.id=s.gift_id WHERE s.stock_date=CURRENT_DATE ORDER BY g.display_order")->fetchAll();
        $recentWinners = $this->pdo->query("SELECT w.reference_code,w.status,w.won_at,p.full_name,g.name gift_name FROM winners w JOIN participants p ON p.id=w.participant_id JOIN gifts g ON g.id=w.gift_id ORDER BY w.won_at DESC LIMIT 8")->fetchAll();
        $recentSpins = $this->pdo->query("SELECT s.id,s.result,s.created_at,p.full_name,g.name gift_name FROM spins s JOIN participants p ON p.id=s.participant_id LEFT JOIN gifts g ON g.id=s.gift_id ORDER BY s.created_at DESC LIMIT 8")->fetchAll();
        $topGifts = $this->pdo->query("SELECT g.name,COUNT(*) total FROM winners w JOIN gifts g ON g.id=w.gift_id WHERE w.status<>'cancelled' GROUP BY g.id,g.name ORDER BY total DESC LIMIT 5")->fetchAll();
        View::render('admin/dashboard', compact('metrics','stock','recentWinners','recentSpins','topGifts') + ['title' => 'Tableau de bord', 'subtitle' => 'Vue d’ensemble de la campagne']);
    }

    public function gifts(): void
    {
        AdminMiddleware::requireManager();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            $id = (int) ($_POST['id'] ?? 0);
            $this->pdo->prepare('UPDATE gifts SET active = NOT active, updated_at = NOW() WHERE id = ?')->execute([$id]);
            $this->audit->log('gift_toggled', 'gift', $id);
            flash('success', 'Statut du cadeau mis à jour.');
            redirect('/admin/gifts');
        }
        $gifts = $this->pdo->query("SELECT g.*,s.initial_stock,s.remaining_stock FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.stock_date=CURRENT_DATE ORDER BY g.display_order,g.id")->fetchAll();
        View::render('admin/gifts', compact('gifts') + ['title' => 'Cadeaux']);
    }

    public function giftForm(): void
    {
        AdminMiddleware::requireManager();
        $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        $gift = null;
        if ($id) {
            $stmt = $this->pdo->prepare('SELECT * FROM gifts WHERE id=?'); $stmt->execute([$id]); $gift = $stmt->fetch();
            if (!$gift) { http_response_code(404); exit('Cadeau introuvable.'); }
        }
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf();
            $name = trim((string) ($_POST['name'] ?? ''));
            $weight = filter_var($_POST['probability_weight'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $nameLength = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
            if ($name === '' || $nameLength > 160) $errors[] = 'Le nom est requis (160 caractères maximum).';
            if ($weight === false) $errors[] = 'Le poids doit être un entier supérieur à zéro.';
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
                $values = [$name, trim((string) ($_POST['description'] ?? '')) ?: null, $imagePath, $weight, isset($_POST['is_no_prize']) ? 1 : 0, isset($_POST['active']) ? 1 : 0, (int) ($_POST['display_order'] ?? 0)];
                try {
                    $this->pdo->beginTransaction();
                    if ($id) {
                        $this->pdo->prepare('UPDATE gifts SET name=?,description=?,image_path=?,probability_weight=?,is_no_prize=?,active=?,display_order=?,updated_at=NOW() WHERE id=?')->execute([...$values,$id]);
                        $action = 'gift_updated';
                    } else {
                        $this->pdo->prepare('INSERT INTO gifts (name,description,image_path,probability_weight,is_no_prize,active,display_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())')->execute($values);
                        $id = (int) $this->pdo->lastInsertId();
                        $action = 'gift_created';
                    }
                    $this->audit->log($action, 'gift', $id);
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    if ($uploadedImagePath !== null) {
                        (new UploadService())->deleteManagedImage($uploadedImagePath, 'gifts');
                    }
                    Logger::error('Gift save failed', $e, ['gift_id' => $id ?: null]);
                    $errors[] = 'Impossible d’enregistrer le cadeau.';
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
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->csrf(); $this->pdo->beginTransaction();
            try {
                $find = $this->pdo->prepare('SELECT initial_stock,remaining_stock FROM gift_daily_stock WHERE gift_id=? AND stock_date=? FOR UPDATE');
                $insert = $this->pdo->prepare('INSERT INTO gift_daily_stock (gift_id,stock_date,initial_stock,remaining_stock,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())');
                $update = $this->pdo->prepare('UPDATE gift_daily_stock SET initial_stock=?,remaining_stock=?,updated_at=NOW() WHERE gift_id=? AND stock_date=?');
                foreach ((array) ($_POST['stock'] ?? []) as $giftId => $raw) {
                    $newInitial = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                    if ($newInitial === false) throw new \RuntimeException('Les stocks doivent être des entiers positifs.');
                    $find->execute([(int)$giftId,$date]); $row=$find->fetch();
                    if ($row) {
                        $distributed=(int)$row['initial_stock']-(int)$row['remaining_stock'];
                        if ($newInitial < $distributed) throw new \RuntimeException("Le stock ne peut pas être inférieur aux {$distributed} cadeaux déjà distribués.");
                        $update->execute([$newInitial,$newInitial-$distributed,(int)$giftId,$date]);
                    } else $insert->execute([(int)$giftId,$date,$newInitial,$newInitial]);
                }
                $this->audit->log('stock_updated','stock',null,['date'=>$date]); $this->pdo->commit();
                flash('success','Stock mis à jour en conservant les quantités déjà distribuées.'); redirect('/admin/stock?date='.$date);
            } catch (Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); flash('error',$e instanceof \RuntimeException?$e->getMessage():'Impossible de mettre à jour le stock.'); }
        }
        $stmt=$this->pdo->prepare('SELECT g.id,g.name,COALESCE(s.initial_stock,0) initial_stock,COALESCE(s.remaining_stock,0) remaining_stock FROM gifts g LEFT JOIN gift_daily_stock s ON s.gift_id=g.id AND s.stock_date=? WHERE g.is_no_prize=0 ORDER BY g.display_order,g.id');$stmt->execute([$date]);$stocks=$stmt->fetchAll();
        View::render('admin/stock',compact('date','stocks')+['title'=>'Stock journalier']);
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
        $p=new Paginator();$where=[];$args=[];$q=trim((string)($_GET['q']??''));if($q!==''){$where[]='(p.full_name LIKE ? OR p.phone_original LIKE ? OR p.phone_normalized LIKE ?)';$like="%{$q}%";array_push($args,$like,$like,$like);}if(!empty($_GET['date'])){$where[]='DATE(pa.created_at)=?';$args[]=$_GET['date'];}if(!empty($_GET['status'])){$where[]='pa.status=?';$args[]=$_GET['status'];}if(!empty($_GET['result'])){$where[]='s.result=?';$args[]=$_GET['result'];}$sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';
        $count=$this->pdo->prepare("SELECT COUNT(*) FROM participations pa JOIN participants p ON p.id=pa.participant_id LEFT JOIN spins s ON s.participation_id=pa.id {$sqlWhere}");$count->execute($args);$total=(int)$count->fetchColumn();
        $stmt=$this->pdo->prepare("SELECT pa.id participation_id,pa.status,pa.created_at played_at,p.full_name,p.phone_original,p.phone_normalized,s.result,g.name gift_name,d.name device_name,d.device_uuid FROM participations pa JOIN participants p ON p.id=pa.participant_id LEFT JOIN spins s ON s.participation_id=pa.id LEFT JOIN gifts g ON g.id=s.gift_id LEFT JOIN devices d ON d.id=pa.device_id {$sqlWhere} ORDER BY pa.created_at DESC LIMIT {$p->perPage} OFFSET {$p->offset()}");$stmt->execute($args);$rows=$stmt->fetchAll();
        View::render('admin/participants',compact('rows','p','total')+['title'=>'Participants']);
    }

    public function winners(): void
    {
        AdminMiddleware::requireLogin();
        $p = new Paginator();
        $repository = new WinnerRepository($this->pdo);
        $total = $repository->count($_GET);
        $rows = $repository->paginated($_GET, $p->perPage, $p->offset());
        $gifts = $this->pdo->query('SELECT id,name FROM gifts WHERE is_no_prize=0 ORDER BY name')->fetchAll();
        View::render('admin/winners',compact('rows','p','total','gifts')+['title'=>'Gagnants']);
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
        fputcsv($output, ['Référence', 'Nom', 'Téléphone', 'Cadeau', 'Statut', 'Date du gain', 'Date de confirmation', 'Date de récupération', 'Appareil', 'ID gagnant', 'ID participation'], ';');
        $statuses = ['won' => 'Gagné', 'confirmed' => 'Confirmé', 'collected' => 'Récupéré', 'cancelled' => 'Annulé'];
        foreach ($rows as $row) {
            fputcsv($output, array_map([CsvService::class, 'spreadsheetSafe'], [
                $row['reference_code'],
                $row['full_name'],
                $row['phone_original'],
                $row['gift_name'],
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

    public function winner(): void
    {
        AdminMiddleware::requireLogin();$id=(int)($_GET['id']??$_POST['id']??0);
        if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$action=$_POST['action']??'';$map=['confirm'=>['confirmed','confirmed_at',"status='won'"],'collect'=>['collected','collected_at',"status IN ('won','confirmed')"],'cancel'=>['cancelled','cancelled_at',"status IN ('won','confirmed')"]];if(isset($map[$action])){[$status,$dateCol,$allowed]=$map[$action];$stmt=$this->pdo->prepare("UPDATE winners SET status=?,{$dateCol}=NOW(),updated_at=NOW() WHERE id=? AND {$allowed}");$stmt->execute([$status,$id]);if($stmt->rowCount()){$this->audit->log('winner_'.$action,'winner',$id);flash('success','Statut du gagnant mis à jour.');}else flash('error','Cette action n’est pas autorisée ou a déjà été effectuée.');}redirect('/admin/winner?id='.$id);}
        $stmt=$this->pdo->prepare('SELECT w.*,p.full_name,p.phone_original,p.phone_normalized,g.name gift_name,d.name device_name,d.device_uuid FROM winners w JOIN participants p ON p.id=w.participant_id JOIN gifts g ON g.id=w.gift_id JOIN spins s ON s.id=w.spin_id LEFT JOIN devices d ON d.id=s.device_id WHERE w.id=?');$stmt->execute([$id]);$winner=$stmt->fetch();if(!$winner){http_response_code(404);exit('Gagnant introuvable.');}View::render('admin/winner',compact('winner')+['title'=>'Détail du gagnant']);
    }

    public function spins(): void
    {
        AdminMiddleware::requireLogin();$p=new Paginator();$where=[];$args=[];foreach(['gift'=>'s.gift_id','result'=>'s.result','device'=>'s.device_id'] as$key=>$col)if(!empty($_GET[$key])){$where[]="$col=?";$args[]=$_GET[$key];}if(!empty($_GET['date'])){$where[]='DATE(s.created_at)=?';$args[]=$_GET['date'];}$sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';$count=$this->pdo->prepare("SELECT COUNT(*) FROM spins s {$sqlWhere}");$count->execute($args);$total=(int)$count->fetchColumn();$stmt=$this->pdo->prepare("SELECT s.*,p.full_name,p.phone_normalized,g.name gift_name,d.name device_name,d.device_uuid FROM spins s JOIN participants p ON p.id=s.participant_id LEFT JOIN gifts g ON g.id=s.gift_id LEFT JOIN devices d ON d.id=s.device_id {$sqlWhere} ORDER BY s.created_at DESC LIMIT {$p->perPage} OFFSET {$p->offset()}");$stmt->execute($args);$rows=$stmt->fetchAll();$gifts=$this->pdo->query('SELECT id,name FROM gifts ORDER BY name')->fetchAll();$devices=$this->pdo->query('SELECT id,COALESCE(name,device_uuid) name FROM devices ORDER BY name')->fetchAll();View::render('admin/spins',compact('rows','p','total','gifts','devices')+['title'=>'Historique des tours']);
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
            COALESCE((SELECT SUM(remaining_stock) FROM gift_daily_stock WHERE stock_date = CURRENT_DATE), 0) AS remaining")->fetch() ?: [];
        $totals = array_merge(['participants' => 0, 'spins' => 0, 'winners' => 0, 'no_prize' => 0, 'collected' => 0, 'remaining' => 0], $totals);
        $byDay = $this->pdo->query("SELECT DATE(created_at) AS day,
            COUNT(*) AS spins,
            COALESCE(SUM(CASE WHEN result = 'winner' THEN 1 ELSE 0 END), 0) AS winners
            FROM spins
            WHERE created_at >= CURRENT_DATE - INTERVAL 13 DAY
            GROUP BY DATE(created_at)
            ORDER BY day")->fetchAll();
        $byGift = $this->pdo->query("SELECT g.name,
            COUNT(w.id) AS won,
            COALESCE(SUM(CASE WHEN w.status = 'collected' THEN 1 ELSE 0 END), 0) AS collected
            FROM gifts g
            LEFT JOIN winners w ON w.gift_id = g.id AND w.status <> 'cancelled'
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
        View::render('admin/statistics',compact('totals','byDay','byGift','byDevice')+['title'=>'Statistiques']);
    }

    public function admins(): void
    {
        AdminMiddleware::requireSuperAdmin();$edit=null;if(!empty($_GET['id'])){$stmt=$this->pdo->prepare('SELECT id,name,email,role,active FROM admins WHERE id=?');$stmt->execute([(int)$_GET['id']]);$edit=$stmt->fetch();}
        if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$email=Validator::email($_POST['email']??'');$role=in_array($_POST['role']??'', ['super_admin','admin','staff'],true)?$_POST['role']:null;$password=(string)($_POST['password']??'');if(!$name||!$email||!$role||(!$id&&strlen($password)<12)||($password!==''&&strlen($password)<12)){flash('error','Vérifiez les champs. Un nouveau mot de passe doit contenir au moins 12 caractères.');redirect('/admin/admins'.($id?'?id='.$id:''));}try{if($id){$sql='UPDATE admins SET name=?,email=?,role=?,active=?,updated_at=NOW()'.($password!==''?',password_hash=?':'').' WHERE id=?';$args=[$name,$email,$role,isset($_POST['active'])?1:0];if($password!=='')$args[]=password_hash($password,PASSWORD_DEFAULT);$args[]=$id;$this->pdo->prepare($sql)->execute($args);$action='admin_updated';}else{$this->pdo->prepare('INSERT INTO admins (name,email,password_hash,role,active,created_at,updated_at) VALUES (?,?,?,?,1,NOW(),NOW())')->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);$id=(int)$this->pdo->lastInsertId();$action='admin_created';}$this->audit->log($action,'admin',$id);flash('success','Administrateur enregistré.');}catch(Throwable){flash('error','Cet email est peut-être déjà utilisé.');}redirect('/admin/admins');}
        $rows=$this->pdo->query('SELECT id,name,email,role,active,last_login_at,created_at FROM admins ORDER BY created_at DESC')->fetchAll();View::render('admin/admins',compact('rows','edit')+['title'=>'Administrateurs']);
    }

    public function settings(): void
    {
        AdminMiddleware::requireManager();$service=new SettingService($this->pdo);if($_SERVER['REQUEST_METHOD']==='POST'){$this->csrf();$color=preg_match('/^#[0-9a-fA-F]{6}$/',(string)($_POST['primary_color']??''))?$_POST['primary_color']:'#0f766e';$logoPath=(string)$service->get('logo_path','');if(isset($_FILES['logo'])&&($_FILES['logo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){try{$logoPath=(new UploadService())->image($_FILES['logo'],'branding');}catch(\RuntimeException $e){flash('error',$e->getMessage());redirect('/admin/settings');}}$values=['campaign_name'=>trim((string)($_POST['campaign_name']??'')),'campaign_description'=>trim((string)($_POST['campaign_description']??'')),'campaign_active'=>isset($_POST['campaign_active'])?'1':'0','timezone'=>in_array($_POST['timezone']??'',timezone_identifiers_list(),true)?$_POST['timezone']:'Africa/Casablanca','max_spins_per_phone'=>'1','allow_admin_reset'=>isset($_POST['allow_admin_reset'])?'1':'0','device_validation_enabled'=>isset($_POST['device_validation_enabled'])?'1':'0','primary_color'=>$color,'logo_path'=>$logoPath];$service->save($values);$this->audit->log('settings_updated','settings');flash('success','Paramètres enregistrés.');redirect('/admin/settings');}$settings=$service->all();View::render('admin/settings',compact('settings')+['title'=>'Paramètres']);
    }

    private function csrf(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) { http_response_code(419); exit('Jeton CSRF invalide. Rechargez la page.'); }
    }

}
