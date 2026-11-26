<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function validate_menu_parent($parentId, int $menuId): ?int
{
    if ($parentId === null || $parentId === '' || (int)$parentId === 0) {
        return null;
    }

    $parentId = positive_id($parentId, 'parent_id');

    if ($parentId === $menuId) {
        json_error('A menu cannot be its own parent.', 422);
    }

    $stmt = db()->prepare(
        'SELECT id, parent_id
           FROM menus
          WHERE id = :id
          LIMIT 1'
    );

    $seen = [];
    $currentId = $parentId;

    while ($currentId !== null) {
        if (isset($seen[$currentId]) || count($seen) >= 512) {
            json_error('Invalid circular menu hierarchy.', 422);
        }

        $seen[$currentId] = true;

        if ($currentId === $menuId) {
            json_error('Circular menu hierarchy is not allowed.', 422);
        }

        $stmt->execute([':id' => $currentId]);
        $current = $stmt->fetch();

        if (!$current) {
            json_error('Selected parent menu was not found.', 422);
        }

        $currentId = $current['parent_id'] === null
            ? null
            : (int)$current['parent_id'];
    }

    return $parentId;
}

/** A dashboard image is a same-origin file, never an arbitrary external URL. */
function validated_menu_image($value): ?string
{
    $path = trim((string)($value ?? ''));
    if ($path === '') {
        return null;
    }
    // Keep bundled SVG illustrations working; new uploads are raster only.
    if (strlen($path) > 255 || !preg_match(
        '~^(?:assets/img/menu/[a-z0-9][a-z0-9_-]*\.(?:png|jpe?g|webp|gif|svg)|uploads/menu-images/[a-f0-9]{32}\.(?:png|jpe?g|webp|gif))$~iD',
        $path
    )) {
        json_error('Invalid submenu image path.', 422);
    }
    return $path;
}

