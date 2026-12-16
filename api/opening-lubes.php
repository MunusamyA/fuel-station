<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Lubes.
 * Sets a dated end-of-day Bunk/Table baseline and synchronizes physical stock
 * using an audited adjustment. Existing purchases/sales are not rewritten.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const OLUBE_LOCATION = 2; // Existing lube-report convention: 1=Godown, 2=Bunk/Table.

function olube_fail(string $message, int $status = 422): never {
    throw new RuntimeException($message, $status);
}
function olube_date(mixed $value): string {
    if (!is_string($value)) olube_fail('Select an opening balance date.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || $value < '2000-01-01' || $value > date('Y-m-d')) {
        olube_fail('Choose a valid opening date not later than today.');
    }
    return $value;
}
function olube_quantity(mixed $value): string {
    if (!is_string($value) && !is_int($value)) olube_fail('Enter a valid lube opening quantity.');
    $text = trim((string)$value);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,10})(?:\.[0-9]{1,3})?$/D', $text)) {
        olube_fail('Opening quantity must be zero or positive, with up to 3 decimal places.');
    }
    // DECIMAL(14,3) supports 11 whole-number digits.
    $parts = explode('.', $text, 2);
    return $parts[0] . '.' . str_pad($parts[1] ?? '', 3, '0');
}
function olube_scope(PDO $db, array $user, bool $lock = false): array {
    if ((int)($user['role_type'] ?? 0) === 2) olube_fail('A business branch login is required.', 403);
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) olube_fail('No branch is assigned to your login.', 403);
    $sql = 'SELECT b.id, b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) olube_fail('Your branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}
