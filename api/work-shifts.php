<?php
/** Fuel Station ERP | Settings > Work Shift Configuration.
 * Uses the existing work_shifts and employee_shifts tables. No schema changes.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function ws_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}

function ws_branch(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2 || (int)($user['branch_id'] ?? 0) < 1) {
        ws_fail('Work Shift Configuration requires a branch login.', 403);
    }
    $query = $db->prepare('SELECT b.id, b.company_id FROM branches b
        JOIN companies c ON c.id = b.company_id
        WHERE b.id = ? AND b.status = 1 AND c.status = 1 LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([(int)$user['branch_id']]);
    $branch = $query->fetch(PDO::FETCH_ASSOC);
    if (!$branch) ws_fail('Assigned branch or company is inactive.', 403);
    return [(int)$branch['id'], (int)$branch['company_id']];
}

function ws_identifier(mixed $raw): int
{
    $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) ws_fail('Select a valid Work Shift.');
    return (int)$value;
}

function ws_shift_name(mixed $raw): string
{
    if (!is_string($raw)) ws_fail('Shift name is required.');
    $name = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    if ($name === '' || mb_strlen($name, 'UTF-8') > 80 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
        ws_fail('Shift name must be between 1 and 80 characters.');
    }
    return $name;
}

function ws_time(mixed $raw, string $label): string
{
    if (!is_string($raw) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?$/D', $raw)) {
        ws_fail('Enter a valid ' . $label . ' in 24-hour time.');
    }
    return substr($raw, 0, 5) . ':00';
}

function ws_duration(string $start, string $end): int
{
    $a = (int)substr($start, 0, 2) * 60 + (int)substr($start, 3, 2);
    $b = (int)substr($end, 0, 2) * 60 + (int)substr($end, 3, 2);
    return ($b - $a + 1440) % 1440;
}

function ws_find(PDO $db, int $branch, int $id): array
{
    $statement = $db->prepare('SELECT id, branch_id, shift_name, start_time, end_time, status
        FROM work_shifts WHERE id = ? AND branch_id = ? LIMIT 1 FOR UPDATE');
    $statement->execute([$id, $branch]);
    $shift = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$shift) ws_fail('Work Shift not found in your branch.', 404);
    return $shift;
}

function ws_usage(PDO $db, int $id): array
{
    $query = $db->prepare('SELECT COUNT(*) AS history_count,
        COALESCE(SUM(CASE WHEN status = 1 AND ended_at IS NULL THEN 1 ELSE 0 END), 0) AS active_count
        FROM employee_shifts WHERE work_shift_id = ?');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return ['history' => (int)$row['history_count'], 'active' => (int)$row['active_count']];
}

function ws_list(PDO $db, int $branch): array
{
    $query = $db->prepare('SELECT w.id, w.shift_name, w.start_time, w.end_time, w.status,
        (SELECT COUNT(*) FROM employee_shifts es WHERE es.work_shift_id = w.id) AS history_count,
        (SELECT COUNT(*) FROM employee_shifts es WHERE es.work_shift_id = w.id
            AND es.status = 1 AND es.ended_at IS NULL) AS active_count
        FROM work_shifts w WHERE w.branch_id = ? ORDER BY w.status DESC, w.start_time, w.id');
    $query->execute([$branch]);
    $result = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $minutes = ws_duration((string)$item['start_time'], (string)$item['end_time']);
        $result[] = [
            'id' => (int)$item['id'],
            'name' => (string)$item['shift_name'],
            'start_time' => substr((string)$item['start_time'], 0, 5),
            'end_time' => substr((string)$item['end_time'], 0, 5),
            'overnight' => strcmp((string)$item['end_time'], (string)$item['start_time']) < 0,
            'duration_minutes' => $minutes,
            'status' => (int)$item['status'],
            'history_count' => (int)$item['history_count'],
            'active_count' => (int)$item['active_count'],
        ];
    }
    return $result;
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('work-shifts.php', ACTION_VIEW);
    try {
        $db = db();
        [$branch] = ws_branch($db, $access['user']);
        $shifts = ws_list($db, $branch);
        $summary = ['total' => count($shifts), 'active' => 0, 'inactive' => 0, 'overnight' => 0, 'on_duty' => 0];
        foreach ($shifts as $shift) {
            if ($shift['status'] === 1) ++$summary['active'];
            else ++$summary['inactive'];
            if ($shift['status'] === 1 && $shift['overnight']) ++$summary['overnight'];
            $summary['on_duty'] += $shift['active_count'];
        }
        json_success('Work Shifts loaded.', [
            'shifts' => $shifts,
            'summary' => $summary,
            'allowed_actions' => array_values(array_map('intval', $access['actions'])),
        ]);
    } catch (Throwable $e) {
        if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 500) {
            json_error($e->getMessage(), (int)$e->getCode());
        }
        error_log('Work Shift GET: ' . $e->getMessage());
        json_error('Unable to load work shifts. Check the PHP error log.', 500);
    }
}

if ($method !== 'POST') json_error('Method not allowed.', 405);
$data = request_data();
$operation = (string)($data['operation'] ?? '');
$requiredAction = match ($operation) {
    'create' => ACTION_CREATE,
    'update', 'restore' => ACTION_UPDATE,
    'deactivate', 'delete' => ACTION_DELETE,
    default => 0,
};
if ($requiredAction === 0) json_error('Invalid Work Shift operation.', 422);
// VIEW remains mandatory even if a role has Create/Update/Delete configured.
require_permission('work-shifts.php', ACTION_VIEW);
$access = require_permission('work-shifts.php', $requiredAction);
$db = db();
$db->beginTransaction();
try {
    [$branch, $company] = ws_branch($db, $access['user'], true);
    $actor = (int)$access['user']['id'];
    $before = [];
    $after = [];
    $record = null;

    if ($operation === 'create' || $operation === 'update') {
        $name = ws_shift_name($data['shift_name'] ?? null);
        $start = ws_time($data['start_time'] ?? null, 'Start Time');
        $end = ws_time($data['end_time'] ?? null, 'End Time');
        if (ws_duration($start, $end) === 0) {
            ws_fail('Start and End Time cannot be the same.');
        }
        if ($operation === 'create') {
            $insert = $db->prepare('INSERT INTO work_shifts
                (branch_id, shift_name, start_time, end_time, status) VALUES (?, ?, ?, ?, 1)');
            $insert->execute([$branch, $name, $start, $end]);
            $record = (int)$db->lastInsertId();
            $after = ['id' => $record, 'shift_name' => $name, 'start_time' => $start, 'end_time' => $end, 'status' => 1];
            $message = 'Work Shift created successfully.';
        } else {
            $record = ws_identifier($data['id'] ?? null);
            $existing = ws_find($db, $branch, $record);
            if ((int)$existing['status'] !== 1) ws_fail('Restore this shift before editing it.', 409);
            $before = $existing;
            $used = ws_usage($db, $record);
            // Changing this template would otherwise silently rewrite the label and schedule
            // displayed for completed employee shifts, since their rows reference this ID.
            if ($used['history'] > 0 && (
                $existing['shift_name'] !== $name ||
                (string)$existing['start_time'] !== $start ||
                (string)$existing['end_time'] !== $end
            )) {
                ws_fail('This shift has duty history. Create a new shift for revised timings/name, and deactivate the old shift after all active duties end.', 409);
            }
            $query = $db->prepare('UPDATE work_shifts SET shift_name = ?, start_time = ?, end_time = ?
                WHERE id = ? AND branch_id = ? AND status = 1');
            $query->execute([$name, $start, $end, $record, $branch]);
            $after = ['id' => $record, 'shift_name' => $name, 'start_time' => $start, 'end_time' => $end, 'status' => 1];
            $message = 'Work Shift updated successfully.';
        }
    } else {
        $record = ws_identifier($data['id'] ?? null);
        $existing = ws_find($db, $branch, $record);
        $before = $existing;
        $usage = ws_usage($db, $record);
        if ($operation === 'deactivate') {
            if ((int)$existing['status'] !== 1) ws_fail('Shift is already inactive.', 409);
            if ($usage['active'] > 0) ws_fail('This Work Shift is currently assigned to on-duty employees. Close their duties first.', 409);
            $db->prepare('UPDATE work_shifts SET status = 0 WHERE id = ? AND branch_id = ?')->execute([$record, $branch]);
            $after = ['id' => $record, 'status' => 0];
            $message = 'Work Shift moved to Inactive List. Historical duties are preserved.';
        } elseif ($operation === 'restore') {
            if ((int)$existing['status'] !== 0) ws_fail('Shift is already active.', 409);
            $db->prepare('UPDATE work_shifts SET status = 1 WHERE id = ? AND branch_id = ?')->execute([$record, $branch]);
            $after = ['id' => $record, 'status' => 1];
            $message = 'Work Shift restored successfully.';
        } else {
            if ($usage['history'] > 0) ws_fail('This shift has duty history and cannot be permanently deleted. Deactivate it instead.', 409);
            $db->prepare('DELETE FROM work_shifts WHERE id = ? AND branch_id = ?')->execute([$record, $branch]);
            $after = ['id' => $record, 'deleted' => true];
            $message = 'Unused Work Shift deleted successfully.';
        }
    }
    $db->commit();
    try {
        audit_log($actor, $requiredAction, [
            'company_id' => $company, 'branch_id' => $branch,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $record, 'old_data' => $before, 'new_data' => $after,
        ]);
    } catch (Throwable $auditError) {
        error_log('Work Shift audit: ' . $auditError->getMessage());
    }
    json_success($message, ['id' => $record]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 500) {
        json_error($e->getMessage(), (int)$e->getCode());
    }
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
        json_error('This shift name already exists in your branch, or the shift is linked to an existing duty.', 409);
    }
    error_log('Work Shift POST: ' . $e->getMessage());
    json_error('Unable to save Work Shift. Check the PHP error log.', 500);
}
