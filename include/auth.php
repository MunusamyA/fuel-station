<?php
declare(strict_types=1);

function base64url_encode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function base64url_decode(string $value): string
{
    // Require canonical URL-safe Base64; ignore no stray or ambiguous characters.
    if ($value === '' || strlen($value) > 8192 ||
        !preg_match('/^[A-Za-z0-9_-]+$/D', $value)) {
        throw new RuntimeException('Invalid token encoding.');
    }
    $original = $value;
    $padding = strlen($value) % 4;
    if ($padding > 0) {
        $value .= str_repeat('=', 4 - $padding);
    }
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if ($decoded === false || base64url_encode($decoded) !== $original) {
        throw new RuntimeException('Invalid token encoding.');
    }
    return $decoded;
}

/**
 * Maximum lifetime of one login. Stored as a configuration value in app_settings.
 * Existing legacy token_expiry_minutes is used as a fallback so upgrades are safe.
 */
function auth_absolute_login_expiry_minutes($branchId = null): int
{
    $fallback = max(1, (int) env_value('TOKEN_EXPIRY_HOURS', 24)) * 60;
    $legacy = (int) app_setting('token_expiry_minutes', $fallback, $branchId);
    $minutes = (int) app_setting('absolute_login_expiry_minutes', $legacy, $branchId);
    return max(5, min(43200, $minutes));
}

/**
 * Rolling inactivity window. Stored as a configuration value in app_settings.
 * Existing legacy idle_timeout_minutes is used as a fallback so upgrades are safe.
 */
function auth_idle_expiry_minutes($branchId = null): int
{
    $fallback = (int) env_value('IDLE_TIMEOUT_MINUTES', 60);
    $fallback = max(5, min(10080, $fallback));
    $legacy = (int) app_setting('idle_timeout_minutes', $fallback, $branchId);
    $minutes = (int) app_setting('idle_expiry_minutes', $legacy, $branchId);
    return max(5, min(10080, $minutes));
}

/* Backward-compatible helper names used by older pages/APIs. */
function auth_token_expiry_minutes($branchId = null): int
{
    return auth_absolute_login_expiry_minutes($branchId);
}

function auth_idle_timeout_minutes($branchId = null): int
{
    return auth_idle_expiry_minutes($branchId);
}

/**
 * Bind JWTs to the current password hash without storing token/session rows.
 * Password updates invalidate all older tokens at the next API request.
 */
function auth_password_stamp(string $passwordHash): string
{
    return hash_hmac('sha256', $passwordHash, (string) env_value('TOKEN_SECRET', ''));
}

/** Verify one consistent, active user / role / company / branch hierarchy. */
function auth_account_scope_error(array $user): ?string
{
    if ((int) ($user['status'] ?? 0) !== 1 || (int) ($user['role_status'] ?? 0) !== 1) {
        return 'User account is inactive or unavailable.';
    }
    $type = (int) ($user['role_type'] ?? 0);
    if ($type === 2) {
        if ($user['company_id'] !== null || $user['branch_id'] !== null ||
            $user['role_company_id'] !== null) {
            return 'Invalid platform account assignment.';
        }
        return null;
    }
    if (!in_array($type, [1, 3], true) || $user['company_id'] === null ||
        $user['branch_id'] === null || (int) ($user['company_status'] ?? 0) !== 1 ||
        (int) ($user['branch_status'] ?? 0) !== 1) {
        return 'Invalid or inactive company/branch assignment.';
    }
    if ((int) ($user['branch_company_id'] ?? 0) !== (int) $user['company_id'] ||
        (int) ($user['branch_plan_role_type'] ?? 0) !== 1 ||
        (int) ($user['branch_plan_role_status'] ?? 0) !== 1 ||
        $user['branch_plan_role_company_id'] !== null) {
        return 'Invalid company/branch plan assignment.';
    }
    if ($type === 1 && ((int) $user['role_id'] !== (int) $user['branch_plan_role_id'] ||
        $user['role_company_id'] !== null)) {
        return 'Branch administrator role is no longer valid.';
    }
    if ($type === 3 && (int) ($user['role_company_id'] ?? 0) !== (int) $user['company_id']) {
        return 'Employee role belongs to another company.';
    }
    return null;
}

