<?php
/** Fuel Station ERP | Bunk Master Setup > Wallets.
 * Authoritative records: wallet_accounts. No additional tables or columns.
 * Summary counts are calculated live. No wallet balances are stored here.
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function bw_fail(string $message, int $http=422): never { throw new RuntimeException($message,$http); }
function bw_id(mixed $value, string $label='wallet'): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) bw_fail('Invalid '.$label.' ID.');
    return (int)$id;
}
function bw_text(mixed $input,string $label,int $max,bool $allowEmpty=false): string {
    if (!is_string($input)) bw_fail($label.' must be text.');
    $v=trim(preg_replace('/\s+/u',' ',$input)??'');
    if ((!$allowEmpty && $v==='') || mb_strlen($v,'UTF-8')>$max || preg_match('/[\x00-\x1F\x7F]/u',$v))
        bw_fail($label.' must be '.($allowEmpty?'0':'1').' to '.$max.' characters.');
    return $v;
}
function bw_scope(PDO $db,array $user,bool $lock=false): array {
    if ((int)($user['role_type']??0)===2) bw_fail('Wallet setup requires an authorized branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if ($branch<1) bw_fail('No branch assigned to this login.',403);
    $s=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
        WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$branch]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if (!$r) bw_fail('Branch or company is inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function bw_catalog():array {
    return [
      'Paytm','PhonePe','Airtel Money','AU Small Finance Bank','BharatPe',
      'BHIM UPI','Citrus','Ezetap','Google Pay','Amazon Pay','MobiKwik',
      'Freecharge','JioMoney','Razorpay','Pine Labs','PayU','Bharat BillPay',
      'Fino Payments Bank','India Post Payments Bank','HDFC SmartHub',
      'ICICI Merchant Services','SBI YONO','Other UPI Wallet'
    ];
}
function bw_accounts(PDO $db,int $branch):array {
    $s=$db->prepare('SELECT id,bank_name,account_number FROM bank_accounts
                    WHERE branch_id=? AND status=1 ORDER BY bank_name,id');
    $s->execute([$branch]);$result=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $result[]=['id'=>(int)$r['id'], 'label'=>(string)$r['bank_name'].' ····'.substr((string)$r['account_number'],-4)];
    }
    return $result;
}
/** Wallet classification is small branch-scoped configuration, not an accounting record. */
function bw_wallet_type_map(PDO $db,int $branch):array {
    $q=$db->prepare("SELECT setting_value FROM app_settings
                     WHERE branch_id=? AND setting_key='bunk_wallet_types_v1'
                     ORDER BY id DESC LIMIT 1");
    $q->execute([$branch]);
    $raw=$q->fetchColumn();
    if($raw===false)return [];
    try{$types=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);}
    catch(JsonException $e){throw new RuntimeException('Invalid saved Wallet Type settings.',500,$e);}
    if(!is_array($types))bw_fail('Invalid saved Wallet Type settings.',500);
    return $types;
}
function bw_save_wallet_type(PDO $db,int $branch,int $walletId,string $type,int $actor):void {
    $types=bw_wallet_type_map($db,$branch);
    $types[(string)$walletId]=$type;
    $json=json_encode($types,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $q=$db->prepare('INSERT INTO app_settings
        (branch_id,setting_key,setting_value,description,updated_by)
        VALUES(?,?,?,?,?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)');
    $q->execute([$branch,'bunk_wallet_types_v1',$json,
        'Branch wallet classification (Bank or Company) keyed by wallet ID.',$actor]);
}
function bw_wallets(PDO $db,int $branch):array {
    $s=$db->prepare('SELECT w.id,w.wallet_code,w.wallet_name,w.provider_name,w.upi_id,
               w.merchant_id,w.bank_account_id,w.status,b.bank_name
           FROM wallet_accounts w
           LEFT JOIN bank_accounts b ON b.id=w.bank_account_id AND b.branch_id=w.branch_id
           WHERE w.branch_id=? ORDER BY w.status DESC,w.wallet_name,w.id');
    $s->execute([$branch]);$records=$s->fetchAll(PDO::FETCH_ASSOC);$rows=[];
    $types=bw_wallet_type_map($db,$branch);
    foreach($records as $r) {
        $rows[]=[
            'id'=>(int)$r['id'], 'wallet_code'=>(string)$r['wallet_code'],
            'wallet_name'=>(string)$r['wallet_name'], 'provider_name'=>(string)$r['provider_name'],
            'upi_id'=>(string)($r['upi_id']??''), 'merchant_id'=>(string)($r['merchant_id']??''),
            'bank_account_id'=>$r['bank_account_id']===null?null:(int)$r['bank_account_id'],
            'bank_name'=>(string)($r['bank_name']??''), 'status'=>(int)$r['status'],
            'wallet_type'=>in_array(($types[(string)$r['id']]??null),['Bank','Company'],true)
                          ?$types[(string)$r['id']]:'Bank'
        ];
    }
    return $rows;
}
function bw_account_id(PDO $db,int $branch,mixed $value):?int {
    if ($value===null||$value===''||$value===0) return null;
    $id=bw_id($value,'linked bank account');
    $s=$db->prepare('SELECT id FROM bank_accounts WHERE id=? AND branch_id=? AND status=1 LIMIT 1');
    $s->execute([$id,$branch]);
    if (!$s->fetchColumn()) bw_fail('Linked bank account must be active and belong to your branch.',409);
    return $id;
}
function bw_unique_names(mixed $items): array {
    if (!is_array($items)||count($items)>70) bw_fail('Select no more than 70 wallet providers.');
    $results=[];$seen=[];
    foreach($items as $item){
        $name=bw_text($item,'Wallet provider',120);
        $key=mb_strtolower($name,'UTF-8');
        if(isset($seen[$key]))continue;
        $seen[$key]=true;$results[]=$name;
    }
    return $results;
}
function bw_code(PDO $db,int $branch):string {
    $q=$db->prepare('SELECT 1 FROM wallet_accounts WHERE branch_id=? AND wallet_code=? LIMIT 1');
    for($i=0;$i<8;$i++){
        $code='WLT-'.strtoupper(bin2hex(random_bytes(6)));
        $q->execute([$branch,$code]);
        if(!$q->fetchColumn())return $code;
    }
    bw_fail('Could not generate a unique wallet code.',500);
}
function bw_audit(array $access,int $branch,int $company,int $action,array $before,array $after,?int $id=null):void {
    audit_log((int)$access['user']['id'],$action,[
      'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
      'record_id'=>$id,'old_data'=>$before,'new_data'=>$after
    ]);
}
function bw_notify_audit(array $access,int $branch,int $company,int $action,array $before,array $after,?int $id=null):void {
    try{bw_audit($access,$branch,$company,$action,$before,$after,$id);}
    catch(Throwable $e){error_log('Bunk Wallet audit error: '.$e->getMessage());}
}

$method=request_method();
if($method==='GET'){
    $access=require_permission('bunk-wallets.php',ACTION_VIEW);
    $db=db();[$branch,$company]=bw_scope($db,$access['user']);
    if((string)($_GET['view']??'list')!=='list')json_error('Unknown Wallets view.',422);
    $rows=bw_wallets($db,$branch);
    $active=0;$linked=0;$providers=[];
    foreach($rows as $r){if($r['status']!==1)continue;$active++;
        if($r['bank_account_id']!==null)$linked++;
        $providers[mb_strtolower($r['provider_name'],'UTF-8')]=true;
    }
    json_success('Wallets loaded.',[
       'wallets'=>$rows,'catalog'=>bw_catalog(),'accounts'=>bw_accounts($db,$branch),
       'summary'=>['active'=>$active,'inactive'=>count($rows)-$active,
                   'providers'=>count($providers),'linked_banks'=>$linked],
       'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if($method!=='POST')json_error('Method not allowed.',405);
$data=request_data();$operation=(string)($data['operation']??'');
$action=match($operation){
    'add_selected'=>ACTION_CREATE,
    'update','restore'=>ACTION_UPDATE,
    'deactivate'=>ACTION_DELETE,
    default=>0
};
if($action===0)json_error('Unknown wallet operation.',422);
$access=require_permission('bunk-wallets.php',$action);
$db=db();$actor=(int)$access['user']['id'];
try{
    $db->beginTransaction();
    [$branch,$company]=bw_scope($db,$access['user'],true);
    $before=[];$after=[];$id=null;$message='Saved.';
    if($operation==='add_selected'){
        $names=bw_unique_names($data['providers']??null);
        if(!$names)bw_fail('Select at least one wallet provider.');
        // Locking the branch above serializes wallet configuration changes for the branch.
        $query=$db->prepare('SELECT id,status FROM wallet_accounts WHERE branch_id=? AND provider_name=? ORDER BY id LIMIT 1 FOR UPDATE');
        $insert=$db->prepare('INSERT INTO wallet_accounts
               (branch_id,wallet_code,wallet_name,provider_name,status,created_by,updated_by)
               VALUES(?,?,?,?,1,?,?)');
        $restore=$db->prepare('UPDATE wallet_accounts SET status=1,updated_by=? WHERE id=? AND branch_id=?');
        $created=[];$reactivated=[];$already=0;
        foreach($names as $name){
            $query->execute([$branch,$name]);$existing=$query->fetch(PDO::FETCH_ASSOC);
            if($existing){
                if((int)$existing['status']===0){
                    if(!in_array(ACTION_UPDATE,$access['actions'],true))
                        bw_fail('Update permission is required to restore an inactive wallet.',403);
                    $restore->execute([$actor,(int)$existing['id'],$branch]);$reactivated[]=(int)$existing['id'];
                }
                else ++$already;
            }else{
                $insert->execute([$branch,bw_code($db,$branch),$name,$name,$actor,$actor]);
                $created[]=['id'=>(int)$db->lastInsertId(),'provider_name'=>$name];
            }
        }
        $after=['created'=>$created,'restored_ids'=>$reactivated,'already_active'=>$already];
        $message=count($created).' wallet(s) added, '.count($reactivated).' restored.';
    }else{
        $id=bw_id($data['id']??null);
        $query=$db->prepare('SELECT id,wallet_name,provider_name,upi_id,merchant_id,
                        bank_account_id,status FROM wallet_accounts
                        WHERE branch_id=? AND id=? LIMIT 1 FOR UPDATE');
        $query->execute([$branch,$id]);$existing=$query->fetch(PDO::FETCH_ASSOC);
        if(!$existing)bw_fail('Wallet not found in your branch.',404);
        $before=$existing;
        if($operation==='update'){
            if((int)$existing['status']!==1)bw_fail('Restore this wallet before editing.',409);
            $name=bw_text($data['wallet_name']??null,'Wallet Name',120);
            $provider=bw_text($data['provider_name']??null,'Wallet Provider',120);
            $walletType=(string)($data['wallet_type']??'');
            if(!in_array($walletType,['Bank','Company'],true))bw_fail('Choose Wallet Type: Bank or Company.');
            $upi=bw_text($data['upi_id']??'','UPI ID',190,true);
            $merchant=bw_text($data['merchant_id']??'','Merchant ID',100,true);
            $bank=bw_account_id($db,$branch,$data['bank_account_id']??null);
            $change=$db->prepare('UPDATE wallet_accounts
                      SET wallet_name=?,provider_name=?,upi_id=?,merchant_id=?,
                          bank_account_id=?,updated_by=? WHERE id=? AND branch_id=?');
            $change->execute([$name,$provider,$upi===''?null:$upi,$merchant===''?null:$merchant,
                              $bank,$actor,$id,$branch]);
            bw_save_wallet_type($db,$branch,$id,$walletType,$actor);
            $after=['wallet_name'=>$name,'provider_name'=>$provider,'upi_id'=>$upi,
                    'merchant_id'=>$merchant,'bank_account_id'=>$bank,'wallet_type'=>$walletType];
            $message='Wallet updated.';
        }elseif($operation==='deactivate'){
            if((int)$existing['status']===0)bw_fail('Wallet is already inactive.',409);
            $db->prepare('UPDATE wallet_accounts SET status=0,updated_by=? WHERE id=? AND branch_id=?')
               ->execute([$actor,$id,$branch]);
            $after=['status'=>0];$message='Wallet moved to Inactive List.';
        }elseif($operation==='restore'){
            if((int)$existing['status']===1)bw_fail('Wallet is already active.',409);
            $db->prepare('UPDATE wallet_accounts SET status=1,updated_by=? WHERE id=? AND branch_id=?')
               ->execute([$actor,$id,$branch]);
            $after=['status'=>1];$message='Wallet restored.';
        }
    }
    $db->commit();
    bw_notify_audit($access,$branch,$company,$action,$before,$after,$id);
    json_success($message,[]);
}catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)
        json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')
        json_error('Duplicate wallet code or invalid bank account. Please retry.',409);
    error_log('Bunk Wallets API: '.$e->getMessage());
    json_error('Unable to save wallets. Confirm wallet_accounts is installed and check PHP error logs.',500);
}
