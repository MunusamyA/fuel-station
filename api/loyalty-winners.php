<?php
/** Fuel Station ERP | Lucky Draw Results (read-only; branch scoped). */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function lw_valid_date(mixed $input, string $field): string
{
    if (!is_string($input) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $input)) {
        throw new RuntimeException('Choose a valid ' . $field . '.', 422);
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
    if (!$date || $date->format('Y-m-d') !== $input) {
        throw new RuntimeException('Choose a valid ' . $field . '.', 422);
    }
    return $input;
}

try {
    if (request_method() !== 'GET') {
        throw new RuntimeException('Only GET requests are supported.', 405);
    }
    $access = require_permission('loyalty-winners.php', ACTION_VIEW);
    $user = $access['user'];
    if ((int)($user['role_type'] ?? 0) === 2) {
        throw new RuntimeException('This page requires a business login.', 403);
    }
    $branch = (int)($user['branch_id'] ?? 0);
    $company = (int)($user['company_id'] ?? 0);
    if ($branch < 1 || $company < 1) {
        throw new RuntimeException('No active business branch is assigned.', 403);
    }
    if (($_GET['view'] ?? 'list') !== 'list') {
        throw new RuntimeException('Unsupported request.', 404);
    }
    $start = lw_valid_date($_GET['from'] ?? null, 'start date');
    $end = lw_valid_date($_GET['to'] ?? null, 'end date');
    if ($start > $end) {
        throw new RuntimeException('Start Date cannot be after End Date.', 422);
    }
    $endExclusive = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');

    $db = db();
    // The draw results are historical snapshots. Never recalculate or pick new winners here.
    $sql = 'SELECT r.draw_code, r.drawn_at, r.winner_name_at_draw AS customer_name,
                   r.winner_mobile_at_draw AS mobile, r.points_at_draw,
                   r.prize_name, r.status
            FROM loyalty_draw_results r
            JOIN loyalty_customers c
              ON c.id = r.loyalty_customer_id AND c.branch_id = r.branch_id
            WHERE r.branch_id = ? AND r.drawn_at >= ? AND r.drawn_at < ?
            ORDER BY r.drawn_at DESC, r.id DESC LIMIT 2001';
    $q = $db->prepare($sql);
    $q->execute([$branch, $start . ' 00:00:00', $endExclusive . ' 00:00:00']);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) > 2000) {
        throw new RuntimeException('More than 2,000 results found. Choose a shorter date range.', 422);
    }
    foreach ($rows as &$row) {
        $row['status'] = (int)$row['status'];
        $row['points_at_draw'] = (int)$row['points_at_draw'];
    }
    unset($row);
    json_success('Lucky Draw Results loaded.', [
        'rows' => $rows,
        'total' => count($rows),
        'from' => $start,
        'to' => $end,
        'allowed_actions' => $access['actions'],
    ]);
} catch (Throwable $e) {
    if ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 500) {
        json_error($e->getMessage(), (int)$e->getCode());
    }
    error_log('Loyalty Winners API: ' . $e->getMessage());
    json_error('Could not load Lucky Draw Results. Check the PHP error log.', 500);
}
