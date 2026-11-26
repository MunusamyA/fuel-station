<?php
/** Fuel Station ERP | Incomes / Expenses > All Income.
 * Other-income receipts only; fuel/credit sales are never reposted here.
 * Uses branch app_settings for type names, existing payment masters, and a
 * dedicated transaction table installed through sql/08_other_income_receipts.sql.
 * The source ERP schema has no general-purpose other-income transaction table.
 * Customer collections and expenses are intentionally not reused for income.
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

const AI_KEY='other_income_types_v1';
function ai_fail(string $message,int $status=422): never {throw new RuntimeException($message,$status);}
function ai_branch(PDO $db,array $user): array {
    if((int)($user['role_type']??0)===2) ai_fail('Use an active business-branch login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1) ai_fail('No branch assigned to this login.',403);
    $q=$db->prepare('SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id AND c.status=1 WHERE b.id=? AND b.status=1 LIMIT 1');
    $q->execute([$branch]);$company=(int)$q->fetchColumn();
    if($company<1)ai_fail('Business branch is inactive.',403);
    return [$branch,$company];
}
function ai_id(mixed $value,string $label,bool $optional=false): int {
    if($optional&&($value===null||$value===''||$value==='0'||$value===0))return 0;
    if(!is_scalar($value))ai_fail('Invalid '.$label.'.');
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$optional?0:1]]);
    if($id===false)ai_fail('Invalid '.$label.'.');return (int)$id;
}
function ai_date(mixed $raw,string $label):string {
    if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw))ai_fail('Choose a valid '.$label.'.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
    if(!$d||$d->format('Y-m-d')!==$raw||$raw<'2000-01-01'||$raw>date('Y-m-d'))ai_fail('Choose a valid '.$label.' (not a future date).');
    return $raw;
}
function ai_amount(mixed $raw):string {
    if(!is_scalar($raw))ai_fail('Invalid income amount.');
    $s=trim((string)$raw);
    if(!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$s)||(float)$s<=0)ai_fail('Enter a positive income amount with at most 2 decimal places.');
    return number_format((float)$s,2,'.','');
}
function ai_text(mixed $raw,string $label,int $max=255):string {
    if(!is_string($raw))ai_fail('Invalid '.$label.'.');
    $s=trim($raw);
    if(mb_strlen($s,'UTF-8')>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$s))ai_fail($label.' contains invalid characters or is too long.');
    return $s;
}
function ai_token(mixed $raw):string {
    if(!is_string($raw)||!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/D',$raw))ai_fail('Invalid save token. Reload and retry.');
    return strtolower($raw);
}
function ai_default_types():array {
    // Category IDs are stable, and these special codes survive renaming.
    return [
      ['id'=>1,'name'=>'Car Wash','code'=>'standard'],
      ['id'=>2,'name'=>'Emission Test','code'=>'standard'],
      ['id'=>3,'name'=>'General Income','code'=>'standard'],
      ['id'=>4,'name'=>'Insurance Point','code'=>'standard'],
      ['id'=>5,'name'=>'Puncture Shop','code'=>'standard'],
      ['id'=>6,'name'=>'Return Salary Adv','code'=>'salary_return'],
      ['id'=>7,'name'=>'Return Cashier Shortage','code'=>'shortage_return'],
      ['id'=>8,'name'=>'Petrocard Recharge','code'=>'recharge'],
    ];
}
function ai_master(PDO $db,int $branch,bool $lock=false):array {
    $q=$db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$branch,AI_KEY]);$raw=$q->fetchColumn();
    if($raw===false){
        $next=9;
        // Preserve historical IDs even if someone removed the settings row.
        $t=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $t->execute(['other_income_receipts']);
        if((int)$t->fetchColumn()===1){
            $x=$db->prepare('SELECT COALESCE(MAX(income_type_id),0) FROM other_income_receipts WHERE branch_id=?');
            $x->execute([$branch]);$next=max($next,(int)$x->fetchColumn()+1);
        }
        return ['revision'=>0,'next_id'=>$next,'types'=>ai_default_types()];
    }
    try{$d=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){ai_fail('Income type master JSON is invalid.',409);}
    if(!is_array($d)||!is_array($d['types']??null))ai_fail('Income type master is corrupted.',409);
    $out=[];$codes=['standard','salary_return','shortage_return','recharge'];$seen=[];$highest=8;
    foreach($d['types'] as $r){
        if(!is_array($r))ai_fail('Income type master has an invalid entry.',409);
        $id=(int)($r['id']??0);$name=trim((string)($r['name']??''));$code=(string)($r['code']??'standard');
        if($id<1||$name===''||mb_strlen($name,'UTF-8')>120||!in_array($code,$codes,true)||isset($seen[$id]))
            ai_fail('Income type master contains invalid or duplicate records.',409);
        $seen[$id]=true;$highest=max($highest,$id);
        $out[]=['id'=>$id,'name'=>$name,'code'=>$code];
    }
    // Next ID is saved independently of the active category list. It must never
    // go backwards after deleting a type, or an old receipt could match a new type.
    $next=max(9,$highest+1,(int)($d['next_id']??0));
    if(!isset($d['next_id'])){
        // Upgrade legacy JSON masters created before next_id was tracked.
        $test=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $test->execute(['other_income_receipts']);
        if((int)$test->fetchColumn()===1){
            $r=$db->prepare('SELECT COALESCE(MAX(income_type_id),0) FROM other_income_receipts WHERE branch_id=?');
            $r->execute([$branch]);$next=max($next,(int)$r->fetchColumn()+1);
        }
    }
    return ['revision'=>(int)($d['revision']??0),'next_id'=>$next,'types'=>$out];
}
function ai_save_master(PDO $db,int $branch,int $actor,array $data):void {
    $q=$db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by),updated_at=NOW()');
    $q->execute([$branch,AI_KEY,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'Branch income types, revision and stable accounting codes',$actor]);
}
function ai_schema(PDO $db):void {
    $q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $q->execute(['other_income_receipts']);
    if(!(int)$q->fetchColumn())ai_fail('Income receipt table is missing. Import sql/08_other_income_receipts.sql into this Fuel Station database before saving.',409);
}
function ai_day(PDO $db,int $branch,string $date):int {
    $q=$db->prepare('SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1 FOR UPDATE');
    $q->execute([$branch,$date]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if(!$r||(int)$r['status']!==1)ai_fail('Operational day '.$date.' is not open. Open the day before recording receipts.',409);
    return (int)$r['id'];
}
/** Bank choices reuse both real accounts and the Bunk Bank Name master.
 * A bank-name-only master choice is not silently converted into a ledger account.
 */
