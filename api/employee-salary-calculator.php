<?php
/** Read-only employee salary calculation: uses logged-in branch and existing attendance/ledger. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'GET') json_error('Unsupported request method.', 405);

// Salary is private. Attendance and advance data need their own read permissions.
$access = require_permission('employee-form.php', ACTION_VIEW);
require_permission('attendance.php', ACTION_VIEW);
require_permission('salary-ledger.php', ACTION_VIEW);
$user = $access['user'];
if ((int)($user['role_type'] ?? 0) === 2) {
    json_error('The salary calculator is for business staff only.', 403);
}
$branch = (int)($user['branch_id'] ?? 0);
if ($branch < 1) json_error('Your login has no assigned business branch.', 403);

$ref = trim((string)($_GET['employee_ref'] ?? ''));
try {
    $employeeId = decryptReference($ref, 'employee');
} catch (Throwable $e) {
    json_error('Select a valid employee.', 422);
}

function calc_valid_date($value, string $label): string {
    $raw = trim((string)$value);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    if (!$date || $date->format('Y-m-d') !== $raw) json_error('Enter a valid '.$label.'.', 422);
    if ($raw > date('Y-m-d')) json_error('Future salary periods are not allowed.', 422);
    return $raw;
}
$from = calc_valid_date($_GET['from'] ?? date('Y-m-01'), 'start date');
$to = calc_valid_date($_GET['to'] ?? date('Y-m-d'), 'end date');
if ($from > $to) json_error('Start Date must not exceed End Date.', 422);
if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366) {
    json_error('Select 367 days or fewer.', 422);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, name, employee_code, staff_type, status, joining_date,
        salary_type, salary_amount, incentive_status, bata_per_duty
    FROM employees WHERE id = :id AND branch_id = :branch LIMIT 1');
$stmt->execute([':id'=>$employeeId, ':branch'=>$branch]);
$employee = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$employee) json_error('Employee does not belong to your signed-in business.', 403);

// One manual daily mark per date. Punch sessions (record_kind=1) are deliberately ignored.
$attendance = $pdo->prepare('SELECT attendance_date, attendance_status, day_fraction
    FROM employee_attendance
    WHERE branch_id = :branch AND employee_id = :employee AND record_kind = 2
      AND attendance_date BETWEEN :from AND :to
    ORDER BY attendance_date ASC');
$attendance->execute([':branch'=>$branch, ':employee'=>$employeeId, ':from'=>$from, ':to'=>$to]);

$joiningDate = (string)($employee['joining_date'] ?? '');
$effectiveStart = $joiningDate !== '' && $joiningDate > $from ? $joiningDate : $from;
$periodDays = $effectiveStart > $to ? 0 : (int)(new DateTimeImmutable($effectiveStart))->diff(new DateTimeImmutable($to))->days + 1;
$presentDays = 0.0; $full = 0; $half = 0; $absent = 0; $earned = 0.0;
$salaryType = (int)$employee['salary_type'];
$rate = round((float)$employee['salary_amount'], 2);
foreach ($attendance->fetchAll(PDO::FETCH_ASSOC) as $mark) {
    if ($mark['attendance_date'] < $effectiveStart) continue;
    if ((int)$mark['attendance_status'] !== 1) { $absent++; continue; }
    $fraction = (int)$mark['day_fraction'] === 2 ? 0.5 : 1.0;
    $presentDays += $fraction;
    if ($fraction === 0.5) $half++; else $full++;
    if ($salaryType === 2) {
        $earned += erp_calc_salary_day($rate,$fraction,$salaryType,1);
    } else {
        // Calendar-day pro rata. The ERP currently has no paid leave/weekly-off schedule.
        $monthDays = (int)(new DateTimeImmutable($mark['attendance_date']))->format('t');
        $earned += erp_calc_salary_day($rate,$fraction,$salaryType,$monthDays);
    }
}
$notMarked = max(0, $periodDays - $full - $half - $absent);
$bata = erp_calc_line_amount((float)$employee['bata_per_duty'],$presentDays);

$ledger = $pdo->prepare('SELECT COALESCE(SUM(CASE
      WHEN entry_type = 1 AND opening_side = 2 THEN -amount
      WHEN entry_type IN (1,2) THEN amount
      ELSE -amount END), 0) AS advance_balance
    FROM employee_salary_ledger
    WHERE branch_id = :branch AND employee_id = :employee AND entry_date <= :to');
$ledger->execute([':branch'=>$branch, ':employee'=>$employeeId, ':to'=>$to]);
$balance = round((float)$ledger->fetchColumn(), 2);

json_success('Salary calculation preview loaded.', [
    'employee' => ['name'=>$employee['name'], 'employee_code'=>$employee['employee_code'],
        'salary_type'=>$salaryType, 'salary_rate'=>$rate,
        'incentive_status'=>(int)$employee['incentive_status'],
        'bata_per_duty'=>round((float)$employee['bata_per_duty'],2),
        'joining_date'=>$employee['joining_date']],
    'from'=>$from, 'to'=>$to,
    'attendance'=>['full_days'=>$full, 'half_days'=>$half, 'absent_days'=>$absent,
        'present_equivalent'=>$presentDays, 'not_marked'=>$notMarked, 'period_days'=>$periodDays],
    'salary_earned'=>round($earned,2),
    'bata_earned'=>$bata,
    'advance_due'=>max(0,$balance),
    'advance_excess_credit'=>max(0,-$balance),
    'preview_only'=>true
]);
