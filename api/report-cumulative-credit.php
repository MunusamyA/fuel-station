<?php
/** Read-only customer credit summary, aligned with the existing running ledger. */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

function ccr_fail(string $message,int $code=422): never {throw new RuntimeException($message,$code);}
function ccr_date(mixed $value,string $label): string {
    if(!is_string($value)) ccr_fail('Select a valid '.$label.'.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$d || $d->format('Y-m-d')!==$value || $value<'2000-01-01') ccr_fail('Select a valid '.$label.'.');
    return $value;
}
function ccr_destination(PDO $db,array $user,string $path): bool {
    $q=$db->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
    $q->execute([$path]);$menu=$q->fetch(PDO::FETCH_ASSOC);
    return $menu && in_array(ACTION_VIEW,effective_actions_for_menu($user,$menu),true);
}
function ccr_rows(PDO $db,int $branch,string $from,string $to): array {
    $q=$db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='collections' AND column_name='temporary_credit_id'");
    $q->execute();$temp=(int)$q->fetchColumn()>0?' AND c.temporary_credit_id IS NULL':'';
    // Cash Given (cash paid out to the customer) is owed back like a credit slip.
    $cashGiven=credit_cash_given_ready($db)?"SELECT a.id,
        SUM(CASE WHEN cg.given_at<b.start_at THEN cg.amount ELSE 0 END) AS prior_debit,
        SUM(CASE WHEN cg.given_at>=b.start_at THEN cg.amount ELSE 0 END) AS period_debit
    FROM accounts a JOIN bounds b ON a.branch_id=b.branch_id
    JOIN credit_cash_given cg ON cg.indent_group_id=a.id AND cg.branch_id=b.branch_id
    WHERE cg.status=1 AND cg.given_at>=a.baseline_start AND cg.given_at<b.end_at
    GROUP BY a.id":"SELECT 0 AS id,0 AS prior_debit,0 AS period_debit FROM DUAL WHERE 1=0";
    // The baseline is the balance at the END of opening_date, not the start.
    // Use issued_at / received_at just like api/credit-ledger.php. Do not sum invoice links or payment allocations.
    // Aggregate receipts and original credit slips separately, within one consistent SQL statement.
    $sql=<<<SQL
WITH bounds AS (
    SELECT CAST(? AS UNSIGNED) AS branch_id, CAST(? AS DATETIME) AS start_at, CAST(? AS DATETIME) AS end_at
), accounts AS (
    SELECT ig.id,ig.name,ig.status,ig.branch_id,ob.opening_date,
        CASE WHEN ob.balance_side=2 THEN -ob.opening_amount ELSE COALESCE(ob.opening_amount,0) END AS baseline,
        COALESCE(DATE_ADD(ob.opening_date,INTERVAL 1 DAY),'1000-01-01') AS baseline_start
    FROM indent_groups ig JOIN bounds b ON ig.branch_id=b.branch_id
    LEFT JOIN credit_account_opening_balances ob ON ob.indent_group_id=ig.id
), debits AS (
    SELECT a.id,
        SUM(CASE WHEN ii.issued_at<b.start_at THEN ROUND(ii.quantity*ii.rate,2) ELSE 0 END) AS prior_debit,
        SUM(CASE WHEN ii.issued_at>=b.start_at AND fg.branch_id=b.branch_id AND ft.id IS NOT NULL THEN ROUND(ii.quantity*ii.rate,2) ELSE 0 END) AS period_debit
    FROM accounts a JOIN bounds b ON a.branch_id=b.branch_id
    JOIN indent_customers ic ON ic.indent_group_id=a.id
    JOIN indent_issues ii ON ii.indent_customer_id=ic.id
    JOIN operational_days od ON od.id=ii.operational_day_id AND od.branch_id=b.branch_id
    LEFT JOIN gun_assignments ga ON ga.id=ii.assignment_id
    LEFT JOIN fuel_guns fg ON fg.id=ga.gun_id
    LEFT JOIN fuel_types ft ON ft.id=fg.fuel_type_id
    WHERE ii.status=1 AND ii.issued_at>=a.baseline_start AND ii.issued_at<b.end_at
    GROUP BY a.id
), cash_given AS (
    $cashGiven
), credits AS (
    SELECT a.id,
        SUM(CASE WHEN c.received_at<b.start_at THEN c.amount ELSE 0 END) AS prior_credit,
        SUM(CASE WHEN c.received_at>=b.start_at THEN c.amount ELSE 0 END) AS period_credit
    FROM accounts a JOIN bounds b ON a.branch_id=b.branch_id
    JOIN collections c ON c.indent_group_id=a.id AND c.branch_id=b.branch_id
    WHERE c.status=1 AND c.received_at>=a.baseline_start AND c.received_at<b.end_at $temp
    GROUP BY a.id
), balances AS (
    SELECT a.id,a.name,a.status,a.opening_date,
        CASE WHEN a.opening_date IS NOT NULL AND a.opening_date>=DATE(b.start_at) THEN 0 ELSE 1 END AS period_valid,
        CAST(a.baseline+COALESCE(d.prior_debit,0)+COALESCE(g.prior_debit,0)-COALESCE(c.prior_credit,0) AS DECIMAL(30,2)) AS opening,
        CAST(COALESCE(d.period_debit,0)+COALESCE(g.period_debit,0) AS DECIMAL(30,2)) AS credit_sale,
        CAST(COALESCE(c.period_credit,0) AS DECIMAL(30,2)) AS collection
    FROM accounts a JOIN bounds b ON a.branch_id=b.branch_id
    LEFT JOIN debits d ON d.id=a.id LEFT JOIN cash_given g ON g.id=a.id LEFT JOIN credits c ON c.id=a.id
)
SELECT id,name,status,opening_date,period_valid,
    CASE WHEN period_valid=1 THEN opening END AS opening,
    CASE WHEN period_valid=1 THEN credit_sale END AS credit_sale,
    CASE WHEN period_valid=1 THEN collection END AS collection,
    CASE WHEN period_valid=1 THEN CAST(opening+credit_sale-collection AS DECIMAL(30,2)) END AS closing
FROM balances ORDER BY name,id LIMIT 10001
SQL;
    $end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';
    $q=$db->prepare($sql);$q->execute([$branch,$from.' 00:00:00',$end]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)>10000)ccr_fail('This branch has more than 10,000 credit customers. A server-paginated report is required.',413);
    foreach($rows as &$r){
        $r['id']=(int)$r['id'];$r['status']=(int)$r['status'];$r['period_valid']=(int)$r['period_valid'];
        $r['ref']=encryptReference('credit-customer',$r['id']);
        foreach(['opening','credit_sale','collection','closing'] as $k)if($r[$k]!==null)$r[$k]=(string)$r[$k];
    }unset($r);
    return $rows;
}
try{
    if(request_method()!=='POST')ccr_fail('Use POST with JSON report filters. This report is read-only.',405);
    $access=require_permission('report-cumulative-credit.php',ACTION_VIEW);$user=$access['user'];$db=db();
    // This report is reserved for the global Premium plan role, not platform or tenant-created roles.
    if((int)($user['role_type']??0)!==1 || strcasecmp((string)($user['role_name']??''),'Premium')!==0 || $user['role_company_id']!==null || (int)$user['branch_plan_role_id']!==(int)$user['role_id'])ccr_fail('Cumulative Credit is available only to an authorized Premium branch login.',403);
    $branch=(int)($user['branch_id']??0);$company=(int)($user['company_id']??0);
    $q=$db->prepare('SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.company_id=? AND b.status=1 AND c.status=1');
    $q->execute([$branch,$company]);if(!$q->fetchColumn())ccr_fail('Your active business and branch could not be verified.',403);
    
    $input=request_data();
    if(isset($input['export_action'])){
        $action=filter_var($input['export_action'],FILTER_VALIDATE_INT);
        if(!in_array($action,[5,6,7,8,9],true))ccr_fail('Invalid report export action.',422);
        require_permission('report-cumulative-credit.php',$action);
        json_success('Export permission verified.');exit;
    }
    $from=ccr_date($input['from']??null,'From Date');$to=ccr_date($input['to']??null,'To Date');
    $mode=$input['balance_status']??'all';
    if(!in_array($mode,['all','due','zero','advance','unavailable'],true))ccr_fail('Invalid Balance Status filter.');
    $today=(new DateTimeImmutable('now',new DateTimeZone((string)env_value('APP_TIMEZONE','Asia/Kolkata'))))->format('Y-m-d');
    if($from>$to)ccr_fail('From Date cannot be later than To Date.');
    if($to>$today)ccr_fail('To Date cannot be in the future.');
    if((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>365)ccr_fail('Select a report period of up to 366 days (the existing Credit Sales Report limit).');
    $links=[];foreach(['customer'=>'credit-customers.php','slips'=>'credit-slips.php','bill'=>'credit-invoices.php','ledger'=>'credit-ledger.php','sales'=>'dsr.php'] as $key=>$path)$links[$key]=ccr_destination($db,$user,$path);
    $rows=ccr_rows($db,$branch,$from,$to);
    if($mode!=='all')$rows=array_values(array_filter($rows,static function(array $r)use($mode):bool{
        if(!$r['period_valid'])return $mode==='unavailable';
        if($mode==='unavailable')return false;
        // DECIMAL(30,2) is returned as a string: classify without floating point rounding.
        $value=(string)$r['closing'];
        $zero=preg_match('/^-?0+(?:\.0+)?$/D',$value)===1;
        return match($mode){'zero'=>$zero,'due'=>!$zero&&!str_starts_with($value,'-'),'advance'=>!$zero&&str_starts_with($value,'-'),default=>false};
    }));
    json_success('Cumulative Credit loaded.',['rows'=>$rows,'from'=>$from,'to'=>$to,'balance_status'=>$mode,'allowed_actions'=>array_map('intval',$access['actions']),'links'=>$links]);
}catch(Throwable $e){
    if($e instanceof RuntimeException && (int)$e->getCode()>=400 && (int)$e->getCode()<500)json_error($e->getMessage(),(int)$e->getCode());
    error_log('Cumulative Credit report: '.$e->getMessage());
    json_error('Unable to calculate Cumulative Credit. Check the server PHP error log and credit ledger database structure.',500);
}
