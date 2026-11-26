<?php
/** Fuel Station ERP | Settings > Tank to Guns Mapping.
 * Uses the authoritative, time-effective fuel_gun_tank_mapping table.
 * No new tables/columns or duplicate mapping settings.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function tgm_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}
function tgm_scope(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) tgm_fail('A branch login is required.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) tgm_fail('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) tgm_fail('Your assigned branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
/** Preserve the display order already chosen in Settings > Gun Settings > Gun Order. */
function tgm_sort_guns(PDO $db, int $branch, array $guns): array
{
    $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key='gun_settings_order_v1' LIMIT 1");
    $stmt->execute([$branch]);
    $setting = json_decode((string)($stmt->fetchColumn() ?: '{}'), true);
    $saved = is_array($setting) && is_array($setting['guns'] ?? null) ? $setting['guns'] : [];
    $positions = [];
    foreach ($saved as $value) {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string)$value)) continue;
        $id = (int)$value;
        if (!isset($positions[$id])) $positions[$id] = count($positions);
    }
    usort($guns, static function (array $a, array $b) use ($positions): int {
        $pa = $positions[$a['id']] ?? PHP_INT_MAX;
        $pb = $positions[$b['id']] ?? PHP_INT_MAX;
        return ($pa <=> $pb) ?: ($a['id'] <=> $b['id']);
    });
    return $guns;
}
/**
 * Snapshot all authoritative records from the same branch.
 * When saving, the branch row is locked first and current mappings are locked too.
 */
