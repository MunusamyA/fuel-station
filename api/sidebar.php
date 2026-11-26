<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'GET') {
    json_error('Method not allowed.', 405);
}

$user = require_user();

/*
 * Sidebar is always generated from the current database permissions.
 */
header('Cache-Control: private, no-store, max-age=0');

$pdo = db();


/*
|--------------------------------------------------------------------------
| Database-driven active sidebar menu
|--------------------------------------------------------------------------
| A visible route uses its own menu id.
| A hidden form/detail route can point to a visible menu through active_menu_id.
|--------------------------------------------------------------------------
*/
$currentPage =
    trim((string)($_GET['page'] ?? ''));

$currentPage =
    basename(
        (string)(
            parse_url(
                $currentPage,
                PHP_URL_PATH
            )
            ?: $currentPage
        )
    );

$activeMenuId = null;

if ($currentPage !== '') {

    $activeStmt = $pdo->prepare(
        'SELECT
            COALESCE(
                active_menu.id,
                current_menu.id
            ) AS active_menu_id
         FROM menus current_menu
         LEFT JOIN menus active_menu
           ON active_menu.id =
                current_menu.active_menu_id
          AND active_menu.status = 1
          AND active_menu.show_in_sidebar = 1
         WHERE current_menu.menu_path = :page
           AND current_menu.status = 1
         LIMIT 1'
    );

    $activeStmt->execute([
        ':page' => $currentPage
    ]);

    $resolvedActiveId =
        $activeStmt->fetchColumn();

    if (
        $resolvedActiveId !== false
        && $resolvedActiveId !== null
    ) {
        $activeMenuId =
            (int)$resolvedActiveId;
    }
}


/*
|--------------------------------------------------------------------------
| Permission-aware sidebar
|--------------------------------------------------------------------------
| No management section filtering.
| sidebar_for_user() already handles:
| - active menus
| - show_in_sidebar
| - VIEW permission
| - visible parents for permitted children
| - database sort_order
|--------------------------------------------------------------------------
*/
// Visible menus are resolved from authenticated permissions, not client input.
$visibleMenus =
    sidebar_for_user($user);

// Server-generated encrypted URLs; never generate token values from browser-supplied IDs.
$decorateMenuUrls = static function (array $nodes) use (&$decorateMenuUrls): array {
    foreach ($nodes as &$node) {
        $node['children'] = $decorateMenuUrls(is_array($node['children'] ?? null) ? $node['children'] : []);
        if (!empty($node['children'])) {
            $node['module_url'] = 'module-dashboard.php?section=' . encrypt_menu_selector((int)$node['id']);
        }
    }
    unset($node);
    return $nodes;
};
$visibleMenus = $decorateMenuUrls($visibleMenus);

// Active state may only reference a menu actually returned to this user.
$visibleMenuIds = [];
$collectVisibleMenuIds = static function (array $nodes) use (&$collectVisibleMenuIds, &$visibleMenuIds): void {
    foreach ($nodes as $node) {
        if (isset($node['id'])) {
            $visibleMenuIds[(int) $node['id']] = true;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            $collectVisibleMenuIds($node['children']);
        }
    }
};
$collectVisibleMenuIds($visibleMenus);
if ($activeMenuId !== null && !isset($visibleMenuIds[$activeMenuId])) {
    $activeMenuId = null;
}


/*
|--------------------------------------------------------------------------
| Company logo
|--------------------------------------------------------------------------
*/
$branchId =
    $user['branch_id'] === null
        ? null
        : (int)$user['branch_id'];

$companyLogoPath =
    trim(
        (string)app_setting(
            'company_logo',
            '',
            $branchId
        )
    );

$companyLogoUrl = '';

if ($companyLogoPath !== '') {

    if (
        preg_match(
            '~^(?:https?:)?//~i',
            $companyLogoPath
        )
        || strpos(
            $companyLogoPath,
            'data:'
        ) === 0
        || strpos(
            $companyLogoPath,
            'blob:'
        ) === 0
    ) {

        $companyLogoUrl =
            $companyLogoPath;

    } else {

        $uploadBaseUrl =
            rtrim(
                (string)env_value(
                    'UPLOAD_BASE_URL',
                    ''
                ),
                '/'
            );

        if (
            $uploadBaseUrl !== ''
            && strpos(
                $companyLogoPath,
                'uploads/'
            ) === 0
        ) {

            $companyLogoUrl =
                $uploadBaseUrl .
                '/' .
                ltrim(
                    substr(
                        $companyLogoPath,
                        strlen('uploads/')
                    ),
                    '/'
                );

        } else {

            $companyLogoUrl =
                ltrim(
                    str_replace(
                        '\\',
                        '/',
                        $companyLogoPath
                    ),
                    '/'
                );

        }

    }
}


json_success(
    'Sidebar loaded.',
    [
        'user' => [
            'id' =>
                (int)$user['id'],

            'name' =>
                $user['name'],

            'username' =>
                $user['username'],

            'email' =>
                $user['email'],

            'role_id' =>
                (int)$user['role_id'],

            'role_name' =>
                $user['role_name'],

            'role_type' =>
                (int)$user['role_type'],

            'company_id' =>
                $user['company_id'] === null
                    ? null
                    : (int)$user['company_id'],

            'company_name' =>
                $user['company_name'],

            'branch_id' =>
                $user['branch_id'] === null
                    ? null
                    : (int)$user['branch_id'],

            'branch_name' =>
                $user['branch_name'],

            'company_logo' =>
                $companyLogoPath,

            'company_logo_url' =>
                $companyLogoUrl,
        ],

        'menus' =>
            $visibleMenus,

        'active_menu_id' =>
            $activeMenuId,
    ]
);