/**
 * Issue a stateless signed token.
 *
 * exp          = rolling idle expiry
 * absolute_exp = fixed maximum login expiry
 * login_iat    = original login time and never changes during idle renewal
 * iat          = time this particular signed token was issued
 */
function issue_auth_token(
    int $userId,
    $branchId,
    ?int $absoluteExpiresAt = null,
    ?int $loginIssuedAt = null,
    ?string $sessionId = null
): array {
    $secret = (string) env_value('TOKEN_SECRET', '');
    if (strlen($secret) < 32) {
        throw new RuntimeException('TOKEN_SECRET must contain at least 32 characters.');
    }

    if ($sessionId === null) {
        $sessionId = bin2hex(random_bytes(16));
    }
    if (!preg_match('/^[a-f0-9]{32}$/D', $sessionId)) {
        throw new RuntimeException('Invalid authentication session.');
    }

    $now = time();
    $loginIssuedAt = $loginIssuedAt !== null && $loginIssuedAt > 0 ? $loginIssuedAt : $now;

    if ($absoluteExpiresAt === null) {
        $absoluteMinutes = auth_absolute_login_expiry_minutes($branchId);
        $absoluteExpiresAt = $loginIssuedAt + ($absoluteMinutes * 60);
    }

    if ($absoluteExpiresAt <= $now) {
        throw new RuntimeException('Your login has reached its maximum duration. Please login again.');
    }

    $idleMinutes = auth_idle_expiry_minutes($branchId);
    $idleExpiresAt = min($now + ($idleMinutes * 60), $absoluteExpiresAt);
    $passwordStmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
    $passwordStmt->execute([':id' => $userId]);
    $passwordHash = $passwordStmt->fetchColumn();
    if (!is_string($passwordHash) || $passwordHash === '') {
        throw new RuntimeException('User account is unavailable.');
    }

    $header = ['typ' => 'JWT', 'alg' => 'HS256'];
    $payload = [
        'sub' => $userId,
        'bid' => $branchId === null ? 0 : (int) $branchId,
        'iat' => $now,
        'login_iat' => $loginIssuedAt,
        'exp' => $idleExpiresAt,
        'absolute_exp' => $absoluteExpiresAt,
        'pwdv' => auth_password_stamp($passwordHash),
        'sid' => $sessionId,
    ];

    $unsigned = base64url_encode((string) json_encode($header)) . '.' .
        base64url_encode((string) json_encode($payload));
    $signature = hash_hmac('sha256', $unsigned, $secret, true);
    $token = $unsigned . '.' . base64url_encode($signature);

    return [
        'token' => $token,
        'payload' => $payload,
        'idle_expiry_minutes' => $idleMinutes,
        'idle_expires_at' => $idleExpiresAt,
        'absolute_expires_at' => $absoluteExpiresAt,
        'absolute_login_expiry_minutes' => max(1, (int) ceil(($absoluteExpiresAt - $loginIssuedAt) / 60)),
    ];
}

/** Backward-compatible token creator for code that only needs the token string. */
function create_auth_token(int $userId, $branchId): string
{
    $issued = issue_auth_token($userId, $branchId);
    return (string) $issued['token'];
}

/** A shared session family ID ties all inactivity-renewed JWTs to one logout. */
function auth_session_revocation_key(string $sessionId): string
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $sessionId)) {
        throw new RuntimeException('Invalid authentication session.');
    }
    return 'jwt_revoked_session_' . hash('sha256', $sessionId);
}

/** No cache: a logout must take effect on the next authenticated request. */
function auth_session_is_revoked(string $sessionId): bool
{
    $stmt = db()->prepare(
        'SELECT setting_value FROM app_settings
         WHERE branch_id IS NULL AND setting_key = :key LIMIT 1'
    );
    $stmt->execute([':key' => auth_session_revocation_key($sessionId)]);
    $until = $stmt->fetchColumn();
    return $until !== false && ctype_digit((string) $until) && (int) $until > time();
}

