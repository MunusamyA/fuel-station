<?php
/** Fuel Station ERP > Settings > Bunk Master Setup > Guns.
 * Uses existing fuel_guns, fuel_types, app_settings, gun_assignments and
 * fuel_gun_tank_mapping. No new tables or columns are required.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function bg_fail(string $message, int $status = 422): never { throw new RuntimeException($message, $status); }
function bg_id(mixed $value, string $label = 'gun'): int {
    $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) bg_fail('Invalid '.$label.' ID.');
    return (int) $value;
}
function bg_scope(PDO $db, array $user, bool $lock = false): array {
    if ((int) ($user['role_type'] ?? 0) === 2) bg_fail('Gun setup requires a branch login.', 403);
    $branch = (int) ($user['branch_id'] ?? 0);
    if ($branch <= 0) bg_fail('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock ? ' FOR UPDATE' : '');
    $s = $db->prepare($sql);
    $s->execute([$branch]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) bg_fail('This branch or company is inactive.', 403);
    return [(int) $row['id'], (int) $row['company_id']];
}
function bg_setting(PDO $db, int $branch, string $key): array {
    $s = $db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $s->execute([$branch, $key]);
    $raw = $s->fetchColumn();
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($json) ? $json : [];
}
function bg_save_setting(PDO $db, int $branch, string $key, array $value, int $actor): void {
    $s = $db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
        VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE
          setting_value=VALUES(setting_value),updated_by=VALUES(updated_by),updated_at=NOW()');
    $s->execute([$branch, $key, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        'With Meter flag for branch dispensing guns.', $actor]);
}
function bg_selected_fuels(PDO $db, int $branch, int $company): array {
    $ids = [];
    foreach (bg_setting($db, $branch, 'bunk_fuel_ids_v1') as $value) {
        if (is_int($value) && $value > 0) $ids[$value] = true;
    }
    $metadata = bg_setting($db, $branch, 'bunk_fuel_metadata_v1');
    $s = $db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND status=1 ORDER BY name,id');
    $s->execute([$company]);
    $selected = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $fuel) {
        $id = (int) $fuel['id'];
        if (!isset($ids[$id])) continue;
        $extra = $metadata[(string) $id] ?? [];
        $display = is_array($extra) ? trim((string) ($extra['display_name'] ?? '')) : '';
        $selected[] = [
            'id' => $id, 'name' => (string) $fuel['name'],
            'display_name' => $display !== '' ? $display : (string) $fuel['name']
        ];
    }
    return $selected;
}
function bg_guns(PDO $db, int $branch, int $company): array {
    $sql = 'SELECT g.id,g.gun_code,g.fuel_type_id,g.status,f.name AS fuel_name,f.status AS fuel_status,
            (SELECT COUNT(*) FROM fuel_gun_tank_mapping x WHERE x.gun_id=g.id AND x.ended_at IS NULL) AS active_tank_links,
            (SELECT COUNT(*) FROM gun_assignments x WHERE x.gun_id=g.id AND x.status=1 AND x.ended_at IS NULL) AS active_assignments
            FROM fuel_guns g JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=?
            WHERE g.branch_id=? ORDER BY g.status DESC,f.name,g.id';
    $s = $db->prepare($sql); $s->execute([$company, $branch]);
    $meterSettings = bg_setting($db, $branch, 'bunk_gun_meter_v1');
    $result = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int) $row['id'];
        $result[] = [
            'id' => $id, 'name' => (string) $row['gun_code'],
            'fuel_type_id' => (int) $row['fuel_type_id'], 'fuel_name' => (string) $row['fuel_name'],
            'fuel_status' => (int) $row['fuel_status'], 'status' => (int) $row['status'],
            'with_meter' => ($meterSettings[(string) $id] ?? true) === true,
            'active_tank_links' => (int) $row['active_tank_links'],
            'active_assignments' => (int) $row['active_assignments']
        ];
    }
    return $result;
}
function bg_summary(array $guns, array $selected): array {
    $active=0; $meter=0; $groups=[];
    foreach ($selected as $fuel) $groups[$fuel['id']] = ['fuel_type_id'=>$fuel['id'],
        'fuel_name'=>$fuel['display_name'], 'count'=>0];
    foreach ($guns as $gun) {
        if ($gun['status'] !== 1) continue;
        $active++;
        if ($gun['with_meter']) $meter++;
        $id = $gun['fuel_type_id'];
        if (isset($groups[$id])) $groups[$id]['count']++;
    }
    return [
        'active'=>$active,'inactive'=>count($guns)-$active,
        'fuel_types'=>count($selected),'with_meter'=>$meter,'by_fuel'=>array_values($groups)
    ];
}
function bg_gun_name(mixed $input): string {
    if (!is_string($input)) bg_fail('Gun name is required.');
    $value = trim(preg_replace('/\s+/u',' ', $input) ?? '');
    if ($value === '' || mb_strlen($value, 'UTF-8') > 40 || preg_match('/[\x00-\x1F\x7F]/u',$value))
        bg_fail('Gun name must be 1 to 40 characters.');
    return $value;
}
function bg_gun(PDO $db, int $branch, int $company, int $gunId, bool $lock = false): array {
    $s = $db->prepare('SELECT g.id,g.gun_code,g.fuel_type_id,g.status
        FROM fuel_guns g JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=?
        WHERE g.branch_id=? AND g.id=? LIMIT 1'.($lock ? ' FOR UPDATE' : ''));
    $s->execute([$company,$branch,$gunId]);
    $gun=$s->fetch(PDO::FETCH_ASSOC);
    if (!$gun) bg_fail('Gun does not belong to your branch.',404);
    return $gun;
}
function bg_count_usage(PDO $db, int $gunId, string $kind): int {
    $tables=['mapping'=>'fuel_gun_tank_mapping','assignment'=>'gun_assignments'];
    if (!isset($tables[$kind])) throw new LogicException('Unsupported history table.');
    $s=$db->prepare('SELECT COUNT(*) FROM '.$tables[$kind].' WHERE gun_id=?');
    $s->execute([$gunId]);return (int)$s->fetchColumn();
}
function bg_active_links(PDO $db,int $gunId): bool {
    $s=$db->prepare('SELECT
      (SELECT COUNT(*) FROM fuel_gun_tank_mapping WHERE gun_id=? AND ended_at IS NULL) +
      (SELECT COUNT(*) FROM gun_assignments WHERE gun_id=? AND status=1 AND ended_at IS NULL)');
    $s->execute([$gunId,$gunId]);return (int)$s->fetchColumn()>0;
}
function bg_has_readings(PDO $db,int $gunId):bool {
    $s=$db->prepare('SELECT COUNT(*) FROM gun_readings r
       JOIN gun_assignments a ON a.id=r.assignment_id WHERE a.gun_id=?');
    $s->execute([$gunId]);return (int)$s->fetchColumn()>0;
}
function bg_audit(array $access,int $branch,int $company,int $action,array $old,array $new,?int $id=null):void {
    audit_log((int)$access['user']['id'],$action,[
        'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
        'record_id'=>$id,'old_data'=>$old,'new_data'=>$new
    ]);
}

$method=request_method();
if ($method==='GET') {
    $access=require_permission('bunk-guns.php',ACTION_VIEW);
    $db=db();[$branch,$company]=bg_scope($db,$access['user']);
    if ((string)($_GET['view']??'list')!=='list') json_error('Unknown Guns view.',422);
    $fuels=bg_selected_fuels($db,$branch,$company);
    $guns=bg_guns($db,$branch,$company);
    json_success('Bunk guns loaded.',[
        'selected_fuels'=>$fuels,'guns'=>$guns,'summary'=>bg_summary($guns,$fuels),
        'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if ($method!=='POST') json_error('Method not allowed.',405);
$data=request_data();
$operation=(string)($data['operation']??'');
$action=match($operation){
    'bulk_create'=>ACTION_CREATE,
    'bulk_update','restore'=>ACTION_UPDATE,
    'deactivate'=>ACTION_DELETE,
    default=>0
};
if ($action===0) json_error('Unknown gun operation.',422);
$access=require_permission('bunk-guns.php',$action);
$db=db();$actor=(int)$access['user']['id'];
$db->beginTransaction();
try {
    [$branch,$company]=bg_scope($db,$access['user'],true);
    $fuels=bg_selected_fuels($db,$branch,$company);
    $byId=[];foreach ($fuels as $f) $byId[$f['id']]=$f;
    $before=[];$after=[];$record=null;$payload=[];
    if ($operation==='bulk_create') {
        $entries=$data['counts']??null;
        if (!is_array($entries)||!$entries||count($entries)>100) bg_fail('Enter gun counts for selected fuels.');
        $counts=[];$total=0;
        foreach ($entries as $entry) {
            if (!is_array($entry)) bg_fail('Invalid fuel count row.');
            $fuelId=bg_id($entry['fuel_type_id']??null,'fuel type');
            $count=filter_var($entry['count']??null,FILTER_VALIDATE_INT);
            if ($count===false||$count<0||$count>25) bg_fail('Enter 0 to 25 guns per fuel.');
            if (!isset($byId[$fuelId])) bg_fail('Select the fuel in Bunk Fuel Types first.',409);
            if (isset($counts[$fuelId])) bg_fail('A fuel appears more than once.');
            $counts[$fuelId]=$count;$total+=$count;
        }
        if ($total<1||$total>100) bg_fail('Create between 1 and 100 guns at once.');
        $s=$db->prepare('SELECT gun_code FROM fuel_guns WHERE branch_id=? FOR UPDATE');
        $s->execute([$branch]);$used=[];
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $name) $used[mb_strtolower((string)$name,'UTF-8')]=true;
        $insert=$db->prepare('INSERT INTO fuel_guns(branch_id,fuel_type_id,gun_code,status) VALUES(?,?,?,1)');
        $created=[];$index=1;
        foreach ($counts as $fuelId=>$count) {
            for ($i=0;$i<$count;$i++) {
                while (isset($used['g'.$index]) && $index<10000000) ++$index;
                if ($index>=10000000) bg_fail('Unable to create a unique gun name.',409);
                $name='G'.$index;
                $used[mb_strtolower($name,'UTF-8')]=true;
                $insert->execute([$branch,$fuelId,$name]);
                $created[]=['id'=>(int)$db->lastInsertId(),'gun_code'=>$name,'fuel_type_id'=>$fuelId];
                ++$index;
            }
        }
        $after=['created'=>$created];
        $payload=['created_ids'=>array_column($created,'id')];
        $message=count($created).' gun(s) created. You can edit their names and meter options.';
    } elseif ($operation==='bulk_update') {
        $rows=$data['guns']??null;
        if (!is_array($rows)||!$rows||count($rows)>500) bg_fail('Submit between 1 and 500 gun rows.');
        $ids=[];$names=[];$updates=[];
        foreach ($rows as $entry) {
            if (!is_array($entry)) bg_fail('Invalid gun row.');
            $id=bg_id($entry['id']??null);
            if (isset($ids[$id])) bg_fail('Gun listed twice.');
            $ids[$id]=true;
            $name=bg_gun_name($entry['name']??null);
            $key=mb_strtolower($name,'UTF-8');
            if (isset($names[$key])) bg_fail('Gun names must be unique within the branch.');
            $names[$key]=true;
            $fuelId=bg_id($entry['fuel_type_id']??null,'fuel type');
            if (!isset($byId[$fuelId])) bg_fail('Select this fuel in Fuel Types before assigning guns.',409);
            if (!is_bool($entry['with_meter']??null)) bg_fail('With Meter must be Yes or No.');
            $updates[$id]=['id'=>$id,'name'=>$name,'fuel_type_id'=>$fuelId,
                'with_meter'=>$entry['with_meter']];
        }
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $q=$db->prepare('SELECT id,gun_code,fuel_type_id,status FROM fuel_guns
             WHERE branch_id=? AND id IN ('.$placeholders.') FOR UPDATE');
        $q->execute(array_merge([$branch],array_keys($ids)));
        $original=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$original[(int)$r['id']]=$r;
        if (count($original)!==count($updates)) bg_fail('A gun is missing or belongs to another branch.',409);
        $q=$db->prepare('SELECT gun_code FROM fuel_guns WHERE branch_id=? AND id NOT IN ('.$placeholders.')');
        $q->execute(array_merge([$branch],array_keys($ids)));
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $other) {
            if(isset($names[mb_strtolower((string)$other,'UTF-8')])) bg_fail('The name is already used by another gun.',409);
        }
        $options=bg_setting($db,$branch,'bunk_gun_meter_v1');
        $update=$db->prepare('UPDATE fuel_guns SET gun_code=?, fuel_type_id=? WHERE id=? AND branch_id=?');
        // Rename swaps would conflict with unique(branch_id,gun_code); use transaction-local
        // temporary names before applying final names. The branch row is locked above.
        $renameIds=[];
        foreach($updates as $id=>$row) {
            $old=$original[$id];
            if ((int)$old['status']!==1) bg_fail('Restore inactive guns before editing.',409);
            if ((int)$old['fuel_type_id']!==$row['fuel_type_id']) {
                if(bg_count_usage($db,$id,'mapping')>0 || bg_count_usage($db,$id,'assignment')>0)
                    bg_fail($row['name'].': cannot change fuel type after tank links or staff shifts exist.',409);
            }
            if (!$row['with_meter'] && ($options[(string)$id]??true)===true && bg_has_readings($db,$id))
                bg_fail($row['name'].': meter cannot be disabled after meter readings exist.',409);
            if((string)$old['gun_code']!==$row['name'])$renameIds[]=$id;
        }
        if($renameIds){
            $tmp=$db->prepare('UPDATE fuel_guns SET gun_code=? WHERE id=? AND branch_id=?');
            foreach($renameIds as $id) {
                // Guaranteed unique within branch; 40-character field capacity.
                $temp='__EDIT_GUN_'.$id;
                $check=$db->prepare('SELECT id FROM fuel_guns WHERE branch_id=? AND gun_code=? AND id<>? LIMIT 1');
                $check->execute([$branch,$temp,$id]);
                if($check->fetchColumn())bg_fail('Temporary gun name conflict; rename your gun and retry.',409);
                $tmp->execute([$temp,$id,$branch]);
            }
        }
        foreach($updates as $id=>$row){
            $update->execute([$row['name'],$row['fuel_type_id'],$id,$branch]);
            if ($row['with_meter']) unset($options[(string)$id]);
            else $options[(string)$id]=false;
        }
        bg_save_setting($db,$branch,'bunk_gun_meter_v1',$options,$actor);
        $before=['guns'=>array_values($original)];$after=['guns'=>array_values($updates)];
        $message=count($updates).' gun(s) updated.';
    } else {
        $id=bg_id($data['id']??null);
        $gun=bg_gun($db,$branch,$company,$id,true);
        $record=$id;$restore=$operation==='restore';
        if ($restore) {
            if ((int)$gun['status']===1) bg_fail('Gun is already active.',409);
            if (!isset($byId[(int)$gun['fuel_type_id']]))
                bg_fail('Select this gun\'s fuel in Fuel Types before restoring it.',409);
        } else {
            if ((int)$gun['status']!==1) bg_fail('Gun is already inactive.',409);
            if (bg_active_links($db,$id))
                bg_fail('Gun is assigned to an active tank mapping or staff shift. End the assignment first.',409);
        }
        $q=$db->prepare('UPDATE fuel_guns SET status=? WHERE id=? AND branch_id=?');
        $q->execute([$restore?1:0,$id,$branch]);
        $before=['id'=>$id,'status'=>(int)$gun['status']];
        $after=['id'=>$id,'status'=>$restore?1:0];
        $message=$restore?'Gun restored.':'Gun moved to Inactive List.';
    }
    $db->commit();
    try { bg_audit($access,$branch,$company,$action,$before,$after,$record); }
    catch(Throwable $auditError){error_log('Gun audit log failure: '.$auditError->getMessage());}
    json_success($message,$payload);
} catch(Throwable $e) {
    if($db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)
        json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')
        json_error('A duplicate gun name or linked record prevents this operation.',409);
    error_log('Bunk Guns API: '.$e->getMessage());
    json_error('Unable to save guns. Check the PHP error log.',500);
}
