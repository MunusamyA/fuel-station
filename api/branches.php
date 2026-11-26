<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function branch_record_for_user(array $user, int $branchId): array
{
    $stmt = db()->prepare(
        'SELECT b.*, c.company_name, r.role_name AS plan_name,
                (SELECT u.name FROM users u INNER JOIN roles ur ON ur.id = u.role_id
                 WHERE u.branch_id = b.id AND ur.role_type = 1
                 ORDER BY u.id ASC LIMIT 1) AS admin_name,
                (SELECT u.username FROM users u INNER JOIN roles ur ON ur.id = u.role_id
                 WHERE u.branch_id = b.id AND ur.role_type = 1
                 ORDER BY u.id ASC LIMIT 1) AS admin_username
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         INNER JOIN roles r ON r.id = b.role_id
         WHERE b.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $branchId]);
    $branch = $stmt->fetch();
    if (!$branch) {
        json_error('Branch was not found.', 404);
    }
    if ((int) $user['role_type'] !== 2 && (int) $branch['id'] !== (int) $user['branch_id']) {
        json_error('You cannot access another branch.', 403);
    }
    $branch['subscription'] = subscription_view((int) $branch['id']);
    return $branch;
}

/** Subscription change history uses the existing financial-grade audit trail. */
function branch_subscription_history(int $branchId): array
{
    $stmt = db()->prepare(
        'SELECT al.new_data, al.created_at, u.name AS actor
         FROM audit_logs al
         LEFT JOIN users u ON u.id = al.user_id
         WHERE al.branch_id = :branch_id AND al.record_id = :record_id
           AND al.new_data IS NOT NULL
         ORDER BY al.id DESC LIMIT 100'
    );
    $stmt->execute([':branch_id' => $branchId, ':record_id' => $branchId]);
    $history = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $data = json_decode((string) $row['new_data'], true);
        if (!is_array($data) || !is_array($data['subscription'] ?? null)) {
            continue;
        }
        $sub = $data['subscription'];
        $history[] = [
            'action' => ($data['action'] ?? null) === 'renew' ? 'Renewed' :
                (($data['action'] ?? null) === 'configure' || !empty($data['subscription_changed'])
                    ? 'Updated' : 'Created'),
            'actor' => $row['actor'] ?? 'Unknown',
            'date' => $row['created_at'],
            'cycle' => $sub['cycle'] ?? '',
            'end_date' => $sub['end_date'] ?? '',
            'price' => $sub['price'] ?? '0.00',
        ];
        if (count($history) >= 20) {
            break;
        }
    }
    return $history;
}

function active_plan(int $roleId): array
{
    $stmt = db()->prepare(
        'SELECT id, role_name FROM roles
         WHERE id = :id AND role_type = 1 AND company_id IS NULL AND status = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $roleId]);
    $plan = $stmt->fetch();
    if (!$plan) {
        json_error('Selected plan is invalid or inactive.', 422);
    }
    return $plan;
}

