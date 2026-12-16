<?php
/** Credits Sales > My Credit Customers (branch-scoped, JWT + numeric RBAC).
 * Requires sql/2026_11_16_credit_customers_page.sql to be imported once.
 * Credits are derived from posted indent_issues and collections; invoices do not add debt again.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function cc_error(string $message, int $status = 422): never { throw new RuntimeException($message, $status); }
function cc_id(mixed $v, string $field = 'record'): int {
    $id = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) cc_error('Invalid ' . $field . '.');
    return (int)$id;
}
function cc_name(mixed $v, string $field = 'customer name', int $limit = 150): string {
    if (!is_string($v)) cc_error('Invalid ' . $field . '.');
    $value = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    if ($value === '' || mb_strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/u', $value)) {
        cc_error('Enter a valid ' . $field . ' (up to ' . $limit . ' characters).');
    }
    return $value;
}
function cc_mobile(mixed $v): ?string {
    if ($v === null || $v === '') return null;
    if (!is_string($v)) cc_error('Invalid mobile number.');
    $value = trim($v);
    if (!preg_match('/^[+0-9 ()-]{7,20}$/D', $value)) cc_error('Enter a valid contact mobile number.');
    return $value;
}
function cc_decimal(mixed $v, string $field, bool $zero = false): string {
    $s = trim((string)$v);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $s)) cc_error('Enter a valid ' . $field . '.');
    if (!$zero && (float)$s <= 0) cc_error($field . ' must be greater than zero.');
    return number_format((float)$s, 2, '.', '');
}
function cc_type(mixed $value): string {
    $v = cc_name($value, 'customer type', 40);
    $allowed = ['Regular','Individual','Business','Corporate','Fleet','Institution','Government','Other'];
    foreach ($allowed as $item) if (strcasecmp($v, $item) === 0) return $item;
    cc_error('Select a valid customer type.');
}
function cc_cycle(mixed $value): string {
    $v = cc_name($value, 'billing cycle', 30);
    $allowed = ['Daily','Weekly','Fortnightly','Monthly','Quarterly'];
    foreach ($allowed as $item) if (strcasecmp($v, $item) === 0) return $item;
    cc_error('Select a valid billing cycle.');
}
function cc_branch(PDO $db, array $user): array {
    if ((int)($user['role_type'] ?? 0) === 2) cc_error('This screen requires a branch login.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) cc_error('No active branch is assigned to your login.', 403);
    $q = $db->prepare('SELECT b.id,b.company_id FROM branches b INNER JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1');
    $q->execute([$branch]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) cc_error('Branch or company is inactive.', 403);
    return [(int)$r['id'], (int)$r['company_id']];
}
function cc_account(PDO $db, int $branch, int $id, bool $lock = false): array {
    $q = $db->prepare('SELECT * FROM indent_groups WHERE id=? AND branch_id=? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([$id, $branch]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) cc_error('Credit customer was not found in your branch.', 404);
    return $r;
}
function cc_verify_columns(PDO $db): void {
    $q = $db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='indent_groups' AND column_name IN ('contact_mobile','customer_type','billing_cycle')");
    if ((int)$q->fetchColumn() !== 3) cc_error('Credit Customers setup is incomplete. Import sql/2026_11_16_credit_customers_page.sql first.', 409);
}
function cc_options(PDO $db, int $branch, int $company): array {
    $employees = $db->prepare('SELECT id,name,employee_code FROM employees WHERE branch_id=? AND status=1 ORDER BY name,id');
    $employees->execute([$branch]);
    $methods = $db->prepare("SELECT id,method_name,method_code,requires_reference FROM payment_methods WHERE status=1 AND (company_id=? OR company_id IS NULL) AND method_code IN ('CASH','UPI','BANK','CARD','NEFT','RTGS','IMPS') ORDER BY method_name,id");
    $methods->execute([$company]);
    $types = $db->prepare('SELECT DISTINCT customer_type FROM indent_groups WHERE branch_id=? AND customer_type IS NOT NULL AND customer_type<>\'\' ORDER BY customer_type');
    $types->execute([$branch]);
    $cycles = $db->prepare('SELECT DISTINCT billing_cycle FROM indent_groups WHERE branch_id=? AND billing_cycle IS NOT NULL AND billing_cycle<>\'\' ORDER BY billing_cycle');
    $cycles->execute([$branch]);
    return ['employees'=>$employees->fetchAll(PDO::FETCH_ASSOC), 'methods'=>$methods->fetchAll(PDO::FETCH_ASSOC),
        'customer_types'=>$types->fetchAll(PDO::FETCH_COLUMN), 'billing_cycles'=>$cycles->fetchAll(PDO::FETCH_COLUMN)];
}
function cc_listing(PDO $db, int $branch, array $get): array {
    $fullTable = (string)($get['view'] ?? '') === 'table';
    $per = (int)($get['per_page'] ?? 10);
    if (!in_array($per, [10,25,50,100], true)) $per = 10;
    $page = max(1, min(100000, (int)($get['page'] ?? 1)));
    $type = trim((string)($get['customer_type'] ?? ''));
    $cycle = trim((string)($get['billing_cycle'] ?? ''));
    $inactive = (string)($get['show_inactive'] ?? '0') === '1';
    $search = trim((string)($get['q'] ?? ''));
    if (mb_strlen($search) > 80) cc_error('Search must be at most 80 characters.');
    if (mb_strlen($type) > 40 || mb_strlen($cycle) > 30) cc_error('Invalid filter.');
    // Account balances must use the same brought-forward baseline as Customer Ledger.
    // A baseline dated D represents the closing balance at END of D.
    $openingTable = (int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='credit_account_opening_balances'")->fetchColumn() === 1;
    $tempColumn = (int)$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collections' AND column_name='temporary_credit_id'")->fetchColumn() === 1;
    $obDebit = $openingTable ? ' LEFT JOIN credit_account_opening_balances obd ON obd.indent_group_id=ic.indent_group_id ' : '';
    $obPay = $openingTable ? ' LEFT JOIN credit_account_opening_balances obp ON obp.indent_group_id=c.indent_group_id ' : '';
    $openingFilterDebit = $openingTable ? ' AND (obd.opening_date IS NULL OR od.business_date > obd.opening_date)' : '';
    $openingFilterPay = $openingTable ? ' AND (obp.opening_date IS NULL OR c.received_at >= DATE_ADD(obp.opening_date,INTERVAL 1 DAY))' : '';
    $tempFilter = $tempColumn ? ' AND c.temporary_credit_id IS NULL ' : '';
    // Cash Given (cash paid out to the customer) is owed back like a slip.
    $cashReady = credit_cash_given_ready($db);
    $cashGivenDebit = $cashReady ? " UNION ALL SELECT cg.indent_group_id, SUM(cg.amount) AS debits FROM credit_cash_given cg
        INNER JOIN operational_days od ON od.id=cg.operational_day_id
        " . ($openingTable ? ' LEFT JOIN credit_account_opening_balances obd ON obd.indent_group_id=cg.indent_group_id ' : '') . "
        WHERE cg.status=1 AND cg.branch_id=? {$openingFilterDebit} GROUP BY cg.indent_group_id" : '';
    $obOuter = $openingTable ? ' LEFT JOIN credit_account_opening_balances ob ON ob.indent_group_id=ig.id ' : '';
    $from = " FROM indent_groups ig
      LEFT JOIN (
        SELECT deb0.indent_group_id, SUM(deb0.debits) AS debits FROM (
        SELECT ic.indent_group_id, SUM(ROUND(ii.quantity * ii.rate,2)) AS debits
        FROM indent_issues ii
        INNER JOIN indent_customers ic ON ic.id=ii.indent_customer_id
        INNER JOIN operational_days od ON od.id=ii.operational_day_id
        {$obDebit}
        WHERE ii.status=1 AND od.branch_id=? {$openingFilterDebit} GROUP BY ic.indent_group_id
        {$cashGivenDebit}
      ) deb0 GROUP BY deb0.indent_group_id
      ) deb ON deb.indent_group_id=ig.id
      LEFT JOIN (
        SELECT c.indent_group_id, SUM(c.amount) AS credits FROM collections c {$obPay}
        WHERE c.branch_id=? AND c.status=1 AND c.indent_group_id IS NOT NULL {$tempFilter} {$openingFilterPay}
        GROUP BY c.indent_group_id
      ) pay ON pay.indent_group_id=ig.id
      {$obOuter}
      WHERE ig.branch_id=?";
    $params = $cashReady ? [$branch,$branch,$branch,$branch] : [$branch,$branch,$branch];
    // KPI figures must represent all accounts in this branch, independently of filters.
    $openingExpr = $openingTable ? '(COALESCE(ob.opening_amount,0) * CASE WHEN ob.balance_side=2 THEN -1 ELSE 1 END)' : '0';
    $balance = "({$openingExpr}+COALESCE(deb.debits,0)-COALESCE(pay.credits,0))";
    $globalQ = $db->prepare("SELECT COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN ig.status=1 THEN 1 ELSE 0 END),0) AS active,
        COALESCE(SUM(CASE WHEN ig.status=0 THEN 1 ELSE 0 END),0) AS inactive,
        COALESCE(SUM(GREATEST($balance,0)),0) AS outstanding,
        COALESCE(SUM(GREATEST(-$balance,0)),0) AS advances" . $from);
    $globalQ->execute($params);
    $global = $globalQ->fetch(PDO::FETCH_ASSOC) ?: [];
    if (!$inactive) $from .= ' AND ig.status=1';
    if ($type !== '') { $from .= ' AND ig.customer_type=?'; $params[]=$type; }
    if ($cycle !== '') { $from .= ' AND ig.billing_cycle=?'; $params[]=$cycle; }
    if ($search !== '') {
        $from .= " AND (ig.name LIKE ? OR ig.contact_mobile LIKE ?)";
        $like = '%' . str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $search) . '%';
        $params[]=$like; $params[]=$like;
    }
    // The unfiltered table view already has the branch-wide counts above.
    if ($fullTable && $inactive && $type === '' && $cycle === '' && $search === '') {
        $summary = $global;
    } else {
        $summaryQ = $db->prepare("SELECT COUNT(*) AS total,COALESCE(SUM(GREATEST($balance,0)),0) AS outstanding,COALESCE(SUM(GREATEST(-$balance,0)),0) AS advances".$from);
        $summaryQ->execute($params);
        $summary = $summaryQ->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    $total=(int)($summary['total']??0);$pages=max(1,(int)ceil($total/$per));$page=min($page,$pages);
    $offset=($page-1)*$per;
    $sql = "SELECT ig.id,ig.name,ig.contact_mobile,ig.customer_type,ig.billing_cycle,ig.credit_limit,ig.credit_days,ig.status,
             COALESCE(deb.debits,0) AS debit_amount,COALESCE(pay.credits,0) AS received_amount,$balance AS outstanding".$from.
            ' ORDER BY ig.name ASC, ig.id ASC' . ($fullTable ? '' : ' LIMIT ' . $per . ' OFFSET ' . $offset);
    $q=$db->prepare($sql);$q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {$r['id']=(int)$r['id'];$r['status']=(int)$r['status'];}unset($r);
    return ['rows'=>$rows,'summary'=>[
        'total'=>(int)($global['total']??0),
        'active'=>(int)($global['active']??0),
        'inactive'=>(int)($global['inactive']??0),
        'outstanding'=>(string)($global['outstanding']??'0'),
        'advances'=>(string)($global['advances']??'0'),
        'filtered_total'=>$total
    ], 'page'=>$fullTable?1:$page, 'pages'=>$fullTable?1:$pages,
       'per_page'=>$fullTable?count($rows):$per];
}
function cc_validate_rows(mixed $raw, int $max): array {
    if (!is_array($raw) || !$raw || count($raw)>$max) cc_error('Enter 1 to '.$max.' customer names.');
    $out=[];$seen=[];
    foreach ($raw as $r) {
        if (!is_array($r)) cc_error('Invalid import row.');
        $name = trim((string)($r['name']??''));
        if ($name==='') continue;
        $name=cc_name($name);
        $key=mb_strtolower($name,'UTF-8');
        if (isset($seen[$key])) cc_error('Duplicate customer name in this batch: ' . $name);
        $seen[$key]=true;
        $out[]=['name'=>$name, 'contact_mobile'=>cc_mobile($r['contact_mobile']??''),
          'customer_type'=>cc_type((string)($r['customer_type']??'Regular')?:'Regular'),
          'billing_cycle'=>cc_cycle((string)($r['billing_cycle']??'Monthly')?:'Monthly'),
          'credit_limit'=>cc_decimal($r['credit_limit']??'0','credit limit',true)];
    }
    if (!$out) cc_error('Enter at least one customer name.');
    return $out;
}
function cc_parse_csv(string $path): array {
    $f=fopen($path,'rb');if (!$f) cc_error('Could not read the imported file.');
    $rows=[];$rowNumber=0;
    while (($cells=fgetcsv($f, 8192, ',', '"', '\\'))!==false) {
        $rowNumber++;
        if ($rowNumber===1) {
            $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)($cells[0]??''));
            if (strcasecmp(trim((string)$cells[0]),'Customer Name') !== 0) {fclose($f);cc_error('Excel/CSV first column must be Customer Name.');}
            continue;
        }
        if ($rowNumber>501) {fclose($f);cc_error('Import supports up to 500 rows per file.');}
        $rows[]=['name'=>trim((string)($cells[0]??'')), 'contact_mobile'=>trim((string)($cells[1]??'')),
           'customer_type'=>trim((string)($cells[2]??''))?:'Regular',
           'billing_cycle'=>trim((string)($cells[3]??''))?:'Monthly',
           'credit_limit'=>trim((string)($cells[4]??''))?:'0'];
    }
    fclose($f);return $rows;
}
function cc_parse_xlsx(string $path): array {
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) cc_error('PHP Zip and XML extensions are required for .xlsx import. Use CSV instead.');
    $zip=new ZipArchive();if ($zip->open($path)!==true) cc_error('Invalid Excel workbook.');
    try {
        $max=0;for ($i=0;$i<$zip->numFiles;$i++){$s=$zip->statIndex($i);$max+=(int)($s['size']??0);if ($max>16*1024*1024) cc_error('Excel workbook is too large when extracted.');}
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        if (!is_string($sheet)) cc_error('The first worksheet could not be read. Save as standard .xlsx or use CSV.');
        $strings=[];$shared=$zip->getFromName('xl/sharedStrings.xml');
        if (is_string($shared)) {
            $dom=new DOMDocument();if (!@$dom->loadXML($shared,LIBXML_NONET)) cc_error('Invalid shared strings in Excel workbook.');
            $xp=new DOMXPath($dom);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            foreach ($xp->query('//x:si') as $si) {$v='';foreach ($xp->query('.//x:t',$si) as $t)$v.=$t->textContent;$strings[]=$v;}
        }
        $dom=new DOMDocument();if (!@$dom->loadXML($sheet,LIBXML_NONET)) cc_error('Invalid worksheet.');
        $xp=new DOMXPath($dom);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows=[];
        foreach ($xp->query('//x:sheetData/x:row') as $row) {
            $n=(int)$row->getAttribute('r'); if ($n>501) cc_error('Import supports up to 500 rows per file.');
            $cells=array_fill(0,5,'');
            foreach ($xp->query('./x:c',$row) as $c) {
                if (!preg_match('/^([A-E])[0-9]+$/i',$c->getAttribute('r'),$m))continue;
                $index=ord(strtoupper($m[1]))-65;
                $t=$c->getAttribute('t');
                if ($t==='inlineStr') { $v='';foreach ($xp->query('.//x:is/x:t',$c) as $it)$v.=$it->textContent; }
                else { $value=$xp->query('./x:v',$c)->item(0);$v=$value?$value->textContent:'';if ($t==='s') $v=$strings[(int)$v]??''; }
                $cells[$index]=$v;
            }
            if ($n===1) {if(strcasecmp(trim((string)$cells[0]),'Customer Name')!==0)cc_error('Excel first column must be Customer Name.');continue;}
            $rows[]=['name'=>trim((string)$cells[0]),'contact_mobile'=>trim((string)$cells[1]),
               'customer_type'=>trim((string)$cells[2])?:'Regular','billing_cycle'=>trim((string)$cells[3])?:'Monthly',
               'credit_limit'=>trim((string)$cells[4])?:'0'];
        }
        return $rows;
    } finally {$zip->close();}
}
function cc_template(): never {
    $header=['Customer Name','Mobile','Customer Type','Billing Cycle','Credit Limit'];
    $samples=[]; // no dummy customer records in the downloadable template
    if (class_exists('ZipArchive')) {
        $tmp=tempnam(sys_get_temp_dir(),'ccx'); if (!$tmp) cc_error('Could not create Excel template.',500);
        $zip=new ZipArchive();if ($zip->open($tmp,ZipArchive::CREATE | ZipArchive::OVERWRITE)!==true) {unlink($tmp);cc_error('Could not create Excel template.',500);}
        $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Credit Customers" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $cells='';foreach ($header as $i=>$h) {$col=chr(65+$i);$cells.='<c r="'.$col.'1" t="inlineStr"><is><t>'.htmlspecialchars($h,ENT_XML1).'</t></is></c>';}
        $zip->addFromString('xl/worksheets/sheet1.xml','<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">'.$cells.'</row></sheetData></worksheet>');
        $zip->close();
        while (ob_get_level()>0) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="credit-customers-template.xlsx"');
        header('Content-Length: '.filesize($tmp));readfile($tmp);unlink($tmp);exit;
    }
    while (ob_get_level()>0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-customers-template.csv"');
    $stream=fopen('php://output','wb');fwrite($stream,"\xEF\xBB\xBF");fputcsv($stream,$header);fclose($stream);exit;
}
function cc_failure(Throwable $e): never {
    if ($e instanceof PDOException && (string)$e->getCode()==='23000') json_error('Record already exists or is linked to another transaction.',409);
    if ($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500) json_error($e->getMessage(),(int)$e->getCode());
    error_log('Credit Customers: ' . $e->getMessage());
    json_error('Unable to process Credit Customers. Check the PHP error log.',500);
}

$method=request_method();
if (!in_array($method,['GET','POST'],true)) json_error('Method not allowed.',405);
$raw=$method==='POST'?request_data():[];
$operation=(string)($raw['operation']??'');
$action=$method==='GET'?ACTION_VIEW:match($operation) {
    'bulk_add','import_preview'=>ACTION_CREATE,
    'update','correct_denominations'=>ACTION_UPDATE,
    'collect'=>ACTION_RECEIVE_PAYMENT,
    default=>0,
};
if ($method==='POST' && $action===0) json_error('Unknown operation.',422);
if ($method==='GET' && (string)($_GET['view']??'')==='template') $action=ACTION_EXPORT_EXCEL;
$access=require_permission('credit-customers.php',$action);
$db=db();
try {
    [$branch,$company]=cc_branch($db,$access['user']);cc_verify_columns($db);
    if ($method==='GET') {
        if ((string)($_GET['view']??'')==='template') cc_template();
        if ((string)($_GET['view']??'')==='deleted_slips') {
            $q=$db->prepare('SELECT ii.issue_no,ii.issued_at,ii.quantity,ii.rate,ic.name AS beneficiary,ig.name AS account_name
                FROM indent_issues ii JOIN indent_customers ic ON ic.id=ii.indent_customer_id
                JOIN indent_groups ig ON ig.id=ic.indent_group_id
                JOIN operational_days od ON od.id=ii.operational_day_id
                WHERE ig.branch_id=? AND od.branch_id=? AND ii.status=2 ORDER BY ii.id DESC LIMIT 100');
            $q->execute([$branch,$branch]);json_success('Cancelled slips loaded.',['slips'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
        }
        $list=cc_listing($db,$branch,$_GET);
        $options=cc_options($db,$branch,$company);
        json_success('Credit customers loaded.',array_merge($list,$options,['allowed_actions'=>array_map('intval',$access['actions'])]));
    }
    if ($operation==='import_preview') {
        $file=$_FILES['file']??null;
        if (!is_array($file)||(int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) cc_error('Choose an Excel (.xlsx) or CSV file to import.');
        $path=(string)($file['tmp_name']??'');
        if (!is_uploaded_file($path)||(int)($file['size']??0)>2*1024*1024)cc_error('The import must be an uploaded file of 2 MB or less.');
        $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));
        if (!in_array($extension,['xlsx','csv'],true)) cc_error('Only .xlsx and .csv files are supported.');
        $data=$extension==='xlsx'?cc_parse_xlsx($path):cc_parse_csv($path);
        $rows=cc_validate_rows($data,500);
        json_success('Import preview ready. Review before saving.',['rows'=>$rows,'count'=>count($rows)]);
    }
    $actor=(int)$access['user']['id'];$db->beginTransaction();
    // Serialize customer-account name changes within the branch (no new unique index required).
    $branchLock=$db->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');$branchLock->execute([$branch]);
    if ($operation==='bulk_add') {
        $rows=cc_validate_rows($raw['rows']??null,500);
        $names=$db->prepare('SELECT name FROM indent_groups WHERE branch_id=?');$names->execute([$branch]);
        $existing=[];foreach($names->fetchAll(PDO::FETCH_COLUMN) as $name)$existing[mb_strtolower(trim((string)$name),'UTF-8')]=true;
        $insert=$db->prepare('INSERT INTO indent_groups (branch_id,name,contact_mobile,customer_type,billing_cycle,credit_limit,credit_days,status) VALUES (?,?,?,?,?,?,0,1)');
        $beneficiary=$db->prepare('INSERT INTO indent_customers(indent_group_id,name,vehicle_no,mobile,status) VALUES (?,?,NULL,?,1)');
        $created=0;$skipped=[];
        foreach($rows as $r){$key=mb_strtolower($r['name'],'UTF-8');if(isset($existing[$key])){$skipped[]=$r['name'];continue;}
            $insert->execute([$branch,$r['name'],$r['contact_mobile'],$r['customer_type'],$r['billing_cycle'],$r['credit_limit']]);
            // One default beneficiary lets the existing Credit Slips workflow select this new account.
            $beneficiary->execute([(int)$db->lastInsertId(),$r['name'],$r['contact_mobile']]);
            $existing[$key]=true;$created++;}
        audit_log($actor,ACTION_CREATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$access['menu']['id'],
          'new_data'=>['operation'=>'bulk_add','created_count'=>$created,'skipped_count'=>count($skipped)]]);
        $db->commit();json_success($created.' credit customer(s) saved.',['created'=>$created,'skipped'=>$skipped]);
    }
    if ($operation==='update') {
        $id=cc_id($raw['id']??null,'customer ID');$old=cc_account($db,$branch,$id,true);
        $name=cc_name($raw['name']??'');$mobile=cc_mobile($raw['contact_mobile']??'');
        $type=cc_type($raw['customer_type']??'Regular');$cycle=cc_cycle($raw['billing_cycle']??'Monthly');
        $limit=cc_decimal($raw['credit_limit']??'0','credit limit',true);
        $days=filter_var($raw['credit_days']??0,FILTER_VALIDATE_INT);
        if ($days===false || $days<0 || $days>365)cc_error('Credit days must be from 0 to 365.');
        $status=(int)($raw['status']??-1);if(!in_array($status,[0,1],true))cc_error('Choose a valid status.');
        $duplicate=$db->prepare('SELECT id FROM indent_groups WHERE branch_id=? AND LOWER(name)=LOWER(?) AND id<>?');$duplicate->execute([$branch,$name,$id]);
        if($duplicate->fetchColumn())cc_error('Another credit customer already uses that name.',409);
        $q=$db->prepare('UPDATE indent_groups SET name=?,contact_mobile=?,customer_type=?,billing_cycle=?,credit_limit=?,credit_days=?,status=? WHERE id=? AND branch_id=?');
        $q->execute([$name,$mobile,$type,$cycle,$limit,$days,$status,$id,$branch]);
        // Keep the single default beneficiary in sync, but never rename custom beneficiaries.
        $q=$db->prepare('SELECT id,name FROM indent_customers WHERE indent_group_id=? ORDER BY id LIMIT 2');
        $q->execute([$id]);$people=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($people)===1 && (string)$people[0]['name']===(string)$old['name']){
            $db->prepare('UPDATE indent_customers SET name=?,mobile=?,status=? WHERE id=? AND indent_group_id=?')
               ->execute([$name,$mobile,$status,(int)$people[0]['id'],$id]);
        }
        audit_log($actor,ACTION_UPDATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$access['menu']['id'],'record_id'=>$id,
           'old_data'=>['name'=>$old['name'],'status'=>$old['status'],'credit_limit'=>$old['credit_limit']],
           'new_data'=>['name'=>$name,'status'=>$status,'credit_limit'=>$limit]]);
        $db->commit();json_success('Credit customer updated.',['id'=>$id]);
    }
    if ($operation==='correct_denominations') {
        require_permission('credit-customers.php',ACTION_RECEIVE_PAYMENT);
        $id=cc_id($raw['receipt_id']??null,'receipt');$group=cc_id($raw['group_id']??null,'credit customer');
        $q=$db->prepare('SELECT c.*,od.status AS day_status FROM collections c JOIN operational_days od ON od.id=c.operational_day_id AND od.branch_id=c.branch_id WHERE c.id=? AND c.branch_id=? AND c.indent_group_id=? AND c.status=1 FOR UPDATE');$q->execute([$id,$branch,$group]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row||(int)$row['day_status']!==1)cc_error('Receipt is unavailable or its business day is locked.',409);
        $q=$db->prepare('SELECT id FROM day_closings WHERE operational_day_id=? AND status=1 FOR UPDATE');$q->execute([$row['operational_day_id']]);if($q->fetchColumn())cc_error('Reopen the locked business day before correction.',409);
        if($row['employee_shift_id']!==null){$q=$db->prepare('SELECT status FROM employee_shifts WHERE id=? FOR UPDATE');$q->execute([$row['employee_shift_id']]);if((int)$q->fetchColumn()!==1)cc_error('A finalized duty cannot be corrected here.',409);}
        $q=$db->prepare('SELECT pm.method_code,pa.amount,pa.clearing_status FROM payment_allocations pa JOIN payment_methods pm ON pm.id=pa.payment_method_id WHERE pa.collection_id=? FOR UPDATE');$q->execute([$id]);$alloc=$q->fetchAll(PDO::FETCH_ASSOC);
        $amount=cc_decimal($row['amount'],'saved amount');
        if(count($alloc)!==1||$alloc[0]['method_code']!=='CASH'||!in_array((int)$alloc[0]['clearing_status'],[1,2],true)||cc_decimal($alloc[0]['amount'],'payment amount')!==$amount)cc_error('Only a single cash payment can have denominations.',409);
        $old=json_decode((string)$row['denominations_json'],true);
        if($old!=($raw['previous_denominations']??null)||$amount!==cc_decimal($raw['previous_amount']??null,'previous amount'))cc_error('Receipt changed. Reload the report.',409);
        $counts=erp_calc_cash_denominations($raw['denominations']??null,$amount);
        $db->prepare('UPDATE collections SET denominations_json=? WHERE id=? AND branch_id=?')->execute([$counts===null?null:json_encode($counts,JSON_THROW_ON_ERROR),$id,$branch]);
        audit_log($actor,ACTION_UPDATE,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$access['menu']['id'],'record_id'=>$id,'old_data'=>['denominations'=>$old],'new_data'=>['operation'=>'correct_denominations','denominations'=>$counts]]);
        $db->commit();json_success('Denominations updated. Payment amount unchanged.');
    }
    if ($operation==='collect') {
        $group=cc_id($raw['group_id']??null,'credit customer');$account=cc_account($db,$branch,$group,true);
        if ((int)$account['status']!==1)cc_error('Activate this credit customer before collecting payment.',409);
        $date=(string)($raw['date']??'');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) || !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))cc_error('Choose a valid payment date.');
        if ($date > date('Y-m-d'))cc_error('Future-dated collections cannot be posted.');
        $dayQ=$db->prepare('SELECT id FROM operational_days WHERE branch_id=? AND business_date=? AND status=1 FOR UPDATE');$dayQ->execute([$branch,$date]);
        $day=(int)$dayQ->fetchColumn();if(!$day)cc_error('The selected operational day is not open. Open that day before posting a collection.',409);
        $employee=cc_id($raw['employee_id']??null,'receiving employee');
        $worker=$db->prepare('SELECT id FROM employees WHERE id=? AND branch_id=? AND status=1');$worker->execute([$employee,$branch]);
        if (!$worker->fetchColumn())cc_error('Choose an active receiving employee.',409);
        $methodId=cc_id($raw['method_id']??null,'payment mode');
        $methodQ=$db->prepare("SELECT method_code,requires_reference FROM payment_methods WHERE id=? AND status=1 AND (company_id=? OR company_id IS NULL) AND method_code IN ('CASH','UPI','BANK','CARD','NEFT','RTGS','IMPS')");$methodQ->execute([$methodId,$company]);
        $mode=$methodQ->fetch(PDO::FETCH_ASSOC);if(!$mode)cc_error('Select an available cleared payment mode.',409);
        $amount=cc_decimal($raw['amount']??null,'Payment amount');
        $counts=erp_calc_cash_denominations($raw['denominations']??null,$amount);if($counts!==null&&$mode['method_code']!=='CASH')cc_error('Denominations apply to cash payments only.');
        $paymentReference=trim((string)($raw['payment_reference']??''));
        if (strlen($paymentReference)>100 || preg_match('/[\x00-\x1f\x7f]/',$paymentReference))cc_error('Invalid payment reference.');
        if ((int)$mode['requires_reference']===1 && $paymentReference==='')cc_error('This payment mode requires a reference number.');
        $reference=trim((string)($raw['receipt_no']??''));
        if(!preg_match('/^CR-\d{8}-[A-F0-9]{16}$/D',$reference))cc_error('Invalid receipt reference. Refresh and try again.');
        $taken=$db->prepare('SELECT id FROM collections WHERE branch_id=? AND receipt_no=?');$taken->execute([$branch,$reference]);
        if($taken->fetchColumn())cc_error('This receipt was already posted. Refresh to verify it.',409);
        $time=(string)($raw['time']??'');
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$time))cc_error('Select the actual payment time.');
        $receivedAt=$date.' '.$time.':00';
        if($receivedAt>date('Y-m-d H:i:s'))cc_error('Payment time cannot be in the future.');
        $q=$db->prepare('INSERT INTO collections (branch_id,operational_day_id,indent_group_id,received_by,receipt_no,amount,received_at,status,denominations_json) VALUES (?,?,?,?,?,?,?,1,?)');
        $q->execute([$branch,$day,$group,$employee,$reference,$amount,$receivedAt,$counts===null?null:json_encode($counts,JSON_THROW_ON_ERROR)]);$id=(int)$db->lastInsertId();
        $q=$db->prepare('INSERT INTO payment_allocations (collection_id,payment_method_id,amount,reference_no,reference_date,clearing_status) VALUES (?,?,?,?,?,2)');
        $q->execute([$id,$methodId,$amount,$paymentReference?:null,$date]);
        audit_log($actor,ACTION_RECEIVE_PAYMENT,['company_id'=>$company,'branch_id'=>$branch,'menu_id'=>$access['menu']['id'],'record_id'=>$id,
             'new_data'=>['operation'=>'collect','account_id'=>$group,'amount'=>$amount,'receipt_no'=>$reference,'mode'=>$mode['method_code'],'denominations'=>$counts]]);
        $db->commit();json_success('Payment collected successfully.',['receipt_no'=>$reference,'id'=>$id]);
    }
    cc_error('Unsupported operation.');
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    cc_failure($e);
}
