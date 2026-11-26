<?php
/** Fuel Station ERP | Bunk Master Setup > Bank Accounts.
 * Names, account types and OD limits are branch-scoped master configuration.
 * Real account records are created only with genuine account details.
 * No new tables or columns. No sales, stock or bank balances are altered.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function bb_fail(string $message,int $status=422):never { throw new RuntimeException($message,$status); }
function bb_text(mixed $value,string $label,int $limit,bool $optional=false):string {
    if(!is_string($value)) bb_fail($label.' must be text.');
    $v=trim(preg_replace('/\s+/u',' ',$value)??'');
    if((!$optional&&$v==='')||mb_strlen($v,'UTF-8')>$limit||preg_match('/[\x00-\x1F\x7F]/u',$v))
        bb_fail($label.' must be '.($optional?'0':'1').'–'.$limit.' valid characters.');
    return $v;
}
function bb_number(mixed $value):string {
    if(!is_string($value)&&!is_int($value)&&!is_float($value))bb_fail('Invalid OD Limit.');
    $value=trim((string)$value);
    if(!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',$value))bb_fail('OD Limit must be a nonnegative amount with up to 2 decimals.');
    return number_format((float)$value,2,'.','');
}
function bb_type(mixed $value):string {
    if(!is_string($value)||!in_array($value,['Current','OD','Savings','Franchise'],true))bb_fail('Choose Current, OD, Savings or Franchise.');
    return $value;
}
function bb_scope(PDO $db,array $user,bool $lock=false):array {
    if((int)($user['role_type']??0)===2)bb_fail('A branch login is required.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1)bb_fail('No assigned branch.',403);
    $q=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if(!$r)bb_fail('Branch or business inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function bb_catalog():array {return [
    'Axis Bank','Bank of Baroda','Bank of India','Canara Bank','Central Bank of India',
    'City Union Bank','DCB Bank','Federal Bank','HDFC Bank','ICICI Bank',
    'IDBI Bank','IDFC FIRST Bank','Indian Bank','Indian Overseas Bank',
    'IndusInd Bank','Karnataka Bank','Karur Vysya Bank','Kotak Mahindra Bank',
    'Punjab & Sind Bank','Punjab National Bank','RBL Bank','South Indian Bank',
    'State Bank of India (SBI)','Tamilnad Mercantile Bank','UCO Bank',
    'Union Bank of India','YES Bank','AU Small Finance Bank','Ujjivan Small Finance Bank',
    'Equitas Small Finance Bank','Jana Small Finance Bank','Fincare Small Finance Bank',
    'ESAF Small Finance Bank','Bank of Maharashtra','Bandhan Bank',
    'Bharat Petroleum (BPCL)','Hindustan Petroleum (HPCL)','Indian Oil (IOCL)',
    'Essar','Other Bank / Company'
];}
function bb_map(PDO $db,int $branch):array {
    $q=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_bank_master_v1' ORDER BY id DESC LIMIT 1");
    $q->execute([$branch]);$raw=$q->fetchColumn();
    if($raw===false)return [];
    $data=json_decode((string)$raw,true);
    if(!is_array($data))bb_fail('Invalid bank master configuration.',500);
    $out=[];
    foreach($data as $r){
        if(!is_array($r)||empty($r['id'])||!isset($r['name'])||!is_string($r['name']))continue;
        $out[]=[
            'id'=>(string)$r['id'],'name'=>(string)$r['name'],
            'account_type'=>in_array($r['account_type']??'',['Current','OD','Savings','Franchise'],true)?$r['account_type']:'Current',
            'od_limit'=>(string)($r['od_limit']??'0.00'),
            'status'=>(int)($r['status']??1)===1?1:0,
            'bank_account_id'=>isset($r['bank_account_id'])?(int)$r['bank_account_id']:null
        ];
    }
    return $out;
}
function bb_save_map(PDO $db,int $branch,int $actor,array $records):void {
    $json=json_encode(array_values($records),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $q=$db->prepare("INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by) VALUES(?,'bunk_bank_master_v1',?,'Bank/company names and account types; not financial balances.',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
    $q->execute([$branch,$json,$actor]);
}
function bb_key(string $name):string{return mb_strtolower(trim($name),'UTF-8');}
function bb_find(array $rows,string $id):int {foreach($rows as $i=>$r)if(hash_equals((string)$r['id'],$id))return $i;bb_fail('Bank master record not found.',404);}
function bb_real_accounts(PDO $db,int $branch):array {
    $q=$db->prepare('SELECT id,bank_name,account_holder_name,account_number,ifsc_code,bank_branch_name,account_type,status FROM bank_accounts WHERE branch_id=? ORDER BY bank_name,id');
    $q->execute([$branch]);$out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $out[]=['id'=>(int)$r['id'],'bank_name'=>(string)$r['bank_name'],'account_holder_name'=>(string)$r['account_holder_name'],
            'masked_number'=>'····'.substr((string)$r['account_number'],-4),
            'ifsc_code'=>(string)($r['ifsc_code']??''),'bank_branch_name'=>(string)($r['bank_branch_name']??''),
            'account_type'=>(string)$r['account_type'],'status'=>(int)$r['status']];
    }
    return $out;
}
function bb_audit(array $access,int $branch,int $company,int $action,array $before,array $after,?int $record=null):void {
    try {audit_log((int)$access['user']['id'],$action,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$record,'old_data'=>$before,'new_data'=>$after]);}
    catch(Throwable $e){error_log('Bunk Bank Accounts audit error: '.$e->getMessage());}
}

$method=request_method();
if($method==='GET'){
    $access=require_permission('bunk-bank-accounts.php',ACTION_VIEW);
    $db=db();[$branch]=bb_scope($db,$access['user']);
    if((string)($_GET['view']??'list')!=='list')json_error('Unknown bank view.',422);
    $items=bb_map($db,$branch);$accounts=bb_real_accounts($db,$branch);
    $active=0;$od=0;$inactive=0;$odTotal='0.00';
    foreach($items as $r){if($r['status']===1){$active++;if($r['account_type']==='OD'){$od++;$odTotal=number_format((float)$odTotal+(float)$r['od_limit'],2,'.','');}}else $inactive++;}
    json_success('Bank master loaded.',[
        'banks'=>$items,'accounts'=>$accounts,'catalog'=>bb_catalog(),
        'summary'=>['active'=>$active,'inactive'=>$inactive,'od_accounts'=>$od,'od_limit_total'=>$odTotal,'real_accounts'=>count($accounts)],
        'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if($method!=='POST')json_error('Method not allowed.',405);
$payload=request_data();$operation=(string)($payload['operation']??'');
$action=match($operation){'add_selected'=>ACTION_CREATE,'update','bulk_update','restore','save_account'=>ACTION_UPDATE,'deactivate'=>ACTION_DELETE,default=>0};
if(!$action)json_error('Unknown bank operation.',422);
$access=require_permission('bunk-bank-accounts.php',$action);
$db=db();$actor=(int)$access['user']['id'];
try {
    $db->beginTransaction();[$branch,$company]=bb_scope($db,$access['user'],true);
    $records=bb_map($db,$branch);$before=[];$after=[];$recId=null;$message='Saved.';
    if($operation==='add_selected'){
        $names=$payload['names']??null;
        if(!is_array($names)||!$names||count($names)>100)bb_fail('Select between 1 and 100 bank/company names.');
        $seen=[];$added=[];$restored=[];
        foreach($records as $r)$seen[bb_key($r['name'])]=true;
        foreach($names as $name){
            $name=bb_text($name,'Bank/company name',150);$key=bb_key($name);
            $existingIndex=null;
            foreach($records as $i=>$r){if(bb_key($r['name'])===$key){$existingIndex=$i;break;}}
            if($existingIndex!==null){
                if($records[$existingIndex]['status']===0){
                    if(!in_array(ACTION_UPDATE,$access['actions'],true))bb_fail('Update permission required to reactivate an inactive bank.',403);
                    $records[$existingIndex]['status']=1;$restored[]=$name;
                }
                continue;
            }
            if(count($records)>=300)bb_fail('A maximum of 300 bank master entries is supported.');
            $records[]=['id'=>bin2hex(random_bytes(8)),'name'=>$name,'account_type'=>'Current','od_limit'=>'0.00','status'=>1,'bank_account_id'=>null];
            $added[]=$name;$seen[$key]=true;
        }
        $after=['added'=>$added,'restored'=>$restored];$message=count($added).' bank(s) added, '.count($restored).' restored.';
    }elseif($operation==='bulk_update'){
        $items=$payload['items']??null;
        if(!is_array($items)||count($items)===0||count($items)>100)bb_fail('Choose 1 to 100 bank records to edit.');
        $proposed=[];$seenIds=[];
        foreach($items as $item){
            if(!is_array($item))bb_fail('Invalid bank row.');
            $id=bb_text($item['id']??null,'Bank ID',32);
            if(isset($seenIds[$id]))bb_fail('Duplicate bank in edit request.');
            $seenIds[$id]=true;$idx=bb_find($records,$id);
            if($records[$idx]['status']!==1)bb_fail('Inactive banks cannot be edited.',409);
            $name=bb_text($item['name']??null,'Bank Name',150);
            $type=bb_type($item['account_type']??null);$limit=bb_number($item['od_limit']??null);
            if($type!=='OD'&&$limit!=='0.00')bb_fail('OD Limit is only for OD accounts.');
            $proposed[$idx]=['name'=>$name,'account_type'=>$type,'od_limit'=>$limit];
        }
        $names=[];
        foreach($records as $i=>$r){
            $name=$proposed[$i]['name']??$r['name'];$key=bb_key($name);
            if(isset($names[$key]))bb_fail('Bank names must be unique within the branch.',409);
            $names[$key]=true;
        }
        $q=$db->prepare('UPDATE bank_accounts SET bank_name=?,account_type=?,updated_by=? WHERE id=? AND branch_id=?');
        foreach($proposed as $idx=>$item){
            $before[]=$records[$idx];
            foreach($item as $field=>$val)$records[$idx][$field]=$val;
            if($records[$idx]['bank_account_id'])
                $q->execute([$item['name'],strtoupper($item['account_type']),$actor,$records[$idx]['bank_account_id'],$branch]);
            $after[]=$records[$idx];
        }
        $message=count($proposed).' bank record(s) updated.';
    }else{
        $id=bb_text($payload['id']??null,'Bank record ID',32);$idx=bb_find($records,$id);$before=$records[$idx];
        if($operation==='update'){
            if(!$records[$idx]['status'])bb_fail('Restore this bank before editing.',409);
            $name=bb_text($payload['name']??null,'Bank Name',150);
            foreach($records as $j=>$r)if($j!==$idx&&bb_key($r['name'])===bb_key($name))bb_fail('Bank name already exists.',409);
            $type=bb_type($payload['account_type']??null);$limit=bb_number($payload['od_limit']??null);
            if($type!=='OD'&&$limit!=='0.00')bb_fail('OD Limit is applicable only when Account Type is OD.');
            $records[$idx]['name']=$name;$records[$idx]['account_type']=$type;$records[$idx]['od_limit']=$limit;
            // Keep a connected real account's display metadata in sync; balances stay unchanged.
            if($records[$idx]['bank_account_id']){
                $q=$db->prepare('UPDATE bank_accounts SET bank_name=?,account_type=?,updated_by=? WHERE id=? AND branch_id=?');
                $q->execute([$name,strtoupper($type),$actor,$records[$idx]['bank_account_id'],$branch]);
            }
            $message='Bank setup updated.';
        }elseif($operation==='deactivate'){
            if(!$records[$idx]['status'])bb_fail('Already inactive.',409);
            // Deactivating the master selection never edits financial history or active bank accounts.
            $records[$idx]['status']=0;$message='Bank moved to Inactive List.';
        }elseif($operation==='restore'){
            if($records[$idx]['status'])bb_fail('Already active.',409);
            $records[$idx]['status']=1;$message='Bank restored.';
        }elseif($operation==='save_account'){
            if(!$records[$idx]['status'])bb_fail('Restore this bank before linking an account.',409);
            $holder=bb_text($payload['account_holder_name']??null,'Account Holder',150);
            $number=bb_text($payload['account_number']??'','Actual Account Number',50,true);
            if($number!==''&&!preg_match('/^[A-Za-z0-9 -]{4,50}$/D',$number))bb_fail('Enter the genuine account number (4–50 letters/digits).');
            if($number===''&&!$records[$idx]['bank_account_id'])bb_fail('A genuine account number is required for a new account.');
            $ifsc=mb_strtoupper(bb_text($payload['ifsc_code']??'','IFSC',20,true),'UTF-8');
            if($ifsc!==''&&!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/D',$ifsc))bb_fail('Enter a valid 11-character IFSC code.');
            $bankBranch=bb_text($payload['bank_branch_name']??'','Bank Branch',150,true);
            $realId=$records[$idx]['bank_account_id'];
            $accountType=strtoupper($records[$idx]['account_type']);
            if($realId){
                $q=$db->prepare('SELECT id,account_number FROM bank_accounts WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE');$q->execute([$realId,$branch]);
                $previous=$q->fetch(PDO::FETCH_ASSOC);
                if(!$previous)bb_fail('Linked bank account no longer exists.',409);
                if($number==='')$number=(string)$previous['account_number'];
                $q=$db->prepare('UPDATE bank_accounts SET bank_name=?,account_holder_name=?,account_number=?,ifsc_code=?,bank_branch_name=?,account_type=?,updated_by=? WHERE id=? AND branch_id=?');
                $q->execute([$records[$idx]['name'],$holder,$number,$ifsc?:null,$bankBranch?:null,$accountType,$actor,$realId,$branch]);
            }else{
                $q=$db->prepare('INSERT INTO bank_accounts(branch_id,bank_name,account_holder_name,account_number,ifsc_code,bank_branch_name,account_type,opening_balance,status,created_by,updated_by) VALUES(?,?,?,?,?,?,?,0.00,1,?,?)');
                $q->execute([$branch,$records[$idx]['name'],$holder,$number,$ifsc?:null,$bankBranch?:null,$accountType,$actor,$actor]);
                $records[$idx]['bank_account_id']=(int)$db->lastInsertId();$realId=$records[$idx]['bank_account_id'];
            }
            $recId=(int)$realId;$message='Actual bank account details saved.';
        }
        $after=$records[$idx];
    }
    bb_save_map($db,$branch,$actor,$records);
    $db->commit();bb_audit($access,$branch,$company,$action,$before,$after,$recId);
    json_success($message,[]);
}catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException&&$e->getCode()>=400&&$e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException&&(string)$e->getCode()==='23000')json_error('Duplicate account number or invalid bank reference.',409);
    error_log('Bunk Bank Accounts API: '.$e->getMessage());
    json_error('Could not save bank setup. Check database tables and PHP logs.',500);
}