function validate_branch_admin_contact(array $data): void
{
    $errors = [];
    if (!empty($data['admin_email']) &&
        !filter_var($data['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['admin_email'] = 'Enter a valid email address.';
    }
    if (!empty($data['admin_mobile']) &&
        !preg_match('/^[6-9][0-9]{9}$/', (string) $data['admin_mobile'])) {
        $errors['admin_mobile'] = 'Enter a valid 10-digit mobile number.';
    }
    if ($errors !== []) {
        json_error('Branch Admin validation failed.', 422, $errors);
    }
}

$method = request_method();

if ($method === 'GET') {
    $access = require_permission('branch-list.php', ACTION_VIEW);
    $user = $access['user'];
    // Fetch selectable module/action limits from the chosen existing plan.
    if (isset($_GET['subscription_options'])) {
        require_platform_user();
        $roleId = positive_id($_GET['plan_role_id'] ?? null, 'plan_role_id');
        active_plan($roleId);
        $names = action_names(true);
        $menus = db()->query(
            'SELECT id, parent_id, menu_name, available_action_ids FROM menus
             WHERE status = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
        $options = [];
        foreach ($menus as $menu) {
            $allowed = array_values(array_intersect(
                normalize_csv_ids($menu['available_action_ids']),
                role_menu_actions($roleId, (int) $menu['id']),
                active_action_ids()
            ));
            if (!$allowed) {
                continue;
            }
            $options[] = [
                'id' => (int) $menu['id'],
                'name' => $menu['menu_name'],
                'actions' => array_map(static function (int $id) use ($names): array {
                    return ['id' => $id, 'name' => $names[$id] ?? ('Action ' . $id)];
                }, $allowed),
            ];
        }
        json_success('Plan permission options loaded.', ['menus' => $options]);
    }

    if (isset($_GET['id'])) {
        $branch = branch_record_for_user($user, positive_id($_GET['id']));
        json_success('Branch loaded.', [
            'branch' => $branch,
            'subscription_history' => (int) $user['role_type'] === 2
                ? branch_subscription_history((int) $branch['id']) : [],
            'allowed_actions' => $access['actions'],
            'current_user' => [
                'role_type' => (int) $user['role_type'],
                'branch_id' => $user['branch_id'] === null ? null : (int) $user['branch_id'],
            ],
        ]);
    }


    if (isset($_GET['datatable'])) {
        $draw = max(0, (int)($_GET['draw'] ?? 0));
        $start = max(0, (int)($_GET['start'] ?? 0));

        $lengthRaw = (int)($_GET['length'] ?? 10);
        $length = $lengthRaw < 0
            ? 100000
            : max(1, min(100000, $lengthRaw));

        $search = trim((string)($_GET['search']['value'] ?? ''));
        $companyRaw = trim((string)($_GET['company_id'] ?? ''));
        $planRaw = trim((string)($_GET['plan_role_id'] ?? ''));
        $statusRaw = trim((string)($_GET['status'] ?? ''));

        $baseFrom =
            ' FROM branches b
              INNER JOIN companies c ON c.id=b.company_id
              INNER JOIN roles r ON r.id=b.role_id ';

        $baseWhere = [];
        $baseParams = [];

        if ((int)$user['role_type'] !== 2) {
            $baseWhere[] = 'b.id=:access_branch_id';
            $baseParams[':access_branch_id'] = (int)$user['branch_id'];
        }

        $where = $baseWhere;
        $params = $baseParams;

        if ($search !== '') {
            $like = '%' . $search . '%';

            $where[] =
                '(c.company_name LIKE :search_company
                  OR b.branch_name LIKE :search_branch
                  OR b.branch_code LIKE :search_code
                  OR r.role_name LIKE :search_plan
                  OR EXISTS (
                      SELECT 1
                      FROM users au
                      INNER JOIN roles ar ON ar.id=au.role_id
                      WHERE au.branch_id=b.id
                        AND ar.role_type=1
                        AND (
                            au.name LIKE :search_admin
                            OR au.username LIKE :search_username
                        )
                  ))';

            $params[':search_company'] = $like;
            $params[':search_branch'] = $like;
            $params[':search_code'] = $like;
            $params[':search_plan'] = $like;
            $params[':search_admin'] = $like;
            $params[':search_username'] = $like;
        }

        if ($companyRaw !== '') {
            $companyId = positive_id($companyRaw, 'company_id');
            $where[] = 'b.company_id=:filter_company_id';
            $params[':filter_company_id'] = $companyId;
        }

        if ($planRaw !== '') {
            $planRoleId = positive_id($planRaw, 'plan_role_id');
            $where[] = 'b.role_id=:filter_plan_role_id';
            $params[':filter_plan_role_id'] = $planRoleId;
        }

        if ($statusRaw !== '') {
            $status = normalize_status($statusRaw);
            $where[] = 'b.status=:filter_status';
            $params[':filter_status'] = $status;
        }

        $baseWhereSql =
            $baseWhere === []
                ? ''
                : ' WHERE ' . implode(' AND ', $baseWhere);

        $whereSql =
            $where === []
                ? ''
                : ' WHERE ' . implode(' AND ', $where);

        $bind = static function (PDOStatement $stmt, array $values): void {
            foreach ($values as $key => $value) {
                $stmt->bindValue(
                    $key,
                    $value,
                    is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
                );
            }
        };

        $totalStmt = db()->prepare(
            'SELECT COUNT(*)' .
            $baseFrom .
            $baseWhereSql
        );
        $bind($totalStmt, $baseParams);
        $totalStmt->execute();
        $recordsTotal = (int)$totalStmt->fetchColumn();

        $filteredStmt = db()->prepare(
            'SELECT COUNT(*)' .
            $baseFrom .
            $whereSql
        );
        $bind($filteredStmt, $params);
        $filteredStmt->execute();
        $recordsFiltered = (int)$filteredStmt->fetchColumn();

        $summaryStmt = db()->prepare(
            'SELECT
                COUNT(*) AS total_branches,
                COALESCE(SUM(CASE WHEN b.status=1 THEN 1 ELSE 0 END),0) AS active_branches,
                COALESCE(SUM(CASE WHEN b.status=0 THEN 1 ELSE 0 END),0) AS inactive_branches,
                COUNT(DISTINCT b.company_id) AS business_count' .
            $baseFrom .
            $whereSql
        );
        $bind($summaryStmt, $params);
        $summaryStmt->execute();
        $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $orderColumns = [
            0 => 'c.company_name',
            1 => 'b.branch_name',
            2 => 'b.branch_code',
            3 => 'r.role_name',
            4 => 'b.id',
            5 => 'b.status',
            6 => 'b.id',
        ];

        $orderIndex = (int)($_GET['order'][0]['column'] ?? 1);
        $orderDir =
            strtolower((string)($_GET['order'][0]['dir'] ?? 'asc')) === 'desc'
                ? 'DESC'
                : 'ASC';

        $orderColumn =
            $orderColumns[$orderIndex] ??
            'b.branch_name';

        $sql =
            'SELECT
                b.id,
                b.company_id,
                b.branch_name,
                b.branch_code,
                b.role_id,
                b.status,
                c.company_name,
                r.role_name AS plan_name,
                (
                    SELECT u.name
                    FROM users u
                    INNER JOIN roles ur ON ur.id=u.role_id
                    WHERE u.branch_id=b.id
                      AND ur.role_type=1
                    ORDER BY u.id ASC
                    LIMIT 1
                ) AS admin_name' .
            $baseFrom .
            $whereSql .
            ' ORDER BY ' . $orderColumn . ' ' . $orderDir . ',b.id DESC
              LIMIT :start,:length';

        $stmt = db()->prepare($sql);
        $bind($stmt, $params);
        $stmt->bindValue(':start', $start, PDO::PARAM_INT);
        $stmt->bindValue(':length', $length, PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['id'] = (int)$row['id'];
            $row['company_id'] = (int)$row['company_id'];
            $row['role_id'] = (int)$row['role_id'];
            $row['status'] = (int)$row['status'];
            $row['subscription'] = subscription_view((int) $row['id']);
            $rows[] = $row;
        }

        if ((int)$user['role_type'] === 2) {
            $businesses = db()->query(
                'SELECT id,company_name
                 FROM companies
                 ORDER BY company_name,id'
            )->fetchAll(PDO::FETCH_ASSOC);

            $plans = db()->query(
                'SELECT id,role_name
                 FROM roles
                 WHERE role_type=1
                   AND company_id IS NULL
                 ORDER BY role_name,id'
            )->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $businesses = [];
            $plans = [];
        }

        json_success('Branches loaded.', [
            'datatable' => [
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $rows,
            ],
            'summary' => [
                'total_branches' => (int)($summary['total_branches'] ?? 0),
                'active_branches' => (int)($summary['active_branches'] ?? 0),
                'inactive_branches' => (int)($summary['inactive_branches'] ?? 0),
                'business_count' => (int)($summary['business_count'] ?? 0),
            ],
            'filter_businesses' => $businesses,
            'filter_plans' => $plans,
            'allowed_actions' => $access['actions'],
            'current_user' => [
                'role_type' => (int)$user['role_type'],
                'branch_id' =>
                    $user['branch_id'] === null
                        ? null
                        : (int)$user['branch_id'],
            ],
        ]);
    }

    if ((int) $user['role_type'] === 2) {
        $stmt = db()->query(
            'SELECT b.*, c.company_name, r.role_name AS plan_name,
                    (SELECT u.name FROM users u INNER JOIN roles ur ON ur.id = u.role_id
                     WHERE u.branch_id = b.id AND ur.role_type = 1
                     ORDER BY u.id ASC LIMIT 1) AS admin_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             INNER JOIN roles r ON r.id = b.role_id
             ORDER BY b.id DESC'
        );
    } else {
        $stmt = db()->prepare(
            'SELECT b.*, c.company_name, r.role_name AS plan_name,
                    (SELECT u.name FROM users u INNER JOIN roles ur ON ur.id = u.role_id
                     WHERE u.branch_id = b.id AND ur.role_type = 1
                     ORDER BY u.id ASC LIMIT 1) AS admin_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             INNER JOIN roles r ON r.id = b.role_id
             WHERE b.id = :branch_id'
        );
        $stmt->execute([':branch_id' => (int) $user['branch_id']]);
    }
    json_success('Branches loaded.', [
        'branches' => array_map(static function (array $row): array {
            $row['subscription'] = subscription_view((int) $row['id']);
            return $row;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC)),
        'allowed_actions' => $access['actions'],
        'current_user' => [
            'role_type' => (int) $user['role_type'],
            'branch_id' => $user['branch_id'] === null ? null : (int) $user['branch_id'],
        ],
    ]);
}

if ($method === 'POST') {
    $access = require_permission('branch-list.php', ACTION_CREATE);
    $user = require_platform_user();
    $data = request_data();
    require_fields($data, [
        'company_id', 'branch_name', 'branch_code', 'plan_role_id',
        'admin_name', 'username', 'password'
    ]);
    validate_branch_admin_contact($data);
    require_strong_password($data['password']);
    $companyId = positive_id($data['company_id'], 'company_id');
    $branchStmt = db()->prepare('SELECT id FROM companies WHERE id = :id AND status = 1 LIMIT 1');
    $branchStmt->execute([':id' => $companyId]);
    if (!$branchStmt->fetch()) {
        json_error('Selected business is invalid or inactive.', 422);
    }
    $planRoleId = positive_id($data['plan_role_id'], 'plan_role_id');
    active_plan($planRoleId);
    $status = isset($data['status']) ? normalize_status($data['status']) : 1;
    if (!isset($data['subscription']) || !is_array($data['subscription'])) {
        json_error('Choose the branch subscription details.', 422);
    }
    $subscription = subscription_config_from_request($data['subscription'], $planRoleId, (int) $user['id']);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO branches
             (company_id, branch_name, branch_code, role_id, status, created_by, created_at, updated_at)
             VALUES (:company_id, :name, :code, :role_id, :status, :created_by, NOW(), NOW())'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':name' => trim((string) $data['branch_name']),
            ':code' => trim((string) $data['branch_code']),
            ':role_id' => $planRoleId,
            ':status' => $status,
            ':created_by' => (int) $user['id'],
        ]);
        $branchId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO users
             (company_id, branch_id, role_id, name, username, email, mobile,
              password_hash, status, created_by, created_at, updated_at)
             VALUES (:company_id, :branch_id, :role_id, :name, :username, :email,
                     :mobile, :password_hash, :status, :created_by, NOW(), NOW())'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':branch_id' => $branchId,
            ':role_id' => $planRoleId,
            ':name' => trim((string) $data['admin_name']),
            ':username' => trim((string) $data['username']),
            ':email' => isset($data['admin_email']) ? trim((string) $data['admin_email']) : null,
            ':mobile' => isset($data['admin_mobile']) ? trim((string) $data['admin_mobile']) : null,
            ':password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
            ':status' => $status,
            ':created_by' => (int) $user['id'],
        ]);
        subscription_save($branchId, $subscription, (int) $user['id']);
        $pdo->commit();
        audit_log((int) $user['id'], ACTION_CREATE, [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'record_id' => $branchId,
            'new_data' => ['subscription' => $subscription],
        ]);
        json_success('Branch and Branch Admin created successfully.', ['branch_id' => $branchId], 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            json_error('Branch code or username already exists.', 409);
        }
        throw $exception;
    }
}

