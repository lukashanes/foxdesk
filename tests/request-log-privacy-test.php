<?php

require __DIR__ . '/security-request-fixture.php';

$request = <<<'PHP'
<?php
$scenario = $argv[1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/index.php?token=TEST-url-token';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer TEST-api-token';
$_SERVER['HTTP_COOKIE'] = 'PHPSESSID=TEST-session';
$_COOKIE = ['foxdesk_remember' => 'TEST-remember-token'];
$_GET = [
    'page' => $scenario === 'anonymous' ? 'report-public' : 'admin',
    'section' => 'TEST-private-section',
    'action' => 'TEST-private-action',
    'token' => 'TEST-report-token',
    'code' => 'TEST-callback-code',
];
$_POST = [
    'password' => 'TEST-password', 'code' => 'TEST-2fa-code',
    'description' => 'TEST-form-content', 'nested' => ['reset_token' => 'TEST-reset-token'],
];
require __DIR__ . '/index.php';
PHP;

$functions = <<<'PHP'
<?php
require_once __DIR__ . '/security-helpers.php';
function ensure_page_views_table() { return true; }
function db_insert($table, $row) {
    file_put_contents(BASE_PATH . '/rows.jsonl', json_encode([$table, $row]) . PHP_EOL, FILE_APPEND);
}
function debug_log($message, $context, $level, $channel) {
    db_insert('debug_log', ['message' => $message, 'context' => $context,
        'channel' => $channel, 'user_id' => $_SESSION['user_id'] ?? null]);
}
PHP;

$auth = <<<'PHP'
<?php
function current_user() { return isset($_SESSION['user_id']) ? ['id' => $_SESSION['user_id'], 'role' => 'admin'] : null; }
function is_logged_in() { return current_user() !== null; }
function is_admin() { return is_logged_in(); }
function auth_requires_2fa_setup() { return false; }
PHP;

$endpoint = <<<'PHP'
<?php
if ($scenario === 'error') {
    trigger_error('TEST-native-error-with-form-data', E_USER_WARNING);
    throw new RuntimeException('TEST-exception-with-reset-token');
}
echo 'Handled';
PHP;

$root = security_fixture_app(['index.php', 'includes/security-helpers.php', 'includes/runtime-error-log.php'], [
    'request.php' => $request,
    'config.php' => '<?php',
    'includes/database.php' => '<?php class FoxDeskDatabaseUpgradeRequired extends RuntimeException {}',
    'includes/session-bootstrap.php' => '<?php function foxdesk_bootstrap_session() { $_SESSION = $GLOBALS["scenario"] === "anonymous" ? [] : ["user_id" => 17]; }',
    'includes/functions.php' => $functions,
    'includes/auth.php' => $auth,
    'pages/admin/statuses.php' => $endpoint,
    'pages/report-public.php' => $endpoint,
]);

[$body] = security_fixture_request($root, 'anonymous');
if ($body !== 'Handled' || is_file($root . '/rows.jsonl')) {
    throw new RuntimeException('An anonymous request created a request or page-view row.');
}

[$body] = security_fixture_request($root, 'authenticated');
$rows = file($root . '/rows.jsonl', FILE_IGNORE_NEW_LINES);
[$table, $request_row] = json_decode($rows[0], true, 512, JSON_THROW_ON_ERROR);
[$views, $view] = json_decode($rows[1], true, 512, JSON_THROW_ON_ERROR);
if ($body !== 'Handled' || count($rows) !== 2 || $table !== 'debug_log' || $views !== 'page_views'
    || $request_row !== ['message' => 'Request', 'context' => ['method' => 'POST'], 'channel' => 'request', 'user_id' => 17]
    || $view['user_id'] !== 17 || $view['page'] !== 'admin' || $view['section'] !== null) {
    throw new RuntimeException('Unexpected authenticated request metadata.');
}

[$body, $errors] = security_fixture_request($root, 'error');
if ($body !== 'An unexpected error occurred.' || substr_count($errors, 'FoxDesk PHP error') !== 2
    || str_contains($errors . file_get_contents($root . '/rows.jsonl'), 'TEST-')) {
    throw new RuntimeException('Request input escaped into PHP diagnostics or request records.');
}
echo "Request, page-view and PHP error privacy through index.php OK\n";
