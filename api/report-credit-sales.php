<?php
/** Read-only posted credit sales report, aligned with DSR credit_range. */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function rcs_fail(string $message,int $code=422): never {throw new RuntimeException($message,$code);}
function rcs_date(mixed $value,string $label): string {
    if(!is_string($value)) rcs_fail('Select a valid '.$label.'.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$d || $d->format('Y-m-d')!==$value || $value<'2000-01-01') rcs_fail('Select a valid '.$label.'.');
    return $value;
}
function rcs_destination(PDO $db,array $user,string $path): bool {
    $q=$db->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
    $q->execute([$path]);$menu=$q->fetch(PDO::FETCH_ASSOC);
    return $menu && in_array(ACTION_VIEW,effective_actions_for_menu($user,$menu),true);
}
function rcs_rows(PDO $db,string $sql,array $params): array {
    $q=$db->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function rcs_id(mixed $v,string $label): int {
    if($v===''||$v===null)return 0;
    $id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false)rcs_fail('Invalid '.$label.' filter.');return $id;
}
try{
    if(request_method()!=='POST')rcs_fail('Use POST with JSON report filters. This report is read-only.',405);
    $access=require_permission('report-credit-sales.php',ACTION_VIEW);$user=$access['user'];$db=db();
    // This report is reserved for the global Premium plan role, not platform or tenant-created roles.
    if((int)($user['role_type']??0)!==1 || strcasecmp((string)($user['role_name']??''),'Premium')!==0 || $user['role_company_id']!==null || (int)$user['branch_plan_role_id']!==(int)$user['role_id'])rcs_fail('Credit Sales Report is available only to an authorized Premium branch login.',403);
    $branch=(int)($user['branch_id']??0);$company=(int)($user['company_id']??0);
    $q=$db->prepare('SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.company_id=? AND b.status=1 AND c.status=1');
    $q->execute([$branch,$company]);if(!$q->fetchColumn())rcs_fail('Your active business and branch could not be verified.',403);
    
    $input=request_data();
    if(isset($input['export_action'])){
        $action=filter_var($input['export_action'],FILTER_VALIDATE_INT);
        if(!in_array($action,[5,6,7,8,9],true))rcs_fail('Invalid report export action.',422);
        require_permission('report-credit-sales.php',$action);
        json_success('Export permission verified.');exit;
    }
    $from=rcs_date($input['from']??null,'From Date');$to=rcs_date($input['to']??null,'To Date');
    $today=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d');
    if($from>$to||$to>$today||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>365)rcs_fail('Select a valid date range up to today, maximum 366 days.');
    $mode=$input['mode']??'individual';if(!in_array($mode,['individual','customer'],true))rcs_fail('Invalid Viewing Mode.');
    $customer=rcs_id($input['customer']??null,'customer');$shift=rcs_id($input['shift']??null,'shift');
    $vehicle=$input['vehicle']??'';if(!is_string($vehicle)||strlen($vehicle)>120)rcs_fail('Invalid vehicle filter.');
    $db->beginTransaction();
    $customers=rcs_rows($db,'SELECT id,name FROM indent_groups WHERE branch_id=? ORDER BY name,id',[$branch]);
    $shifts=rcs_rows($db,'SELECT id,shift_name AS name FROM work_shifts WHERE branch_id=? ORDER BY start_time,id',[$branch]);
    if($customer&&!in_array($customer,array_map('intval',array_column($customers,'id')),true))rcs_fail('Selected customer is not in your branch.',403);
    if($shift&&!in_array($shift,array_map('intval',array_column($shifts,'id')),true))rcs_fail('Selected shift is not in your branch.',403);
    // Same posted original slip and operational date source as DSR. Invoice links are not additional sales.
    $base=<<<SQL
 FROM indent_issues ii
 JOIN operational_days od ON od.id=ii.operational_day_id
 JOIN indent_customers ic ON ic.id=ii.indent_customer_id
 JOIN indent_groups ig ON ig.id=ic.indent_group_id AND ig.branch_id=?
 JOIN gun_assignments ga ON ga.id=ii.assignment_id
 JOIN fuel_guns fg ON fg.id=ga.gun_id AND fg.branch_id=?
 JOIN fuel_types ft ON ft.id=fg.fuel_type_id
 JOIN employee_shifts es ON es.id=ga.employee_shift_id
 JOIN operational_days duty_day ON duty_day.id=es.operational_day_id AND duty_day.branch_id=ig.branch_id
 LEFT JOIN work_shifts ws ON ws.id=es.work_shift_id AND ws.branch_id=ig.branch_id
 LEFT JOIN employees emp ON emp.id=es.employee_id AND emp.branch_id=ig.branch_id
 WHERE od.branch_id=? AND od.business_date BETWEEN ? AND ? AND ii.status=1
SQL;
    $params=[$branch,$branch,$branch,$from,$to];
    $vehicles=rcs_rows($db,"SELECT DISTINCT ii.vehicle_no AS name ".$base." AND ii.vehicle_no IS NOT NULL AND ii.vehicle_no<>'' ORDER BY ii.vehicle_no",$params);
    if($customer){$base.=' AND ig.id=?';$params[]=$customer;}
    if($shift){$base.=' AND ws.id=?';$params[]=$shift;}
    if($vehicle!==''){$base.=' AND ii.vehicle_no=?';$params[]=$vehicle;}
    $rows=rcs_rows($db,"SELECT ii.id,ig.id AS group_id,ig.name AS customer,od.business_date AS date,ii.issue_no,ii.terminal_bill_no,ft.id AS fuel_id,ft.name AS fuel_name,ii.quantity,ROUND(ii.quantity*ii.rate,2) AS amount,ii.vehicle_no,ii.driver_name,COALESCE(emp.name,'—') AS cashier,'Posted' AS status ".$base.' ORDER BY od.business_date,ii.id LIMIT 50001',$params);
    if(count($rows)>50000)rcs_fail('More than 50,000 credit slips match these filters. Select a shorter period or customer.',413);
    $db->commit();
    $refs=[];foreach($rows as &$r){$id=(int)$r['group_id'];$r['group_id']=$id;$r['id']=(int)$r['id'];$r['ref']=$refs[$id]??=encryptReference('credit-customer',$id);}unset($r);
    $links=[];foreach(['customer'=>'credit-customers.php','slips'=>'credit-slips.php','bill'=>'credit-invoices.php','ledger'=>'credit-ledger.php','sales'=>'dsr.php'] as $key=>$path)$links[$key]=rcs_destination($db,$user,$path);
    json_success('Credit Sales Report loaded.',['rows'=>$rows,'from'=>$from,'to'=>$to,'mode'=>$mode,'customers'=>$customers,'shifts'=>$shifts,'vehicles'=>$vehicles,'allowed_actions'=>array_map('intval',$access['actions']),'links'=>$links]);
}catch(Throwable $e){
    if(isset($db)&&$db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException&&(int)$e->getCode()>=400&&(int)$e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Credit Sales Report: '.$e->getMessage());json_error('Unable to load Credit Sales Report. Check the server PHP error log.',500);
}
