<?php
/** Fuel Station ERP – Office expense transactions and staff salary disbursements.
 * Uses the existing expense-type master, expenses and payment_allocations tables.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function oer_fail(string $message, int $status=422): never { throw new RuntimeException($message,$status); }
function oer_scope(PDO $db, array $user): array {
    if ((int)($user['role_type']??0)===2) oer_fail('Business branch login required.',403);
    $branch=(int)($user['branch_id']??0);
    if ($branch<1) oer_fail('No branch is assigned.',403);
    $q=$db->prepare('SELECT b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1');
    $q->execute([$branch]);$company=(int)$q->fetchColumn();
    if ($company<1) oer_fail('Branch or company inactive.',403);
    return [$branch,$company];
}

/**
 * The base Fuel Station schema has only seven `expenses` columns.  This module
 * requires the additive 07 migration.  Fail clearly before attempting reports
 * or financial writes instead of returning a generic SQLSTATE 42S22 error.
 * Never change schema automatically during an API request.
 */
function oer_require_expense_schema(PDO $db): void {
    $needed = ['expense_type_id','expense_kind','employee_id','notes','created_by','request_token'];
    $stmt=$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='expenses'");
    $present=[];
    foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $column) $present[strtolower((string)$column)]=true;
    $missing=[];
    foreach($needed as $column) if(!isset($present[strtolower($column)]))$missing[]=$column;
    if($missing) oer_fail(
        'Office Expenses database update is incomplete. Run sql/07_office_expense_records.sql in phpMyAdmin. Missing expenses columns: '.implode(', ',$missing).'.',
        409
    );
    // Request-token uniqueness is required for retry-safe financial posting.
    $idx=$db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='expenses' AND INDEX_NAME='uq_expenses_branch_request' AND NON_UNIQUE=0");
    if((int)$idx->fetchColumn()<2) oer_fail(
        'Office Expenses database update is incomplete. Run sql/07_office_expense_records.sql to create the request-token unique index.',409
    );
}