/** Restrict new menu images to actual raster image files, maximum 5 MB. */
function menu_image_uploaded(): bool
{
    $file = $_FILES['menu_image_file'] ?? null;
    if (!is_array($file)) return false;
    if (is_array($file['error'] ?? null)) {
        json_error('Please choose one submenu image.', 422);
    }
    return (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

function menu_image_for_save(array $data, ?string $existing = null): ?string
{
    if (menu_image_uploaded()) {
        $file = $_FILES['menu_image_file'];
        if ((int)$file['error'] !== UPLOAD_ERR_OK ||
            !is_string($file['tmp_name'] ?? null) ||
            !is_uploaded_file($file['tmp_name']) ||
            (int)($file['size'] ?? 0) <= 0 ||
            (int)$file['size'] > 5 * 1024 * 1024) {
            json_error('Choose an image smaller than 5 MB.', 422);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ||
            @getimagesize($file['tmp_name']) === false) {
            json_error('Only valid JPG, PNG, WebP and GIF images are supported.', 422);
        }
        // Existing shared upload helper generates a random, unguessable name
        // and returns a relative path (uploads/menu-images/...).
        $files = save_form_uploads('menu_image_file', 'menu-images', 1, 1);
        return validated_menu_image($files[0]['path'] ?? null);
    }
    if (!empty($data['remove_menu_image'])) return null;
    if (array_key_exists('menu_image', $data)) {
        return validated_menu_image($data['menu_image']);
    }
    return validated_menu_image($existing);
}

/** Remove a newly uploaded file if the subsequent database save fails. */
function menu_cleanup_failed_upload(?string $path): void
{
    if ($path === null || !preg_match('~^uploads/menu-images/([a-f0-9]{32}\.(?:png|jpe?g|webp|gif))$~iD', $path, $match)) return;
    $base = trim((string)env_value('UPLOAD_PATH', ''));
    if ($base === '') $base = APP_ROOT . '/uploads';
    $file = rtrim($base, '/\\') . '/menu-images/' . $match[1];
    if (is_file($file)) @unlink($file);
}

function validated_menu_actions($value): string
{
    $actions = normalize_csv_ids($value);
    $validIds = active_action_ids();

    if ($actions === [] || array_diff($actions, $validIds) !== []) {
        json_error('Select valid active menu actions.', 422);
    }

    if (!in_array(ACTION_VIEW, $actions, true)) {
        array_unshift($actions, ACTION_VIEW);
    }

    return csv_ids($actions);
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission('sidebar-list.php', ACTION_VIEW);
    require_platform_user();

    if (isset($_GET['id'])) {
        $id = positive_id($_GET['id']);

        $stmt = db()->prepare(
            'SELECT
                m.*,
                p.menu_name AS parent_name
             FROM menus m
             LEFT JOIN menus p ON p.id = m.parent_id
             WHERE m.id = :id
             LIMIT 1'
        );

        $stmt->execute([':id' => $id]);
        $menu = $stmt->fetch();

        if (!$menu) {
            json_error('Menu was not found.', 404);
        }

        json_success('Menu loaded.', [
            'menu' => $menu,
            'actions' => permission_actions_list(true),
            'action_names' => action_names(true),
        ]);
    }

    $stmt = db()->query(
        'SELECT
            m.*,
            p.menu_name AS parent_name
         FROM menus m
         LEFT JOIN menus p ON p.id = m.parent_id
         ORDER BY m.sort_order ASC, m.id ASC'
    );

    json_success('Menus loaded.', [
        'menus' => $stmt->fetchAll(),
        'actions' => permission_actions_list(true),
        'action_names' => action_names(true),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'POST') {
    $access = require_permission('sidebar-list.php', ACTION_CREATE);
    $user = require_platform_user();
    $data = request_data();

    require_fields($data, [
        'menu_name',
        'menu_path',
        'available_action_ids',
    ]);

    $parentId = validate_menu_parent(
        $data['parent_id'] ?? null,
        0
    );

    $actions = validated_menu_actions(
        $data['available_action_ids']
    );

    $pdo = db();
    $newImagePath = null;

    try {
        $pdo->beginTransaction();
        $imagePath = menu_image_for_save($data);
        if (menu_image_uploaded()) $newImagePath = $imagePath;

        $stmt = $pdo->prepare(
            'INSERT INTO menus (
                parent_id,
                menu_name,
                menu_path,
                icon,
                menu_image,
                available_action_ids,
                sort_order,
                status,
                created_at,
                updated_at
            ) VALUES (
                :parent_id,
                :menu_name,
                :menu_path,
                :icon,
                :menu_image,
                :actions,
                :sort_order,
                :status,
                NOW(),
                NOW()
            )'
        );

        $stmt->execute([
            ':parent_id' => $parentId,
            ':menu_name' => trim((string)$data['menu_name']),
            ':menu_path' => trim((string)$data['menu_path']),
            ':icon' => isset($data['icon'])
                ? trim((string)$data['icon'])
                : null,
            ':menu_image' => $imagePath,
            ':actions' => $actions,
            ':sort_order' => isset($data['sort_order'])
                ? (int)$data['sort_order']
                : 0,
            ':status' => isset($data['status'])
                ? normalize_status($data['status'])
                : 1,
        ]);

        $menuId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO role_permissions (
                role_id,
                menu_id,
                action_ids,
                status,
                created_at,
                updated_at
            ) VALUES (
                :role_id,
                :menu_id,
                :actions,
                1,
                NOW(),
                NOW()
            )
            ON DUPLICATE KEY UPDATE
                action_ids = VALUES(action_ids),
                status = 1,
                updated_at = NOW()'
        );

        $stmt->execute([
            ':role_id' => (int)$user['role_id'],
            ':menu_id' => $menuId,
            ':actions' => $actions,
        ]);

        $pdo->commit();

        audit_log(
            (int)$user['id'],
            ACTION_CREATE,
            [
                'menu_id' => (int)$access['menu']['id'],
                'record_id' => $menuId,
            ]
        );

        json_success(
            'Sidebar menu created successfully.',
            ['menu_id' => $menuId],
            201
        );

    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        menu_cleanup_failed_upload($newImagePath);

        if (
            $exception instanceof PDOException
            && $exception->getCode() === '23000'
        ) {
            json_error(
                'Menu path already exists or another database constraint failed.',
                409
            );
        }

        throw $exception;
    }
}

if ($method === 'PUT') {
    $access = require_permission('sidebar-list.php', ACTION_UPDATE);
    $user = require_platform_user();
    $data = request_data();

    require_fields($data, [
        'id',
        'menu_name',
        'menu_path',
        'available_action_ids',
    ]);

    $menuId = positive_id($data['id']);

    $stmt = db()->prepare(
        'SELECT *
           FROM menus
          WHERE id = :id
          LIMIT 1'
    );

    $stmt->execute([':id' => $menuId]);
    $old = $stmt->fetch();

    if (!$old) {
        json_error('Menu was not found.', 404);
    }

    $parentId = validate_menu_parent(
        $data['parent_id'] ?? null,
        $menuId
    );

    $actions = validated_menu_actions(
        $data['available_action_ids']
    );

    $pdo = db();
    $newImagePath = null;

    try {
        $pdo->beginTransaction();
        $imagePath = menu_image_for_save($data, $old['menu_image'] ?? null);
        if (menu_image_uploaded()) $newImagePath = $imagePath;

        $stmt = $pdo->prepare(
            'UPDATE menus
                SET parent_id = :parent_id,
                    menu_name = :menu_name,
                    menu_path = :menu_path,
                    icon = :icon,
                    menu_image = :menu_image,
                    available_action_ids = :actions,
                    sort_order = :sort_order,
                    status = :status,
                    updated_at = NOW()
              WHERE id = :id'
        );

        $stmt->execute([
            ':parent_id' => $parentId,
            ':menu_name' => trim((string)$data['menu_name']),
            ':menu_path' => trim((string)$data['menu_path']),
            ':icon' => isset($data['icon'])
                ? trim((string)$data['icon'])
                : null,
            ':menu_image' => $imagePath,
            ':actions' => $actions,
            ':sort_order' => isset($data['sort_order'])
                ? (int)$data['sort_order']
                : 0,
            ':status' => isset($data['status'])
                ? normalize_status($data['status'])
                : 1,
            ':id' => $menuId,
        ]);

        /*
         * If the available actions were reduced,
         * clean invalid actions from existing role permissions.
         */
        $allowed = normalize_csv_ids($actions);

        $perm = $pdo->prepare(
            'SELECT id, action_ids, status
               FROM role_permissions
              WHERE menu_id = :menu_id'
        );

        $perm->execute([':menu_id' => $menuId]);

        $update = $pdo->prepare(
            'UPDATE role_permissions
                SET action_ids = :actions,
                    status = :status,
                    updated_at = NOW()
              WHERE id = :id'
        );

        foreach ($perm->fetchAll() as $row) {
            $clean = array_values(
                array_intersect(
                    normalize_csv_ids($row['action_ids']),
                    $allowed
                )
            );

            $update->execute([
                ':actions' => implode(',', $clean),
                ':status' => $clean === []
                    ? 0
                    : (int)$row['status'],
                ':id' => (int)$row['id'],
            ]);
        }

        /*
         * Platform Owner keeps the full actions available on this menu.
         */
        if (
            (int)$user['role_type'] === 2
            && (string)$user['role_name'] === 'Platform Owner'
        ) {
            $owner = $pdo->prepare(
                'INSERT INTO role_permissions (
                    role_id,
                    menu_id,
                    action_ids,
                    status,
                    created_at,
                    updated_at
                ) VALUES (
                    :role_id,
                    :menu_id,
                    :actions,
                    1,
                    NOW(),
                    NOW()
                )
                ON DUPLICATE KEY UPDATE
                    action_ids = VALUES(action_ids),
                    status = 1,
                    updated_at = NOW()'
            );

            $owner->execute([
                ':role_id' => (int)$user['role_id'],
                ':menu_id' => $menuId,
                ':actions' => $actions,
            ]);
        }

        $pdo->commit();

        audit_log(
            (int)$user['id'],
            ACTION_UPDATE,
            [
                'menu_id' => (int)$access['menu']['id'],
                'record_id' => $menuId,
                'old_data' => $old,
            ]
        );

        json_success('Sidebar menu updated successfully.');

    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        menu_cleanup_failed_upload($newImagePath);

        throw $exception;
    }
}

json_error('Method not allowed.', 405);
