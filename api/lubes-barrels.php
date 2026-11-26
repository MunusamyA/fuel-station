<?php
/** Fuel Station ERP | Settings -> Lubes Barrels.
 * Multiple named barrel-to-lubricant mappings, scoped to the logged-in branch.
 * Existing app_settings only: no new tables, quantities, or stock postings.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const LBM_SETTING = 'lubes_barrels_mapping_v1';
const LBM_MAX_ITEMS = 100;

function lbm_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}
function lbm_scope(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) lbm_fail('A branch login is required.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) lbm_fail('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) lbm_fail('The branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
function lbm_products(PDO $db, int $company): array
{
    $stmt = $db->prepare('SELECT id,name,sku FROM lube_products
                          WHERE company_id=? AND status=1 AND product_type=1 ORDER BY display_order,name,id');
    $stmt->execute([$company]);
    return array_map(static fn(array $p): array => [
        'id'=>(int)$p['id'], 'name'=>(string)$p['name'], 'sku'=>(string)$p['sku']
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
}
function lbm_length(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : preg_match_all('/./us', $text);
}
function lbm_lower(string $text): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}
function lbm_name(mixed $raw): string
{
    if (!is_string($raw)) lbm_fail('Enter a barrel name.');
    $name = preg_replace('/\s+/u', ' ', trim($raw));
    if (!is_string($name) || $name === '' || lbm_length($name) > 80 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
        lbm_fail('Barrel name must contain 1–80 valid characters.');
    }
    return $name;
}
function lbm_int(mixed $input, string $label): int
{
    $value = filter_var($input, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($value === false) lbm_fail('Select a valid '.$label.'.');
    return (int)$value;
}
/**
 * Read v2 records, or translate EVERY v1 barrel mapping in memory.
 * Existing settings stay untouched until a successful save, edit or remove.
 */