function oer_date(mixed $raw,string $label='date'): string {
    if (!is_string($raw)) oer_fail('Invalid '.$label.'.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
    if (!$d || $d->format('Y-m-d')!==$raw || $raw<'2000-01-01' || $raw>date('Y-m-d')) oer_fail('Select a valid '.$label.' (not a future date).');
    return $raw;
}
function oer_amount(mixed $raw): string {
    $s=trim((string)$raw);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$s) || (float)$s<=0) oer_fail('Enter a positive amount with at most two decimal places.');
    return number_format((float)$s,2,'.','');
}
function oer_note(mixed $raw,int $max=255): string {
    if (!is_string($raw)) oer_fail('Invalid notes.');
    $s=trim($raw);if(mb_strlen($s)>$max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$s))oer_fail('Notes contain unsupported characters or exceed '.$max.' characters.');return $s;
}
function oer_token(mixed $raw): string {
    if (!is_string($raw) || !preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/D',$raw)) oer_fail('Invalid save token. Refresh the page and retry.');
    return strtolower($raw);
}
function oer_types(PDO $db,int $branch): array {
    $q=$db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='office_expense_types_v1' LIMIT 1");
    $q->execute([$branch]);$raw=$q->fetchColumn();
    if ($raw===false) return [];
    $data=json_decode((string)$raw,true);
    if (!is_array($data)||!is_array($data['types']??null)) oer_fail('Expense type master is invalid.',500);
    $types=[];foreach($data['types'] as $r){$id=(int)($r['id']??0);$name=(string)($r['name']??'');if($id>0&&$name!=='')$types[]=['id'=>$id,'name'=>$name];}return $types;
}
function oer_method(PDO $db,int $company,int $id): array {
    $q=$db->prepare('SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE id=? AND status=1 AND (company_id=? OR company_id IS NULL) LIMIT 1');
    $q->execute([$id,$company]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r) oer_fail('Select a valid active payment method.');return $r;
}
function oer_open_day(PDO $db,int $branch,string $date): int {
    $q=$db->prepare('SELECT id,status FROM operational_days WHERE branch_id=? AND business_date=? LIMIT 1 FOR UPDATE');
    $q->execute([$branch,$date]);$r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r) oer_fail('The operational day for '.$date.' is not open. Open it before posting.',409);
    if ((int)$r['status']!==1) oer_fail('This operational day is closed or pending close.',409);
    return (int)$r['id'];
}
function oer_alloc(PDO $db,int $id,int $method,string $amount,string $reference,string $date,string $code): void {
    $q=$db->prepare('INSERT INTO payment_allocations(expense_id,payment_method_id,amount,reference_no,reference_date,clearing_status) VALUES(?,?,?,?,?,?)');
    $q->execute([$id,$method,$amount,$reference!==''?$reference:null,$date,$code==='CHEQUE'?1:2]);
}
function oer_insert(PDO $db,int $branch,int $day,int $actor,string $date,string $kind,string $description,int $typeId,?int $employee,string $amount,string $notes,string $token,int $methodId,string $reference,string $code): int {
    $check=$db->prepare('SELECT id FROM expenses WHERE branch_id=? AND request_token=? LIMIT 1');
    $check->execute([$branch,$token]);$existing=(int)$check->fetchColumn();if ($existing>0) return $existing;
    $q=$db->prepare('INSERT INTO expenses(branch_id,operational_day_id,expense_date,description,amount,status,expense_type_id,expense_kind,employee_id,notes,created_by,request_token) VALUES(?,?,?,?,?,1,?,?,?,?,?,?)');
    $q->execute([$branch,$day,$date.' '.date('H:i:s'),$description,$amount,$typeId?:null,$kind,$employee,$notes?:null,$actor,$token]);
    $id=(int)$db->lastInsertId();oer_alloc($db,$id,$methodId,$amount,$reference,$date,$code);return $id;
}
function oer_report(PDO $db,int $branch,string $from,string $to,string $kind,int $method,int $type): array {
    $sql="SELECT e.id,DATE(e.expense_date) AS expense_date,e.description,e.expense_kind,e.expense_type_id,e.notes,e.amount,e.status,e.created_by,
                   pm.method_name,pm.id AS payment_method_id,pa.reference_no,u.name AS added_by
            FROM expenses e
            LEFT JOIN payment_allocations pa ON pa.id=(SELECT MIN(p2.id) FROM payment_allocations p2 WHERE p2.expense_id=e.id)
            LEFT JOIN payment_methods pm ON pm.id=pa.payment_method_id
            LEFT JOIN users u ON u.id=e.created_by
            WHERE e.branch_id=? AND e.expense_kind IN ('office','salary') AND DATE(e.expense_date) BETWEEN ? AND ?";
    $params=[$branch,$from,$to];
    if ($kind!=='' && in_array($kind,['office','salary'],true)){$sql.=' AND e.expense_kind=?';$params[]=$kind;}
    if ($method>0){$sql.=' AND pa.payment_method_id=?';$params[]=$method;}
    if ($type>0){$sql.=' AND e.expense_type_id=?';$params[]=$type;}
    $sql.=' ORDER BY e.expense_date DESC,e.id DESC LIMIT 2001';
    $q=$db->prepare($sql);$q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)>2000)oer_fail('Too many records. Choose a shorter date range.',409);
    $total=0;
    foreach($rows as &$r){$r['id']=(int)$r['id'];$r['status']=(int)$r['status'];$r['amount']=(float)$r['amount'];if($r['status']===1)$total+=(int)round($r['amount']*100);}unset($r);
    return ['rows'=>$rows,'total'=>round($total/100,2)];
}

