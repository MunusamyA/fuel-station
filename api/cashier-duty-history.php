<?php
/** Fuel Station ERP - Read-only, branch-scoped cashier duty history. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

$access = require_permission('cashiers-on-duty.php', ACTION_VIEW_HISTORY);

try {
    if (request_method() !== 'GET') {
        json_error('Only GET is supported.', 405);
    }
    $db = db();
    $user = $access['user'];
    if ((int)($user['role_type'] ?? 0) === 2 || (int)($user['branch_id'] ?? 0) < 1) {
        json_error('Select an active branch account.', 403);
    }
    $branchId = (int)$user['branch_id'];
    $check = $db->prepare('SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id AND c.status=1 WHERE b.id=? AND b.status=1 LIMIT 1');
    $check->execute([$branchId]);
    $branch = $check->fetch(PDO::FETCH_ASSOC);
    if (!$branch) json_error('This branch is inactive.', 403);
    $companyId = (int)$branch['company_id'];

    $op = (string)($_GET['operation'] ?? 'calendar');
    $validDate = static function (string $date): string {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) json_error('Invalid duty date.', 422);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date || $date < '2000-01-01' || $date > '2100-12-31') json_error('Invalid duty date.', 422);
        return $date;
    };
    $validMonth = static function (string $month): string {
        if (!preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $month) || $month < '2000-01' || $month > '2100-12') json_error('Invalid calendar month.', 422);
        return $month;
    };

    if ($op === 'calendar') {
        $today = (new DateTimeImmutable('now', new DateTimeZone((string)env_value('APP_TIMEZONE', 'Asia/Kolkata'))))->format('Y-m-d');
        $date = $validDate((string)($_GET['date'] ?? $today));
        $month = $validMonth((string)($_GET['month'] ?? substr($date, 0, 7)));
        $monthStart = $month . '-01';
        $monthEnd = (new DateTimeImmutable($monthStart))->modify('+1 month')->format('Y-m-d');

        $query = $db->prepare('SELECT od.business_date, COUNT(*) AS duty_count,
                      SUM(CASE WHEN es.status=2 THEN 1 ELSE 0 END) AS completed_count
                 FROM employee_shifts es JOIN operational_days od ON od.id=es.operational_day_id
                WHERE od.branch_id=? AND od.business_date>=? AND od.business_date<? AND es.status IN (1,2,3)
                GROUP BY od.business_date ORDER BY od.business_date');
        $query->execute([$branchId, $monthStart, $monthEnd]);
        $marked = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $marked[(string)$row['business_date']] = [
                'count' => (int)$row['duty_count'],
                'completed' => (int)$row['completed_count'],
            ];
        }

        $shifts = $db->prepare('SELECT id,shift_name FROM work_shifts WHERE branch_id=? AND status=1 ORDER BY start_time,id');
        $shifts->execute([$branchId]);
        $shiftList = array_map(static fn(array $r): array => ['id'=>(int)$r['id'], 'name'=>(string)$r['shift_name']], $shifts->fetchAll(PDO::FETCH_ASSOC));

        $query = $db->prepare('SELECT es.id, es.employee_id, es.work_shift_id, es.started_at, es.ended_at, es.status,
                 e.name AS cashier, e.mobile, ws.shift_name,
                 cc.status AS closing_status, cc.expected_amount, cc.declared_amount, cc.difference_amount, cc.closed_at
            FROM employee_shifts es
            JOIN operational_days od ON od.id=es.operational_day_id AND od.branch_id=?
            JOIN employees e ON e.id=es.employee_id AND e.branch_id=?
            JOIN work_shifts ws ON ws.id=es.work_shift_id AND ws.branch_id=?
            LEFT JOIN cashier_shift_closings cc ON cc.shift_id=es.id AND cc.status=2
            WHERE od.business_date=? AND es.status IN (1,2,3)
            ORDER BY ws.start_time, ws.id, es.started_at, es.id');
        $query->execute([$branchId, $branchId, $branchId, $date]);
        $records = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $finished = (int)$r['status'] === 2;
            $hasFinal = $finished && (int)($r['closing_status'] ?? 0) === 2;
            $records[] = [
                'ref' => encryptReference('employee-shift', (int)$r['id']),
                'work_shift_id' => (int)$r['work_shift_id'],
                'shift' => (string)$r['shift_name'],
                'cashier' => (string)$r['cashier'],
                'mobile' => (string)($r['mobile'] ?? ''),
                'started_at' => (string)$r['started_at'],
                'ended_at' => $r['ended_at'] === null ? null : (string)$r['ended_at'],
                'status' => (int)$r['status'] === 3 ? 'Cancelled' : ($finished ? 'Completed' : 'On Duty'),
                'finalized' => $hasFinal,
                'expected' => $hasFinal ? (float)$r['expected_amount'] : null,
                'declared' => $hasFinal ? (float)$r['declared_amount'] : null,
                'difference' => $hasFinal ? (float)$r['difference_amount'] : null,
            ];
        }
        json_success('Duty history loaded.', [
            'today' => $today, 'month' => $month, 'date' => $date,
            'marked' => $marked, 'shifts' => $shiftList, 'records' => $records,
            'allowed_actions' => array_map('intval', $access['actions']),
        ]);
    }
    if ($op === 'details') {
        $ref = (string)($_GET['shift_ref'] ?? '');
        try { $shiftId = decryptReference($ref, 'employee-shift'); } catch (RuntimeException $ex) { json_error('Invalid duty reference.', 422); }
        if ($shiftId <= 0) json_error('Invalid duty reference.', 422);
        $query = $db->prepare('SELECT es.id,es.started_at,es.ended_at,es.status,od.business_date,
                    e.name AS cashier,e.mobile,ws.shift_name,
                    cc.status AS closing_status,cc.closing_json,cc.expected_amount,cc.declared_amount,
                    cc.difference_amount,cc.notes,cc.closed_at
                FROM employee_shifts es
                JOIN operational_days od ON od.id=es.operational_day_id AND od.branch_id=?
                JOIN employees e ON e.id=es.employee_id AND e.branch_id=?
                JOIN work_shifts ws ON ws.id=es.work_shift_id AND ws.branch_id=?
                LEFT JOIN cashier_shift_closings cc ON cc.shift_id=es.id
                WHERE es.id=? LIMIT 1');
        $query->execute([$branchId, $branchId, $branchId, $shiftId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_error('Duty not found for your branch.', 404);
        $query = $db->prepare('SELECT g.gun_code, ft.name AS fuel,
                 ga.opening_meter_value AS opening,ga.closing_meter_value AS closing,
                 ga.started_at,ga.ended_at,ga.id AS assignment_id
            FROM gun_assignments ga
            JOIN fuel_guns g ON g.id=ga.gun_id AND g.branch_id=?
            JOIN fuel_types ft ON ft.id=g.fuel_type_id
            WHERE ga.employee_shift_id=? ORDER BY g.gun_code,ga.id');
        $query->execute([$branchId, $shiftId]);
        $snapshot = json_decode((string)($row['closing_json'] ?? ''), true);
        if (!is_array($snapshot)) $snapshot = [];
        $guns = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $draftReading = $snapshot['readings'][(string)$g['assignment_id']] ?? null;
            $guns[] = [
                'name' => (string)$g['gun_code'], 'fuel' => (string)$g['fuel'],
                'opening' => $g['opening'] === null ? null : (float)$g['opening'],
                'closing' => $g['closing'] === null ? null : (float)$g['closing'],
                'testing' => is_array($draftReading) ? (float)($draftReading['testing'] ?? 0) : null,
            ];
        }
        $final = (int)$row['status'] === 2 && (int)($row['closing_status'] ?? 0) === 2;
        foreach (($money['credit_issues'] ?? []) as $entry) {
                if (!is_array($entry)) continue;
                $creditLines[] = ['ref'=>(string)($entry['issue_no'] ?? ''), 'qty'=>(float)($entry['quantity'] ?? 0), 'rate'=>(float)($entry['rate'] ?? 0), 'amount'=>(float)($entry['amount'] ?? 0)];
            }
            foreach (($money['lube_lines'] ?? []) as $entry) {
                if (!is_array($entry)) continue;
                $lubeLines[] = ['name'=>(string)($entry['product_name'] ?? ''), 'qty'=>(float)($entry['sold_qty'] ?? 0), 'rate'=>(float)($entry['selling_rate'] ?? 0), 'amount'=>(float)($entry['line_total'] ?? 0)];
            }
            $breakdown = [];
        $creditLines = [];
        $lubeLines = [];
        if ($final && is_array($snapshot['summary'] ?? null)) {
            $money = is_array($snapshot['summary']['financial'] ?? null) ? $snapshot['summary']['financial'] : [];
            $fuel = is_array($snapshot['summary']['fuel'] ?? null) ? $snapshot['summary']['fuel'] : [];
            $adjust = is_array($money['adjustment_sums'] ?? null) ? $money['adjustment_sums'] : [];
            foreach (($money['credit_issues'] ?? []) as $entry) {
                if (!is_array($entry)) continue;
                $creditLines[] = ['ref'=>(string)($entry['issue_no'] ?? ''), 'qty'=>(float)($entry['quantity'] ?? 0), 'rate'=>(float)($entry['rate'] ?? 0), 'amount'=>(float)($entry['amount'] ?? 0)];
            }
            foreach (($money['lube_lines'] ?? []) as $entry) {
                if (!is_array($entry)) continue;
                $lubeLines[] = ['name'=>(string)($entry['product_name'] ?? ''), 'qty'=>(float)($entry['sold_qty'] ?? 0), 'rate'=>(float)($entry['selling_rate'] ?? 0), 'amount'=>(float)($entry['line_total'] ?? 0)];
            }
            $breakdown = [
                ['name'=>'Fuel Sales', 'amount'=>(float)($fuel['total'] ?? 0)],
                ['name'=>'Lube Sales', 'amount'=>(float)($money['lube_sales'] ?? 0)],
                ['name'=>'Credit Sales (excluded from cash)', 'amount'=>(float)($money['credit_issued'] ?? 0)],
                ['name'=>'Credit Collections', 'amount'=>(float)($money['credit_collections'] ?? 0)],
                ['name'=>'Office Amount Given', 'amount'=>(float)($adjust['office_given'] ?? 0)],
                ['name'=>'Cashier Expenses', 'amount'=>(float)($adjust['cashier_expense'] ?? 0)],
                ['name'=>'Advance Returned', 'amount'=>(float)($adjust['advance_returned'] ?? 0)],
                ['name'=>'Cash Handovers', 'amount'=>(float)($money['cash_handovers'] ?? 0)],
            ];
        }
        // Saved tender details are declarations, not proof of bank/cheque settlement.
        $tenders = [];
        if ($final && is_array($snapshot['tenders'] ?? null)) {
            $methodQ = $db->prepare('SELECT id,method_name FROM payment_methods WHERE company_id=? OR company_id IS NULL');
            $methodQ->execute([$companyId]);
            $methodNames = [];
            foreach ($methodQ->fetchAll(PDO::FETCH_ASSOC) as $m) $methodNames[(string)$m['id']] = (string)$m['method_name'];
            foreach ($snapshot['tenders'] as $id => $amount) {
                if (!isset($methodNames[(string)$id])) continue;
                $tenders[] = ['name'=>$methodNames[(string)$id], 'amount'=>(float)$amount];
            }
        }
        json_success('Duty details loaded.', [
            'ref' => $ref, 'cashier' => (string)$row['cashier'],
            'mobile' => (string)($row['mobile'] ?? ''),
            'date' => (string)$row['business_date'], 'shift' => (string)$row['shift_name'],
            'started_at' => (string)$row['started_at'],
            'ended_at' => $row['ended_at'] === null ? null : (string)$row['ended_at'],
            'status' => (int)$row['status'] === 3 ? 'Cancelled' : ((int)$row['status'] === 2 ? 'Completed' : 'On Duty'),
            'finalized' => $final,
            'expected' => $final ? (float)$row['expected_amount'] : null,
            'declared' => $final ? (float)$row['declared_amount'] : null,
            'difference' => $final ? (float)$row['difference_amount'] : null,
            'notes' => $final ? (string)($row['notes'] ?? '') : '',
            'guns' => $guns, 'tenders' => $tenders, 'breakdown'=>$breakdown, 'credit_lines'=>$creditLines, 'lube_lines'=>$lubeLines,
        ]);
    }
    json_error('Unsupported history operation.', 422);
} catch (Throwable $error) {
    if ($error instanceof RuntimeException && (int)$error->getCode() >= 400 && (int)$error->getCode() < 600) {
        json_error($error->getMessage(), (int)$error->getCode());
    }
    error_log('Duty history: ' . $error->getMessage());
    json_error('Unable to load cashier duty history.', 500);
}
