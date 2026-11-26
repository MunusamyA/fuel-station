<?php
/** Fuel Station ERP | Settings > Margin/Benefit Setup.
 *  Saves branch-wise margins for selected fuels in the existing app_settings table.
 *  This endpoint never writes fuel/sales/stock transaction records.
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';

const FMB_SETTING_KEY = 'bunk_fuel_margins_v1';
const FMB_SELECTED_FUEL_KEY = 'bunk_fuel_ids_v1';

function fmb_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}

function fmb_scope(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        fmb_fail('Select a business branch before editing fuel margins.', 403);
    }
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) fmb_fail('No branch is assigned to this login.', 403);
    $statement = $db->prepare('SELECT b.id,b.company_id FROM branches b
        JOIN companies c ON c.id=b.company_id
        WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1'.($lock ? ' FOR UPDATE' : ''));
    $statement->execute([$branch]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$record) fmb_fail('Your company or branch is not active.', 403);
    return [(int)$record['id'], (int)$record['company_id']];
}

/** Only positive integer IDs from the branch's selected-fuel setting are valid. */
function fmb_selected_ids(PDO $db, int $branch): array
{
    $statement = $db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $statement->execute([$branch, FMB_SELECTED_FUEL_KEY]);
    $raw = $statement->fetchColumn();
    $list = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($list)) return [];
    $ids = [];
    foreach ($list as $value) {
        if (is_int($value) && $value > 0) $ids[$value] = $value;
    }
    return array_values($ids);
}

function fmb_fuels(PDO $db, int $branch, int $company): array
{
    $ids = fmb_selected_ids($db, $branch);
    if (!$ids) return [];
    $stmt = $db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND status=1');
    $stmt->execute([$company]);
    $byId = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $byId[(int)$row['id']] = ['id'=>(int)$row['id'], 'name'=>(string)$row['name']];
    }
    // Keep the same order as the selected-fuels setting, without creating a sort column.
    $fuels = [];
    foreach ($ids as $id) if (isset($byId[$id])) $fuels[] = $byId[$id];
    return $fuels;
}

function fmb_saved(PDO $db, int $branch): array
{
    $statement = $db->prepare('SELECT setting_value,updated_at FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $statement->execute([$branch, FMB_SETTING_KEY]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    $decoded = $record ? json_decode((string)$record['setting_value'], true) : null;
    if (!is_array($decoded)) $decoded = [];
    // The current version stores only user-entered amounts, indexed by fuel ID.
    $amounts = $decoded['amounts'] ?? [];
    return [
        'amounts' => is_array($amounts) ? $amounts : [],
        'updated_at' => $record ? (string)$record['updated_at'] : null,
    ];
}

/** Revision protects against submitting a form with stale fuel selections/margins. */
function fmb_revision(array $fuels, array $amounts): string
{
    $ids = array_map(static fn(array $r): int => $r['id'], $fuels);
    $values = [];
    foreach ($ids as $id) $values[(string)$id] = (string)($amounts[(string)$id] ?? '0.0000');
    return hash('sha256', json_encode(['ids'=>$ids,'amounts'=>$values], JSON_THROW_ON_ERROR));
}

/** Decimal validation uses strings, not floats, to avoid rounding of money. */
function fmb_amount(mixed $input): string
{
    if (!is_string($input) && !is_int($input)) fmb_fail('Enter a valid non-negative margin amount.');
    $text = trim((string)$input);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,4})?$/D', $text)) {
        fmb_fail('Margin amount must be between 0 and 999999.9999, with up to 4 decimal places.');
    }
    $parts = explode('.', $text, 2);
    return $parts[0].'.'.str_pad($parts[1] ?? '', 4, '0');
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('margin-benefit-setup.php', ACTION_VIEW);
    try {
        $db = db();
        [$branch, $company] = fmb_scope($db, $access['user']);
        $fuels = fmb_fuels($db, $branch, $company);
        $saved = fmb_saved($db, $branch);
        foreach ($fuels as &$fuel) {
            $fuel['margin_amount'] = (string)($saved['amounts'][(string)$fuel['id']] ?? '0.0000');
        }
        unset($fuel);
        json_success('Fuel margins loaded.', [
            'fuels' => $fuels,
            'revision' => fmb_revision($fuels, $saved['amounts']),
            'updated_at' => $saved['updated_at'],
            'allowed_actions' => array_values(array_map('intval', $access['actions'])),
        ]);
    } catch (Throwable $error) {
        if ($error instanceof RuntimeException && $error->getCode() >= 400 && $error->getCode() < 500) {
            json_error($error->getMessage(), (int)$error->getCode());
        }
        error_log('Fuel Margin load: '.$error->getMessage());
        json_error('Unable to load fuel margins. Check the PHP error log.', 500);
    }
}