function tgm_snapshot(PDO $db, int $branch, int $company, bool $lock = false): array
{
    $stmt = $db->prepare('SELECT g.id,g.gun_code,g.fuel_type_id,f.name AS fuel_name
                          FROM fuel_guns g JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=?
                          WHERE g.branch_id=? AND g.status=1 ORDER BY g.id');
    $stmt->execute([$company, $branch]);
    $guns = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $guns[] = ['id'=>(int)$r['id'], 'name'=>(string)$r['gun_code'],
                   'fuel_type_id'=>(int)$r['fuel_type_id'], 'fuel_name'=>(string)$r['fuel_name']];
    }
    $stmt = $db->prepare('SELECT t.id,t.tank_code,t.fuel_type_id,t.capacity_litres,f.name AS fuel_name
                          FROM fuel_tanks t JOIN fuel_types f ON f.id=t.fuel_type_id AND f.company_id=?
                          WHERE t.branch_id=? AND t.status=1 ORDER BY t.tank_code,t.id');
    $stmt->execute([$company, $branch]);
    $tanks = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tanks[] = ['id'=>(int)$r['id'], 'name'=>(string)$r['tank_code'],
                    'fuel_type_id'=>(int)$r['fuel_type_id'], 'fuel_name'=>(string)$r['fuel_name'],
                    'capacity_litres'=>(string)$r['capacity_litres']];
    }
    $stmt = $db->prepare('SELECT m.id,m.gun_id,m.tank_id,m.started_at
                          FROM fuel_gun_tank_mapping m
                          JOIN fuel_guns g ON g.id=m.gun_id
                          WHERE g.branch_id=? AND m.ended_at IS NULL ORDER BY m.gun_id,m.id'
                          . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$branch]);
    $mapping = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $gunId = (int)$row['gun_id'];
        if (isset($mapping[$gunId])) {
            tgm_fail('Multiple active tank mappings exist for a gun. Correct the existing history before saving new mappings.', 409);
        }
        $mapping[$gunId] = ['id'=>(int)$row['id'], 'gun_id'=>$gunId,
                            'tank_id'=>(int)$row['tank_id'], 'started_at'=>(string)$row['started_at']];
    }
    $stmt = $db->prepare('SELECT DISTINCT a.gun_id FROM gun_assignments a
                          JOIN fuel_guns g ON g.id=a.gun_id
                          WHERE g.branch_id=? AND a.status=1 AND a.ended_at IS NULL');
    $stmt->execute([$branch]);
    $activeAssignments = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $gunId) $activeAssignments[(int)$gunId] = true;
    $revision = hash('sha256', json_encode([
        'guns'=>array_map(static fn(array $r): array => [$r['id'],$r['fuel_type_id']],$guns),
        'tanks'=>array_map(static fn(array $r): array => [$r['id'],$r['fuel_type_id']],$tanks),
        'active_maps'=>array_values($mapping)
    ], JSON_THROW_ON_ERROR));
    return [tgm_sort_guns($db, $branch, $guns), $tanks, $mapping, $activeAssignments, $revision];
}
function tgm_requested(mixed $raw, array $guns, array $tanks): array
{
    if (!is_array($raw) || count($raw) > 500) tgm_fail('Invalid mapping list (maximum 500 guns).');
    $allowedGuns = [];
    foreach ($guns as $gun) $allowedGuns[$gun['id']] = $gun;
    $allowedTanks = [];
    foreach ($tanks as $tank) $allowedTanks[$tank['id']] = $tank;
    if (count($raw) !== count($guns)) tgm_fail('The gun list has changed. Refresh before saving.', 409);
    $selected = [];
    foreach ($raw as $key => $value) {
        if (!ctype_digit((string)$key)) tgm_fail('Invalid gun selection.');
        $gunId = (int)$key;
        if (!isset($allowedGuns[$gunId]) || isset($selected[$gunId])) tgm_fail('Unknown or repeated gun. Refresh this page.', 409);
        if ($value === '' || $value === null) {
            $selected[$gunId] = null;
            continue;
        }
        $tankId = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($tankId === false || !isset($allowedTanks[(int)$tankId])) {
            tgm_fail('Selected tank is inactive or belongs to another branch. Refresh this page.', 409);
        }
        if ($allowedGuns[$gunId]['fuel_type_id'] !== $allowedTanks[(int)$tankId]['fuel_type_id']) {
            tgm_fail('Gun '.$allowedGuns[$gunId]['name'].' must be linked to a tank with the same fuel type.', 422);
        }
        $selected[$gunId] = (int)$tankId;
    }
    return $selected;
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('tank-to-guns-mapping.php', ACTION_VIEW);
    try {
        $db = db();
        [$branch,$company] = tgm_scope($db, $access['user']);
        [$guns,$tanks,$mapping,$assignments,$revision] = tgm_snapshot($db, $branch, $company);
        foreach ($guns as &$gun) {
            $gun['tank_id'] = $mapping[$gun['id']]['tank_id'] ?? null;
            $gun['assignment_active'] = isset($assignments[$gun['id']]);
        }
        unset($gun);
        json_success('Tank to Guns Mapping loaded.', [
            'guns'=>$guns, 'tanks'=>$tanks, 'revision'=>$revision,
            'allowed_actions'=>array_values(array_map('intval', $access['actions']))
        ]);
    } catch (Throwable $e) {
        if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 600) {
            json_error($e->getMessage(), (int)$e->getCode());
        }
        error_log('Tank to Guns Mapping read: '.$e->getMessage());
        json_error('Unable to load tank mappings. Check the PHP error log.', 500);
    }
}
if ($method !== 'POST') json_error('Method not allowed.', 405);
$payload = request_data();
if (($payload['operation'] ?? '') !== 'save_mapping') json_error('Unknown mapping action.', 422);
$access = require_permission('tank-to-guns-mapping.php', ACTION_UPDATE);
$db = db();
try {
    $db->beginTransaction();
    [$branch,$company] = tgm_scope($db, $access['user'], true);
    [$guns,$tanks,$current,$assignments,$revision] = tgm_snapshot($db, $branch, $company, true);
    if (!is_string($payload['revision'] ?? null) ||
        !hash_equals($revision, $payload['revision'])) {
        tgm_fail('Tank or gun mappings changed since you opened this page. Refresh and try again.', 409);
    }
    $selection = tgm_requested($payload['mapping'] ?? null, $guns, $tanks);
    $changes = [];
    foreach ($guns as $gun) {
        $gunId = $gun['id'];
        $before = $current[$gunId]['tank_id'] ?? null;
        $after = $selection[$gunId];
        if ($before === $after) continue;
        if (isset($assignments[$gunId])) {
            tgm_fail('Gun '.$gun['name'].' has an active employee shift assignment. Close or hand over that assignment before remapping.', 409);
        }
        $changes[] = ['gun_id'=>$gunId, 'gun_name'=>$gun['name'],
                      'old_tank_id'=>$before, 'new_tank_id'=>$after];
    }
    if (!$changes) {
        $db->commit();
        json_success('No tank mapping changes to save.', ['updated'=>0]);
    }
    $stamp = (string)$db->query('SELECT NOW()')->fetchColumn();
    $close = $db->prepare('UPDATE fuel_gun_tank_mapping SET ended_at=? WHERE id=? AND ended_at IS NULL');
    $insert = $db->prepare('INSERT INTO fuel_gun_tank_mapping(gun_id,tank_id,started_at,ended_at) VALUES(?,?,?,NULL)');
    foreach ($changes as $change) {
        $old = $current[$change['gun_id']] ?? null;
        if ($old !== null) {
            if ($old['started_at'] >= $stamp) {
                tgm_fail('A tank mapping was created during this second. Refresh and retry after the time advances.', 409);
            }
            $close->execute([$stamp, $old['id']]);
            if ($close->rowCount() !== 1) tgm_fail('A tank mapping changed during save. Refresh the page.', 409);
        }
        if ($change['new_tank_id'] !== null) {
            $insert->execute([$change['gun_id'], $change['new_tank_id'], $stamp]);
        }
    }
    audit_log((int)$access['user']['id'], ACTION_UPDATE, [
        'company_id'=>$company, 'branch_id'=>$branch,
        'menu_id'=>(int)$access['menu']['id'],
        'old_data'=>['operation'=>'save_mapping', 'changes'=>$changes],
        'new_data'=>['operation'=>'save_mapping', 'updated'=>count($changes)]
    ]);
    $db->commit();
    json_success(count($changes).' gun-to-tank mapping(s) saved.', ['updated'=>count($changes)]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 600) {
        json_error($e->getMessage(), (int)$e->getCode());
    }
    error_log('Tank to Guns Mapping: '.$e->getMessage());
    json_error('Unable to save tank mappings. Check the PHP error log.', 500);
}
