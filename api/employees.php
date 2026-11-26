<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/** Employees are owned by the authenticated scope: NULL branch for Platform,
 * and the logged-in branch for tenants. Never accept submitted branch_id.
 */
function employee_requested_branch(array $user, array $data = [], bool $requiredForPlatform = true): ?int
{
    if ((int)($user['role_type'] ?? 0) === 2) return null;
    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) json_error('Your login has no assigned branch.', 403);
    return $branchId;
}

function employee_scope_record(array $user, ?int $branchId): array
{
    if ((int)$user['role_type'] === 2) {
        if ($branchId !== null) json_error('Platform staff cannot belong to a business branch.', 403);
        return ['company_id'=>null, 'branch_id'=>null, 'branch_name'=>null, 'company_name'=>null];
    }
    if ($branchId === null) json_error('Missing business branch assignment.', 403);
    return employee_branch_record($user, $branchId);
}


function employee_branch_record(array $user, int $branchId): array
{
    $stmt = db()->prepare(
        'SELECT b.id, b.company_id, b.branch_name, c.company_name
         FROM branches b INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :id AND b.status = 1 AND c.status = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $branchId]);
    $branch = $stmt->fetch();
    if (!$branch) {
        json_error('Selected branch is invalid or inactive.', 422);
    }
    if ((int) $user['role_type'] !== 2 && $branchId !== (int) $user['branch_id']) {
        json_error('You cannot access another branch.', 403);
    }
    return $branch;
}

function employee_role_for_branch(int $roleId, array $branch): array
{
    $stmt = db()->prepare(
        'SELECT id, role_name FROM roles
         WHERE id = :id AND company_id = :company_id AND role_type = 3 AND status = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $roleId, ':company_id' => $branch['company_id']]);
    $role = $stmt->fetch();
    if (!$role) {
        json_error('Select an active tenant-created role belonging to this business.', 422);
    }
    return $role;
}

/** Optional login roles must remain inside the same employee scope. */
function employee_role_for_scope(int $roleId, array $user, array $scope): array
{
    if ((int)$user['role_type'] !== 2) return employee_role_for_branch($roleId, $scope);
    $stmt = db()->prepare(
        'SELECT id, role_name FROM roles
         WHERE id=:id AND role_type=2 AND company_id IS NULL AND status=1 LIMIT 1'
    );
    $stmt->execute([':id'=>$roleId]);
    $role = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$role) json_error('Select an active platform role.', 422);
    // A support-level platform user must not create a higher-privilege login.
    if ($roleId !== (int)$user['role_id']) {
        $creator = db()->prepare('SELECT role_name FROM roles WHERE id=:id AND role_type=2 AND status=1 LIMIT 1');
        $creator->execute([':id'=>(int)$user['role_id']]);
        if (strcasecmp((string)$creator->fetchColumn(), 'Platform Admin') !== 0) {
            json_error('Only a Platform Admin may assign a different platform role.', 403);
        }
    }
    return $role;
}

function normalize_employee_data(array $data): array
{
    foreach (['email', 'mobile', 'pan', 'aadhaar'] as $field) {
        if (array_key_exists($field, $data)) {
            $data[$field] = normalize_input_value($field, $data[$field]);
        }
    }
    return $data;
}

function validate_employee_data(array $data): void
{
    $errors = [];
    if (!empty($data['email']) && !valid_input_value('email', $data['email'])) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!empty($data['mobile']) && !valid_input_value('mobile', $data['mobile'])) {
        $errors['mobile'] = 'Enter a valid 10-digit mobile number.';
    }
    if (!empty($data['pan']) && !valid_input_value('pan', $data['pan'])) {
        $errors['pan'] = 'PAN format must be ABCDE1234F.';
    }
    if (!empty($data['aadhaar']) && !valid_input_value('aadhaar', $data['aadhaar'])) {
        $errors['aadhaar'] = 'Enter a valid 12-digit Aadhaar number.';
    }
    if ($errors !== []) {
        json_error('Employee validation failed.', 422, $errors);
    }
}

/** Operational designation is independent of login RBAC role. */
function employee_staff_types(): array
{
    return [1 => 'Manager', 2 => 'Supervisor', 3 => 'Cashier', 4 => 'Attender', 5 => 'Other Staff', 6 => 'Auditor'];
}
function employee_staff_type($value): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || !isset(employee_staff_types()[$number])) {
        json_error('Select a valid staff designation.', 422);
    }
    return (int)$number;
}
function employee_login_requested(array $data, bool $alreadyHasAccount = false): bool
{
    if ($alreadyHasAccount) return true; // Existing logins cannot be silently detached.
    if (array_key_exists('create_login', $data)) return (string)$data['create_login'] === '1';
    return trim((string)($data['username'] ?? '')) !== '';
}
function employee_new_code(PDO $pdo, ?int $branchId): string
{
    // Platform codes use PLT; tenant codes remain branch-specific.
    for ($attempt=0; $attempt<12; $attempt++) {
        $code = ($branchId === null ? 'PLT-' : 'STF-'.$branchId.'-') . strtoupper(bin2hex(random_bytes(5)));
        if ($branchId === null) {
            $stmt = $pdo->prepare('SELECT 1 FROM employees WHERE branch_id IS NULL AND employee_code=:c LIMIT 1');
            $stmt->execute([':c'=>$code]);
        } else {
            $stmt = $pdo->prepare('SELECT 1 FROM employees WHERE branch_id=:b AND employee_code=:c LIMIT 1');
            $stmt->execute([':b'=>$branchId, ':c'=>$code]);
        }
        if (!$stmt->fetchColumn()) return $code;
    }
    throw new RuntimeException('Unable to allocate a unique employee code.');
}

