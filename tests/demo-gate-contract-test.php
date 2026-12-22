<?php

require_once dirname(__DIR__) . '/includes/demo-gate.php';

function demo_expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$unknown = ['page' => 'api', 'action' => 'agent-create-ticket'];
foreach ([null, '0', 'true', '01', '1 '] as $value) {
    putenv($value === null ? 'FOXDESK_DEMO_MODE' : "FOXDESK_DEMO_MODE=$value");
    demo_expect(!is_demo_mode() && demo_request_allowed('upgrade.php', 'POST', $unknown), 'Demo must be opt-in.');
}

putenv('FOXDESK_DEMO_MODE=1');
$get = [
    [], ['page' => 'login', 'lang' => 'cs'], ['page' => 'health'], ['page' => 'work', 'period' => 'today'],
    ['page' => 'inbox', 'queue' => 'mine'], ['page' => 'tickets', 'assignment' => 'unassigned'],
    ['page' => 'dashboard'], ['page' => 'ticket', 't' => 'TEST-0001'], ['page' => 'client', 'id' => '1'],
    ['page' => 'notifications'], ['page' => 'time'],
    ['page' => 'admin', 'section' => 'reports', 'tab' => 'time', 'organizations' => ['1', '2']],
];
$readActions = ['csrf-token', 'get_active_timer', 'get_active_timers', 'get-notification-count',
    'get-notifications', 'get-timeline', 'get-tags', 'search-tickets', 'global-search'];
foreach ($readActions as $action) {
    $get[] = ['page' => 'api', 'action' => $action];
}
foreach ($get as $query) {
    foreach (['GET', 'HEAD'] as $method) {
        demo_expect(demo_request_allowed('index.php', $method, $query), "$method must allow " . json_encode($query));
    }
    demo_expect(!demo_request_allowed('index.php', 'POST', $query), 'Read route must not accept POST.');
}

$blocked = [
    $unknown, ['page' => 'admin'], ['page' => 'login', 'cancel2fa' => '1'],
    ['page' => 'admin', 'section' => 'settings'], ['page' => 'admin', 'section' => 'users'],
    ['page' => 'admin', 'section' => 'migration-export'], ['page' => 'tickets', 'action' => 'delete'],
    ['page' => 'api', 'action' => 'mark-all-notifications-read'], ['page' => 'api', 'action' => 'test-smtp'],
    ['page' => 'api', 'action' => 'agent-me'], ['page' => 'api', 'action' => 'update-check'],
    ['page' => 'api', 'action' => 'update-tags'], ['page' => 'api'],
    ['page' => 'ticket', 'id' => '1', 'preview_user' => '2'],
    ['page' => ['work']], ['page' => 'api', 'action' => ['global-search']],
    ['page' => 'tickets', 'search' => ['TEST-demo']], ['page' => 'TEST-unknown'],
];
foreach (['logout', 'forgot-password', 'reset-password', 'microsoft-oauth', 'impersonate', 'cron', 'profile', 'new-ticket', 'ticket-share'] as $page) {
    $blocked[] = ['page' => $page];
}
foreach ($blocked as $query) {
    demo_expect(!demo_request_allowed('index.php', 'GET', $query), 'Unexpected allowance for ' . json_encode($query));
}
foreach (['attachment.php', 'image.php', 'upgrade.php', 'install.php', 'rescue.php', 'manifest.php',
    'pwa-icon.php', 'includes/api.php', 'bin/demo-seed.php', 'pages/cron.php'] as $entry) {
    demo_expect(!demo_request_allowed($entry, 'GET', []), "Unexpected entrypoint: $entry");
}
foreach (['PUT', 'DELETE', 'OPTIONS', 'PATCH'] as $method) {
    demo_expect(!demo_request_allowed('index.php', $method, ['page' => 'login']), "Unexpected verb: $method");
}

foreach (['agent', 'client'] as $role) {
    demo_expect(demo_request_allowed('index.php', 'POST', ['page' => 'login'], [
        'csrf_token' => 'TEST-csrf', 'demo_role' => $role,
    ]), "Demo $role login should reach CSRF verification.");
}
demo_expect(demo_request_allowed('index.php', 'POST', ['page' => 'logout'], ['csrf_token' => 'TEST-csrf']), 'Demo logout should reach CSRF verification.');
foreach ([
    ['demo_role' => 'agent'],
    ['csrf_token' => ['TEST-csrf'], 'demo_role' => 'agent'],
    ['csrf_token' => 'TEST-csrf', 'demo_role' => 'admin'],
    ['csrf_token' => 'TEST-csrf', 'demo_role' => 'agent', 'remember_me' => '1'],
    ['csrf_token' => 'TEST-csrf', 'email' => 'client@example.test', 'password' => 'TEST-password'],
] as $post) {
    demo_expect(!demo_request_allowed('index.php', 'POST', ['page' => 'login'], $post), 'Unexpected login body.');
}

$server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_REAL_IP' => '198.51.100.10', 'HTTP_X_FORWARDED_FOR' => '203.0.113.10'];
putenv('FOXDESK_TRUSTED_PROXIES');
demo_expect(demo_client_address($server) === '192.0.2.10', 'Untrusted peers cannot set the address.');
putenv('FOXDESK_TRUSTED_PROXIES=192.0.2.10');
demo_expect(demo_client_address($server) === '198.51.100.10', 'Trusted peer must supply X-Real-IP.');
$server['HTTP_X_REAL_IP'] = '198.51.100.10, 203.0.113.10';
demo_expect(demo_client_address($server) === '192.0.2.10', 'A forwarded address list must be ignored.');

$limit = [];
demo_expect(demo_consume_limit($limit, 'requests', 1, 60, 120), 'First request in the window.');
demo_expect(!demo_consume_limit($limit, 'requests', 1, 60, 121), 'Request budget must be enforced.');
demo_expect(demo_consume_limit($limit, 'logins', 1, 60, 121), 'Login and request counters are distinct.');
demo_expect(demo_consume_limit($limit, 'requests', 1, 60, 180), 'Request budget renews in the next window.');

echo "Demo request gate contract OK\n";
