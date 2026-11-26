<?php
/** Fuel Station ERP | Settings > Office Expenses > Office Expense Types.
 * Category master only. Actual posted expenses remain in the existing expenses table.
 * Reuses app_settings for small branch-local master data: no new business tables/columns.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const BOE_KEY = 'office_expense_types_v1';
const BOE_LIMIT = 300;

function boe_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}
function boe_scope(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) boe_fail('A business branch login is required.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) boe_fail('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id,b.company_id FROM branches b
            JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock ? ' FOR UPDATE' : '');
    $q = $db->prepare($sql);
    $q->execute([$branch]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) boe_fail('Your branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
function boe_name(mixed $value): string
{
    if (!is_string($value)) boe_fail('Enter a valid expense name.');
    $name = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    if ($name === '' || mb_strlen($name, 'UTF-8') > 120 ||
        preg_match('/[\x00-\x1f\x7f]/u', $name)) {
        boe_fail('Expense name must be 1–120 characters without control characters.');
    }
    return $name;
}
function boe_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) boe_fail('Invalid office expense type ID.');
    return (int)$id;
}
function boe_key(string $name): string
{
    return mb_strtolower($name, 'UTF-8');
}
function boe_data(PDO $db, int $branch): array
{
    $q = $db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $q->execute([$branch, BOE_KEY]);
    $value = $q->fetchColumn();
    if ($value === false) return ['version'=>1,'revision'=>0,'next_id'=>1,'types'=>[]];
    $data = json_decode((string)$value, true);
    if (!is_array($data) || !is_array($data['types'] ?? null) ||
        !is_int($data['revision'] ?? null) || !is_int($data['next_id'] ?? null)) {
        boe_fail('Stored Office Expenses configuration is invalid; no data was changed.', 500);
    }
    $types = [];
    $seenIds = [];
    foreach ($data['types'] as $r) {
        if (!is_array($r) || !is_int($r['id'] ?? null) || ($r['id'] ?? 0) < 1 ||
            !is_string($r['name'] ?? null) || isset($seenIds[$r['id']])) {
            boe_fail('Stored Office Expense Types contain an invalid record.', 500);
        }
        $seenIds[$r['id']] = true;
        $types[] = ['id'=>(int)$r['id'], 'name'=>(string)$r['name']];
    }
    return ['version'=>1, 'revision'=>$data['revision'], 'next_id'=>$data['next_id'], 'types'=>$types];
}
function boe_write(PDO $db, int $branch, int $userId, array $data): void
{
    $sql = 'INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
            VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE
            setting_value=VALUES(setting_value),description=VALUES(description),
            updated_by=VALUES(updated_by),updated_at=NOW()';
    $stmt = $db->prepare($sql);
    $stmt->execute([
        $branch, BOE_KEY, json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
        'Office expense type names for the branch; not expense transactions.', $userId
    ]);
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('office-expenses.php', ACTION_VIEW);
    $db = db();
    [$branch] = boe_scope($db, $access['user']);
    $data = boe_data($db, $branch);
    json_success('Office expense types loaded.', [
        'items'=>$data['types'], 'revision'=>$data['revision'],
        'allowed_actions'=>array_values(array_map('intval', $access['actions']))
    ]);
}
if ($method !== 'POST') json_error('Method not allowed.', 405);
$payload = request_data();
$op = (string)($payload['operation'] ?? '');
$action = match ($op) {
    'create'=>ACTION_CREATE, 'update'=>ACTION_UPDATE, 'delete'=>ACTION_DELETE, default=>0
};
if (!$action) json_error('Unknown Office Expense action.', 422);
$access = require_permission('office-expenses.php', $action);
$db = db();
try {
    $db->beginTransaction();
    // Lock the branch record so simultaneous writes to the same JSON list are serialized.
    [$branch,$company] = boe_scope($db, $access['user'], true);
    $data = boe_data($db, $branch);
    $revision = filter_var($payload['revision'] ?? null, FILTER_VALIDATE_INT);
    if ($revision === false || (int)$revision !== $data['revision']) {
        boe_fail('The expense list changed. Refresh the page and try again.', 409);
    }
    $before = $data['types'];
    $recordId = null;
    if ($op === 'create') {
        $name = boe_name($payload['name'] ?? null);
        if (count($data['types']) >= BOE_LIMIT) boe_fail('Maximum of 300 office expense types reached.');
        foreach ($data['types'] as $r) if (boe_key($r['name']) === boe_key($name)) {
            boe_fail('This office expense name already exists.', 409);
        }
        $recordId = $data['next_id'];
        $data['next_id']++;
        $data['types'][] = ['id'=>$recordId,'name'=>$name];
        $message = 'Office expense type added.';
    } else {
        $recordId = boe_id($payload['id'] ?? null);
        $index = null;
        foreach ($data['types'] as $i=>$r) if ($r['id'] === $recordId) {$index=$i;break;}
        if ($index === null) boe_fail('Office expense type was not found. Refresh and retry.', 404);
        if ($op === 'update') {
            $name = boe_name($payload['name'] ?? null);
            foreach ($data['types'] as $i=>$r) if ($i !== $index && boe_key($r['name']) === boe_key($name)) {
                boe_fail('This office expense name already exists.', 409);
            }
            $data['types'][$index]['name'] = $name;
            $message = 'Office expense type updated.';
        } else {
            // Only deletes a configurable master name, not actual expense transactions.
            array_splice($data['types'], $index, 1);
            $message = 'Office expense type deleted. Existing expense transactions are unchanged.';
        }
    }
    $data['revision']++;
    boe_write($db, $branch, (int)$access['user']['id'], $data);
    audit_log((int)$access['user']['id'], $action, [
        'company_id'=>$company, 'branch_id'=>$branch,
        'menu_id'=>(int)$access['menu']['id'], 'record_id'=>$recordId,
        'old_data'=>['types'=>$before], 'new_data'=>['types'=>$data['types']]
    ]);
    $db->commit();
    json_success($message, ['revision'=>$data['revision']]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 500) {
        json_error($e->getMessage(), (int)$e->getCode());
    }
    error_log('Office Expense Master: '.$e->getMessage());
    json_error('Could not save Office Expense Types. Check the PHP error log.', 500);
}