/** Validate pay settings before writing; salary_amount is one amount with a unit given by salary_type. */
function employee_pay_fields(array $data, int $staffType): array
{
    $joining = trim((string)($data['joining_date'] ?? ''));
    if ($joining !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $joining);
        if (!$date || $date->format('Y-m-d') !== $joining) {
            json_error('Employee pay validation failed.', 422, ['joining_date'=>'Enter a valid joining date.']);
        }
        if ($joining > date('Y-m-d')) {
            json_error('Employee pay validation failed.', 422, ['joining_date'=>'Joining date cannot be in the future.']);
        }
    } elseif (in_array($staffType, [1, 3], true)) {
        json_error('Employee pay validation failed.', 422, ['joining_date'=>'Joining date is required.']);
    }
    $salaryType = (int)($data['salary_type'] ?? 1);
    if (!in_array($salaryType, [1,2], true)) {
        json_error('Employee pay validation failed.', 422, ['salary_type'=>'Choose fixed monthly or per shift.']);
    }
    if ($staffType === 1) $salaryType = 1; // Managers use fixed monthly pay.

    $money = static function($raw, string $field) : string {
        $raw = trim((string)$raw);
        if ($raw === '') $raw = '0';
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/', $raw)) {
            json_error('Employee pay validation failed.', 422, [$field => 'Enter a nonnegative amount with up to two decimals.']);
        }
        $number = (float)$raw;
        if (!is_finite($number) || $number > 9999999999.99) {
            json_error('Employee pay validation failed.', 422, [$field=>'Amount exceeds permitted range.']);
        }
        return number_format($number, 2, '.', '');
    };
    $salary = $money($data['salary_amount'] ?? '0', 'salary_amount');
    if (in_array($staffType, [1,3], true) && (float)$salary <= 0) {
        json_error('Employee pay validation failed.', 422, ['salary_amount'=>'Enter an amount greater than zero.']);
    }
    $incentiveRaw = (string)($data['incentive_status'] ?? ($staffType === 3 ? '' : '0'));
    if ($staffType === 3 && !array_key_exists('bata_per_duty', $data)) {
        json_error('Employee pay validation failed.', 422, ['bata_per_duty'=>'Bata per duty is required (0 is allowed).']);
    }
    if (!in_array($incentiveRaw, ['0','1'], true)) {
        json_error('Employee pay validation failed.', 422, ['incentive_status'=>'Select incentive status.']);
    }
    $bata = $money($data['bata_per_duty'] ?? '0', 'bata_per_duty');
    return [
        ':joining_date'=>$joining === '' ? null : $joining,
        ':salary_type'=>$salaryType,
        ':salary_amount'=>$salary,
        ':incentive_status'=>(int)$incentiveRaw,
        ':bata_per_duty'=>$bata,
    ];
}

/** Platform employee_code uniqueness is also enforced by SQL index from migration 05. */
function employee_assert_platform_code_unique(string $code, int $exceptId = 0): void
{
    if ($exceptId > 0) {
        $stmt = db()->prepare('SELECT id FROM employees WHERE branch_id IS NULL AND employee_code=:code AND id<>:id LIMIT 1');
        $stmt->execute([':code'=>$code, ':id'=>$exceptId]);
    } else {
        $stmt = db()->prepare('SELECT id FROM employees WHERE branch_id IS NULL AND employee_code=:code LIMIT 1');
        $stmt->execute([':code'=>$code]);
    }
    if ($stmt->fetchColumn()) json_error('A platform employee already uses this employee code.', 409);
}

function employee_id_from_reference($value): int
{
    if (!is_string($value) || trim($value) === '') {
        json_error('Encrypted employee reference is required.', 422, ['ref' => 'Employee reference is required.']);
        return 0;
    }
    try {
        return decryptReference(trim($value), 'employee');
    } catch (Throwable $exception) {
        json_error($exception->getMessage(), 422, ['ref' => 'Invalid employee reference.']);
        return 0;
    }
}

function employee_record_for_user(array $user, int $employeeId): array
{
    $stmt = db()->prepare(
        'SELECT e.id, e.user_id, e.branch_id, e.employee_code, e.staff_type, e.joining_date, e.salary_type, e.salary_amount, e.incentive_status, e.bata_per_duty, e.name, e.email,
                e.mobile, e.pan, e.aadhaar, e.media_files, e.status,
                e.created_at, e.updated_at, u.role_id, u.username,
                u.status AS account_status, r.role_name, b.branch_name,
                b.company_id, c.company_name
         FROM employees e
         LEFT JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         LEFT JOIN branches b ON b.id = e.branch_id
         LEFT JOIN companies c ON c.id = b.company_id
         WHERE e.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $employeeId]);
    $employee = $stmt->fetch();
    if (!$employee) {
        json_error('Employee was not found.', 404);
    }
    if ((int)$user['role_type'] === 2) {
        if ($employee['branch_id'] !== null) json_error('Platform accounts can access only platform employees.', 403);
    } elseif ((int)$employee['branch_id'] !== (int)$user['branch_id']) {
        json_error('You cannot access an employee from another branch.', 403);
    }
    $employee['media_files'] = json_decode($employee['media_files'] ?: '[]', true);
    if (!is_array($employee['media_files'])) {
        $employee['media_files'] = [];
    }
    $employee['ref'] = encryptReference('employee', (int) $employee['id']);
    unset($employee['id']);
    return $employee;
}