function lbm_state(PDO $db, int $branch, int $company): array
{
    $s = $db->prepare('SELECT setting_value FROM app_settings WHERE branch_id=? AND setting_key=? LIMIT 1');
    $s->execute([$branch,LBM_SETTING]);
    $raw = $s->fetchColumn();
    if ($raw === false) return ['version'=>2,'revision'=>0,'items'=>[]];
    $old = json_decode((string)$raw, true);
    if (!is_array($old) || !is_int($old['revision'] ?? null) || $old['revision'] < 0) {
        lbm_fail('Saved Lubes Barrels settings are invalid. Nothing was changed.', 500);
    }
    $items = [];
    if (($old['version'] ?? null) === 2 && is_array($old['items'] ?? null)) {
        $items = $old['items'];
    } elseif (($old['version'] ?? null) === 1 && is_array($old['map'] ?? null)) {
        $names = [];
        $ids = [];
        foreach ($old['map'] as $key => $productId) {
            if (ctype_digit((string)$key) && (int)$key > 0) $ids[] = (int)$key;
        }
        if ($ids) {
            $q = $db->prepare('SELECT id,name FROM fuel_types WHERE company_id=? AND id=? LIMIT 1');
            foreach (array_unique($ids) as $id) {
                $q->execute([$company,$id]);
                $row = $q->fetch(PDO::FETCH_ASSOC);
                if ($row) $names[$id] = (string)$row['name'];
            }
        }
        foreach ($old['map'] as $key=>$productId) {
            if (filter_var($productId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) === false) {
                lbm_fail('Old Lubes Barrels settings contain an invalid product ID.', 500);
            }
            if ((string)$key === 'lubes_barrel') {
                $id = 'lubes_barrel'; $name = 'Lubes Barrel';
            } elseif (ctype_digit((string)$key) && (int)$key > 0) {
                $id = 'legacy_fuel_'.(int)$key;
                $name = $names[(int)$key] ?? ('Earlier barrel '.(int)$key);
            } else {
                lbm_fail('Unrecognized old barrel mapping. Nothing was changed.', 500);
            }
            $items[] = ['id'=>$id,'name'=>$name,'product_id'=>(int)$productId];
        }
    } else {
        lbm_fail('Unrecognized Lubes Barrels settings format. Nothing was changed.', 500);
    }
    if (count($items) > LBM_MAX_ITEMS) lbm_fail('Too many saved barrel mappings.', 500);
    $seenIds = []; $seenNames = [];
    foreach ($items as &$item) {
        if (!is_array($item) || !is_string($item['id'] ?? null) ||
            !preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$item['id']) || isset($seenIds[$item['id']]) ||
            !is_string($item['name'] ?? null) || trim($item['name']) === '' ||
            lbm_length($item['name']) > 80 ||
            filter_var($item['product_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) === false) {
            lbm_fail('Saved barrel mapping is invalid. Nothing was changed.', 500);
        }
        $key = lbm_lower(trim($item['name']));
        // Old mapping might use the same name for two rows: preserve both records.
        $seenIds[$item['id']] = true;
        $seenNames[$key] = true;
        $item = ['id'=>$item['id'],'name'=>$item['name'],'product_id'=>(int)$item['product_id']];
    }
    unset($item);
    return ['version'=>2,'revision'=>$old['revision'],'items'=>array_values($items)];
}
function lbm_output(PDO $db, int $branch, int $company): array
{
    $state = lbm_state($db,$branch,$company);
    $products = lbm_products($db,$company);
    $names = array_column($products,'name','id');
    $rows = [];
    foreach ($state['items'] as $item) {
        $p = $item['product_id'];
        $rows[] = [
            'barrel_id'=>$item['id'], 'barrel_name'=>$item['name'], 'product_id'=>$p,
            'product_name'=>$names[$p] ?? 'Product not available',
            'product_available'=>isset($names[$p])
        ];
    }
    return ['mappings'=>$rows,'products'=>$products,'revision'=>$state['revision']];
}

try {
    $method = request_method();
    if ($method === 'GET') {
        $access = require_permission('lubes-barrels.php',ACTION_VIEW);
        $db = db(); [$branch,$company] = lbm_scope($db,$access['user']);
        $out = lbm_output($db,$branch,$company);
        $out['allowed_actions'] = array_values(array_map('intval',$access['actions']));
        json_success('Lubes Barrels loaded.',$out);
    }
    if ($method !== 'POST') json_error('Method not allowed.',405);
    $request = request_data();
    $operation = (string)($request['operation'] ?? '');
    if (!in_array($operation,['save','remove'],true)) lbm_fail('Unknown mapping operation.');
    // This Settings module is already registered with View (1) + Update (3).
    // Adding/removing named mapping entries is a configuration update, not a new master.
    $access = require_permission('lubes-barrels.php',ACTION_UPDATE);
    $db = db(); $actor = (int)$access['user']['id'];
    $db->beginTransaction();
    try {
        [$branch,$company] = lbm_scope($db,$access['user'],true);
        $state = lbm_state($db,$branch,$company);
        $revision = filter_var($request['revision'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($revision === false || $revision !== $state['revision']) {
            lbm_fail('Barrel mappings changed in another session. Refresh and retry.',409);
        }
        $oldItems = $state['items'];
        $id = $request['barrel_id'] ?? '';
        if (!is_string($id) || ($id !== '' && !preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$id))) {
            lbm_fail('Invalid barrel mapping identifier.');
        }
        $index = null;
        foreach ($state['items'] as $i=>$row) {
            if ($row['id'] === $id) { $index=$i; break; }
        }
        if ($operation === 'remove') {
            if ($id === '' || $index === null) lbm_fail('Barrel mapping was not found.',404);
            array_splice($state['items'],$index,1);
        } else {
            $name = lbm_name($request['barrel_name'] ?? null);
            $productId = lbm_int($request['product_id'] ?? null,'lube product');
            $validate = $db->prepare('SELECT id FROM lube_products WHERE id=? AND company_id=? AND status=1 AND product_type=1 LIMIT 1');
            $validate->execute([$productId,$company]);
            if (!$validate->fetchColumn()) lbm_fail('Selected lubricant product is unavailable for your business.',409);
            $normalized = lbm_lower($name);
            foreach ($state['items'] as $i=>$existing) {
                if ($i !== $index && lbm_lower($existing['name']) === $normalized) {
                    lbm_fail('Another barrel already uses this name.',409);
                }
            }
            if ($id !== '' && $index === null) lbm_fail('Barrel mapping was not found. Refresh the page.',404);
            $record = ['id'=>$id !== '' ? $id : bin2hex(random_bytes(8)),
                       'name'=>$name,'product_id'=>$productId];
            if ($index === null) {
                if (count($state['items']) >= LBM_MAX_ITEMS) lbm_fail('Maximum 100 barrel mappings allowed.',422);
                $state['items'][] = $record;
            } else {
                $state['items'][$index] = $record;
            }
        }
        $state['revision']++;
        $encoded = json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $write = $db->prepare('INSERT INTO app_settings(branch_id,setting_key,setting_value,description,updated_by)
            VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
            description=VALUES(description),updated_by=VALUES(updated_by),updated_at=NOW()');
        $write->execute([$branch,LBM_SETTING,$encoded,'Branch-specific named lubricant barrel-to-product mappings.',$actor]);
        audit_log($actor,ACTION_UPDATE,[
            'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
            'old_data'=>['items'=>$oldItems], 'new_data'=>['operation'=>$operation,'items'=>$state['items']]
        ]);
        $db->commit();
        json_success($operation === 'remove' ? 'Barrel mapping removed.' : 'Barrel mapping saved.',
            ['revision'=>$state['revision']]);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    if ($error instanceof RuntimeException && $status >= 400 && $status < 500) {
        json_error($error->getMessage(),$status);
    }
    error_log('Lubes Barrels: '.$error->getMessage());
    json_error('Unable to load or save barrel mappings. Check the PHP error log.',500);
}
