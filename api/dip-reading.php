<?php
/** Fuel Station ERP | Tank Dip Status and litre reconciliation.
 * One append-only tank_dip_events table for litre measurements/adjustment receipts.
 * Existing tank_dip_readings.dip_mm remains millimetres; never overload that field.
 * Purchases, meter readings, and stock adjustments are read from their original ledgers.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function dip_fail(string $message,int $status=422): never {throw new RuntimeException($message,$status);}
function dip_date(mixed $value): string {
    if (!is_string($value)) dip_fail('Choose a valid DSR date.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if (!$d || $d->format('Y-m-d')!==$value || $value>'2100-01-01' || $value<'2000-01-01') dip_fail('Invalid DSR date.');
    if ($value>date('Y-m-d')) dip_fail('Future DSR dates cannot be processed.');
    return $value;
}
function dip_qty(mixed $raw,string $label,bool $positive=false): string {
    if (!is_string($raw) && !is_int($raw) && !is_float($raw)) dip_fail('Enter '.$label.'.');
    $s=trim((string)$raw);
    if (!preg_match('/^(?:0|[1-9]\d{0,9})(?:\.\d{1,3})?$/D',$s)) dip_fail($label.' must be a non-negative number with up to 3 decimal places.');
    [$whole,$fraction]=array_pad(explode('.',$s,2),2,'');
    if ($positive && (int)$whole===0 && (int)$fraction===0) dip_fail($label.' must be greater than zero.');
    return (string)(int)$whole.'.'.str_pad($fraction,3,'0');
}
function dip_token(mixed $value): string {
    if (!is_string($value) || !preg_match('/^[a-zA-Z0-9-]{16,80}$/D',$value)) dip_fail('Request token is missing. Refresh and retry.');
    return $value;
}
function dip_scope(PDO $db,array $user,bool $lock=false): array {
    if ((int)($user['role_type']??0)===2) dip_fail('Use a branch login for Dip Reading.',403);
    $branch=(int)($user['branch_id']??0);
    if (!$branch) dip_fail('Your user has no active branch.',403);
    $q=$db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r) dip_fail('Branch or company is inactive.',403);
    return [(int)$r['id'],(int)$r['company_id']];
}
function dip_day(PDO $db,int $branch,string $date,bool $lock=false): array {
    $q=$db->prepare('SELECT id, status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch,$date]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r) return ['id'=>0,'status'=>0];
    return ['id'=>(int)$r['id'],'status'=>(int)$r['status']];
}
function dip_schema(PDO $db): void {
    $q=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tank_dip_events'");
    if (!$q->fetchColumn()) dip_fail('Dip Reading needs sql/11_tank_dip_events.sql. Back up your database and import it first.',409);
}
function dip_staff(PDO $db,int $branch): array {
    $q=$db->prepare('SELECT id,name,staff_type FROM employees WHERE branch_id=? AND status=1 ORDER BY name,id');
    $q->execute([$branch]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function dip_tanks(PDO $db,int $branch,int $company): array {
    $q=$db->prepare('SELECT t.id,t.tank_code,t.capacity_litres,t.opening_litres,t.fuel_type_id,f.name AS fuel_name,f.fuel_category FROM fuel_tanks t JOIN fuel_types f ON f.id=t.fuel_type_id AND f.company_id=? WHERE t.branch_id=? AND t.status=1 ORDER BY f.name,t.tank_code,t.id');
    $q->execute([$company,$branch]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function dip_events(PDO $db,int $dayId): array {
    if (!$dayId) return [];
    $q=$db->prepare('SELECT id,tank_id,event_type,quantity,staff_id,recorded_by,movement_id,reason FROM tank_dip_events WHERE operational_day_id=? AND event_type IN(1,2) ORDER BY id DESC');
    $q->execute([$dayId]);$out=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $key=(int)$e['tank_id'];$type=(int)$e['event_type'];
        if (!isset($out[$key][$type])) $out[$key][$type]=$e;
    }
    return $out;
}
function dip_purchases(PDO $db,int $branch,string $date): array {
    $q=$db->prepare('SELECT pi.tank_id,COALESCE(SUM(pi.quantity),0) AS litres FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id WHERE p.branch_id=? AND p.status=2 AND pi.item_type=1 AND pi.tank_id IS NOT NULL AND COALESCE(DATE(pi.received_at),p.invoice_date)=? GROUP BY pi.tank_id');
    $q->execute([$branch,$date]);$out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$out[(int)$r['tank_id']]=(float)$r['litres'];
    return $out;
}
function dip_movements(PDO $db,int $dayId): array {
    if (!$dayId)return [];
    $q=$db->prepare('SELECT tank_id,movement_type,SUM(quantity) AS litres FROM fuel_stock_movements WHERE operational_day_id=? GROUP BY tank_id,movement_type');
    $q->execute([$dayId]);$out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$out[(int)$r['tank_id']][(int)$r['movement_type']]=(float)$r['litres'];
    return $out;
}
/** Cumulative meter net = max(0, closing - opening - testing). Testing is from saved finalized shift JSON.
 * Mapping uses the time of gun assignment, never the current mapping for old shifts.
 */
