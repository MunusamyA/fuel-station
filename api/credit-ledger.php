<?php
/** Fuel Station ERP - Credits Sales > Customer Ledger.
 * Ledger reporting, opening balances and controlled slip corrections; no duplicate transaction table.
 * Payments are posted ONLY by the existing api/credit-customers.php endpoint.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function cl_fail(string $message, int $status=422): never { throw new RuntimeException($message, $status); }
function cl_date(mixed $value, string $label): string {
    $v=trim((string)$value);
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if (!$d || $d->format('Y-m-d')!==$v) cl_fail('Select a valid '.$label.'.');
    return $v;
}
function cl_id(mixed $value): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) cl_fail('Select a credit customer.');
    return (int)$id;
}
function cl_cents(string|int|float $value): int {
    $s=trim((string)$value);
    if(!preg_match('/^-?\d+(?:\.\d{1,2})?$/D',$s)) cl_fail('A ledger amount could not be calculated.',500);
    $negative=str_starts_with($s,'-');$s=ltrim($s,'-');
    [$whole,$fraction]=array_pad(explode('.',$s,2),2,'');
    return ($negative?-1:1)*((int)$whole*100+(int)str_pad($fraction,2,'0'));
}
function cl_money(int $cents): string {
    return ($cents<0?'-':'').sprintf('%d.%02d',intdiv(abs($cents),100),abs($cents)%100);
}
function cl_has_column(PDO $db,string $table,string $column): bool {
    $q=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $q->execute([$table,$column]);return (int)$q->fetchColumn()>0;
}
function cl_has_table(PDO $db,string $table): bool {
    $q=$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $q->execute([$table]);return (int)$q->fetchColumn()>0;
}
function cl_branch(PDO $db,array $user): array {
    if ((int)($user['role_type']??0)===2) cl_fail('Use an active branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1) cl_fail('An active branch is required.',403);
    $q=$db->prepare('SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1');
    $q->execute([$branch]);$company=$q->fetchColumn();
    if(!$company) cl_fail('Branch or company is inactive.',403);
    return [$branch,(int)$company];
}
function cl_account(PDO $db,int $branch,int $group): array {
    $q=$db->prepare('SELECT id,name,status,credit_limit FROM indent_groups WHERE branch_id=? AND id=?');
    $q->execute([$branch,$group]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row) cl_fail('Credit customer not found in this branch.',404);
    return $row;
}
function cl_pay_access(array $user): bool {
    try {
        $menu=menu_by_path('credit-customers.php');
        return in_array(ACTION_RECEIVE_PAYMENT,effective_actions_for_menu($user,$menu),true);
    } catch(Throwable $e) { return false; }
}
function cl_actions_for(array $user,string $menuPath): array {
    try { $menu=menu_by_path($menuPath);return array_map('intval',effective_actions_for_menu($user,$menu)); }
    catch(Throwable $e) {return [];}
}
function cl_today(): string {return (new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d');}
function cl_options(PDO $db,int $branch,int $company,array $user): array {
    $q=$db->prepare('SELECT id,name,status FROM indent_groups WHERE branch_id=? ORDER BY name,id');$q->execute([$branch]);
    $accounts=$q->fetchAll(PDO::FETCH_ASSOC);
    $canPay=cl_pay_access($user);
    $employees=[];$methods=[];
    if($canPay){
        $q=$db->prepare('SELECT id,name FROM employees WHERE branch_id=? AND status=1 ORDER BY name,id');$q->execute([$branch]);$employees=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$db->prepare("SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE status=1 AND (company_id=? OR company_id IS NULL) AND method_code IN ('CASH','UPI','BANK','CARD','NEFT','RTGS','IMPS') ORDER BY method_name,id");
        $q->execute([$company]);$methods=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    return ['customers'=>$accounts,'payment_enabled'=>$canPay,'employees'=>$employees,'payment_methods'=>$methods,'today'=>cl_today(),
      'slip_actions'=>cl_actions_for($user,'credit-slips.php'),
      'opening_actions'=>cl_actions_for($user,'credit-ledger.php')];
}
/** The baseline represents the balance at the END of its opening_date. */
function cl_baseline(PDO $db,int $group,string $from): array {
    if(!cl_has_table($db,'credit_account_opening_balances'))return [0,null,null];
    $q=$db->prepare('SELECT opening_date,opening_amount,balance_side FROM credit_account_opening_balances WHERE indent_group_id=?');
    $q->execute([$group]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if(!$r)return [0,null,null];
    $openingDate=(string)$r['opening_date'];
    if($from<=$openingDate)cl_fail('The selected period begins on/before the saved opening balance baseline ('.$openingDate.'). Choose a later start date.',409);
    $signed=cl_cents((string)$r['opening_amount'])*((int)$r['balance_side']===2?-1:1);
    $next=(new DateTimeImmutable($openingDate))->modify('+1 day')->format('Y-m-d').' 00:00:00';
    return [$signed,$openingDate,$next];
}
function cl_report(PDO $db,int $branch,int $group,string $from,string $to,string $ledgerType): array {
    if(!in_array($ledgerType,['running','billing'],true))cl_fail('Choose Running Ledger or Billing Ledger.');
    $account=cl_account($db,$branch,$group);
    $start=new DateTimeImmutable($from.' 00:00:00');$finish=(new DateTimeImmutable($to.' 00:00:00'))->modify('+1 day');
    if($start>$finish || $from>$to)cl_fail('Start date cannot be after end date.');
    if($start->diff($finish)->days>732)cl_fail('Select a date range up to 24 months.');
    $before=$start->format('Y-m-d H:i:s');$after=$finish->format('Y-m-d H:i:s');
    [$base,$baselineDate,$baselineStart]=cl_baseline($db,$group,$from);
    $hasTemp=cl_has_column($db,'collections','temporary_credit_id');
    $tempCondition=$hasTemp?' AND c.temporary_credit_id IS NULL':'';
    // All financial amounts are calculated in SQL DECIMAL and accumulated in PHP integer cents.
    $beginSQL=$baselineStart??'1000-01-01 00:00:00';
    $debitSQL='SELECT CAST(COALESCE(SUM(ROUND(ii.quantity*ii.rate,2)),0) AS DECIMAL(18,2)) FROM indent_issues ii
      JOIN indent_customers ic ON ic.id=ii.indent_customer_id
      JOIN indent_groups ig ON ig.id=ic.indent_group_id
      JOIN operational_days od ON od.id=ii.operational_day_id
      WHERE ig.id=? AND ig.branch_id=? AND od.branch_id=? AND ii.status=1 AND ii.issued_at>=? AND ii.issued_at<?';
    $q=$db->prepare($debitSQL);$q->execute([$group,$branch,$branch,$beginSQL,$before]);
    $debits=cl_cents((string)$q->fetchColumn());
    $q=$db->prepare('SELECT CAST(COALESCE(SUM(c.amount),0) AS DECIMAL(18,2)) FROM collections c WHERE c.indent_group_id=? AND c.branch_id=? AND c.status=1'.$tempCondition.' AND c.received_at>=? AND c.received_at<?');
    $q->execute([$group,$branch,$beginSQL,$before]);$credits=cl_cents((string)$q->fetchColumn());
    $opening=$base+$debits-$credits;

    // Historical versions may not have all optional slip metadata columns.
    $vehicleSQL=cl_has_column($db,'indent_issues','vehicle_no')?'COALESCE(ii.vehicle_no,ic.vehicle_no)':'ic.vehicle_no';
    $driverSQL=cl_has_column($db,'indent_issues','driver_name')?'ii.driver_name':"''";
    $q=$db->prepare('SELECT ii.id,ii.issue_no,ii.issued_at AS event_at,ii.quantity,ii.rate,
      CAST(ROUND(ii.quantity*ii.rate,2) AS DECIMAL(18,2)) AS amount,
      '.$vehicleSQL.' AS vehicle_no,'.$driverSQL.' AS driver_name,COALESCE(s.document_no,\'\') AS invoice_no,ft.name AS product
      FROM indent_issues ii
      JOIN indent_customers ic ON ic.id=ii.indent_customer_id
      JOIN indent_groups ig ON ig.id=ic.indent_group_id
      JOIN operational_days od ON od.id=ii.operational_day_id
      JOIN gun_assignments ga ON ga.id=ii.assignment_id
      JOIN fuel_guns fg ON fg.id=ga.gun_id
      JOIN fuel_types ft ON ft.id=fg.fuel_type_id
      LEFT JOIN sales_invoice_links sil ON sil.indent_issue_id=ii.id AND sil.link_type=2
      LEFT JOIN sales s ON s.id=sil.sale_id AND s.branch_id=ig.branch_id AND s.indent_group_id=ig.id
         AND s.document_type=2 AND s.status=2
      WHERE ig.id=? AND ig.branch_id=? AND od.branch_id=? AND fg.branch_id=? AND ii.status=1
      AND ii.issued_at>=? AND ii.issued_at<? ORDER BY ii.issued_at,ii.id LIMIT 5001');
    $q->execute([$group,$branch,$branch,$branch,$before,$after]);$issues=$q->fetchAll(PDO::FETCH_ASSOC);

    // Payment modes are displayed as descriptive metadata; NEVER join raw allocation rows
    // into the receipt totals, which could count one collection more than once.
    $paySQL="SELECT c.id,c.receipt_no,c.received_at AS event_at,c.amount,
        COALESCE((SELECT GROUP_CONCAT(DISTINCT pm.method_name ORDER BY pm.method_name SEPARATOR ', ')
          FROM payment_allocations pa JOIN payment_methods pm ON pm.id=pa.payment_method_id WHERE pa.collection_id=c.id),'') AS payment_mode,
        COALESCE((SELECT GROUP_CONCAT(DISTINCT pa.reference_no ORDER BY pa.reference_no SEPARATOR ', ')
          FROM payment_allocations pa WHERE pa.collection_id=c.id AND pa.reference_no IS NOT NULL AND pa.reference_no<>''),'') AS payment_reference
        FROM collections c WHERE c.indent_group_id=? AND c.branch_id=? AND c.status=1".$tempCondition.
        ' AND c.received_at>=? AND c.received_at<? ORDER BY c.received_at,c.id LIMIT 5001';
    $q=$db->prepare($paySQL);$q->execute([$group,$branch,$before,$after]);$receipts=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($issues)>5000 || count($receipts)>5000)cl_fail('The report has more than 5,000 transactions of one type. Narrow the date range.',413);

    $events=[];$products=[];$payments=[];$sales=0;$received=0;
    foreach($issues as $issue){
        $amount=cl_cents((string)$issue['amount']);$sales+=$amount;
        $prod=(string)$issue['product'];
        if(!isset($products[$prod]))$products[$prod]=['product'=>$prod,'quantity'=>'0.000','amount'=>'0.00','qty_mills'=>0,'amount_cents'=>0];
        $products[$prod]['qty_mills']+=(int)round((float)$issue['quantity']*1000);
        $products[$prod]['amount_cents']+=$amount;
        $events[]=['event_at'=>$issue['event_at'],'id'=>(int)$issue['id'],'kind'=>'slip','slip_no'=>(string)$issue['issue_no'],
          'invoice_no'=>(string)($issue['invoice_no']??''),'slip_id'=>(int)$issue['id'],
          'product'=>$prod,'driver_name'=>(string)($issue['driver_name']??''),'vehicle_no'=>(string)($issue['vehicle_no']??''),
          'quantity'=>(string)$issue['quantity'],'rate'=>(string)$issue['rate'],
          'debit'=>$amount,'credit'=>0,'reference'=>''];
    }
    foreach($receipts as $receipt){
        $amount=cl_cents((string)$receipt['amount']);$received+=$amount;
        $reference=(string)($receipt['payment_reference']?:$receipt['receipt_no']);
        $payments[]=['id'=>(int)$receipt['id'],'date'=>substr((string)$receipt['event_at'],0,10),
          'receipt_no'=>(string)$receipt['receipt_no'],'reference'=>$reference,'amount'=>cl_money($amount),
          'payment_mode'=>(string)$receipt['payment_mode']];
        $events[]=['event_at'=>$receipt['event_at'],'id'=>(int)$receipt['id'],'kind'=>'payment','slip_no'=>'',
          'invoice_no'=>'','slip_id'=>0,
          'product'=>'','driver_name'=>'','vehicle_no'=>'','quantity'=>'','rate'=>'',
          'debit'=>0,'credit'=>$amount,'reference'=>$reference,'payment_mode'=>(string)$receipt['payment_mode']];
    }
    if($ledgerType==='billing'){
        // Invoice-oriented grouping uses the original slip value only: invoices never create an extra debit.
        // Group by invoice/date so a multi-day invoice does not distort the transaction chronology.
        $bucket=[];$other=[];
        foreach($events as $entry){
            if($entry['kind']!=='slip'){$other[]=$entry;continue;}
            $invoice=(string)($entry['invoice_no']??'');
            $key=$invoice!=='' ? 'B:'.substr((string)$entry['event_at'],0,10).':'.$invoice : 'U:'.$entry['id'];
            if(!isset($bucket[$key])){
                $entry['kind']='billing';
                $entry['slip_no']=$invoice!==''?'Invoice '.$invoice:'Unbilled • '.$entry['slip_no'];
                $entry['slip_id']=0;
                $entry['quantity']='';$entry['rate']='';
                $bucket[$key]=$entry;
            }else{
                $bucket[$key]['debit']+=$entry['debit'];
                $bucket[$key]['product']='Multiple fuels';
                $bucket[$key]['driver_name']='';$bucket[$key]['vehicle_no']='';
            }
        }
        $events=array_merge(array_values($bucket),$other);
    }
    usort($events,static function(array $a,array $b): int {
        $cmp=strcmp((string)$a['event_at'],(string)$b['event_at']);
        if($cmp!==0)return $cmp;
        // When Cash Given and a slip share a timestamp, show the fuel sale first.
        $cmp=($a['kind']==='payment'?1:0)<=>($b['kind']==='payment'?1:0);
        return $cmp?:($a['id']<=>$b['id']);
    });
    $running=$opening;$rows=[];
    foreach($events as $event){
        $running+=$event['debit']-$event['credit'];
        $rows[]=['date'=>substr((string)$event['event_at'],0,10),'time'=>substr((string)$event['event_at'],11,5),
          'kind'=>$event['kind'],'slip_no'=>$event['slip_no'],'slip_id'=>(int)($event['slip_id']??0),
          'driver_name'=>$event['driver_name'],
          'vehicle_no'=>$event['vehicle_no'],'product'=>$event['product'],
          'quantity'=>$event['quantity'],'rate'=>$event['rate'],'amount'=>cl_money($event['debit']),
          'received'=>cl_money($event['credit']),'balance'=>cl_money($running),
          'reference'=>$event['reference'],'payment_mode'=>$event['payment_mode']??''];
    }
    $productRows=[];
    foreach($products as $p)$productRows[]=['product'=>$p['product'],
       'quantity'=>sprintf('%d.%03d',intdiv($p['qty_mills'],1000),$p['qty_mills']%1000),
       'amount'=>cl_money($p['amount_cents'])];
    usort($productRows,static fn($a,$b)=>strcmp($a['product'],$b['product']));
    return ['customer'=>$account,'from'=>$from,'to'=>$to,'opening'=>cl_money($opening),
      'debit_total'=>cl_money($sales),'received_total'=>cl_money($received),'closing'=>cl_money($running),
      'rows'=>$rows,'products'=>$productRows,'payments'=>$payments,
      'counts'=>['slips'=>count($issues),'payments'=>count($receipts)],
      'opening_baseline_date'=>$baselineDate,'ledger_type'=>$ledgerType];
}

/** Lock and scope one posted slip; also determine whether a correction is safe. */
function cl_slip(PDO $db,int $branch,int $issueId,bool $lock=false): array {
    $optional=function(string $column,string $alias) use ($db): string {
        return cl_has_column($db,'indent_issues',$column)?'ii.`'.$column.'` AS '.$alias:"'' AS ".$alias;
    };
    $sql='SELECT ii.id,ii.issue_no,ii.quantity,ii.rate,ii.status,ii.issued_at,
        '.$optional('vehicle_no','vehicle_no').','.$optional('driver_name','driver_name').',
        '.$optional('notes','notes').','.$optional('terminal_bill_no','terminal_bill_no').',
        ii.indent_customer_id,ic.name AS beneficiary,ig.id AS group_id,ig.name AS customer_name,
        od.business_date,od.status AS day_status,ga.status AS assignment_status,ga.ended_at,
        es.status AS shift_status,ft.name AS fuel_name,ft.id AS fuel_type_id
        FROM indent_issues ii JOIN indent_customers ic ON ic.id=ii.indent_customer_id
        JOIN indent_groups ig ON ig.id=ic.indent_group_id
        JOIN operational_days od ON od.id=ii.operational_day_id
        JOIN gun_assignments ga ON ga.id=ii.assignment_id
        JOIN employee_shifts es ON es.id=ga.employee_shift_id
        JOIN fuel_guns fg ON fg.id=ga.gun_id JOIN fuel_types ft ON ft.id=fg.fuel_type_id
        WHERE ii.id=? AND ig.branch_id=? AND od.branch_id=? AND fg.branch_id=?'.($lock?' FOR UPDATE':'');
    $q=$db->prepare($sql);$q->execute([$issueId,$branch,$branch,$branch]);
    $r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)cl_fail('Credit slip not found for this branch.',404);
    $r['amount']=cl_money((int)round((float)$r['quantity']*(float)$r['rate']*100));
    $q=$db->prepare('SELECT COUNT(*) FROM sales_invoice_links sil JOIN sales s ON s.id=sil.sale_id
         WHERE sil.indent_issue_id=? AND sil.link_type=2 AND s.branch_id=? AND s.status=2');
    $q->execute([$issueId,$branch]);$r['final_invoice_linked']=(int)$q->fetchColumn()>0;
    $hasSlipColumn=cl_has_column($db,'collections','indent_issue_id');
    $r['has_receipt']=false;
    if($hasSlipColumn){$q=$db->prepare('SELECT COUNT(*) FROM collections WHERE indent_issue_id=? AND branch_id=? AND status=1');
        $q->execute([$issueId,$branch]);$r['has_receipt']=(int)$q->fetchColumn()>0;}
    $r['can_correct']=(int)$r['status']===1 && (int)$r['day_status']===1 &&
        $r['business_date']===cl_today() && (int)$r['assignment_status']===1 &&
        $r['ended_at']===null && (int)$r['shift_status']===1 &&
        !$r['final_invoice_linked'] && !$r['has_receipt'];
    $fields=[$r['issue_no'],$r['vehicle_no'],$r['driver_name'],$r['notes'],$r['terminal_bill_no'],$r['status']];
    $r['snapshot']=hash('sha256',json_encode($fields,JSON_UNESCAPED_UNICODE));
    return $r;
}
function cl_clean(mixed $raw,string $label,int $max): string {
    if(!is_string($raw))cl_fail('Invalid '.$label.'.');$v=trim($raw);
    if(mb_strlen($v)>$max)cl_fail($label.' is too long.');return $v;
}
function cl_opening(PDO $db,int $branch,int $group): array {
    cl_account($db,$branch,$group);
    if(!cl_has_table($db,'credit_account_opening_balances'))
        cl_fail('Import the Credit Ledger opening-balance SQL migration first.',409);
    $q=$db->prepare('SELECT opening_date,opening_amount,balance_side,notes FROM credit_account_opening_balances WHERE indent_group_id=?');
    $q->execute([$group]);$r=$q->fetch(PDO::FETCH_ASSOC);
    return ['exists'=>(bool)$r,'opening_date'=>$r['opening_date']??null,
        'opening_amount'=>$r['opening_amount']??'0.00', 'balance_side'=>(int)($r['balance_side']??1),
        'notes'=>$r['notes']??''];
}
function cl_save_opening(PDO $db,int $branch,int $company,array $data,array $user,array $menu): never {
    $group=cl_id($data['group_id']??null);$date=cl_date($data['opening_date']??'','opening date');
    $today=cl_today();if($date>=$today)cl_fail('Opening balance must be dated before today. Choose the day before the first ledger period.');
    $s=trim((string)($data['opening_amount']??''));
    if(!preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,2})?$/D',$s))cl_fail('Enter a valid non-negative opening amount.');
    $cents=cl_cents($s);if($cents>99999999999999)cl_fail('Opening amount exceeds the allowed limit.');
    $side=(int)($data['balance_side']??0);if(!in_array($side,[1,2],true))cl_fail('Choose Due (+) or Excess (−).');
    $notes=cl_clean((string)($data['notes']??''),'Notes',255);
    if(!cl_has_table($db,'credit_account_opening_balances'))cl_fail('Import the opening-balance SQL migration first.',409);
    $db->beginTransaction();
    try{
        cl_account($db,$branch,$group);
        $q=$db->prepare('SELECT opening_date,opening_amount,balance_side,notes FROM credit_account_opening_balances WHERE indent_group_id=? FOR UPDATE');
        $q->execute([$group]);$old=$q->fetch(PDO::FETCH_ASSOC);
        $needed=$old?ACTION_UPDATE:ACTION_CREATE;
        $perms=cl_actions_for($user,'credit-ledger.php');
        if(!in_array($needed,$perms,true))cl_fail(($old?'Update':'Create').' permission is required for opening balances.',403);
        // A snapshot is only safe when no actual slip or receipt is hidden by the cutoff.
        $q=$db->prepare('SELECT MIN(od.business_date) FROM indent_issues ii
             JOIN indent_customers ic ON ic.id=ii.indent_customer_id
             JOIN operational_days od ON od.id=ii.operational_day_id
             WHERE ic.indent_group_id=? AND od.branch_id=? AND ii.status=1');
        $q->execute([$group,$branch]);$firstSlip=$q->fetchColumn();
        $q=$db->prepare('SELECT MIN(od.business_date) FROM collections c
             JOIN operational_days od ON od.id=c.operational_day_id
             WHERE c.indent_group_id=? AND c.branch_id=? AND od.branch_id=? AND c.status=1'.
             (cl_has_column($db,'collections','temporary_credit_id')?' AND c.temporary_credit_id IS NULL':''));
        $q->execute([$group,$branch,$branch]);$firstReceipt=$q->fetchColumn();
        foreach([$firstSlip,$firstReceipt] as $first){if($first && $date>=(string)$first)
            cl_fail('Opening balance must be dated before the first posted credit slip or receipt ('.(string)$first.').',409);}
        if($old){$q=$db->prepare('UPDATE credit_account_opening_balances SET opening_date=?,opening_amount=?,balance_side=?,notes=?,updated_by=? WHERE indent_group_id=?');
           $q->execute([$date,cl_money($cents),$side,$notes?:null,(int)$user['id'],$group]);}
        else{$q=$db->prepare('INSERT INTO credit_account_opening_balances (indent_group_id,opening_date,opening_amount,balance_side,notes,created_by,updated_by) VALUES (?,?,?,?,?,?,?)');
           $q->execute([$group,$date,cl_money($cents),$side,$notes?:null,(int)$user['id'],(int)$user['id']]);}
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    audit_log((int)$user['id'],$needed,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$menu['id'],
      'record_id'=>$group,'old_data'=>$old?:null,'new_data'=>['operation'=>'opening','date'=>$date,'amount'=>cl_money($cents),'side'=>$side]]);
    json_success('Opening balance saved.',['group_id'=>$group,'opening_date'=>$date]);
}
function cl_modify_slip(PDO $db,int $branch,int $company,array $data,array $user,array $menu,bool $cancel): never {
    $id=cl_id($data['slip_id']??null);
    $db->beginTransaction();
    try{
        $r=cl_slip($db,$branch,$id,true);
        if(!$r['can_correct'])cl_fail('This posted slip cannot be changed after a payment, finalized invoice, duty close, or business-day close.',409);
        $snapshot=(string)($data['snapshot']??'');
        if(!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||!hash_equals($r['snapshot'],$snapshot))
            cl_fail('Credit slip changed. Reopen the slip before saving.',409);
        if($cancel){
            $reason=cl_clean($data['reason']??'','Cancellation reason',255);
            if($reason==='')cl_fail('Enter a cancellation reason.');
            $q=$db->prepare('UPDATE indent_issues SET status=2 WHERE id=? AND status=1');
            $q->execute([$id]);$after=['status'=>2,'reason'=>$reason];$action=ACTION_DELETE;
        }else{
            foreach(['vehicle_no','driver_name','notes','terminal_bill_no'] as $col)
                if(!cl_has_column($db,'indent_issues',$col))cl_fail('Import the Credit Ledger slip-details migration first.',409);
            $issue=cl_clean($data['issue_no']??'','Slip number',50);
            if($issue===''||!preg_match('/^[\pL\pN_\/\-]+$/uD',$issue))cl_fail('Enter a valid slip number.');
            $vehicle=cl_clean($data['vehicle_no']??'','Vehicle number',30);
            $driver=cl_clean($data['driver_name']??'','Driver name',150);
            $notes=cl_clean($data['notes']??'','Notes',255);
            $terminal=cl_clean($data['terminal_bill_no']??'','Terminal bill number',80);
            $q=$db->prepare('UPDATE indent_issues SET issue_no=?,vehicle_no=?,driver_name=?,notes=?,terminal_bill_no=? WHERE id=? AND status=1');
            $q->execute([$issue,$vehicle?:null,$driver?:null,$notes?:null,$terminal?:null,$id]);
            $after=['issue_no'=>$issue,'vehicle_no'=>$vehicle,'driver_name'=>$driver,'notes'=>$notes,'terminal_bill_no'=>$terminal];$action=ACTION_UPDATE;
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    audit_log((int)$user['id'],$action,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$menu['id'],
      'record_id'=>$id,'old_data'=>['issue_no'=>$r['issue_no'],'vehicle_no'=>$r['vehicle_no'],'driver_name'=>$r['driver_name'],
       'notes'=>$r['notes'],'terminal_bill_no'=>$r['terminal_bill_no'],'status'=>$r['status']], 'new_data'=>$after]);
    json_success($cancel?'Credit slip cancelled (history retained).':'Credit slip details updated.',['id'=>$id]);
}

try {
    $method=request_method();$data=$method==='POST'?request_data():[];
    $operation=(string)($data['operation']??'');
    if(!in_array($method,['GET','POST'],true))cl_fail('Unsupported method.',405);
    if($method==='POST'){
        $needed=match($operation){'save_opening'=>ACTION_VIEW,'update_slip'=>ACTION_UPDATE,
            'cancel_slip'=>ACTION_DELETE,default=>0};
        if(!$needed)cl_fail('Unsupported ledger operation.',422);
        require_permission('credit-ledger.php',ACTION_VIEW);
        $access=require_permission($operation==='save_opening'?'credit-ledger.php':'credit-slips.php',$needed);
        $db=db();[$branch,$company]=cl_branch($db,$access['user']);
        if($operation==='save_opening')cl_save_opening($db,$branch,$company,$data,$access['user'],$access['menu']);
        cl_modify_slip($db,$branch,$company,$data,$access['user'],$access['menu'],$operation==='cancel_slip');
    }
    $access=require_permission('credit-ledger.php',ACTION_VIEW);
    $db=db();[$branch,$company]=cl_branch($db,$access['user']);
    $view=(string)($_GET['view']??'options');
    if($view==='options')json_success('Credit ledger options loaded.',cl_options($db,$branch,$company,$access['user'])+['allowed_actions'=>array_map('intval',$access['actions'])]);
    if($view==='opening'){
        $group=cl_id($_GET['group_id']??null);
        json_success('Opening balance details loaded.',cl_opening($db,$branch,$group));
    }
    if($view==='slip'){
        $issue=cl_id($_GET['slip_id']??null);
        $slip=cl_slip($db,$branch,$issue,false);
        $slip['allowed_actions']=cl_actions_for($access['user'],'credit-slips.php');
        json_success('Credit slip details loaded.',$slip);
    }
    if($view==='report'){
        $group=cl_id($_GET['group_id']??null);
        $from=cl_date($_GET['from']??'','start date');$to=cl_date($_GET['to']??'','end date');
        $type=(string)($_GET['ledger_type']??'running');
        json_success('Credit customer ledger loaded.',cl_report($db,$branch,$group,$from,$to,$type));
    }
    cl_fail('Unknown ledger request.',404);
} catch(Throwable $e) {
    if($e instanceof PDOException && (string)$e->getCode()==='23000')json_error('Duplicate slip number or conflicting record. Reload and retry.',409);
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Credit Ledger: '.$e->getMessage());json_error('Unable to process the credit ledger. Check the PHP error log.',500);
}
