<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

$data = request_data();
require_fields($data, ['username', 'password']);

$stmt = db()->prepare(
    'SELECT u.*, r.role_name, r.role_type, r.status AS role_status,
            r.company_id AS role_company_id,
            c.status AS company_status,
            b.status AS branch_status, b.company_id AS branch_company_id,
            b.role_id AS branch_plan_role_id,
            bp.role_type AS branch_plan_role_type,
            bp.status AS branch_plan_role_status,
            bp.company_id AS branch_plan_role_company_id
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN companies c ON c.id = u.company_id
     LEFT JOIN branches b ON b.id = u.branch_id
     LEFT JOIN roles bp ON bp.id = b.role_id
     WHERE u.username = :username
     LIMIT 1'
);
$stmt->execute([':username' => trim((string) $data['username'])]);
$user = $stmt->fetch();

if (!$user || !password_verify((string) $data['password'], $user['password_hash'])) {
    json_error('Invalid username or password.', 401);
}
$scopeError = auth_account_scope_error($user);
if ($scopeError !== null) {
    json_error($scopeError, 403);
}

db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
    ->execute([':id' => (int) $user['id']]);

$branchId = $user['branch_id'] === null ? null : (int) $user['branch_id'];
$issued = issue_auth_token((int) $user['id'], $branchId);

// Send the resolved branch/default database color with successful login.
// It will be cached for a correct first Dashboard paint.
$effectiveLoginTheme = theme_load($branchId);

$absoluteMinutes = (int) $issued['absolute_login_expiry_minutes'];
$idleMinutes = (int) $issued['idle_expiry_minutes'];
$absoluteExpiresAt = (int) $issued['absolute_expires_at'];
$idleExpiresAt = (int) $issued['idle_expires_at'];

json_success('Login successful.', [
    'token' => $issued['token'],
    'theme_color' => $effectiveLoginTheme['theme_color'],
    'theme_source' => $effectiveLoginTheme['source'],
    'absolute_login_expiry_minutes' => $absoluteMinutes,
    'idle_expiry_minutes' => $idleMinutes,
    'absolute_expires_at' => date(DATE_ATOM, $absoluteExpiresAt),
    'absolute_expires_at_unix' => $absoluteExpiresAt,
    'idle_expires_at' => date(DATE_ATOM, $idleExpiresAt),
    'idle_expires_at_unix' => $idleExpiresAt,

    /* Backward-compatible response names. */
    'expires_in_minutes' => $absoluteMinutes,
    'idle_timeout_minutes' => $idleMinutes,

    'user' => [
        'id' => (int) $user['id'],
        'company_id' => $user['company_id'] === null ? null : (int) $user['company_id'],
        'branch_id' => $user['branch_id'] === null ? null : (int) $user['branch_id'],
        'role_id' => (int) $user['role_id'],
        'role_name' => $user['role_name'],
        'role_type' => (int) $user['role_type'],
        'name' => $user['name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'absolute_login_expiry_minutes' => $absoluteMinutes,
        'idle_expiry_minutes' => $idleMinutes,
        'absolute_expires_at_unix' => $absoluteExpiresAt,
        'idle_expires_at_unix' => $idleExpiresAt,

        /* Backward-compatible names used by older frontend code. */
        'idle_timeout_minutes' => $idleMinutes,
        'token_expires_at' => date(DATE_ATOM, $absoluteExpiresAt),
    ],
]);
