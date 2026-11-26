<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > EDC / Swiping Machines.
 * Existing tables: swiping_machines, bank_accounts, app_settings, branches, companies.
 * No new table or column. Actual terminal IDs are REQUIRED before a machine is created.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function bsm_fail(string $message, int $status=422): never { throw new RuntimeException($message,$status); }
function bsm_text(mixed $v, string $label, int $max=120): string {
    if (!is_string($v)) bsm_fail($label.' is required.');
    $str=trim(preg_replace('/\s+/u',' ',$v)??'');
    if ($str==='' || mb_strlen($str,'UTF-8')>$max || preg_match('/[\x00-\x1F\x7F]/u',$str))
        bsm_fail($label.' must be 1 to '.$max.' characters.');
    return $str;
}
function bsm_id(mixed $v, string $label='machine'): int {
    $id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false) bsm_fail('Invalid '.$label.' ID.');
    return (int)$id;
}
function bsm_scope(PDO $db,array $user,bool $lock=false): array {
    if ((int)($user['role_type']??0)===2) bsm_fail('EDC setup requires an authorized branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1) bsm_fail('No branch assigned to this login.',403);
    $s=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
        WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$branch]);$row=$s->fetch(PDO::FETCH_ASSOC);
    if(!$row) bsm_fail('Branch or company is not active.',403);
    return [(int)$row['id'],(int)$row['company_id']];
}
function bsm_setting(PDO $db,int $branch,string $key): array {
    $s=$db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $s->execute([$branch,$key]);$raw=$s->fetchColumn();
    $value=is_string($raw)?json_decode($raw,true):null;
    return is_array($value)?$value:[];
}
function bsm_store(PDO $db,int $branch,string $key,array $json,int $actor): void {
    $s=$db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
          VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
          updated_by=VALUES(updated_by),updated_at=NOW()');
    $s->execute([$branch,$key,json_encode($json,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
        'Bunk EDC equipment configuration, not a payment or bank balance.',$actor]);
}
function bsm_catalog(): array {
    return [
      'bank_options'=>[
        'Bharat Petroleum (BPCL)','Essar','Hindustan Petroleum (HPCL)','Indian Oil (IOCL)',
        'State Bank of India','HDFC Bank','ICICI Bank','Axis Bank','Punjab National Bank',
        'Bank of Baroda','Canara Bank','Union Bank of India','Indian Bank','Bank of India',
        'Central Bank of India','Bank of Maharashtra','UCO Bank','IDBI Bank','Federal Bank',
        'Kotak Mahindra Bank','IndusInd Bank','Yes Bank','Ujjivan Small Finance Bank',
        'AU Small Finance Bank','South Indian Bank','Karur Vysya Bank','City Union Bank',
        'Tamilnad Mercantile Bank','Karnataka Bank','RBL Bank','DCB Bank','Bandhan Bank',
        'Equitas Small Finance Bank','Indian Overseas Bank','Punjab & Sind Bank',
        'Jammu & Kashmir Bank','SBI Cards','Other Bank/Company'
      ],
      'edc_options'=>[
        'Drive Track Plus','Pine Labs','Verifone','Ingenico','Paytm POS','PhonePe POS',
        'BharatPe Swipe','HDFC Bank','ICICI Bank','Axis Bank','State Bank of India',
        'Bank of Baroda','Kotak Mahindra Bank','IndusInd Bank','Federal Bank',
        'IDBI Bank','RBL Bank','Yes Bank','Ujjivan Small Finance Bank',
        'Union Bank of India','Indian Bank','Canara Bank','Equitas Small Finance Bank',
        'Bharat Petroleum (BPCL)','Hindustan Petroleum (HPCL)',
        'Indian Oil (IOCL)','Essar','Other EDC Provider'
      ]
    ];
}
function bsm_normalized_list(mixed $values, int $max=100): array {
    if(!is_array($values)||count($values)>$max) bsm_fail('Invalid bank/provider selection.');
    $list=[];$seen=[];
    foreach($values as $value){
        $name=bsm_text($value,'Bank/provider name',120);
        $key=mb_strtolower($name,'UTF-8');
        if(isset($seen[$key]))continue;
        $seen[$key]=true;$list[]=$name;
    }
    return $list;
}
function bsm_bank_options(PDO $db,int $branch):array {
    $v=bsm_setting($db,$branch,'bunk_edc_bank_providers_v1');
    $out=[];foreach($v as $item) if(is_string($item) && $item!=='' && mb_strlen($item)<=120)$out[]=$item;
    return array_values(array_unique($out));
}
function bsm_machine_types(PDO $db,int $branch): array {
    return bsm_setting($db,$branch,'bunk_edc_card_types_v1');
}
function bsm_accounts(PDO $db,int $branch): array {
    $s=$db->prepare('SELECT id,bank_name,account_number FROM bank_accounts WHERE branch_id=? AND status=1 ORDER BY bank_name,id');
    $s->execute([$branch]);$rows=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $num=(string)$r['account_number'];
        $rows[]=['id'=>(int)$r['id'],'label'=>$r['bank_name'].' ····'.substr($num,-4)];
    }
    return $rows;
}
function bsm_machines(PDO $db,int $branch):array {
    $sql='SELECT s.id,s.machine_name,s.terminal_id,s.merchant_id,s.provider_name,s.bank_account_id,
           s.mdr_percentage,s.settlement_days,s.status, b.bank_name
           FROM swiping_machines s LEFT JOIN bank_accounts b
             ON b.id=s.bank_account_id AND b.branch_id=s.branch_id
           WHERE s.branch_id=? ORDER BY s.status DESC,s.id DESC';
    $s=$db->prepare($sql);$s->execute([$branch]);
    $types=bsm_machine_types($db,$branch);$rows=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['id'];
        $rows[]=[
            'id'=>$id,'machine_name'=>(string)$r['machine_name'],
            'terminal_id'=>(string)$r['terminal_id'],
            'merchant_id'=>(string)($r['merchant_id']??''),
            'provider_name'=>(string)$r['provider_name'],
            'bank_account_id'=>$r['bank_account_id']===null?null:(int)$r['bank_account_id'],
            'bank_name'=>(string)($r['bank_name']??''),
            'mdr_percentage'=>(string)$r['mdr_percentage'],
            'settlement_days'=>(int)$r['settlement_days'],
            'card_type'=>($types[(string)$id]??'Bank')==='Company'?'Company':'Bank',
            'status'=>(int)$r['status']
        ];
    }
    return $rows;
}
function bsm_valid_account(PDO $db,int $branch,mixed $value):?int {
    if($value===null || $value==='' || $value===0)return null;
    $id=bsm_id($value,'settlement bank account');
    $s=$db->prepare('SELECT id FROM bank_accounts WHERE id=? AND branch_id=? AND status=1 LIMIT 1');
    $s->execute([$id,$branch]);
    if(!$s->fetchColumn())bsm_fail('Settlement account must be an active bank account of this branch.',409);
    return $id;
}
function bsm_entry(PDO $db,int $branch,array $item): array {
    $type=(string)($item['card_type']??'Bank');
    if(!in_array($type,['Bank','Company'],true))bsm_fail('Card Type must be Bank or Company.');
    $days=filter_var($item['settlement_days']??1,FILTER_VALIDATE_INT);
    if($days===false||$days<0||$days>365)bsm_fail('Settlement days must be between 0 and 365.');
    $mdr=$item['mdr_percentage']??'0';
    if(!is_scalar($mdr)||!preg_match('/^(?:\d{1,3})(?:\.\d{1,2})?$/',(string)$mdr)||(float)$mdr>100)
        bsm_fail('MDR percentage must be between 0 and 100.');
    $merchant=$item['merchant_id']??'';
    $merchant=$merchant===null?'':trim((string)$merchant);
    if(mb_strlen($merchant)>100||preg_match('/[\x00-\x1F\x7F]/u',$merchant))bsm_fail('Merchant ID is too long or invalid.');
    return [
      'machine_name'=>bsm_text($item['machine_name']??null,'Card/Machine Name',120),
      'terminal_id'=>bsm_text($item['terminal_id']??null,'Actual Terminal ID',80),
      'provider_name'=>bsm_text($item['provider_name']??null,'EDC provider',120),
      'merchant_id'=>$merchant===''?null:$merchant,
      'bank_account_id'=>bsm_valid_account($db,$branch,$item['bank_account_id']??null),
      'mdr_percentage'=>(string)$mdr,
      'settlement_days'=>$days,'card_type'=>$type
    ];
}
function bsm_audit(array $access,int $branch,int $company,int $action,array $before,array $after,?int $id=null):void {
    audit_log((int)$access['user']['id'],$action,[
       'company_id'=>$company,'branch_id'=>$branch,
       'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,
       'old_data'=>$before,'new_data'=>$after
    ]);
}

