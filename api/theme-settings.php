<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function theme_branch_scope(array $user, array $data = [])
{
    if ((int) $user['role_type'] !== 2) {
        return positive_id($user['branch_id'], 'branch_id');
    }

    // Default is always the authenticated user's CURRENT database branch.
    // Platform admins may explicitly select another branch for administration.
    $value = array_key_exists('branch_id', $data)
        ? $data['branch_id']
        : (array_key_exists('branch_id', $_GET)
            ? $_GET['branch_id']
            : ($user['branch_id'] ?? null));

    if ($value === null || $value === '' || (int) $value === 0) {
        return null;
    }

    $branchId = positive_id($value, 'branch_id');

    $stmt = db()->prepare(
        'SELECT b.id
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :id
           AND b.status = 1
           AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':id' => $branchId]);

    if (!$stmt->fetch()) {
        json_error('Active branch was not found.', 404);
    }

    return $branchId;
}

function theme_scope_metadata(array $user, $branchId): array
{
    $branches = [];
    $branchName = null;
    $companyName = null;

    if ((int) $user['role_type'] === 2) {
        $branches = db()->query(
            'SELECT b.id, b.branch_name, b.branch_code, c.company_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             WHERE b.status = 1
               AND c.status = 1
             ORDER BY c.company_name, b.branch_name'
        )->fetchAll();
    }

    if ($branchId !== null) {
        $stmt = db()->prepare(
            'SELECT b.branch_name, c.company_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             WHERE b.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $branchId]);
        $row = $stmt->fetch();

        if ($row) {
            $branchName = $row['branch_name'];
            $companyName = $row['company_name'];
        }
    }

    return [
        'branch_id' => $branchId,
        'scope' => $branchId === null ? 'Platform Default' : 'Branch',
        'branch_name' => $branchName,
        'company_name' => $companyName,
        'branches' => $branches,
    ];
}

function theme_response_payload(array $user, $branchId, bool $canUpdate): array
{
    $loaded = theme_load($branchId);

    return array_merge(
        theme_scope_metadata($user, $branchId),
        [
            'can_update' => $canUpdate,
            'theme_color' => $loaded['theme_color'],
            'source' => $loaded['source'],
            'preset' => 'single',
            'preset_source' => $loaded['source'],
            'presets' => [],
            'values' => $loaded['values'],
            'sources' => $loaded['sources'],
            'css_variables' => $loaded['css_variables'],
            'fields' => theme_fields_payload($loaded),
        ]
    );
}

$method = request_method();

if ($method === 'GET') {
    $user = require_user();
    $branchId = theme_branch_scope($user);

    $canUpdate = false;

    $menuStmt = db()->prepare(
        'SELECT *
         FROM menus
         WHERE menu_path = :path
           AND status = 1
         LIMIT 1'
    );
    $menuStmt->execute([':path' => 'theme-settings.php']);
    $settingsMenu = $menuStmt->fetch();

    if ($settingsMenu) {
        $actions = effective_actions_for_menu($user, $settingsMenu);
        $canUpdate = in_array(ACTION_MANAGE_THEME, $actions, true);
    }

    json_success(
        'Theme loaded.',
        theme_response_payload($user, $branchId, $canUpdate)
    );
}

if ($method === 'PUT' || $method === 'POST') {
    $access = require_permission('theme-settings.php', ACTION_MANAGE_THEME);
    $user = $access['user'];
    $data = request_data();
    $branchId = theme_branch_scope($user, $data);
    $isReset = !empty($data['reset']) || (($data['action'] ?? '') === 'reset');

    try {
        db()->beginTransaction();

        if ($isReset) {
            theme_reset_scope((int) $user['id'], $branchId);
            $savedColor = null;
        } else {
            $savedColor = theme_save_color(
                (string) ($data['theme_color'] ?? ''),
                (int) $user['id'],
                $branchId
            );
        }

        audit_log((int) $user['id'], ACTION_MANAGE_THEME, [
            'company_id' => $user['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'new_data' => $isReset
                ? ['theme_reset' => true]
                : ['theme_color' => $savedColor],
        ]);

        db()->commit();
    } catch (Throwable $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }

        if ($exception instanceof InvalidArgumentException) {
            json_error($exception->getMessage(), 422);
        }

        error_log('Theme save failed: ' . $exception->getMessage());
        json_error('Unable to save theme settings.', 500);
    }

    json_success(
        $isReset
            ? ($branchId === null
                ? 'Platform theme color reset to the CSS default.'
                : 'Branch theme color removed. Platform theme is now inherited.')
            : 'Theme color saved successfully.',
        theme_response_payload($user, $branchId, true)
    );
}

json_error('Method not allowed.', 405);