try {
    $method=request_method();$input=$method==='POST'?request_data():[];
    $operation=$method==='POST'?(string)($input['operation']??''):(string)($_GET['view']??'setup');
    $action=$method==='GET'?ACTION_VIEW:match($operation){'save_batch','save_salary'=>ACTION_CREATE,'cancel'=>ACTION_DELETE,default=>0};
    if (!$action) oer_fail('Unsupported operation.',405);
    $access=require_permission('office-expense-records.php',$action);
    $db=db();[$branch,$company]=oer_scope($db,$access['user']);$actor=(int)$access['user']['id'];
    // The setup endpoint can still load the expense master before migration.
    // Reporting and all mutations require the new expense fields.
    if ($method!=='GET' || $operation!=='setup') oer_require_expense_schema($db);
    if ($method==='GET') {
        if($operation==='setup') {
            $q=$db->prepare('SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE status=1 AND (company_id IS NULL OR company_id=?) ORDER BY id');$q->execute([$company]);$methods=$q->fetchAll(PDO::FETCH_ASSOC);
            $q=$db->prepare('SELECT id,name,staff_type FROM employees WHERE branch_id=? AND status=1 ORDER BY name LIMIT 500');$q->execute([$branch]);$staff=$q->fetchAll(PDO::FETCH_ASSOC);
            json_success('Office expense options loaded.', ['types'=>oer_types($db,$branch),'methods'=>$methods,'employees'=>$staff,'allowed_actions'=>array_values(array_map('intval',$access['actions']))]);
        }
        if ($operation==='report') {
            $from=oer_date((string)($_GET['from']??date('Y-m-01')),'start date');$to=oer_date((string)($_GET['to']??date('Y-m-d')),'end date');
            if($from>$to)oer_fail('Start Date must be on or before End Date.');
            $kind=(string)($_GET['kind']??'');if(!in_array($kind,['','office','salary'],true))oer_fail('Invalid expense filter.');
            $methodId=filter_var($_GET['payment_method_id']??'0',FILTER_VALIDATE_INT);$typeId=filter_var($_GET['expense_type_id']??'0',FILTER_VALIDATE_INT);
            if($methodId===false||$typeId===false||$methodId<0||$typeId<0)oer_fail('Invalid report filter.');
            json_success('Office expenses loaded.',oer_report($db,$branch,$from,$to,$kind,(int)$methodId,(int)$typeId));
        }
        oer_fail('Unknown view.',404);
    }
    if ($method!=='POST') oer_fail('Method not allowed.',405);
    if ($operation==='save_batch') {
        $date=oer_date($input['expense_date']??null,'expense date');$raw=$input['items']??null;
        if (!is_array($raw)||!count($raw)||count($raw)>80) oer_fail('Enter 1 to 80 expenses.');
        $map=[];foreach(oer_types($db,$branch) as $t)$map[(int)$t['id']]=$t['name'];
        $parsed=[];$tokens=[];
        foreach($raw as $r){if(!is_array($r))oer_fail('Invalid expense row.');
            $type=(int)($r['expense_type_id']??0);if(!isset($map[$type]))oer_fail('Expense type is inactive or missing.');
            $amount=oer_amount($r['amount']??'');$methodId=(int)($r['payment_method_id']??0);$pay=oer_method($db,$company,$methodId);
            $ref=oer_note((string)($r['reference_no']??''),100);if((int)$pay['requires_reference']===1 && !$ref)oer_fail('Reference number required for '.$pay['method_name'].'.');
            $token=oer_token($r['request_token']??null);if(isset($tokens[$token]))oer_fail('Duplicate expense submission token.');$tokens[$token]=true;
            $parsed[]=[$map[$type],$type,$amount,$methodId,$ref,oer_note((string)($r['notes']??'')),$token,(string)$pay['method_code']];
        }
        $db->beginTransaction();try{
            $day=oer_open_day($db,$branch,$date);$ids=[];
            foreach($parsed as [$name,$type,$amount,$methodId,$ref,$note,$token,$code]){
                $ids[]=oer_insert($db,$branch,$day,$actor,$date,'office',$name,$type,null,$amount,$note,$token,$methodId,$ref,$code);
            }
            audit_log($actor,ACTION_CREATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['expense_ids'=>$ids,'count'=>count($ids),'date'=>$date]]);
            $db->commit();json_success(count($ids).' office expense(s) recorded.',['ids'=>$ids]);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    if ($operation==='save_salary') {
        $date=oer_date($input['expense_date']??null,'salary payment date');$emp=(int)($input['employee_id']??0);$methodId=(int)($input['payment_method_id']??0);
        $amount=oer_amount($input['amount']??'');$note=oer_note((string)($input['notes']??''));$reference=oer_note((string)($input['reference_no']??''),100);$token=oer_token($input['request_token']??null);
        $pay=oer_method($db,$company,$methodId);if((int)$pay['requires_reference'] && !$reference)oer_fail('Payment reference required.');
        $q=$db->prepare('SELECT id,name FROM employees WHERE branch_id=? AND id=? AND status=1');$q->execute([$branch,$emp]);$staff=$q->fetch(PDO::FETCH_ASSOC);
        if(!$staff)oer_fail('Select an active employee in your branch.');
        $db->beginTransaction();try{
            $day=oer_open_day($db,$branch,$date);
            $id=oer_insert($db,$branch,$day,$actor,$date,'salary','Staff Salary - '.$staff['name'],0,$emp,$amount,$note,$token,$methodId,$reference,(string)$pay['method_code']);
            audit_log($actor,ACTION_CREATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'new_data'=>['kind'=>'salary','employee_id'=>$emp,'amount'=>$amount]]);
            $db->commit();json_success('Staff salary payment recorded.',['id'=>$id]);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    if ($operation==='cancel') {
        $id=(int)($input['id']??0);if($id<1)oer_fail('Invalid expense ID.');
        $db->beginTransaction();try{
            $q=$db->prepare("SELECT e.* FROM expenses e WHERE e.id=? AND e.branch_id=? AND e.expense_kind IN ('office','salary') FOR UPDATE");$q->execute([$id,$branch]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r)oer_fail('Expense record not found.',404);if((int)$r['status']!==1)oer_fail('Expense was already cancelled.',409);
            $date=substr((string)$r['expense_date'],0,10);oer_open_day($db,$branch,$date);
            $db->prepare('UPDATE expenses SET status=2 WHERE id=? AND branch_id=? AND status=1')->execute([$id,$branch]);
            $db->prepare('UPDATE payment_allocations SET clearing_status=4 WHERE expense_id=?')->execute([$id]);
            audit_log($actor,ACTION_DELETE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>['description'=>$r['description'],'amount'=>$r['amount'],'status'=>$r['status']],'new_data'=>['status'=>2]]);
            $db->commit();json_success('Expense cancelled; the history is retained.');
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    oer_fail('Unknown operation.',422);
} catch(Throwable $e) {
    if(isset($db) && $db instanceof PDO && $db->inTransaction())$db->rollBack();

    // Expected validation and permission messages are already safe for the UI.
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500) {
        json_error($e->getMessage(),$e->getCode());
    }

    // Always keep a complete server-side log record for troubleshooting.
    $ref=bin2hex(random_bytes(5));
    error_log('[OfficeExpense '.$ref.'] '.get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());

    // Only an authenticated user who passed this module's permission check may
    // see the real exception. An unauthenticated or rejected request must never
    // receive internal SQL / PHP error details.
    $canSeeDetails=isset($access['user']['id']) && (int)$access['user']['id']>0;
    if ($canSeeDetails) {
        $detail=trim($e->getMessage());
        if($detail==='')$detail=get_class($e).' without an error message.';
        // Full exact message: a PDO error normally carries SQLSTATE and driver number.
        // JS renders toast text with textContent (not HTML).
        json_error('Office Expenses error: '.$detail.' ('.basename($e->getFile()).':'.$e->getLine().') [Ref: '.$ref.']',500);
    }
    json_error('Office expense could not be processed. Error reference: '.$ref.'.',500);
}
