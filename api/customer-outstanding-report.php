<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
// Read-only, allocation-based receivables; no duplicate ledger postings.
function co_rows(PDO $db,string $sql,array $args=[]):array{$s=$db->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);}
function co_date($v):string{$v=(string)$v;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v)json_error('Invalid report date.',422);return $v;}
function co_id($v):int{$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($n===false)json_error('Invalid filter.',422);return $n;}
function co_cents($v):int{return (int)round((float)$v*100);}
function co_actions(PDO $db,array $u,string $route):array{$r=co_rows($db,'SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1',[$route]);return $r?effective_actions_for_menu($u,$r[0]):[];}
function co_zero():array{return array_fill_keys(['opening','sales','received','credits','discount','outstanding','overdue','age0','age1','age2','age3','age_unknown'],0);}
// $alloc entries already validated against their active source and target.
function co_debt(array $d,array $alloc,string $from,string $to):array{
 $v=co_zero();$amount=co_cents($d['amount']);$date=$d['date'];$initial=$d['kind']==='opening';
 if($date>$to)return $v;
 if($initial||$date<$from)$v['opening']=$amount;else $v['sales']=$amount;
 foreach($alloc as $a){$effective=max($date,$a['date']);if($effective>$to)continue;$n=co_cents($a['amount']);
   if($effective<$from)$v['opening']-=$n;else $v[$a['kind']]+=$n;
 }
 $v['outstanding']=$v['opening']+$v['sales']-$v['received']-$v['credits']-$v['discount'];
 if($v['outstanding']<0)throw new RuntimeException('Overallocated receivable; review customer payments.');
 if($v['outstanding']>0){$due=$d['due_date']??null;if(!$initial&&$due&&$due<$to)$v['overdue']=$v['outstanding'];
   if($initial)$v['age_unknown']=$v['outstanding'];else{$days=(int)(new DateTimeImmutable($date))->diff(new DateTimeImmutable($to))->days;$v[$days<=30?'age0':($days<=60?'age1':($days<=90?'age2':'age3'))]=$v['outstanding'];}}
 return $v;
}
function co_money_values(array $v):array{foreach($v as &$n)$n=round($n/100,2);unset($n);return $v;}
function co_status(array $v,string $filter):bool{return match($filter){'pending'=>$v['outstanding']>0,'paid'=>$v['outstanding']===0,'partial'=>$v['outstanding']>0&&$v['outstanding']<$v['face'],'overdue'=>$v['overdue']>0,default=>true};}
// Match the same scoped debt records used for the table and KPI totals.
function co_search_match(string $search,array $values):bool{
 if($search==='')return true;
 $hay=implode(' ',array_map(static fn($v)=>(string)$v,$values));
 return function_exists('mb_stripos')?mb_stripos($hay,$search,0,'UTF-8')!==false:stripos($hay,$search)!==false;
}
function co_add(array &$to,array $from):void{foreach($from as $k=>$v)$to[$k]=($to[$k]??0)+$v;}
try{
 if(request_method()!=='GET')json_error('Method not allowed.',405);
 $access=require_permission('customer-outstanding-report.php',ACTION_VIEW);$u=$access['user'];$branch=(int)($u['branch_id']??0);
 if($branch<1||(int)$u['role_type']===2)json_error('Active tenant branch required.',403);
 $db=db();if(!co_rows($db,'SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1',[$branch]))json_error('Branch unavailable.',403);
 $actions=array_values(array_intersect($access['actions'],co_actions($db,$u,'customer-ledger.php'),[1,5,6,7,8,9]));
 if(!in_array(ACTION_VIEW,$actions,true))json_error('Customer Ledger View permission is also required.',403);
 $employeeActions=co_actions($db,$u,'employee-sales-report.php');$canEmployee=in_array(ACTION_VIEW,$employeeActions,true);
 $canInvoice=in_array(ACTION_VIEW,co_actions($db,$u,'sales-view.php'),true);
 $staff=(int)$u['role_type']===3;
 $assignedLine=0;if($staff&&$canEmployee){$e=co_rows($db,'SELECT e.line_id FROM employees e JOIN business_lines l ON l.id=e.line_id AND l.branch_id=e.branch_id AND l.status=1 WHERE e.branch_id=? AND e.user_id=? AND e.status=1 LIMIT 1',[$branch,(int)$u['id']]);$assignedLine=(int)($e[0]['line_id']??0);}
 $group=(string)($_GET['group']??'customer');$groups=['customer','invoice','line','type'];if($canEmployee)$groups[]='salesman';
 if(!in_array($group,$groups,true))json_error('Grouping not permitted.',403);
 $from=co_date($_GET['date_from']??date('Y-m-01'));$to=co_date($_GET['date_to']??date('Y-m-d'));if($from>$to||$to>date('Y-m-d'))json_error('Select a valid date range ending today or earlier.',422);
 $customer=co_id($_GET['customer_id']??0);$line=co_id($_GET['line_id']??0);$type=co_id($_GET['sales_type_id']??0);$employee=co_id($_GET['employee_id']??0);
 $status=(string)($_GET['status']??'pending');if(!in_array($status,['all','pending','paid','partial','overdue'],true))json_error('Invalid payment status.',422);
 $rawSearch=$_GET['q']??'';if(!is_string($rawSearch)||strlen($rawSearch)>200)json_error('Invalid search or search is too long.',422);$search=trim($rawSearch);
 $employeeScope=$group==='salesman'||$employee>0;
 if($employeeScope&&!$canEmployee)json_error('Employee Sales Report View permission required.',403);
 if($employeeScope)$actions=array_values(array_intersect($actions,$employeeActions));
 if($employeeScope&&$staff&&($assignedLine<1||($employee&&$employee!==(int)$u['id'])||($line&&$line!==$assignedLine)))json_error('Employee report is restricted to your assigned line and own sales.',403);
 $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->beginTransaction();
 $customers=co_rows($db,'SELECT id,customer_name,customer_code,line_id,sales_type_id,opening_balance,opening_balance_type,created_at FROM customers WHERE branch_id=? ORDER BY customer_name',[$branch]);$cs=array_column($customers,null,'id');
 $lines=co_rows($db,'SELECT id,line_name AS name FROM business_lines WHERE branch_id=? ORDER BY line_name',[$branch]);$lm=array_column($lines,'name','id');
 $types=co_rows($db,'SELECT id,seller_type_name AS name FROM sales_types WHERE branch_id=? ORDER BY seller_type_name',[$branch]);$tm=array_column($types,'name','id');
 $employees=$canEmployee?co_rows($db,"SELECT u.id,COALESCE(NULLIF(e.name,''),u.name) name FROM users u LEFT JOIN employees e ON e.user_id=u.id AND e.branch_id=u.branch_id WHERE u.branch_id=? ORDER BY name",[$branch]):[];
 if($staff)$employees=array_values(array_filter($employees,fn($e)=>(int)$e['id']===(int)$u['id']));$em=array_column($employees,'name','id');
 if(($customer&&!isset($cs[$customer]))||($line&&!isset($lm[$line]))||($type&&!isset($tm[$type]))||($employee&&!isset($em[$employee])))json_error('Filter is unavailable in this branch.',403);
 if(isset($_GET['options'])){$db->commit();json_success('Report options.',['customers'=>array_map(fn($c)=>['id'=>$c['id'],'name'=>$c['customer_name']],$customers),'lines'=>$lines,'types'=>$types,'employees'=>$employees,'groups'=>$groups,'allowed_actions'=>$actions]);}
 // Final invoices and line sales exactly match cp_invoices in customer-payments.php.
 $invoices=co_rows($db,'SELECT s.id,s.customer_id,s.customer_name,s.document_no,s.document_date,s.due_date,s.grand_total,COALESCE(s.line_id,c.line_id) line_id,COALESCE(s.sales_type_id,c.sales_type_id) sales_type_id,COALESCE(s.salesperson_user_id,s.created_by) employee_id FROM sales_invoices s JOIN customers c ON c.id=s.customer_id AND c.branch_id=s.branch_id WHERE s.branch_id=? AND s.status=2 AND s.document_type IN (4,5) AND s.document_date<=? ORDER BY s.document_date,s.id',[$branch,$to]);
 // Sources 1=receipt, 2=return credit, 3=opening advance, 4=cashback, 5=settlement discount.
 // Only applied amounts reduce a debt. Unallocated receipts and credits are not deducted twice.
 $allocationRows=co_rows($db,"SELECT a.customer_id,a.target_type,a.target_id,a.source_type,a.amount,DATE(a.created_at) applied_date,ct.transaction_date,ct.payment_for,sr.return_date,DATE(c.created_at) customer_date
 FROM customer_transaction_allocations a JOIN customers c ON c.id=a.customer_id AND c.branch_id=a.branch_id
 LEFT JOIN customer_transactions ct ON a.source_type IN (1,4,5) AND ct.id=a.source_id AND ct.customer_id=a.customer_id AND ct.branch_id=a.branch_id AND ct.status=1 AND ((a.source_type IN (1,5) AND ct.transaction_type=1) OR (a.source_type=4 AND ct.transaction_type=3))
 LEFT JOIN sales_return_items ri ON a.source_type=2 AND ri.id=a.source_id AND ri.settlement_type=1
 LEFT JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.branch_id=a.branch_id AND sr.status=1
 LEFT JOIN sales_invoices rs ON rs.id=sr.sales_invoice_id AND rs.branch_id=a.branch_id AND rs.customer_id=a.customer_id AND rs.status=2
 WHERE a.branch_id=? AND a.status=1 AND a.target_type IN (1,2) AND a.amount>0 AND ((a.source_type IN (1,4,5) AND ct.id IS NOT NULL) OR (a.source_type=2 AND rs.id IS NOT NULL) OR (a.source_type=3 AND a.source_id=c.id AND c.opening_balance_type=2))",[$branch]);
 $alloc=[];foreach($allocationRows as $a){$s=(int)$a['source_type'];$date=$s===2?max($a['return_date'],$a['applied_date']):($s===3?max($a['customer_date'],$a['applied_date']):(($s===4||($s===1&&(int)$a['payment_for']===4))?max($a['transaction_date'],$a['applied_date']):$a['transaction_date']));$key=(int)$a['customer_id'].':'.((int)$a['target_type']===1?'opening':(int)$a['target_id']);$alloc[$key][]=['date'=>$date,'amount'=>$a['amount'],'kind'=>$s===1?'received':($s===5?'discount':'credits')];}
 $db->commit();
 $debts=[];foreach($invoices as $i){$cid=(int)$i['customer_id'];if(!isset($cs[$cid]))continue;$debts[]=['kind'=>'invoice','id'=>(int)$i['id'],'customer_id'=>$cid,'date'=>$i['document_date'],'due_date'=>$i['due_date'],'amount'=>$i['grand_total'],'line_id'=>(int)$i['line_id'],'type_id'=>(int)$i['sales_type_id'],'employee_id'=>(int)$i['employee_id'],'label'=>$i['document_no']];}
 // Opening debit has no salesman; do not distribute it across employee sales.
 if(!$employeeScope||(!$staff&&!$employee))foreach($customers as $c){if((int)$c['opening_balance_type']!==1||(float)$c['opening_balance']<=0)continue;$debts[]=['kind'=>'opening','id'=>0,'customer_id'=>(int)$c['id'],'date'=>substr($c['created_at'],0,10),'due_date'=>null,'amount'=>$c['opening_balance'],'line_id'=>(int)$c['line_id'],'type_id'=>(int)$c['sales_type_id'],'employee_id'=>0,'label'=>'Opening balance'];}
 $buckets=[];
 foreach($debts as $d){$cid=$d['customer_id'];if($d['date']>$to||($customer&&$cid!==$customer)||($line&&$d['line_id']!==$line)||($type&&$d['type_id']!==$type)||($employee&&$d['employee_id']!==$employee))continue;
   if($employeeScope&&$staff&&($d['employee_id']!==(int)$u['id']||$d['line_id']!==$assignedLine))continue;
   $searchValues=[$cs[$cid]['customer_name'],$cs[$cid]['customer_code'],$d['label'],$lm[$d['line_id']]??'Unassigned line',$tm[$d['type_id']]??'Unassigned sales type'];
   if($employeeScope&&$canEmployee)$searchValues[]=$em[$d['employee_id']]??'Unassigned salesman';
   if(!co_search_match($search,$searchValues))continue;
   $key=$cid.':'.($d['kind']==='opening'?'opening':$d['id']);$v=co_debt($d,$alloc[$key]??[],$from,$to);if($v['opening']===0&&$v['sales']===0&&$v['received']===0&&$v['credits']===0&&$v['discount']===0)continue;$v['face']=co_cents($d['amount']);
   if($group==='invoice'){$g=$key;$label=$d['label'].' / '.$cs[$cid]['customer_name'];}elseif($group==='line'){$g='l'.$d['line_id'];$label=$lm[$d['line_id']]??'Unassigned line';}elseif($group==='type'){$g='t'.$d['type_id'];$label=$tm[$d['type_id']]??'Unassigned sales type';}elseif($group==='salesman'){$g='e'.$d['employee_id'];$label=$em[$d['employee_id']]??'Unassigned salesman';}else{$g='c'.$cid;$label=$cs[$cid]['customer_name'];}
   if(!isset($buckets[$g]))$buckets[$g]=['item'=>$label,'v'=>co_zero()+['face'=>0],'customer_id'=>$group==='customer'?$cid:0,'view_url'=>$group==='invoice'&&$d['id']&&$canInvoice?'sales-view.php?ref='.rawurlencode(encryptReference('sales_invoice',$d['id'])):'','customers'=>[]];
   co_add($buckets[$g]['v'],$v);if($v['outstanding']>0)$buckets[$g]['customers'][$cid]=true;
 }
 $rows=[];$sum=co_zero();$pending=[];
 foreach($buckets as $b){$v=$b['v'];if(!co_status($v,$status))continue;unset($v['face']);co_add($sum,$v);$pending+=$b['customers'];$rows[]=['item'=>$b['item'],'customer_id'=>$b['customer_id'],'view_url'=>$b['view_url']]+co_money_values($v);}
 usort($rows,fn($a,$b)=>($b['outstanding']<=>$a['outstanding'])?:strcasecmp($a['item'],$b['item']));
 if(count($rows)>20000)json_error('Too many rows. Narrow the report filters.',422);
 json_success('Outstanding report loaded.',['rows'=>$rows,'summary'=>co_money_values($sum)+['pending_customers'=>count($pending)],'allowed_actions'=>$actions,'groups'=>$groups]);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Customer outstanding: '.$e->getMessage());json_error($e instanceof RuntimeException&&$e->getMessage()==='Overallocated receivable; review customer payments.'?$e->getMessage():'Unable to load outstanding report. Check server log.',500);}
