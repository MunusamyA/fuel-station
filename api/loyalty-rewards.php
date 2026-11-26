<?php
/** Branch-only Petrol/Diesel loyalty points per litre; preserves existing redemption rules. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';
try {
    $method = request_method();
    if (!in_array($method, ['GET', 'POST'], true)) json_error('Unsupported method.', 405);
    $access = require_permission('loyalty-rewards.php', $method === 'POST' ? ACTION_UPDATE : ACTION_VIEW);
    $user = $access['user'];
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1 || (int)($user['role_type'] ?? 0) === 2) json_error('Business branch access required.', 403);
    $db = db();

    if ($method === 'POST') {
        $data = request_data();
        if (($data['operation'] ?? '') !== 'save') json_error('Unsupported operation.', 405);
        $values = [];
        foreach (['petrol_points_per_litre', 'diesel_points_per_litre'] as $field) {
            $raw = $data[$field] ?? null;
            if (!is_string($raw) && !is_numeric($raw)) json_error('Invalid reward value.', 422);
            $value = trim((string)$raw);
            if (!preg_match('/^(?:0|[1-9][0-9]{0,3})(?:\.[0-9]{1,3})?$/D', $value) || (float)$value > 1000) {
                json_error('Reward values must be 0 to 1000 points per litre, with up to three decimals.', 422);
            }
            $values[] = $value;
        }
        // Do not reset points_per_100_rupees or rupees_per_point; existing redemptions retain their rule.
        $stmt = $db->prepare('INSERT INTO loyalty_reward_settings
            (branch_id, petrol_points_per_litre, diesel_points_per_litre, updated_by)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              petrol_points_per_litre=VALUES(petrol_points_per_litre),
              diesel_points_per_litre=VALUES(diesel_points_per_litre),
              updated_by=VALUES(updated_by)');
        $stmt->execute([$branch, $values[0], $values[1], (int)$user['id']]);
        json_success('Petrol and Diesel reward values updated. Future eligible fuel purchases use these values.');
    }
    $stmt = $db->prepare('SELECT petrol_points_per_litre,diesel_points_per_litre,updated_at
                          FROM loyalty_reward_settings WHERE branch_id=? LIMIT 1');
    $stmt->execute([$branch]);
    $settings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'petrol_points_per_litre' => '0.000',
        'diesel_points_per_litre' => '0.000',
        'updated_at' => null,
    ];
    json_success('Reward values loaded.', ['settings' => $settings, 'allowed_actions' => $access['actions']]);
} catch (Throwable $e) {
    error_log('Loyalty reward settings: '.$e->getMessage());
    json_error('Unable to load or update reward settings. Check the database migration and PHP error log.', 500);
}
