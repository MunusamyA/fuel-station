<?php
/** Fuel Station ERP – branch-scoped cashier duty reconciliation. */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function csc_bad(string $message,int $status=422): never { throw new RuntimeException($message,$status); }
function csc_num(mixed $v,string $label,int $decimal=2,bool $zero=true): string {
    if(!is_string($v)&&!is_int($v)&&!is_float($v))csc_bad('Invalid '.$label.'.');
    $str=trim((string)$v);
    if(!preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,'.$decimal.'})?$/D',$str))csc_bad('Enter a valid '.$label.'.');
    if(!$zero && (float)$str<=0)csc_bad($label.' must be greater than zero.');
    return number_format((float)$str,$decimal,'.','');
}
function csc_scope(PDO $db,array $user): array {
    if((int)($user['role_type']??0)===2)csc_bad('Use an active branch login.',403);
    $branch=(int)($user['branch_id']??0);
    $q=$db->prepare('SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id AND c.status=1 WHERE b.id=? AND b.status=1');
    $q->execute([$branch]);$company=$q->fetchColumn();if(!$company)csc_bad('Branch not available.',403);
    return [$branch,(int)$company];
}
function csc_shift(PDO $db,int $id,int $branch,bool $lock=false): array {
    $q=$db->prepare('SELECT es.id,es.employee_id,es.work_shift_id,es.started_at,es.ended_at,es.status,es.operational_day_id,od.business_date,od.status AS day_status,e.name AS cashier,e.mobile,e.employee_code,e.media_files,ws.shift_name
       FROM employee_shifts es JOIN operational_days od ON od.id=es.operational_day_id AND od.branch_id=?
       JOIN employees e ON e.id=es.employee_id AND e.branch_id=? JOIN work_shifts ws ON ws.id=es.work_shift_id AND ws.branch_id=?
       WHERE es.id=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch,$branch,$branch,$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)csc_bad('Cashier duty not found in this branch.',404);
    return $row;
}
function csc_avatar(mixed $json): ?string {
    $files=json_decode((string)($json??'[]'),true);
    if(!is_array($files))return null;
    foreach($files as $f){$path=is_array($f)?(string)($f['path']??''):'';
      if(preg_match('~^uploads/employees/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp|gif)$~iD',$path))return $path;}
    return null;
}
function csc_shift_id(array $data): int {return decryptReference((string)($data['shift_ref']??''),'employee-shift');}
function csc_active(array $s): void {
    if((int)$s['status']!==1||$s['ended_at']!==null)csc_bad('Duty has already ended; changes are locked.',409);
    if((int)$s['day_status']!==1)csc_bad('Business day is not open.',409);
}
/**
 * Identity/date changes are allowed only before posted activity; shift-label correction
 * remains available for an active duty. A draft containing only input data is reset
 * after identity/date correction, so it cannot retain readings from another time.
 */
