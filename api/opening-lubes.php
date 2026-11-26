<?php
/** Fuel Station ERP | Settings > Set Opening Balance > Lubes.
 * Reuses lube_report_openings as a dated Bunk/Table stock-report baseline.
 * Does NOT post inventory movements or alter lube_location_stock.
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
    $stmt = $db->prepare('SELECT p.id,p.name,p.sku,p.unit,o.quantity AS saved_quantity
        FROM lube_products AS p
        LEFT JOIN lube_report_openings AS o ON o.branch_id=? AND o.product_id=p.id
          AND o.location_type=? AND o.opening_date=?
        WHERE p.company_id=? AND p.status=1
        ORDER BY p.display_order,p.name,p.id');
    $stmt->execute([$branch, OLUBE_LOCATION, $date, $company]);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
            'id' => (int)$r['id'],
            'ref' => encryptReference('lube-product', (int)$r['id']),
            'name' => (string)$r['name'],
            'sku' => (string)$r['sku'],
            'unit' => (string)$r['unit'],
            'quantity' => $r['saved_quantity'] === null ? null : (string)$r['saved_quantity'],
        ];
    }
    return $rows;
}
function olube_revision(array $rows, string $date): string {
    $values = [$date];
    foreach ($rows as $row) $values[] = [$row['id'], $row['name'], $row['quantity']];
    return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
function olube_error(Throwable $ex, string $context): never {
    if ($ex instanceof RuntimeException && $ex->getCode() >= 400 && $ex->getCode() < 500) {
        json_error($ex->getMessage(), (int)$ex->getCode());
    }
    if ($ex instanceof PDOException && in_array((string)$ex->getCode(), ['42S02', '42S22'], true)) {
        json_error('Lubes opening stock schema is missing or outdated. Check the existing lube_report_openings table.', 409);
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
        if ($byId[$id]['quantity'] !== null && $byId[$id]['quantity'] === $quantity) continue;
        $changes[$id] = ['old' => $byId[$id]['quantity'], 'new' => $quantity];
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
    foreach ($changes as $id => $change) {
        $save->execute([$branch, $id, OLUBE_LOCATION, $date, $change['new'], $userId, $userId]);
        $oldLog[] = ['product_id' => $id, 'quantity' => $change['old']];
        $newLog[] = ['product_id' => $id, 'quantity' => $change['new']];
    }
    audit_log($userId, ACTION_UPDATE, [
        'company_id' => $company,
        'branch_id' => $branch,
        'menu_id' => (int)$access['menu']['id'],
        'old_data' => ['date' => $date, 'location' => OLUBE_LOCATION, 'opening_quantities' => $oldLog],
        'new_data' => ['date' => $date, 'location' => OLUBE_LOCATION, 'opening_quantities' => $newLog],
    ]);
    $db->commit();
    json_success(count($changes).' lube opening quantity(s) updated.', [
        'updated' => count($changes), 'date' => $date, 'report_only' => true,
    ]);
} catch (Throwable $ex) {
    if ($db->inTransaction()) $db->rollBack();
    olube_error($ex, 'Lubes opening save');
}
