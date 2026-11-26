<?php
/** Fuel Station ERP | Set Opening Balance > Cash Balance.
 * Stores ONE initial physical cash baseline per branch.
 * Does not create a sale, receipt, expense, transfer, or bank deposit.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function ocb_fail(string $message, int $status = 422): never {
    throw new RuntimeException($message, $status);
}

function ocb_scope(PDO $db, array $user, bool $lock = false): array {
    if ((int)($user['role_type'] ?? 0) === 2) {
        ocb_fail('A business branch login is required.', 403);
    }
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1) ocb_fail('No branch is assigned to this login.', 403);
    $sql = 'SELECT b.id,b.company_id FROM branches b
            JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1';
    if ($lock) $sql .= ' FOR UPDATE';
    $stmt = $db->prepare($sql);
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) ocb_fail('Your branch or company is inactive.', 403);
    return [(int)$row['id'], (int)$row['company_id']];
}

function ocb_date(mixed $value): string {
    if (!is_string($value)) ocb_fail('Select a valid opening date.');
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$parsed || $parsed->format('Y-m-d') !== $value ||
        $value < '2000-01-01' || $value > date('Y-m-d')) {
        ocb_fail('Choose a valid opening date not later than today.');
    }
    return $value;
}

/** Exact non-negative DECIMAL(18,2) amount; never convert money via float. */
function ocb_amount(mixed $value): string {
    if (!is_string($value) && !is_int($value)) ocb_fail('Enter a valid opening amount.');
    $raw = trim((string)$value);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,2})?$/D', $raw)) {
        ocb_fail('Amount must be non-negative, with at most 16 digits and two decimals.');
    }
    [$int, $frac] = array_pad(explode('.', $raw, 2), 2, '');
    return $int . '.' . str_pad($frac, 2, '0');
}

function ocb_record(PDO $db, int $branch, bool $lock = false): ?array {
    $stmt = $db->prepare('SELECT balance_date, amount, updated_at FROM cash_opening_balances
                          WHERE branch_id=?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$branch]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    return [
        'balance_date' => (string)$row['balance_date'],
        'amount' => (string)$row['amount'],
        'updated_at' => (string)$row['updated_at'],
    ];
}

function ocb_revision(int $branch, ?array $record): string {
    return hash('sha256', json_encode([
        'branch' => $branch,
        'date' => $record['balance_date'] ?? null,
        'amount' => $record['amount'] ?? null,
    ], JSON_THROW_ON_ERROR));
}

function ocb_locked_day(PDO $db, int $branch, string $earlierBaselineDate): bool {
    // Changing the baseline after a closed business day would silently restate
    // a finalized cash position. Do not allow it through this configuration page.
    $stmt = $db->prepare('SELECT 1 FROM operational_days od
        JOIN day_closings dc ON dc.operational_day_id=od.id
        WHERE od.branch_id=? AND od.business_date>? AND dc.status=1 LIMIT 1');
    $stmt->execute([$branch, $earlierBaselineDate]);
    return $stmt->fetchColumn() !== false;
}

$method = request_method();
if ($method === 'GET') {
    $access = require_permission('opening-cash-balance.php', ACTION_VIEW);
    try {
        $db = db();
        [$branch] = ocb_scope($db, $access['user']);
        $row = ocb_record($db, $branch);
        json_success('Cash opening balance loaded.', [
            'opening' => $row,
            'today' => date('Y-m-d'),
            'revision' => ocb_revision($branch, $row),
            'allowed_actions' => $access['actions'],
        ]);
    } catch (RuntimeException $ex) {
        json_error($ex->getMessage(), $ex->getCode() ?: 422);
    }
}

if ($method !== 'POST') json_error('Method not allowed.', 405);
$access = require_permission('opening-cash-balance.php', ACTION_UPDATE);
$data = request_data();
if (($data['operation'] ?? '') !== 'save') json_error('Unknown cash opening operation.', 422);
$sentRevision = $data['revision'] ?? null;
if (!is_string($sentRevision) || !preg_match('/^[a-f0-9]{64}$/D', $sentRevision)) {
    json_error('Refresh the opening balance before saving.', 409);
}
try {
    $date = ocb_date($data['date'] ?? null);
    $amount = ocb_amount($data['amount'] ?? null);
} catch (RuntimeException $ex) {
    json_error($ex->getMessage(), $ex->getCode() ?: 422);
}

$db = db();
try {
    $db->beginTransaction();
    [$branch, $company] = ocb_scope($db, $access['user'], true);
    $old = ocb_record($db, $branch, true);
    if (!hash_equals(ocb_revision($branch, $old), $sentRevision)) {
        ocb_fail('Opening cash balance has changed. Refresh before saving.', 409);
    }
    if ($old && $old['balance_date'] === $date && $old['amount'] === $amount) {
        $db->commit();
        json_success('No opening cash balance changes.', [
            'opening' => $old,
            'revision' => ocb_revision($branch, $old),
        ]);
    }
    $earlier = $old ? min($old['balance_date'], $date) : $date;
    if (ocb_locked_day($db, $branch, $earlier)) {
        ocb_fail('A business day after this opening date has already been finalized. Reopen it through the approved day-closing workflow before changing the baseline.', 409);
    }

    $stmt = $db->prepare('INSERT INTO cash_opening_balances
        (branch_id,balance_date,amount,updated_by)
        VALUES(?,?,?,?)
        ON DUPLICATE KEY UPDATE balance_date=VALUES(balance_date),
            amount=VALUES(amount),updated_by=VALUES(updated_by),updated_at=NOW()');
    $stmt->execute([$branch, $date, $amount, (int)$access['user']['id']]);
    $new = ['balance_date' => $date, 'amount' => $amount];
    audit_log((int)$access['user']['id'], ACTION_UPDATE, [
        'company_id' => $company,
        'branch_id' => $branch,
        'menu_id' => (int)$access['menu']['id'],
        'old_data' => ['opening_cash' => $old],
        'new_data' => ['opening_cash' => $new],
    ]);
    $db->commit();
    json_success('Cash opening balance updated successfully.', [
        'opening' => $new,
        'revision' => ocb_revision($branch, $new),
    ]);
} catch (Throwable $ex) {
    if ($db->inTransaction()) $db->rollBack();
    if ($ex instanceof RuntimeException) {
        json_error($ex->getMessage(), $ex->getCode() ?: 422);
    }
    throw $ex;
}
