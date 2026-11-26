<?php
/** Fuel Station ERP | Settings > EDC / Wallets Mapping.
 * Real financial bank links use the existing bank_account_id fields.
 * Bank-name-only setup links use ONE branch app_settings JSON record.
 * No new tables, columns, or financial postings.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const EWM_BANK_KEY = 'bunk_bank_master_v1';
const EWM_LINK_KEY = 'bunk_edc_wallet_bank_master_links_v1';

function ewm_fail(string $message, int $status=422): never { throw new RuntimeException($message,$status); }
function ewm_scope(PDO $db,array $user,bool $lock=false):array {
    if((int)($user['role_type']??0)===2)ewm_fail('A branch login is required.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1)ewm_fail('No branch is assigned to this login.',403);
    $stmt=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $stmt->execute([$branch]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$row)ewm_fail('The selected branch or company is inactive.',403);
    return [(int)$row['id'],(int)$row['company_id']];
}
function ewm_setting(PDO $db,int $branch,string $key):array {
    $stmt=$db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$branch,$key]);$raw=$stmt->fetchColumn();
    if($raw===false)return [];
    try{$val=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){ewm_fail('Invalid saved mapping settings.',500);}
    if(!is_array($val))ewm_fail('Invalid saved mapping structure.',500);
    return $val;
}
function ewm_save_setting(PDO $db,int $branch,int $actor,array $data):void {
    $stmt=$db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');
    $stmt->execute([$branch,EWM_LINK_KEY,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
        'Bank-master-only mappings for EDC and wallet records; actual bank links use bank_account_id.',$actor]);
}
function ewm_options(PDO $db,int $branch):array {
    $master=ewm_setting($db,$branch,EWM_BANK_KEY);
    $realStmt=$db->prepare('SELECT id,bank_name,account_number,account_type FROM bank_accounts WHERE branch_id=? AND status=1 ORDER BY bank_name,id');
    $realStmt->execute([$branch]);$accounts=[];
    foreach($realStmt->fetchAll(PDO::FETCH_ASSOC) as $r){$id=(int)$r['id'];$accounts[$id]=$r;}
    $options=[];$seenAccount=[];
    foreach($master as $item){
        if(!is_array($item)||!is_string($item['id']??null)||!is_string($item['name']??null)
           ||(int)($item['status']??1)!==1)continue;
        $id=trim((string)$item['id']);$name=trim((string)$item['name']);
        if($id===''||$name===''||strlen($id)>32)continue;
        $type=in_array($item['account_type']??'',['Current','OD','Savings','Franchise'],true)?$item['account_type']:'Current';
        $accountId=(int)($item['bank_account_id']??0);
        // An inactive real account must not be presented as a valid settlement link.
        if($accountId>0 && !isset($accounts[$accountId]))continue;
        $options[]=['value'=>'master:'.$id,'label'=>$name.' - '.$type,'real_account_id'=>$accountId?:null];
        if($accountId>0)$seenAccount[$accountId]=true;
    }
    foreach($accounts as $id=>$a){
        if(isset($seenAccount[$id]))continue;
        $type=ucfirst(strtolower((string)$a['account_type']));
        $options[]=['value'=>'account:'.$id,'label'=>(string)$a['bank_name'].' - '.$type.' ····'.substr((string)$a['account_number'],-4),'real_account_id'=>$id];
    }
    return $options;
}
function ewm_resolve(?int $realBank,int $id,string $source,array $links,array $options):array {
    $current='';$missing=false;
    if($realBank!==null){
        foreach($options as $op){if(($op['real_account_id']??null)===$realBank){$current=$op['value'];break;}}
        if($current==='')$missing=true;
    }else{
        $saved=$links[$source][(string)$id]??'';
        if(is_string($saved)&&$saved!==''){
            $found=false;foreach($options as $op){if($op['value']===$saved){$found=true;break;}}
            $current=$found?$saved:'';
            $missing=!$found;
        }
    }
    return ['selected'=>$current,'missing'=>$missing];
}
function ewm_rows(PDO $db,int $branch,array $links,array $options):array {
    $q=$db->prepare('SELECT id,machine_name,provider_name,terminal_id,bank_account_id FROM swiping_machines WHERE branch_id=? AND status=1 ORDER BY machine_name,id');
    $q->execute([$branch]);$machines=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['id'];$s=ewm_resolve($r['bank_account_id']===null?null:(int)$r['bank_account_id'],$id,'edc',$links,$options);
        $machines[]=['id'=>$id,'name'=>(string)$r['machine_name'],'provider'=>(string)$r['provider_name'],
            'terminal'=>(string)$r['terminal_id'],'selected'=>$s['selected'],'missing'=>$s['missing']];
    }
    $q=$db->prepare('SELECT id,wallet_name,provider_name,bank_account_id FROM wallet_accounts WHERE branch_id=? AND status=1 ORDER BY wallet_name,id');
    $q->execute([$branch]);$wallets=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['id'];$s=ewm_resolve($r['bank_account_id']===null?null:(int)$r['bank_account_id'],$id,'wallet',$links,$options);
        $wallets[]=['id'=>$id,'name'=>(string)$r['wallet_name'],'provider'=>(string)$r['provider_name'],
            'selected'=>$s['selected'],'missing'=>$s['missing']];
    }
    return [$machines,$wallets];
}
function ewm_id(mixed $raw):int {
    $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false)ewm_fail('Invalid machine or wallet ID.');
    return (int)$id;
}
function ewm_valid_changes(mixed $raw):array {
    if(!is_array($raw)||count($raw)>300)ewm_fail('Invalid mappings list (maximum 300 changes).');
    $result=[];$seen=[];
    foreach($raw as $r){
        if(!is_array($r)||!in_array(($r['source']??null),['edc','wallet'],true))ewm_fail('Invalid mapping type.');
        $source=$r['source'];$id=ewm_id($r['id']??null);
        $value=$r['selected']??null;
        if(!is_string($value)||strlen($value)>80)ewm_fail('Invalid bank selection.');
        $key=$source.':'.$id;if(isset($seen[$key]))ewm_fail('A mapping was sent twice.');
        $seen[$key]=true;$result[]=['source'=>$source,'id'=>$id,'selected'=>$value];
    }
    return $result;
}

$method=request_method();
if($method==='GET'){
    $access=require_permission('edc-wallet-mapping.php',ACTION_VIEW);
    $db=db();[$branch]=ewm_scope($db,$access['user']);
    $options=ewm_options($db,$branch);$links=ewm_setting($db,$branch,EWM_LINK_KEY);
    [$machines,$wallets]=ewm_rows($db,$branch,$links,$options);
    json_success('EDC and Wallet bank mapping loaded.',[
        'banks'=>$options,'edc'=>$machines,'wallets'=>$wallets,
        'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if($method!=='POST')json_error('Method not allowed.',405);
$payload=request_data();
if(($payload['operation']??'')!=='save_mappings')json_error('Unknown mapping operation.',422);
$access=require_permission('edc-wallet-mapping.php',ACTION_UPDATE);
$db=db();$actor=(int)$access['user']['id'];
try{
    $changes=ewm_valid_changes($payload['items']??null);
    if(!$changes)ewm_fail('No mapping changes were supplied.');
    $db->beginTransaction();
    [$branch,$company]=ewm_scope($db,$access['user'],true);
    $options=ewm_options($db,$branch);$allowed=[];
    foreach($options as $item)$allowed[$item['value']]=$item;
    $links=ewm_setting($db,$branch,EWM_LINK_KEY);
    if(!isset($links['edc'])||!is_array($links['edc']))$links['edc']=[];
    if(!isset($links['wallet'])||!is_array($links['wallet']))$links['wallet']=[];
    $before=[];$after=[];
    $lookup=[
        'edc'=>$db->prepare('SELECT id,bank_account_id FROM swiping_machines WHERE id=? AND branch_id=? AND status=1 FOR UPDATE'),
        'wallet'=>$db->prepare('SELECT id,bank_account_id FROM wallet_accounts WHERE id=? AND branch_id=? AND status=1 FOR UPDATE')
    ];
    $update=[
        'edc'=>$db->prepare('UPDATE swiping_machines SET bank_account_id=?,updated_by=? WHERE id=? AND branch_id=? AND status=1'),
        'wallet'=>$db->prepare('UPDATE wallet_accounts SET bank_account_id=?,updated_by=? WHERE id=? AND branch_id=? AND status=1')
    ];
    foreach($changes as $r){
        $source=$r['source'];$id=$r['id'];$selected=$r['selected'];
        $lookup[$source]->execute([$id,$branch]);$current=$lookup[$source]->fetch(PDO::FETCH_ASSOC);
        if(!$current)ewm_fail('A selected EDC machine or wallet is inactive or unavailable. Refresh this page.',409);
        if($selected!==''&&!isset($allowed[$selected]))ewm_fail('The chosen bank is not active or belongs to another branch. Refresh.',409);
        $realId=$selected!==''?($allowed[$selected]['real_account_id']??null):null;
        $before[]=['source'=>$source,'id'=>$id,'real_account_id'=>$current['bank_account_id'],'bank_master'=>$links[$source][(string)$id]??null];
        if($selected!==''&&str_starts_with($selected,'master:')&&$realId===null){
            $links[$source][(string)$id]=$selected;
        }else{
            unset($links[$source][(string)$id]);
        }
        $update[$source]->execute([$realId,$actor,$id,$branch]);
        $after[]=['source'=>$source,'id'=>$id,'selected'=>$selected];
    }
    ewm_save_setting($db,$branch,$actor,$links);
    $db->commit();
    try{audit_log($actor,ACTION_UPDATE,[
        'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
        'old_data'=>$before,'new_data'=>$after
    ]);}catch(Throwable $auditError){error_log('EDC / Wallet mapping audit failed: '.$auditError->getMessage());}
    json_success(count($changes).' mapping(s) saved.');
}catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<600)json_error($e->getMessage(),(int)$e->getCode());
    error_log('EDC / Wallet mapping failed: '.$e->getMessage());
    json_error('Unable to save mappings. Check the server error log.',500);
}
