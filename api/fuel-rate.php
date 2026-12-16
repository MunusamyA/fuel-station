<?php
/** Fuel Station ERP | Branch Fuel Rate Update and immutable change history.
 * Fuel prices: fuel_prices; lube barrel price: linked company's lube_products.selling_price.
 * A grouped save is recorded in fuel_rate_updates (one authoritative event per save).
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
/** Local duty-period helpers using the existing working date and shift master. */
function duty_shift_end_sql(string $alias='es'): string {
    if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$alias)) throw new InvalidArgumentException('Invalid SQL alias');
    $end='TIMESTAMP(DATE_ADD(dp_od.business_date, INTERVAL (dp_ws.end_time <= dp_ws.start_time) DAY), dp_ws.end_time)';
    return '(SELECT '.$end.' FROM operational_days dp_od JOIN work_shifts dp_ws ON dp_ws.id='.$alias.'.work_shift_id AND dp_ws.branch_id=dp_od.branch_id WHERE dp_od.id='.$alias.'.operational_day_id AND dp_ws.start_time IS NOT NULL AND dp_ws.end_time IS NOT NULL AND dp_ws.end_time<>dp_ws.start_time AND '.$end.' > '.$alias.'.started_at AND DATE('.$alias.'.started_at)=dp_od.business_date)';
}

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
function fr_today():string {return (new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');}
function fr_date(mixed $v):string {
    if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||$v<'2000-01-01'||$v>fr_today())fr_fail('Select a valid fuel rate date.');
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$dt||$dt->format('Y-m-d')!==$v)fr_fail('Select a valid fuel rate date.');return $v;
}
function fr_rows(PDO $db,int $branch,int $company,bool $lock=false,?string $date=null):array {
    $selected=fr_selected($db,$branch);
    $out=[];
    $s=$db->prepare('SELECT id,name,fuel_category FROM fuel_types WHERE company_id=? AND status=1 ORDER BY id');
    $s->execute([$company]);
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? AND effective_at<DATE_ADD(?,INTERVAL 1 DAY) ORDER BY effective_at DESC,id DESC LIMIT 1');
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $fuel){
        $id=(int)$fuel['id'];if(!isset($selected[$id]))continue;
        $q->execute([$branch,$id,$date??fr_today()]);$last=$q->fetch(PDO::FETCH_ASSOC);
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
        AND ga.status=1 AND ga.ended_at IS NULL AND ga.started_at<=? AND ('.duty_shift_end_sql('es').' IS NULL OR '.duty_shift_end_sql('es').'>?) ORDER BY ga.id'.($lock?' FOR UPDATE':'');
    $q=$db->prepare($sql);$now=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');$q->execute([$branch,$branch,$now,$now]);$out=[];$seen=[];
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
/** Build the actual affected price interval, not the whole historical duty list. */
function fr_plan(PDO $db,int $branch,int $fuel,string $date,bool $lock=false):array {
    $tail=$lock?' FOR UPDATE':'';
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? AND effective_at>=? AND effective_at<DATE_ADD(?,INTERVAL 1 DAY) ORDER BY effective_at,id'.$tail);
    $q->execute([$branch,$fuel,$date,$date]);$same=$q->fetchAll(PDO::FETCH_ASSOC);
    $existing=count($same)===1?$same[0]:null;$stamp=$existing?$existing['effective_at']:$date.' 00:00:00';
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=? AND effective_at>? ORDER BY effective_at,id LIMIT 1'.$tail);
    $q->execute([$branch,$fuel,$stamp]);$next=$q->fetch(PDO::FETCH_ASSOC)?:null;
    $end=$next['effective_at']??'9999-12-31 00:00:00';
    $q=$db->prepare('SELECT ga.id AS assignment_id,ga.gun_id,ga.started_at,ga.ended_at,COALESCE(ga.ended_at,'.duty_shift_end_sql('es').') AS period_end,ga.status,ga.opening_meter_value,ga.closing_meter_value,g.gun_code AS name,es.id AS shift_id,es.status AS shift_status,es.ended_at AS shift_end,od.business_date,od.status AS day_status,cc.status AS closing_status
      FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id JOIN employee_shifts es ON es.id=ga.employee_shift_id JOIN operational_days od ON od.id=es.operational_day_id LEFT JOIN cashier_shift_closings cc ON cc.shift_id=es.id
      WHERE g.branch_id=? AND od.branch_id=? AND g.fuel_type_id=? AND ga.started_at<? AND (COALESCE(ga.ended_at,'.duty_shift_end_sql('es').') IS NULL OR COALESCE(ga.ended_at,'.duty_shift_end_sql('es').')>?) ORDER BY ga.started_at,ga.id'.$tail);
    $q->execute([$branch,$branch,$fuel,$end,$stamp]);$duties=$q->fetchAll(PDO::FETCH_ASSOC);$boundaries=[];$closed=[];$pending=[];$problem=null;
    if($existing&&substr($stamp,11)!=='00:00:00'){
        $q=$db->prepare('SELECT ga.id FROM gun_assignments ga JOIN fuel_guns g ON g.id=ga.gun_id JOIN employee_shifts es ON es.id=ga.employee_shift_id JOIN operational_days od ON od.id=es.operational_day_id WHERE g.branch_id=? AND od.branch_id=? AND g.fuel_type_id=? AND ga.started_at>=? AND ga.ended_at<=? LIMIT 1'.$tail);$q->execute([$branch,$branch,$fuel,$date.' 00:00:00',$stamp]);if($q->fetchColumn())$problem='An earlier same-day duty may have used this rate. Correct it using exact rate history before a date-only correction.';
    }
    foreach($duties as $g){
        $final=(int)$g['status']!==1||$g['ended_at']!==null||(int)$g['shift_status']!==1||$g['shift_end']!==null||(int)$g['closing_status']===2;
        if($final)$closed[(int)$g['shift_id']]=true;
        if((int)$g['day_status']!==1)$problem='Duty #'.$g['shift_id'].' belongs to locked business date '.$g['business_date'].'. Reopen that day first.';
        // Legacy meter-only closures have no authoritative financial snapshot.
        // Keep them pending, not repriced or fabricated, when an authorized rate is saved.
        $legacy=(int)$g['shift_status']===2 && (int)$g['status']===2
            && $g['ended_at']!==null && $g['shift_end']!==null
            && $g['opening_meter_value']!==null && $g['closing_meter_value']!==null
            && (float)$g['closing_meter_value']>=(float)$g['opening_meter_value']
            && (int)$g['closing_status']!==2;
        if($legacy){
            $pending[(int)$g['shift_id']]=true;
            // Do not require missing boundary readings at rate entry for an unreconciled legacy duty.
            // Existing events and meters are preserved for later reconciliation.
            continue;
        }
        if($final && ((int)$g['closing_status']!==2||$g['ended_at']===null||$g['shift_end']===null||$g['closing_meter_value']===null))$problem='Duty #'.$g['shift_id'].' has inconsistent closing history. Correct its duty history first.';
        foreach([['stamp'=>$stamp,'price'=>$existing,'next'=>false],['stamp'=>$next['effective_at']??null,'price'=>$next,'next'=>true]] as $b){
            $at=$b['stamp'];if(!$at||$g['started_at']>=$at||($g['period_end']!==null&&$g['period_end']<=$at))continue;
            $q=$db->prepare('SELECT id,meter_value,fuel_price_id FROM gun_readings WHERE assignment_id=? AND reading_type=4 AND read_at=? ORDER BY id'.$tail);
            $q->execute([$g['assignment_id'],$at]);$ev=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($ev)>1 || ($ev && (!$b['price'] || (int)$ev[0]['fuel_price_id']!==(int)$b['price']['id'])))$problem=$g['name'].': conflicting meter history at '.$at.'. Correct the readings first.';
            if($ev)continue; // The actual boundary is already recorded and is reused.
            $q=$db->prepare('SELECT meter_value FROM gun_readings WHERE assignment_id=? AND read_at<? ORDER BY read_at DESC,id DESC LIMIT 1'.$tail);$q->execute([$g['assignment_id'],$at]);$lo=$q->fetchColumn();
            $q=$db->prepare('SELECT meter_value FROM gun_readings WHERE assignment_id=? AND read_at>=? ORDER BY read_at,id LIMIT 1'.$tail);$q->execute([$g['assignment_id'],$at]);$hi=$q->fetchColumn();
            $boundaries[]=['key'=>(string)$g['assignment_id'].':'.($b['next']?'next':'rate'),'assignment_id'=>(int)$g['assignment_id'],'name'=>$g['name'],'shift_id'=>(int)$g['shift_id'],'boundary'=>$at,'next'=>$b['next'],'next_rate'=>$b['next']?(string)$next['rate']:null,'minimum'=>$lo===false?$g['opening_meter_value']:(string)$lo,'maximum'=>$hi===false?$g['closing_meter_value']:(string)$hi,'closed'=>$final];
        }
    }
    return ['existing'=>$existing,'multiple'=>count($same)>1,'stamp'=>$stamp,'next'=>$next,'end'=>$end,'duties'=>$duties,'boundaries'=>$boundaries,'closed'=>array_keys(array_diff_key($closed,$pending)),'pending'=>array_keys($pending),'problem'=>$problem];
}
function fr_testing_plan(PDO $db,array $plan):array {
    $out=[];$q=$db->prepare('SELECT closing_json FROM cashier_shift_closings WHERE shift_id=? AND status=2');$ev=$db->prepare('SELECT meter_value,read_at FROM gun_readings WHERE assignment_id=? AND reading_type=4 ORDER BY read_at,id');
    foreach($plan['duties'] as $g){if((int)$g['closing_status']!==2)continue;$q->execute([$g['shift_id']]);$snap=json_decode((string)$q->fetchColumn(),true);$id=(int)$g['assignment_id'];
        foreach(($snap['summary']['fuel']['rows']??[]) as $line){if((int)($line['assignment_id']??0)!==$id||(float)($line['testing']??0)<=0)continue;$ev->execute([$id]);$out[]=['assignment_id'=>$id,'shift_id'=>(int)$g['shift_id'],'name'=>$g['name'],'opening'=>$g['opening_meter_value'],'closing'=>$g['closing_meter_value'],'testing'=>$line['testing'],'events'=>$ev->fetchAll(PDO::FETCH_ASSOC),'saved'=>$snap['readings'][$id]['testing_allocations']??$line['testing_allocations']??[]];break;}
    }return $out;
}
function fr_can_correct(array $user):bool {
    return in_array(ACTION_FINALIZE,effective_actions_for_menu($user,menu_by_path('cashiers-on-duty.php')),true);
}
function fr_check_plan(PDO $db,int $branch,array $plan,string $name):void {
    if($plan['multiple'])fr_fail($name.': multiple rate changes exist on this date. A date-only correction is ambiguous.',409);
    if($plan['problem'])fr_fail($name.': '.$plan['problem'],409);
    $last=substr($plan['end'],0,10);$inclusive=substr($plan['end'],11)!=='00:00:00';
    $q=$db->prepare('SELECT business_date FROM operational_days WHERE branch_id=? AND status<>1 AND business_date>=? AND business_date'.($inclusive?'<=':'<').'? ORDER BY business_date LIMIT 1 FOR UPDATE');
    $q->execute([$branch,substr($plan['stamp'],0,10),$last]);$locked=$q->fetchColumn();
    if($locked!==false)fr_fail($name.': business date '.$locked.' is locked. Reopen it before changing this rate.',409);
    foreach($plan['duties'] as $g){
        if(!in_array((int)$g['shift_id'],$plan['pending'],true) && $g['started_at']<$plan['stamp']){
            $q=$db->prepare('SELECT 1 FROM fuel_prices WHERE branch_id=? AND fuel_type_id=(SELECT fuel_type_id FROM fuel_guns WHERE id=?) AND effective_at<? LIMIT 1');$q->execute([$branch,$g['gun_id'],$plan['stamp']]);if(!$q->fetchColumn())fr_fail($g['name'].': enter the earlier duty-date fuel rate first.',409);
        }
        if($g['opening_meter_value']===null)fr_fail($g['name'].': missing opening reading.',409);
        $q=$db->prepare('SELECT 1 FROM gun_readings WHERE assignment_id=? AND reading_type=6 LIMIT 1');$q->execute([$g['assignment_id']]);if($q->fetchColumn())fr_fail($g['name'].': meter reset requires manual reconciliation.',409);
        if($g['shift_end']!==null){
            $q=$db->prepare('SELECT business_date FROM operational_days WHERE branch_id=? AND status<>1 AND business_date BETWEEN ? AND ? LIMIT 1 FOR UPDATE');$q->execute([$branch,$g['business_date'],substr($g['shift_end'],0,10)]);$locked=$q->fetchColumn();if($locked!==false)fr_fail('Duty #'.$g['shift_id'].' includes locked business date '.$locked.'. Reopen it first.',409);
        }
    }
}
/** Testing volumes are stored against exact meter intervals in existing closing JSON. */

/** Recalculate one finalized gun using its actual readings and effective rate history. */
function fr_reprice(PDO $db,int $branch,array $g,array $line,mixed $allocation=null):array {
    $start=$g['started_at'];$end=$g['ended_at'];$open=(float)$g['opening_meter_value'];$close=(float)$g['closing_meter_value'];$test=(float)($line['testing']??0);
    if(!isset($line['opening'],$line['closing'],$line['testing'],$line['amount']) || abs((float)$line['opening']-$open)>0.0001 || abs((float)$line['closing']-$close)>0.0001 || $close<$open || $test<0 || $test>$close-$open)fr_fail($g['name'].': finalized meter snapshot is inconsistent.',409);
    $q=$db->prepare('SELECT gr.meter_value,gr.read_at,gr.fuel_price_id,fp.rate,fp.effective_at FROM gun_readings gr LEFT JOIN fuel_prices fp ON fp.id=gr.fuel_price_id AND fp.branch_id=? AND fp.fuel_type_id=(SELECT fuel_type_id FROM fuel_guns WHERE id=?) WHERE gr.assignment_id=? AND gr.reading_type=4 ORDER BY gr.read_at,gr.id');$q->execute([$branch,$g['gun_id'],$g['assignment_id']]);$events=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=(SELECT fuel_type_id FROM fuel_guns WHERE id=?) AND effective_at<=? ORDER BY effective_at DESC,id DESC LIMIT 1');$q->execute([$branch,$g['gun_id'],$start]);$initial=$q->fetch(PDO::FETCH_ASSOC);
    // Same daily-start rule as cashier closing. An explicit boundary retains the earlier rate.
    if(!$initial||substr($initial['effective_at'],0,10)!==substr($start,0,10)){
        $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=(SELECT fuel_type_id FROM fuel_guns WHERE id=?) AND effective_at>=? AND effective_at<DATE_ADD(?,INTERVAL 1 DAY) AND effective_at<=? ORDER BY effective_at,id LIMIT 1');$q->execute([$branch,$g['gun_id'],substr($start,0,10),substr($start,0,10),$end]);$first=$q->fetch(PDO::FETCH_ASSOC);
        if($first&&(!$initial||!in_array((int)$first['id'],array_map('intval',array_column($events,'fuel_price_id')),true)))$initial=$first;
    }
    if(!$initial||(float)$initial['rate']<=0)fr_fail($g['name'].': missing starting rate. Enter the earlier daily rate first.',409);
    $q=$db->prepare('SELECT id,rate,effective_at FROM fuel_prices WHERE branch_id=? AND fuel_type_id=(SELECT fuel_type_id FROM fuel_guns WHERE id=?) AND effective_at>? AND effective_at<=? ORDER BY effective_at,id');$q->execute([$branch,$g['gun_id'],$initial['effective_at'],$end]);$prior=(float)$initial['rate'];$ids=array_map('intval',array_column($events,'fuel_price_id'));
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){if(abs((float)$r['rate']-$prior)>0.000001&&!in_array((int)$r['id'],$ids,true))fr_fail($g['name'].': missing meter reading for rate change at '.$r['effective_at'].'. Reconcile that boundary first.',409);$prior=(float)$r['rate'];}
    $parts=[];foreach($events as $e){if($e['rate']===null||(float)$e['rate']<=0||$e['read_at']!==$e['effective_at']||$e['read_at']<$start||$e['read_at']>$end)fr_fail($g['name'].': inconsistent historical meter event.',409);$parts[]=['meter'=>(float)$e['meter_value'],'rate'=>(float)$e['rate']];}
    try{return erp_calc_fuel_segments($open,$close,(float)$initial['rate'],$parts,$test,$allocation??$line['testing_allocations']??[]);}catch(RuntimeException $e){fr_fail($g['name'].': '.$e->getMessage(),409);}
}
/** Preserve actual tenders and financial sources; update only the affected fuel lines and derived totals. */
function fr_reconcile(PDO $db,int $branch,int $company,int $actor,int $menu,array $duties,string $reason,array $allocations=[]):int {
    $groups=[];foreach($duties as $g)if((int)$g['closing_status']===2)$groups[(int)$g['shift_id']][(int)$g['assignment_id']]=$g;
    foreach($groups as $shift=>$guns){
        $q=$db->prepare('SELECT closing_json,expected_amount,declared_amount,difference_amount FROM cashier_shift_closings WHERE shift_id=? AND status=2 FOR UPDATE');$q->execute([$shift]);$old=$q->fetch(PDO::FETCH_ASSOC);$snap=json_decode((string)($old['closing_json']??''),true);
        if(!is_array($snap)||!isset($snap['summary']['fuel']['rows'],$snap['summary']['fuel']['total'],$snap['summary']['financial'],$snap['summary']['expected'],$snap['summary']['declared'],$snap['summary']['difference'])||!is_array($snap['summary']['fuel']['rows']))fr_fail('Duty #'.$shift.' lacks a complete closing snapshot.',409);
        $rows=&$snap['summary']['fuel']['rows'];$found=[];$oldTotal=(float)$snap['summary']['fuel']['total'];$total=0.;$beforeTotal=0.;
        foreach($rows as &$line){$id=(int)($line['assignment_id']??0);if(!isset($line['amount'])||!is_numeric($line['amount'])||!empty($line['warning']))fr_fail('Duty #'.$shift.' has unresolved fuel calculations.',409);$beforeTotal+=(float)$line['amount'];if(isset($guns[$id])){$calc=fr_reprice($db,$branch,$guns[$id],$line,$allocations[$id]??$snap['readings'][$id]['testing_allocations']??null);$line['amount']=$calc['amount'];$line['testing_allocations']=$calc['allocation'];$snap['readings'][$id]['testing_allocations']=$calc['allocation'];$found[$id]=true;}$total+=(float)$line['amount'];}unset($line);
        if(abs($beforeTotal-$oldTotal)>0.01)fr_fail('Duty #'.$shift.' has inconsistent saved fuel totals.',409);
        if(count($found)!==count($guns))fr_fail('Duty #'.$shift.' is missing affected gun lines.',409);
        $total=round($total,2);$expected=erp_calc_revised_expected((float)$old['expected_amount'],$total,$oldTotal);$declared=(float)$old['declared_amount'];$diff=erp_calc_cashier_difference($declared,$expected);
        if($expected<0||abs((float)$snap['summary']['expected']-(float)$old['expected_amount'])>0.01||abs((float)$snap['summary']['declared']-$declared)>0.01)fr_fail('Duty #'.$shift.' has inconsistent financial totals.',409);
        $snap['summary']['fuel']['total']=$total;$snap['summary']['expected']=$expected;$snap['summary']['declared']=$declared;$snap['summary']['difference']=$diff;
        $q=$db->prepare('UPDATE cashier_shift_closings SET closing_json=?,expected_amount=?,difference_amount=?,updated_by=? WHERE shift_id=? AND status=2');$q->execute([json_encode($snap,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$expected,$diff,$actor,$shift]);
        // Mandatory atomic audit; a failed audit aborts the entire correction.
        $q=$db->prepare('INSERT INTO audit_logs(company_id,branch_id,user_id,menu_id,action_id,record_id,old_data,new_data,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())');$q->execute([$company,$branch,$actor,$menu,ACTION_UPDATE,$shift,json_encode($old,JSON_THROW_ON_ERROR),json_encode(['operation'=>'historical_fuel_reconciliation','reason'=>$reason,'shift_id'=>$shift,'expected'=>$expected,'declared'=>$declared,'difference'=>$diff,'fuel'=>$snap['summary']['fuel']],JSON_THROW_ON_ERROR)]);
    }
    return count($groups);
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
function fr_audit(int $actor,int $branch,int $company,int $menu,array $changes,string $date):void {
    audit_log($actor,ACTION_UPDATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$menu,
        'new_data'=>['operation'=>'fuel_rate_update','rate_date'=>$date,'entered_at'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s'),'changes'=>$changes]]);
}

try {
    $method=request_method();
    if($method==='GET'){
        $access=require_permission('fuel-rate.php',ACTION_VIEW);$user=$access['user'];$db=db();
        [$branch,$company]=fr_scope($db,$user);$date=fr_date($_GET['rate_date']??fr_today());$past=$date!==fr_today();$items=fr_rows($db,$branch,$company,false,$date);
        $lubeEdit=fr_lube_permission($user);
        foreach($items as &$item)if($item['kind']==='lube')$item['can_edit']=$lubeEdit&&!$past;
        unset($item);
        $active=$past?[]:fr_active_guns($db,$branch);$plans=[];
        if($past)foreach($items as $item)if($item['kind']==='fuel'){$plan=fr_plan($db,$branch,$item['id'],$date);$plans[$item['key']]=['existing'=>(bool)$plan['existing'],'multiple'=>$plan['multiple'],'closed'=>$plan['closed'],'pending'=>$plan['pending'],'problem'=>$plan['problem'],'boundaries'=>$plan['boundaries'],'testing'=>fr_can_correct($user)?fr_testing_plan($db,$plan):[]];}
        $page=filter_var($_GET['page']??'1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($page===false)fr_fail('Invalid history page.');
        json_success('Fuel rates loaded.',[
            'items'=>$items,'active_guns'=>$active,'historical_plans'=>$plans,'can_correct'=>fr_can_correct($user),'revision'=>fr_revision($items,fr_last_batch($db,$branch)),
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
        $date=fr_date($data['rate_date']??fr_today());$past=$date!==fr_today();
        $items=fr_rows($db,$branch,$company,true,$date);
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
            if($item['kind']==='lube' && $past)fr_fail('Historical lubricant price changes are not supported.');
            if($item['kind']==='lube' && !fr_lube_permission($user))fr_fail('Updating Lubes Barrel prices also requires Lubes Inventory Update permission.',403);
            $rate=fr_rate($raw,$item['kind'],$item['name']);
            if($item['rate']!==null && abs((float)$item['rate']-(float)$rate)<0.00001)continue;
            $changes[$key]=['kind'=>$item['kind'],'id'=>$item['id'],'name'=>$item['name'],'old'=>$item['rate'],'new'=>$rate];
        }
        if($entered===0)fr_fail('Enter a new rate or use Copy Old Rate to confirm the current rate sheet.');
        $checked=[];$corrected=0;$reason='';$pendingDuties=[];
        if($past){
            $plans=[];$duties=[];$correction=false;$required=[];
            $meters=$data['meters']??[];if(!is_array($meters)||count($meters)>500)fr_fail('Invalid historical readings.');
            foreach($changes as $key=>&$change){
                $plan=fr_plan($db,$branch,$change['id'],$date,true);fr_check_plan($db,$branch,$plan,$change['name']);$plans[$key]=$plan;
                if($plan['existing']||$plan['closed']||$plan['pending'])$correction=true;
                foreach($plan['pending'] as $sid)$pendingDuties[(int)$sid]=true;
                foreach($plan['duties'] as $g)$duties[(int)$g['assignment_id']]=$g;
                foreach($plan['boundaries'] as $b){if($b['next']&&abs((float)$b['next_rate']-(float)$change['new'])<0.000001)continue;$required[$b['key']]=$b+['fuel_key'=>$key];}
                $change['effective_at']=$plan['stamp'];$change['corrected_price_id']=$plan['existing']['id']??null;
            }unset($change);
            if($correction){if(!fr_can_correct($user))fr_fail('Historical correction requires Cashiers On Duty Finalize permission.',403);$reason=trim((string)($data['correction_reason']??''));if(strlen($reason)<5||strlen($reason)>500)fr_fail('Enter a correction reason (5–500 characters).');if(($data['confirm_correction']??false)!==true)fr_fail('Confirm historical correction and recalculation.');}
            foreach($required as $key=>$b){$v=$meters[$key]??null;if($v===null||trim((string)$v)==='')fr_fail('Enter the actual historical reading for '.$b['name'].' at '.$b['boundary'].'.');$reading=fr_meter($v,$b['name']);if($b['minimum']===null||(float)$reading<(float)$b['minimum']-0.0001||($b['maximum']!==null&&(float)$reading>(float)$b['maximum']+0.0001))fr_fail($b['name'].': reading is outside the recorded meter range.');$checked[$key]=$reading;}
            foreach($meters as $key=>$v)if(!isset($required[$key])&&$v!==null&&$v!=='')fr_fail('Unexpected historical reading. Refresh and retry.',409);
            $priceIds=[];$put=$db->prepare('INSERT INTO fuel_prices(branch_id,fuel_type_id,rate,effective_at) VALUES(?,?,?,?)');$upd=$db->prepare('UPDATE fuel_prices SET rate=? WHERE id=? AND branch_id=? AND fuel_type_id=?');
            foreach($plans as $key=>$plan){$change=$changes[$key];if($plan['existing']){$id=(int)$plan['existing']['id'];$upd->execute([$change['new'],$id,$branch,$change['id']]);}else{$put->execute([$branch,$change['id'],$change['new'],$plan['stamp']]);$id=(int)$db->lastInsertId();}$priceIds[$key]=$id;}
            uasort($required,static fn($a,$b)=>strcmp($a['boundary'],$b['boundary']));$put=$db->prepare('INSERT INTO gun_readings(assignment_id,reading_type,meter_value,read_at,fuel_price_id,created_by) VALUES(?,4,?,?,?,?)');
            foreach($required as $key=>$b){$plan=$plans[$b['fuel_key']];$id=$b['next']?(int)$plan['next']['id']:$priceIds[$b['fuel_key']];$q=$db->prepare('SELECT meter_value FROM gun_readings WHERE assignment_id=? AND read_at<=? ORDER BY read_at DESC,id DESC LIMIT 1');$q->execute([$b['assignment_id'],$b['boundary']]);$prev=$q->fetchColumn();if($prev!==false&&(float)$checked[$key]<(float)$prev-0.0001)fr_fail($b['name'].': historical readings must be chronological.');$put->execute([$b['assignment_id'],$checked[$key],$b['boundary'],$id,$actor]);}
            if($correction){$allocations=$data['testing_allocations']??[];if(!is_array($allocations)||count($allocations)>500)fr_fail('Invalid testing allocations.');foreach($allocations as $aid=>$values)if(!isset($duties[$aid])||!is_array($values)||count($values)>500)fr_fail('Invalid testing allocation duty.');$corrected=fr_reconcile($db,$branch,$company,$actor,(int)$access['menu']['id'],$duties,$reason,$allocations);}
            if($pendingDuties){
                $log=$db->prepare('INSERT INTO audit_logs(company_id,branch_id,user_id,menu_id,action_id,record_id,old_data,new_data,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())');
                foreach(array_keys($pendingDuties) as $sid){
                    $affected=[];foreach($plans as $key=>$plan)if(in_array($sid,$plan['pending'],true))$affected[$key]=$changes[$key]+['price_id'=>$priceIds[$key]];
                    $log->execute([$company,$branch,$actor,(int)$access['menu']['id'],ACTION_UPDATE,$sid,null,json_encode(['operation'=>'historical_fuel_reconciliation_pending','shift_id'=>$sid,'rate_date'=>$date,'reason'=>$reason,'changes'=>$affected,'status'=>'pending','note'=>'Legacy completed duty without finalized reconciliation; recorded payments and readings preserved. Actual missing readings and financial reconciliation require review.'],JSON_THROW_ON_ERROR)]);
                }
            }
            if($correction){$q=$db->prepare('INSERT INTO audit_logs(company_id,branch_id,user_id,menu_id,action_id,old_data,new_data,created_at) VALUES(?,?,?,?,?,?,?,NOW())');$q->execute([$company,$branch,$actor,(int)$access['menu']['id'],ACTION_UPDATE,json_encode(array_map(static fn($p)=>$p['existing'],$plans),JSON_THROW_ON_ERROR),json_encode(['operation'=>'historical_fuel_rate_correction','date'=>$date,'reason'=>$reason,'changes'=>$changes,'reconciled'=>$corrected,'pending_duties'=>array_keys($pendingDuties)],JSON_THROW_ON_ERROR)]);}
            $stamp=$date.' 00:00:00';
        }else{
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
            if($v===null || trim((string)$v)==='')fr_fail('Enter the '.'current'.' totaliser reading for active gun '.$gun['name'].' before changing its rate.',422);
            $reading=fr_meter($v,$gun['name']);
            if($gun['minimum']!==null && (float)$reading+0.0001<(float)$gun['minimum'])
                fr_fail($gun['name'].' reading cannot be below the '.'latest recorded'.' meter value ('.$gun['minimum'].').',422);
            if($changes['fuel:'.$gun['fuel_type_id']]['old']===null){
                fr_validate_initial_rate_boundary($gun,$reading);
            }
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
        }
        $fresh=fr_rows($db,$branch,$company,false,$date);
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
        fr_audit($actor,$branch,$company,(int)$access['menu']['id'],$changes,$date);
        $db->commit();
        json_success($changes?count($changes).' product rate(s) updated successfully.'.($corrected?' '.$corrected.' finalized duty/duties recalculated.':'').($pendingDuties?' Reconciliation pending for duty #'.implode(', #',array_keys($pendingDuties)).'.':''):'Current rate sheet confirmed and added to history.',['updated'=>count($changes),'gun_readings'=>count($checked),'reconciled_duties'=>$corrected,'pending_duties'=>array_keys($pendingDuties)]);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
} catch(Throwable $e){
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<600)json_error($e->getMessage(),(int)$e->getCode());
    if($e instanceof PDOException && (string)$e->getCode()==='23000')json_error('A concurrent rate update was detected. Refresh and try again.',409);
    error_log('Fuel Rate Update: '.$e->getMessage());
    json_error('Unable to load or save fuel rates. Ensure the Fuel Rate migration is installed, then check the PHP error log.',500);
}