function ai_banks(PDO $db,int $branch):array {
    $q=$db->prepare('SELECT id,bank_name,account_number FROM bank_accounts WHERE branch_id=? AND status=1 ORDER BY bank_name,id');
    $q->execute([$branch]);$real=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$real[(int)$row['id']]=$row;}
    $q=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='bunk_bank_master_v1' LIMIT 1");
    $q->execute([$branch]);$raw=$q->fetchColumn();$master=$raw===false?[]:json_decode((string)$raw,true);
    $banks=[];$used=[];
    if(is_array($master))foreach($master as $r){
        if(!is_array($r)||(int)($r['status']??1)!==1)continue;
        $id=(string)($r['id']??'');$name=trim((string)($r['name']??''));
        if($id===''||strlen($id)>60||!preg_match('/^[a-zA-Z0-9_-]+$/D',$id)||$name==='')continue;
        $realId=(int)($r['bank_account_id']??0);
        if($realId>0&&!isset($real[$realId]))continue;
        $bankType=trim((string)($r['account_type']??''));
        $label=$name.($bankType!==''?' - '.$bankType:'');
        $banks[]=['id'=>'master:'.$id,'name'=>$label,'real_account_id'=>$realId?:null];
        if($realId>0)$used[$realId]=true;
    }
    foreach($real as $id=>$r){
        if(isset($used[$id]))continue;
        $banks[]=['id'=>'account:'.$id,'name'=>(string)$r['bank_name'].' ····'.substr((string)$r['account_number'],-4),'real_account_id'=>$id];
    }
    return $banks;
}
function ai_bank_choice(PDO $db,int $branch,mixed $raw):array {
    if(!is_string($raw)||!preg_match('/^(?:master:[a-zA-Z0-9_-]{1,60}|account:[1-9]\d{0,19})$/D',$raw))ai_fail('Select a valid bank name.');
    foreach(ai_banks($db,$branch) as $b){if($b['id']===$raw)return $b;}
    ai_fail('Bank name is inactive or not found in this branch.',409);
}
function ai_options(PDO $db,int $branch,int $company):array {
    $q=$db->prepare('SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE status=1 AND (company_id IS NULL OR company_id=?) ORDER BY id');$q->execute([$company]);$methods=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),
        static fn(array $m):bool=>in_array(strtoupper(trim((string)$m['method_code'])),['CASH','UPI','BANK','CARD','CHEQUE','NEFT','RTGS','IMPS','WALLET','OTHER'],true)));
    $q=$db->prepare('SELECT id,name,staff_type FROM employees WHERE branch_id=? AND status=1 ORDER BY name,id LIMIT 500');$q->execute([$branch]);$employees=$q->fetchAll(PDO::FETCH_ASSOC);
    $banks=ai_banks($db,$branch);
    $q=$db->prepare('SELECT id,wallet_name AS name FROM wallet_accounts WHERE branch_id=? AND status=1 ORDER BY wallet_name,id');$q->execute([$branch]);$wallets=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT id,machine_name AS name FROM swiping_machines WHERE branch_id=? AND status=1 ORDER BY machine_name,id');$q->execute([$branch]);$cards=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT business_date FROM operational_days WHERE branch_id=? AND status=1 ORDER BY business_date DESC,id DESC LIMIT 1');$q->execute([$branch]);$day=$q->fetchColumn();
    return compact('methods','employees','banks','wallets','cards')+['open_date'=>$day?:null];
}
function ai_method(PDO $db,int $company,int $id):array {
    $q=$db->prepare('SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE id=? AND status=1 AND (company_id IS NULL OR company_id=?) LIMIT 1');
    $q->execute([$id,$company]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)ai_fail('Select a valid active payment mode.');return $r;
}
function ai_master_reference(PDO $db,string $table,int $branch,int $id,string $label):?array {
    if($id===0)return null;
    $col=match($table){'bank_accounts'=>'bank_name','wallet_accounts'=>'wallet_name','swiping_machines'=>'machine_name',default=>ai_fail('Invalid master reference.',500)};
    $q=$db->prepare('SELECT id,`'.$col.'` AS name FROM `'.$table.'` WHERE branch_id=? AND id=? AND status=1 LIMIT 1');
    $q->execute([$branch,$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if(!$r)ai_fail('Select a valid '.$label.' for this branch.',409);return $r;
}
function ai_salary_return(PDO $db,array $access,int $branch,int $actor,int $employee,string $date,string $amount,string $method,string $bankName,string $ref,?string $chequeDate,string $notes):int {
    $grant=effective_actions_for_menu($access['user'],menu_by_path('salary-ledger.php'));
    if(!in_array(ACTION_CREATE,$grant,true))ai_fail('Salary Ledger Create permission is required for Return Salary Adv.',403);
    $map=['CASH'=>'Cash','CHEQUE'=>'Cheque','UPI'=>'UPI','WALLET'=>'UPI','NEFT'=>'NEFT','RTGS'=>'RTGS','IMPS'=>'IMPS','BANK'=>'Bank Transfer'];
    $mode=$map[$method]??null;
    if(!$mode)ai_fail('This payment mode cannot post a salary-advance return. Use Cash, UPI, Cheque or Bank Transfer.',422);
    if($mode!=='Cash'&&$mode!=='UPI'&&$bankName==='')ai_fail('Select a bank for salary-advance returns.');
    if($mode!=='Cash'&&$ref==='')ai_fail('Transaction reference is required for salary-advance returns.');
    if(mb_strlen($bankName,'UTF-8')>120)ai_fail('Selected bank name is too long for the salary ledger.',422);
    $q=$db->prepare('SELECT id FROM employees WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE');$q->execute([$employee,$branch]);if(!$q->fetchColumn())ai_fail('Selected employee is not in this branch.',409);
    $q=$db->prepare('SELECT COALESCE(SUM(CASE WHEN entry_type=1 AND opening_side=2 THEN -amount WHEN entry_type IN (1,2) THEN amount ELSE -amount END),0) FROM employee_salary_ledger WHERE branch_id=? AND employee_id=? AND entry_date<=?');
    $q->execute([$branch,$employee,$date]);$outstanding=(int)round(((float)$q->fetchColumn())*100);
    if((int)round(((float)$amount)*100)>$outstanding)ai_fail('Salary advance return exceeds outstanding advance of ₹'.number_format(max(0,$outstanding)/100,2).'.',409);
    $q=$db->prepare('INSERT INTO employee_salary_ledger (branch_id,employee_id,opening_employee_id,entry_date,entry_type,opening_side,amount,payment_mode,bank_name,payment_reference,cheque_date,notes,created_by,updated_by) VALUES(?,?,NULL,?,3,0,?,?,?,?,?,?,?,?)');
    $q->execute([$branch,$employee,$date,$amount,$mode,$bankName?:null,$ref?:null,$chequeDate,$notes?:null,$actor,$actor]);
    return (int)$db->lastInsertId();
}
function ai_report(PDO $db,int $branch,array $filters):array {
    $from=ai_date($filters['from']??date('Y-m-01'),'Start Date');$to=ai_date($filters['to']??date('Y-m-d'),'End Date');
    if($from>$to)ai_fail('Start Date must not be after End Date.');
    $type=ai_id($filters['income_type_id']??0,'income type',true);$method=ai_id($filters['payment_method_id']??0,'payment mode',true);
    $sql='SELECT r.id,r.income_date,r.income_type_name AS income_type,r.receipt_kind,r.amount,r.notes,r.status,r.payment_reference,r.bank_account_id,r.card_machine_id,r.wallet_id,
                   COALESCE(pm.method_name,\'—\') AS method_name,COALESCE(u.name,\'—\') AS added_by,COALESCE(e.name,\'\') AS employee_name
          FROM other_income_receipts r
          LEFT JOIN payment_methods pm ON pm.id=r.payment_method_id
          LEFT JOIN users u ON u.id=r.created_by
          LEFT JOIN employees e ON e.id=r.employee_id AND e.branch_id=r.branch_id
          WHERE r.branch_id=? AND r.income_date BETWEEN ? AND ?';
    $args=[$branch,$from,$to];if($type>0){$sql.=' AND r.income_type_id=?';$args[]=$type;}if($method>0){$sql.=' AND r.payment_method_id=?';$args[]=$method;}
    $sql.=' ORDER BY r.income_date DESC,r.id DESC LIMIT 5001';
    $q=$db->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)>5000)ai_fail('More than 5,000 receipts match. Narrow the date range.',409);
    $total=0;$count=0;foreach($rows as &$r){$r['id']=(int)$r['id'];$r['amount']=(float)$r['amount'];$r['status']=(int)$r['status'];if($r['status']===1){$total+=(int)round($r['amount']*100);$count++;}}unset($r);
    return ['rows'=>$rows,'total'=>round($total/100,2),'count'=>$count];
}

try {
    $http=request_method();$data=$http==='POST'?request_data():[];
    $op=$http==='POST'?(string)($data['operation']??''):(string)($_GET['view']??'setup');
    $action=$http==='GET'?ACTION_VIEW:match($op){'save_batch','add_type'=>ACTION_CREATE,'edit_type'=>ACTION_UPDATE,'delete_type'=>ACTION_DELETE,default=>0};
    if(!$action)ai_fail('Unsupported operation.',405);
    $access=require_permission('all-income.php',$action);
    $db=db();[$branch,$company]=ai_branch($db,$access['user']);$actor=(int)$access['user']['id'];
    if($http==='GET'){
        if($op==='setup'){
            $master=ai_master($db,$branch);$options=ai_options($db,$branch,$company);
            json_success('Income options loaded.', $master+$options+['allowed_actions'=>array_values(array_map('intval',$access['actions']))]);
        }
        if($op==='report'){ai_schema($db);json_success('Income receipts loaded.',ai_report($db,$branch,$_GET));}
        ai_fail('Unsupported view.',404);
    }
    if($op==='add_type'||$op==='edit_type'||$op==='delete_type'){
        $db->beginTransaction();
        try {
            // A branch-level lock also serializes the first write, when the
            // app_settings row for income types does not exist yet.
            $lock=$db->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
            $lock->execute([$branch]);
            $master=ai_master($db,$branch,true);$revision=ai_id($data['revision']??0,'master revision',true);
            if($revision!==$master['revision'])ai_fail('Income types changed in another session. Reload the page.',409);
            $types=$master['types'];$id=0;$before=null;
            if($op==='add_type'){
                $name=ai_text($data['name']??null,'Income type name',120);
                if($name==='')ai_fail('Enter income type name.');
                if(count($types)>=80)ai_fail('Maximum 80 income types allowed.');
                foreach($types as $t)if(mb_strtolower($t['name'])===mb_strtolower($name))ai_fail('This income type already exists.',409);
                $id=(int)$master['next_id'];
                $master['next_id']=$id+1;
                $types[]=['id'=>$id,'name'=>$name,'code'=>'standard'];
            }else{
                $id=ai_id($data['id']??null,'income type');$index=null;
                foreach($types as $i=>$type)if($type['id']===$id){$index=$i;break;}
                if($index===null)ai_fail('Income type not found.',404);
                $before=$types[$index];
                if($op==='edit_type'){
                    $name=ai_text($data['name']??null,'Income type name',120);if($name==='')ai_fail('Enter income type name.');
                    foreach($types as $t)if($t['id']!==$id&&mb_strtolower($t['name'])===mb_strtolower($name))ai_fail('Income type already exists.',409);
                    $types[$index]['name']=$name;
                }else{
                    if(in_array($before['code'],['salary_return','shortage_return'],true))ai_fail('Special return types are required for linked payroll and cashier receipts.',409);
                    ai_schema($db);
                    $q=$db->prepare('SELECT COUNT(*) FROM other_income_receipts WHERE branch_id=? AND income_type_id=?');$q->execute([$branch,$id]);
                    if((int)$q->fetchColumn()>0)ai_fail('This type has saved receipts. Rename it instead of deleting.',409);
                    array_splice($types,$index,1);
                }
            }
            $result=['revision'=>$master['revision']+1,'next_id'=>$master['next_id'],'types'=>array_values($types)];ai_save_master($db,$branch,$actor,$result);
            audit_log($actor,$action,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$before,'new_data'=>['operation'=>$op,'id'=>$id,'name'=>$name??null]]);
            $db->commit();json_success('Income type updated.',$result);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    if($op==='save_batch'){
        ai_schema($db);$date=ai_date($data['income_date']??null,'Income Date');$items=$data['items']??null;
        if(!is_array($items)||!count($items)||count($items)>80)ai_fail('Enter between 1 and 80 income entries.');
        $types=[];foreach(ai_master($db,$branch)['types'] as $t)$types[$t['id']]=$t;
        $seen=[];$parsed=[];
        foreach($items as $item){
            if(!is_array($item))ai_fail('Invalid income row.');
            $typeId=ai_id($item['income_type_id']??null,'income type');$type=$types[$typeId]??null;
            if(!$type)ai_fail('Income type is no longer available. Reload.',409);
            $amount=ai_amount($item['amount']??null);$pay=ai_method($db,$company,ai_id($item['payment_method_id']??null,'payment mode'));
            $code=strtoupper(trim((string)$pay['method_code']));
            if(!in_array($code,['CASH','UPI','BANK','CARD','CHEQUE','NEFT','RTGS','IMPS','WALLET','OTHER'],true))
                ai_fail('This payment method cannot record an actual income receipt.',422);
            $reference=ai_text((string)($item['reference_no']??''),'Payment reference',120);
            $notes=ai_text((string)($item['notes']??''),'Notes');$token=ai_token($item['request_token']??null);
            if(isset($seen[$token]))ai_fail('Duplicate receipt token in this save.');$seen[$token]=true;
            $bankRef=trim((string)($item['bank_ref']??''));$bank=0;$bankName='';$wallet=ai_id($item['wallet_id']??0,'wallet',true);$card=ai_id($item['card_machine_id']??0,'card machine',true);
            $chequeNo=ai_text((string)($item['cheque_no']??''),'Cheque number',100);$chequeDate=null;
            if($code==='CARD'){
                if(!$card)ai_fail('Select a card machine for '.$type['name'].'.');ai_master_reference($db,'swiping_machines',$branch,$card,'card machine');
            }elseif(in_array($code,['UPI','WALLET'],true)){
                if(!$wallet)ai_fail('Select a wallet for '.$type['name'].'.');ai_master_reference($db,'wallet_accounts',$branch,$wallet,'wallet');
            }elseif(in_array($code,['CHEQUE','NEFT','RTGS','IMPS','BANK'],true)){
                $bankChoice=ai_bank_choice($db,$branch,$bankRef);$bank=(int)($bankChoice['real_account_id']??0);$bankName=(string)$bankChoice['name'];
                if($code==='CHEQUE'){
                    if($chequeNo==='')ai_fail('Cheque number required for '.$type['name'].'.');
                    $chequeDate=ai_date($item['cheque_date']??null,'Cheque Date');
                }
            }
            if(in_array($code,['UPI','WALLET','BANK','CARD','NEFT','RTGS','IMPS'],true)&&$reference==='')ai_fail('Enter a transaction reference for '.$type['name'].'.');
            if((int)$pay['requires_reference']===1&&$reference===''&&$chequeNo==='')ai_fail('Payment reference required for '.$type['name'].'.');
            $employee=ai_id($item['employee_id']??0,'employee',true);
            if(in_array($type['code'],['salary_return','shortage_return'],true)){
                if(!$employee)ai_fail('Select a staff member for '.$type['name'].'.');
                $q=$db->prepare('SELECT id FROM employees WHERE branch_id=? AND id=? AND status=1');$q->execute([$branch,$employee]);
                if(!$q->fetchColumn())ai_fail('Select an active employee for '.$type['name'].'.');
            }else{$employee=0;}
            $parsed[]=compact('typeId','type','amount','pay','code','reference','notes','token','bank','bankRef','bankName','wallet','card','chequeNo','chequeDate','employee');
        }
        $db->beginTransaction();try{
            $lock=$db->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
            $lock->execute([$branch]);
            $day=ai_day($db,$branch,$date);$ids=[];
            foreach($parsed as $r){
                $q=$db->prepare('SELECT id,income_date,income_type_id,payment_method_id,amount,employee_id,notes,bank_selection,wallet_id,card_machine_id,cheque_no,cheque_date,payment_reference FROM other_income_receipts WHERE branch_id=? AND request_token=? LIMIT 1');
                $q->execute([$branch,$r['token']]);$existing=$q->fetch(PDO::FETCH_ASSOC);
                if($existing){
                    // A replay of the same save is safe. Reusing the token for a
                    // changed transaction must never silently return old data.
                    if((string)$existing['income_date']!==$date
                        ||(int)$existing['income_type_id']!==$r['typeId']
                        ||(int)$existing['payment_method_id']!==(int)$r['pay']['id']
                        ||(int)round(((float)$existing['amount'])*100)!==(int)round(((float)$r['amount'])*100)
                        ||(int)($existing['employee_id']??0)!==$r['employee']
                        ||(string)($existing['notes']??'')!==$r['notes']
                        ||(string)($existing['bank_selection']??'')!==$r['bankRef']
                        ||(int)($existing['wallet_id']??0)!==$r['wallet']
                        ||(int)($existing['card_machine_id']??0)!==$r['card']
                        ||(string)($existing['cheque_no']??'')!==$r['chequeNo']
                        ||(string)($existing['cheque_date']??'')!==(string)($r['chequeDate']??'')
                        ||(string)($existing['payment_reference']??'')!==$r['reference'])
                        ai_fail('This income row was changed after a save. Reload before recording it again.',409);
                    $ids[]=(int)$existing['id'];continue;
                }
                $bankName=$r['bankName'];
                $salaryEntry=null;
                if($r['type']['code']==='salary_return'){
                    $salaryEntry=ai_salary_return($db,$access,$branch,$actor,$r['employee'],$date,$r['amount'],$r['code'],$bankName,$r['reference']?:$r['chequeNo'],$r['chequeDate'],$r['notes']);
                }
                $q=$db->prepare('INSERT INTO other_income_receipts(branch_id,operational_day_id,income_date,income_type_id,income_type_name,receipt_kind,payment_method_id,amount,notes,employee_id,bank_account_id,bank_selection,bank_name,wallet_id,card_machine_id,cheque_no,cheque_date,payment_reference,linked_salary_ledger_id,status,created_by,request_token) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)');
                $q->execute([$branch,$day,$date,$r['typeId'],$r['type']['name'],$r['type']['code'],(int)$r['pay']['id'],$r['amount'],$r['notes']?:null,$r['employee']?:null,$r['bank']?:null,$r['bankRef']?:null,$r['bankName']?:null,$r['wallet']?:null,$r['card']?:null,$r['chequeNo']?:null,$r['chequeDate'],$r['reference']?:null,$salaryEntry,$actor,$r['token']]);
                $ids[]=(int)$db->lastInsertId();
            }
            audit_log($actor,ACTION_CREATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['receipt_ids'=>$ids,'income_date'=>$date,'count'=>count($ids)]]);
            $db->commit();json_success(count($ids).' income receipt(s) recorded.',['ids'=>$ids]);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    ai_fail('Unsupported income operation.',405);
}catch(Throwable $e){
    if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)json_error($e->getMessage(),$e->getCode());
    $ref=bin2hex(random_bytes(5));
    error_log('[AllIncome '.$ref.'] '.get_class($e).': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
    json_error('Unable to process income. Error reference: '.$ref.'. Check PHP error log.',500);
}
