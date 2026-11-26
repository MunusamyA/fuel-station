<?php
/** Fuel Station ERP | Lucky Draw: preview, secure random selection, audit trail. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function ld_fail(string $message, int $status = 422): never {
    throw new RuntimeException($message, $status);
}
function ld_date(mixed $value, string $label): string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) ld_fail('Choose a valid ' . $label . '.');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) ld_fail('Choose a valid ' . $label . '.');
    return $value;
}
function ld_int(mixed $value, string $label, int $min, int $max): int {
    if (!is_scalar($value) || !preg_match('/^[0-9]{1,8}$/D', trim((string)$value))) ld_fail('Enter a valid ' . $label . '.');
    $n = (int)$value;
    if ($n < $min || $n > $max) ld_fail($label . ' must be between ' . $min . ' and ' . $max . '.');
    return $n;
}
function ld_money(mixed $value, string $label): string {
    if (!is_scalar($value) || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', trim((string)$value))) ld_fail('Enter a valid ' . $label . '.');
    $number = (float)$value;
    if (!is_finite($number) || $number > 999999999.99) ld_fail('Value exceeds the supported range.');
    return number_format($number, 2, '.', '');
}
function ld_filters(array $data): array {
    $from = ld_date($data['from'] ?? null, 'Start Date');
    $to = ld_date($data['to'] ?? null, 'End Date');
    if ($from > $to) ld_fail('Start Date cannot be after End Date.');
    if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 1096) {
        ld_fail('Choose a period of three years or less.');
    }
    $types = $data['vehicle_types'] ?? [];
    if (is_string($types)) $types = $types === '' ? [] : explode(',', $types);
    if (!is_array($types) || count($types) > 3) ld_fail('Invalid vehicle type selection.');
    $types = array_values(array_unique(array_map('strval', $types)));
    if (array_diff($types, ['TWO_WHEELER','FOUR_WHEELER','OTHERS'])) ld_fail('Invalid vehicle type.');
    sort($types);
    $previous = $data['include_previous'] ?? false;
    if (is_string($previous)) $previous = $previous === '1' || $previous === 'true';
    $previous = (bool)$previous;
    $rule = strtoupper(trim((string)($data['rule_type'] ?? 'ALL')));
    if (!in_array($rule, ['ALL','VISITS','PURCHASE'], true)) ld_fail('Invalid eligibility filter.');
    $visits = null;
    $minPurchase = null;
    $maxPurchase = null;
    if ($rule === 'VISITS') $visits = ld_int($data['min_visits'] ?? '', 'minimum visits', 0, 1000000);
    if ($rule === 'PURCHASE') {
        $minPurchase = ld_money($data['min_purchase'] ?? null, 'minimum purchase');
        $maxPurchase = ld_money($data['max_purchase'] ?? null, 'maximum purchase');
        if ((float)$maxPurchase < (float)$minPurchase) ld_fail('Maximum purchase must be greater than minimum purchase.');
    }
    return ['from'=>$from, 'to'=>$to, 'types'=>$types, 'include_previous'=>$previous,
        'rule'=>$rule, 'min_visits'=>$visits, 'min_purchase'=>$minPurchase, 'max_purchase'=>$maxPurchase];
}
function ld_candidates(PDO $db, int $branch, array $f): array {
    // Everyone active by the End Date can join the default draw.
    // Only VERIFIED EARN records from STILL-POSTED credit slips count toward optional filters.
    // Do not count invoices as additional purchases or use unverified manual entries.
    $sql = "SELECT c.id, c.name, c.mobile, c.vehicle_type,
                COALESCE(v.visits, 0) AS visits, COALESCE(v.spent, 0) AS spent,
                COALESCE(p.points, 0) AS points
            FROM loyalty_customers c
            LEFT JOIN (
                SELECT e.loyalty_customer_id,
                       COUNT(DISTINCT e.source_id) AS visits,
                       SUM(e.amount) AS spent
                FROM loyalty_point_entries e
                INNER JOIN indent_issues i ON i.id=e.source_id AND i.status=1
                INNER JOIN operational_days d ON d.id=i.operational_day_id AND d.branch_id=e.branch_id
                WHERE e.branch_id=? AND e.entry_type='EARN'
                  AND e.source_type='CREDIT_SLIP' AND e.source_id IS NOT NULL
                  AND e.entry_date BETWEEN ? AND ?
                GROUP BY e.loyalty_customer_id
            ) v ON v.loyalty_customer_id=c.id
            LEFT JOIN (
                SELECT loyalty_customer_id, SUM(points_delta) AS points
                FROM loyalty_point_entries WHERE branch_id=? GROUP BY loyalty_customer_id
            ) p ON p.loyalty_customer_id=c.id
            WHERE c.branch_id=? AND c.status=1 AND c.joined_at < ?";
    $params = [$branch, $f['from'], $f['to'], $branch, $branch, (new DateTimeImmutable($f['to']))->modify('+1 day')->format('Y-m-d').' 00:00:00'];
    if ($f['types']) {
        $sql .= ' AND c.vehicle_type IN (' . implode(',', array_fill(0, count($f['types']), '?')) . ')';
        $params = array_merge($params, $f['types']);
    }
    if (!$f['include_previous']) {
        $sql .= ' AND NOT EXISTS (SELECT 1 FROM loyalty_draw_results w
                  WHERE w.branch_id=c.branch_id AND w.loyalty_customer_id=c.id AND w.status=1)';
    }
    if ($f['rule'] === 'VISITS') {
        $sql .= ' AND v.visits > ?'; $params[] = $f['min_visits'];
    } elseif ($f['rule'] === 'PURCHASE') {
        $sql .= ' AND COALESCE(v.spent,0) BETWEEN ? AND ?';
        $params[] = $f['min_purchase']; $params[] = $f['max_purchase'];
    }
    $sql .= ' ORDER BY c.id ASC LIMIT 20001';
    $query=$db->prepare($sql); $query->execute($params);
    $rows=$query->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows)>20000) ld_fail('More than 20,000 eligible customers. Use a narrower date or purchase filter.');
    foreach ($rows as &$row) {
        $row['id']=(int)$row['id']; $row['visits']=(int)$row['visits'];
        $row['spent']=(string)$row['spent']; $row['points']=max(0,(int)$row['points']);
    }
    unset($row);
    return $rows;
}
function ld_fingerprint(array $candidates): string {
    return hash('sha256', implode(',', array_column($candidates, 'id')));
}
function ld_history(PDO $db, int $branch): array {
    $q=$db->prepare('SELECT draw_code,drawn_at,start_date,end_date,eligible_count,winner_count,rule_type
      FROM loyalty_draws WHERE branch_id=? ORDER BY drawn_at DESC,id DESC LIMIT 20');
    $q->execute([$branch]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ld_winners(PDO $db, int $branch, string $drawCode): array {
    $q=$db->prepare('SELECT draw_code,drawn_at,winner_name_at_draw AS name,
     winner_mobile_at_draw AS mobile,points_at_draw AS points,prize_name,status
     FROM loyalty_draw_results WHERE branch_id=? AND draw_code=?
     ORDER BY id ASC LIMIT 100');
    $q->execute([$branch,$drawCode]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as &$row){$row['points']=(int)$row['points'];$row['status']=(int)$row['status'];}unset($row);
    return $rows;
}

try {
    $method = request_method();
    if (!in_array($method, ['GET', 'POST'], true)) ld_fail('Unsupported request method.', 405);
    $input = $method==='POST' ? request_data() : $_GET;
    $access = require_permission('loyalty-draw.php', $method==='POST' ? ACTION_FINALIZE : ACTION_VIEW);
    $user=$access['user'];
    if ((int)($user['role_type']??0)===2) ld_fail('Business login required.', 403);
    $branch=(int)($user['branch_id']??0);
    $actor=(int)($user['id']??0);
    if ($branch<1 || $actor<1) ld_fail('No active business branch is assigned.', 403);
    $db=db();
    if ($method==='GET') {
        $view=(string)($input['view']??'init');
        if ($view==='init') {
            $q=$db->prepare('SELECT COUNT(*) FROM loyalty_customers WHERE branch_id=? AND status=1');
            $q->execute([$branch]);$active=(int)$q->fetchColumn();
            $history=ld_history($db,$branch);
            $recent=$history?ld_winners($db,$branch,(string)$history[0]['draw_code']):[];
            json_success('Lucky Draw loaded.', ['active_customers'=>$active,'recent_draws'=>$history,
                'last_winners'=>$recent, 'allowed_actions'=>$access['actions']]);
        }
        if ($view==='history') {
            // AppDataTable server-side paging: branch-scoped, whitelisted ordering.
            $start=ld_int($input['start']??0,'history start',0,10000000);
            $length=ld_int($input['length']??25,'history page size',1,100);
            $sort=(string)($input['sort_by']??'drawn_at');
            $direc=strtolower((string)($input['sort_dir']??'desc'));
            $allowedSort=['draw_code','drawn_at','start_date','eligible_count','winner_count'];
            if(!in_array($sort,$allowedSort,true) || !in_array($direc,['asc','desc'],true)) {
                ld_fail('Invalid history sort.',422);
            }
            $totalStmt=$db->prepare('SELECT COUNT(*) FROM loyalty_draws WHERE branch_id=?');
            $totalStmt->execute([$branch]);
            $total=(int)$totalStmt->fetchColumn();
            $sql='SELECT draw_code,drawn_at,start_date,end_date,eligible_count,winner_count '
                .'FROM loyalty_draws WHERE branch_id=? ORDER BY '.$sort.' '.strtoupper($direc).', id DESC LIMIT ? OFFSET ?';
            $stmt=$db->prepare($sql);
            $stmt->bindValue(1,$branch,PDO::PARAM_INT);
            $stmt->bindValue(2,$length,PDO::PARAM_INT);
            $stmt->bindValue(3,$start,PDO::PARAM_INT);
            $stmt->execute();
            json_success('Draw History loaded.',['rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC),'total'=>$total]);
        }
        if ($view==='preview') {
            $f=ld_filters($input);$candidates=ld_candidates($db,$branch,$f);
            json_success('Eligibility preview loaded.',[
                'eligible_count'=>count($candidates), 'fingerprint'=>ld_fingerprint($candidates),
                'allowed_actions'=>$access['actions'],
                'classification_note'=>$f['types']?'Customers without a Vehicle Type are excluded from vehicle-filtered draws.':null
            ]);
        }
        ld_fail('Unknown request.', 404);
    }
    if ((string)($input['operation']??'')!=='draw') ld_fail('Unsupported operation.',405);
    $f=ld_filters($input);
    $prizes=ld_int($input['prize_count']??null,'number of prizes',1,100);
    $token=trim((string)($input['request_token']??''));
    if(!preg_match('/^[a-f0-9-]{36}$/Di',$token)) ld_fail('Invalid draw request token.');
    $fingerprint=trim((string)($input['fingerprint']??''));
    if(!preg_match('/^[a-f0-9]{64}$/Di',$fingerprint)) ld_fail('Preview the eligible customers before drawing.');
    $db->beginTransaction();
    // Serialize draws per branch. Existing results are read again under the lock.
    $lock=$db->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
    $lock->execute([$branch]);
    if(!$lock->fetchColumn()) ld_fail('Branch not found.', 403);
    $previous=$db->prepare('SELECT draw_code FROM loyalty_draws WHERE branch_id=? AND request_token=? LIMIT 1');
    $previous->execute([$branch,$token]);
    $priorCode=$previous->fetchColumn();
    if($priorCode){
        $previousWinners=ld_winners($db,$branch,(string)$priorCode);
        $db->commit();
        json_success('This draw was already saved.', ['draw_code'=>$priorCode,'winners'=>$previousWinners,'already_saved'=>true]);
    }
    $candidates=ld_candidates($db,$branch,$f);
    if(!hash_equals(ld_fingerprint($candidates),strtolower($fingerprint))) {
        ld_fail('Eligible customers changed. Preview again before drawing.',409);
    }
    $count=count($candidates);
    if($count<$prizes) ld_fail('Only '.$count.' eligible customer(s). Reduce the prize count or change the filters.',409);
    // CSPRNG, Fisher-Yates partial shuffle: uniform sampling without replacement.
    for ($i=0;$i<$prizes;$i++) {
        $j=random_int($i,$count-1);
        [$candidates[$i],$candidates[$j]]=[$candidates[$j],$candidates[$i]];
    }
    $chosen=array_slice($candidates,0,$prizes);
    $drawnAt=(new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    $drawCode='LD-'.(new DateTimeImmutable('now'))->format('YmdHis').'-'.strtoupper(bin2hex(random_bytes(4)));
    $header=$db->prepare('INSERT INTO loyalty_draws
      (branch_id,draw_code,request_token,start_date,end_date,vehicle_types_json,include_previous,
       rule_type,min_visits,min_purchase,max_purchase,eligible_count,winner_count,drawn_at,created_by)
      VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $header->execute([$branch,$drawCode,$token,$f['from'],$f['to'],
        json_encode($f['types'], JSON_THROW_ON_ERROR),$f['include_previous']?1:0,$f['rule'],
        $f['min_visits'],$f['min_purchase'],$f['max_purchase'],$count,$prizes,$drawnAt,$actor]);
    $insert=$db->prepare('INSERT INTO loyalty_draw_results
      (branch_id,draw_code,drawn_at,loyalty_customer_id,winner_name_at_draw,
       winner_mobile_at_draw,points_at_draw,prize_name,status,created_by)
       VALUES(?,?,?,?,?,?,?,?,1,?)');
    $out=[];
    foreach ($chosen as $winner) {
        $insert->execute([$branch,$drawCode,$drawnAt,$winner['id'],$winner['name'],
            $winner['mobile'],$winner['points'],null,$actor]);
        $out[]=['draw_code'=>$drawCode,'drawn_at'=>$drawnAt,'name'=>$winner['name'],
            'mobile'=>$winner['mobile'],'points'=>$winner['points'],'prize_name'=>null,'status'=>1];
    }
    $db->commit();
    json_success($prizes.' winner(s) drawn and saved.',['draw_code'=>$drawCode,
        'eligible_count'=>$count,'winners'=>$out,'already_saved'=>false]);
} catch(Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    if($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500)
        json_error($e->getMessage(), (int)$e->getCode());
    error_log('Loyalty draw API: '.$e->getMessage());
    json_error('Could not complete the lucky draw. Check PHP error log.',500);
}
