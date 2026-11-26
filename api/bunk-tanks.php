<?php
/** Fuel Station ERP > Settings > Bunk Master Setup > Tanks.
 * Existing data sources: fuel_tanks, fuel_types, fuel_tank_calibration,
 * app_settings, and relational activity tables. No new schema is required.
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function bt_fail(string $message,int $status=422):never {throw new RuntimeException($message,$status);}
function bt_id($value,string $label='tank'):int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false)bt_fail('Invalid '.$label.' ID.');
    return (int)$id;
}
function bt_scope(PDO $db,array $user,bool $lock=false):array {
    if((int)($user['role_type']??0)===2)bt_fail('Bunk tank setup requires a branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<=0)bt_fail('No branch is assigned to this login.',403);
    $q=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
        WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)bt_fail('Assigned branch or company is inactive.',403);
    return [(int)$row['id'],(int)$row['company_id']];
}
function bt_json_setting(PDO $db,int $branch,string $key):array {
    $q=$db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $q->execute([$branch,$key]);
    $raw=$q->fetchColumn();$value=is_string($raw)?json_decode($raw,true):null;
    return is_array($value)?$value:[];
}
function bt_save_setting(PDO $db,int $branch,string $key,array $value,int $actor):void {
    $s=$db->prepare('INSERT INTO app_settings (branch_id,setting_key,setting_value,description,updated_by)
        VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
        updated_by=VALUES(updated_by),updated_at=NOW()');
    $s->execute([$branch,$key,json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
        'Tank type, DIP display and chart preset for Bunk Master Setup.',$actor]);
}
function bt_options(PDO $db,int $branch):array {
    return bt_json_setting($db,$branch,'bunk_tank_options_v1');
}
function bt_selected_fuels(PDO $db,int $branch,int $company):array {
    $raw=bt_json_setting($db,$branch,'bunk_fuel_ids_v1');
    $ids=[];foreach($raw as $id){if(is_int($id)&&$id>0)$ids[$id]=true;}
    $fuelDetails=bt_json_setting($db,$branch,'bunk_fuel_metadata_v1');
    $q=$db->prepare('SELECT id,name,status FROM fuel_types WHERE company_id=? ORDER BY name,id');
    $q->execute([$company]);$selected=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $fuel){
        $id=(int)$fuel['id'];if(!isset($ids[$id])||(int)$fuel['status']!==1)continue;
        $detail=$fuelDetails[(string)$id]??[];
        $display=is_array($detail)?trim((string)($detail['display_name']??'')):'';
        $selected[]=['id'=>$id,'name'=>(string)$fuel['name'],'display_name'=>$display!==''?$display:(string)$fuel['name']];
    }
    return $selected;
}
function bt_tanks(PDO $db,int $branch,int $company):array {
    $sql='SELECT t.id,t.tank_code AS name,t.fuel_type_id,t.capacity_litres,t.opening_litres,t.status,
            f.name AS fuel_name,f.status AS fuel_status,
            COALESCE(mp.active_guns,0) AS active_guns
        FROM fuel_tanks t JOIN fuel_types f ON f.id=t.fuel_type_id AND f.company_id=?
        LEFT JOIN (SELECT tank_id,COUNT(*) AS active_guns FROM fuel_gun_tank_mapping
                   WHERE ended_at IS NULL GROUP BY tank_id) mp ON mp.tank_id=t.id
        WHERE t.branch_id=? ORDER BY t.status DESC,f.name,t.tank_code,t.id';
    $q=$db->prepare($sql);$q->execute([$company,$branch]);
    $opts=bt_options($db,$branch);$rows=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['id'];$extra=$opts[(string)$id]??[];
        if(!is_array($extra))$extra=[];
        $type=strtoupper((string)($extra['tank_type']??'UNDERGROUND'));
        if(!in_array($type,['UNDERGROUND','BOWSER','UNDECANTED'],true))$type='UNDERGROUND';
        $preset=strtoupper(trim((string)($extra['dip_chart_preset']??'')));
        if(!in_array($preset,['','20KL','15KL','10K'],true))$preset='';
        $rows[]=[
            'id'=>$id,'name'=>(string)$r['name'],'fuel_type_id'=>(int)$r['fuel_type_id'],
            'fuel_name'=>(string)$r['fuel_name'],'fuel_status'=>(int)$r['fuel_status'],
            'capacity_litres'=>(float)$r['capacity_litres'],'opening_litres'=>(float)$r['opening_litres'],
            'status'=>(int)$r['status'],'tank_type'=>$type,
            'show_dip'=>!empty($extra['show_dip']),'dip_chart_preset'=>$preset,
            'active_guns'=>(int)$r['active_guns']
        ];
    }
    return $rows;
}
function bt_stats(array $tanks,array $fuels):array {
    $active=0;$capacity=0.0;$unconfigured=0;
    foreach($tanks as $t){if(!$t['status'])continue;$active++;
        $capacity+=$t['capacity_litres'];if($t['capacity_litres']<=0)$unconfigured++;
    }
    return ['total'=>count($tanks),'active'=>$active,'inactive'=>count($tanks)-$active,
        'fuel_types'=>count($fuels),'capacity_litres'=>round($capacity,3),'need_configuration'=>$unconfigured];
}
function bt_decimal($input,string $label,int $scale,float $maximum,bool $allowZero=false):string {
    if(!is_string($input)&&!is_numeric($input))bt_fail('Enter '.$label.' as a valid number.');
    $s=trim((string)$input);
    if(!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,'.$scale.'})?$/D',$s))
        bt_fail($label.' must be a number with up to '.$scale.' decimal places.');
    $val=(float)$s;
    if($val>$maximum || (!$allowZero&&$val<=0))bt_fail($label.' is outside the allowed range.');
    return number_format($val,$scale,'.','');
}
function bt_tank_name($value):string {
    if(!is_string($value))bt_fail('Enter a valid tank name.');
    $s=trim(preg_replace('/\s+/u',' ',$value)??'');
    if($s===''||mb_strlen($s,'UTF-8')>40||preg_match('/[\x00-\x1F\x7F]/u',$s))
        bt_fail('Tank name is required and must be at most 40 characters.');
    return $s;
}
function bt_use_count(PDO $db,int $tankId,string $table):int {
    // Only hardcoded tables and column names are passed by the application.
    $columns=['fuel_stock_movements'=>'tank_id','purchase_items'=>'tank_id','tank_dip_readings'=>'tank_id',
              'fuel_gun_tank_mapping'=>'tank_id'];
    if(!isset($columns[$table]))throw new LogicException('Unexpected usage table.');
    $q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE '.$columns[$table].'=?');
    $q->execute([$tankId]);return (int)$q->fetchColumn();
}
function bt_assert_no_activity(PDO $db,int $tankId,string $label):void {
    foreach(['fuel_stock_movements','purchase_items','tank_dip_readings'] as $table){
        if(bt_use_count($db,$tankId,$table)>0)bt_fail($label.' cannot be changed after stock receipts, movements or DIP readings exist.',409);
    }
    // Gun readings can be linked to a tank through time-effective mapping.
    $s=$db->prepare('SELECT COUNT(*) FROM gun_readings gr
       JOIN gun_assignments ga ON ga.id=gr.assignment_id
       JOIN fuel_gun_tank_mapping mp ON mp.gun_id=ga.gun_id
       WHERE mp.tank_id=?');
    $s->execute([$tankId]);if((int)$s->fetchColumn()>0)
        bt_fail($label.' cannot be changed after linked gun readings exist.',409);
}
function bt_active_mapping(PDO $db,int $tankId):bool {
    $q=$db->prepare('SELECT COUNT(*) FROM fuel_gun_tank_mapping WHERE tank_id=? AND ended_at IS NULL');
    $q->execute([$tankId]);return (int)$q->fetchColumn()>0;
}
function bt_single_tank(PDO $db,int $branch,int $company,int $id,bool $lock=false):array {
    $s=$db->prepare('SELECT t.id,t.fuel_type_id,t.tank_code,t.capacity_litres,t.opening_litres,t.status
         FROM fuel_tanks t JOIN fuel_types f ON f.id=t.fuel_type_id AND f.company_id=?
         WHERE t.branch_id=? AND t.id=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$company,$branch,$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if(!$r)bt_fail('Tank was not found in this branch.',404);
    return $r;
}
function bt_audit(array $access,int $branch,int $company,int $action,array $old,array $new,?int $tankId=null):void {
    audit_log((int)$access['user']['id'],$action,[
        'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
        'record_id'=>$tankId,'old_data'=>$old,'new_data'=>$new
    ]);
}
function bt_permissions(array $access):array {return array_map('intval',$access['actions']);}

$method=request_method();
if($method==='GET'){
    $access=require_permission('bunk-tanks.php',ACTION_VIEW);
    $db=db();[$branch,$company]=bt_scope($db,$access['user']);
    $view=(string)($_GET['view']??'list');
    if($view!=='list')json_error('Unknown tank view.',422);
    $fuel=bt_selected_fuels($db,$branch,$company);$tanks=bt_tanks($db,$branch,$company);
    json_success('Bunk tanks loaded.',[
        'selected_fuels'=>$fuel,'tanks'=>$tanks,'summary'=>bt_stats($tanks,$fuel),
        'allowed_actions'=>bt_permissions($access)
    ]);
}
if($method!=='POST')json_error('Method not allowed.',405);
$data=request_data();$op=(string)($data['operation']??'');
$action=match($op){
    'bulk_create'=>ACTION_CREATE,
    'bulk_update','restore'=>ACTION_UPDATE,
    'deactivate','bulk_delete'=>ACTION_DELETE,
    default=>0
};
if($action===0)json_error('Unknown tank operation.',422);
$access=require_permission('bunk-tanks.php',$action);
$db=db();$actor=(int)$access['user']['id'];
$db->beginTransaction();
try{
    [$branch,$company]=bt_scope($db,$access['user'],true);
    $selected=bt_selected_fuels($db,$branch,$company);
    $fuelById=[];foreach($selected as $fuel)$fuelById[$fuel['id']]=$fuel;
    $old=[];$new=[];$record=null;
    if($op==='bulk_create'){
        $counts=$data['counts']??null;
        if(!is_array($counts)||!$counts||count($counts)>100)bt_fail('Enter tank counts for the selected fuels.');
        $wanted=[];$total=0;
        foreach($counts as $entry){
            if(!is_array($entry))bt_fail('Invalid tank count row.');
            $fuelId=bt_id($entry['fuel_type_id']??null,'fuel type');
            $n=filter_var($entry['count']??null,FILTER_VALIDATE_INT);
            if($n===false||$n<0||$n>25)bt_fail('Enter 0 to 25 tanks per fuel.');
            if(!isset($fuelById[$fuelId]))bt_fail('Select this fuel in Fuel Types before creating tanks.',409);
            if(isset($wanted[$fuelId]))bt_fail('Fuel listed more than once.');
            $wanted[$fuelId]=(int)$n;$total+=(int)$n;
        }
        if($total<1||$total>100)bt_fail('Create between 1 and 100 tanks in one submission.');
        $q=$db->prepare('SELECT tank_code FROM fuel_tanks WHERE branch_id=? FOR UPDATE');
        $q->execute([$branch]);$existing=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $name)$existing[mb_strtolower((string)$name,'UTF-8')]=true;
        $insert=$db->prepare('INSERT INTO fuel_tanks
            (branch_id,fuel_type_id,tank_code,capacity_litres,opening_litres,status)
            VALUES (?,?,?,0.000,0.000,1)');
        $created=[];
        foreach($wanted as $fuelId=>$count){
            if(!$count)continue;
            $base=trim(mb_substr($fuelById[$fuelId]['display_name'],0,26,'UTF-8'));
            if($base==='')$base='Fuel '.$fuelId;
            for($num=1;$num<=10000&&$count>0;$num++){
                $name=mb_substr($base,0,max(1,40-mb_strlen(' Tank - '.$num,'UTF-8')),'UTF-8').' Tank - '.$num;
                if(isset($existing[mb_strtolower($name,'UTF-8')]))continue;
                $existing[mb_strtolower($name,'UTF-8')]=true;
                $insert->execute([$branch,$fuelId,$name]);
                $created[]=['id'=>(int)$db->lastInsertId(),'name'=>$name,'fuel_type_id'=>$fuelId];
                --$count;
            }
            if($count>0)bt_fail('Unable to generate unique tank names.',409);
        }
        $new=['operation'=>$op,'created'=>$created];
        $message=count($created).' tank(s) created. Set their capacities in Edit Tanks before use.';
        $response=['created_ids'=>array_column($created,'id')];
    }elseif($op==='bulk_update'){
        $rows=$data['tanks']??null;
        if(!is_array($rows)||!$rows||count($rows)>100)bt_fail('Submit 1–100 tank rows.');
        $ids=[];$submitted=[];$names=[];
        foreach($rows as $row){
            if(!is_array($row))bt_fail('Invalid tank entry.');
            $id=bt_id($row['id']??null);if(isset($ids[$id]))bt_fail('Duplicate tank in edit request.');
            $ids[$id]=true;
            $name=bt_tank_name($row['name']??null);
            $key=mb_strtolower($name,'UTF-8');if(isset($names[$key]))bt_fail('Tank names must be unique within a branch.');
            $names[$key]=true;
            $fuelId=bt_id($row['fuel_type_id']??null,'fuel type');
            if(!isset($fuelById[$fuelId]))bt_fail('Choose an active, selected fuel type.',409);
            $capacity=bt_decimal($row['capacity_litres']??null,'Tank capacity',3,99999999.999);
            $opening=bt_decimal($row['opening_litres']??'0','Opening litres',3,99999999.999,true);
            if((float)$opening>(float)$capacity)bt_fail($name.': opening stock cannot exceed capacity.');
            $type=strtoupper(trim((string)($row['tank_type']??'')));
            if(!in_array($type,['UNDERGROUND','BOWSER','UNDECANTED'],true))bt_fail('Choose a valid tank type.');
            if(!in_array($row['show_dip']??null,[true,false,0,1,'0','1'],true))bt_fail('Choose Show DIP: Yes or No.');
            // The preset is a descriptive chart label, NOT a generated DIP-to-litres curve.
            // Actual readings still use the measured points in fuel_tank_calibration.
            $preset=strtoupper(trim((string)($row['dip_chart_preset']??'')));
            if(!in_array($preset,['','20KL','15KL','10K'],true))
                bt_fail('Choose a valid DIP chart preset (Select, 20KL, 15KL, or 10K).');
            $submitted[$id]=['id'=>$id,'name'=>$name,'fuel_type_id'=>$fuelId,
                'capacity_litres'=>$capacity,'opening_litres'=>$opening,'tank_type'=>$type,
                'show_dip'=>(bool)$row['show_dip'],'dip_chart_preset'=>$preset];
        }
        $placeholder=implode(',',array_fill(0,count($ids),'?'));
        $q=$db->prepare('SELECT id,tank_code,fuel_type_id,capacity_litres,opening_litres,status
                          FROM fuel_tanks WHERE branch_id=? AND id IN ('.$placeholder.') FOR UPDATE');
        $q->execute(array_merge([$branch],array_keys($ids)));$oldRows=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$oldRows[(int)$r['id']]=$r;
        if(count($oldRows)!==count($submitted))bt_fail('Some tanks no longer belong to your branch.',409);
        $q=$db->prepare('SELECT id,tank_code FROM fuel_tanks WHERE branch_id=? AND id NOT IN ('.$placeholder.')');
        $q->execute(array_merge([$branch],array_keys($ids)));
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $other){
            if(isset($names[mb_strtolower((string)$other['tank_code'],'UTF-8')]))
                bt_fail('A tank with this name already exists in your branch.',409);
        }
        $options=bt_options($db,$branch);$update=$db->prepare('UPDATE fuel_tanks SET
             tank_code=?,fuel_type_id=?,capacity_litres=?,opening_litres=? WHERE id=? AND branch_id=?');
        $cmax=$db->prepare('SELECT COALESCE(MAX(litres),0) FROM fuel_tank_calibration WHERE tank_id=?');
        foreach($submitted as $id=>$r){
            $before=$oldRows[$id];
            if((int)$before['status']!==1)bt_fail('Restore inactive tanks before editing.',409);
            if((int)$before['fuel_type_id']!==$r['fuel_type_id']){
                if(bt_use_count($db,$id,'fuel_gun_tank_mapping')>0)bt_fail($r['name'].': unlink gun mappings before changing fuel type.',409);
                bt_assert_no_activity($db,$id,'Fuel type');
            }
            if(abs((float)$before['opening_litres']-(float)$r['opening_litres'])>.0005)
                bt_assert_no_activity($db,$id,'Opening stock');
            $cmax->execute([$id]);
            if((float)$cmax->fetchColumn()>(float)$r['capacity_litres']+.0005)
                bt_fail($r['name'].': calibration exceeds the proposed capacity.',409);
            $update->execute([$r['name'],$r['fuel_type_id'],$r['capacity_litres'],$r['opening_litres'],$id,$branch]);
            // Retain the settings entry if a chart preset is selected, even with default tank options.
            if($r['tank_type']==='UNDERGROUND'&&!$r['show_dip']&&$r['dip_chart_preset']==='')
                unset($options[(string)$id]);
            else $options[(string)$id]=[
                'tank_type'=>$r['tank_type'],
                'show_dip'=>$r['show_dip'],
                'dip_chart_preset'=>$r['dip_chart_preset']
            ];
        }
        bt_save_setting($db,$branch,'bunk_tank_options_v1',$options,$actor);
        $old=['tanks'=>array_values($oldRows)];$new=['operation'=>$op,'tanks'=>array_values($submitted)];
        $message=count($submitted).' tank(s) updated.';$response=[];
    }else{
        $ids=[];
        if($op==='bulk_delete'){
            $submitted=$data['ids']??null;
            if(!is_array($submitted)||!$submitted||count($submitted)>100)bt_fail('Select 1–100 tanks to deactivate.');
            foreach($submitted as $value)$ids[bt_id($value)]=true;
        }else{$ids[bt_id($data['id']??null)]=true;}
        $restore=($op==='restore');
        foreach(array_keys($ids) as $id){
            $tank=bt_single_tank($db,$branch,$company,$id,true);
            if($restore){
                if(!isset($fuelById[(int)$tank['fuel_type_id']]))
                    bt_fail('Restore the tank fuel selection first before reactivating it.',409);
            }elseif(bt_active_mapping($db,$id)){
                bt_fail('Tank '.$tank['tank_code'].' is currently linked to a gun. End the gun mapping first.',409);
            }
            $old[]=['id'=>$id,'status'=>(int)$tank['status']];
            $s=$db->prepare('UPDATE fuel_tanks SET status=? WHERE id=? AND branch_id=?');
            $s->execute([$restore?1:0,$id,$branch]);
            $new[]=['id'=>$id,'status'=>$restore?1:0];
        }
        $message=$restore?'Tank restored.':count($ids).' tank(s) moved to the inactive list.';
        $record=count($ids)===1?(int)array_key_first($ids):null;$response=[];
    }
    $db->commit();
    bt_audit($access,$branch,$company,$action,$old,$new,$record);
    json_success($message,$response);
}catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)
        json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')
        json_error('A duplicate tank name or linked database record prevents this operation.',409);
    error_log('Bunk Tanks API: '.$e->getMessage());
    json_error('Unable to save tanks. Check the PHP error log.',500);
}
