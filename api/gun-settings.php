<?php
/** Fuel Station ERP | Gun Settings: names, display ordering, island mapping.
 * No schema changes: gun changes use fuel_guns; branch settings use app_settings.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const GS_ORDER_KEY = 'gun_settings_order_v1';
const GS_ISLAND_KEY = 'gun_island_mapping_v1';
const GS_DUTY_KEYS = ['Cash','PetroCard','Card','Wallet','Credit Sales','Cheque or RTGS','Bank Deposit','Expenses','Credit Collection','Advance Return','Bowser Filling'];

function gs_fail(string $message, int $code = 422): never { throw new RuntimeException($message, $code); }
function gs_id(mixed $value, string $label = 'record'): int {
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($n===false) gs_fail('Invalid '.$label.' ID.');
    return (int)$n;
}
function gs_name(mixed $value, string $label, int $max): string {
    if (!is_string($value)) gs_fail($label.' is required.');
    $s = trim(preg_replace('/\s+/u',' ',$value) ?? '');
    if ($s==='' || mb_strlen($s, 'UTF-8')>$max || preg_match('/[\x00-\x1F\x7F]/u', $s))
        gs_fail($label.' must be 1–'.$max.' characters without control characters.');
    return $s;
}
function gs_scope(PDO $db, array $user, bool $lock = false): array {
    if ((int)($user['role_type']??0)===2) gs_fail('A branch login is required.',403);
    $bid=(int)($user['branch_id']??0);
    if ($bid<1) gs_fail('No assigned branch.',403);
    $s=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$bid]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if (!$r) gs_fail('Your branch or company is inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function gs_get_setting(PDO $db, int $branch, string $key): array {
    $q=$db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $q->execute([$branch,$key]);$raw=$q->fetchColumn();
    if ($raw===false) return [];
    $data=json_decode((string)$raw,true);
    if (!is_array($data)) gs_fail('Invalid stored Gun Settings data.',500);
    return $data;
}
function gs_put_setting(PDO $db, int $branch, int $actor, string $key, array $data, string $description): void {
    $q=$db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),description=VALUES(description),updated_by=VALUES(updated_by),updated_at=NOW()');
    $q->execute([$branch,$key,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$description,$actor]);
}
function gs_guns(PDO $db, int $branch, int $company, bool $all=false): array {
    $sql='SELECT g.id,g.gun_code AS name,g.fuel_type_id,g.status,f.name AS fuel_name FROM fuel_guns g JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=? WHERE g.branch_id=?'.($all?'':' AND g.status=1').' ORDER BY g.id';
    $q=$db->prepare($sql);$q->execute([$company,$branch]);
    return array_map(static function($r){return ['id'=>(int)$r['id'],'name'=>(string)$r['name'],'fuel_type_id'=>(int)$r['fuel_type_id'],'fuel_name'=>(string)$r['fuel_name'],'status'=>(int)$r['status']];},$q->fetchAll(PDO::FETCH_ASSOC));
}
function gs_fuels(PDO $db,int $company):array {
    $q=$db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND status=1 ORDER BY name,id');$q->execute([$company]);
    return array_map(static fn($r)=>['id'=>(int)$r['id'],'name'=>(string)$r['name']],$q->fetchAll(PDO::FETCH_ASSOC));
}
function gs_normal_order(array $items, mixed $stored):array {
    $keyed=[];
    foreach($items as $item) $keyed[(string)$item['id']]=$item;
    $out=[];$seen=[];
    foreach(is_array($stored)?$stored:[] as $id){$key=(string)$id;if(isset($keyed[$key])&&!isset($seen[$key])){$out[]=$keyed[$key];$seen[$key]=true;}}
    foreach($keyed as $key=>$item)if(!isset($seen[$key]))$out[]=$item;
    return $out;
}
function gs_order_groups(PDO $db,int $branch,int $company):array {
    $guns=array_map(static fn($g)=>['id'=>$g['id'],'name'=>$g['name'].' - '.$g['fuel_name']],gs_guns($db,$branch,$company));
    $duty=array_map(static fn($key)=>['id'=>$key,'name'=>$key],GS_DUTY_KEYS);
    $q=$db->prepare('SELECT id,machine_name AS name,provider_name FROM swiping_machines WHERE branch_id=? AND status=1 ORDER BY id');$q->execute([$branch]);
    $cards=array_map(static fn($r)=>['id'=>(int)$r['id'],'name'=>(string)$r['name']],$q->fetchAll(PDO::FETCH_ASSOC));
    $q=$db->prepare('SELECT id,wallet_name AS name FROM wallet_accounts WHERE branch_id=? AND status=1 ORDER BY id');$q->execute([$branch]);
    $wallets=array_map(static fn($r)=>['id'=>(int)$r['id'],'name'=>(string)$r['name']],$q->fetchAll(PDO::FETCH_ASSOC));
    $setting=gs_get_setting($db,$branch,GS_ORDER_KEY);
    return [
      'guns'=>gs_normal_order($guns,$setting['guns']??[]),
      'duty'=>gs_normal_order($duty,$setting['duty']??[]),
      'cards'=>gs_normal_order($cards,$setting['cards']??[]),
      'wallets'=>gs_normal_order($wallets,$setting['wallets']??[])
    ];
}
function gs_islands(PDO $db,int $branch):array {
    $data=gs_get_setting($db,$branch,GS_ISLAND_KEY);
    $islands=[];$used=[];
    foreach(($data['islands']??[]) as $r){
        if(!is_array($r))continue;
        $id=(int)($r['id']??0);$name=trim((string)($r['name']??''));
        if($id>0 && $name!=='' && !isset($used[$id])){$islands[]=['id'=>$id,'name'=>$name];$used[$id]=true;}
    }
    $map=[];foreach(($data['gun_islands']??[]) as $id=>$isl){
        if(ctype_digit((string)$id) && (int)$id>0 && isset($used[(int)$isl]))$map[(string)(int)$id]=(int)$isl;
    }
    return ['islands'=>$islands,'gun_islands'=>$map];
}
function gs_audit(array $access,int $branch,int $company,int $action,array $before,array $after,?int $id=null):void {
    try{audit_log((int)$access['user']['id'],$action,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$before,'new_data'=>$after]);}
    catch(Throwable $e){error_log('Gun Settings audit failure: '.$e->getMessage());}
}
function gs_has_history(PDO $db,int $gunId):bool {
    $q=$db->prepare('SELECT (SELECT COUNT(*) FROM fuel_gun_tank_mapping WHERE gun_id=?) + (SELECT COUNT(*) FROM gun_assignments WHERE gun_id=?)');
    $q->execute([$gunId,$gunId]);return (int)$q->fetchColumn()>0;
}
function gs_has_active_links(PDO $db,int $gunId):bool {
    $q=$db->prepare('SELECT (SELECT COUNT(*) FROM fuel_gun_tank_mapping WHERE gun_id=? AND ended_at IS NULL) + (SELECT COUNT(*) FROM gun_assignments WHERE gun_id=? AND status=1 AND ended_at IS NULL)');
    $q->execute([$gunId,$gunId]);return (int)$q->fetchColumn()>0;
}

$mode=(string)($_GET['view']??'');
$data=[];$operation='';
if(request_method()==='GET'){
    $menu=match($mode){'names'=>'gun-change-names.php','order'=>'gun-order.php','islands'=>'gun-link-island.php','printout'=>'gun-names-printout.php',default=>''};
    if($menu==='')json_error('Unknown Gun Settings view.',422);
    $access=require_permission($menu,ACTION_VIEW);$db=db();[$branch,$company]=gs_scope($db,$access['user']);
    $payload=['allowed_actions'=>array_values(array_map('intval',$access['actions']))];
    if($mode==='names'){$payload['guns']=gs_guns($db,$branch,$company,true);$payload['fuels']=gs_fuels($db,$company);}
    if($mode==='order')$payload['groups']=gs_order_groups($db,$branch,$company);
    if($mode==='islands'){$payload['guns']=gs_guns($db,$branch,$company);$payload+=gs_islands($db,$branch);}
    if($mode==='printout'){
        // Reuse the saved gun display order; no new tables or stored print rows.
        $activeGuns=gs_guns($db,$branch,$company);
        $printGuns=array_map(static fn(array $g):array=>[
            'id'=>$g['id'],
            'name'=>$g['name'],
            'fuel_name'=>$g['fuel_name']
        ],$activeGuns);
        $stored=gs_get_setting($db,$branch,GS_ORDER_KEY);
        $payload['guns']=gs_normal_order($printGuns,$stored['guns']??[]);
        // A separate Print permission is required to invoke printing.
        $payload['can_print']=in_array(ACTION_PRINT,array_map('intval',$access['actions']),true);
    }
    json_success('Gun Settings loaded.',$payload);
}
if(request_method()!=='POST')json_error('Method not allowed.',405);
$data=request_data();$operation=(string)($data['operation']??'');
$menu=match($operation){
    'rename_guns','deactivate_gun'=>'gun-change-names.php',
    'save_order'=>'gun-order.php',
    'add_islands','rename_island','remove_island','save_mapping'=>'gun-link-island.php',
    default=>''
};
if($menu==='')json_error('Unknown Gun Settings operation.',422);
$action=$operation==='deactivate_gun'?ACTION_DELETE:ACTION_UPDATE;
$access=require_permission($menu,$action);$db=db();$actor=(int)$access['user']['id'];
try{
    $db->beginTransaction();[$branch,$company]=gs_scope($db,$access['user'],true);
    $old=[];$new=[];$message='Changes saved.';$record=null;
    if($operation==='rename_guns'){
        $rows=$data['guns']??null;
        if(!is_array($rows)||!count($rows)||count($rows)>500)gs_fail('Enter 1–500 active gun records.');
        $all=gs_guns($db,$branch,$company,true);$byId=[];$otherNames=[];
        foreach($all as $r){$byId[$r['id']]=$r;$otherNames[mb_strtolower($r['name'],'UTF-8')]=$r['id'];}
        $fuelIds=array_column(gs_fuels($db,$company),'id');$validFuel=array_fill_keys($fuelIds,true);
        $updates=[];$inputIds=[];$names=[];
        foreach($rows as $row){
            if(!is_array($row))gs_fail('Invalid gun data.');$id=gs_id($row['id']??null,'gun');
            if(isset($inputIds[$id]))gs_fail('Gun appears more than once.');$inputIds[$id]=true;
            if(!isset($byId[$id])||$byId[$id]['status']!==1)gs_fail('A gun is not active in this branch.',409);
            $name=gs_name($row['name']??null,'Gun Name',40);$key=mb_strtolower($name,'UTF-8');
            if(isset($names[$key]))gs_fail('Gun names must be unique.');$names[$key]=true;
            $fuelId=gs_id($row['fuel_type_id']??null,'fuel type');if(!isset($validFuel[$fuelId]))gs_fail('Select an active fuel type.',409);
            if($byId[$id]['fuel_type_id']!==$fuelId && gs_has_history($db,$id))gs_fail('Cannot change fuel type of '.$byId[$id]['name'].' because it has historical assignments or tank mappings.',409);
            $updates[$id]=['id'=>$id,'name'=>$name,'fuel_type_id'=>$fuelId];
        }
        foreach($all as $g)if(!isset($inputIds[$g['id']]) && isset($names[mb_strtolower($g['name'],'UTF-8')]))gs_fail('Gun name already belongs to another gun.',409);
        // Temporary names permit swapping G1 / G2 safely under UNIQUE(branch_id,gun_code).
        $tmp=$db->prepare('UPDATE fuel_guns SET gun_code=? WHERE id=? AND branch_id=?');
        foreach($updates as $id=>$row){
            if($row['name']!==$byId[$id]['name']){
                $candidate='__GS_TMP_'.$id;
                if(isset($otherNames[mb_strtolower($candidate,'UTF-8')]))gs_fail('Temporary gun-name collision.',409);
                $tmp->execute([$candidate,$id,$branch]);
            }
        }
        $q=$db->prepare('UPDATE fuel_guns SET gun_code=?, fuel_type_id=? WHERE id=? AND branch_id=? AND status=1');
        foreach($updates as $id=>$r)$q->execute([$r['name'],$r['fuel_type_id'],$id,$branch]);
        $old=['guns'=>array_values(array_intersect_key($byId,$inputIds))];$new=['guns'=>array_values($updates)];$message=count($updates).' guns updated.';
    } elseif($operation==='deactivate_gun'){
        $id=gs_id($data['id']??null,'gun');$record=$id;
        $q=$db->prepare('SELECT id,gun_code,status FROM fuel_guns WHERE id=? AND branch_id=? FOR UPDATE');$q->execute([$id,$branch]);$gun=$q->fetch(PDO::FETCH_ASSOC);
        if(!$gun || (int)$gun['status']!==1)gs_fail('Gun not active in this branch.',409);
        if(gs_has_active_links($db,$id))gs_fail('This gun is linked to an active tank mapping or duty shift. End that link first.',409);
        $q=$db->prepare('UPDATE fuel_guns SET status=0 WHERE id=? AND branch_id=?');$q->execute([$id,$branch]);
        $old=['id'=>$id,'status'=>1];$new=['id'=>$id,'status'=>0];$message='Gun moved to Inactive List. Restore it in Bunk Master Setup → Guns.';
    } elseif($operation==='save_order'){
        $groups=gs_order_groups($db,$branch,$company);$value=[];$old=gs_get_setting($db,$branch,GS_ORDER_KEY);
        foreach(['guns','duty','cards','wallets'] as $key){
            $submitted=$data[$key]??null;if(!is_array($submitted))gs_fail('Missing '.$key.' order.');
            $expected=array_map('strval',array_column($groups[$key],'id'));
            $actual=array_map(static fn($v)=>is_scalar($v)?(string)$v:'',$submitted);
            if(count($actual)!==count($expected)||count(array_unique($actual))!==count($actual))gs_fail('Invalid '.$key.' order. Refresh and retry.',409);
            if(array_diff($actual,$expected)||array_diff($expected,$actual))gs_fail($key.' items have changed. Refresh and retry.',409);
            $value[$key]=($key==='duty')?$actual:array_map('intval',$actual);
        }
        gs_put_setting($db,$branch,$actor,GS_ORDER_KEY,$value,'Display order for guns, duty collection, EDC machines and wallets.');
        $new=$value;$message='Gun and collection display orders saved.';
    } else {
        $settings=gs_islands($db,$branch);$old=$settings;
        $islands=$settings['islands'];$mapping=$settings['gun_islands'];
        if($operation==='add_islands'){
            $names=$data['names']??null;if(!is_array($names)||count($names)>5)gs_fail('Enter up to five island names.');
            $keys=[];foreach($islands as $r)$keys[mb_strtolower($r['name'],'UTF-8')]=true;
            $max=0;foreach($islands as $r)$max=max($max,$r['id']);$added=0;
            foreach($names as $name){if(!is_string($name)||trim($name)==='')continue;
                $clean=gs_name($name,'Island name',80);$key=mb_strtolower($clean,'UTF-8');
                if(isset($keys[$key]))gs_fail('Island name already exists: '.$clean,409);
                $keys[$key]=true;$islands[]=['id'=>++$max,'name'=>$clean];$added++;
            }
            if(!$added)gs_fail('Enter at least one island name.');
            if(count($islands)>100)gs_fail('Maximum 100 islands per branch.');
            $message=$added.' island(s) added.';
        } elseif($operation==='rename_island'){
            $id=gs_id($data['id']??null,'island');$name=gs_name($data['name']??null,'Island Name',80);$found=false;
            foreach($islands as &$r){if($r['id']===$id){$r['name']=$name;$found=true;}else if(mb_strtolower($r['name'],'UTF-8')===mb_strtolower($name,'UTF-8'))gs_fail('Island name already exists.',409);}unset($r);
            if(!$found)gs_fail('Island not found.',404);$message='Island renamed.';
        } elseif($operation==='remove_island'){
            $id=gs_id($data['id']??null,'island');$found=false;
            foreach($mapping as $gun=>$value)if($value===$id)gs_fail('Island has guns assigned. Unlink those guns first.',409);
            foreach($islands as $i=>$r)if($r['id']===$id){unset($islands[$i]);$found=true;}
            if(!$found)gs_fail('Island not found.',404);$islands=array_values($islands);$message='Island deleted.';
        } elseif($operation==='save_mapping'){
            $submitted=$data['mapping']??null;if(!is_array($submitted))gs_fail('Missing gun mapping.');
            $guns=gs_guns($db,$branch,$company);$ids=array_fill_keys(array_column($guns,'id'),true);
            $islandIds=array_fill_keys(array_column($islands,'id'),true);
            if(count($submitted)!==count($ids))gs_fail('Gun list has changed. Refresh and retry.',409);
            $newMap=[];$seen=[];
            foreach($submitted as $g=>$island){$gun=gs_id($g,'gun');if(!isset($ids[$gun])||isset($seen[$gun]))gs_fail('Invalid gun mapping. Refresh and retry.',409);
                $seen[$gun]=true;
                if($island===null||$island===''||$island===0||$island==='0')continue;
                $isl=gs_id($island,'island');if(!isset($islandIds[$isl]))gs_fail('Selected island is no longer available.',409);
                $newMap[(string)$gun]=$isl;
            }
            $mapping=$newMap;$message='Gun-to-island mapping saved.';
        }
        $new=['islands'=>$islands,'gun_islands'=>$mapping];
        gs_put_setting($db,$branch,$actor,GS_ISLAND_KEY,$new,'Station pump-islands and their active gun mapping.');
    }
    $db->commit();gs_audit($access,$branch,$company,$action,$old,$new,$record);
    json_success($message);
} catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')json_error('Duplicate gun or linked record. Check your entries.',409);
    error_log('Gun Settings API failure: '.$e->getMessage());
    json_error('Could not save Gun Settings. Check the PHP error log.',500);
}