function csc_require_unposted_duty(PDO $db,int $id): void {
    $checks=[
      'SELECT COUNT(*) FROM gun_readings gr JOIN gun_assignments ga ON ga.id=gr.assignment_id WHERE ga.employee_shift_id=?',
      'SELECT COUNT(*) FROM indent_issues ii JOIN gun_assignments ga ON ga.id=ii.assignment_id WHERE ga.employee_shift_id=?',
      'SELECT COUNT(*) FROM sales WHERE employee_shift_id=?',
      'SELECT COUNT(*) FROM lube_sales WHERE employee_shift_id=?',
      'SELECT COUNT(*) FROM collections WHERE employee_shift_id=?',
      'SELECT COUNT(*) FROM expenses WHERE employee_shift_id=?',
      'SELECT COUNT(*) FROM employee_cash_entries WHERE employee_shift_id=?'
    ];
    foreach($checks as $sql){
        $q=$db->prepare($sql);$q->execute([$id]);
        if((int)$q->fetchColumn()>0)csc_bad('Cashier or duty-date cannot be changed after meter events or financial entries. The work shift can still be corrected.',409);
    }
    $q=$db->prepare('SELECT COUNT(*) FROM gun_assignments WHERE employee_shift_id=? AND (status<>1 OR ended_at IS NOT NULL OR closing_meter_value IS NOT NULL)');
    $q->execute([$id]);
    if((int)$q->fetchColumn()>0)csc_bad('Cannot transfer duty after a gun has been handed over.',409);
}
function csc_require_present(PDO $db,int $employee,int $branch,string $date): void {
    $q=$db->prepare('SELECT a.id FROM employee_attendance a JOIN employees e ON e.id=a.employee_id AND e.branch_id=a.branch_id AND e.status=1 WHERE a.employee_id=? AND a.branch_id=? AND a.record_kind=2 AND a.attendance_date=? AND a.attendance_status=1 LIMIT 1 FOR UPDATE');
    $q->execute([$employee,$branch,$date]);
    if(!$q->fetchColumn())csc_bad('Mark the selected employee Present in Attendance Management for '.$date.' before assigning the duty.',409);
}
function csc_duty_date(mixed $value): string {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))csc_bad('Choose a valid duty date.');
    $v=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    $today=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d');
    if(!$v||$v->format('Y-m-d')!==$value||$value>$today||$value<'2000-01-01')csc_bad('Duty date must be today or a valid past date.');
    return $value;
}
function csc_change_duty_details(PDO $db,array $input,array $shift,int $branch,array $access,int $company): array {
    $id=(int)$shift['id'];
    $employee=filter_var($input['employee_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $work=filter_var($input['work_shift_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $date=csc_duty_date($input['business_date']??null);
    $reason=trim((string)($input['reason']??''));
    if(!$employee||!$work)csc_bad('Select an employee and work shift.');
    if(mb_strlen($reason)<5||mb_strlen($reason)>255)csc_bad('Enter a reason (5–255 characters) for the duty correction.');

    $changeEmployee=(int)$employee!==(int)$shift['employee_id'];
    $changeWork=(int)$work!==(int)$shift['work_shift_id'];
    $changeDate=$date!==(string)$shift['business_date'];
    if(!$changeEmployee&&!$changeWork&&!$changeDate)return ['unchanged'=>true];

    $q=$db->prepare('SELECT id,name FROM employees WHERE id=? AND branch_id=? AND status=1 LIMIT 1 FOR UPDATE');
    $q->execute([(int)$employee,$branch]);
    $newEmployee=$q->fetch(PDO::FETCH_ASSOC);
    if(!$newEmployee)csc_bad('Selected employee is not active in your branch.',409);
    $q=$db->prepare('SELECT id,shift_name FROM work_shifts WHERE id=? AND branch_id=? AND status=1 LIMIT 1 FOR UPDATE');
    $q->execute([(int)$work,$branch]);
    $newWork=$q->fetch(PDO::FETCH_ASSOC);
    if(!$newWork)csc_bad('Selected work shift is not active in your branch.',409);

    $oldStart=new DateTimeImmutable((string)$shift['started_at']);
    $delta=(int)(new DateTimeImmutable((string)$shift['business_date']))->diff(new DateTimeImmutable($date))->format('%r%a');
    $targetStart=$oldStart->modify(($delta>=0?'+':'').$delta.' days')->format('Y-m-d H:i:s');
    $now=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d H:i:s');
    $dayId=(int)$shift['operational_day_id'];
    $resetDraft=false;

    if($changeEmployee||$changeDate){
        csc_require_unposted_duty($db,$id);
        $draft=csc_closing_row($db,$id,true);
        if($draft){
            if((int)$draft['status']!==1)csc_bad('This duty was already finalized.',409);
            $snapshot=json_decode((string)$draft['closing_json'],true);
            if(!is_array($snapshot)||!empty($snapshot['adjustments']))csc_bad('The closing draft contains adjustments and must be reviewed before changing cashier or date.',409);
            $resetDraft=true;
        }
        if($targetStart>$now)csc_bad('Updated duty start would be in the future.',409);
        csc_require_present($db,(int)$employee,$branch,$date);
        // The selected employee must not be working any other duty between this start and now.
        $q=$db->prepare('SELECT COUNT(*) FROM employee_shifts WHERE employee_id=? AND id<>? AND started_at<=? AND (ended_at IS NULL OR ended_at>?)');
        $q->execute([(int)$employee,$id,$now,$targetStart]);
        if((int)$q->fetchColumn()>0)csc_bad('Selected employee has another overlapping duty.',409);
    }

    if($changeDate){
        $q=$db->prepare('SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1 FOR UPDATE');
        $q->execute([$branch,$date]);$day=$q->fetch(PDO::FETCH_ASSOC);
        if($day && (int)$day['status']!==1)csc_bad('Selected business date is closed or pending closure.',409);
        // Check the shifted start of EACH assigned gun, not only the employee start.
        $q=$db->prepare('SELECT id,gun_id,started_at FROM gun_assignments WHERE employee_shift_id=? FOR UPDATE');
        $q->execute([$id]);
        $gunRows=$q->fetchAll(PDO::FETCH_ASSOC);
        $conflict=$db->prepare('SELECT 1 FROM gun_assignments WHERE gun_id=? AND employee_shift_id<>? AND started_at<=? AND (ended_at IS NULL OR ended_at>?) LIMIT 1');
        $mapping=$db->prepare('SELECT 1 FROM fuel_gun_tank_mapping WHERE gun_id=? AND started_at<=? AND (ended_at IS NULL OR ended_at>?) LIMIT 1');
        $pricing=$db->prepare('SELECT 1 FROM fuel_guns g JOIN fuel_prices fp ON fp.fuel_type_id=g.fuel_type_id AND fp.branch_id=? AND fp.effective_at<=? WHERE g.id=? AND g.branch_id=? LIMIT 1');
        foreach($gunRows as $gun){
            $gunStart=(new DateTimeImmutable((string)$gun['started_at']))->modify(($delta>=0?'+':'').$delta.' days')->format('Y-m-d H:i:s');
            if($gunStart>$now)csc_bad('Changed date would put a gun assignment in the future.',409);
            $conflict->execute([(int)$gun['gun_id'],$id,$now,$gunStart]);
            if($conflict->fetchColumn())csc_bad('Changed date overlaps a different employee assignment for a gun.',409);
            $mapping->execute([(int)$gun['gun_id'],$gunStart,$gunStart]);
            if(!$mapping->fetchColumn())csc_bad('Gun has no tank mapping on the selected date.',409);
            $pricing->execute([$branch,$gunStart,(int)$gun['gun_id'],$branch]);
            if(!$pricing->fetchColumn())csc_bad('Fuel prices were not configured for the selected duty date.',409);
        }
        if(!$day){
            $q=$db->prepare('INSERT INTO operational_days(branch_id,business_date,status) VALUES(?,?,1)');
            $q->execute([$branch,$date]);$dayId=(int)$db->lastInsertId();
        }else $dayId=(int)$day['id'];
    }

    $before=['employee_id'=>(int)$shift['employee_id'],'employee_name'=>(string)$shift['cashier'],
        'date'=>(string)$shift['business_date'],'work_shift_id'=>(int)$shift['work_shift_id'],
        'shift_name'=>(string)$shift['shift_name'],'started_at'=>(string)$shift['started_at']];
    $after=['employee_id'=>(int)$employee,'employee_name'=>(string)$newEmployee['name'],
        'date'=>$date,'work_shift_id'=>(int)$work,'shift_name'=>(string)$newWork['shift_name'],
        'started_at'=>$targetStart];
    $q=$db->prepare('UPDATE employee_shifts SET employee_id=?,work_shift_id=?,operational_day_id=?,started_at=? WHERE id=? AND status=1 AND ended_at IS NULL');
    $q->execute([(int)$employee,(int)$work,$dayId,$targetStart,$id]);
    if($q->rowCount()!==1)csc_bad('Duty was changed by another user. Reload and try again.',409);
    if($changeDate){
        $q=$db->prepare('UPDATE gun_assignments SET started_at=DATE_ADD(started_at,INTERVAL ? DAY) WHERE employee_shift_id=? AND status=1 AND ended_at IS NULL');
        $q->execute([$delta,$id]);
    }
    if($resetDraft){
        $q=$db->prepare('DELETE FROM cashier_shift_closings WHERE shift_id=? AND status=1');
        $q->execute([$id]);
    }
    csc_audit($access,$branch,$company,ACTION_UPDATE,[
        'operation'=>'edit_active_duty_details','shift_id'=>$id,'before'=>$before,'after'=>$after,
        'draft_cleared'=>$resetDraft,'reason'=>$reason]);
    return ['unchanged'=>false,'before'=>$before,'after'=>$after,'draft_cleared'=>$resetDraft];
}
/** Maintain compatibility with the previous per-field edit action. */
function csc_change_duty(PDO $db,array $input,array $shift,int $branch,array $access,int $company): array {
    $combined=['employee_id'=>$shift['employee_id'],'work_shift_id'=>$shift['work_shift_id'],
        'business_date'=>$shift['business_date'],'reason'=>$input['reason']??''];
    switch((string)($input['field']??'')){
        case 'cashier':$combined['employee_id']=$input['employee_id']??null;break;
        case 'shift':$combined['work_shift_id']=$input['work_shift_id']??null;break;
        case 'date':$combined['business_date']=$input['business_date']??null;break;
        default:csc_bad('Unsupported duty header field.');
    }
    return csc_change_duty_details($db,$combined,$shift,$branch,$access,$company);
}
function csc_guns(PDO $db,int $shiftId,int $branch): array {
    $q=$db->prepare('SELECT ga.id,ga.gun_id,ga.opening_meter_value,ga.closing_meter_value,ga.status,ga.ended_at,ga.started_at,g.gun_code,ft.name AS fuel_name,ft.id AS fuel_type_id
       FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id AND g.branch_id=? JOIN fuel_types ft ON ft.id=g.fuel_type_id
       WHERE ga.employee_shift_id=? ORDER BY g.gun_code,ga.id');
    $q->execute([$branch,$shiftId]);$out=[];
    $events=$db->prepare('SELECT gr.meter_value,gr.read_at,gr.fuel_price_id,fp.rate FROM gun_readings gr LEFT JOIN fuel_prices fp ON fp.id=gr.fuel_price_id AND fp.branch_id=? WHERE gr.assignment_id=? AND gr.reading_type=4 ORDER BY gr.read_at,gr.id');
    $price=$db->prepare('SELECT rate FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? AND effective_at<=? ORDER BY effective_at DESC,id DESC LIMIT 1');
    $resetStmt=$db->prepare('SELECT COUNT(*) FROM gun_readings WHERE assignment_id=? AND reading_type=6');
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
       $resetStmt->execute([(int)$r['id']]);$hasReset=(int)$resetStmt->fetchColumn()>0;
       $events->execute([$branch,(int)$r['id']]);$changes=$events->fetchAll(PDO::FETCH_ASSOC);
       $price->execute([$branch,(int)$r['fuel_type_id'],(string)$r['started_at']]);$startRate=$price->fetchColumn();
       $out[]=['assignment_id'=>(int)$r['id'],'gun_ref'=>encryptReference('fuel-gun',(int)$r['gun_id']),
           'name'=>$r['gun_code'],'fuel'=>$r['fuel_name'],'fuel_type_id'=>(int)$r['fuel_type_id'],'opening'=>(string)$r['opening_meter_value'],
           'closing'=>$r['closing_meter_value'],'has_reset'=>$hasReset,'active'=>((int)$r['status']===1 && $r['ended_at']===null),
           'starting_rate'=>$startRate===false?null:(float)$startRate,
           'changes'=>array_map(static fn($c)=>['meter'=>(float)$c['meter_value'],'rate'=>$c['rate']===null?null:(float)$c['rate']],$changes)];
    }
    return $out;
}
/** One summary table is a draft (1), later a locked closing (2). */
function csc_closing_row(PDO $db,int $shift,bool $lock=false): ?array {
    $q=$db->prepare('SELECT shift_id,status,closing_json,expected_amount,declared_amount,difference_amount,closed_at,notes FROM cashier_shift_closings WHERE shift_id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$shift]);$v=$q->fetch(PDO::FETCH_ASSOC);return $v?:null;
}
function csc_saved(PDO $db,int $shift): array {
    $row=csc_closing_row($db,$shift);
    $data=$row?json_decode((string)$row['closing_json'],true):null;
    if(!is_array($data))$data=[];
    return ['readings'=>is_array($data['readings']??null)?$data['readings']:[],
      'tenders'=>is_array($data['tenders']??null)?$data['tenders']:[],
      'adjustments'=>is_array($data['adjustments']??null)?$data['adjustments']:[],
      'tender_details'=>is_array($data['tender_details']??null)?$data['tender_details']:[],
      'notes'=>(string)($data['notes']??$row['notes']??'')];
}
function csc_store_draft(PDO $db,int $shift,array $data,int $actor): void {
    $q=$db->prepare('INSERT INTO cashier_shift_closings(shift_id,status,closing_json,updated_by) VALUES(?,1,?,?) ON DUPLICATE KEY UPDATE closing_json=IF(status=1,VALUES(closing_json),closing_json),updated_by=IF(status=1,VALUES(updated_by),updated_by)');
    $q->execute([$shift,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
}

/** Method-specific draft breakdowns live in the existing closing JSON, not new tables.
 * These are shift declarations only, not bank settlement or cheque clearing records.
 */
function csc_tender_details(PDO $db,mixed $raw,array $methods,int $branch,array $tenders): array {
    if(!is_array($raw))csc_bad('Invalid payment entry details.');
    if(count($raw)>32)csc_bad('Too many payment methods in the closing draft.');
    $byId=array_column($methods,null,'id');
    $wallets=$db->prepare('SELECT id FROM wallet_accounts WHERE branch_id=? AND status=1');$wallets->execute([$branch]);
    $walletIds=array_fill_keys(array_map('intval',$wallets->fetchAll(PDO::FETCH_COLUMN)),true);
    $edcs=$db->prepare('SELECT id FROM swiping_machines WHERE branch_id=? AND status=1');$edcs->execute([$branch]);
    $edcIds=array_fill_keys(array_map('intval',$edcs->fetchAll(PDO::FETCH_COLUMN)),true);
    $allowed=['amount'=>1,'slips'=>1,'provider_id'=>1,'notes'=>1,'party'=>1,'bank'=>1,'reference'=>1,'date'=>1];
    $result=[];
    foreach($raw as $key=>$entries){
        $id=filter_var($key,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false||!isset($byId[(int)$id]))csc_bad('Invalid payment method details.');
        if(!is_array($entries)||count($entries)>30)csc_bad('Maximum 30 detail rows per payment method.');
        $code=strtoupper((string)$byId[$id]['code']);$detailRows=[];$sum=0.;$seenProviders=[];
        foreach($entries as $entry){
            if(!is_array($entry))csc_bad('Invalid payment detail row.');
            foreach(array_keys($entry) as $field)if(!isset($allowed[$field]))csc_bad('Unsupported payment detail field.');
            $value=csc_num($entry['amount']??'','payment detail amount',2,false);
            $r=['amount'=>$value];$sum+=(float)$value;
            foreach(['notes'=>255,'party'=>120,'bank'=>120,'reference'=>100] as $field=>$max){
                $str=trim((string)($entry[$field]??''));
                if(mb_strlen($str)>$max)csc_bad('Payment detail is too long.');
                $r[$field]=$str;
            }
            $date=(string)($entry['date']??'');
            if($date!==''){
                if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) ||
                    !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))csc_bad('Invalid cheque date.');
            }
            $r['date']=$date;
            if(in_array($code,['UPI','CARD'],true)){
                $provider=filter_var($entry['provider_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                $allowedProviders=$code==='UPI'?$walletIds:$edcIds;
                if($provider===false||!isset($allowedProviders[(int)$provider]))csc_bad('Select a configured wallet or card machine.');
                if(isset($seenProviders[(int)$provider]))csc_bad('Duplicate provider in payment details.');
                $seenProviders[(int)$provider]=true;
                $slips=filter_var($entry['slips']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
                if($slips===false)csc_bad('Enter a valid number of charge slips.');
                $r['provider_id']=(int)$provider;$r['slips']=(int)$slips;
            } elseif($code==='CHEQUE'){
                if($r['bank']===''||$r['reference']===''||$date==='')csc_bad('Cheque entries need a bank, cheque number and date.');
            } elseif(in_array($code,['BANK','NEFT','RTGS','IMPS'],true)){
                if($r['reference']==='')csc_bad('Bank transfer entries need a reference number.');
            } else csc_bad('Unsupported detailed payment method.');
            $detailRows[]=$r;
        }
        if(abs($sum-(float)($tenders[$id]??0))>0.01)csc_bad('Payment rows do not match declared amount for '.$byId[$id]['name'].'.');
        $result[$id]=$detailRows;
    }
    return $result;
}

function csc_inputs(mixed $readings,mixed $tenders,mixed $notes,array $guns,array $methods): array {
    if(!is_array($readings)||!is_array($tenders))csc_bad('Invalid readings or payment collection details.');
    $allowed=array_column($guns,null,'assignment_id');$res=[];
    foreach($readings as $k=>$value){$id=filter_var($k,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id||!isset($allowed[$id]))csc_bad('Invalid assigned gun.');
        if(!is_array($value))csc_bad('Invalid meter details.');
        $closing=($value['closing']??'')==='?'?'':$value['closing']??'';
        $test=csc_num($value['testing']??'0','testing litres',3);
        $res[$id]=['closing'=>$closing===''?'':csc_num($closing,'closing meter',3),'testing'=>$test];
    }
    $byMethod=array_column($methods,null,'id');$pay=[];
    foreach($tenders as $k=>$v){$id=filter_var($k,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id||!isset($byMethod[$id]))csc_bad('Invalid payment method.');$pay[$id]=csc_num($v,'declared payment amount');}
    $text=trim((string)$notes);if(mb_strlen($text)>1000)csc_bad('Notes are too long.');
    return [$res,$pay,$text];
}
/** Calculate meter-based fuel revenue by rate segment. Never assign an unverified rate silently. */
function csc_fuel(array $guns,array $readings,bool $strict): array {
    $lines=[];$total=0;$litres=0;$errors=[];
    foreach($guns as $g){$id=$g['assignment_id'];$row=$readings[$id]??null;
        $open=(float)$g['opening'];$end=$row&&$row['closing']!==''?(float)$row['closing']:(float)($g['closing']??$open);
        $test=$row?(float)$row['testing']:0.;$label=$g['name'];$amount=0.;$warning='';
        if(!empty($g['has_reset']))$warning=$label.': a meter reset needs manual reconciliation.';
        elseif($strict&&(!$row||$row['closing']===''))$warning=$label.': enter the closing reading.';
        elseif($end+0.00001<$open)$warning=$label.': closing must not be below opening.';
        elseif($test>$end-$open+0.00001)$warning=$label.': testing exceeds meter movement.';
        else {
            $prev=$open;$rate=$g['starting_rate'];$missing=false;
            foreach($g['changes'] as $evt){$meter=(float)$evt['meter'];
                if($meter<$open-0.00001||$meter>$end+0.00001)continue;
                if($meter<$prev-0.00001){$missing=true;break;}
                if($meter>$prev+0.00001){if($rate===null){$missing=true;break;}$amount+=($meter-$prev)*$rate;}
                $prev=$meter;$rate=$evt['rate'];
            }
            if(!$missing&&$end>$prev+0.00001){if($rate===null)$missing=true;else $amount+=($end-$prev)*$rate;}
            // Testing is non-sold metered quantity, deducted at last effective rate.
            // A shift with rate changes + testing is flagged for manual confirmation.
            if($test>0 && $rate!==null)$amount-=$test*$rate;
            elseif($test>0)$missing=true;
            if($missing)$warning=$label.': no verifiable fuel price for part of this duty.';
            if($test>0&&count($g['changes'])>0)$warning=$label.': testing allocation across changed rates needs review.';
        }
        if($warning!=='')$errors[]=$warning;
        $net=max(0.,$end-$open-$test);$amount=max(0.,round($amount,2));
        $lines[]=['assignment_id'=>$id,'name'=>$label,'fuel'=>$g['fuel'],'opening'=>$open,'closing'=>$end,'testing'=>$test,'litres'=>$net,
                  'amount'=>$warning===''?$amount:null,'warning'=>$warning];
        $litres+=$net;if($warning==='')$total+=$amount;
    }
    return ['rows'=>$lines,'total'=>round($total,2),'litres'=>round($litres,3),'errors'=>$errors];
}
function csc_finances(PDO $db,array $shift,array $guns): array {
    $id=(int)$shift['id'];$branch=(int)$shift['branch_id'];
    $saved=csc_saved($db,$id);$events=$saved['adjustments'];
    $adjust=[];$sums=['office_given'=>0.,'cashier_expense'=>0.,'advance_returned'=>0.];$cashHandovers=0.;
    $methodQuery=$db->prepare('SELECT method_name FROM payment_methods WHERE id=?');
    $checkExpense=$db->prepare('SELECT amount FROM expenses WHERE id=? AND branch_id=? AND employee_shift_id=? AND status=1');
    $checkCash=$db->prepare('SELECT amount FROM employee_cash_entries WHERE id=? AND employee_shift_id=? AND entry_type=?');
    foreach($events as $event){
        if(!is_array($event))continue;
        $kind=(string)($event['adjustment_kind']??'');$entryId=(int)($event['entry_id']??0);
        if($kind==='cashier_expense'){$checkExpense->execute([$entryId,$branch,$id]);$amount=$checkExpense->fetchColumn();}
        elseif(in_array($kind,['office_given','advance_returned','cash_handover'],true)){
            $entryType=['office_given'=>6,'advance_returned'=>7,'cash_handover'=>2][$kind];
            $checkCash->execute([$entryId,$id,$entryType]);$amount=$checkCash->fetchColumn();
        }else continue;
        if($amount===false)continue;
        $amount=(float)$amount;
        if(isset($sums[$kind]))$sums[$kind]+=$amount;
        if($kind==='cash_handover')$cashHandovers+=$amount;
        $methodName='';if(!empty($event['payment_method_id'])){$methodQuery->execute([(int)$event['payment_method_id']]);$methodName=(string)$methodQuery->fetchColumn();}
        $adjust[]=['id'=>$entryId,'adjustment_kind'=>$kind,'amount'=>$amount,'reference_no'=>$event['reference_no']??null,'notes'=>$event['notes']??null,'method_name'=>$methodName,'created_at'=>$event['created_at']??'', 'transaction_date'=>$event['transaction_date']??null, 'expense_type'=>$event['expense_type']??null, 'recorded_by'=>$event['created_by']??null];
    }
    $q=$db->prepare('SELECT COALESCE(SUM(ROUND(ii.quantity*ii.rate,2)),0) AS value,COALESCE(SUM(ii.quantity),0) AS qty FROM indent_issues ii JOIN gun_assignments ga ON ga.id=ii.assignment_id WHERE ga.employee_shift_id=? AND ii.status=1');
    $q->execute([$id]);$credit=$q->fetch(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT ii.issue_no,ii.quantity,ii.rate,ROUND(ii.quantity*ii.rate,2) AS amount,ii.issued_at,g.gun_code FROM indent_issues ii JOIN gun_assignments ga ON ga.id=ii.assignment_id JOIN fuel_guns g ON g.id=ga.gun_id WHERE ga.employee_shift_id=? AND ii.status=1 ORDER BY ii.id');
    $q->execute([$id]);$creditIssues=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT COALESCE(SUM(grand_total),0) FROM lube_sales WHERE branch_id=? AND employee_shift_id=?');
    $q->execute([$branch,$id]);$lube=(float)$q->fetchColumn();
    $q=$db->prepare('SELECT COALESCE(SUM(amount),0) FROM collections WHERE branch_id=? AND employee_shift_id=? AND status=1');
    $q->execute([$branch,$id]);$collections=(float)$q->fetchColumn();
    $q=$db->prepare('SELECT p.name AS product_name,s.sale_ref,sl.sold_qty,sl.selling_rate,sl.line_total,sl.payment_mode FROM lube_sales s JOIN lube_sale_lines sl ON sl.sale_id=s.id JOIN lube_products p ON p.id=sl.product_id WHERE s.branch_id=? AND s.employee_shift_id=? ORDER BY s.id,sl.id');
    $q->execute([$branch,$id]);$lubeLines=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare("SELECT 'lube_sale' AS source_kind,id AS source_id,sale_ref AS ref,grand_total AS amount FROM lube_sales WHERE branch_id=? AND employee_shift_id=?");
    $q->execute([$branch,$id]);$sources=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare("SELECT 'collection' AS source_kind,id AS source_id,receipt_no AS ref,amount FROM collections WHERE branch_id=? AND employee_shift_id=? AND status=1");
    $q->execute([$branch,$id]);$sources=array_merge($sources,$q->fetchAll(PDO::FETCH_ASSOC));
    return ['credit_issued'=>round((float)$credit['value'],2),'credit_litres'=>round((float)$credit['qty'],3),
        'lube_sales'=>round($lube,2),'credit_collections'=>round($collections,2),'cash_handovers'=>round($cashHandovers,2),
        'adjustments'=>$adjust,'adjustment_sums'=>$sums,'sources'=>$sources,'credit_issues'=>$creditIssues,'lube_lines'=>$lubeLines];
}

function csc_detail(PDO $db,array $shift,int $branch,int $company,array $methods): array {
    $shift['branch_id']=$branch;$id=(int)$shift['id'];$guns=csc_guns($db,$id,$branch);$saved=csc_saved($db,$id);
    $q=$db->prepare('SELECT id,name,staff_type FROM employees WHERE branch_id=? AND status=1 AND id<>? AND staff_type IN (1,2,3) ORDER BY name,id');
    $q->execute([$branch,(int)$shift['employee_id']]);$recipients=$q->fetchAll(PDO::FETCH_ASSOC);
    $financial=csc_finances($db,$shift,$guns);$fuel=csc_fuel($guns,$saved['readings'],false);
    $expected=round($fuel['total']-$financial['credit_issued']+$financial['lube_sales']+$financial['credit_collections']+
        $financial['adjustment_sums']['office_given']-$financial['adjustment_sums']['cashier_expense']-$financial['adjustment_sums']['advance_returned'],2);
    $declared=0.;foreach($saved['tenders'] as $v)$declared+=(float)$v;
    $closed=csc_closing_row($db,$id);
    if($closed && (int)$closed['status']!==2)$closed=null;
    $expQ=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='office_expense_types_v1' LIMIT 1");
    $expQ->execute([$branch]);$expJson=$expQ->fetchColumn();$expObj=is_string($expJson)?json_decode($expJson,true):null;
    $expenseTypes=is_array($expObj)&&is_array($expObj['types']??null)?$expObj['types']:[];
    $optEmployee=$db->prepare('SELECT e.id,e.name,e.mobile,EXISTS(SELECT 1 FROM employee_attendance a WHERE a.employee_id=e.id AND a.branch_id=e.branch_id AND a.record_kind=2 AND a.attendance_status=1 AND a.attendance_date=?) AS present_today FROM employees e WHERE e.branch_id=? AND e.status=1 ORDER BY e.name,e.id');
    $optEmployee->execute([$shift['business_date'],$branch]);$employeeOptions=$optEmployee->fetchAll(PDO::FETCH_ASSOC);
    $optWork=$db->prepare('SELECT id,shift_name FROM work_shifts WHERE branch_id=? AND status=1 ORDER BY id');$optWork->execute([$branch]);$workOptions=$optWork->fetchAll(PDO::FETCH_ASSOC);
    $walletQ=$db->prepare('SELECT id,wallet_name AS name,provider_name FROM wallet_accounts WHERE branch_id=? AND status=1 ORDER BY wallet_name,id');
    $walletQ->execute([$branch]);$walletAccounts=$walletQ->fetchAll(PDO::FETCH_ASSOC);
    $edcQ=$db->prepare('SELECT id,machine_name AS name,provider_name,terminal_id FROM swiping_machines WHERE branch_id=? AND status=1 ORDER BY machine_name,id');
    $edcQ->execute([$branch]);$edcMachines=$edcQ->fetchAll(PDO::FETCH_ASSOC);
    return ['wallet_accounts'=>$walletAccounts,'edc_machines'=>$edcMachines,'expense_types'=>$expenseTypes,'shift'=>['ref'=>encryptReference('employee-shift',$id),'name'=>$shift['cashier'],'mobile'=>$shift['mobile'],'code'=>$shift['employee_code'],
        'shift_name'=>$shift['shift_name'],'work_shift_id'=>(int)$shift['work_shift_id'],'date'=>$shift['business_date'],'started_at'=>$shift['started_at'],'ended_at'=>$shift['ended_at'],
        'status'=>(int)$shift['status'],'employee_id'=>(int)$shift['employee_id'],
        'avatar'=>csc_avatar($shift['media_files']??null)],
        'edit_options'=>['cashiers'=>$employeeOptions,'shifts'=>$workOptions],'guns'=>$guns,'saved'=>$saved,'fuel'=>$fuel,'finances'=>$financial,'methods'=>$methods,'handover_recipients'=>$recipients,
        'expected'=>round($expected,2),'declared'=>round($declared,2),'difference'=>round($declared-$expected,2),
        'closed'=>$closed?:null];
}
function csc_methods(PDO $db,int $company): array {
    $q=$db->prepare('SELECT id,method_code,method_name,requires_reference FROM payment_methods WHERE status=1 AND (company_id=? OR company_id IS NULL) ORDER BY id');$q->execute([$company]);
    return array_map(static fn($r)=>['id'=>(int)$r['id'],'code'=>$r['method_code'],'name'=>$r['method_name'],'requires_reference'=>(int)$r['requires_reference']],$q->fetchAll(PDO::FETCH_ASSOC));
}
function csc_audit(array $access,int $branch,int $company,int $action,array $detail): void {
    audit_log((int)$access['user']['id'],$action,['branch_id'=>$branch,'company_id'=>$company,'menu_id'=>(int)$access['menu']['id'],'new_data'=>$detail]);
}
$method=request_method();$input=$method==='POST'?request_data():$_GET;$op=(string)($input['operation']??'detail');
$action=$method==='GET'?ACTION_VIEW:match($op){'save_draft'=>ACTION_UPDATE,'add_adjustment'=>ACTION_UPDATE,'add_adjustments_batch'=>ACTION_UPDATE,'link_source'=>ACTION_UPDATE,'edit_duty'=>ACTION_UPDATE,'update_duty_details'=>ACTION_UPDATE,'update_mobile'=>ACTION_UPDATE,'finalize'=>ACTION_FINALIZE,default=>0};
if(!$action)json_error('Unsupported operation.',422);
$access=require_permission('cashiers-on-duty.php',$action);
try{
    $db=db();[$branch,$company]=csc_scope($db,$access['user']);$actor=(int)$access['user']['id'];
    $id=csc_shift_id($input);$methods=csc_methods($db,$company);
    if($method==='GET'){
        $shift=csc_shift($db,$id,$branch);$detail=csc_detail($db,$shift,$branch,$company,$methods);
        $mayEdit=(int)$shift['status']===1 && $shift['ended_at']===null && (int)$shift['day_status']===1;
        $detail['header_editable']=$mayEdit;
        $identityEditable=$mayEdit;
        if($mayEdit){try{csc_require_unposted_duty($db,$id);}catch(RuntimeException $e){$identityEditable=false;}}
        $detail['identity_editable']=$identityEditable;
        $formMenu=$db->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');$formMenu->execute(['employee-form.php']);$formRow=$formMenu->fetch(PDO::FETCH_ASSOC);
        $detail['can_edit_mobile']=$formRow && in_array(ACTION_UPDATE,effective_actions_for_menu($access['user'],$formRow),true);
        $detail['allowed_actions']=array_map('intval',$access['actions']);json_success('Shift details loaded.',$detail);
    }
    if($op==='update_mobile')require_permission('employee-form.php',ACTION_UPDATE);
    $db->beginTransaction();$shift=csc_shift($db,$id,$branch,true);csc_active($shift);
    $closed=csc_closing_row($db,$id,true);
    if($op==='edit_duty' || $op==='update_duty_details'){
        $result=$op==='update_duty_details'?csc_change_duty_details($db,$input,$shift,$branch,$access,$company):csc_change_duty($db,$input,$shift,$branch,$access,$company);
        $db->commit();json_success(!empty($result['unchanged'])?'No changes needed.':'Duty details updated.',$result);
    }
    if($op==='update_mobile'){
        $phone=trim((string)($input['mobile']??''));
        if($phone!==''&&!preg_match('/^[6-9][0-9]{9}$/D',$phone))csc_bad('Enter a valid 10-digit Indian mobile number.');
        $q=$db->prepare('UPDATE employees SET mobile=?,updated_at=NOW() WHERE id=? AND branch_id=? AND status=1');
        $q->execute([$phone,(int)$shift['employee_id'],$branch]);
        csc_audit($access,$branch,$company,ACTION_UPDATE,['operation'=>'edit_cashier_mobile','employee_id'=>(int)$shift['employee_id'],'old_mobile'=>$shift['mobile'],'new_mobile'=>$phone]);
        $db->commit();json_success('Cashier mobile updated.');
    }
    if($closed && (int)$closed['status']===2)csc_bad('This duty is already finalized.',409);
    if($op==='save_draft'){
        $guns=csc_guns($db,$id,$branch);[$readings,$tenders,$note]=csc_inputs($input['readings']??[],$input['tenders']??[],$input['notes']??'',$guns,$methods);
        $draft=csc_saved($db,$id);$draft['readings']=$readings;$draft['tenders']=$tenders;$draft['notes']=$note;
        $draft['tender_details']=csc_tender_details($db,$input['tender_details']??$draft['tender_details']??[],$methods,$branch,$tenders);
        csc_store_draft($db,$id,$draft,$actor);$db->commit();json_success('Closing draft saved.');
    }
    if($op==='add_adjustment' || $op==='add_adjustments_batch'){
        // This uses existing financial tables. Each group is atomic and idempotent.
        $entries=$op==='add_adjustment'?[$input]:($input['entries']??null);
        if(!is_array($entries)||count($entries)<1||count($entries)>20)csc_bad('Submit 1 to 20 entries at a time.');
        $methodsById=array_column($methods,null,'id');
        $draft=csc_saved($db,$id);
        $existing=[];
        foreach($draft['adjustments'] as $old)if(is_array($old)&&isset($old['token']))$existing[(string)$old['token']]=true;
        $used=[];$prepared=[];
        $typesStmt=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='office_expense_types_v1' LIMIT 1");
        $typesStmt->execute([$branch]);$typesJson=$typesStmt->fetchColumn();
        $typesData=is_string($typesJson)?json_decode($typesJson,true):null;$types=[];
        if(is_array($typesData)&&is_array($typesData['types']??null))foreach($typesData['types'] as $type){
            if(is_array($type)&&isset($type['id'],$type['name']))$types[(int)$type['id']]=trim((string)$type['name']);
        }
        foreach($entries as $entry){
            if(!is_array($entry))csc_bad('Invalid transaction row.');
            $kind=(string)($entry['kind']??'');
            if(!in_array($kind,['office_given','cashier_expense','advance_returned','cash_handover'],true))csc_bad('Invalid entry type.');
            $amount=csc_num($entry['amount']??'','amount',2,false);
            $token=(string)($entry['request_token']??'');
            if(!preg_match('/^[a-f0-9]{32}$/D',$token))csc_bad('Invalid transaction token.');
            if(isset($used[$token]))csc_bad('Duplicate transaction token in this request.');$used[$token]=true;
            if(isset($existing[$token]))continue; // original entry already committed
            $note=trim((string)($entry['notes']??''));if(mb_strlen($note)>255)csc_bad('Notes must be 255 characters or less.');
            $ref=trim((string)($entry['reference_no']??''));if(mb_strlen($ref)>100)csc_bad('Reference must be 100 characters or less.');
            $pm=(int)($entry['payment_method_id']??0);
            if(!isset($methodsById[$pm]))csc_bad('Select a configured payment method.');
            if($methodsById[$pm]['requires_reference'] && $ref==='')csc_bad('Payment reference is required.');
            $receiver=null;
            if($kind==='cash_handover'){
                if($methodsById[$pm]['code']!=='CASH')csc_bad('Cash received by office requires the Cash payment method.');
                $receiver=(int)($entry['received_by']??0);
                $q=$db->prepare('SELECT id FROM employees WHERE id=? AND branch_id=? AND status=1 AND staff_type IN (1,2,3) AND id<>?');
                $q->execute([$receiver,$branch,(int)$shift['employee_id']]);
                if(!$q->fetchColumn())csc_bad('Select a valid receiving manager or supervisor.');
            }
            $transactionDate=trim((string)($entry['transaction_date']??''));
            if($transactionDate!==''){
                if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$transactionDate) || !checkdate((int)substr($transactionDate,5,2),(int)substr($transactionDate,8,2),(int)substr($transactionDate,0,4)))csc_bad('Invalid transaction date.');
                $nowDay=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d');
                if($transactionDate<substr((string)$shift['started_at'],0,10) || $transactionDate>$nowDay)csc_bad('Transaction date must be within the duty period.');
            }
            $typeName=null;
            if($kind==='cashier_expense'){
                $typeId=filter_var($entry['expense_type_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if($typeId===false || !isset($types[(int)$typeId]))csc_bad('Select a valid expense type from the Office Expenses master.');
                $typeName=$types[(int)$typeId];
                if($typeName==='' || mb_strlen($typeName)>120)csc_bad('Invalid saved expense category.');
            }
            $prepared[]=['kind'=>$kind,'amount'=>$amount,'token'=>$token,'note'=>$note,'ref'=>$ref,'payment_method_id'=>$pm,'received_by'=>$receiver,'transaction_date'=>$transactionDate,'expense_type'=>$typeName];
        }
        $insertExpense=$db->prepare('INSERT INTO expenses(branch_id,operational_day_id,expense_date,description,amount,status,employee_shift_id) VALUES(?,?,NOW(),?,?,1,?)');
        $insertPay=$db->prepare('INSERT INTO payment_allocations(expense_id,payment_method_id,amount,reference_no,reference_date,clearing_status) VALUES(?,?,?,?,?,2)');
        $insertCash=$db->prepare('INSERT INTO employee_cash_entries(employee_shift_id,entry_type,amount,recorded_at,received_by) VALUES(?,?,?,NOW(),?)');
        foreach($prepared as $row){
            if($row['kind']==='cashier_expense'){
                $description=$row['expense_type'].($row['note']!==''?' – '.$row['note']:'');
                if(mb_strlen($description)>255)csc_bad('Expense description exceeds 255 characters.');
                $insertExpense->execute([$branch,(int)$shift['operational_day_id'],$description,$row['amount'],$id]);
                $entryId=(int)$db->lastInsertId();
                $insertPay->execute([$entryId,$row['payment_method_id'],$row['amount'],$row['ref']?:null,$shift['business_date']]);
            }else{
                $type=['office_given'=>6,'advance_returned'=>7,'cash_handover'=>2][$row['kind']];
                $insertCash->execute([$id,$type,$row['amount'],$row['received_by']]);$entryId=(int)$db->lastInsertId();
            }
            $draft['adjustments'][]=['token'=>$row['token'],'adjustment_kind'=>$row['kind'],'entry_id'=>$entryId,'amount'=>$row['amount'],
                'payment_method_id'=>$row['payment_method_id'],'reference_no'=>$row['ref'],'notes'=>$row['note'],
                'transaction_date'=>$row['transaction_date']?:date('Y-m-d'),'expense_type'=>$row['expense_type'],
                'created_by'=>$actor,'created_at'=>date('Y-m-d H:i:s')];
        }
        if($prepared){
            csc_store_draft($db,$id,$draft,$actor);
            csc_audit($access,$branch,$company,ACTION_UPDATE,['operation'=>'shift_adjustments','shift_id'=>$id,'count'=>count($prepared),
                'types'=>array_column($prepared,'kind')]);
        }
        $db->commit();json_success($prepared?count($prepared).' shift entry/entries saved.':'Entries were already saved (safe retry).',['saved'=>count($prepared)]);
    }
    if($op==='link_source'){
        $kind=(string)($input['kind']??'');$sourceId=filter_var($input['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$sourceId||!in_array($kind,['collection','lube_sale'],true))csc_bad('Invalid source transaction.');
        if($kind==='collection'){
            $q=$db->prepare('SELECT id,employee_shift_id FROM collections WHERE id=? AND branch_id=? AND received_by=? AND status=1 AND received_at>=? AND received_at<=NOW() FOR UPDATE');
            $q->execute([$sourceId,$branch,(int)$shift['employee_id'],$shift['started_at']]);
            $table='collections';
        }else{
            $q=$db->prepare('SELECT id,employee_shift_id FROM lube_sales WHERE id=? AND branch_id=? AND created_by=? AND created_at>=? AND created_at<=NOW() FOR UPDATE');
            $q->execute([$sourceId,$branch,$actor,$shift['started_at']]);$table='lube_sales';
        }
        $source=$q->fetch(PDO::FETCH_ASSOC);if(!$source)csc_bad('This transaction is not eligible for this shift.',409);
        if($source['employee_shift_id']!==null){
            if((int)$source['employee_shift_id']!==$id)csc_bad('Transaction already belongs to another shift.',409);
            $db->commit();json_success('Transaction already linked.');
        }
        $q=$db->prepare('UPDATE '.$table.' SET employee_shift_id=? WHERE id=? AND employee_shift_id IS NULL');$q->execute([$id,$sourceId]);
        if($q->rowCount()!==1)csc_bad('Transaction changed. Reload and retry.',409);
        csc_audit($access,$branch,$company,ACTION_UPDATE,['operation'=>'link_shift_transaction','shift_id'=>$id,'kind'=>$kind,'source_id'=>$sourceId]);
        $db->commit();json_success('Transaction linked to this duty.');
    }
    if($op==='finalize'){
        $guns=csc_guns($db,$id,$branch);if(!$guns)csc_bad('No assigned guns.');
        foreach($guns as $gun)if(!$gun['active'])csc_bad('One gun is already handed over. Refresh.',409);
        [$readings,$tenders,$note]=csc_inputs($input['readings']??[],$input['tenders']??[],$input['notes']??'',$guns,$methods);
        $fuel=csc_fuel($guns,$readings,true);if($fuel['errors'])csc_bad(implode(' ',$fuel['errors']),409);
        $shift['branch_id']=$branch;$money=csc_finances($db,$shift,$guns);
        $expected=round($fuel['total']-$money['credit_issued']+$money['lube_sales']+$money['credit_collections']+$money['adjustment_sums']['office_given']-$money['adjustment_sums']['cashier_expense']-$money['adjustment_sums']['advance_returned'],2);
        if($expected<-0.01)csc_bad('Accountable amount is negative. Check transaction links and readings.',409);
        if(!$tenders)csc_bad('Enter the actual amounts received per payment method.');
        $declared=round(array_sum(array_map('floatval',$tenders)),2);
        $cashDeclared=0.;$byMethod=array_column($methods,null,'id');foreach($tenders as $methodId=>$value){if(($byMethod[$methodId]['code']??'')==='CASH')$cashDeclared+=(float)$value;}
        if($money['cash_handovers']>$cashDeclared+0.01)csc_bad('Cash handed over exceeds declared cash. Cash declaration includes handovers.',409);
        $difference=round($declared-$expected,2);
        if(abs($difference)>0.009 && ($input['confirm_difference']??false)!==true)csc_bad('Shortage or excess needs explicit confirmation.',409);
        $last=$db->prepare('SELECT meter_value FROM gun_readings WHERE assignment_id=? AND reading_type=4 ORDER BY read_at DESC,id DESC LIMIT 1');
        $update=$db->prepare('UPDATE gun_assignments SET closing_meter_value=?,ended_at=NOW(),status=2 WHERE id=? AND status=1 AND ended_at IS NULL');
        foreach($guns as $gun){
            $value=$readings[$gun['assignment_id']]['closing'];$last->execute([$gun['assignment_id']]);$boundary=$last->fetchColumn();
            if($boundary!==false && (float)$value+0.00001<(float)$boundary)csc_bad($gun['name'].' closing is below the latest rate-change reading.',409);
            $update->execute([$value,$gun['assignment_id']]);if($update->rowCount()!==1)csc_bad('Gun assignment changed. Refresh.',409);
        }
        $end=$db->prepare('UPDATE employee_shifts SET status=2,ended_at=NOW() WHERE id=? AND status=1 AND ended_at IS NULL');$end->execute([$id]);
        if($end->rowCount()!==1)csc_bad('Shift changed. Refresh.',409);
        $draft=csc_saved($db,$id);$draft['readings']=$readings;$draft['tenders']=$tenders;$draft['notes']=$note;
        $draft['tender_details']=csc_tender_details($db,$input['tender_details']??$draft['tender_details']??[],$methods,$branch,$tenders);
        $draft['summary']=['fuel'=>$fuel,'financial'=>$money,'expected'=>$expected,'declared'=>$declared,'difference'=>$difference];
        csc_store_draft($db,$id,$draft,$actor);
        $byId=array_column($methods,null,'id');
        $insert=$db->prepare('INSERT INTO employee_cash_entries(employee_shift_id,entry_type,amount,recorded_at,received_by) VALUES(?,?,?,NOW(),NULL)');
        foreach($tenders as $methodId=>$amount){if((float)$amount<=0)continue;
            $code=$byId[$methodId]['code']??'OTHER';$entryType=match($code){'CASH'=>1,'UPI'=>3,'CARD'=>4,default=>5};
            $insert->execute([$id,$entryType,$amount]);
        }
        $q=$db->prepare('UPDATE cashier_shift_closings SET status=2,closing_json=?,expected_amount=?,declared_amount=?,difference_amount=?,notes=?,closed_by=?,closed_at=NOW(),updated_by=? WHERE shift_id=? AND status=1');
        $q->execute([json_encode($draft,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$expected,$declared,$difference,$note,$actor,$actor,$id]);
        if($q->rowCount()!==1)csc_bad('Closing was already submitted.',409);
        csc_audit($access,$branch,$company,ACTION_FINALIZE,['operation'=>'reconciled_close','shift_id'=>$id,'expected'=>$expected,'declared'=>$declared,'difference'=>$difference]);
        $db->commit();json_success('Cashier shift reconciled and closed.',['expected'=>$expected,'declared'=>$declared,'difference'=>$difference]);
    }
    csc_bad('Unknown operation.');

}catch(Throwable $e){if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<600)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Cashier Shift Closing: '.$e->getMessage());json_error('Shift closing failed. Check server logs and database migration.',500);
}
