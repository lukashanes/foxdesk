<?php

$root = getenv('FOXDESK_TEST_SOURCE') ?: dirname(__DIR__);
require $root . '/includes/auth.php';
require $root . '/includes/security-helpers.php';

function column_exists($table, $column) { return false; }
function table_exists($table) { return $table === 'api_token_audit_logs'; }
function db_fetch_one($sql, $params) { return ['id' => 17, 'role' => 'agent', 'is_active' => 1]; }
function foxdesk_db_datetime() { return '2026-12-21 10:00:00'; }
function db_insert($table, $row) { $GLOBALS['written'][] = [$table, $row]; }

$written = [];
$_SESSION = [];
$GLOBALS['api_token_row'] = ['id' => 2];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_USER_AGENT'] = 'TEST-user-agent';
$_SERVER['HTTP_X_REQUEST_ID'] = 'TEST-request-id';
$_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'TEST-idempotency-key';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer TEST-token';
$_POST = ['body' => 'TEST-private-body'];

api_token_log_action('agent-log-time', [], 401);
if ($written) {
    throw new RuntimeException('An anonymous request created an API audit row.');
}

$_SESSION['user_id'] = 17;
api_token_log_action('agent-log-time', ['time_entry_id' => 31], 200);
[$table, $row] = $written[0];
if (count($written) !== 1 || $table !== 'api_token_audit_logs' || $row['method'] !== 'POST'
    || $row['user_id'] !== 17 || $row['resource_id'] !== 31
    || $row['request_id'] !== hash('sha256', 'TEST-request-id')
    || $row['idempotency_key'] !== hash('sha256', 'TEST-idempotency-key')
    || str_contains(json_encode($row), 'TEST-')) {
    throw new RuntimeException('API audit retained raw request data or lost its event metadata.');
}
echo "API audit records only authenticated, safe event metadata\n";