/** Persist a logout marker in the existing app_settings table; no extra table. */
function auth_revoke_session(array $payload, int $userId): void
{
    $key = auth_session_revocation_key((string) $payload['sid']);
    $expires = (string) (int) $payload['absolute_exp'];
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT id FROM app_settings WHERE branch_id IS NULL AND setting_key = :key LIMIT 1'
    );
    $stmt->execute([':key' => $key]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        $update = $pdo->prepare(
            'UPDATE app_settings SET setting_value = :expires, updated_by = :user_id,
             updated_at = NOW() WHERE id = :id'
        );
        $update->execute([':expires' => $expires, ':user_id' => $userId, ':id' => (int) $existing]);
    } else {
        $insert = $pdo->prepare(
            'INSERT INTO app_settings (branch_id, setting_key, setting_value,
             description, updated_by, created_at, updated_at)
             VALUES (NULL, :key, :expires, :description, :user_id, NOW(), NOW())'
        );
        $insert->execute([
            ':key' => $key,
            ':expires' => $expires,
            ':description' => 'Revoked JWT login session (automatic expiry).',
            ':user_id' => $userId,
        ]);
    }
    // Only remove markers after their JWT family has reached absolute expiry.
    $cleanup = $pdo->prepare(
        "DELETE FROM app_settings WHERE branch_id IS NULL
         AND LEFT(setting_key, 20) = 'jwt_revoked_session_'
         AND CAST(setting_value AS UNSIGNED) <= :now"
    );
    $cleanup->execute([':now' => time()]);
}

function verify_auth_token(string $token): array
{
    if ($token === '' || strlen($token) > 8192) {
        throw new RuntimeException('Invalid authentication token.');
    }
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        throw new RuntimeException('Invalid authentication token.');
    }

    $header = json_decode(base64url_decode($parts[0]), true);
    $payload = json_decode(base64url_decode($parts[1]), true);
    if (!is_array($header) || !is_array($payload) ||
        ($header['typ'] ?? null) !== 'JWT' || ($header['alg'] ?? null) !== 'HS256') {
        throw new RuntimeException('Invalid authentication token.');
    }

    $secret = (string) env_value('TOKEN_SECRET', '');
    if (strlen($secret) < 32) {
        throw new RuntimeException('TOKEN_SECRET must contain at least 32 characters.');
    }

    $expected = hash_hmac('sha256', $parts[0] . '.' . $parts[1], $secret, true);
    $received = base64url_decode($parts[2]);
    if (strlen($received) !== 32 || !hash_equals($expected, $received)) {
        throw new RuntimeException('Authentication token signature is invalid.');
    }

    $requiredNumbers = ['sub', 'bid', 'iat', 'login_iat', 'exp', 'absolute_exp'];
    foreach ($requiredNumbers as $key) {
        if (!array_key_exists($key, $payload) || !is_int($payload[$key])) {
            throw new RuntimeException('Invalid authentication token.');
        }
    }
    if (!isset($payload['sid']) || !is_string($payload['sid']) ||
        !preg_match('/^[a-f0-9]{32}$/D', $payload['sid'])) {
        throw new RuntimeException('Please login again to renew your security session.');
    }
    if (!isset($payload['pwdv']) || !is_string($payload['pwdv']) ||
        !preg_match('/^[a-f0-9]{64}$/D', $payload['pwdv'])) {
        throw new RuntimeException('Your authentication token must be renewed. Please login again.');
    }

    $userId = $payload['sub'];
    $issuedAt = (int) $payload['iat'];
    $loginIssuedAt = (int) $payload['login_iat'];
    $idleExpiresAt = (int) $payload['exp'];
    $absoluteExpiresAt = (int) $payload['absolute_exp'];

    if ($userId <= 0 || $payload['bid'] < 0 || $loginIssuedAt <= 0 ||
        $issuedAt < $loginIssuedAt || $idleExpiresAt <= $issuedAt ||
        $absoluteExpiresAt <= $loginIssuedAt || $idleExpiresAt > $absoluteExpiresAt) {
        throw new RuntimeException('Invalid authentication token.');
    }

    $now = time();
    // Allow small clock skew, but reject tokens allegedly issued in the future.
    if ($issuedAt > $now + 60 || $loginIssuedAt > $now + 60) {
        throw new RuntimeException('Invalid authentication token timestamp.');
    }
    if ($absoluteExpiresAt <= $now) {
        throw new RuntimeException('Your login has reached its maximum duration. Please login again.');
    }
    if ($idleExpiresAt <= $now) {
        throw new RuntimeException('Your session expired due to inactivity. Please login again.');
    }
    if (auth_session_is_revoked($payload['sid'])) {
        throw new RuntimeException('This login session was signed out. Please login again.');
    }

    return $payload;
}

