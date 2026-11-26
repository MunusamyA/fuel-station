<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (request_method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

/* Revoke the entire JWT renewal family, including any copied access token. */
$payload = require_auth_payload();
$user = require_user();
auth_revoke_session($payload, (int) $user['id']);
json_success('Logout successful.');