function employee_options(array $user): void
{
    $branchId = employee_requested_branch($user);
    if ((int)$user['role_type'] === 2) {
        $branches = [];
        $rolesSql = 'SELECT id, role_name FROM roles WHERE role_type=2 AND company_id IS NULL AND status=1';
        $creatorStmt = db()->prepare('SELECT role_name FROM roles WHERE id=:id LIMIT 1');
        $creatorStmt->execute([':id'=>(int)$user['role_id']]);
        if (strcasecmp((string)$creatorStmt->fetchColumn(), 'Platform Admin') !== 0) {
            $rolesSql .= ' AND id='.(int)$user['role_id'];
        }
        $roles = db()->query($rolesSql.' ORDER BY role_name')->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $branch = employee_scope_record($user, $branchId);
        $branches = []; // Assignment is sourced from the login, never a user selector.
        $stmt = db()->prepare(
            'SELECT id, role_name FROM roles WHERE company_id=:company_id AND role_type=3 AND status=1 ORDER BY role_name'
        );
        $stmt->execute([':company_id'=>(int)$branch['company_id']]);
        $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    json_success('Employee form options loaded.', [
        'branches'=>$branches, 'roles'=>$roles, 'selected_branch_id'=>$branchId,
        'staff_types'=>employee_staff_types(),
        'current_user'=>[
            'role_type'=>(int)$user['role_type'],
            'branch_id'=>$branchId,
        ],
    ]);
}

function employee_result_item(array $row): array
{
    $reference = encryptReference('employee', (int) $row['id']);
    unset($row['id']);
    $row['ref'] = $reference;
    $row['edit_url'] = 'employee-form.php?ref=' . $reference;
    return $row;
}

$method = request_method();

// Shared list filters; branch permissions are enforced server-side on every request.
if ($method === 'GET' && isset($_GET['list_options'])) {
    $access = require_permission('employee-list.php', ACTION_VIEW);
    $user = $access['user'];
    $branchId = employee_requested_branch($user);
    if ((int)$user['role_type'] === 2) {
        $roles = db()->query(
            'SELECT id,role_name FROM roles WHERE role_type=2 AND company_id IS NULL AND status=1 ORDER BY role_name'
        )->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $scope = employee_scope_record($user, $branchId);
        $stmt = db()->prepare(
            'SELECT id,role_name FROM roles WHERE role_type=3 AND company_id=:company_id AND status=1 ORDER BY role_name'
        );
        $stmt->execute([':company_id'=>(int)$scope['company_id']]);
        $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    json_success('Employee filters loaded.', [
        'branches'=>[], 'roles'=>$roles, 'staff_types'=>employee_staff_types(),
        'current_user'=>['role_type'=>(int)$user['role_type'],'branch_id'=>$branchId]
    ]);
}

if ($method === 'GET' && isset($_GET['options'])) {
    $access = require_permission('employee-form.php', ACTION_VIEW);
    employee_options($access['user']);
}

// Employee detail page needs list View; salary/identity private fields still need form View.
if ($method === 'GET' && isset($_GET['detail_ref'])) {
    $access = require_permission('employee-list.php', ACTION_VIEW);
    $employee = employee_record_for_user($access['user'], employee_id_from_reference($_GET['detail_ref']));
    $formMenu = menu_by_path('employee-form.php');
    $formActions = effective_actions_for_menu($access['user'], $formMenu);
    $canViewPrivate = in_array(ACTION_VIEW, $formActions, true);
    $canEditEmployee = $canViewPrivate && in_array(ACTION_UPDATE, $formActions, true);
    if (!$canViewPrivate) {
        unset($employee['pan'], $employee['aadhaar'], $employee['salary_amount'],
            $employee['salary_type'], $employee['incentive_status'], $employee['bata_per_duty'],
            $employee['media_files']);
    }
    $canViewLedger = false;
    if ((int)$access['user']['role_type'] !== 2) {
        $menuStmt = db()->prepare('SELECT * FROM menus WHERE menu_path=:path AND status=1 LIMIT 1');
        $menuStmt->execute([':path'=>'salary-ledger.php']);
        $ledgerMenu = $menuStmt->fetch(PDO::FETCH_ASSOC);
        $canViewLedger = $ledgerMenu && in_array(
            ACTION_VIEW, effective_actions_for_menu($access['user'], $ledgerMenu), true
        );
    }
    $canCalculate = false;
    if ($canViewPrivate && $canViewLedger) {
        $attendanceMenuStmt = db()->prepare('SELECT * FROM menus WHERE menu_path=:path AND status=1 LIMIT 1');
        $attendanceMenuStmt->execute([':path'=>'attendance.php']);
        $attendanceMenu = $attendanceMenuStmt->fetch(PDO::FETCH_ASSOC);
        $canCalculate = $attendanceMenu && in_array(
            ACTION_VIEW, effective_actions_for_menu($access['user'], $attendanceMenu), true
        );
    }
    json_success('Employee details loaded.', [
        'employee'=>$employee,
        'can_view_private'=>$canViewPrivate,
        'can_edit_employee'=>$canEditEmployee,
        'can_view_salary_ledger'=>$canViewLedger,
        'can_calculate_salary'=>(bool)$canCalculate,
    ]);
}

if ($method === 'GET' && isset($_GET['ref'])) {
    $access = require_permission('employee-form.php', ACTION_VIEW);
    $employee = employee_record_for_user(
        $access['user'],
        employee_id_from_reference($_GET['ref'])
    );
    json_success('Employee loaded.', [
        'employee' => $employee,
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $access = require_permission('employee-list.php', ACTION_VIEW);
    $user = $access['user'];

    $branchId = employee_requested_branch($user, [], false);

    if ((int)$user['role_type'] !== 2 && $branchId === null) {
        $branchId = (int)$user['branch_id'];
    }

    $draw =
        isset($_GET['draw'])
            ? max(0, (int)$_GET['draw'])
            : 0;

    $start =
        isset($_GET['start'])
            ? max(0, (int)$_GET['start'])
            : 0;

    $lengthRaw =
        isset($_GET['length'])
            ? (int)$_GET['length']
            : 10;

    $length =
        $lengthRaw < 0
            ? 100000
            : max(1, min(100000, $lengthRaw));

    $searchValue = '';

    if (
        isset($_GET['search']) &&
        is_array($_GET['search']) &&
        isset($_GET['search']['value'])
    ) {
        $searchValue =
            trim(
                (string)$_GET['search']['value']
            );
    }

    $roleRaw =
        trim(
            (string)($_GET['role_id'] ?? '')
        );

    $staffRaw = trim((string)($_GET['staff_type'] ?? ''));
    $staffType = $staffRaw === '' ? null : employee_staff_type($staffRaw);

    $statusRaw =
        trim(
            (string)($_GET['status'] ?? '')
        );

    $baseFrom =
        ' FROM employees e
          LEFT JOIN users u ON u.id=e.user_id
          LEFT JOIN roles r ON r.id=u.role_id
          LEFT JOIN branches b ON b.id=e.branch_id
          LEFT JOIN companies c ON c.id=b.company_id';

    $baseWhere = [];
    $baseParams = [];

    if ((int)$user['role_type'] === 2) {
        $baseWhere[] = 'e.branch_id IS NULL';
    } else {
        $baseWhere[] = 'e.branch_id=:branch_id';
        $baseParams[':branch_id'] = $branchId;
    }

    // Stats and counts stay within the selected operational designation.
    if ($staffType !== null) {
        $baseWhere[] = 'e.staff_type=:base_staff_type';
        $baseParams[':base_staff_type'] = $staffType;
    }

    $where = $baseWhere;
    $params = $baseParams;

    if ($searchValue !== '') {
        $like = '%' . $searchValue . '%';

        $where[] =
            '(e.employee_code LIKE :search_code
              OR e.name LIKE :search_name
              OR COALESCE(e.email,\'\') LIKE :search_email
              OR COALESCE(e.mobile,\'\') LIKE :search_mobile
              OR COALESCE(u.username,\'\') LIKE :search_username
              OR COALESCE(r.role_name,\'\') LIKE :search_role
              OR b.branch_name LIKE :search_branch
              OR c.company_name LIKE :search_company)';

        $params[':search_code'] = $like;
        $params[':search_name'] = $like;
        $params[':search_email'] = $like;
        $params[':search_mobile'] = $like;
        $params[':search_username'] = $like;
        $params[':search_role'] = $like;
        $params[':search_branch'] = $like;
        $params[':search_company'] = $like;
    }

    if ($roleRaw !== '') {
        $roleId =
            positive_id(
                $roleRaw,
                'role_id'
            );

        $where[] = 'u.role_id=:role_id';
        $params[':role_id'] = $roleId;
    }

    if ($statusRaw !== '') {
        $status =
            normalize_status(
                $statusRaw
            );

        $where[] = 'e.status=:status';
        $params[':status'] = $status;
    }

    $bind = static function (
        PDOStatement $stmt,
        array $values
    ): void {
        foreach ($values as $key => $value) {
            $stmt->bindValue(
                $key,
                $value,
                is_int($value)
                    ? PDO::PARAM_INT
                    : PDO::PARAM_STR
            );
        }
    };

    $baseWhereSql =
        $baseWhere
            ? ' WHERE ' .
              implode(
                  ' AND ',
                  $baseWhere
              )
            : '';

    $whereSql =
        $where
            ? ' WHERE ' .
              implode(
                  ' AND ',
                  $where
              )
            : '';

    $totalStmt =
        db()->prepare(
            'SELECT COUNT(*)' .
            $baseFrom .
            $baseWhereSql
        );

    $bind(
        $totalStmt,
        $baseParams
    );

    $totalStmt->execute();

    $recordsTotal =
        (int)$totalStmt->fetchColumn();

    $filteredStmt =
        db()->prepare(
            'SELECT COUNT(*)' .
            $baseFrom .
            $whereSql
        );

    $bind(
        $filteredStmt,
        $params
    );

    $filteredStmt->execute();

    $recordsFiltered =
        (int)$filteredStmt->fetchColumn();

    $summaryStmt =
        db()->prepare(
            'SELECT
                COUNT(*) AS total_employees,
                COALESCE(SUM(CASE WHEN e.status=1 THEN 1 ELSE 0 END),0) AS active_employees,
                COALESCE(SUM(CASE WHEN e.status=0 THEN 1 ELSE 0 END),0) AS inactive_employees,
                COALESCE(SUM(CASE WHEN e.user_id IS NOT NULL THEN 1 ELSE 0 END),0) AS login_accounts' .
            $baseFrom .
            $whereSql
        );

    $bind(
        $summaryStmt,
        $params
    );

    $summaryStmt->execute();

    $summary =
        $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $orderColumns = [
        0 => 'e.employee_code',
        1 => 'e.name',
        2 => 'r.role_name',
        3 => 'u.username',
        4 => 'e.email',
        5 => 'e.status',
        6 => 'e.id'
    ];

    $orderIndex = 6;
    $orderDir = 'DESC';

    if (
        isset($_GET['order'][0]) &&
        is_array($_GET['order'][0])
    ) {
        $requestedIndex =
            isset($_GET['order'][0]['column'])
                ? (int)$_GET['order'][0]['column']
                : 6;

        if (
            isset(
                $orderColumns[
                    $requestedIndex
                ]
            )
        ) {
            $orderIndex =
                $requestedIndex;
        }

        $requestedDir =
            strtolower(
                (string)(
                    $_GET['order'][0]['dir'] ??
                    'desc'
                )
            );

        $orderDir =
            $requestedDir === 'asc'
                ? 'ASC'
                : 'DESC';
    }

    $sql =
        'SELECT
            e.id,
            e.user_id,
            e.branch_id,
            e.employee_code,
            e.staff_type,
            e.media_files,
            e.name,
            e.email,
            e.mobile,
            e.status,
            e.created_at,
            u.role_id,
            u.username,
            r.role_name,
            b.branch_name,
            b.company_id,
            c.company_name' .
        $baseFrom .
        $whereSql .
        ' ORDER BY ' .
        $orderColumns[$orderIndex] .
        ' ' .
        $orderDir .
        ' LIMIT :start,:length';

    $stmt =
        db()->prepare(
            $sql
        );

    $bind(
        $stmt,
        $params
    );

    $stmt->bindValue(
        ':start',
        $start,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':length',
        $length,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $rows =
        array_map(
            'employee_result_item',
            $stmt->fetchAll()
        );

    $formActions =
        effective_actions_for_menu(
            $user,
            menu_by_path(
                'employee-form.php'
            )
        );

    // No cross-business filter dropdown: authenticated scope is authoritative.
    $filterBranches = [];
    if ((int)$user['role_type'] === 2) {
        $roleStmt = db()->query(
            'SELECT DISTINCT r.id,r.role_name FROM employees e
             INNER JOIN users u ON u.id=e.user_id
             INNER JOIN roles r ON r.id=u.role_id
             WHERE e.branch_id IS NULL AND r.role_type=2 ORDER BY r.role_name'
        );
    } else {
        $roleStmt = db()->prepare(
            'SELECT DISTINCT r.id,r.role_name FROM employees e
             INNER JOIN users u ON u.id=e.user_id
             INNER JOIN roles r ON r.id=u.role_id
             WHERE e.branch_id=:branch_id ORDER BY r.role_name'
        );
        $roleStmt->execute([':branch_id'=>$branchId]);
    }
    $filterRoles = $roleStmt->fetchAll(PDO::FETCH_ASSOC);

    $canViewSalaryLedger = false;
    if ((int)$user['role_type'] !== 2) {
        $salaryMenuStmt = db()->prepare('SELECT * FROM menus WHERE menu_path=:path AND status=1 LIMIT 1');
        $salaryMenuStmt->execute([':path'=>'salary-ledger.php']);
        $salaryMenu = $salaryMenuStmt->fetch(PDO::FETCH_ASSOC);
        $canViewSalaryLedger = $salaryMenu && in_array(
            ACTION_VIEW, effective_actions_for_menu($user, $salaryMenu), true
        );
    }

    json_success(
        'Employee DataTable loaded.',
        [
            'datatable' => [
                'draw' => $draw,
                'recordsTotal' =>
                    $recordsTotal,
                'recordsFiltered' =>
                    $recordsFiltered,
                'data' => $rows,
            ],

            'summary' => [
                'total_employees' =>
                    (int)(
                        $summary[
                            'total_employees'
                        ] ?? 0
                    ),

                'active_employees' =>
                    (int)(
                        $summary[
                            'active_employees'
                        ] ?? 0
                    ),

                'inactive_employees' =>
                    (int)(
                        $summary[
                            'inactive_employees'
                        ] ?? 0
                    ),

                'login_accounts' =>
                    (int)(
                        $summary[
                            'login_accounts'
                        ] ?? 0
                    ),
            ],

            'filter_branches' =>
                $filterBranches,

            'filter_roles' =>
                $filterRoles,

            'list_actions' =>
                $access['actions'],

            'form_actions' =>
                $formActions,

            'can_view_salary_ledger' => $canViewSalaryLedger,

            'current_user' => [
                'role_type' =>
                    (int)$user['role_type'],

                'branch_id' =>
                    $user['branch_id'] === null
                        ? null
                        : (int)$user['branch_id'],
            ],
        ]
    );
}

if ($method === 'GET') {
    $access = require_permission('employee-list.php', ACTION_VIEW);
    $user = $access['user'];
    $branchId = employee_requested_branch($user, [], false);
    $sql =
        'SELECT e.id, e.employee_code, e.staff_type, e.name, e.email, e.mobile, e.status,
                e.created_at, u.username, r.role_name, b.branch_name, c.company_name
         FROM employees e
         LEFT JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         LEFT JOIN branches b ON b.id = e.branch_id
         LEFT JOIN companies c ON c.id = b.company_id';
    $params = [];
    if ((int)$user['role_type'] === 2) {
        $sql .= ' WHERE e.branch_id IS NULL';
    } else {
        $sql .= ' WHERE e.branch_id=:branch_id';
        $params[':branch_id'] = $branchId;
    }
    $sql .= ' ORDER BY e.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $employees = array_map('employee_result_item', $stmt->fetchAll());
    $formActions = effective_actions_for_menu($user, menu_by_path('employee-form.php'));
    json_success('Employees loaded.', [
        'employees' => $employees,
        'allowed_actions' => $access['actions'],
        'form_actions' => $formActions,
        'current_user' => ['role_type' => (int) $user['role_type']],
    ]);
}

/** Five-name quick add: one DB transaction, one branch, no login accounts. */
if ($method === 'POST' && isset($_POST['operation']) && $_POST['operation'] === 'bulk_add') {
    $access = require_permission('employee-form.php', ACTION_CREATE);
    $user = $access['user'];
    $data = request_data();
    $branchId = employee_requested_branch($user, $data);
    $branch = employee_scope_record($user, $branchId);
    $staffType = employee_staff_type($data['staff_type'] ?? null);
    $names = $data['names'] ?? null;
    if (!is_array($names) || count($names)>20 || count($names)===0) json_error('Enter up to 20 names.',422);
    $names = array_values(array_filter(array_map(static function($v){return is_string($v)?trim($v):'';},$names), static function($v){return $v!=='';}));
    if (!$names) json_error('Enter at least one employee name.',422);
    foreach ($names as $name) {
        if (mb_strlen($name)>150 || mb_strlen($name)<2) json_error('Employee names must be between 2 and 150 characters.',422);
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO employees (user_id,branch_id,employee_code,staff_type,name,email,mobile,pan,aadhaar,media_files,status,created_by,created_at,updated_at) VALUES (NULL,:branch,:code,:staff,:name,NULL,NULL,NULL,NULL,:media,1,:creator,NOW(),NOW())');
        $ids=[];
        foreach ($names as $name) {
            $stmt->execute([':branch'=>$branchId,':code'=>employee_new_code($pdo,$branchId),':staff'=>$staffType,':name'=>$name,':media'=>'[]',':creator'=>(int)$user['id']]);
            $ids[]=(int)$pdo->lastInsertId();
        }
        $pdo->commit();
        foreach ($ids as $id) audit_log((int)$user['id'], ACTION_CREATE, ['company_id'=>$branch['company_id'],'branch_id'=>$branchId,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id]);
        json_success(count($ids).' staff record(s) created. Complete their details and enable login later if needed.', ['count'=>count($ids)],201);
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') json_error('Duplicate employee code encountered. Try again.',409);
        throw $e;
    }
}

/** Deactivate/reactivate instead of deleting employee history. */
if ($method === 'POST' && isset($_POST['operation']) && $_POST['operation'] === 'status') {
    $access = require_permission('employee-form.php', ACTION_UPDATE);
    $user=$access['user']; $data=request_data();
    $id=employee_id_from_reference($data['ref'] ?? null);
    $employee=employee_record_for_user($user,$id);
    $status=normalize_status($data['status'] ?? null);
    $pdo=db();
    try {
        $pdo->beginTransaction();
        $sql = 'UPDATE employees SET status=:status,updated_at=NOW() WHERE id=:id AND branch_id ' .
               ($employee['branch_id'] === null ? 'IS NULL' : '= :branch');
        $params = [':status'=>$status,':id'=>$id];
        if ($employee['branch_id'] !== null) $params[':branch']=(int)$employee['branch_id'];
        $pdo->prepare($sql)->execute($params);
        // Disable linked login on deactivation. Do not auto-unlock separately suspended accounts.
        if ($status === 0 && !empty($employee['user_id'])) {
            $pdo->prepare('UPDATE users SET status=0,updated_at=NOW() WHERE id=:id')
                ->execute([':id'=>(int)$employee['user_id']]);
        }
        $pdo->commit();
        audit_log((int)$user['id'], ACTION_UPDATE, ['company_id'=>$employee['company_id'],'branch_id'=>$employee['branch_id'],'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id]);
        json_success($status ? 'Employee reactivated. If linked login was disabled, restore it separately through an authorized account update.' : 'Employee deactivated and linked login disabled.');
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

if ($method === 'POST') {
    $access = require_permission('employee-form.php', ACTION_CREATE);
    $user = $access['user'];
    $data = normalize_employee_data(request_data());
    require_fields($data, [

        'employee_code' => 'Employee code is required.',
        'name' => 'Employee name is required.',
    ]);
    validate_employee_data($data);
    $staffType = employee_staff_type($data['staff_type'] ?? 5);
    $pay = employee_pay_fields($data, $staffType);
    $createLogin = employee_login_requested($data);
    if ($createLogin) {
        require_fields($data, ['role_id'=>'Please select an employee role.','username'=>'Login username is required.','password'=>'Login password is required.']);
        require_strong_password($data['password']);
    }
    $branchId = employee_requested_branch($user, $data);
    $branch = employee_scope_record($user, $branchId);
    $roleId = $createLogin ? positive_id($data['role_id'], 'role_id') : null;
    if ($createLogin) employee_role_for_scope($roleId, $user, $branch);
    $status = isset($data['status']) ? normalize_status($data['status']) : 1;
    if ($branchId === null) employee_assert_platform_code_unique(trim((string)$data['employee_code']));
    $media = save_form_uploads('media_files', 'employees', 0, 10);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $employeeUserId = null;
        if ($createLogin) {
        $stmt = $pdo->prepare(
            'INSERT INTO users
             (company_id, branch_id, role_id, name, username, email, mobile,
              password_hash, status, created_by, created_at, updated_at)
             VALUES (:company_id, :branch_id, :role_id, :name, :username, :email,
                     :mobile, :password_hash, :status, :created_by, NOW(), NOW())'
        );
        $stmt->execute([
            ':company_id' => $branch['company_id'],
            ':branch_id' => $branchId,
            ':role_id' => $roleId,
            ':name' => trim((string) $data['name']),
            ':username' => trim((string) $data['username']),
            ':email' => isset($data['email']) ? trim((string) $data['email']) : null,
            ':mobile' => isset($data['mobile']) ? trim((string) $data['mobile']) : null,
            ':password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
            ':status' => $status,
            ':created_by' => (int) $user['id'],
        ]);
        $employeeUserId = (int) $pdo->lastInsertId();

        }

        $stmt = $pdo->prepare(
            'INSERT INTO employees
             (user_id, branch_id, employee_code, staff_type, joining_date, salary_type, salary_amount, incentive_status, bata_per_duty, name, email, mobile, pan, aadhaar,
              media_files, status, created_by, created_at, updated_at)
             VALUES (:user_id, :branch_id, :employee_code, :staff_type, :joining_date, :salary_type, :salary_amount, :incentive_status, :bata_per_duty, :name, :email, :mobile,
                     :pan, :aadhaar, :media_files, :status, :created_by, NOW(), NOW())'
        );
        $stmt->execute([
            ':user_id' => $employeeUserId,
            ':staff_type' => $staffType,
            ...$pay,
            ':branch_id' => $branchId,
            ':employee_code' => trim((string) $data['employee_code']),
            ':name' => trim((string) $data['name']),
            ':email' => isset($data['email']) ? trim((string) $data['email']) : null,
            ':mobile' => isset($data['mobile']) ? trim((string) $data['mobile']) : null,
            ':pan' => isset($data['pan']) ? strtoupper(trim((string) $data['pan'])) : null,
            ':aadhaar' => isset($data['aadhaar']) ? trim((string) $data['aadhaar']) : null,
            ':media_files' => json_encode($media),
            ':status' => $status,
            ':created_by' => (int) $user['id'],
        ]);
        $employeeId = (int) $pdo->lastInsertId();
        $pdo->commit();

        audit_log((int) $user['id'], ACTION_CREATE, [
            'company_id' => $branch['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'record_id' => $employeeId,
        ]);
        json_success($createLogin ? 'Employee and login account created.' : 'Employee created without login.', [
            'ref' => encryptReference('employee', $employeeId),
        ], 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            json_error('Employee code or username already exists.', 409);
        }
        throw $exception;
    }
}

if ($method === 'PUT') {
    $access = require_permission('employee-form.php', ACTION_UPDATE);
    $user = $access['user'];
    $data = normalize_employee_data(request_data());
    require_fields($data, [
        'ref' => 'Employee reference is required.',

        'employee_code' => 'Employee code is required.',
        'name' => 'Employee name is required.',
    ]);
    validate_employee_data($data);
    $staffType = employee_staff_type($data['staff_type'] ?? 5);
    $pay = employee_pay_fields($data, $staffType);
    $employeeId = employee_id_from_reference($data['ref']);
    $old = employee_record_for_user($user, $employeeId);
    $branchId = $old['branch_id'] === null ? null : (int)$old['branch_id'];
    $branch = employee_scope_record($user, $branchId);
    $createLogin = employee_login_requested($data, !empty($old['user_id']));
    if ($createLogin) require_fields($data, ['role_id'=>'Please select an employee role.','username'=>'Login username is required.']);
    $roleId = $createLogin ? positive_id($data['role_id'], 'role_id') : null;
    if ($createLogin) employee_role_for_scope($roleId, $user, $branch);
    $status = isset($data['status']) ? normalize_status($data['status']) : (int) $old['status'];
    if ($branchId === null) employee_assert_platform_code_unique(trim((string)$data['employee_code']), $employeeId);
    $oldMedia = is_array($old['media_files']) ? $old['media_files'] : [];
    $newMedia = save_form_uploads('media_files', 'employees', 0, 10);
    $media = array_values(array_merge($oldMedia, $newMedia));

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $employeeUserId = empty($old['user_id']) ? null : (int) $old['user_id'];
        if ($createLogin) {
        if ($employeeUserId === null) {
            require_fields($data, [
                'password' => 'Login password is required for this employee.',
            ]);
            require_strong_password($data['password']);
            $stmt = $pdo->prepare(
                'INSERT INTO users
                 (company_id, branch_id, role_id, name, username, email, mobile,
                  password_hash, status, created_by, created_at, updated_at)
                 VALUES (:company_id, :branch_id, :role_id, :name, :username, :email,
                         :mobile, :password_hash, :status, :created_by, NOW(), NOW())'
            );
            $stmt->execute([
                ':company_id' => $branch['company_id'], ':branch_id' => $branchId,
                ':role_id' => $roleId, ':name' => trim((string) $data['name']),
                ':username' => trim((string) $data['username']),
                ':email' => isset($data['email']) ? trim((string) $data['email']) : null,
                ':mobile' => isset($data['mobile']) ? trim((string) $data['mobile']) : null,
                ':password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
                ':status' => $status, ':created_by' => (int) $user['id'],
            ]);
            $employeeUserId = (int) $pdo->lastInsertId();
        } else {
            $sql =
                'UPDATE users SET company_id = :company_id, branch_id = :branch_id,
                 role_id = :role_id, name = :name, username = :username, email = :email,
                 mobile = :mobile, status = :status, updated_at = NOW()';
            $params = [
                ':company_id' => $branch['company_id'], ':branch_id' => $branchId,
                ':role_id' => $roleId, ':name' => trim((string) $data['name']),
                ':username' => trim((string) $data['username']),
                ':email' => isset($data['email']) ? trim((string) $data['email']) : null,
                ':mobile' => isset($data['mobile']) ? trim((string) $data['mobile']) : null,
                ':status' => $status, ':id' => $employeeUserId,
            ];
            if (isset($data['password']) && (string) $data['password'] !== '') {
                require_strong_password($data['password']);
                $sql .= ', password_hash = :password_hash';
                $params[':password_hash'] = password_hash((string) $data['password'], PASSWORD_BCRYPT);
            }
            $sql .= ' WHERE id = :id';
            $pdo->prepare($sql)->execute($params);
        }

        }

        $stmt = $pdo->prepare(
            'UPDATE employees SET user_id = :user_id, branch_id = :branch_id,
             employee_code = :employee_code, staff_type = :staff_type, joining_date = :joining_date, salary_type = :salary_type, salary_amount = :salary_amount, incentive_status = :incentive_status, bata_per_duty = :bata_per_duty, name = :name, email = :email,
             mobile = :mobile, pan = :pan, aadhaar = :aadhaar,
             media_files = :media_files, status = :status, updated_at = NOW()
             WHERE id = :id AND branch_id <=> :scope_branch'
        );
        $stmt->execute([
            ':user_id' => $employeeUserId, ':branch_id' => $branchId,
            ':employee_code' => trim((string) $data['employee_code']), ':staff_type'=>$staffType,
            ...$pay,
            ':name' => trim((string) $data['name']),
            ':email' => isset($data['email']) ? trim((string) $data['email']) : null,
            ':mobile' => isset($data['mobile']) ? trim((string) $data['mobile']) : null,
            ':pan' => isset($data['pan']) ? strtoupper(trim((string) $data['pan'])) : null,
            ':aadhaar' => isset($data['aadhaar']) ? trim((string) $data['aadhaar']) : null,
            ':media_files' => json_encode($media), ':status' => $status, ':id' => $employeeId, ':scope_branch'=>$branchId,
        ]);
        $pdo->commit();

        audit_log((int) $user['id'], ACTION_UPDATE, [
            'company_id' => $branch['company_id'], 'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'], 'record_id' => $employeeId,
            'old_data' => ['staff_type'=>(int)$old['staff_type']], 'new_data'=>['staff_type'=>$staffType],
        ]);
        json_success($createLogin ? 'Employee and login account updated.' : 'Employee updated without login.', [
            'ref' => encryptReference('employee', $employeeId),
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            json_error('Employee code or username already exists.', 409);
        }
        throw $exception;
    }
}

// Delete only employees without a linked account or operational/financial history.
// DELETE permission is separate from Update; scope is enforced on the server.
if ($method === 'DELETE') {
    $access = require_permission('employee-list.php', ACTION_DELETE);
    $user = $access['user'];
    $payload = request_data();
    $employeeId = employee_id_from_reference($payload['ref'] ?? '');
    $pdo = db();

    try {
        $pdo->beginTransaction();
        // Lock the record while validating dependencies.
        $lock = $pdo->prepare('SELECT id, user_id, branch_id FROM employees WHERE id=:id FOR UPDATE');
        $lock->execute([':id'=>$employeeId]);
        $row = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            json_error('Employee not found.', 404);
        }
        $isPlatform = (int)$user['role_type'] === 2;
        $owned = $isPlatform ? $row['branch_id'] === null :
            $row['branch_id'] !== null && (int)$row['branch_id'] === (int)$user['branch_id'];
        if (!$owned) {
            $pdo->rollBack();
            json_error('You cannot delete an employee outside your login scope.', 403);
        }
        if ($row['user_id'] !== null) {
            $pdo->rollBack();
            json_error('This employee has a linked login account. Deactivate the employee instead of deleting it.', 409);
        }

        // Discover all employee_id references, including newer fuel/attendance modules.
        // These table names come from trusted database metadata and are validated before use.
        $dependencyStmt = $pdo->query(
            "SELECT TABLE_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME='employee_id' AND TABLE_NAME <> 'employees'
             GROUP BY TABLE_NAME"
        );
        foreach ($dependencyStmt->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
            if (!preg_match('/^[A-Za-z0-9_]+$/D', $tableName)) continue;
            $check = $pdo->prepare('SELECT 1 FROM `'.$tableName.'` WHERE employee_id=:employee_id LIMIT 1');
            $check->execute([':employee_id'=>$employeeId]);
            if ($check->fetchColumn()) {
                $pdo->rollBack();
                json_error('This employee has related records in '.$tableName.'. Deactivate instead; attendance and salary history must be retained.', 409);
            }
        }

        $old = employee_record_for_user($user, $employeeId);
        // Do not remove uploaded files: other records or audit history may reference them.
        $delete = $pdo->prepare('DELETE FROM employees WHERE id=:id AND '.($isPlatform ? 'branch_id IS NULL' : 'branch_id=:branch'));
        $deleteParams = [':id'=>$employeeId];
        if (!$isPlatform) $deleteParams[':branch'] = (int)$user['branch_id'];
        $delete->execute($deleteParams);
        if ($delete->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Employee could not be deleted. Reload the list and retry.', 409);
        }
        $pdo->commit();
        audit_log((int)$user['id'], ACTION_DELETE, [
            'company_id'=>$isPlatform ? null : (int)($old['company_id'] ?? 0),
            'branch_id'=>$row['branch_id'] === null ? null : (int)$row['branch_id'],
            'menu_id'=>(int)$access['menu']['id'],
            'record_id'=>$employeeId,
            'old_data'=>$old,
        ]);
        json_success('Employee deleted successfully.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Employee deletion failed: '.$e->getMessage());
        json_error('Employee cannot be deleted because it is referenced by another record. Deactivate instead.', 409);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Employee deletion failed: '.$e->getMessage());
        json_error('Unable to delete employee.', 500);
    }
}

json_error('Method not allowed.', 405);