/**
 * Extend only the idle window. The original absolute_exp and login_iat are preserved.
 */
function renew_auth_token(array $payload): array
{
    if (!isset($payload['sub'], $payload['bid'], $payload['login_iat'], $payload['absolute_exp'])) {
        throw new RuntimeException('Invalid authentication token.');
    }

    $branchId = (int) $payload['bid'] === 0 ? null : (int) $payload['bid'];
    return issue_auth_token(
        (int) $payload['sub'],
        $branchId,
        (int) $payload['absolute_exp'],
        (int) $payload['login_iat'],
        (string) $payload['sid']
    );
}

function bearer_token(): string
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $header = (string) $value;
                break;
            }
        }
    }
    if (strlen($header) > 8250 ||
        !preg_match('/^Bearer[ \t]+([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/iD', trim($header), $matches)) {
        json_error('Bearer token is required.', 401);
        return '';
    }
    return trim($matches[1]);
}

function require_auth_payload(): array
{
    static $payload = null;
    if (is_array($payload)) {
        return $payload;
    }

    try {
        $payload = verify_auth_token(bearer_token());
    } catch (Throwable $exception) {
        json_error($exception->getMessage(), 401);
        return [];
    }
    return $payload;
}

function require_user(): array
{
    static $user = null;
    if (is_array($user)) {
        return $user;
    }

    $payload = require_auth_payload();
    $stmt = db()->prepare(
        'SELECT u.*, r.role_name, r.role_type, r.status AS role_status,
                r.company_id AS role_company_id,
                c.company_name, c.status AS company_status,
                b.branch_name, b.status AS branch_status,
                b.company_id AS branch_company_id,
                b.role_id AS branch_plan_role_id,
                bp.role_type AS branch_plan_role_type,
                bp.status AS branch_plan_role_status,
                bp.company_id AS branch_plan_role_company_id
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN companies c ON c.id = u.company_id
         LEFT JOIN branches b ON b.id = u.branch_id
         LEFT JOIN roles bp ON bp.id = b.role_id
         WHERE u.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $payload['sub']]);
    $user = $stmt->fetch();

    if (!$user) {
        json_error('User account is inactive or unavailable.', 401);
    }
    $scopeError = auth_account_scope_error($user);
    if ($scopeError !== null) {
        json_error($scopeError, 403);
    }
    if (!hash_equals(auth_password_stamp((string) $user['password_hash']), (string) $payload['pwdv'])) {
        json_error('Your account credentials have changed. Please login again.', 401);
    }

    $currentBranchId = $user['branch_id'] === null ? 0 : (int) $user['branch_id'];
    if ($currentBranchId !== (int) $payload['bid']) {
        json_error('User branch assignment has changed. Please login again.', 401);
    }

    unset($user['password_hash']);
    return $user;
}

function require_platform_user(): array
{
    $user = require_user();
    if ((int) $user['role_type'] !== 2) {
        json_error('Platform access is required.', 403);
    }
    return $user;
}
