<?php
/** Fuel Station ERP | Branch Fuel Rate Update and immutable change history.
 * Fuel prices: fuel_prices; lube barrel price: linked company's lube_products.selling_price.
 * A grouped save is recorded in fuel_rate_updates (one authoritative event per save).
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function fr_fail(string $message, int $status=422): never { throw new RuntimeException($message,$status); }
function fr_scope(PDO $db,array $user,bool $lock=false):array {
    if ((int)($user['role_type']??0)===2) fr_fail('Fuel rates require a business branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1)fr_fail('No branch is assigned to this login.',403);
    $s=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$branch]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if(!$r)fr_fail('This branch or company is inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function fr_lube_permission(array $user):bool {
    $menu=menu_by_path('lubes-inventory.php');
    return in_array(ACTION_UPDATE,effective_actions_for_menu($user,$menu),true);
}
function fr_selected(PDO $db,int $branch):array {
    $s=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_fuel_ids_v1' LIMIT 1");
    $s->execute([$branch]);$raw=$s->fetchColumn();$ids=json_decode(is_string($raw)?$raw:'[]',true);
    if(!is_array($ids))fr_fail('Selected fuel configuration is invalid. Check Bunk Master Setup.',409);
    $out=[];foreach($ids as $id){if(is_int($id)&&$id>0)$out[$id]=true;}
    return $out;
}
function fr_mappings(PDO $db,int $branch):array {
    $s=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='lubes_barrels_mapping_v1' LIMIT 1");
    $s->execute([$branch]);$raw=$s->fetchColumn();
    if($raw===false)return [];
    $state=json_decode((string)$raw,true);
    if(!is_array($state))fr_fail('Lubes Barrel mappings are invalid. Correct the configuration.',409);
    $items=[];
    if(($state['version']??null)===2 && is_array($state['items']??null)){
        foreach($state['items'] as $item){
            if(!is_array($item) || !filter_var($item['product_id']??null,FILTER_VALIDATE_INT))continue;
            $items[]=['name'=>trim((string)($item['name']??'Lubes Barrel')),'product_id'=>(int)$item['product_id']];
        }
    }elseif(($state['version']??null)===1 && is_array($state['map']??null)){
        foreach($state['map'] as $name=>$product){
            if(!filter_var($product,FILTER_VALIDATE_INT))continue;
            $items[]=['name'=>$name==='lubes_barrel'?'Lubes Barrel':'Lubes Barrel '.(string)$name,'product_id'=>(int)$product];
        }
    }
    return $items;
}
/** UI rows use stable numeric keys. Never embed randomly encrypted refs in a revision. */
function fr_rows(PDO $db,int $branch,int $company,bool $lock=false):array {
    $selected=fr_selected($db,$branch);
    $out=[];
    $s=$db->prepare('SELECT id,name,fuel_category FROM fuel_types WHERE company_id=? AND status=1 ORDER BY id');
    $s->execute([$company]);
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? ORDER BY effective_at DESC,id DESC LIMIT 1');
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $fuel){
        $id=(int)$fuel['id'];if(!isset($selected[$id]))continue;
        $q->execute([$branch,$id]);$last=$q->fetch(PDO::FETCH_ASSOC);
        $out[]=['key'=>'fuel:'.$id,'kind'=>'fuel','id'=>$id,'name'=>(string)$fuel['name'],
            'detail'=>(string)$fuel['fuel_category'],'rate'=>$last?(string)$last['rate']:null,
            'price_id'=>$last?(int)$last['id']:null,'updated_at'=>$last?(string)$last['effective_at']:null,
            'can_edit'=>true];
    }
    // The existing Lubes Barrels module is a branch-specific mapping to company-wide products.
    // Do not invent a second lube selling-price source.
    $map=fr_mappings($db,$branch);$seen=[];
    $products=$db->prepare('SELECT id,name,selling_price,updated_at FROM lube_products WHERE company_id=? AND id=? AND status=1 AND product_type=1'.($lock?' FOR UPDATE':''));
    $canLube=null;
    foreach($map as $item){
        $id=$item['product_id'];if(isset($seen[$id]))continue;$seen[$id]=true;
        $products->execute([$company,$id]);$product=$products->fetch(PDO::FETCH_ASSOC);
        if(!$product)continue;
        $out[]=['key'=>'lube:'.$id,'kind'=>'lube','id'=>$id,
            'name'=>count($map)===1?'Lubes Barrel':('Lubes Barrel — '.(trim($item['name'])!==''?$item['name']:(string)$id)),
            'detail'=>(count($map)===1?trim($item['name']).' · ':'').(string)$product['name'].' · shared company price',
            'rate'=>(string)$product['selling_price'],'price_id'=>null,
            'updated_at'=>(string)$product['updated_at'],'can_edit'=>null];
    }
    return $out;
}
function fr_active_guns(PDO $db,int $branch,bool $lock=false):array {
    $sql='SELECT ga.id AS assignment_id,ga.gun_id,ga.opening_meter_value,g.gun_code,g.fuel_type_id
      FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id
      JOIN employee_shifts es ON es.id=ga.employee_shift_id
      JOIN operational_days od ON od.id=es.operational_day_id
      WHERE od.branch_id=? AND g.branch_id=? AND es.status=1 AND es.ended_at IS NULL
        AND ga.status=1 AND ga.ended_at IS NULL ORDER BY ga.id'.($lock?' FOR UPDATE':'');
    $q=$db->prepare($sql);$q->execute([$branch,$branch]);$out=[];$seen=[];
    $last=$db->prepare('SELECT meter_value FROM gun_readings WHERE assignment_id=? ORDER BY read_at DESC,id DESC LIMIT 1');
    // Detect already-dispensed litres and meter resets before allowing a first-ever fuel rate.
    // A later reading could equal the opening value after a reset, so checking only
    // the latest meter value is not sufficient for a safe initial-rate setup.
    $history=$db->prepare('SELECT MAX(meter_value) AS highest_reading,
        COALESCE(SUM(CASE WHEN reading_type=4 THEN 1 ELSE 0 END),0) AS rate_events,
        COALESCE(SUM(CASE WHEN reading_type=6 THEN 1 ELSE 0 END),0) AS reset_events
        FROM gun_readings WHERE assignment_id=?');
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['gun_id'];if(isset($seen[$id]))fr_fail('A gun has multiple active assignments. Correct duty history.',409);
        $seen[$id]=true;
        $assignment=(int)$r['assignment_id'];
        $last->execute([$assignment]);$value=$last->fetchColumn();
        $history->execute([$assignment]);$events=$history->fetch(PDO::FETCH_ASSOC);
        $out[]=['id'=>$id,'assignment_id'=>$assignment,'name'=>(string)$r['gun_code'],
            'fuel_type_id'=>(int)$r['fuel_type_id'],
            'opening'=>$r['opening_meter_value']===null?null:(string)$r['opening_meter_value'],
            'minimum'=>$value===false?($r['opening_meter_value']===null?null:(string)$r['opening_meter_value']):(string)$value,
            'highest_recorded'=>$events['highest_reading']===null?null:(string)$events['highest_reading'],
            'prior_rate_events'=>(int)$events['rate_events'],
            'reset_events'=>(int)$events['reset_events']];
    }
    return $out;
}
/**
 * Initial rate may be attached to a LIVE duty only if its entire metered quantity
 * is still zero. Otherwise earlier dispensing would have no valid selling rate.
 * Call after validating the user-entered physical totaliser at the boundary.
 */
