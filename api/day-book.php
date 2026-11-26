<?php
/** Day Book: branch-scoped supplementary details and cash-to-bank transfers.
 * DSR remains the source of cash handovers and operational totals.
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
require_once __DIR__ . '/bank-ledger-service.php';
require_once __DIR__ . '/edc-ledger-service.php';
require_once __DIR__ . '/wallet-ledger-service.php';
function dbk_rows(PDO $db,string $sql,array $args=[]): array {$q=$db->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
function dbk_has(PDO $db,string $table): bool {return (bool)dbk_rows($db,'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);}
function dbk_fail(string $message,int $status=422): never {throw new RuntimeException($message,$status);}
function dbk_date(mixed $raw): string {
 if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw))dbk_fail('Invalid date.');
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
 if(!$d||$d->format('Y-m-d')!==$raw||$raw<'2000-01-01'||$raw>date('Y-m-d'))dbk_fail('Choose a date up to today.');return $raw;
}
function dbk_string(mixed $value,int $max,bool $required=false): string {
 if(!is_string($value))dbk_fail('Invalid text field.');$v=trim($value);if(strlen($v)>$max||($required&&$v===''))dbk_fail('Check required fields and text length.');return $v;
}
function dbk_id(mixed $value): int {$n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($n===false)dbk_fail('Invalid record.');return (int)$n;}
try {
 $method=request_method();if(!in_array($method,['GET','POST'],true))dbk_fail('Method not allowed.',405);
 $body=$method==='POST'?json_decode(file_get_contents('php://input'),true):[];
 if(!is_array($body))dbk_fail('Invalid request.');
 $op=$method==='POST'?($body['operation']??''): 'report';
 if(!in_array($op,['report','deposit','reverse'],true)||($method==='POST'&&$op==='report'))dbk_fail('Unsupported operation.');
 $access=require_permission('dsr.php',$method==='GET'?ACTION_VIEW:($op==='reverse'?ACTION_REVERSE:ACTION_POST));
 $user=$access['user'];$branch=(int)($user['branch_id']??0);$db=db();
 if($branch<1||(int)($user['role_type']??0)===2)dbk_fail('Select an active branch login.',403);
 $scope=dbk_rows($db,'SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id AND c.status=1 WHERE b.id=? AND b.status=1',[$branch]);
 if(!$scope)dbk_fail('Branch unavailable.',403);$company=(int)$scope[0]['company_id'];
 $date=dbk_date($method==='POST'?($body['date']??null):($_GET['date']??date('Y-m-d')));
 $installed=dbk_has($db,'day_book_bank_deposits');
 if($method==='POST'){
   if(!$installed)dbk_fail('Install the Day Book bank deposit migration first.',409);
   $db->beginTransaction();
   bl_rows($db,'SELECT id FROM branches WHERE id=? FOR UPDATE',[$branch]);
   $day=dbk_rows($db,'SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=? FOR UPDATE',[$branch,$date]);
   if(!$day||(int)$day[0]['status']!==1)dbk_fail('Deposits can only be changed for an open DSR day.',409);
   $dayId=(int)$day[0]['id'];
   if($op==='deposit'){
     $raw=$body['bank_account_id']??null;
     $banks=bl_banks($db,$branch);
     $key=is_string($raw)&&str_starts_with($raw,'master:')?$raw:'account:'.dbk_id($raw);
     $account=bl_bank($banks,$key);bl_check_date($account,$date);
     $amount=bl_amount($body['amount']??null);
     $reference=dbk_string($body['transaction_id']??'',100,true);$notes=dbk_string($body['notes']??'',255);
     if(bl_has($db,'bank_transactions'))foreach($account['aliases'] as $alias){
       if(dbk_rows($db,"SELECT id FROM bank_transactions WHERE branch_id=? AND bank_key=? AND (deposit_reference=? OR (status=1 AND category_id IN ('edc_settlement','wallet_settlement') AND reference_no=?))",[$branch,$alias,$reference,$reference]))dbk_fail('This bank transaction reference is already recorded.',409);
     }
     if($account['account_id']===null){
       if(!bl_has($db,'bank_transactions'))dbk_fail('Install bank ledger migration first.',409);
       $q=$db->prepare("INSERT INTO bank_transactions (branch_id,transaction_date,bank_key,bank_name,transaction_type,amount,reference_no,deposit_reference,notes,request_token,created_by) VALUES (?,?,?,?,'cash_deposit',?,?,?,?,?,?)");
       $q->execute([$branch,$date,$key,$account['name'],$amount,$reference,$reference,$notes,bin2hex(random_bytes(16)),(int)$user['id']]);$id='virtual:'.$db->lastInsertId();
     }else{
       $bank=$account['account_id'];
       $valid=dbk_rows($db,'SELECT id FROM bank_accounts WHERE id=? AND branch_id=? AND status=1 FOR UPDATE',[$bank,$branch]);
       if(!$valid)dbk_fail('Select an active bank account in your branch.',403);
       $existing=dbk_rows($db,'SELECT id FROM day_book_bank_deposits WHERE branch_id=? AND bank_account_id=? AND transaction_id=?',[$branch,$bank,$reference]);
       if($existing)dbk_fail('This bank transaction reference is already recorded.',409);
       $q=$db->prepare('INSERT INTO day_book_bank_deposits (branch_id,operational_day_id,bank_account_id,amount,transaction_id,notes,created_by) VALUES (?,?,?,?,?,?,?)');
       $q->execute([$branch,$dayId,$bank,$amount,$reference,$notes,(int)$user['id']]);$id=(int)$db->lastInsertId();
     }
     audit_log((int)$user['id'],ACTION_POST,['branch_id'=>$branch,'company_id'=>$company,'menu_id'=>(int)$access['menu']['id'],'record_id'=>is_int($id)?$id:null,'new_data'=>['operation'=>'day_book_bank_deposit','deposit_id'=>$id,'amount'=>$amount,'bank_key'=>$key,'date'=>$date]]);
   }else{
     $raw=$body['id']??null;$banks=bl_banks($db,$branch);
     if(is_string($raw)&&preg_match('/^virtual:([1-9][0-9]*)$/D',$raw,$m)){
       if(!bl_has($db,'bank_transactions'))dbk_fail('Install bank ledger migration first.',409);
       $id=$raw;$row=dbk_rows($db,"SELECT bank_key FROM bank_transactions WHERE branch_id=? AND id=? AND transaction_date=? AND transaction_type='cash_deposit' AND status=1 FOR UPDATE",[$branch,(int)$m[1],$date]);if(!$row)dbk_fail('Posted deposit not found.',404);
       foreach($banks as $bank)if(in_array($row[0]['bank_key'],$bank['aliases'],true))bl_check_date($bank,$date);
       $q=$db->prepare("UPDATE bank_transactions SET status=2,reversed_by=?,reversed_at=NOW() WHERE id=? AND branch_id=? AND transaction_date=? AND transaction_type='cash_deposit' AND status=1");$q->execute([(int)$user['id'],(int)$m[1],$branch,$date]);
     }else{
       $id=dbk_id($raw);$row=dbk_rows($db,'SELECT bank_account_id FROM day_book_bank_deposits WHERE id=? AND branch_id=? AND operational_day_id=? AND status=1 FOR UPDATE',[$id,$branch,$dayId]);if(!$row)dbk_fail('Posted deposit not found.',404);
       $bank=$banks['account:'.$row[0]['bank_account_id']]??null;if($bank)bl_check_date($bank,$date);
       $q=$db->prepare('UPDATE day_book_bank_deposits SET status=2,reversed_by=?,reversed_at=NOW() WHERE id=? AND branch_id=? AND operational_day_id=? AND status=1');$q->execute([(int)$user['id'],$id,$branch,$dayId]);
     }
     if($q->rowCount()!==1)dbk_fail('Posted deposit not found.',404);
     audit_log((int)$user['id'],ACTION_REVERSE,['branch_id'=>$branch,'company_id'=>$company,'menu_id'=>(int)$access['menu']['id'],'record_id'=>is_int($id)?$id:null,'new_data'=>['operation'=>'reverse_day_book_bank_deposit','deposit_id'=>$id,'date'=>$date]]);
   }
   $db->commit();json_success($op==='deposit'?'Bank deposit recorded.':'Bank deposit reversed.',['id'=>$id]);
 }
 $day=dbk_rows($db,'SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=?',[$branch,$date]);$dayId=(int)($day[0]['id']??0);
 $banks=dbk_rows($db,"SELECT id,bank_name,account_type,RIGHT(account_number,4) AS last_four FROM bank_accounts WHERE branch_id=? AND status=1 ORDER BY bank_name,id",[$branch]);
 if(bl_has($db,'bank_transactions'))foreach(bl_banks($db,$branch) as $b){if($b['active']&&$b['account_id']===null)$banks[]=['id'=>$b['key'],'bank_name'=>$b['name'],'account_type'=>$b['account_type'],'last_four'=>''];}
 $r=['date'=>$date,'day_id'=>$dayId,'day_status'=>(int)($day[0]['status']??0),'actions'=>array_map('intval',$access['actions']),'deposit_installed'=>$installed,'banks'=>$banks,'deposits'=>[],'office'=>[],'income'=>[],'credit_cash'=>[],'wallet'=>[],'edc'=>[],'warnings'=>[]];
 $r['income_available']=dbk_has($db,'other_income_receipts');
 if($dayId){
  if($installed)$r['deposits']=dbk_rows($db,'SELECT d.id,d.bank_account_id,b.bank_name,d.amount,d.transaction_id,d.notes,d.status FROM day_book_bank_deposits d JOIN bank_accounts b ON b.id=d.bank_account_id AND b.branch_id=d.branch_id WHERE d.branch_id=? AND d.operational_day_id=? ORDER BY d.id',[$branch,$dayId]);
  if($installed&&bl_has($db,'bank_transactions')){foreach(dbk_rows($db,"SELECT id,bank_key,bank_name,amount,reference_no AS transaction_id,notes,status FROM bank_transactions WHERE branch_id=? AND transaction_date=? AND transaction_type='cash_deposit' ORDER BY id",[$branch,$date]) as $v){$v['id']='virtual:'.$v['id'];$v['bank_account_id']=$v['bank_key'];$r['deposits'][]=$v;}}
  if(($_GET['view']??'')==='deposits'){ $r['deposit_total']=$installed?round(array_sum(array_map(static fn($x)=>(int)$x['status']===1?(float)$x['amount']:0,$r['deposits'])),2):null; json_success('Day Book deposits',['date'=>$date,'deposit_installed'=>$installed,'deposits'=>$r['deposits'],'deposit_total'=>$r['deposit_total']]); }
  if($r['income_available'])$r['income']=dbk_rows($db,"SELECT oi.income_type_name AS name,oi.amount,oi.notes,pm.method_code,pm.method_name,COALESCE(u.name,'—') AS recorded_by FROM other_income_receipts oi JOIN payment_methods pm ON pm.id=oi.payment_method_id LEFT JOIN users u ON u.id=oi.created_by AND u.branch_id=oi.branch_id WHERE oi.branch_id=? AND oi.operational_day_id=? AND oi.status=1 ORDER BY oi.id",[$branch,$dayId]);
  $r['office']=dbk_rows($db,"SELECT e.id,e.description AS name,e.notes,e.amount,COALESCE(SUM(CASE WHEN pm.method_code='CASH' THEN pa.amount ELSE 0 END),0) AS cash_amount,COALESCE(GROUP_CONCAT(DISTINCT pm.method_name ORDER BY pm.method_name SEPARATOR ' / '),'—') AS mode FROM expenses e LEFT JOIN payment_allocations pa ON pa.expense_id=e.id AND pa.clearing_status IN (1,2) LEFT JOIN payment_methods pm ON pm.id=pa.payment_method_id WHERE e.branch_id=? AND e.operational_day_id=? AND e.employee_shift_id IS NULL AND e.status=1 GROUP BY e.id,e.description,e.notes,e.amount ORDER BY e.id",[$branch,$dayId]);
  $r['credit_cash']=dbk_rows($db,"SELECT c.receipt_no,COALESCE(ig.name,'Other Credit') AS customer,COALESCE(emp.name,'—') AS cashier,c.employee_shift_id,SUM(pa.amount) AS amount FROM collections c JOIN payment_allocations pa ON pa.collection_id=c.id AND pa.clearing_status=2 JOIN payment_methods pm ON pm.id=pa.payment_method_id AND pm.method_code='CASH' LEFT JOIN indent_groups ig ON ig.id=c.indent_group_id LEFT JOIN employees emp ON emp.id=c.received_by AND emp.branch_id=c.branch_id WHERE c.branch_id=? AND c.operational_day_id=? AND c.status=1 GROUP BY c.id,c.receipt_no,ig.name,emp.name,c.employee_shift_id ORDER BY c.id",[$branch,$dayId]);
  $methods=array_column(dbk_rows($db,"SELECT id,method_code FROM payment_methods WHERE method_code IN ('UPI','CARD') AND (company_id=? OR company_id IS NULL)",[$company]),'method_code','id');
  $wallets=array_column(dbk_rows($db,'SELECT id,wallet_name AS name FROM wallet_accounts WHERE branch_id=?',[$branch]),'name','id');
  $edcs=array_column(dbk_rows($db,'SELECT id,machine_name AS name FROM swiping_machines WHERE branch_id=?',[$branch]),'name','id');
  $snapshots=dbk_rows($db,'SELECT es.id,emp.name AS cashier,csc.closing_json FROM employee_shifts es JOIN employees emp ON emp.id=es.employee_id AND emp.branch_id=? JOIN cashier_shift_closings csc ON csc.shift_id=es.id AND csc.status=2 WHERE es.operational_day_id=? AND es.status=2 ORDER BY es.id',[$branch,$dayId]);
  foreach($snapshots as $snapshot){
   $saved=json_decode((string)$snapshot['closing_json'],true);if(!is_array($saved)){$r['warnings'][]='A finalized duty snapshot could not be read.';continue;}
   foreach($methods as $id=>$code){$key=$code==='UPI'?'wallet':'edc';$names=$code==='UPI'?$wallets:$edcs;$total=0.;$declared=(float)($saved['tenders'][$id]??0);
    foreach(($saved['tender_details'][$id]??[]) as $entry){if(!is_array($entry))continue;$amount=(float)($entry['amount']??0);if($amount<=0)continue;$total+=$amount;$provider=(int)($entry['provider_id']??0);
     $r[$key][]=['name'=>$names[$provider]??'Unassigned provider','cashier'=>$snapshot['cashier'],'date'=>$date,'amount'=>$amount,'notes'=>$entry['notes']??'','shift_ref'=>encryptReference('employee-shift',(int)$snapshot['id']),($code==='UPI'?'wallet_id':'machine_id')=>$provider];}
    if($declared-$total>0.005)$r[$key][]=['name'=>'Unallocated declaration','cashier'=>$snapshot['cashier'],'date'=>$date,'amount'=>round($declared-$total,2),'notes'=>'Provider details not recorded.','shift_ref'=>encryptReference('employee-shift',(int)$snapshot['id'])];
    if($total-$declared>0.005)$r['warnings'][]='A provider detail total exceeds the saved tender declaration; check the duty.';
   }
  }
 }
 $r['edc_installed']=bl_has($db,'edc_transactions');
 if($r['edc_installed']){
  $machines=el_machines($db,$branch);
  foreach(el_manual_rows($db,$branch,$date,$machines) as $entry){if($entry['date']!==$date)continue;
   $r['edc'][]=['name'=>$entry['name'],'cashier'=>'','date'=>$date,'amount'=>$entry['pending']??$entry['received'],'notes'=>$entry['notes'],'shift_ref'=>null,'kind'=>$entry['kind'],'narration'=>$entry['narration'],'reference'=>$entry['reference'],'received'=>$entry['received'],'pending'=>$entry['pending'],'machine_id'=>$entry['machine_id']];
  }
 }
 $r['wallet_installed']=bl_has($db,'wallet_transactions');
 if($r['wallet_installed']){
  $wallets=wl_wallets($db,$branch);
  foreach(wl_manual_rows($db,$branch,$date,$wallets) as $entry){if($entry['date']!==$date)continue;
   $r['wallet'][]=['name'=>$entry['name'],'cashier'=>'','date'=>$date,'amount'=>$entry['pending']??$entry['received'],'notes'=>$entry['notes'],'shift_ref'=>null,'kind'=>$entry['kind'],'narration'=>$entry['narration'],'reference'=>$entry['reference'],'received'=>$entry['received'],'pending'=>$entry['pending'],'wallet_id'=>$entry['wallet_id']];
  }
 }
 $r['deposit_total']=$installed?round(array_sum(array_map(static fn($x)=>(int)$x['status']===1?(float)$x['amount']:0,$r['deposits'])),2):null;
 json_success('Day Book details',$r);
}catch(PDOException $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Day Book SQL: '.$e->getMessage());json_error((string)$e->getCode()==='23000'?'Duplicate or invalid transaction.':'Unable to load or save Day Book records.',(string)$e->getCode()==='23000'?409:500);}
catch(RuntimeException $e){if(isset($db)&&$db->inTransaction())$db->rollBack();$code=$e->getCode();json_error($code>=400&&$code<500?$e->getMessage():'Unable to complete Day Book request.',$code>=400&&$code<500?$code:500);}
catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Day Book: '.$e->getMessage());json_error('Unable to complete Day Book request.',500);}
