<?php
/** Loyalty customer register, verified credit-slip points, redemption and history. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function lc_fail(string $message, int $status=422): never { throw new RuntimeException($message,$status); }
function lc_name(mixed $input, string $label='name', int $limit=150): string {
    if (!is_string($input) && !is_numeric($input)) lc_fail('Invalid '.$label.'.');
    $v=trim(preg_replace('/\s+/u',' ',(string)$input) ?? '');
    if ($v==='' || mb_strlen($v)>$limit) lc_fail('Enter a valid '.$label.'.');
    return $v;
}
function lc_mobile(mixed $input): string {
    $v=trim((string)$input);
    if (!preg_match('/^[6-9][0-9]{9}$/D',$v)) lc_fail('Mobile number must contain 10 valid Indian digits.');
    return $v;
}
function lc_vehicle_type(mixed $input): ?string {
    $v=strtoupper(trim((string)($input??'')));
    if($v==='')return null;
    if(!in_array($v,['TWO_WHEELER','FOUR_WHEELER','OTHERS'],true))lc_fail('Invalid vehicle type.');
    return $v;
}
function lc_qr(mixed $input): string {
    $v=strtoupper(trim((string)$input));
    if ($v!=='' && !preg_match('/^[A-Z0-9_-]{4,80}$/D',$v)) lc_fail('QR code must use 4–80 letters, digits, - or _.');
    return $v ?: 'LY-'.strtoupper(bin2hex(random_bytes(10)));
}
function lc_date(mixed $input): string {
    $v=trim((string)$input);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if (!$d || $d->format('Y-m-d')!==$v) lc_fail('Choose a valid date.');
    return $v;
}
function lc_scope(array $user): array {
    if ((int)($user['role_type']??0)===2) lc_fail('This module requires a business login.',403);
    $branch=(int)($user['branch_id']??0);$company=(int)($user['company_id']??0);
    if ($branch<1 || $company<1) lc_fail('No active business branch assigned.',403);
    return [$branch,$company,(int)$user['id']];
}
function lc_customer(PDO $db,int $branch,int $id,bool $lock=false): array {
    if ($id<1) lc_fail('Invalid customer.',422);
    $q=$db->prepare('SELECT id,branch_id,name,mobile,qr_code,vehicle_type,status,joined_at FROM loyalty_customers WHERE branch_id=? AND id=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch,$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r) lc_fail('Customer not found in your branch.',404);
    return $r;
}
function lc_from_ref(PDO $db,int $branch,string $ref,bool $lock=false): array {
    try{$id=decryptReference($ref,'loyalty-customer');}catch(Throwable $e){lc_fail('Invalid or expired customer link.',400);}
    return lc_customer($db,$branch,$id,$lock);
}
function lc_points(PDO $db,int $branch,int $id): int {
    $q=$db->prepare('SELECT COALESCE(SUM(points_delta),0) FROM loyalty_point_entries WHERE branch_id=? AND loyalty_customer_id=?');
    $q->execute([$branch,$id]);return (int)$q->fetchColumn();
}
function lc_rules(PDO $db,int $branch): array {
    $q=$db->prepare('SELECT points_per_100_rupees,rupees_per_point,petrol_points_per_litre,diesel_points_per_litre FROM loyalty_reward_settings WHERE branch_id=?');
    $q->execute([$branch]);return $q->fetch(PDO::FETCH_ASSOC) ?: ['points_per_100_rupees'=>'0','rupees_per_point'=>'0','petrol_points_per_litre'=>'0','diesel_points_per_litre'=>'0'];
}
function lc_open_day(PDO $db,int $branch): string {
    $q=$db->prepare('SELECT business_date FROM operational_days WHERE branch_id=? AND status=1 ORDER BY business_date DESC LIMIT 1');
    $q->execute([$branch]);$date=$q->fetchColumn();
    if (!$date) lc_fail('Open today\'s operational day before posting points or redemption.',409);
    return (string)$date;
}
function lc_rows(PDO $db,int $branch): array {
    $q=$db->prepare('SELECT c.id,c.name,c.mobile,c.qr_code,c.vehicle_type,c.status,c.joined_at,
      COALESCE(p.points,0) AS points,COALESCE(p.visits,0) AS visits,
      COALESCE(p.spent,0) AS spent,p.last_visit
      FROM loyalty_customers c
      LEFT JOIN (SELECT loyalty_customer_id,SUM(points_delta) AS points,
        SUM(CASE WHEN entry_type=\'EARN\' THEN 1 ELSE 0 END) AS visits,
        SUM(CASE WHEN entry_type=\'EARN\' THEN amount ELSE 0 END) AS spent,
        MAX(CASE WHEN entry_type=\'EARN\' THEN entry_date ELSE NULL END) AS last_visit
        FROM loyalty_point_entries WHERE branch_id=? GROUP BY loyalty_customer_id) p ON p.loyalty_customer_id=c.id
      WHERE c.branch_id=? ORDER BY c.joined_at DESC,c.id DESC');
    $q->execute([$branch,$branch]);$out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$r['ref']=encryptReference('loyalty-customer',(int)$r['id']);unset($r['id']);$r['points']=(int)$r['points'];$r['visits']=(int)$r['visits'];$out[]=$r;}
    return $out;
}
function lc_xlsx_rows(string $tmp): array {
    if (!class_exists('ZipArchive') || !class_exists('SimpleXMLElement')) lc_fail('XLSX import needs PHP ZIP and SimpleXML extensions.',500);
    $zip=new ZipArchive();if ($zip->open($tmp)!==true) lc_fail('Invalid XLSX file.');
    try {
        if($zip->numFiles>200) lc_fail('XLSX has too many internal files.');
        $total=0;for($i=0;$i<$zip->numFiles;$i++){$s=$zip->statIndex($i);$total+=(int)($s['size']??0);if($total>12000000) lc_fail('XLSX expanded size is too large.');}
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        if(!is_string($sheet)||$sheet==='') lc_fail('Only a first-worksheet XLSX template is supported.');
        $strings=[];$xml=$zip->getFromName('xl/sharedStrings.xml');
        if(is_string($xml)){
            if(stripos($xml,'<!DOCTYPE')!==false) lc_fail('Invalid XLSX XML.');
            $sx=simplexml_load_string($xml,'SimpleXMLElement',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            if(!$sx) lc_fail('Invalid XLSX shared strings.');
            foreach($sx->si as $si){$parts=$si->xpath('.//*[local-name()="t"]')?:[];$strings[]=implode('',array_map(static fn($x)=>(string)$x,$parts));}
        }
        if(stripos($sheet,'<!DOCTYPE')!==false) lc_fail('Invalid XLSX worksheet XML.');
        $sx=simplexml_load_string($sheet,'SimpleXMLElement',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        if(!$sx) lc_fail('Invalid XLSX worksheet.');
        $rows=[];
        foreach(($sx->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: []) as $row){
            $values=[];
            foreach(($row->xpath('./*[local-name()="c"]') ?: []) as $cell){
                $ref=(string)$cell['r'];if(!preg_match('/^([A-Z]{1,3})[0-9]+$/',$ref,$match))continue;
                $pos=0;foreach(str_split($match[1]) as $ch)$pos=$pos*26+ord($ch)-64;$pos--;
                if($pos>15)continue;
                $kind=(string)$cell['t'];$value=(string)$cell->v;
                if($kind==='s')$value=$strings[(int)$value]??'';
                elseif($kind==='inlineStr'){$parts=$cell->xpath('.//*[local-name()="t"]')?:[];$value=implode('',array_map(static fn($x)=>(string)$x,$parts));}
                $values[$pos]=trim($value);
            }
            if(!$values)continue;$rows[]=$values;
            if(count($rows)>501) lc_fail('Maximum 500 data rows per XLSX import.');
        }
        if(count($rows)<2) lc_fail('XLSX must contain header and at least one customer.');
        $header=array_map(static fn($v)=>strtolower(preg_replace('/[\s_]+/','',trim($v))),$rows[0]);
        if(($header[0]??'')!=='name'||!in_array($header[1]??'',['mobile','mobilenumber'],true)) lc_fail('XLSX columns must start with Name, Mobile, QR Code.');
        $result=[];foreach(array_slice($rows,1) as $index=>$r){
            $name=trim((string)($r[0]??''));$mobile=trim((string)($r[1]??''));$qr=trim((string)($r[2]??''));
            if($name===''&&$mobile===''&&$qr==='')continue;
            $result[]=['row'=>$index+2,'name'=>$name,'mobile'=>$mobile,'qr_code'=>$qr];
        }
        if(!$result) lc_fail('No customer rows found.');
        return $result;
    }finally{$zip->close();}
}

try{
    $method=request_method();$data=$method==='POST'?request_data():[];
    $op=$method==='GET'?(string)($_GET['view']??'list'):(string)($data['operation']??($_POST['operation']??''));
    $action=$method==='GET'?($op==='redeem_csv'?ACTION_EXPORT_CSV:ACTION_VIEW):match($op){'create','import_rows'=>ACTION_CREATE,'update'=>ACTION_UPDATE,'status'=>(int)($data['status']??-1)===0?ACTION_DELETE:ACTION_UPDATE,'redeem'=>ACTION_APPLY_DISCOUNT,'link_slip'=>ACTION_POST,'preview_xlsx'=>ACTION_CREATE,default=>ACTION_VIEW};
    $access=require_permission('loyalty-customers.php',$action);
    [$branch,$company,$actor]=lc_scope($access['user']);$db=db();
    if($method==='GET'){
        if($op==='template'){
            if(!class_exists('ZipArchive'))lc_fail('PHP ZIP extension is required for Excel templates.',500);
            $path=tempnam(sys_get_temp_dir(),'loyaltyxlsx_');if(!$path)lc_fail('Could not create a temporary file.',500);
            $zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)lc_fail('Could not build XLSX template.',500);
            $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Loyalty Customers" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/worksheets/sheet1.xml','<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c><c r="B1" t="inlineStr"><is><t>Mobile</t></is></c><c r="C1" t="inlineStr"><is><t>QR Code</t></is></c></row></sheetData></worksheet>');$zip->close();
            while(ob_get_level()>0)ob_end_clean();header_remove('Content-Type');header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="loyalty-customers-template.xlsx"');header('Content-Length: '.filesize($path));readfile($path);unlink($path);exit;
        }
        if($op==='redeem_csv'){
            $from=lc_date($_GET['from']??'');$to=lc_date($_GET['to']??'');if($from>$to)lc_fail('Start date is after end date.');
            $q=$db->prepare("SELECT c.name,c.mobile,p.entry_date,p.points_delta,p.amount,p.redeem_as,p.notes,p.created_at FROM loyalty_point_entries p JOIN loyalty_customers c ON c.id=p.loyalty_customer_id AND c.branch_id=p.branch_id WHERE p.branch_id=? AND p.entry_type='REDEEM' AND p.entry_date BETWEEN ? AND ? ORDER BY p.entry_date,p.id LIMIT 10000");$q->execute([$branch,$from,$to]);
            while(ob_get_level()>0)ob_end_clean();header_remove('Content-Type');header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="loyalty-redeem-report.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Customer','Mobile','Date','Points Redeemed','Reward Value (INR)','Redeem As','Notes','Recorded At']);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){foreach($r as &$v){$v=(string)($v??'');if(preg_match('/^[=+@\-\t\r]/u',$v))$v="'".$v;}unset($v);$r['points_delta']=(string)abs((int)$r['points_delta']);fputcsv($out,array_values($r));}fclose($out);exit;
        }
        if($op==='list'){
            $rows=lc_rows($db,$branch);
            $active=count(array_filter($rows,static fn($r)=>(int)$r['status']===1));
            json_success('Loyalty customers loaded.',['rows'=>$rows,'stats'=>['total'=>count($rows),'active'=>$active,'inactive'=>count($rows)-$active,'points'=>array_sum(array_column($rows,'points'))], 'allowed_actions'=>$access['actions']]);
        }
        if($op==='detail'){
            $c=lc_from_ref($db,$branch,(string)($_GET['ref']??''));
            $id=(int)$c['id'];$ref=encryptReference('loyalty-customer',$id);unset($c['id']);$c['ref']=$ref;
            $rows=$db->prepare('SELECT entry_type,points_delta,entry_date,source_type,source_id,fuel_type_id,litres,rate,amount,vehicle_no,redeem_as,notes,created_at FROM loyalty_point_entries WHERE branch_id=? AND loyalty_customer_id=? ORDER BY entry_date DESC,id DESC LIMIT 1000');
            $rows->execute([$branch,$id]);$entries=$rows->fetchAll(PDO::FETCH_ASSOC);
            $earned=array_values(array_filter($entries,static fn($x)=>$x['entry_type']==='EARN'));
            $redeemed=array_values(array_filter($entries,static fn($x)=>$x['entry_type']==='REDEEM'));
            $days=count($earned)?max(1,(strtotime((string)$earned[0]['entry_date'])-strtotime((string)end($earned)['entry_date']))/86400/30.44):0;
            $c['points']=lc_points($db,$branch,$id);
            $c['visits']=count($earned);$c['spent']=round(array_sum(array_column($earned,'amount')),2);
            $c['last_visit']=$earned[0]['entry_date']??null;
            $c['avg_visits_per_month']=$days?round(count($earned)/max(1,$days),1):0;
            $fuel=$db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND status=1 ORDER BY name');$fuel->execute([$company]);
            $month=$db->prepare('SELECT DATE_FORMAT(entry_date,\'%Y-%m\') AS month,SUM(amount) AS total FROM loyalty_point_entries WHERE branch_id=? AND loyalty_customer_id=? AND entry_type=\'EARN\' GROUP BY DATE_FORMAT(entry_date,\'%Y-%m\') ORDER BY month DESC LIMIT 6');$month->execute([$branch,$id]);
            json_success('Loyalty customer loaded.',['customer'=>$c,'earned'=>$earned,'redeemed'=>$redeemed,'months'=>$month->fetchAll(PDO::FETCH_ASSOC),'fuels'=>$fuel->fetchAll(PDO::FETCH_ASSOC),'settings'=>lc_rules($db,$branch),'allowed_actions'=>$access['actions']]);
        }
        lc_fail('Unknown request.',404);
    }
    if($method!=='POST') lc_fail('Unsupported request method.',405);
    if($op==='preview_xlsx'){
        $file=$_FILES['file']??null;
        if(!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) lc_fail('Choose a valid XLSX file.');
        if((int)$file['size']>2097152||!preg_match('/\.xlsx$/i',(string)$file['name'])) lc_fail('Upload an XLSX file up to 2MB.');
        $rows=lc_xlsx_rows((string)$file['tmp_name']);json_success('Review the imported rows before saving.',['rows'=>$rows]);
    }
    if($op==='create'||$op==='import_rows'){
        $raw=$op==='create'?[['name'=>$data['name']??'','mobile'=>$data['mobile']??'','qr_code'=>$data['qr_code']??'','vehicle_type'=>$data['vehicle_type']??'']]:($data['rows']??null);
        if(!is_array($raw)||count($raw)<1||count($raw)>500)lc_fail('Supply 1 to 500 customer rows.');
        $clean=[];$seen=[];$qseen=[];
        foreach($raw as $r){if(!is_array($r))lc_fail('Invalid customer row.');$name=lc_name($r['name']??'');$mobile=lc_mobile($r['mobile']??'');$qr=lc_qr($r['qr_code']??'');
            if(isset($seen[$mobile])||isset($qseen[$qr]))lc_fail('Duplicate mobile or QR code in the import: '.$mobile);$seen[$mobile]=true;$qseen[$qr]=true;
            $clean[]=[$branch,$name,$mobile,$qr,lc_vehicle_type($r['vehicle_type']??null),$actor];}
        $db->beginTransaction();try{
            $q=$db->prepare('INSERT INTO loyalty_customers(branch_id,name,mobile,qr_code,vehicle_type,created_by) VALUES(?,?,?,?,?,?)');
            foreach($clean as $record)$q->execute($record);$db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')lc_fail('Mobile number or QR code already exists for this branch.',409);throw $e;}
        json_success(count($clean).' loyalty customer(s) saved.',['count'=>count($clean)]);
    }
    if($op==='update'||$op==='status'){
        $ref=(string)($data['ref']??'');$customer=lc_from_ref($db,$branch,$ref);$id=(int)$customer['id'];
        if($op==='update'){$name=lc_name($data['name']??'');$mobile=lc_mobile($data['mobile']??'');
            try{$db->prepare('UPDATE loyalty_customers SET name=?,mobile=?,vehicle_type=?,updated_by=? WHERE branch_id=? AND id=?')->execute([$name,$mobile,lc_vehicle_type($data['vehicle_type']??null),$actor,$branch,$id]);}
            catch(PDOException $e){if($e->getCode()==='23000')lc_fail('Mobile number is already registered.',409);throw $e;}
            json_success('Customer updated.');}
        $status=(int)($data['status']??-1);if(!in_array($status,[0,1],true))lc_fail('Invalid status.');
        $db->prepare('UPDATE loyalty_customers SET status=?,updated_by=? WHERE branch_id=? AND id=?')->execute([$status,$actor,$branch,$id]);
        json_success($status?'Customer reactivated.':'Customer deactivated. Points history is preserved.');
    }
    if($op==='link_slip'){
        $ref=(string)($data['ref']??'');$slip=lc_name($data['slip_no']??'','posted credit slip number',50);
        $date=lc_date($data['slip_date']??'');$businessDate=lc_open_day($db,$branch);
        $db->beginTransaction();try{
            $c=lc_from_ref($db,$branch,$ref,true);if((int)$c['status']!==1)lc_fail('Customer is inactive.',409);
            if($date<substr((string)$c['joined_at'],0,10))lc_fail('Only visits on or after the loyalty enrollment date can earn points.',409);
            $settings=lc_rules($db,$branch);
            $q=$db->prepare('SELECT i.id,i.issue_no,i.quantity,i.rate,i.issued_at,ic.mobile AS linked_mobile,ic.vehicle_no,g.fuel_type_id,ft.name AS fuel_type_name
               FROM indent_issues i
               JOIN operational_days d ON d.id=i.operational_day_id
               JOIN indent_customers ic ON ic.id=i.indent_customer_id
               JOIN indent_groups ig ON ig.id=ic.indent_group_id
               JOIN gun_assignments a ON a.id=i.assignment_id
               JOIN fuel_guns g ON g.id=a.gun_id
               JOIN fuel_types ft ON ft.id=g.fuel_type_id AND ft.company_id=?
               WHERE d.branch_id=? AND ig.branch_id=? AND i.status=1 AND DATE(i.issued_at)=? AND i.issue_no=? AND g.branch_id=? LIMIT 1 FOR UPDATE');
            $q->execute([$company,$branch,$branch,$date,$slip,$branch]);$issue=$q->fetch(PDO::FETCH_ASSOC);
            if(!$issue)lc_fail('No posted credit slip matched this date and number.',404);
            if((string)($issue['linked_mobile']??'')!==$c['mobile'])lc_fail('Credit slip mobile number does not match the loyalty customer. Link the verified number before awarding points.',409);
            $amount=erp_calc_line_amount((float)$issue['quantity'],(float)$issue['rate']);
            // Use the actual gun's fuel type; never award Petrol points on a Diesel slip.
            $fuelName=mb_strtoupper(trim((string)$issue['fuel_type_name']),'UTF-8');
            if (preg_match('/\b(HSD|DIESEL)\b/u',$fuelName)) $rateField='diesel_points_per_litre';
            elseif (preg_match('/\b(MS|PETROL|MOTOR SPIRIT)\b/u',$fuelName)) $rateField='petrol_points_per_litre';
            else lc_fail('Fuel type is not mapped to Petrol or Diesel. Check Fuel Types master before awarding points.',409);
            $pointsRate=(float)($settings[$rateField]??0);
            if($pointsRate<=0)lc_fail('Configure the '.$issue['fuel_type_name'].' reward value in Update Reward Value.',409);
            // Existing points_delta is an integer. Award whole points only; never change old entries.
            $points=erp_calc_loyalty_points((float)$issue['quantity'],$pointsRate);
            if($points<1)lc_fail('This fuel quantity earns no full points at the configured points-per-litre value.',409);
            if($points>100000000)lc_fail('Calculated reward points exceed the supported limit.',422);
            $q=$db->prepare('INSERT INTO loyalty_point_entries(branch_id,loyalty_customer_id,entry_type,points_delta,entry_date,source_type,source_id,fuel_type_id,litres,rate,amount,vehicle_no,notes,created_by)
             VALUES(?,?,\'EARN\',?,?,\'CREDIT_SLIP\',?,?,?,?,?,?,?,?)');
            $q->execute([$branch,$c['id'],$points,$date,$issue['id'],$issue['fuel_type_id'],$issue['quantity'],$issue['rate'],$amount,$issue['vehicle_no'],'Verified posted credit slip '.$slip,$actor]);
            $db->commit();json_success('Points earned from verified credit slip.',['points'=>$points]);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')lc_fail('This credit slip has already earned loyalty points.',409);throw $e;}
    }
    if($op==='redeem'){
        $ref=(string)($data['ref']??'');$points=(int)($data['points']??0);
        if($points<1||$points>1000000)lc_fail('Enter a valid whole-point quantity.');
        $product=lc_name($data['redeem_as']??'','reward type',80);
        $notes=trim((string)($data['notes']??''));if(mb_strlen($notes)>255)lc_fail('Notes are too long.');
        $token=(string)($data['request_token']??'');if(!preg_match('/^[a-f0-9-]{36}$/i',$token))lc_fail('Invalid redemption request token.');
        $date=lc_open_day($db,$branch);
        $db->beginTransaction();try{
            $c=lc_from_ref($db,$branch,$ref,true);if((int)$c['status']!==1)lc_fail('Cannot redeem for inactive customers.',409);
            $q=$db->prepare('SELECT id,amount FROM loyalty_point_entries WHERE branch_id=? AND request_token=? LIMIT 1');$q->execute([$branch,$token]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if($existing){$db->commit();json_success('Redemption was already saved.',['amount'=>$existing['amount']]);}
            $balance=lc_points($db,$branch,(int)$c['id']);if($points>$balance)lc_fail('Insufficient reward points.',409);
            $settings=lc_rules($db,$branch);$value=(float)$settings['rupees_per_point'];if($value<=0)lc_fail('Configure the reward redemption value first.',409);
            $amount=erp_calc_line_amount($points,$value);
            $q=$db->prepare('INSERT INTO loyalty_point_entries(branch_id,loyalty_customer_id,entry_type,points_delta,entry_date,amount,redeem_as,notes,request_token,created_by) VALUES(?,?,\'REDEEM\',?,?,?,?,?,?,?)');
            $q->execute([$branch,$c['id'],-$points,$date,$amount,$product,$notes?:null,$token,$actor]);
            $db->commit();json_success('Reward claim recorded. Dispensing and stock changes must use the normal sales workflow.',['points'=>$points,'amount'=>$amount]);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')lc_fail('Redemption already submitted. Reopen the customer to check the entry.',409);throw $e;}
    }
    lc_fail('Unknown operation.',405);
}catch(Throwable $e){
    if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Loyalty customers API: '.$e->getMessage());json_error('Loyalty request could not be completed. Check PHP error log.',500);
}