if ($method === 'PUT') {
    $access = require_permission('branch-list.php', ACTION_UPDATE);
    $user = $access['user'];
    $data = request_data();
    if (($data['subscription_action'] ?? '') === 'renew') {
        require_platform_user();
        $branchId = positive_id($data['id'] ?? null);
        $requestId = (string) ($data['request_id'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/D', $requestId)) {
            json_error('A unique renewal request reference is required.', 422);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, company_id FROM branches WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $branchId]);
            $locked = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$locked) {
                json_error('Branch not found.', 404);
            }
            // Read uncached while holding the branch row lock to avoid double renewal.
            $subStmt = $pdo->prepare(
                "SELECT setting_value FROM app_settings WHERE branch_id = :id
                 AND setting_key = 'branch_subscription_v1' LIMIT 1"
            );
            $subStmt->execute([':id' => $branchId]);
            $raw = $subStmt->fetchColumn();
            $sub = $raw === false ? null : json_decode((string) $raw, true);
            if (!is_array($sub) || ($sub['version'] ?? null) !== 1) {
                json_error('Configure a subscription before renewing it.', 422);
            }
            if (in_array($requestId, $sub['renewal_request_ids'] ?? [], true) ||
                ($sub['last_request_id'] ?? '') === $requestId) {
                $pdo->commit();
                json_success('Subscription already renewed for this request.',
                    ['subscription' => subscription_view($branchId, $sub)]);
            }
            $old = $sub;
            $today = new DateTimeImmutable('today');
            $end = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($sub['end_date'] ?? ''));
            if (!$end) {
                json_error('Current subscription has an invalid expiration date.', 422);
            }
            $start = $end >= $today ? $end->modify('+1 day') : $today;
            // An early renewal must not make the branch 'scheduled' and read-only.
            // Extend expiry while retaining the original active start date.
            if ($end < $today) {
                $sub['start_date'] = $today->format('Y-m-d');
            }
            $sub['end_date'] = subscription_end_date($start,
                (string) $sub['cycle'], (int) ($sub['custom_days'] ?? 0))->format('Y-m-d');
            $sub['suspended'] = false;
            $sub['renewal_count'] = max(0, (int) ($sub['renewal_count'] ?? 0)) + 1;
            $sub['updated_by'] = (int) $user['id'];
            $sub['updated_at'] = date(DATE_ATOM);
            $sub['last_request_id'] = $requestId;
            $sub['renewal_request_ids'] = array_slice(array_values(array_unique(array_merge(
                is_array($sub['renewal_request_ids'] ?? null) ? $sub['renewal_request_ids'] : [],
                [$requestId]
            ))), -32);
            subscription_save($branchId, $sub, (int) $user['id']);
            $pdo->commit();
            audit_log((int) $user['id'], ACTION_UPDATE, [
                'company_id' => (int) $locked['company_id'],
                'branch_id' => $branchId,
                'menu_id' => (int) $access['menu']['id'],
                'record_id' => $branchId,
                'old_data' => ['subscription' => $old],
                'new_data' => ['subscription' => $sub, 'action' => 'renew'],
            ]);
            json_success('Subscription renewed successfully.',
                ['subscription' => subscription_view($branchId, $sub)]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
    require_fields($data, ['id', 'branch_name', 'branch_code']);
    $branchId = positive_id($data['id']);
    $branch = branch_record_for_user($user, $branchId);
    $companyId = (int) $branch['company_id'];
    $planRoleId = (int) $branch['role_id'];
    $status = (int) $branch['status'];

    if ((int) $user['role_type'] === 2) {
        $companyId = positive_id(isset($data['company_id']) ? $data['company_id'] : $companyId, 'company_id');
        $planRoleId = positive_id(isset($data['plan_role_id']) ? $data['plan_role_id'] : $planRoleId, 'plan_role_id');
        active_plan($planRoleId);
        $status = isset($data['status']) ? normalize_status($data['status']) : $status;
    }
    $subscriptionUpdate = null;
    if (array_key_exists('subscription', $data)) {
        if ((int) $user['role_type'] !== 2 || !is_array($data['subscription'])) {
            json_error('Only Platform users can update subscription settings.', 403);
        }
        $subscriptionUpdate = subscription_config_from_request(
            $data['subscription'], $planRoleId, (int) $user['id']);
        $oldSubscription = branch_subscription($branchId);
        $subscriptionUpdate['renewal_count'] = (int) ($oldSubscription['renewal_count'] ?? 0);
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'UPDATE branches SET company_id = :company_id, branch_name = :name,
             branch_code = :code, role_id = :role_id, status = :status, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':name' => trim((string) $data['branch_name']),
            ':code' => trim((string) $data['branch_code']),
            ':role_id' => $planRoleId,
            ':status' => $status,
            ':id' => $branchId,
        ]);
        if ($planRoleId !== (int) $branch['role_id']) {
            $stmt = $pdo->prepare(
                'UPDATE users u INNER JOIN roles r ON r.id = u.role_id AND r.role_type = 1
                 SET u.role_id = :role_id, u.updated_at = NOW() WHERE u.branch_id = :branch_id'
            );
            $stmt->execute([':role_id' => $planRoleId, ':branch_id' => $branchId]);
        }
        if ($subscriptionUpdate !== null) {
            subscription_save($branchId, $subscriptionUpdate, (int) $user['id']);
        }
        $pdo->commit();
        audit_log((int) $user['id'], ACTION_UPDATE, [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'record_id' => $branchId,
            'old_data' => [
                'role_id' => (int) $branch['role_id'],
                'status' => (int) $branch['status'],
                'subscription' => $branch['subscription'] ?? null,
            ],
            'new_data' => [
                'role_id' => $planRoleId,
                'status' => $status,
                'subscription' => $subscriptionUpdate,
                'subscription_changed' => $subscriptionUpdate !== null,
            ],
        ]);
        json_success('Branch updated successfully.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

if ($method === 'PATCH') {
    $access = require_permission('branch-list.php', ACTION_UPDATE);
    $user = require_platform_user();
    $data = request_data();
    require_fields($data, ['id', 'status']);
    $branchId = positive_id($data['id']);
    branch_record_for_user($user, $branchId);
    db()->prepare('UPDATE branches SET status = :status, updated_at = NOW() WHERE id = :id')
        ->execute([':status' => normalize_status($data['status']), ':id' => $branchId]);
    json_success('Branch status updated successfully.');
}

json_error('Method not allowed.', 405);
