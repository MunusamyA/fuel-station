<?php
/** Fuel Station ERP: real fuel tanker purchase / compartment receipt posting. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function fp_fail(string $message, int $status = 422): never { throw new RuntimeException($message, $status); }
function fp_date($raw): string {
    $s = trim((string)$raw);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) fp_fail('Invalid purchase date.');
    return $s;
}
function fp_received($raw): string {
    $s = trim((string)$raw);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', str_replace('T', ' ', $s) . (strlen($s) === 16 ? ':00' : ''));
    if (!$d || $d->format('Y-m-d H:i:s') !== str_replace('T', ' ', $s) . (strlen($s) === 16 ? ':00' : '')) fp_fail('Enter a valid receipt date and time.');
    if ($d > new DateTimeImmutable('+2 minutes')) fp_fail('Receipt time cannot be in the future.');
    return $d->format('Y-m-d H:i:s');
}
function fp_text($raw, string $label, int $max, bool $required = false): string {
    if (!is_string($raw)) fp_fail('Invalid ' . $label . '.');
    $s = trim($raw);
    if (($required && $s === '') || mb_strlen($s, 'UTF-8') > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s)) fp_fail('Invalid ' . $label . '.');
    return $s;
}
/** Converts decimal input to integer thousandths or paise. No float accumulation. */
function fp_scaled($raw, string $label, int $places, int $maxWhole, bool $allowZero = false): int {
    if (!is_string($raw) && !is_int($raw) && !is_float($raw)) fp_fail('Invalid ' . $label . '.');
    $s = trim((string)$raw);
    if (!preg_match('/^\d{1,10}(?:\.\d{1,' . $places . '})?$/D', $s)) fp_fail('Invalid ' . $label . ' precision.');
    [$whole, $dec] = array_pad(explode('.', $s, 2), 2, '');
    if ((int)$whole > $maxWhole) fp_fail($label . ' is too large.');
    $scale = 10 ** $places;
    $n = (int)$whole * $scale + (int)str_pad($dec, $places, '0');
    if (!$allowZero && $n === 0) fp_fail($label . ' must be greater than zero.');
    return $n;
}
function fp_number(?string $raw, string $label, int $places, int $maxWhole, bool $signed = false): ?string {
    if ($raw === null || trim($raw) === '') return null;
    $value = trim($raw);
    $pattern = $signed ? '/^-?\d{1,8}(?:\.\d{1,' . $places . '})?$/D' : '/^\d{1,8}(?:\.\d{1,' . $places . '})?$/D';
    if (!preg_match($pattern, $value) || abs((float)$value) > $maxWhole) fp_fail('Invalid ' . $label . '.');
    return number_format((float)$value, $places, '.', '');
}
function fp_decimal(int $scaled, int $places): string {
    $scale = 10 ** $places;
    return (string)intdiv($scaled, $scale) . '.' . str_pad((string)($scaled % $scale), $places, '0', STR_PAD_LEFT);
}
function fp_scope(PDO $db, array $user, bool $lock = false): array {
    if ((int)($user['role_type'] ?? 0) === 2) fp_fail('Use a branch login for Fuel Purchases.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) fp_fail('Your account has no active branch.', 403);
    $s = $db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $s->execute([$branch]); $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) fp_fail('Your branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
function fp_selected_fuels(PDO $db, int $branch, int $company): array {
    $s = $db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_fuel_ids_v1' LIMIT 1");
    $s->execute([$branch]); $ids = json_decode((string)($s->fetchColumn() ?: '[]'), true);
    if (!is_array($ids)) $ids = [];
    $idset = [];
    foreach ($ids as $id) if (is_int($id) && $id > 0) $idset[$id] = true;
    $s = $db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND status=1 ORDER BY name,id');
    $s->execute([$company]);
    return array_values(array_filter($s->fetchAll(PDO::FETCH_ASSOC), static fn($r) => isset($idset[(int)$r['id']])));
}
function fp_catalog(PDO $db, int $branch, int $company): array {
    $s = $db->prepare('SELECT id,name FROM suppliers WHERE company_id=? AND status=1 ORDER BY name');
    $s->execute([$company]); $suppliers = $s->fetchAll(PDO::FETCH_ASSOC);
    $s = $db->prepare('SELECT id,tank_code,fuel_type_id,capacity_litres FROM fuel_tanks WHERE branch_id=? AND status=1 ORDER BY tank_code,id');
    $s->execute([$branch]); $tanks = $s->fetchAll(PDO::FETCH_ASSOC);
    return ['fuels'=>fp_selected_fuels($db,$branch,$company),'suppliers'=>$suppliers,'tanks'=>$tanks,'compartment_codes'=>['C1','C2','C3','C4','C5','C6']];
}
function fp_list(PDO $db, int $branch, string $date, string $search, int $page, int $size): array {
    $like = '%' . $search . '%';
    $where = 'p.branch_id=? AND p.invoice_date=? AND p.status=2 AND (p.invoice_no LIKE ? OR COALESCE(p.vehicle_no,\'\') LIKE ? OR s.name LIKE ?)';
    $params = [$branch,$date,$like,$like,$like];
    $count = $db->prepare('SELECT COUNT(*) FROM purchases p JOIN suppliers s ON s.id=p.supplier_id WHERE ' . $where);
    $count->execute($params); $total = (int)$count->fetchColumn();
    $stmt = $db->prepare('SELECT p.id,p.invoice_date,p.invoice_no,p.vehicle_no,p.notes,s.name AS supplier_name,
      COALESCE(SUM(COALESCE(pi.line_amount,ROUND(pi.quantity*pi.rate*(1+pi.tax_rate/100),2))),0) AS total_amount,COALESCE(SUM(pi.quantity),0) AS total_litres
      FROM purchases p JOIN suppliers s ON s.id=p.supplier_id
      LEFT JOIN purchase_items pi ON pi.purchase_id=p.id AND pi.item_type=1
      WHERE ' . $where . ' GROUP BY p.id,p.invoice_date,p.invoice_no,p.vehicle_no,p.notes,s.name
      ORDER BY p.invoice_date DESC,p.id DESC LIMIT ' . (int)$size . ' OFFSET ' . (int)(($page-1)*$size));
    $stmt->execute($params); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return ['rows'=>[], 'total'=>$total, 'page'=>$page, 'size'=>$size];
    $ids = array_map(static fn($r)=>(int)$r['id'], $rows);
    $marks = implode(',',array_fill(0,count($ids),'?'));
    $detail = $db->prepare('SELECT pi.purchase_id,pi.quantity,COALESCE(pi.line_amount,ROUND(pi.quantity*pi.rate*(1+pi.tax_rate/100),2)) AS line_amount,ft.name AS fuel_name,t.tank_code,fc.compartment_code
      FROM purchase_items pi JOIN fuel_tanks t ON t.id=pi.tank_id JOIN fuel_types ft ON ft.id=t.fuel_type_id
      LEFT JOIN fuel_purchase_compartments fc ON fc.id=pi.fuel_compartment_id
      WHERE pi.purchase_id IN (' . $marks . ') AND pi.item_type=1 ORDER BY pi.purchase_id,ft.name,fc.compartment_code,t.tank_code');
    $detail->execute($ids); $grouped=[];
    foreach ($detail->fetchAll(PDO::FETCH_ASSOC) as $item) $grouped[(int)$item['purchase_id']][]=$item;
    foreach ($rows as &$row) $row['details']=$grouped[(int)$row['id']]??[];
    unset($row);
    return ['rows'=>$rows,'total'=>$total,'page'=>$page,'size'=>$size];
}
function fp_csv_report(PDO $db,int $branch,string $date): never {
    $s=$db->prepare('SELECT p.invoice_date,p.invoice_no,p.vehicle_no,s.name AS supplier_name,ft.name AS fuel_name,
      fc.compartment_code,t.tank_code,pi.quantity,COALESCE(pi.line_amount,ROUND(pi.quantity*pi.rate*(1+pi.tax_rate/100),2)) AS line_amount,p.notes
      FROM purchases p JOIN suppliers s ON s.id=p.supplier_id
      JOIN purchase_items pi ON pi.purchase_id=p.id AND pi.item_type=1
      JOIN fuel_tanks t ON t.id=pi.tank_id JOIN fuel_types ft ON ft.id=t.fuel_type_id
      LEFT JOIN fuel_purchase_compartments fc ON fc.id=pi.fuel_compartment_id
      WHERE p.branch_id=? AND p.status=2 AND p.invoice_date=? ORDER BY p.id,fc.compartment_code,t.tank_code');
    $s->execute([$branch,$date]);
    while (ob_get_level()>0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fuel-purchases-' . $date . '.csv"');
    $out=fopen('php://output','wb');
    fputcsv($out,['Date','Invoice','Vehicle','Supplier','Fuel','Compartment','Receiving Tank','Quantity (L)','Invoice Amount (INR)','Notes']);
    while ($r=$s->fetch(PDO::FETCH_NUM)) {
        foreach ($r as &$v) if (is_string($v) && preg_match('/^[\s]*[=+@-]/u', $v)) $v="'".$v;
        unset($v); fputcsv($out,$r);
    }
    fclose($out); exit;
}

try {
    $method = request_method();
    $op = $method === 'GET' ? (string)($_GET['view'] ?? 'bootstrap') : (string)(request_data()['operation'] ?? '');
    $needed = $method==='GET' ? ($op==='report' ? ACTION_EXPORT_CSV : ACTION_VIEW) : ($op==='supplier_add' ? ACTION_CREATE : ACTION_POST);
    $access = require_permission('fuel-purchases.php',$needed);
    if ($method==='POST' && !in_array(ACTION_CREATE,$access['actions'],true)) fp_fail('Create permission is also required to post a purchase.',403);
    $db=db(); [$branch,$company]=fp_scope($db,$access['user']);
    if ($method==='GET') {
        if ($op==='bootstrap') json_success('Purchase options loaded.',fp_catalog($db,$branch,$company)+['allowed_actions'=>$access['actions']]);
        $date=fp_date($_GET['date']??date('Y-m-d'));
        if ($op==='report') fp_csv_report($db,$branch,$date);
        if ($op==='list') {
            $search=trim((string)($_GET['search']??''));
            if(mb_strlen($search)>80)fp_fail('Search text is too long.');
            $page=max(1,min(100000,(int)($_GET['page']??1)));
            $size=(int)($_GET['size']??25);if(!in_array($size,[10,25,50,100],true))$size=25;
            json_success('Purchases loaded.',fp_list($db,$branch,$date,$search,$page,$size));
        }
        fp_fail('Unknown report request.',404);
    }
    if ($method==='POST' && $op==='supplier_add') {
        $data=request_data();
        $name=fp_text($data['name']??'','supplier name',150,true);
        $phone=fp_text($data['phone']??'','phone',20);
        $gstin=strtoupper(fp_text($data['gstin']??'','GSTIN',15));
        $check=$db->prepare('SELECT id FROM suppliers WHERE company_id=? AND LOWER(name)=LOWER(?) LIMIT 1');
        $check->execute([$company,$name]);
        if($check->fetchColumn())fp_fail('Supplier already exists. Choose it from the list.',409);
        $stmt=$db->prepare('INSERT INTO suppliers(company_id,name,phone,gstin,status) VALUES(?,?,?,?,1)');
        $stmt->execute([$company,$name,$phone?:null,$gstin?:null]);
        $id=(int)$db->lastInsertId();
        audit_log((int)$access['user']['id'],ACTION_CREATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['supplier_id'=>$id,'name'=>$name]]);
        json_success('Supplier added.',['id'=>$id]);
    }
    if ($method!=='POST' || $op!=='post') fp_fail('Unsupported purchase action.',405);
    $data=request_data();
    $date=fp_date($data['invoice_date']??'');
    $received=fp_received($data['received_at']??'');
    $supplier=(int)($data['supplier_id']??0);
    $invoice=fp_text($data['invoice_no']??'','invoice number',60,true);
    $vehicle=fp_text($data['vehicle_no']??'','vehicle number',30);
    $notes=fp_text($data['notes']??'','notes',500);
    $token=fp_text($data['request_token']??'','request token',36,true);
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',$token)) fp_fail('Invalid request token.');
    $fuels=$data['fuels']??null;
    if ($supplier<1 || !is_array($fuels) || !$fuels || count($fuels)>12) fp_fail('Select a supplier and at least one fuel.');
    $actor=(int)$access['user']['id'];
    $db->beginTransaction();
    try {
        [$branch,$company]=fp_scope($db,$access['user'],true);
        $existing=$db->prepare('SELECT id FROM purchases WHERE branch_id=? AND request_token=? LIMIT 1');
        $existing->execute([$branch,$token]); $previous=(int)$existing->fetchColumn();
        if($previous){$db->commit();json_success('This purchase was already posted.',['purchase_id'=>$previous,'already_saved'=>true]);}
        $s=$db->prepare('SELECT id FROM suppliers WHERE id=? AND company_id=? AND status=1 LIMIT 1');
        $s->execute([$supplier,$company]);if(!$s->fetchColumn())fp_fail('Select an active supplier belonging to this business.');
        $s=$db->prepare('SELECT status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1 FOR UPDATE');
        $s->execute([$branch,substr($received,0,10)]);
        $dayStatus=$s->fetchColumn();if($dayStatus!==false && (int)$dayStatus!==1)fp_fail('Cannot receive fuel into a day that is pending close or closed.',409);
        $selected=[];foreach(fp_selected_fuels($db,$branch,$company) as $f)$selected[(int)$f['id']]=$f['name'];
        $s=$db->prepare('SELECT id,fuel_type_id,tank_code,capacity_litres FROM fuel_tanks WHERE branch_id=? AND status=1 FOR UPDATE');
        $s->execute([$branch]);$tankMap=[];foreach($s->fetchAll(PDO::FETCH_ASSOC) as $t)$tankMap[(int)$t['id']]=$t;
        $validated=[];$usedFuels=[];$usedCompartments=[];$incomingByTank=[];$grandCents=0;
        foreach($fuels as $f){
            if(!is_array($f))fp_fail('Invalid fuel group.');
            $fuelId=(int)($f['fuel_type_id']??0);
            if(!isset($selected[$fuelId])||isset($usedFuels[$fuelId]))fp_fail('Fuel is inactive, unselected, or submitted twice.');
            $usedFuels[$fuelId]=true;
            $qty=fp_scaled($f['quantity']??'','fuel total quantity',3,99999999);
            $money=fp_scaled($f['amount']??'','fuel total amount',2,999999999);
            $grandCents+=$money;
            $comps=$f['compartments']??null;
            if(!is_array($comps)||!$comps||count($comps)>12)fp_fail('Select at least one compartment for '.$selected[$fuelId].'.');
            $sum=0;$validComps=[];
            foreach($comps as $c){
                if(!is_array($c))fp_fail('Invalid compartment.');
                $code=trim((string)($c['code']??''));
                if(!preg_match('/^C(?:[1-9]|1[0-2])$/D',$code)||isset($usedCompartments[$code]))fp_fail('A compartment must have one fuel only.');
                $usedCompartments[$code]=true;
                $acc=trim((string)($c['accuracy']??'Normal'));
                if(!in_array($acc,['Normal','Above','Below'],true))fp_fail('Invalid accuracy choice.');
                $measurement=[
                    'dip'=>fp_number(isset($c['dip'])?(string)$c['dip']:null,'Dip',2,999999),
                    'temperature'=>fp_number(isset($c['temperature'])?(string)$c['temperature']:null,'Temperature',2,9999,true),
                    'buoyancy'=>fp_number(isset($c['buoyancy'])?(string)$c['buoyancy']:null,'Buoyancy',3,999999),
                    'density'=>fp_number(isset($c['density'])?(string)$c['density']:null,'Density',3,999999),
                ];
                $transfers=$c['transfers']??null;
                if(!is_array($transfers)||!$transfers||count($transfers)>30)fp_fail('Enter tank transfer litres for '.$code.'.');
                $saved=[];$seenTanks=[];
                foreach($transfers as $entry){
                    if(!is_array($entry))fp_fail('Invalid tank transfer.');
                    $tankId=(int)($entry['tank_id']??0);
                    if(!isset($tankMap[$tankId]) || (int)$tankMap[$tankId]['fuel_type_id']!==$fuelId || isset($seenTanks[$tankId])) fp_fail('A selected tank is missing or has the wrong fuel type.');
                    $seenTanks[$tankId]=true;
                    $litres=fp_scaled($entry['quantity']??'','tank transfer litres',3,99999999);
                    if($litres>(int)round((float)$tankMap[$tankId]['capacity_litres']*1000))fp_fail('A single transfer exceeds the tank capacity.');
                    $incomingByTank[$tankId]=($incomingByTank[$tankId]??0)+$litres;
                    if($incomingByTank[$tankId]>(int)round((float)$tankMap[$tankId]['capacity_litres']*1000))fp_fail('Total received for '.$tankMap[$tankId]['tank_code'].' exceeds its physical capacity.');
                    $sum+=$litres;$saved[]=['tank_id'=>$tankId,'qty'=>$litres];
                }
                $validComps[]=['code'=>$code,'accuracy'=>$acc,'measurements'=>$measurement,'transfers'=>$saved];
            }
            if($sum!==$qty)fp_fail($selected[$fuelId].': total litres must equal the sum of all tank transfers (3 decimals).');
            $validated[]=['fuel_id'=>$fuelId,'qty'=>$qty,'amount'=>$money,'comps'=>$validComps];
        }
        // A posted purchase is immutable. The transaction below creates all linked rows or none.
        $s=$db->prepare('INSERT INTO purchases (branch_id,supplier_id,invoice_no,invoice_date,status,vehicle_no,notes,created_by,request_token) VALUES(?,?,?,?,2,?,?,?,?)');
        $s->execute([$branch,$supplier,$invoice,$date,$vehicle?:null,$notes?:null,$actor,$token]);
        $purchaseId=(int)$db->lastInsertId();
        $compStmt=$db->prepare('INSERT INTO fuel_purchase_compartments (purchase_id,fuel_type_id,compartment_code,dip_mm,temperature_c,buoyancy,density,accuracy) VALUES(?,?,?,?,?,?,?,?)');
        $itemStmt=$db->prepare('INSERT INTO purchase_items (purchase_id,item_type,tank_id,lube_product_id,quantity,rate,tax_rate,received_at,fuel_compartment_id,line_amount) VALUES(?,1,?,NULL,?,?,0,?,?,?)');
        foreach($validated as $group){
            $flat=[];foreach($group['comps'] as $ci=>$comp)foreach($comp['transfers'] as $tr)$flat[]=['ci'=>$ci]+$tr;
            $remaining=$group['amount'];$n=count($flat);
            foreach($flat as $i=>&$tr){
                // Last allocation takes the cent remainder: sum(line_amount) EXACTLY equals invoice fuel total.
                $cent=erp_calc_purchase_allocated_cents($group['amount'],$tr['qty'],$group['qty'],$remaining,$i===$n-1);
                $tr['cents']=$cent;$remaining-=$cent;
            }unset($tr);
            $byComp=[];foreach($flat as $a)$byComp[$a['ci']][]=$a;
            foreach($group['comps'] as $ci=>$comp){
                $m=$comp['measurements'];
                $compStmt->execute([$purchaseId,$group['fuel_id'],$comp['code'],$m['dip'],$m['temperature'],$m['buoyancy'],$m['density'],$comp['accuracy']]);
                $compId=(int)$db->lastInsertId();
                foreach($byComp[$ci]??[] as $a){
                    $q=fp_decimal($a['qty'],3);$amt=fp_decimal($a['cents'],2);
                    $rate=erp_calc_purchase_unit_rate($a['cents'],$a['qty']);
                    $itemStmt->execute([$purchaseId,$a['tank_id'],$q,$rate,$received,$compId,$amt]);
                }
            }
        }
        $db->commit();
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    audit_log($actor,ACTION_POST,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$purchaseId,'new_data'=>['invoice_no'=>$invoice,'invoice_date'=>$date,'received_at'=>$received,'total_amount'=>fp_decimal($grandCents,2),'status'=>'posted']]);
    json_success('Fuel purchase posted. Tank receipts were saved.', ['purchase_id'=>$purchaseId,'total_amount'=>fp_decimal($grandCents,2)]);
} catch (Throwable $e) {
    $code=(int)$e->getCode();
    if($e instanceof PDOException && $e->getCode()==='23000') json_error('Duplicate supplier invoice or request; refresh the purchase list before retrying.',409);
    if($e instanceof RuntimeException) json_error($e->getMessage(),$code>=400&&$code<=499?$code:422);
    error_log('Fuel purchase failure: '.$e->getMessage());
    json_error('Could not complete the purchase. Check the PHP error log.',500);
}
