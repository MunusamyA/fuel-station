<?php
/** Fuel Station ERP - Credits Sales > Search. Read-only, branch-scoped. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function crs_fail(string $message, int $status = 422): never { throw new RuntimeException($message, $status); }
function crs_today(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'); }
function crs_date(mixed $value, string $label): string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) crs_fail('Enter a valid '.$label.'.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || $value < '2000-01-01') crs_fail('Enter a valid '.$label.'.');
    return $value;
}
function crs_range(string $from, string $to): void {
    if ($from > $to) crs_fail('Start Date cannot be after End Date.');
    if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 3653) crs_fail('Select a date range of ten years or less.');
}
function crs_text(mixed $value, string $field, int $max): string {
    if (!is_string($value)) crs_fail('Invalid '.$field.'.');
    $s = trim($value);
    if (mb_strlen($s, 'UTF-8') > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s)) crs_fail($field.' is invalid or too long.');
    return $s;
}
function crs_like(string $s): string { return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s).'%'; }
function crs_branch(PDO $db, array $user): int {
    if ((int)($user['role_type']??0)===2) crs_fail('Select a business branch login.', 403);
    $id = (int)($user['branch_id']??0);
    if ($id < 1) crs_fail('No branch assigned to your login.', 403);
    $q=$db->prepare('SELECT b.id FROM branches b JOIN companies co ON co.id=b.company_id WHERE b.id=? AND b.status=1 AND co.status=1 LIMIT 1');
    $q->execute([$id]); if (!$q->fetchColumn()) crs_fail('Branch is inactive.', 403);
    return $id;
}
function crs_group(PDO $db, int $branch, mixed $ref): int {
    if ($ref === '' || $ref === null) return 0;
    if (!is_string($ref) || strlen($ref)>400) crs_fail('Invalid customer reference.', 400);
    try { $id=decryptReference($ref,'credit-customer'); }
    catch(Throwable) { crs_fail('Invalid or modified customer reference.',400); }
    $q=$db->prepare('SELECT id FROM indent_groups WHERE id=? AND branch_id=?');$q->execute([$id,$branch]);
    if (!$q->fetchColumn()) crs_fail('Customer not found in your branch.',404);
    return $id;
}
function crs_scope(PDO $db, int $branch, int $group): array {
    $q=$db->prepare('SELECT id,name FROM indent_groups WHERE branch_id=? ORDER BY name,id');
    $q->execute([$branch]);
    $customers=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $customers[]=['ref'=>encryptReference('credit-customer',(int)$r['id']),'name'=>(string)$r['name']];
    }
    return $customers;
}
function crs_shift(mixed $value): int {
    $v=crs_text($value??'','Duty Shift No',30);
    if ($v==='') return 0;
    if (!preg_match('/^[1-9][0-9]{0,15}$/D',$v) || (int)$v<1) crs_fail('Duty Shift No must be an employee duty ID.');
    return (int)$v;
}
function crs_column(PDO $db, string $table, string $name): bool {
    static $cache=[]; $key=$table.'.'.$name;
    if(!array_key_exists($key,$cache)) {
        $s=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $s->execute([$table,$name]);$cache[$key]=(int)$s->fetchColumn()>0;
    }
    return $cache[$key];
}
function crs_collect_slips(PDO $db, int $branch, string $from, string $to, int $group, string $number, int $shift, string $vehicle, int $cap=501): array {
    $hasVehicle=crs_column($db,'indent_issues','vehicle_no');
    $hasDriver=crs_column($db,'indent_issues','driver_name');
    $vehicleSql=$hasVehicle?'COALESCE(NULLIF(ii.vehicle_no,\'\'),ic.vehicle_no,\'\')':'COALESCE(ic.vehicle_no,\'\')';
    $driverSql=$hasDriver?'COALESCE(ii.driver_name,\'\')':'\'\'';
    $sql='SELECT ii.id, ii.issue_no, ii.issued_at,ii.status,ii.quantity,ii.rate,ROUND(ii.quantity*ii.rate,2) AS amount,
      ig.id AS group_id,ig.name AS customer_name,ic.name AS beneficiary_name,ft.name AS fuel_name,
      es.id AS duty_shift_id,e.name AS cashier_name,'.$vehicleSql.' AS vehicle_no,'.$driverSql.' AS driver_name,
      s.id AS invoice_id,s.document_no AS bill_no
      FROM indent_issues ii
      JOIN operational_days od ON od.id=ii.operational_day_id
      JOIN indent_customers ic ON ic.id=ii.indent_customer_id
      JOIN indent_groups ig ON ig.id=ic.indent_group_id AND ig.branch_id=od.branch_id
      JOIN gun_assignments ga ON ga.id=ii.assignment_id
      JOIN employee_shifts es ON es.id=ga.employee_shift_id
      JOIN employees e ON e.id=es.employee_id
      JOIN fuel_guns gun ON gun.id=ga.gun_id AND gun.branch_id=od.branch_id
      JOIN fuel_types ft ON ft.id=gun.fuel_type_id
      LEFT JOIN sales_invoice_links sil ON sil.indent_issue_id=ii.id AND sil.link_type=2
      LEFT JOIN sales s ON s.id=sil.sale_id AND s.branch_id=od.branch_id
      WHERE od.branch_id=? AND od.business_date BETWEEN ? AND ?';
    $args=[$branch,$from,$to];
    if ($group) {$sql.=' AND ig.id=?';$args[]=$group;}
    if ($number!=='') {
        $sql.=" AND (ii.issue_no LIKE ? ESCAPE '!' OR s.document_no LIKE ? ESCAPE '!')";
        $args[]=crs_like($number);$args[]=crs_like($number);
    }
    if ($shift) {$sql.=' AND es.id=?';$args[]=$shift;}
    if ($vehicle!=='') {
        $needle=preg_replace('/[\s-]+/u','',mb_strtoupper($vehicle,'UTF-8'));
        $sql.=" AND REPLACE(REPLACE(UPPER(".$vehicleSql."),' ',''),'-','') LIKE ? ESCAPE '!'";
        $args[]=crs_like($needle);
    }
    $sql.=' ORDER BY ii.issued_at DESC,ii.id DESC LIMIT '.(int)$cap;
    $q=$db->prepare($sql);$q->execute($args);
    $res=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $res[]=[
          'kind'=>'SLIP','date'=>substr((string)$r['issued_at'],0,10),'number'=>(string)$r['issue_no'],
          'customer_name'=>(string)$r['customer_name'],'customer_ref'=>encryptReference('credit-customer',(int)$r['group_id']),
          'vehicle_no'=>(string)$r['vehicle_no'],'fuel_name'=>(string)$r['fuel_name'],
          'quantity'=>(string)$r['quantity'],'rate'=>(string)$r['rate'],'amount'=>(string)$r['amount'],
          'cashier'=>(string)$r['cashier_name'],'shift'=>(string)$r['duty_shift_id'],
          'driver_name'=>(string)$r['driver_name'],'beneficiary_name'=>(string)$r['beneficiary_name'],
          'status'=>(int)$r['status']===1?'Posted':'Cancelled',
          'invoice_ref'=>$r['invoice_id']?encryptReference('credit-invoice',(int)$r['invoice_id']):'',
          'bill_no'=>(string)($r['bill_no']??''),
        ];
    }
    return $res;
}
function crs_collect_bills(PDO $db, int $branch, string $from, string $to, int $group, string $number, int $shift, int $cap=501): array {
    $hasBilled=crs_column($db,'sales','billed_amount');
    $sum='(SELECT COALESCE(SUM(ROUND(ii2.quantity*ii2.rate,2)),0) FROM sales_invoice_links sl2 JOIN indent_issues ii2 ON ii2.id=sl2.indent_issue_id WHERE sl2.sale_id=s.id AND sl2.link_type=2)';
    $total=$hasBilled?'COALESCE(s.billed_amount,'.$sum.')':$sum;
    $sql='SELECT s.id,s.document_no,s.issued_at,s.status,s.employee_shift_id,ig.id AS group_id,ig.name AS customer_name,'.$total.' AS bill_amount
     FROM sales s JOIN indent_groups ig ON ig.id=s.indent_group_id
     WHERE s.branch_id=? AND ig.branch_id=? AND s.document_type=2 AND DATE(s.issued_at) BETWEEN ? AND ?';
    $args=[$branch,$branch,$from,$to];
    if ($group){$sql.=' AND ig.id=?';$args[]=$group;}
    if ($number!==''){
        $sql.=" AND (s.document_no LIKE ? ESCAPE '!' OR EXISTS (
         SELECT 1 FROM sales_invoice_links sil JOIN indent_issues ii ON ii.id=sil.indent_issue_id
         WHERE sil.sale_id=s.id AND sil.link_type=2 AND ii.issue_no LIKE ? ESCAPE '!'))";
        $args[]=crs_like($number);$args[]=crs_like($number);
    }
    if ($shift){
        $sql.=' AND (s.employee_shift_id=? OR EXISTS (SELECT 1 FROM sales_invoice_links sli
          JOIN indent_issues ii ON ii.id=sli.indent_issue_id
          JOIN gun_assignments ga ON ga.id=ii.assignment_id
          WHERE sli.sale_id=s.id AND sli.link_type=2 AND ga.employee_shift_id=?))';
        $args[]=$shift;$args[]=$shift;
    }
    $sql.=' ORDER BY s.issued_at DESC,s.id DESC LIMIT '.(int)$cap;
    $q=$db->prepare($sql);$q->execute($args);
    $items=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $status=match((int)$r['status']){1=>'Draft',2=>'Final',3=>'Cancelled',default=>'Unknown'};
        $items[]=[
         'kind'=>'BILL','date'=>substr((string)$r['issued_at'],0,10),'number'=>(string)$r['document_no'],
         'customer_name'=>(string)$r['customer_name'],'customer_ref'=>encryptReference('credit-customer',(int)$r['group_id']),
         'vehicle_no'=>'','fuel_name'=>'','quantity'=>'','rate'=>'','amount'=>(string)$r['bill_amount'],
         'cashier'=>'','shift'=>$r['employee_shift_id']?(string)$r['employee_shift_id']:'',
         'driver_name'=>'','beneficiary_name'=>'', 'status'=>$status,
         'invoice_ref'=>encryptReference('credit-invoice',(int)$r['id']),'bill_no'=>(string)$r['document_no'],
        ];
    }
    return $items;
}
function crs_vehicles(PDO $db,int $branch,string $from,string $to,string $vehicle): array {
    if ($vehicle==='') crs_fail('Enter a Vehicle Number.');
    $norm=preg_replace('/[\s-]+/u','',mb_strtoupper($vehicle,'UTF-8'));
    $sql="SELECT ic.id,ic.name AS beneficiary_name,ic.vehicle_no,ic.status,ig.id AS group_id,ig.name AS customer_name,
      (SELECT COUNT(*) FROM indent_issues ii JOIN operational_days od ON od.id=ii.operational_day_id
       WHERE ii.indent_customer_id=ic.id AND od.branch_id=ig.branch_id AND od.business_date BETWEEN ? AND ? AND ii.status=1) AS credit_slips
      FROM indent_customers ic JOIN indent_groups ig ON ig.id=ic.indent_group_id
      WHERE ig.branch_id=? AND ic.vehicle_no IS NOT NULL AND
       REPLACE(REPLACE(UPPER(ic.vehicle_no),' ',''),'-','') LIKE ? ESCAPE '!'
      ORDER BY ig.name,ic.vehicle_no,ic.id LIMIT 501";
    $q=$db->prepare($sql);$q->execute([$from,$to,$branch,crs_like($norm)]);
    $rows=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $rows[]=['kind'=>'VEHICLE','date'=>'','number'=>'','customer_name'=>(string)$r['customer_name'],
          'customer_ref'=>encryptReference('credit-customer',(int)$r['group_id']),
          'vehicle_no'=>(string)$r['vehicle_no'],'fuel_name'=>'','quantity'=>'','rate'=>'','amount'=>'',
          'cashier'=>'','shift'=>'','driver_name'=>'','beneficiary_name'=>(string)$r['beneficiary_name'],
          'status'=>(int)$r['status']===1?'Active':'Inactive','invoice_ref'=>'','bill_no'=>'',
          'slip_count'=>(int)$r['credit_slips']];
    }
    return $rows;
}
try {
    if(request_method()!=='GET')crs_fail('Only read-only GET requests are supported.',405);
    $access=require_permission('credit-search.php',ACTION_VIEW);
    $db=db();$branch=crs_branch($db,$access['user']);
    $view=(string)($_GET['view']??'options');
    if($view==='options')json_success('Search options loaded.',[
       'customers'=>crs_scope($db,$branch,0),'today'=>crs_today(),
       'allowed_actions'=>$access['actions']??[ACTION_VIEW],
    ]);
    if($view!=='search')crs_fail('Unknown search request.',404);
    $mode=crs_text($_GET['mode']??'slip','search mode',12);
    if(!in_array($mode,['slip','vehicle'],true))crs_fail('Invalid search mode.');
    $from=crs_date($_GET['from']??'','Start Date');$to=crs_date($_GET['to']??'','End Date');crs_range($from,$to);
    $results=[];
    if($mode==='slip'){
        $group=crs_group($db,$branch,$_GET['customer_ref']??'');
        $number=crs_text($_GET['number']??'','Slip / Bill No',50);
        $shift=crs_shift($_GET['shift']??'');
        $slips=crs_collect_slips($db,$branch,$from,$to,$group,$number,$shift,'');
        $bills=crs_collect_bills($db,$branch,$from,$to,$group,$number,$shift);
        if(count($slips)>500||count($bills)>500)crs_fail('Too many matching records. Narrow the date range or specify a number.',413);
        $results=array_merge($slips,$bills);
        $counts=['slips'=>count($slips),'bills'=>count($bills),'vehicles'=>0];
    }else{
        $vehicle=crs_text($_GET['vehicle_no']??'','Vehicle Number',30);
        if($vehicle==='')crs_fail('Enter a Vehicle Number.');
        $scope=crs_text($_GET['scope']??'customer','Search By',12);
        if(!in_array($scope,['customer','slips','both'],true))crs_fail('Invalid Vehicle Search mode.');
        $registered=in_array($scope,['customer','both'],true)?crs_vehicles($db,$branch,$from,$to,$vehicle):[];
        $slips=in_array($scope,['slips','both'],true)?crs_collect_slips($db,$branch,$from,$to,0,'',0,$vehicle):[];
        if(count($registered)>500||count($slips)>500)crs_fail('Too many matching vehicles or slips. Refine the Vehicle Number.',413);
        $results=array_merge($registered,$slips);
        $counts=['slips'=>count($slips),'bills'=>0,'vehicles'=>count($registered)];
    }
    usort($results,static function($a,$b){return strcmp((string)$b['date'],(string)$a['date']);});
    json_success('Credit search completed.', ['rows'=>$results,'counts'=>$counts,'total'=>count($results),'from'=>$from,'to'=>$to,'mode'=>$mode]);
} catch(Throwable $e){
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Credit Search API: '.$e->getMessage());
    json_error('Unable to search credit records. Check the PHP error log.',500);
}