if ($method !== 'POST') json_error('Method not allowed.', 405);
$access = require_permission('margin-benefit-setup.php', ACTION_UPDATE);
$data = request_data();
if (($data['operation'] ?? '') !== 'save') json_error('Unknown fuel margin operation.', 422);
if (!is_array($data['margins'] ?? null) || count($data['margins']) > 200) {
    json_error('Invalid margin rows.', 422);
}
if (!is_string($data['revision'] ?? null) || strlen($data['revision']) !== 64) {
    json_error('Refresh the page before saving fuel margins.', 409);
}

$db = db();
try {
    $db->beginTransaction();
    [$branch, $company] = fmb_scope($db, $access['user'], true);
    $fuels = fmb_fuels($db, $branch, $company);
    $saved = fmb_saved($db, $branch);
    if (!hash_equals(fmb_revision($fuels, $saved['amounts']), $data['revision'])) {
        fmb_fail('Fuel types or margins have changed. Refresh the page and try again.', 409);
    }
    if (count($data['margins']) !== count($fuels)) {
        fmb_fail('The selected fuel list has changed. Refresh the page and try again.', 409);
    }
    $allowed = [];
    foreach ($fuels as $fuel) $allowed[$fuel['id']] = true;
    $newAmounts = $saved['amounts']; // Retain de-selected fuel config if reselected later.
    $seen = [];
    foreach ($data['margins'] as $row) {
        if (!is_array($row)) fmb_fail('Invalid margin row.');
        $id = filter_var($row['fuel_type_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false || !isset($allowed[$id]) || isset($seen[$id])) {
            fmb_fail('An invalid, duplicate, or unselected fuel was submitted.', 409);
        }
        $seen[$id] = true;
        $newAmounts[(string)$id] = fmb_amount($row['margin_amount'] ?? '');
    }
    $new = ['version'=>1, 'amounts'=>$newAmounts];
    $save = $db->prepare('INSERT INTO app_settings
        (branch_id,setting_key,setting_value,description,updated_by)
        VALUES(?,?,?,?,?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
        description=VALUES(description),updated_by=VALUES(updated_by),updated_at=NOW()');
    $save->execute([
        $branch, FMB_SETTING_KEY,
        json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        'Per-fuel margin amounts configured for the branch. This is not a sales posting.',
        (int)$access['user']['id'],
    ]);
    audit_log((int)$access['user']['id'], ACTION_UPDATE, [
        'company_id'=>$company, 'branch_id'=>$branch,
        'menu_id'=>(int)$access['menu']['id'],
        'old_data'=>['amounts'=>$saved['amounts']],
        'new_data'=>['amounts'=>$newAmounts],
    ]);
    $db->commit();
    json_success('Fuel margins updated successfully.');
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    if ($error instanceof RuntimeException && $error->getCode() >= 400 && $error->getCode() < 500) {
        json_error($error->getMessage(), (int)$error->getCode());
    }
    error_log('Fuel Margin save: '.$error->getMessage());
    json_error('Unable to save fuel margins. Check the PHP error log.', 500);
}