function dip_guns(PDO $db,int $branch,int $dayId): array {
    if (!$dayId)return ['by_tank'=>[],'unmapped'=>[],'pending'=>0,'invalid'=>[]];
    $q=$db->prepare('SELECT ga.id,ga.gun_id,ga.started_at,ga.opening_meter_value,ga.closing_meter_value,ga.status AS assignment_status,
        g.gun_code,g.fuel_type_id,csc.status AS closing_status,csc.closing_json
      FROM gun_assignments ga JOIN employee_shifts es ON es.id=ga.employee_shift_id
      JOIN fuel_guns g ON g.id=ga.gun_id AND g.branch_id=?
      LEFT JOIN cashier_shift_closings csc ON csc.shift_id=es.id
      WHERE es.operational_day_id=? ORDER BY g.gun_code,ga.started_at,ga.id');
    $q->execute([$branch,$dayId]);$by=[];$unmapped=[];$invalid=[];$pending=0;
    $map=$db->prepare('SELECT m.tank_id FROM fuel_gun_tank_mapping m JOIN fuel_tanks t ON t.id=m.tank_id AND t.branch_id=? WHERE m.gun_id=? AND m.started_at<=? AND (m.ended_at IS NULL OR m.ended_at>=?) ORDER BY m.started_at DESC,m.id DESC LIMIT 1');
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $g){
        $aid=(int)$g['id'];$map->execute([$branch,$g['gun_id'],$g['started_at'],$g['started_at']]);$tankId=(int)($map->fetchColumn()?:0);
        $closed=(int)$g['closing_status']===2 && $g['closing_meter_value']!==null && $g['opening_meter_value']!==null;
        $saved=json_decode((string)($g['closing_json']??''),true);
        $test=$closed?max(0.,(float)($saved['readings'][$aid]['testing']??0)):0.;
        $gross=$closed?erp_calc_meter_volume((float)$g['opening_meter_value'],(float)$g['closing_meter_value']):0.;
        $good=$closed && $gross>=0 && $gross+0.00001>=$test;
        $line=['assignment_id'=>$aid,'gun_code'=>$g['gun_code'],'fuel_type_id'=>(int)$g['fuel_type_id'],'tank_id'=>$tankId,'opening'=>$g['opening_meter_value'],'closing'=>$g['closing_meter_value'],'gross'=>round($gross,3),'testing'=>round($test,3),'sold'=>$good?erp_calc_net_litres($gross,$test):0.,'posted'=>$good];
        if(!$tankId){$unmapped[]=$line;continue;}
        if(!isset($by[$tankId]))$by[$tankId]=['gross'=>0.,'testing'=>0.,'sold'=>0.,'rows'=>[],'pending'=>0];
        if(!$good){$by[$tankId]['pending']++;$pending++;if($closed)$invalid[]=$g['gun_code'].' has invalid totaliser/test quantities.';}
        else {foreach(['gross','testing','sold'] as $k)$by[$tankId][$k]+=$line[$k];}
        $by[$tankId]['rows'][]=$line;
    }
    return ['by_tank'=>$by,'unmapped'=>$unmapped,'pending'=>$pending,'invalid'=>$invalid];
}
function dip_previous(PDO $db,int $branch,int $tankId,string $date): ?array {
    $q=$db->prepare('SELECT e.quantity,d.business_date FROM tank_dip_events e JOIN operational_days d ON d.id=e.operational_day_id
     WHERE d.branch_id=? AND e.tank_id=? AND e.event_type=2 AND d.business_date<? ORDER BY d.business_date DESC,e.id DESC LIMIT 1');
    $q->execute([$branch,$tankId,$date]);$r=$q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
function dip_report(PDO $db,int $branch,int $company,string $date): array {
    $day=dip_day($db,$branch,$date);$id=$day['id'];$events=dip_events($db,$id);
    $tanks=dip_tanks($db,$branch,$company);$purchases=dip_purchases($db,$branch,$date);
    $moves=dip_movements($db,$id);$guns=dip_guns($db,$branch,$id);
    $rows=[];$groups=[];$warnings=[];
    foreach($tanks as $t){
        $tid=(int)$t['id'];$cap=(float)$t['capacity_litres'];$todayOpen=$events[$tid][1]['quantity']??null;$close=$events[$tid][2]['quantity']??null;
        $prior=dip_previous($db,$branch,$tid,$date);
        // Only auto-carry last calendar day's actual closing; never silently skip unmeasured days.
        $yesterday=(new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
        $carry=($prior && $prior['business_date']===$yesterday)?$prior['quantity']:null;
        $open=$todayOpen===null?$carry:$todayOpen;
        if($open===null && (float)$t['opening_litres']>0){
            $first=$db->prepare('SELECT MIN(business_date) FROM operational_days WHERE branch_id=?');
            $first->execute([$branch]);if((string)$first->fetchColumn()===$date)$open=$t['opening_litres'];
        }
        $meter=$guns['by_tank'][$tid]??['gross'=>0.,'testing'=>0.,'sold'=>0.,'rows'=>[],'pending'=>0];
        $m=$moves[$tid]??[];
        $net=($m[1]??0)-($m[2]??0)+($m[3]??0)-($m[4]??0)+($m[5]??0)-($m[6]??0);
        $purchase=round($purchases[$tid]??0,3);
        $gross=round($meter['gross'],3);$test=round($meter['testing'],3);$sold=round($meter['sold'],3);
        $expected=$open===null?null:erp_calc_tank_expected((float)$open,$purchase,$net,$gross);
        $physical=$close===null?null:round((float)$close,3);
        $dipSale=$open!==null&&$physical!==null?erp_calc_dip_sales((float)$open,$purchase,$net,$physical,$test):null;
        $variation=$dipSale!==null&&$meter['pending']===0?erp_calc_stock_variance($dipSale,$sold):null;
        $pct=$variation!==null?erp_calc_dip_variation_percent($variation,$sold):null;
        $fuelId=(int)$t['fuel_type_id'];
        $r=['id'=>$tid,'name'=>$t['tank_code'],'fuel_name'=>$t['fuel_name'],'fuel_type_id'=>$fuelId,
            'capacity'=>round($cap,3),'opening'=>$open===null?null:round((float)$open,3),'saved_opening'=>$todayOpen===null?null:(float)$todayOpen,
            'closing'=>$physical,'previous_closing'=>$carry===null?null:(float)$carry,'purchases'=>$purchase,
            'gross_meter'=>$gross,'gun_sales'=>$sold,'testing'=>$test,'testing_return'=>round((float)($m[1]??0),3),
            'testing_consumed'=>round((float)($m[2]??0),3),'transfer_in'=>round((float)($m[3]??0),3),
            'transfer_out'=>round((float)($m[4]??0),3),'adjustment_in'=>round((float)($m[5]??0),3),
            'reduce'=>round((float)($m[6]??0),3),'stock_net'=>round($net,3),'expected_closing'=>$expected,
            'display_stock'=>$physical??$expected,'dip_sales'=>$dipSale,'variation'=>$variation,'variation_pct'=>$pct,
            'gun_rows'=>$meter['rows'],'pending_guns'=>(int)$meter['pending'],'measured'=>$physical!==null,
            'warning'=>($open===null?'Enter opening litres. ':($physical===null?'Closing dip not recorded. ':''))];
        if($cap<=0)$r['warning'].='Set tank capacity in Bunk Tanks. ';
        if($expected!==null&&$expected<0)$r['warning'].='System stock is negative; check readings and opening. ';
        $rows[]=$r;
        if(!isset($groups[$fuelId]))$groups[$fuelId]=['fuel_type_id'=>$fuelId,'name'=>$t['fuel_name'],'opening'=>0.,'purchases'=>0.,'closing'=>0.,'gun_sales'=>0.,'dip_sales'=>0.,'testing'=>0.,'variation'=>0.,'tank_count'=>0,'complete'=>true,'opening_complete'=>true,'closing_complete'=>true];
        $g=&$groups[$fuelId];$g['tank_count']++;if($r['opening']===null)$g['opening_complete']=false;if($r['closing']===null)$g['closing_complete']=false;foreach(['opening','purchases','closing','gun_sales','testing'] as $f)$g[$f]+=(float)($r[$f]??0);
        if($variation===null)$g['complete']=false;else{$g['variation']+=$variation;$g['dip_sales']+=$dipSale;}
        unset($g);
    }
    foreach($groups as &$g){foreach(['opening','purchases','closing','gun_sales','dip_sales','testing','variation'] as $key)$g[$key]=round($g[$key],3);
        if(!$g['complete']){$g['variation']=null;$g['dip_sales']=null;}if(!$g['opening_complete'])$g['opening']=null;if(!$g['closing_complete'])$g['closing']=null;}
    unset($g);
    if($guns['unmapped']){
        foreach($guns['unmapped'] as $missing){$type=(int)$missing['fuel_type_id'];if(isset($groups[$type]))$groups[$type]['complete']=false;}
        foreach($groups as &$group)if(!$group['complete']){$group['variation']=null;$group['dip_sales']=null;}unset($group);
        $warnings[]='Some gun readings are not mapped to a tank at the historical assignment time; they are excluded until mapped.';
    }
    if($guns['pending'])$warnings[]='Some gun shifts are not finalized or have incomplete readings; reconciliation is provisional.';
    foreach($guns['invalid'] as $v)$warnings[]=$v;
    $revision=hash('sha256',json_encode([$date,$id,array_map(static fn($r)=>[$r['id'],$r['saved_opening'],$r['closing']],$rows)],JSON_THROW_ON_ERROR));
    return ['date'=>$date,'day'=>$day,'tanks'=>$rows,'groups'=>array_values($groups),'warnings'=>$warnings,'unmapped_guns'=>$guns['unmapped'],'revision'=>$revision];
}
/** Date-range Dip Summary. Uses posted operational days and the same audited per-day
 * tank/gun/purchase calculation as the main screen, without duplicating stock postings.
 * A missing measurement results in NULL for dip sale/variation/carry-forward.
 */
function dip_history(PDO $db,int $branch,int $company,string $from,string $to,int $fuelId,int $tankId): array {
    if($from>$to)dip_fail('Start Date must be on or before End Date.');
    $span=(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
    if($span>61)dip_fail('Select no more than 62 days for one report.');
    $master=dip_tanks($db,$branch,$company);
    $available=[];
    foreach($master as $t)$available[(int)$t['id']]=$t;
    if($tankId && (!isset($available[$tankId])||($fuelId && (int)$available[$tankId]['fuel_type_id']!==$fuelId)))dip_fail('Tank does not belong to the selected fuel type or branch.',403);
    if($fuelId && !array_filter($available,static fn($t)=>(int)$t['fuel_type_id']===$fuelId))dip_fail('Fuel type not available in this branch.',403);

    $q=$db->prepare('SELECT id,business_date FROM operational_days WHERE branch_id=? AND business_date BETWEEN ? AND ? ORDER BY business_date');
    $q->execute([$branch,$from,$to]);$days=$q->fetchAll(PDO::FETCH_ASSOC);
    $employees=[];
    if($days){
        $q=$db->prepare('SELECT e.operational_day_id,e.tank_id,e.staff_id,emp.name AS staff_name,e.event_type,e.id
          FROM tank_dip_events e JOIN operational_days d ON d.id=e.operational_day_id
          LEFT JOIN employees emp ON emp.id=e.staff_id
          WHERE d.branch_id=? AND d.business_date BETWEEN ? AND ? AND e.event_type IN (1,2)
          ORDER BY e.operational_day_id,e.tank_id,e.event_type DESC,e.id DESC');
        $q->execute([$branch,$from,$to]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event){
            $day=(int)$event['operational_day_id'];$tid=(int)$event['tank_id'];
            // The newest closing-dip staff takes precedence over an opening entry.
            if(!isset($employees[$day][$tid]))$employees[$day][$tid]=(string)($event['staff_name']??'');
        }
    }
    $rows=[];$warnings=[];$running=[];$known=[];
    foreach($days as $d){
        $date=(string)$d['business_date'];$report=dip_report($db,$branch,$company,$date);
        foreach($report['tanks'] as $t){
            $tid=(int)$t['id'];
            if($fuelId && (int)$t['fuel_type_id']!==$fuelId)continue;
            if($tankId && $tid!==$tankId)continue;
            $variance=$t['variation'];
            if(!array_key_exists($tid,$known)){$known[$tid]=true;$running[$tid]=0.0;}
            if($variance===null)$known[$tid]=false;
            if($known[$tid])$running[$tid]=round($running[$tid]+(float)$variance,3);
            $rows[]=[
                'date'=>$date,'tank_id'=>$tid,'tank_name'=>$t['name'],
                'fuel_type_id'=>(int)$t['fuel_type_id'],'fuel_name'=>$t['fuel_name'],
                'staff_name'=>$employees[(int)$d['id']][$tid]??'',
                'opening'=>$t['opening'],'purchases'=>$t['purchases'],'closing'=>$t['closing'],
                'dip_sales'=>$t['dip_sales'],'gun_sales'=>$t['pending_guns']?null:$t['gun_sales'],
                'testing'=>$t['pending_guns']?null:$t['testing'],
                'variation'=>$variance,'carry_forward'=>$known[$tid]?$running[$tid]:null,
                'warning'=>trim((string)$t['warning'])
            ];
        }
        foreach($report['warnings'] as $warning){$warnings[$warning]=true;}
    }
    return ['rows'=>$rows,'warnings'=>array_keys($warnings),'from'=>$from,'to'=>$to,'count'=>count($rows)];
}

function dip_staff_check(PDO $db,int $branch,mixed $staff): int {
    $id=filter_var($staff,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$id)dip_fail('Select a staff member.');
    $q=$db->prepare('SELECT id FROM employees WHERE id=? AND branch_id=? AND status=1');$q->execute([$id,$branch]);
    if(!$q->fetchColumn())dip_fail('Selected staff member is not active in this branch.');
    return (int)$id;
}
function dip_tank_check(PDO $db,int $branch,int $tankId): array {
    $q=$db->prepare('SELECT id,tank_code,capacity_litres FROM fuel_tanks WHERE id=? AND branch_id=? AND status=1');
    $q->execute([$tankId,$branch]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if(!$r)dip_fail('Tank not found in this branch.',403);
    if((float)$r['capacity_litres']<=0)dip_fail($r['tank_code'].': configure a positive tank capacity first.',409);
    return $r;
}
function dip_insert(PDO $db,int $dayId,int $tankId,int $eventType,string $qty,int $staff,int $actor,string $key,string $reason='',?int $movementId=null): void {
    $q=$db->prepare('SELECT quantity,event_type,tank_id,staff_id,reason FROM tank_dip_events WHERE request_key=?');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
    if($old){
        if((int)$old['tank_id']!==$tankId||(int)$old['event_type']!==$eventType||$old['quantity']!==$qty||(int)$old['staff_id']!==$staff||(string)$old['reason']!==$reason)dip_fail('A save token was reused with different data. Refresh and retry.',409);
        return;
    }
    $q=$db->prepare('INSERT INTO tank_dip_events(operational_day_id,tank_id,event_type,quantity,staff_id,recorded_by,request_key,reason,movement_id) VALUES(?,?,?,?,?,?,?,?,?)');
    $q->execute([$dayId,$tankId,$eventType,$qty,$staff,$actor,$key,$reason,$movementId]);
}

$method=request_method();$payload=$method==='POST'?request_data():[];$op=$method==='POST'?(string)($payload['operation']??''):(string)($_GET['view']??'dashboard');
$needed=$method==='GET'?(in_array($op,['csv','history_csv'],true)?ACTION_EXPORT_CSV:ACTION_VIEW):($op==='save_readings'?ACTION_UPDATE:ACTION_POST);
$access=require_permission('dip-reading.php',$needed);
try {
    $db=db();dip_schema($db);[$branch,$company]=dip_scope($db,$access['user']);
    if($method==='GET'){
        if($op==='history'||$op==='history_csv'){
            $from=dip_date($_GET['from']??date('Y-m-01'));
            $to=dip_date($_GET['to']??date('Y-m-d'));
            $fuelId=filter_var($_GET['fuel_id']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            $tankId=filter_var($_GET['tank_id']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($fuelId===false||$tankId===false)dip_fail('Invalid fuel or tank filter.');
            $history=dip_history($db,$branch,$company,$from,$to,(int)$fuelId,(int)$tankId);
            if($op==='history')json_success('Dip Summary Report loaded.',$history);
            while(ob_get_level()>0)ob_end_clean();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="dip-summary-'.$from.'-to-'.$to.'.csv"');
            $out=fopen('php://output','wb');
            fputcsv($out,['Date','Staff','Tank Name','Fuel Type','Opening L','Purchase L','Closing L','Dip Sales L','Gun Sales L','Testing L','Variation L','Carry Forward L']);
            foreach($history['rows'] as $row){
                $values=array_map(static function($v){
                    if(is_string($v)&&preg_match('/^[\s]*[=+@-]/',$v))return "'".$v;
                    return $v;
                },[$row['date'],$row['staff_name'],$row['tank_name'],$row['fuel_name'],$row['opening'],$row['purchases'],$row['closing'],$row['dip_sales'],$row['gun_sales'],$row['testing'],$row['variation'],$row['carry_forward']]);
                fputcsv($out,$values);
            }
            fclose($out);exit;
        }
        $date=dip_date($_GET['date']??date('Y-m-d'));
        if($op==='dashboard'||$op==='report'){
            $rep=dip_report($db,$branch,$company,$date);
            $rep['staff']=dip_staff($db,$branch);$rep['allowed_actions']=$access['actions'];
            json_success('Tank Dip Status loaded.',$rep);
        }
        if($op==='csv'){
            $rep=dip_report($db,$branch,$company,$date);
            while(ob_get_level()>0)ob_end_clean();
            header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="dip-reading-'.$date.'.csv"');
            $out=fopen('php://output','wb');fputcsv($out,['Date','Tank','Fuel','Capacity L','Opening L','Purchases L','Gross Meter L','Testing L','Gun Sales L','Test Returned L','Stock Net Adjustments L','Measured Closing L','Expected Closing L','Dip Sales L','Variation L','Variation %']);
            foreach($rep['tanks'] as $r){$values=[$date,$r['name'],$r['fuel_name'],$r['capacity'],$r['opening'],$r['purchases'],$r['gross_meter'],$r['testing'],$r['gun_sales'],$r['testing_return'],$r['stock_net'],$r['closing'],$r['expected_closing'],$r['dip_sales'],$r['variation'],$r['variation_pct']];
                foreach($values as &$v)if(is_string($v)&&preg_match('/^\s*[=+@-]/',$v))$v="'".$v;unset($v);fputcsv($out,$values);}
            fclose($out);exit;
        }
        dip_fail('Unknown Dip Reading request.',404);
    }
    if($method!=='POST')dip_fail('Method not allowed.',405);
    if(!in_array($op,['save_readings','return_testing','return_testing_bulk','reduce_stock'],true))dip_fail('Unsupported operation.');
    $date=dip_date($payload['date']??'');$token=dip_token($payload['request_token']??null);
    $db->beginTransaction();
    [$branch,$company]=dip_scope($db,$access['user'],true);
    $day=dip_day($db,$branch,$date,true);
    if(!$day['id'])dip_fail('Open the DSR operational day before recording dip readings.',409);
    if($day['status']!==1)dip_fail('The operational day is pending close or closed. Reopen it through the authorised day-closing workflow.',409);
    $staff=dip_staff_check($db,$branch,$payload['staff_id']??null);
    $actor=(int)$access['user']['id'];
    if($op==='save_readings'){
        $items=$payload['items']??null;if(!is_array($items)||!$items||count($items)>100)dip_fail('Enter at least one and at most 100 tank readings.');
        $current=dip_report($db,$branch,$company,$date);
        if(!is_string($payload['revision']??null)||!hash_equals($current['revision'],$payload['revision']))dip_fail('Dip readings have changed since loading. Refresh before saving.',409);
        $seen=[];$count=0;
        foreach($items as $item){
            if(!is_array($item))dip_fail('Invalid tank reading.');
            $tankId=filter_var($item['tank_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$tankId||isset($seen[$tankId]))dip_fail('Duplicate or invalid tank.');$seen[$tankId]=true;
            $tank=dip_tank_check($db,$branch,(int)$tankId);
            foreach(['opening'=>1,'closing'=>2] as $field=>$type){
                if(!array_key_exists($field,$item)||$item[$field]===null||$item[$field]==='')continue;
                $qty=dip_qty($item[$field],$tank['tank_code'].' '.$field.' litres');
                if((float)$qty>(float)$tank['capacity_litres']+0.00001)dip_fail($tank['tank_code'].' '.$field.' exceeds tank capacity.');
                $key=hash('sha256',$token.':'.$tankId.':'.$type);
                dip_insert($db,$day['id'],(int)$tankId,$type,$qty,$staff,$actor,$key);
                $count++;
            }
        }
        if(!$count)dip_fail('Enter at least one opening or closing litre value.');
    } elseif ($op==='return_testing_bulk') {
        // Post all tank rows atomically. Locking the operational day serializes
        // returns against other Dip Reading transactions on the same DSR day.
        $items=$payload['items']??null;
        if(!is_array($items)||!$items||count($items)>100)dip_fail('Enter returns for 1–100 tanks.');
        $reason='Testing fuel returned to tank';
        $seen=[];$pending=[];$already=0;
        $check=$db->prepare('SELECT operational_day_id,tank_id,event_type,quantity,staff_id,reason FROM tank_dip_events WHERE request_key=?');
        foreach($items as $item){
            if(!is_array($item))dip_fail('Invalid return row.');
            $tankId=filter_var($item['tank_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$tankId||isset($seen[$tankId]))dip_fail('Duplicate or invalid tank in return list.');
            $seen[$tankId]=true;
            $tank=dip_tank_check($db,$branch,(int)$tankId);
            $qty=dip_qty($item['quantity']??null,$tank['tank_code'].' return litres',true);
            if((float)$qty>(float)$tank['capacity_litres']+0.00001)dip_fail($tank['tank_code'].': returned quantity exceeds tank capacity.');
            $key=hash('sha256',$token.':'.$branch.':'.$date.':'.$tankId.':3');
            $check->execute([$key]);$old=$check->fetch(PDO::FETCH_ASSOC);
            if($old){
                if((int)$old['operational_day_id']!==$day['id']||(int)$old['tank_id']!==(int)$tankId||(int)$old['event_type']!==3||
                   (string)$old['quantity']!==$qty||(int)$old['staff_id']!==$staff||(string)$old['reason']!==$reason){
                    dip_fail('Save token already used for a different testing return. Refresh and retry.',409);
                }
                $already++;continue;
            }
            $pending[]=['tank_id'=>(int)$tankId,'quantity'=>$qty,'request_key'=>$key,'tank_code'=>$tank['tank_code']];
        }
        if($pending){
            $current=dip_report($db,$branch,$company,$date);
            $states=[];foreach($current['tanks'] as $tank)$states[(int)$tank['id']]=$tank;
            foreach($pending as $item){
                $tank=$states[$item['tank_id']]??null;
                if(!$tank)dip_fail('Tank is not available for this branch.',403);
                if((int)$tank['pending_guns']>0)dip_fail($item['tank_code'].': finalize gun shifts before returning testing fuel.',409);
                $available=max(0.,round((float)$tank['testing']-(float)$tank['testing_return'],3));
                if((float)$item['quantity']>$available+0.00001)dip_fail($item['tank_code'].': return exceeds available testing fuel ('.number_format($available,3).' L).',409);
            }
            $insertMovement=$db->prepare('INSERT INTO fuel_stock_movements (operational_day_id,tank_id,movement_type,quantity,occurred_at,approved_by) VALUES(?,?,1,?,NOW(),?)');
            foreach($pending as $item){
                $insertMovement->execute([$day['id'],$item['tank_id'],$item['quantity'],$actor]);
                dip_insert($db,$day['id'],$item['tank_id'],3,$item['quantity'],$staff,$actor,$item['request_key'],$reason,(int)$db->lastInsertId());
            }
        }
    } else {
        $tankId=filter_var($payload['tank_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$tankId)dip_fail('Choose a tank.');$tank=dip_tank_check($db,$branch,(int)$tankId);
        $qty=dip_qty($payload['quantity']??null,'adjustment litres',true);
        if((float)$qty>(float)$tank['capacity_litres'])dip_fail('Quantity exceeds tank capacity.');
        $reason=trim((string)($payload['reason']??''));if(mb_strlen($reason)>250||$reason==='')dip_fail('Provide a reason (up to 250 characters).');
        $type=$op==='return_testing'?3:4;$key=hash('sha256',$token.':'.$tankId.':'.$type);
        $check=$db->prepare('SELECT quantity,tank_id,event_type,staff_id,reason FROM tank_dip_events WHERE request_key=?');$check->execute([$key]);$existing=$check->fetch(PDO::FETCH_ASSOC);
        if($existing){
            if((int)$existing['tank_id']!==(int)$tankId||(int)$existing['event_type']!==$type||$existing['quantity']!==$qty||(int)$existing['staff_id']!==$staff||(string)$existing['reason']!==$reason)dip_fail('Save token already belongs to another adjustment.',409);
            $db->commit();json_success('This adjustment was already saved. No duplicate movement created.');
        }
        $current=dip_report($db,$branch,$company,$date);
        $state=null;foreach($current['tanks'] as $r)if((int)$r['id']===(int)$tankId){$state=$r;break;}
        if(!$state)dip_fail('Tank is not available.');
        if($op==='return_testing'){
            // Tests came from finalized gun shifts and cannot be returned more than once.
            $remaining=max(0.,(float)$state['testing']-(float)$state['testing_return']);
            if((float)$qty>$remaining+0.00001)dip_fail('Return exceeds unreturned testing litres ('.number_format($remaining,3).' L).',409);
        } else {
            if($state['expected_closing']===null||$state['pending_guns']>0)dip_fail('Record opening dip and finalize gun shifts before reducing tank stock.',409);
            if((float)$qty>(float)$state['expected_closing']+0.00001)dip_fail('Reduction exceeds the available calculated tank stock.',409);
        }
        $movementType=$type===3?1:6;
        $q=$db->prepare('INSERT INTO fuel_stock_movements(operational_day_id,tank_id,movement_type,quantity,occurred_at,approved_by) VALUES(?,?,?,?,NOW(),?)');
        $q->execute([$day['id'],$tankId,$movementType,$qty,$actor]);
        $movementId=(int)$db->lastInsertId();
        dip_insert($db,$day['id'],(int)$tankId,$type,$qty,$staff,$actor,$key,$reason,$movementId);
    }
    $db->commit();
    audit_log((int)$access['user']['id'],$needed,['branch_id'=>$branch,'company_id'=>$company,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['operation'=>$op,'date'=>$date,'staff_id'=>$staff,'request_token'=>$token]]);
    json_success($op==='return_testing_bulk' ? (count($pending)>0 ? 'Testing litres returned to tank successfully.' : 'These testing returns were already saved; no duplicate movement was created.') : 'Dip Reading saved successfully.',['date'=>$date]);
} catch(Throwable $ex) {
    if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();
    if($ex instanceof RuntimeException&&$ex->getCode()>=400&&$ex->getCode()<500)json_error($ex->getMessage(),(int)$ex->getCode());
    error_log('Dip Reading API: '.$ex->getMessage());json_error('Unable to process Dip Reading. Check the PHP error log.',500);
}
