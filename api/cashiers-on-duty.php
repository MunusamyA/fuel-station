<?php
/** Fuel Station ERP | Cashiers On Duty. Existing operational_days / employee_shifts / gun_assignments are authoritative. */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function cod_fail(string $message, int $http=422): never { throw new RuntimeException($message,$http); }
function cod_error(Throwable $e): never {
    if ($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<600) json_error($e->getMessage(),(int)$e->getCode());
    error_log('Cashiers On Duty: '.$e->getMessage());
    json_error('Unable to process duty. Check your database schema and PHP logs.',500);
}
function cod_day(): string { return (new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'); }
function cod_scope(PDO $db,array $user,bool $lock=false): array {
    if ((int)($user['role_type']??0)===2) cod_fail('Use a branch login for cashier duty.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1)cod_fail('No branch assigned.',403);
    $s=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([$branch]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if(!$r)cod_fail('This branch or business is inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function cod_reading(mixed $value): string {
    if(!is_string($value)&&!is_int($value)&&!is_float($value))cod_fail('Enter a valid meter reading.');
    $str=trim((string)$value);
    if(!preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,3})?$/D',$str))cod_fail('Meter readings must be nonnegative with up to 3 decimal places.');
    [$integer,$fraction]=array_pad(explode('.',$str,2),2,'');
    return $integer.'.'.str_pad($fraction,3,'0');
}
function cod_date(mixed $value): string {
    if(!is_string($value))cod_fail('Select a date.');
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$dt||$dt->format('Y-m-d')!==$value||$value<'2000-01-01'||$value>cod_day())cod_fail('Choose a valid date not later than today.');
    return $value;
}
/** Require a saved Present attendance record for the same business date as the gun duty. */
function cod_require_present(PDO $db,int $employeeId,int $branch,string $date): void {
    // Lock the saved attendance row so it cannot be changed concurrently while
    // this assignment is committed. Never mark attendance automatically here.
    $s=$db->prepare('SELECT a.id FROM employee_attendance a
        JOIN employees e ON e.id=a.employee_id AND e.branch_id=a.branch_id
        WHERE a.employee_id=? AND a.branch_id=? AND a.record_kind=2
          AND a.attendance_date=? AND a.attendance_status=1 AND e.status=1
        LIMIT 1 FOR UPDATE');
    $s->execute([$employeeId,$branch,$date]);
    if(!$s->fetchColumn())cod_fail('Employee must be marked Present in Attendance Management for '.$date.' before assigning guns.',409);
}
function cod_order(PDO $db,int $branch,array &$guns): void {
    $s=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='gun_settings_order_v1' LIMIT 1");
    $s->execute([$branch]);$j=json_decode((string)$s->fetchColumn(),true);$sort=is_array($j)&&is_array($j['guns']??null)?$j['guns']:[];
    $pos=[];foreach($sort as $v){ if(ctype_digit((string)$v)&&!isset($pos[(int)$v]))$pos[(int)$v]=count($pos); }
    usort($guns,static fn(array $a,array $b)=>($pos[$a['id']]??PHP_INT_MAX)<=>($pos[$b['id']]??PHP_INT_MAX) ?: ($a['id']<=>$b['id']));
}
function cod_avatar(mixed $json): ?string {
    $files=json_decode((string)($json??'[]'),true);
    if(!is_array($files))return null;
    foreach($files as $item){$path=is_array($item)?(string)($item['path']??''):'';
       if(preg_match('~^uploads/employees/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp|gif)$~iD',$path))return $path;
    }
    return null;
}
function cod_data(PDO $db,int $branch,int $company,bool $lock=false): array {
    $employees=$db->prepare('SELECT e.id,e.name,e.employee_code,e.media_files,a.attendance_status,a.day_fraction
        FROM employees e LEFT JOIN employee_attendance a
            ON a.employee_id=e.id AND a.branch_id=e.branch_id
           AND a.record_kind=2 AND a.attendance_date=?
        WHERE e.branch_id=? AND e.status=1 ORDER BY e.name,e.id');
    $employees->execute([cod_day(),$branch]);$staff=[];
    foreach($employees->fetchAll(PDO::FETCH_ASSOC) as $r)$staff[]=[
        'id'=>(int)$r['id'],'ref'=>encryptReference('employee',(int)$r['id']),
        'name'=>(string)$r['name'],'code'=>(string)$r['employee_code'],'avatar'=>cod_avatar($r['media_files']??null),
        // Only a saved manual Present (1) qualifies; absent/null never qualifies.
        'attendance_status'=>$r['attendance_status']===null?null:(int)$r['attendance_status'],
        'day_fraction'=>$r['day_fraction']===null?null:(int)$r['day_fraction']
    ];
    $shifts=$db->prepare('SELECT id,shift_name FROM work_shifts WHERE branch_id=? AND status=1 ORDER BY id');
    $shifts->execute([$branch]);$shiftList=[];
    foreach($shifts->fetchAll(PDO::FETCH_ASSOC) as $r)$shiftList[]=['id'=>(int)$r['id'],'name'=>(string)$r['shift_name']];
    $sql='SELECT g.id,g.gun_code,g.fuel_type_id,f.name AS fuel_name,g.opening_meter_value,g.opening_meter_date
        FROM fuel_guns g JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=?
        WHERE g.branch_id=? AND g.status=1 ORDER BY g.id'.($lock?' FOR UPDATE':'');
    $s=$db->prepare($sql);$s->execute([$company,$branch]);$guns=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$guns[]=['id'=>(int)$r['id'],'ref'=>encryptReference('fuel-gun',(int)$r['id']),
        'name'=>(string)$r['gun_code'],'fuel_type_id'=>(int)$r['fuel_type_id'],'fuel_name'=>(string)$r['fuel_name'],
        'initial_reading'=>$r['opening_meter_value']===null?null:(string)$r['opening_meter_value'],
        'initial_date'=>$r['opening_meter_date']===null?null:(string)$r['opening_meter_date']];
    cod_order($db,$branch,$guns);
    $s=$db->prepare('SELECT t.id,t.tank_code,t.fuel_type_id FROM fuel_tanks t WHERE t.branch_id=? AND t.status=1 ORDER BY t.tank_code,t.id');
    $s->execute([$branch]);$tanks=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$tanks[]=['id'=>(int)$r['id'],'name'=>(string)$r['tank_code'],'fuel_type_id'=>(int)$r['fuel_type_id']];
    $mapq=$db->prepare('SELECT m.id,m.gun_id,m.tank_id,m.started_at FROM fuel_gun_tank_mapping m JOIN fuel_guns g ON g.id=m.gun_id WHERE g.branch_id=? AND m.ended_at IS NULL ORDER BY m.id'.($lock?' FOR UPDATE':''));
    $mapq->execute([$branch]);$maps=[];
    foreach($mapq->fetchAll(PDO::FETCH_ASSOC) as $m){$id=(int)$m['gun_id'];if(isset($maps[$id]))cod_fail('A gun has two active tank mappings. Correct Tank to Guns Mapping.',409);$maps[$id]=['id'=>(int)$m['id'],'tank_id'=>(int)$m['tank_id'],'started_at'=>(string)$m['started_at']];}
    $activeq=$db->prepare('SELECT ga.id AS assignment_id,ga.gun_id,ga.employee_shift_id,ga.opening_meter_value,es.employee_id,es.started_at
           FROM gun_assignments ga JOIN employee_shifts es ON es.id=ga.employee_shift_id
           JOIN operational_days od ON od.id=es.operational_day_id
           WHERE od.branch_id=? AND ga.status=1 AND ga.ended_at IS NULL AND es.status=1 AND es.ended_at IS NULL ORDER BY ga.id'.($lock?' FOR UPDATE':''));
    $activeq->execute([$branch]);$active=[];$activeStaff=[];
    foreach($activeq->fetchAll(PDO::FETCH_ASSOC) as $a){$gid=(int)$a['gun_id'];if(isset($active[$gid]))cod_fail('A gun has multiple active duty assignments. Correct the duty history.',409);
       $active[$gid]=['assignment_id'=>(int)$a['assignment_id'],'employee_id'=>(int)$a['employee_id'],'employee_shift_id'=>(int)$a['employee_shift_id'],'opening'=>(string)$a['opening_meter_value']];
       $activeStaff[(int)$a['employee_id']]=true;
    }
    $lastq=$db->prepare('SELECT ga.gun_id,ga.closing_meter_value FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id
       WHERE g.branch_id=? AND ga.ended_at IS NOT NULL AND ga.closing_meter_value IS NOT NULL ORDER BY ga.ended_at DESC,ga.id DESC');
    $lastq->execute([$branch]);$latest=[];
    foreach($lastq->fetchAll(PDO::FETCH_ASSOC) as $a){$id=(int)$a['gun_id'];if(!isset($latest[$id]))$latest[$id]=(string)$a['closing_meter_value'];}
    foreach($guns as &$gun){$id=$gun['id'];$gun['tank_id']=$maps[$id]['tank_id']??null;
      $gun['active_assignment']=$active[$id]??null;
      $gun['suggested_reading']=$latest[$id]??$gun['initial_reading'];
    }unset($gun);
    foreach($staff as &$emp)$emp['on_duty']=isset($activeStaff[$emp['id']]);unset($emp);
    $actq=$db->prepare('SELECT es.id,es.employee_id,e.name AS employee_name,ws.shift_name,es.started_at,
       GROUP_CONCAT(CONCAT(g.gun_code," - ",ft.name) ORDER BY g.gun_code SEPARATOR ", ") AS guns
       FROM employee_shifts es JOIN operational_days od ON od.id=es.operational_day_id
       JOIN employees e ON e.id=es.employee_id JOIN work_shifts ws ON ws.id=es.work_shift_id
       JOIN gun_assignments ga ON ga.employee_shift_id=es.id AND ga.status=1 AND ga.ended_at IS NULL
       JOIN fuel_guns g ON g.id=ga.gun_id JOIN fuel_types ft ON ft.id=g.fuel_type_id
       WHERE od.branch_id=? AND es.status=1 AND es.ended_at IS NULL
       GROUP BY es.id,es.employee_id,e.name,ws.shift_name,es.started_at ORDER BY es.started_at DESC');
    $actq->execute([$branch]);$duties=[];
    foreach($actq->fetchAll(PDO::FETCH_ASSOC) as $r)$duties[]=['id'=>(int)$r['id'],'ref'=>encryptReference('employee-shift',(int)$r['id']),
       'employee_id'=>(int)$r['employee_id'],'name'=>(string)$r['employee_name'],'shift'=>(string)$r['shift_name'],
       'started_at'=>(string)$r['started_at'],'guns'=>(string)$r['guns'],
       'avatar'=>(static function(array $staff,int $id): ?string {foreach($staff as $employee)if($employee['id']===$id)return $employee['avatar'];return null;})($staff,(int)$r['employee_id'])];
    return ['employees'=>$staff,'shifts'=>$shiftList,'guns'=>$guns,'tanks'=>$tanks,'active_duties'=>$duties,'today'=>cod_day()];
}
function cod_revision(array $snapshot): string {
    // References from encryptReference() use a fresh random IV on every request.
    // Never hash those tokens: identical database state must yield the same revision.
    $guns=array_map(static fn(array $g): array => [
        $g['id'],$g['name'],$g['fuel_type_id'],$g['tank_id'],
        $g['active_assignment']['assignment_id']??null,
        $g['active_assignment']['employee_shift_id']??null,
        $g['suggested_reading'],$g['initial_reading'],$g['initial_date']
    ],$snapshot['guns']);
    $employees=array_map(static fn(array $e): array => [
        $e['id'],$e['name'],$e['code'],$e['on_duty'],$e['attendance_status'],$e['day_fraction']
    ],$snapshot['employees']);
    $shifts=array_map(static fn(array $s): array => [
        $s['id'],$s['name']
    ],$snapshot['shifts']);
    return hash('sha256',json_encode([$guns,$employees,$shifts],JSON_THROW_ON_ERROR));
}
/** Read-only closing snapshot from real active assignments, never guessed from UI IDs. */
function cod_close_preview(PDO $db,int $branch,int $sessionId): array {
    $s=$db->prepare('SELECT es.id,e.name AS employee_name,ws.shift_name FROM employee_shifts es
        JOIN operational_days od ON od.id=es.operational_day_id
        JOIN employees e ON e.id=es.employee_id
        JOIN work_shifts ws ON ws.id=es.work_shift_id
        WHERE es.id=? AND od.branch_id=? AND es.status=1 AND es.ended_at IS NULL LIMIT 1');
    $s->execute([$sessionId,$branch]);
    $duty=$s->fetch(PDO::FETCH_ASSOC);
    if(!$duty)cod_fail('Duty was already closed or is not in your branch. Refresh the page.',409);
    $s=$db->prepare('SELECT ga.id AS assignment_id,ga.gun_id,ga.opening_meter_value,
           g.gun_code,ft.name AS fuel_name
        FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id AND g.branch_id=?
        JOIN fuel_types ft ON ft.id=g.fuel_type_id
        WHERE ga.employee_shift_id=? AND ga.status=1 AND ga.ended_at IS NULL
        ORDER BY g.gun_code,ga.id');
    $s->execute([$branch,$sessionId]);
    $rows=$s->fetchAll(PDO::FETCH_ASSOC);
    if(!$rows)cod_fail('No active guns are assigned to this duty. Refresh the page.',409);
    $last=$db->prepare('SELECT meter_value FROM gun_readings
        WHERE assignment_id=? AND reading_type=4 ORDER BY read_at DESC,id DESC LIMIT 1');
    $guns=[];
    foreach($rows as $g){
        $last->execute([(int)$g['assignment_id']]);
        $v=$last->fetchColumn();
        $guns[]=['ref'=>encryptReference('fuel-gun',(int)$g['gun_id']),
            'name'=>(string)$g['gun_code'],'fuel_name'=>(string)$g['fuel_name'],
            'opening'=>(string)$g['opening_meter_value'],
            'last_rate_reading'=>$v===false?null:(string)$v];
    }
    return ['cashier'=>(string)$duty['employee_name'],'shift'=>(string)$duty['shift_name'],'guns'=>$guns];
}
function cod_history(PDO $db,int $branch,string $date): array {
    $s=$db->prepare('SELECT es.id,es.employee_id,e.name AS employee_name,ws.shift_name,od.business_date,es.started_at,es.ended_at,es.status
      FROM employee_shifts es JOIN operational_days od ON od.id=es.operational_day_id
      JOIN employees e ON e.id=es.employee_id JOIN work_shifts ws ON ws.id=es.work_shift_id
      WHERE od.branch_id=? AND od.business_date=? ORDER BY es.id DESC LIMIT 100');
    $s->execute([$branch,$date]);$list=[];
    $guns=$db->prepare('SELECT ga.gun_id,g.gun_code,ft.name AS fuel_name,ga.opening_meter_value,ga.closing_meter_value,ga.started_at AS assigned_at,ga.ended_at
      FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id JOIN fuel_types ft ON ft.id=g.fuel_type_id
      WHERE ga.employee_shift_id=? ORDER BY ga.id');
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){$guns->execute([(int)$r['id']]);$rows=$guns->fetchAll(PDO::FETCH_ASSOC);
      $list[]=['ref'=>encryptReference('employee-shift',(int)$r['id']),'employee'=>(string)$r['employee_name'],'shift'=>(string)$r['shift_name'],
        'date'=>(string)$r['business_date'],'started_at'=>(string)$r['started_at'],'ended_at'=>$r['ended_at'],
        'status'=>(int)$r['status'],'guns'=>array_map(static fn($g)=>['name'=>(string)$g['gun_code'],'fuel'=>(string)$g['fuel_name'],
        'opening'=>$g['opening_meter_value'],'closing'=>$g['closing_meter_value'],'assigned_at'=>$g['assigned_at'],'ended_at'=>$g['ended_at']],$rows)];
    }
    return $list;
}
function cod_check_revision(array $data,array $snapshot): void {
    if(!is_string($data['revision']??null)||!hash_equals(cod_revision($snapshot),$data['revision']))cod_fail('Duty, attendance or gun readings changed. Refresh the page and try again.',409);
}
function cod_audit(array $access,int $branch,int $company,int $action,array $new): void {
    audit_log((int)$access['user']['id'],$action,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>$new]);
}

$method=request_method();
if($method==='GET'){
    $op=(string)($_GET['operation']??'list');
    $perm=match($op){'history'=>ACTION_VIEW_HISTORY,'close_preview'=>ACTION_FINALIZE,default=>ACTION_VIEW};
    $access=require_permission('cashiers-on-duty.php',$perm);
    try{$db=db();[$branch,$company]=cod_scope($db,$access['user']);
      if($op==='history') { $date=cod_date((string)($_GET['date']??cod_day()));json_success('Duty history loaded.',['records'=>cod_history($db,$branch,$date)]); }
      if($op==='close_preview') {
          $id=decryptReference((string)($_GET['shift_ref']??''),'employee-shift');
          $preview=cod_close_preview($db,$branch,$id);
          $preview['revision']=cod_revision(cod_data($db,$branch,$company));
          json_success('Closing readings loaded.',$preview);
      }
      if($op!=='list')cod_fail('Unknown operation.');
      $snapshot=cod_data($db,$branch,$company);$snapshot['revision']=cod_revision($snapshot);
      $snapshot['allowed_actions']=array_map('intval',$access['actions']);
      json_success('Cashier duty loaded.',$snapshot);
    }catch(Throwable $e){cod_error($e);}
}
if($method!=='POST')json_error('Method not allowed.',405);
$data=request_data();$op=(string)($data['operation']??'');
$permission=match($op){'give_duty'=>ACTION_ASSIGN,'close_duty'=>ACTION_FINALIZE,'save_openings'=>ACTION_UPDATE,default=>0};
if(!$permission)json_error('Unknown duty action.',422);
$access=require_permission('cashiers-on-duty.php',$permission);$db=db();
try {
    $db->beginTransaction();[$branch,$company]=cod_scope($db,$access['user'],true);
    $snapshot=cod_data($db,$branch,$company,true);cod_check_revision($data,$snapshot);
    $availableGuns=[];foreach($snapshot['guns'] as $g)$availableGuns[$g['id']]=$g;
    if($op==='give_duty') {
        $employeeId=decryptReference((string)($data['employee_ref']??''),'employee');
        $staff=array_column($snapshot['employees'],null,'id');if(!isset($staff[$employeeId]))cod_fail('Select an active cashier in your branch.',409);
        // Do not trust browser selection/status. Enforce today's saved attendance
        // inside the transaction before any employee shift or gun is created.
        cod_require_present($db,$employeeId,$branch,cod_day());
        $shiftId=filter_var($data['shift_id']??null,FILTER_VALIDATE_INT);
        if(!$shiftId||!in_array($shiftId,array_column($snapshot['shifts'],'id'),true))cod_fail('Select a configured work shift.');
        $rows=$data['guns']??null;if(!is_array($rows)||count($rows)<1||count($rows)>200)cod_fail('Select at least one gun.');
        $selected=[];
        foreach($rows as $item){if(!is_array($item))cod_fail('Invalid gun selection.');
            $id=decryptReference((string)($item['ref']??''),'fuel-gun');
            if(!isset($availableGuns[$id])||isset($selected[$id]))cod_fail('A gun is invalid or duplicated.',409);
            $gun=$availableGuns[$id];if($gun['active_assignment']!==null)cod_fail($gun['name'].' is already assigned to a cashier.',409);
            if(!$gun['tank_id'])cod_fail($gun['name'].' has no tank mapping. Configure Tank to Guns Mapping first.',409);
            $reading=cod_reading($item['opening']??null);
            if($gun['suggested_reading']!==null && (float)$reading+0.0001<(float)$gun['suggested_reading'])cod_fail($gun['name'].' opening reading is lower than its previous closing/baseline.',422);
            $selected[$id]=$reading;
        }
        // Use the same database timestamp for price validation and assignment creation.
        // The branch row is already locked, also serializing this with Fuel Rate updates.
        $dutyStart=(string)$db->query('SELECT NOW()')->fetchColumn();
        $price=$db->prepare('SELECT rate FROM fuel_prices
          WHERE branch_id=? AND fuel_type_id=? AND effective_at<=?
          ORDER BY effective_at DESC,id DESC LIMIT 1');
        $checkedFuel=[];
        foreach($selected as $id=>$reading){
            $gun=$availableGuns[$id];$fuelId=(int)$gun['fuel_type_id'];
            if(isset($checkedFuel[$fuelId]))continue;
            $price->execute([$branch,$fuelId,$dutyStart]);$rate=$price->fetchColumn();
            if($rate===false || !is_numeric($rate) || (float)$rate<=0){
                cod_fail('Fuel rate is not configured for '.$gun['fuel_name'].' at the duty start time. Configure Fuel Rate before assigning '.$gun['name'].'.',409);
            }
            $checkedFuel[$fuelId]=true;
        }
        // An open shift may be extended only if it belongs to the same employee, shift and current day.
        $check=$db->prepare('SELECT es.id,es.work_shift_id,od.business_date FROM employee_shifts es
          JOIN operational_days od ON od.id=es.operational_day_id
          WHERE es.employee_id=? AND es.ended_at IS NULL AND es.status=1 AND od.branch_id=? FOR UPDATE');
        $check->execute([$employeeId,$branch]);$existing=$check->fetchAll(PDO::FETCH_ASSOC);
        if(count($existing)>1)cod_fail('Multiple active shifts for cashier. Correct records before continuing.',409);
        if($existing){$row=$existing[0];if($row['business_date']!==cod_day())cod_fail('This cashier has an older unclosed shift. Close it first.',409);
          if((int)$row['work_shift_id']!==$shiftId)cod_fail('This cashier already has an active shift with a different shift type.',409);
          $employeeShiftId=(int)$row['id'];
        }else{
          $s=$db->prepare('SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1 FOR UPDATE');$s->execute([$branch,cod_day()]);$day=$s->fetch(PDO::FETCH_ASSOC);
          if($day && (int)$day['status']!==1)cod_fail('The business day is not open for new duty assignments.',409);
          if(!$day){$s=$db->prepare('INSERT INTO operational_days(branch_id,business_date,status) VALUES(?,?,1)');$s->execute([$branch,cod_day()]);$dayId=(int)$db->lastInsertId();}
          else $dayId=(int)$day['id'];
          $s=$db->prepare('INSERT INTO employee_shifts(operational_day_id,employee_id,work_shift_id,started_at,ended_at,status) VALUES(?,?,?,?,NULL,1)');
          $s->execute([$dayId,$employeeId,$shiftId,$dutyStart]);$employeeShiftId=(int)$db->lastInsertId();
        }
        $insert=$db->prepare('INSERT INTO gun_assignments(employee_shift_id,gun_id,started_at,ended_at,status,opening_meter_value,closing_meter_value)
          VALUES(?,?,?,NULL,1,?,NULL)');
        foreach($selected as $id=>$reading)$insert->execute([$employeeShiftId,$id,$dutyStart,$reading]);
        cod_audit($access,$branch,$company,ACTION_ASSIGN,['operation'=>'give_duty','employee_id'=>$employeeId,'employee_shift_id'=>$employeeShiftId,
          'gun_openings'=>$selected]);
        $db->commit();json_success(count($selected).' gun(s) assigned to '.$staff[$employeeId]['name'].'.',['employee_shift_id'=>$employeeShiftId]);
    }
    if($op==='close_duty') cod_fail('Open Cashier Shift Closing from the active cashier list to reconcile and End Duty.',409);
    if($op==='save_openings') {
        $date=cod_date($data['date']??null);
        $clear=$data['clear_all']??false;if(!is_bool($clear))cod_fail('Invalid clear request.');
        if($clear && ($data['confirmation']??'')!=='DELETE OPENING READINGS')cod_fail('Type DELETE OPENING READINGS to confirm.',422);
        $rows=$data['guns']??null;if(!is_array($rows)||count($rows)!==count($snapshot['guns']))cod_fail('The gun list has changed. Refresh first.',409);
        $changes=[];$maps=[];
        $allowedTanks=array_column($snapshot['tanks'],null,'id');
        foreach($rows as $row){if(!is_array($row))cod_fail('Invalid opening readings row.');
          $id=decryptReference((string)($row['ref']??''),'fuel-gun');
          if(!isset($availableGuns[$id])||isset($maps[$id]))cod_fail('Invalid or duplicated gun.',409);
          $gun=$availableGuns[$id];
          $tankValue=$row['tank_id']??null;
          $tankId=$tankValue===''||$tankValue===null?null:filter_var($tankValue,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
          if($tankId===false||($tankId!==null&&!isset($allowedTanks[$tankId])))cod_fail('Select a valid tank.');
          if($tankId!==null && (int)$gun['fuel_type_id']!==(int)$allowedTanks[$tankId]['fuel_type_id'])cod_fail('Gun and tank fuel types must match.');
          $maps[$id]=$tankId;
          $value=$row['reading']??'';
          $blank=trim((string)$value)==='';
          $new=$clear?null:($blank?$gun['initial_reading']:cod_reading($value));
          $newDate=$clear?null:($blank?$gun['initial_date']:$date);
          if($new!==$gun['initial_reading']||$newDate!==$gun['initial_date'])$changes[$id]=[$new,$newDate];
        }
        if($changes){
          $ids=array_keys($changes);$place=implode(',',array_fill(0,count($ids),'?'));
          $s=$db->prepare('SELECT 1 FROM gun_assignments WHERE gun_id IN ('.$place.') LIMIT 1');$s->execute($ids);
          if($s->fetchColumn())cod_fail('A selected gun already has duty history. Its initial baseline cannot be changed.',409);
          $s=$db->prepare('SELECT 1 FROM gun_readings gr JOIN gun_assignments ga ON ga.id=gr.assignment_id WHERE ga.gun_id IN ('.$place.') LIMIT 1');$s->execute($ids);
          if($s->fetchColumn())cod_fail('A selected gun has actual readings. Do not change its initial baseline.',409);
        }
        $save=$db->prepare('UPDATE fuel_guns SET opening_meter_value=?,opening_meter_date=? WHERE branch_id=? AND id=? AND status=1');
        foreach($changes as $id=>$entry)$save->execute([$entry[0],$entry[1],$branch,$id]);
        // Current tank mapping is time-effective and is never changed while a gun is on duty.
        $tq=$db->prepare('SELECT id,tank_id,started_at FROM fuel_gun_tank_mapping WHERE gun_id=? AND ended_at IS NULL FOR UPDATE');
        $close=$db->prepare('UPDATE fuel_gun_tank_mapping SET ended_at=NOW() WHERE id=? AND ended_at IS NULL');
        $add=$db->prepare('INSERT INTO fuel_gun_tank_mapping(gun_id,tank_id,started_at,ended_at) VALUES(?,?,NOW(),NULL)');
        $updatedMaps=[];
        foreach($snapshot['guns'] as $gun){$id=$gun['id'];$old=$gun['tank_id'];$after=$maps[$id];if($old===$after)continue;
          if($gun['active_assignment']!==null)cod_fail('Close duty for '.$gun['name'].' before changing its tank.',409);
          $tq->execute([$id]);$existing=$tq->fetchAll(PDO::FETCH_ASSOC);
          if(count($existing)>1)cod_fail('Duplicate current tank mapping for '.$gun['name'].'.',409);
          if($existing){$e=$existing[0];$stamp=(string)$db->query('SELECT NOW()')->fetchColumn();
            if((string)$e['started_at'] >= $stamp)cod_fail('Mapping is too recent to change in the same second. Try again.',409);
            $close->execute([(int)$e['id']]);
          }
          if($after!==null)$add->execute([$id,$after]);
          $updatedMaps[$id]=['before'=>$old,'after'=>$after];
        }
        cod_audit($access,$branch,$company,ACTION_UPDATE,['operation'=>'save_openings','changed_baselines'=>array_keys($changes),'changed_tanks'=>$updatedMaps,'clear_all'=>$clear]);
        $db->commit();json_success('Opening readings and tank selections saved.',['readings'=>count($changes),'mappings'=>count($updatedMaps)]);
    }
} catch(Throwable $e){if($db->inTransaction())$db->rollBack();cod_error($e);}