function fr_validate_initial_rate_boundary(array $gun,string $reading):void {
    $name=(string)$gun['name'];
    $opening=$gun['opening']??null;
    if($opening===null || $opening==='')
        fr_fail('Active gun '.$name.' has no duty-opening meter reading. Record and reconcile duty before setting its first rate.',409);
    $initial=(float)$opening;$current=(float)$reading;
    if($current+0.0001<$initial)
        fr_fail($name.' current meter cannot be below its duty-opening reading ('.$opening.').',422);
    if((int)($gun['prior_rate_events']??0)>0 || (int)($gun['reset_events']??0)>0)
        fr_fail($name.' has prior rate/reset meter events but no previous fuel rate. Reconcile the duty history before setting its first rate.',409);
    if(($gun['highest_recorded']??null)!==null && (float)$gun['highest_recorded']>$initial+0.0001)
        fr_fail($name.' has recorded meter progress since duty started. Close and reconcile the unpriced duty before setting its first rate.',409);
    if($current>$initial+0.0001)
        fr_fail($name.' has dispensed fuel since duty started (opening '.$opening.', now '.$reading.'). Close and reconcile the unpriced duty before setting its first rate.',409);
}
function fr_revision(array $rows,int $lastBatch):string {
    return hash('sha256',json_encode([$lastBatch,array_map(static fn($r)=>[
        $r['key'],$r['rate'],$r['price_id'],$r['updated_at']
    ],$rows)],JSON_THROW_ON_ERROR));
}
function fr_last_batch(PDO $db,int $branch):int {
    $s=$db->prepare('SELECT COALESCE(MAX(id),0) FROM fuel_rate_updates WHERE branch_id=?');
    $s->execute([$branch]);return (int)$s->fetchColumn();
}
function fr_history(PDO $db,int $branch,int $page):array {
    $per=20;$offset=($page-1)*$per;
    $q=$db->prepare('SELECT COUNT(*) FROM fuel_rate_updates WHERE branch_id=?');$q->execute([$branch]);$count=(int)$q->fetchColumn();
    $s=$db->prepare('SELECT id,changed_at,updated_by_display,rates_snapshot,changes_snapshot FROM fuel_rate_updates WHERE branch_id=? ORDER BY changed_at DESC,id DESC LIMIT '.$per.' OFFSET '.$offset);
    $s->execute([$branch]);$rows=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){
        $snapshot=json_decode((string)$r['rates_snapshot'],true);$changes=json_decode((string)$r['changes_snapshot'],true);
        $rows[]=['id'=>(int)$r['id'],'changed_at'=>(string)$r['changed_at'],
            'updated_by'=>(string)$r['updated_by_display'],
            'rates'=>is_array($snapshot)?$snapshot:[],
            'changed_keys'=>is_array($changes)?array_keys($changes):[]];
    }
    return ['rows'=>$rows,'total'=>$count,'page'=>$page,'page_size'=>$per,'pages'=>max(1,(int)ceil($count/$per))];
}
function fr_rate(mixed $raw,string $kind,string $name):string {
    if(!is_string($raw) && !is_int($raw) && !is_float($raw))fr_fail('Enter a valid new rate for '.$name.'.');
    $value=trim((string)$raw);$precision=$kind==='fuel'?3:2;
    if(!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,'.$precision.'})?$/D',$value))
        fr_fail($name.' rate must be nonnegative with up to '.$precision.' decimal places.');
    $amount=(float)$value;
    if($amount<=0 || $amount>99999999.99)fr_fail($name.' rate must be greater than zero and within the valid range.');
    return number_format($amount,$precision,'.','');
}
function fr_meter(mixed $raw,string $name):string {
    if(!is_string($raw) && !is_numeric($raw))fr_fail('Enter current meter reading for '.$name.'.');
    $val=trim((string)$raw);
    if(!preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,3})?$/D',$val))
        fr_fail('Enter a valid current totaliser reading for '.$name.' (maximum three decimals).');
    return number_format((float)$val,3,'.','');
}
function fr_audit(int $actor,int $branch,int $company,int $menu,array $changes):void {
    audit_log($actor,ACTION_UPDATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$menu,
        'new_data'=>['operation'=>'fuel_rate_update','changes'=>$changes]]);
}

