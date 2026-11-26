<?php
/** Fuel Station ERP | Settings > Bunk Master Setup > Fuel Types.
 * Uses the company-wide fuel_types catalog and branch-specific selections.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

/** Built-in suggestions; they are NOT saved in the company master until selected. */
function bft_presets(): array
{
    return [
        ['name' => 'HSD', 'category' => 'DIESEL'],
        ['name' => 'MS', 'category' => 'PETROL'],
        ['name' => 'LUBES', 'category' => 'LUBE'],
        ['name' => 'Lubes Barrel', 'category' => 'LUBE'],
        ['name' => 'TurboJet', 'category' => 'OTHER'],
        ['name' => 'Power', 'category' => 'PETROL'],
        ['name' => 'Speed', 'category' => 'PETROL'],
        ['name' => 'X-MILE', 'category' => 'OTHER'],
        ['name' => 'XP', 'category' => 'PETROL'],
        ['name' => 'CNG', 'category' => 'GAS'],
        ['name' => 'LPG', 'category' => 'GAS'],
        ['name' => 'C', 'category' => 'OTHER'],
    ];
}
function bft_name($value): string
{
    if (!is_string($value)) json_error('Enter a valid fuel name.', 422);
    $name = preg_replace('/\s+/u', ' ', trim($value));
    if (!is_string($name) || $name === '' || mb_strlen($name, 'UTF-8') > 80 ||
        !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .()+&\/-]{0,79}$/uD', $name)) {
        json_error('Fuel name must be 1–80 characters (letters, numbers, spaces or . ( ) + & / -).', 422);
    }
    return $name;
}
function bft_key(string $name): string { return mb_strtolower($name, 'UTF-8'); }
function bft_scope(array $user, PDO $db, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) json_error('Fuel selections require a business branch login.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) json_error('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id, b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) json_error('Your branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
/** Branch selections are a compact JSON setting: no extra junction table. */
function bft_selected_ids(PDO $db,int $branch):array {
    $s=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_fuel_ids_v1' LIMIT 1");
    $s->execute([$branch]);$raw=$s->fetchColumn();
    $decoded=is_string($raw)?json_decode($raw,true):[];
    if(!is_array($decoded))return [];
    $ids=[];
    foreach($decoded as $value){
        if(is_int($value)&&$value>0)$ids[$value]=$value;
    }
    return array_values($ids);
}
function bft_save_ids(PDO $db,int $branch,array $selectedIds,int $actor):void {
    $ids=[];
    foreach($selectedIds as $id){$id=(int)$id;if($id>0)$ids[$id]=$id;}
    ksort($ids,SORT_NUMERIC);
    $s=$db->prepare("INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
        VALUES(?,'bunk_fuel_ids_v1',?,'Selected fuel type IDs sold by this branch.',?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by),updated_at=NOW()");
    $s->execute([$branch,json_encode(array_values($ids),JSON_THROW_ON_ERROR),$actor]);
}
/** Optional per-branch presentation metadata; no additional SQL columns or tables. */
function bft_metadata(PDO $db,int $branch):array {
    $s=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_fuel_metadata_v1' LIMIT 1");
    $s->execute([$branch]);
    $decoded=json_decode((string)($s->fetchColumn() ?: '{}'),true);
    return is_array($decoded) ? $decoded : [];
}
function bft_save_metadata(PDO $db,int $branch,array $metadata,int $actor):void {
    $s=$db->prepare("INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
        VALUES(?,'bunk_fuel_metadata_v1',?,'Display names and product codes for branch fuel selections.',?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by),updated_at=NOW()");
    $s->execute([$branch,json_encode($metadata,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),$actor]);
}
function bft_detail_field($input,string $label,int $maximum):string {
    if(!is_string($input))json_error($label.' must be text.',422);
    $value=trim(preg_replace('/\s+/u',' ',$input) ?? '');
    if(mb_strlen($value,'UTF-8')>$maximum || preg_match('/[\x00-\x1F\x7F]/u',$value))
        json_error($label.' must be at most '.$maximum.' characters and contain no control characters.',422);
    return $value;
}
function bft_catalog(PDO $db, int $branch, int $company): array
{
    $selected=array_fill_keys(bft_selected_ids($db,$branch),true);
    $metadata=bft_metadata($db,$branch);
    $stmt=$db->prepare('SELECT id,name,status,fuel_category FROM fuel_types WHERE company_id=? ORDER BY name,id');
    $stmt->execute([$company]);
    $known=[];
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){
        $details=$metadata[(string)(int)$row['id']]??[];
        if(!is_array($details))$details=[];
        $known[bft_key((string)$row['name'])]=[
            'id'=>(int)$row['id'],
            'name'=>(string)$row['name'],
            'display_name'=>(string)($details['display_name']??''),
            'product_code'=>(string)($details['product_code']??''),
            'category'=>(string)($row['fuel_category'] ?: 'OTHER'),
            'status'=>(int)$row['status'],
            'selected'=>isset($selected[(int)$row['id']]),
            'custom'=>true,
        ];
    }
    $catalog=[];
    foreach(bft_presets() as $preset){
        $key=bft_key($preset['name']);
        if(isset($known[$key])){$catalog[]=$known[$key];unset($known[$key]);}
        else {$catalog[]=['id'=>null,'name'=>$preset['name'],'display_name'=>'','product_code'=>'','category'=>$preset['category'],
            'status'=>1,'selected'=>false,'custom'=>false];}
    }
    foreach($known as $row)$catalog[]=$row;
    return $catalog;
}
function bft_block_if_linked(PDO $db,int $branch,int $fuelId,string $name):void
{
    foreach (['fuel_tanks'=>'tank','fuel_guns'=>'gun'] as $table=>$label) {
        $s = $db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE branch_id=? AND fuel_type_id=?');
        $s->execute([$branch,$fuelId]);
        if ((int)$s->fetchColumn() > 0) {
            json_error('Cannot remove '.$name.' because this branch already has a linked '.$label.'. Deactivate or reconfigure the linked equipment first.',409);
        }
    }
}
function bft_changed(PDO $db,int $branch,int $company,array $selectedIds,int $actor):void
{
    $oldIds=bft_selected_ids($db,$branch);
    $wanted=array_fill_keys(array_map('intval',$selectedIds),true);
    $lookup=$db->prepare('SELECT id,name FROM fuel_types WHERE id=? AND company_id=? LIMIT 1');
    foreach($oldIds as $id){
        if(isset($wanted[$id]))continue;
        $lookup->execute([$id,$company]);
        $r=$lookup->fetch(PDO::FETCH_ASSOC);
        if($r)bft_block_if_linked($db,$branch,$id,(string)$r['name']);
    }
    bft_save_ids($db,$branch,$selectedIds,$actor);
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('bunk-fuel-types.php', ACTION_VIEW);
    $db = db(); [$branch,$company] = bft_scope($access['user'],$db);
    $catalog = bft_catalog($db,$branch,$company);
    json_success('Fuel selections loaded.', [
        'catalog' => $catalog,
        'selected' => array_values(array_filter($catalog,static fn(array $r):bool => $r['selected'])),
        'allowed_actions' => $access['actions'],
    ]);
}
if ($method !== 'POST') json_error('Method not allowed.', 405);
$data = request_data();
$op = (string)($data['operation'] ?? '');
if (!in_array($op,['save_selection','add_fuel','remove','save_details'],true)) json_error('Unknown fuel operation.',422);
$requiredAction = $op === 'add_fuel' ? ACTION_CREATE : ACTION_UPDATE;
$access = require_permission('bunk-fuel-types.php',$requiredAction);
$db = db(); $actor = (int)$access['user']['id'];
$db->beginTransaction();
try {
    [$branch,$company] = bft_scope($access['user'],$db,true);
    $catalog = bft_catalog($db,$branch,$company);
    $byName = [];
    foreach ($catalog as $r) $byName[bft_key($r['name'])] = $r;
    $oldNames = array_values(array_map(static fn(array $r):string=>$r['name'],array_filter($catalog,static fn(array $r):bool=>$r['selected'])));

    $auditExtra=[];
    if ($op === 'save_details') {
        $details=$data['details']??null;
        if(!is_array($details) || count($details)>100)json_error('Submit at most 100 fuel details.',422);
        // Validate against the current company master, not only IDs stored in JSON.
        $allowedIds=[];
        foreach($catalog as $fuel){
            if($fuel['selected'] && isset($fuel['id']) && (int)$fuel['id']>0)
                $allowedIds[(int)$fuel['id']]=true;
        }
        $updated=[]; $codes=[];
        foreach($details as $entry){
            if(!is_array($entry))json_error('Invalid fuel detail entry.',422);
            $id=filter_var($entry['id']??null,FILTER_VALIDATE_INT);
            if(!$id || !isset($allowedIds[$id]) || isset($updated[$id]))
                json_error('Invalid, unselected or duplicated fuel.',422);
            $display=bft_detail_field($entry['display_name']??'','Display Name',80);
            $code=bft_detail_field($entry['product_code']??'','Product Code',40);
            if($code!=='' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/D',$code))
                json_error('Product Code supports letters, numbers, dot, dash, underscore and slash.',422);
            $codeKey=strtoupper($code);
            if($code!=='' && isset($codes[$codeKey]))json_error('Product codes must be unique for selected fuels.',422);
            if($code!=='')$codes[$codeKey]=true;
            $updated[$id]=['display_name'=>$display,'product_code'=>$code];
        }
        if(count($updated)!==count($allowedIds))json_error('Save details for every selected fuel.',422);
        $oldMeta=bft_metadata($db,$branch);
        $newMeta=$oldMeta;
        foreach($updated as $id=>$entry){
            if($entry['display_name']==='' && $entry['product_code']==='')unset($newMeta[(string)$id]);
            else $newMeta[(string)$id]=$entry;
        }
        bft_save_metadata($db,$branch,$newMeta,$actor);
        $auditExtra=['old_fuel_details'=>$oldMeta,'new_fuel_details'=>$newMeta];
        $message='Fuel display names and product codes saved.';
        $newNames=$oldNames;
    } elseif ($op === 'save_selection') {
        $names = $data['names'] ?? null;
        if (!is_array($names) || count($names)>100) json_error('Select up to 100 fuel types.',422);
        $requested = [];
        foreach ($names as $rawName) {
            $name=bft_name($rawName);$key=bft_key($name);
            if (isset($requested[$key])) json_error('The same fuel was submitted more than once.',422);
            if (!isset($byName[$key])) json_error('Unknown fuel. Use Add New Fuel to create custom types.',422);
            if (!$byName[$key]['status']) json_error($name.' is inactive in the fuel master.',409);
            $requested[$key]=$byName[$key];
        }
        $lookup = $db->prepare('SELECT id,name,status FROM fuel_types WHERE company_id=? AND name=? LIMIT 1');
        $insert = $db->prepare('INSERT INTO fuel_types (company_id,name,status,fuel_category) VALUES (?,?,1,?)');
        $ids=[];
        foreach ($requested as $r) {
            $lookup->execute([$company,$r['name']]); $existing=$lookup->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                if (!in_array(ACTION_CREATE,$access['actions'],true)) {
                    json_error('Create permission is required before adding '.$r['name'].' to the company fuel catalog.',403);
                }
                $insert->execute([$company,$r['name'],$r['category']]);
                $ids[]=(int)$db->lastInsertId();
            } else {
                if (!(int)$existing['status']) json_error($r['name'].' is inactive.',409);
                $ids[]=(int)$existing['id'];
            }
        }
        bft_changed($db,$branch,$company,$ids,$actor);
        $message='Selected fuels updated successfully.';
        $newNames=array_values(array_map(static fn(array $r):string=>$r['name'],$requested));
    } elseif ($op === 'add_fuel') {
        $name=bft_name($data['name']??null);$key=bft_key($name);
        $category=strtoupper(trim((string)($data['category']??'OTHER')));
        if (!in_array($category,['PETROL','DIESEL','GAS','LUBE','OTHER'],true))json_error('Select a valid fuel category.',422);
        if (isset($byName[$key])) json_error('Fuel already exists. Select it from the fuel list.',409);
        $insert=$db->prepare('INSERT INTO fuel_types (company_id,name,fuel_category,status) VALUES (?,?,?,1)');
        $insert->execute([$company,$name,$category]);
        $newId=(int)$db->lastInsertId();
        bft_save_ids($db,$branch,array_merge(bft_selected_ids($db,$branch),[$newId]),$actor);
        $newNames=array_merge($oldNames,[$name]);$message='New fuel created and selected.';
    } else {
        $name=bft_name($data['name']??null);$key=bft_key($name);
        if (!isset($byName[$key]) || !$byName[$key]['selected'])json_error('This fuel is not selected for your branch.',404);
        $lookup=$db->prepare('SELECT id FROM fuel_types WHERE company_id=? AND name=? LIMIT 1');
        $lookup->execute([$company,$byName[$key]['name']]); $fuelId=(int)$lookup->fetchColumn();
        if ($fuelId<1)json_error('Selected fuel record was not found.',404);
        bft_block_if_linked($db,$branch,$fuelId,$byName[$key]['name']);
        bft_save_ids($db,$branch,array_values(array_filter(bft_selected_ids($db,$branch),static fn(int $id):bool=>$id!==$fuelId)),$actor);
        $newNames=array_values(array_filter($oldNames,static fn(string $old):bool=>bft_key($old)!==$key));
        $message='Fuel removed from this branch selection.';
    }
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction())$db->rollBack();
    if ($e instanceof PDOException && (string)$e->getCode()==='23000')json_error('Fuel name already exists for this business.',409);
    throw $e;
}
audit_log($actor,$requiredAction,[
    'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
    'old_data'=>['selected_fuels'=>$oldNames],
    'new_data'=>array_merge(['operation'=>$op,'selected_fuels'=>$newNames],$auditExtra),
]);
json_success($message,['selected_names'=>$newNames]);