$method=request_method();
if($method==='GET'){
    $access=require_permission('bunk-swiping-machines.php',ACTION_VIEW);
    $db=db();[$branch,$company]=bsm_scope($db,$access['user']);
    $machines=bsm_machines($db,$branch);
    $active=0;$bank=0;
    foreach($machines as $m){if($m['status']===1){++$active;if($m['card_type']==='Bank')++$bank;}}
    json_success('EDC machines loaded.',[
      'machines'=>$machines,'accounts'=>bsm_accounts($db,$branch),
      'bank_providers'=>bsm_bank_options($db,$branch),'catalog'=>bsm_catalog(),
      'summary'=>['active'=>$active,'inactive'=>count($machines)-$active,
                  'bank_cards'=>$bank,'company_cards'=>$active-$bank],
      'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if($method!=='POST')json_error('Method not allowed.',405);
$data=request_data();
$operation=(string)($data['operation']??'');
$action=match($operation){
   'bulk_create'=>ACTION_CREATE,
   'save_bank_providers','update','restore'=>ACTION_UPDATE,
   'deactivate'=>ACTION_DELETE,
   default=>0
};
if(!$action)json_error('Unknown EDC operation.',422);
$access=require_permission('bunk-swiping-machines.php',$action);
$db=db();$actor=(int)$access['user']['id'];
try{
    $db->beginTransaction();
    [$branch,$company]=bsm_scope($db,$access['user'],true);
    $before=[];$after=[];$id=null;$message='Saved.';
    if($operation==='save_bank_providers'){
        $chosen=bsm_normalized_list($data['providers']??null);
        $before=['providers'=>bsm_bank_options($db,$branch)];
        bsm_store($db,$branch,'bunk_edc_bank_providers_v1',$chosen,$actor);
        $after=['providers'=>$chosen];
        $message='Bank/provider choices updated.';
    } elseif($operation==='bulk_create'){
        $entries=$data['machines']??null;
        if(!is_array($entries)||!count($entries)||count($entries)>25)bsm_fail('Select 1 to 25 EDC machines.');
        $insert=$db->prepare('INSERT INTO swiping_machines
          (branch_id,machine_name,terminal_id,merchant_id,provider_name,bank_account_id,
           mdr_percentage,settlement_days,status,created_by,updated_by)
          VALUES(?,?,?,?,?,?,?,?,1,?,?)');
        $types=bsm_machine_types($db,$branch);$used=[];$created=[];
        foreach($entries as $entry){
            if(!is_array($entry))bsm_fail('Invalid machine details.');
            $m=bsm_entry($db,$branch,$entry);
            $termKey=mb_strtolower($m['terminal_id'],'UTF-8');
            if(isset($used[$termKey]))bsm_fail('Duplicate Terminal ID in this request: '.$m['terminal_id']);
            $used[$termKey]=true;
            $insert->execute([$branch,$m['machine_name'],$m['terminal_id'],$m['merchant_id'],
                $m['provider_name'],$m['bank_account_id'],$m['mdr_percentage'],
                $m['settlement_days'],$actor,$actor]);
            $newId=(int)$db->lastInsertId();$types[(string)$newId]=$m['card_type'];
            $created[]=['id'=>$newId,'machine_name'=>$m['machine_name'],'terminal_id'=>$m['terminal_id']];
        }
        bsm_store($db,$branch,'bunk_edc_card_types_v1',$types,$actor);
        $after=['created'=>$created];$message=count($created).' EDC machine(s) added.';
    } else {
        $id=bsm_id($data['id']??null);
        $s=$db->prepare('SELECT id,machine_name,terminal_id,provider_name,status FROM swiping_machines
                        WHERE branch_id=? AND id=? LIMIT 1 FOR UPDATE');
        $s->execute([$branch,$id]);$existing=$s->fetch(PDO::FETCH_ASSOC);
        if(!$existing)bsm_fail('Machine not found in this branch.',404);
        $before=$existing;
        if($operation==='update'){
            if((int)$existing['status']!==1)bsm_fail('Restore this machine before editing.',409);
            $m=bsm_entry($db,$branch,$data);
            $s=$db->prepare('UPDATE swiping_machines SET machine_name=?,terminal_id=?,merchant_id=?,
                 provider_name=?,bank_account_id=?,mdr_percentage=?,settlement_days=?,updated_by=?
                 WHERE id=? AND branch_id=?');
            $s->execute([$m['machine_name'],$m['terminal_id'],$m['merchant_id'],$m['provider_name'],
                $m['bank_account_id'],$m['mdr_percentage'],$m['settlement_days'],$actor,$id,$branch]);
            $types=bsm_machine_types($db,$branch);$types[(string)$id]=$m['card_type'];
            bsm_store($db,$branch,'bunk_edc_card_types_v1',$types,$actor);
            $after=$m;$message='EDC machine updated.';
        }elseif($operation==='deactivate'){
            if((int)$existing['status']===0)bsm_fail('Machine already inactive.',409);
            $s=$db->prepare('UPDATE swiping_machines SET status=0,updated_by=? WHERE branch_id=? AND id=?');
            $s->execute([$actor,$branch,$id]);$after=['status'=>0];
            $message='EDC machine moved to Inactive List.';
        }elseif($operation==='restore'){
            if((int)$existing['status']===1)bsm_fail('Machine already active.',409);
            $s=$db->prepare('UPDATE swiping_machines SET status=1,updated_by=? WHERE branch_id=? AND id=?');
            $s->execute([$actor,$branch,$id]);$after=['status'=>1];$message='EDC machine restored.';
        }
    }
    $db->commit();
    try{bsm_audit($access,$branch,$company,$action,$before,$after,$id);}
    catch(Throwable $logError){error_log('Swiping Machines audit log error: '.$logError->getMessage());}
    json_success($message,[]);
}catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)
       json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')
       json_error('Duplicate terminal ID or invalid linked bank account. Check your entries.',409);
    error_log('Bunk Swiping Machines API: '.$e->getMessage());
    json_error('Unable to save EDC machines. Confirm your existing Bunk Master tables were installed, then check PHP error log.',500);
}