try {
    $method=request_method();
    if($method==='GET'){
        $access=require_permission('fuel-rate.php',ACTION_VIEW);$user=$access['user'];$db=db();
        [$branch,$company]=fr_scope($db,$user);$items=fr_rows($db,$branch,$company);
        $lubeEdit=fr_lube_permission($user);
        foreach($items as &$item)if($item['kind']==='lube')$item['can_edit']=$lubeEdit;
        unset($item);
        $active=fr_active_guns($db,$branch);
        $page=filter_var($_GET['page']??'1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($page===false)fr_fail('Invalid history page.');
        json_success('Fuel rates loaded.',[
            'items'=>$items,'active_guns'=>$active,'revision'=>fr_revision($items,fr_last_batch($db,$branch)),
            'history'=>fr_history($db,$branch,(int)$page),'allowed_actions'=>$access['actions'],
            'lube_company_wide'=>true,
        ]);
    }
    if($method!=='POST')fr_fail('Method not allowed.',405);
    $data=request_data();if(($data['operation']??'')!=='save')fr_fail('Unknown fuel rate operation.');
    $access=require_permission('fuel-rate.php',ACTION_UPDATE);$user=$access['user'];$actor=(int)$user['id'];$db=db();
    $db->beginTransaction();
    try {
        [$branch,$company]=fr_scope($db,$user,true);
        $items=fr_rows($db,$branch,$company,true);
        if(!is_string($data['revision']??null)||!hash_equals(fr_revision($items,fr_last_batch($db,$branch)),$data['revision']))
            fr_fail('Rates changed in another session. Refresh and try again.',409);
        $submitted=$data['rates']??null;
        if(!is_array($submitted)||count($submitted)>150)fr_fail('Invalid rate entries.');
        $known=[];foreach($items as $item)$known[$item['key']]=$item;
        $changes=[];$entered=0;
        foreach($submitted as $key=>$raw){
            if(!is_string($key)||!isset($known[$key]))fr_fail('An invalid rate product was submitted.',422);
            if($raw===null || (is_string($raw) && trim($raw)===''))continue;
            $entered++;$item=$known[$key];
            if($item['kind']==='lube' && !fr_lube_permission($user))fr_fail('Updating Lubes Barrel prices also requires Lubes Inventory Update permission.',403);
            $rate=fr_rate($raw,$item['kind'],$item['name']);
            if($item['rate']!==null && abs((float)$item['rate']-(float)$rate)<0.00001)continue;
            $changes[$key]=['kind'=>$item['kind'],'id'=>$item['id'],'name'=>$item['name'],'old'=>$item['rate'],'new'=>$rate];
        }
        if($entered===0)fr_fail('Enter a new rate or use Copy Old Rate to confirm the current rate sheet.');
        $active=fr_active_guns($db,$branch,true);
        $meters=$data['meters']??[];
        if(!is_array($meters)||count($meters)>200)fr_fail('Invalid gun readings.');
        $required=[];
        foreach($active as $gun){
            if(isset($changes['fuel:'.$gun['fuel_type_id']]))
                $required[$gun['id']]=$gun;
        }
        $checked=[];
        foreach($required as $id=>$gun){
            $v=$meters[(string)$id]??null;
            if($v===null || trim((string)$v)==='')fr_fail('Enter the current totaliser reading for active gun '.$gun['name'].' before changing its rate.',422);
            $reading=fr_meter($v,$gun['name']);
            if($gun['minimum']!==null && (float)$reading+0.0001<(float)$gun['minimum'])
                fr_fail($gun['name'].' reading cannot be below the latest recorded meter value ('.$gun['minimum'].').',422);
            if($changes['fuel:'.$gun['fuel_type_id']]['old']===null)
                fr_validate_initial_rate_boundary($gun,$reading);
            $checked[$id]=$reading;
        }
        foreach($meters as $id=>$raw)if(!isset($required[(int)$id]) && $raw!=='' && $raw!==null)
            fr_fail('An unexpected gun reading was submitted. Refresh and retry.',409);
        // All rate and meter events share one effective timestamp and commit atomically.
        $stamp=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d H:i:s');
        $priceIds=[];
        $putFuel=$db->prepare('INSERT INTO fuel_prices(branch_id,fuel_type_id,rate,effective_at) VALUES(?,?,?,?)');
        $putLube=$db->prepare('UPDATE lube_products SET selling_price=?,updated_by=? WHERE id=? AND company_id=? AND status=1 AND product_type=1');
        foreach($changes as $key=>$value){
            if($value['kind']==='fuel'){
                $dupe=$db->prepare('SELECT id FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? AND effective_at=? LIMIT 1');
                $dupe->execute([$branch,$value['id'],$stamp]);
                if($dupe->fetchColumn())fr_fail('A rate was already updated in this second. Refresh and try again.',409);
                $putFuel->execute([$branch,$value['id'],$value['new'],$stamp]);
                $priceIds[$value['id']]=(int)$db->lastInsertId();
            }else{
                $putLube->execute([$value['new'],$actor,$value['id'],$company]);
                if($putLube->rowCount()<1)fr_fail('The Lubes Barrel product changed or is unavailable. Refresh.',409);
            }
        }
        $putMeter=$db->prepare('INSERT INTO gun_readings(assignment_id,reading_type,meter_value,read_at,fuel_price_id,created_by) VALUES(?,4,?,?,?,?)');
        foreach($required as $id=>$gun){
            $putMeter->execute([$gun['assignment_id'],$checked[$id],$stamp,$priceIds[$gun['fuel_type_id']],$actor]);
        }
        $fresh=fr_rows($db,$branch,$company);
        $snapshot=[];foreach($fresh as $row)$snapshot[$row['key']]=['name'=>$row['name'],'rate'=>$row['rate']];
        $displayName=trim((string)($user['name']??''));
        if($displayName==='')$displayName='User #'.$actor;
        $roleQuery=$db->prepare('SELECT role_name FROM roles WHERE id=? LIMIT 1');
        $roleQuery->execute([(int)$user['role_id']]);$roleName=trim((string)$roleQuery->fetchColumn());
        if($roleName!=='')$displayName.=' ('.$roleName.')';
        $insert=$db->prepare('INSERT INTO fuel_rate_updates(branch_id,updated_by,updated_by_display,rates_snapshot,changes_snapshot,changed_at) VALUES(?,?,?,?,?,?)');
        $insert->execute([$branch,$actor,$displayName,
            json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            json_encode($changes,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$stamp]);
        fr_audit($actor,$branch,$company,(int)$access['menu']['id'],$changes);
        $db->commit();
        json_success($changes?count($changes).' product rate(s) updated successfully.':'Current rate sheet confirmed and added to history.',['updated'=>count($changes),'gun_readings'=>count($checked)]);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
} catch(Throwable $e){
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<600)json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')json_error('A concurrent rate update was detected. Refresh and try again.',409);
    error_log('Fuel Rate Update: '.$e->getMessage());
    json_error('Unable to load or save fuel rates. Ensure the Fuel Rate migration is installed, then check the PHP error log.',500);
}