function olube_rows(PDO $db, int $branch, int $company, string $date): array {
    $stmt = $db->prepare('SELECT p.id,p.name,p.sku,p.unit,o.quantity AS saved_quantity, COALESCE(ls.quantity,0) AS live_quantity
        FROM lube_products AS p
        LEFT JOIN lube_report_openings AS o ON o.branch_id=? AND o.product_id=p.id
          AND o.location_type=? AND o.opening_date=?
        LEFT JOIN lube_location_stock ls ON ls.branch_id=? AND ls.product_id=p.id
          AND ls.location_type=?
        WHERE p.company_id=? AND p.status=1
        ORDER BY p.display_order,p.name,p.id');
    $stmt->execute([$branch, OLUBE_LOCATION, $date, $branch, OLUBE_LOCATION, $company]);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
            'id' => (int)$r['id'],
            'ref' => encryptReference('lube-product', (int)$r['id']),
            'name' => (string)$r['name'],
            'sku' => (string)$r['sku'],
            'unit' => (string)$r['unit'],
            'quantity' => $r['saved_quantity'] === null ? null : (string)$r['saved_quantity'],
            'live_quantity' => (string)$r['live_quantity'],
        ];
    }
    return $rows;
}
function olube_revision(array $rows, string $date): string {
    $values = [$date];
    foreach ($rows as $row) $values[] = [$row['id'], $row['name'], $row['quantity']];
    return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
/** All quantity arithmetic is exact to the stock schema's 3 decimal places. */
function olube_milli(string|int $quantity): int {
    $text = (string)$quantity;
    $negative = str_starts_with($text, '-');
    $parts = explode('.', ltrim($text, '-'), 2);
    $value = (int)$parts[0] * 1000 + (int)str_pad($parts[1] ?? '', 3, '0');
    return $negative ? -$value : $value;
}
function olube_decimal(int $milli): string {
    $n = abs($milli);
    return ($milli < 0 ? '-' : '') . intdiv($n, 1000) . '.' . str_pad((string)($n % 1000), 3, '0', STR_PAD_LEFT);
}
/** End-of-day snapshot + signed movements strictly AFTER that day. */
function olube_target(int $baseline, array $later, string $name): int {
    $qty = $baseline;
    foreach ($later as $movement) {
        $qty += olube_milli((string)$movement['quantity_delta']);
        if ($qty < 0 || $qty > 99999999999999) {
            olube_fail($name . ': opening stock would make the stock on ' . $movement['movement_date'] .
                ' invalid (' . olube_decimal($qty) . '). Check movement #' . $movement['id'] .
                ' and the opening quantity. Nothing was saved.', 409);
        }
    }
    return $qty;
}
/** Product and location locks serialize with the existing purchase/sale/transfer writers. */
function olube_sync(PDO $db, int $branch, int $company, int $id, string $name, string $date, string $opening, ?string $oldOpening, int $user): array {
    $q = $db->prepare('SELECT id FROM lube_products WHERE id=? AND company_id=? AND status=1 FOR UPDATE');
    $q->execute([$id,$company]);
    if (!$q->fetchColumn()) olube_fail($name . ': product no longer available. Refresh.',409);
    $db->prepare('INSERT IGNORE INTO lube_location_stock(branch_id,product_id,location_type,quantity,average_cost) VALUES(?,?,?,0,0)')
        ->execute([$branch,$id,OLUBE_LOCATION]);
    $q = $db->prepare('SELECT quantity,average_cost FROM lube_location_stock WHERE branch_id=? AND product_id=? AND location_type=? FOR UPDATE');
    $q->execute([$branch,$id,OLUBE_LOCATION]);
    $stock=$q->fetch(PDO::FETCH_ASSOC);
    if (!$stock) olube_fail($name . ': could not lock Bunk / Table stock.',409);
    $before=olube_milli((string)$stock['quantity']);
    $q=$db->prepare('SELECT quantity FROM lube_report_openings WHERE branch_id=? AND product_id=? AND location_type=? AND opening_date=? FOR UPDATE');
    $q->execute([$branch,$id,OLUBE_LOCATION,$date]);
    $lockedOpening=$q->fetchColumn();
    if (($lockedOpening===false ? null : (string)$lockedOpening) !== $oldOpening) {
        olube_fail($name . ': opening balance changed in another session. Refresh and retry.',409);
    }
    // A newer snapshot is authoritative. Never overwrite it by replaying an older opening.
    $q=$db->prepare('SELECT opening_date FROM lube_report_openings WHERE branch_id=? AND product_id=? AND location_type=? AND opening_date>? ORDER BY opening_date DESC LIMIT 1 FOR UPDATE');
    $q->execute([$branch,$id,OLUBE_LOCATION,$date]);
    if ($newer=$q->fetchColumn()) olube_fail($name . ': a newer opening balance exists on ' . $newer . '. Update that baseline or reconcile the stock history first.',409);
    // Legacy undated or unallocated movements cannot be replayed reliably.
    $q=$db->prepare('SELECT id FROM lube_stock_movements WHERE branch_id=? AND product_id=? AND (location_type=? OR location_type IS NULL) AND (location_type IS NULL OR movement_date IS NULL OR quantity_delta IS NULL) LIMIT 1 FOR UPDATE');
    $q->execute([$branch,$id,OLUBE_LOCATION]);
    if ($legacy=$q->fetchColumn()) olube_fail($name . ': legacy stock movement #' . $legacy . ' has missing date, location or quantity. Reconcile it before applying opening stock.',409);
    $q=$db->prepare('SELECT id,movement_date,quantity_delta,movement_type,reference_no FROM lube_stock_movements WHERE branch_id=? AND product_id=? AND location_type=? AND movement_date>? ORDER BY movement_date,id FOR UPDATE');
    $q->execute([$branch,$id,OLUBE_LOCATION,$date]);
    $later=$q->fetchAll(PDO::FETCH_ASSOC);
    $after=olube_target(olube_milli($opening),$later,$name);
    $delta=$after-$before;
    if ($delta !== 0) {
        // A physical count is an absolute observation, not an ordinary signed movement.
        // A historical adjustment must not invalidate an already recorded physical count.
        $q=$db->prepare('SELECT i.id,i.inspection_date FROM lube_stock_inspections i JOIN lube_stock_inspection_lines l ON l.inspection_id=i.id WHERE i.branch_id=? AND i.location_type=? AND l.product_id=? AND i.inspection_date>? ORDER BY i.inspection_date LIMIT 1 FOR UPDATE');
        $q->execute([$branch,OLUBE_LOCATION,$id,$date]);
        if ($count=$q->fetch(PDO::FETCH_ASSOC)) olube_fail($name . ': later physical inspection #' . $count['id'] . ' on ' . $count['inspection_date'] . '. Reconcile it before changing an earlier opening.',409);
        $q=$db->prepare('SELECT business_date FROM operational_days WHERE branch_id=? AND business_date>=? AND status=3 ORDER BY business_date LIMIT 1 FOR UPDATE');
        $q->execute([$branch,$date]);
        if ($closed=$q->fetchColumn()) olube_fail($name . ': business day ' . $closed . ' is closed. Reopen/reconcile it before changing historical stock.',409);
        $db->prepare('UPDATE lube_location_stock SET quantity=? WHERE branch_id=? AND product_id=? AND location_type=?')
            ->execute([olube_decimal($after),$branch,$id,OLUBE_LOCATION]);
        // Movement type 4 is the existing signed adjustment convention, NOT a purchase.
        // quantity_after follows the existing ledger's posting-time balance convention.
        $db->prepare('INSERT INTO lube_stock_movements(branch_id,product_id,location_type,movement_date,movement_type,reference_no,quantity_delta,quantity_after,unit_cost,notes,created_by) VALUES(?,?,?,?,4,?,?,?,?,?,?)')
            ->execute([$branch,$id,OLUBE_LOCATION,$date,'OPEN-BAL-'.$date,olube_decimal($delta),olube_decimal($after),$stock['average_cost'],'Opening balance synchronization (end of selected day; later movements preserved)',$user]);
    }
    return ['before'=>olube_decimal($before),'after'=>olube_decimal($after),'delta'=>olube_decimal($delta)];
}
function olube_error(Throwable $ex, string $context): never {
    if ($ex instanceof RuntimeException && $ex->getCode() >= 400 && $ex->getCode() < 500) {
        json_error($ex->getMessage(), (int)$ex->getCode());
    }
    if ($ex instanceof PDOException && in_array((string)$ex->getCode(), ['42S02', '42S22'], true)) {
        json_error('Lubes opening stock schema is missing or outdated. Check the existing opening, location stock, movement and inspection tables.', 409);
    }
    if ($ex instanceof PDOException && in_array((int)($ex->errorInfo[1] ?? 0), [1205,1213], true)) {
        json_error('Another stock transaction is in progress. Nothing was saved; refresh and try again.',409);
    }
    error_log($context . ': ' . $ex->getMessage());
    json_error('Unable to process Lubes Opening Balance. Check the server error log.', 500);
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('opening-lubes.php', ACTION_VIEW);
    try {
        $db = db();
        [$branch, $company] = olube_scope($db, $access['user']);
        $date = olube_date($_GET['date'] ?? date('Y-m-d', strtotime('-1 day')));
        $rows = olube_rows($db, $branch, $company, $date);
        json_success('Lubes opening quantities loaded.', [
            'date' => $date,
            'today' => date('Y-m-d'),
            'location' => 'Bunk / Table',
            'items' => $rows,
            'revision' => olube_revision($rows, $date),
            'allowed_actions' => array_values(array_map('intval', $access['actions'])),
        ]);
    } catch (Throwable $ex) { olube_error($ex, 'Lubes opening GET'); }
}
if ($method !== 'POST') json_error('Method not allowed.', 405);
$access = require_permission('opening-lubes.php', ACTION_UPDATE);
$data = request_data();
if (($data['operation'] ?? '') !== 'save') json_error('Unsupported opening-stock operation.', 422);
if (!is_array($data['items'] ?? null) || count($data['items']) > 500) {
    json_error('Submit no more than 500 lube product rows.', 422);
}
if (!is_string($data['revision'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $data['revision'])) {
    json_error('Refresh the opening quantities before saving.', 409);
}
try { $date = olube_date($data['date'] ?? null); }
catch (RuntimeException $ex) { json_error($ex->getMessage(), (int)$ex->getCode()); }

$db = db();
try {
    $db->beginTransaction();
    [$branch, $company] = olube_scope($db, $access['user'], true);
    $current = olube_rows($db, $branch, $company, $date);
    if (!hash_equals(olube_revision($current, $date), $data['revision'])) {
        olube_fail('Lube products or opening quantities have changed. Refresh and try again.', 409);
    }
    if (count($current) !== count($data['items'])) olube_fail('The product list has changed. Refresh and retry.', 409);
    $byId = [];
    foreach ($current as $row) $byId[$row['id']] = $row;
    $seen = []; $changes = [];
    foreach ($data['items'] as $item) {
        if (!is_array($item)) olube_fail('Invalid opening quantity entry.');
        try { $id = (int) decryptReference((string)($item['ref'] ?? ''), 'lube-product'); }
        catch (Throwable $ex) { olube_fail('Invalid lube product reference.', 422); }
        if ($id < 1 || !isset($byId[$id]) || isset($seen[$id])) {
            olube_fail('A product is missing, duplicated or belongs to another business.', 409);
        }
        $seen[$id] = true;
        $value = $item['quantity'] ?? null;
        if ($value === null || (is_string($value) && trim($value) === '')) continue; // Blank = preserve.
        $quantity = olube_quantity($value);
        // Even unchanged legacy report-only openings must be eligible for synchronization.
        $changes[$id] = ['old' => $byId[$id]['quantity'], 'new' => $quantity, 'name' => $byId[$id]['name']];
    }
    if ($changes === []) {
        $db->commit();
        json_success('No opening quantities changed.', ['updated' => 0]);
    }
    $save = $db->prepare('INSERT INTO lube_report_openings
        (branch_id,product_id,location_type,opening_date,quantity,created_by,updated_by)
        VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP');
    $oldLog = []; $newLog = [];
    $userId = (int)$access['user']['id'];
    ksort($changes, SORT_NUMERIC);
    $updated=0; $synced=0;
    foreach ($changes as $id => $change) {
        $result=olube_sync($db,$branch,$company,$id,$change['name'],$date,$change['new'],$change['old'],$userId);
        if ($change['old'] !== $change['new']) {
            $save->execute([$branch, $id, OLUBE_LOCATION, $date, $change['new'], $userId, $userId]);
            $updated++;
        }
        if ($result['delta'] !== '0.000') $synced++;
        if ($change['old'] !== $change['new'] || $result['delta'] !== '0.000') {
            $oldLog[] = ['product_id' => $id, 'quantity' => $change['old'], 'live_quantity' => $result['before']];
            $newLog[] = ['product_id' => $id, 'quantity' => $change['new'], 'live_quantity' => $result['after'], 'stock_delta' => $result['delta']];
        }
    }
    if ($newLog !== []) audit_log($userId, ACTION_UPDATE, [
        'company_id' => $company,
        'branch_id' => $branch,
        'menu_id' => (int)$access['menu']['id'],
        'old_data' => ['date' => $date, 'location' => OLUBE_LOCATION, 'opening_quantities' => $oldLog],
        'new_data' => ['date' => $date, 'location' => OLUBE_LOCATION, 'opening_quantities' => $newLog],
    ]);
    $db->commit();
    json_success($updated.' opening balance(s) changed; '.$synced.' Bunk / Table stock balance(s) synchronized.', [
        'updated' => $updated, 'synchronized' => $synced, 'date' => $date, 'report_only' => false,
    ]);
} catch (Throwable $ex) {
    if ($db->inTransaction()) $db->rollBack();
    olube_error($ex, 'Lubes opening save');
}
