<?php
/** Fuel Station ERP | EDC ledger. Existing branch, DSR and bank permissions. */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
require_once __DIR__.'/edc-ledger-service.php';
try{
 $method=request_method();if(!in_array($method,['GET','POST'],true))bl_fail('Method not allowed.',405);
 $data=$method==='POST'?request_data():$_GET;$op=$method==='GET'?'report':($data['operation']??'');
 if(!in_array($op,['report','post','reverse'],true)||($method==='POST'&&$op==='report'))bl_fail('Unknown operation.');
 $access=require_permission('bunk-swiping-machines.php',$method==='GET'?ACTION_VIEW:ACTION_UPDATE);
 $dsr=require_permission('dsr.php',$op==='post'?ACTION_POST:($op==='reverse'?ACTION_REVERSE:ACTION_VIEW));
 $user=$access['user'];$branch=(int)($user['branch_id']??0);$actor=(int)$user['id'];$db=db();
 if($branch<1||(int)($user['role_type']??0)===2)bl_fail('Select an active branch login.',403);
 if($method==='POST')$db->beginTransaction();
 $scope=bl_rows($db,'SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id AND c.status=1 WHERE b.id=? AND b.status=1'.($method==='POST'?' FOR UPDATE':''),[$branch]);if(!$scope)bl_fail('Branch unavailable.',403);$company=(int)$scope[0]['company_id'];
 $machines=el_machines($db,$branch);$installed=bl_has($db,'edc_transactions');$bankReady=bl_has($db,'bank_transactions');
 $shifts=bl_rows($db,'SELECT id,shift_name AS name FROM work_shifts WHERE branch_id=? AND status=1 ORDER BY start_time,id',[$branch]);
 $audit=static function(int $action,array $new,array $old=[],?int $id=null)use($actor,$branch,$company,$access):void{audit_log($actor,$action,['branch_id'=>$branch,'company_id'=>$company,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old,'new_data'=>$new]);};
 if($method==='GET'){
  $pf=bl_date($data['pending_from']??$data['from']??date('Y-m-d'));$pt=bl_date($data['pending_to']??$data['to']??$pf);$rf=bl_date($data['received_from']??$pf);$rt=bl_date($data['received_to']??$pt);
  if($pf>$pt||$rf>$rt)bl_fail('Start dates must not exceed end dates.');
  if((new DateTimeImmutable(min($pf,$rf)))->diff(new DateTimeImmutable(max($pt,$rt)))->days>366)bl_fail('Choose a combined range of at most 367 days.');
  $raw=$data['machine']??'';$id=$raw===''?(array_key_first(array_filter($machines,static fn($m)=>$m['active']))??array_key_first($machines)):el_machine($machines,$raw,false)['id'];
  $report=$id===null?null:el_report($machines[$id],el_history($db,$branch,$company,max($pt,$rt),$machines),$pf,$pt,$rf,$rt);
  json_success('EDC ledger loaded.',['machines'=>array_values($machines),'machine'=>$id,'shifts'=>$shifts,'report'=>$report,'pending_from'=>$pf,'pending_to'=>$pt,'received_from'=>$rf,'received_to'=>$rt,'installed'=>$installed,'bank_installed'=>$bankReady,'actions'=>array_map('intval',$access['actions']),'dsr_actions'=>array_map('intval',$dsr['actions'])]);
 }
 if(!$installed||!$bankReady)bl_fail('Install migrations 11 and 12 before posting.',409);
 if($op==='reverse'){
  $id=filter_var($data['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)bl_fail('Invalid transaction.');$row=bl_rows($db,'SELECT * FROM edc_transactions WHERE id=? AND branch_id=? AND status=1 FOR UPDATE',[$id,$branch]);if(!$row)bl_fail('Posted EDC transaction not found.',404);$old=$row[0];$m=el_machine($machines,$old['machine_id'],false);$date=$old['transaction_date'];bl_open_day($db,$branch,$date);el_check_date($m,$date);
  if($old['bank_transaction_id']){
   require_permission('bunk-bank-accounts.php',ACTION_UPDATE);
   $linked=bl_rows($db,"SELECT * FROM bank_transactions WHERE id=? AND branch_id=? AND status=1 AND transaction_type='incoming' AND category_id='edc_settlement' FOR UPDATE",[$old['bank_transaction_id'],$branch]);if(!$linked)bl_fail('Linked bank movement unavailable. Contact administrator.',409);
   $banks=bl_banks($db,$branch);$found=false;foreach($banks as $bank)if(in_array($linked[0]['bank_key'],$bank['aliases'],true)){bl_check_date($bank,$date);$found=true;break;}if(!$found)bl_fail('Linked bank unavailable.',409);
   $q=$db->prepare('UPDATE bank_transactions SET status=2,reversed_by=?,reversed_at=NOW() WHERE id=? AND branch_id=? AND status=1');$q->execute([$actor,$old['bank_transaction_id'],$branch]);
  }else{
   // A manual reversal must not leave subsequent receipts unsupported.
   $history=el_history($db,$branch,$company,date('Y-m-d'),$machines);$history['rows']=array_values(array_filter($history['rows'],static fn($r)=>$r['id']!=='edc:'.$id));
   $check=el_report($m,$history,$date,date('Y-m-d'),$date,date('Y-m-d'));foreach($check['rows'] as $r)if($r['received']!==null&&($r['balance']===null||bl_cents($r['balance'])<0))bl_fail('Reverse related receipts before removing this settlement.',409);
  }
  $q=$db->prepare('UPDATE edc_transactions SET status=2,reversed_by=?,reversed_at=NOW() WHERE id=? AND branch_id=? AND status=1');$q->execute([$actor,$id,$branch]);$audit(ACTION_REVERSE,['operation'=>'reverse_edc','bank_transaction_id'=>$old['bank_transaction_id']],$old,(int)$id);$db->commit();json_success('EDC transaction reversed.');
 }
 $kind=$data['type']??'';if(!in_array($kind,['manual','received'],true))bl_fail('Choose a valid transaction type.');$m=el_machine($machines,$data['machine']??null);$date=bl_date($data['date']??null);$amount=bl_amount($data['amount']??null);$notes=bl_text($data['notes']??'',255);$token=bl_text($data['request_token']??'',32,true);if(!preg_match('/^[a-f0-9]{32}$/D',$token))bl_fail('Invalid request token.');
 $shift=null;$batch=null;$count=null;$reference=null;
 if($kind==='manual'){$shift=filter_var($data['shift_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$shift||!in_array($shift,array_map('intval',array_column($shifts,'id')),true))bl_fail('Select an active duty shift.');$batch=bl_text($data['batch_number']??'',100,true);$count=filter_var($data['txn_count']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);if(!$count)bl_fail('Enter a positive transaction count.');}
 else{$reference=bl_text($data['reference']??'',100,true);require_permission('bunk-bank-accounts.php',ACTION_UPDATE);}
 $existing=bl_rows($db,'SELECT * FROM edc_transactions WHERE branch_id=? AND request_token=?',[$branch,$token]);
 if($existing){$r=$existing[0];if((int)$r['machine_id']!==$m['id']||$r['transaction_date']!==$date||$r['transaction_type']!==$kind||(string)$r['amount']!==$amount||($r['shift_id']===null?null:(int)$r['shift_id'])!==$shift||$r['batch_number']!==$batch||($r['txn_count']===null?null:(int)$r['txn_count'])!==$count||$r['reference_no']!==$reference||$r['notes']!==$notes||(int)$r['status']!==1)bl_fail('Request token already used for another or reversed transaction.',409);$db->commit();json_success('EDC transaction already recorded.',['id'=>(int)$r['id']]);}
 bl_open_day($db,$branch,$date);el_check_date($m,$date);$bankId=null;
 $history=el_history($db,$branch,$company,date('Y-m-d'),$machines);
 if($kind==='manual'){
  foreach($history['rows'] as $r)if($r['machine_id']===$m['id']&&$r['date']===$date&&$r['shift_id']===$shift&&$r['kind']==='automatic')bl_fail('This machine and shift already have finalized cashier EDC declarations. Use the duty record, not a manual duplicate.',409);
  $unfinished=bl_rows($db,'SELECT es.id FROM employee_shifts es JOIN operational_days o ON o.id=es.operational_day_id AND o.branch_id=? WHERE o.business_date=? AND es.work_shift_id=? AND es.status=1 LIMIT 1',[$branch,$date,$shift]);if($unfinished)bl_fail('Complete the cashier duties for this shift before adding a manual settlement.',409);
 }else{
  if(!$m['bank_key'])bl_fail('Map this EDC machine to an active bank account first.',409);$bank=bl_bank(bl_banks($db,$branch),$m['bank_key']);bl_check_date($bank,$date);
  $aliases=$bank['aliases'];$marks=implode(',',array_fill(0,count($aliases),'?'));$duplicate=bl_rows($db,"SELECT id FROM bank_transactions WHERE branch_id=? AND status=1 AND reference_no=? AND (bank_key IN ($marks) OR destination_bank_key IN ($marks)) LIMIT 1",array_merge([$branch,$reference],$aliases,$aliases));if($duplicate)bl_fail('This bank reference is already recorded. Reconcile the existing entry instead of posting a second bank credit.',409);
  if($bank['account_id']&&bl_has($db,'day_book_bank_deposits')&&bl_rows($db,'SELECT id FROM day_book_bank_deposits WHERE branch_id=? AND bank_account_id=? AND transaction_id=? AND status=1 LIMIT 1',[$branch,$bank['account_id'],$reference]))bl_fail('This bank reference is already recorded as a cash deposit.',409);
  $rep=el_report($m,$history,$date,$date,$date,$date);if($rep['closing']===null||bl_cents($rep['closing'])<bl_cents($amount))bl_fail('Receipt exceeds the known pending balance, or EDC history is incomplete.',409);
  $future=el_report($m,$history,$date,date('Y-m-d'),$date,date('Y-m-d'));foreach($future['rows'] as $r)if($r['date']>$date&&$r['received']!==null&&($r['balance']===null||bl_cents($r['balance'])<bl_cents($amount)))bl_fail('Backdated receipt would over-settle a later transaction.',409);
  $q=$db->prepare("INSERT INTO bank_transactions (branch_id,transaction_date,bank_key,bank_name,transaction_type,category_id,category_name,amount,reference_no,notes,request_token,created_by) VALUES (?,?,?,?,'incoming','edc_settlement',?,?,?,?,?,?)");
  $q->execute([$branch,$date,$bank['key'],$bank['name'],'EDC Settlement - '.mb_substr($m['name'],0,125),$amount,$reference,$notes,'edc:'.$token,$actor]);$bankId=(int)$db->lastInsertId();
 }
 $q=$db->prepare('INSERT INTO edc_transactions (branch_id,machine_id,transaction_date,transaction_type,amount,shift_id,batch_number,txn_count,bank_transaction_id,reference_no,notes,request_token,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$branch,$m['id'],$date,$kind,$amount,$shift,$batch,$count,$bankId,$reference,$notes,$token,$actor]);$id=(int)$db->lastInsertId();
 $audit(ACTION_POST,['operation'=>'post_edc','type'=>$kind,'machine'=>$m['id'],'date'=>$date,'amount'=>$amount,'batch'=>$batch,'reference'=>$reference,'bank_transaction_id'=>$bankId],[],$id);$db->commit();json_success('EDC transaction recorded.',['id'=>$id]);
}catch(PDOException $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('EDC ledger SQL: '.$e->getMessage());json_error((string)$e->getCode()==='23000'?'Duplicate batch, receipt reference or request.':'Unable to load or save EDC ledger.',(string)$e->getCode()==='23000'?409:500);}
catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();$c=$e->getCode();if($e instanceof RuntimeException&&is_int($c)&&$c>=400&&$c<500)json_error($e->getMessage(),$c);error_log('EDC ledger: '.$e->getMessage());json_error('Unable to complete EDC ledger request.',500);}
