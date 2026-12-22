<?php

if (($argv[1] ?? '') !== '--probe') {
    // PHP 8 allows a disabled built-in to be replaced. The child can never
    // open a real connection through these functions, even if a guard regresses.
    $command = [
        PHP_BINARY, '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_init,curl_exec,imap_open',
        __FILE__, '--probe',
    ];
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
    exit(is_resource($process) ? proc_close($process) : 1);
}

function unexpected_transport(): never
{
    $GLOBALS['demo_transport_calls']++;
    throw new LogicException('A blocked transport was reached.');
}

$GLOBALS['demo_transport_calls'] = 0;
if (($argv[1] ?? '') === '--probe') {
    function mail(...$args): never { unexpected_transport(); }
    function fsockopen(...$args): never { unexpected_transport(); }
    function pfsockopen(...$args): never { unexpected_transport(); }
    function stream_socket_client(...$args): never { unexpected_transport(); }
    function curl_init(...$args): never { unexpected_transport(); }
    function curl_exec(...$args): never { unexpected_transport(); }
    function imap_open(...$args): never { unexpected_transport(); }
}

class DemoOutboundTrap
{
    public $context;
    public function stream_open(...$args): never
    {
        unexpected_transport();
    }
}

foreach (['http', 'https'] as $scheme) {
    if (in_array($scheme, stream_get_wrappers(), true)) {
        stream_wrapper_unregister($scheme);
    }
    stream_wrapper_register($scheme, DemoOutboundTrap::class);
}

putenv('FOXDESK_DEMO_MODE=1');
define('BASE_PATH', dirname(__DIR__));
foreach (['mailer', 'email-ingest-functions', 'microsoft-email-ingest', 'pseudo-cron', 'migration-functions',
    'update-check-functions', 'web-push'] as $file) {
    require_once BASE_PATH . '/includes/' . $file . '.php';
}

$address = 'test@example.test';
$url = 'https://example.test/TEST-demo';
$smtp = ['host' => 'example.test', 'port' => 587, 'user' => $address, 'pass' => 'TEST-password', 'encryption' => 'tls'];
$outcomes = [
    'force delivery' => [send_email($address, 'TEST-demo', 'TEST-message', false, true), false],
    'PHP mail' => [send_php_mail($address, 'TEST-demo', 'TEST-message', false, $address, 'TEST-sender'), false],
    'SMTP delivery' => [send_smtp_email($address, 'TEST-demo', 'TEST-message', false, $smtp), false],
    'SMTP connection test' => [test_smtp_connection($smtp)['success'], false],
    'IMAP ingest' => [email_ingest_run()['disabled'], true],
    'Graph send' => [microsoft_mail_send($address, 'TEST-demo', 'TEST-message'), false],
    'Graph ingest' => [microsoft_email_ingest_run()['disabled'], true],
    'update check' => [check_for_updates(true), false],
    'update metadata' => [fetch_remote_version_info(), false],
    'version endpoint' => [fetch_foxdesk_org_version_info(), false],
    'release endpoint' => [fetch_github_release_info(), false],
    'update file' => [download_remote_update($url), false],
    'push delivery' => [send_web_push($url), false],
    'pseudo-cron trigger' => [pseudo_cron_trigger(), false],
];
foreach ($outcomes as $label => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new LogicException("$label was not stopped.");
    }
}
foreach ([
    static fn() => email_ingest_test_connection($smtp),
    static fn() => microsoft_mail_http($url),
    static fn() => microsoft_mail_graph_request('TEST-demo'),
    static fn() => microsoft_mail_begin_authorization('TEST-tenant', 'TEST-id', 'TEST-secret'),
    static fn() => migration_cloud_http_json($url, 'TEST-action', 'TEST-token', []),
    static fn() => migration_cloud_http_multipart($url, 'TEST-action', 'TEST-token', [], 'TEST-file'),
] as $operation) {
    try {
        $operation();
        throw new LogicException('Outbound operation returned without a demo rejection.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Outbound services are disabled in demo mode.') {
            throw $error;
        }
    }
}
pseudo_cron_check();
pseudo_cron_schedule_inline_email_ingest(time());
pseudo_cron_run_inline_email_ingest(time());
dispatch_push_notifications([1]);

if ($GLOBALS['demo_transport_calls'] !== 0) {
    throw new LogicException('An outbound transport was reached and its exception was caught.');
}

echo "Demo outbound transport contract OK\n";
