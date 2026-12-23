<?php

$root = dirname(__DIR__);
$expectedBaseUrl = 'https://helpdesk.example.com';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    $content = file_get_contents($path);
    if ($content === false) {
        fwrite(STDERR, "Unable to read {$relative}\n");
        exit(1);
    }

    return $content;
};

foreach ([
    'docs/AGENT_API_QUICKSTART.md',
    'docs/AGENT_API_CONTROL.md',
    'examples/agent-api/.env.example',
    'examples/agent-api/_common.sh',
    'examples/agent-api/create-ticket.sh',
    'examples/agent-api/add-comment.sh',
    'examples/agent-api/comment-with-time.sh',
    'examples/agent-api/log-time.sh',
    'examples/agent-api/prepare-report.sh',
    'examples/agent-api/codex-instructions.md',
    'examples/agent-api/claude-instructions.md',
    'examples/agent-api/README.md',
    'package.json',
    '.gitignore',
] as $relative) {
    $assert(is_file($root . '/' . $relative), 'Missing Agent API quickstart file: ' . $relative);
}

$gitignore = $read('.gitignore');
$quickstart = $read('docs/AGENT_API_QUICKSTART.md');
$control = $read('docs/AGENT_API_CONTROL.md');
$env = $read('examples/agent-api/.env.example');
$common = $read('examples/agent-api/_common.sh');
$readme = $read('examples/agent-api/README.md');
$codex = $read('examples/agent-api/codex-instructions.md');
$claude = $read('examples/agent-api/claude-instructions.md');
$package = $read('package.json');

$assert(str_contains($gitignore, 'examples/agent-api/.env'), 'Real Agent API .env must be ignored.');

foreach ([
    'Settings → API access',
    'Profile → API access',
    'Work log',
    'agent-docs',
    'API access, not browser login',
    'do not open the web',
    '/index.php?page=login',
    'Authorization: Bearer',
    'cp examples/agent-api/.env.example examples/agent-api/.env',
    'create-ticket.sh',
    'comment-with-time.sh',
    'log-time.sh',
    'prepare-report.sh',
    'Codex',
    'Claude',
    'tickets:write',
    'time:write',
    'reports:read',
    '401',
    '403',
] as $needle) {
    $assert(str_contains($quickstart, $needle), 'Quickstart missing: ' . $needle);
}

$assert(str_contains($control, 'AGENT_API_QUICKSTART.md'), 'Agent API control docs must link the quickstart.');
$assert(!str_contains($control, 'Customer-facing examples for Claude/Codex configs.'), 'Agent examples must not remain listed as future-facing.');

$assert(str_contains($env, 'FOXDESK_BASE_URL=' . $expectedBaseUrl), 'Env example must use the expected base URL.');
$assert(str_contains($env, 'FOXDESK_API_TOKEN=fdx_replace_with_token_from_settings'), 'Env example must use a placeholder token.');
$assert(!str_contains($quickstart . $control . $readme, 'Settings -> API & agents'), 'Self-hosted setup must point to the personal key page.');
foreach (['sk_live_', 'sk_test_', 'fdx_live_', 'fdx_test_', 'Bearer fdx_'] as $secretNeedle) {
    $assert(!str_contains($env, $secretNeedle), 'Env example must not contain a real-looking secret: ' . $secretNeedle);
}

foreach ([
    'Authorization: Bearer',
    'Idempotency-Key',
    'foxdesk_post_json',
    'foxdesk_get_json',
] as $needle) {
    $assert(str_contains($common, $needle), 'Shared shell helper missing: ' . $needle);
}

foreach ([
    'examples/agent-api/create-ticket.sh' => 'agent-create-ticket',
    'examples/agent-api/add-comment.sh' => 'agent-add-update',
    'examples/agent-api/comment-with-time.sh' => 'agent-add-work-entry',
    'examples/agent-api/log-time.sh' => 'agent-log-time',
    'examples/agent-api/prepare-report.sh' => 'app-reporting-review',
] as $script => $action) {
    $assert(str_contains($read($script), $action), $script . ' must call ' . $action);
}

foreach ([
    'curl -fsS -X POST',
    'agent-docs',
    'agent-create-ticket',
    'Authorization: Bearer $FOXDESK_API_TOKEN',
    'Idempotency-Key',
] as $needle) {
    $assert(str_contains($readme, $needle), 'README curl example missing: ' . $needle);
}

foreach ([$codex, $claude] as $agentDoc) {
    foreach ([
        'Never print FOXDESK_API_TOKEN',
        '/index.php?page=login',
        'Authorization: Bearer',
        'agent-docs',
        '401',
        '403',
        'create-ticket.sh',
        'comment-with-time.sh',
        'log-time.sh',
        'prepare-report.sh',
    ] as $needle) {
        $assert(str_contains($agentDoc, $needle), 'Agent instructions missing: ' . $needle);
    }
}

$assert(str_contains($package, 'test:agent-api-quickstart'), 'package.json must expose test:agent-api-quickstart.');

// Run every sample script with a fake curl that only prints the request body.
$sandbox = sys_get_temp_dir() . '/foxdesk-agent-examples-' . bin2hex(random_bytes(4));
mkdir($sandbox . '/bin', 0700, true);
foreach (glob($root . '/examples/agent-api/*.sh') as $script) {
    copy($script, $sandbox . '/' . basename($script));
}
copy($root . '/examples/agent-api/.env.example', $sandbox . '/.env');
file_put_contents(
    $sandbox . '/bin/curl',
    "#!/usr/bin/env sh\nwhile [ \$# -gt 0 ]; do\n  [ \"\$1\" = --data ] && printf '%s' \"\$2\"\n  shift\ndone\n"
);
chmod($sandbox . '/bin/curl', 0700);

$run = static function (string $script, array $vars = []) use ($sandbox): array {
    $process = proc_open(
        ['sh', $sandbox . '/' . $script],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $sandbox,
        ['PATH' => $sandbox . '/bin' . PATH_SEPARATOR . getenv('PATH')] + $vars
    );
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    return [proc_close($process), $output, $errors];
};

$times = [
    'FOXDESK_MANUAL_DATE' => '2026-07-20',
    'FOXDESK_MANUAL_START_TIME' => '09:00',
    'FOXDESK_MANUAL_END_TIME' => '09:30',
];
$results = [
    'create-ticket.sh' => $run('create-ticket.sh', ['FOXDESK_TICKET_DESCRIPTION' => "First \"line\"\nSecond line"]),
    'add-comment.sh' => $run('add-comment.sh', ['FOXDESK_TICKET_ID' => '123']),
    'comment-with-time.sh' => $run('comment-with-time.sh', ['FOXDESK_TICKET_ID' => '123'] + $times),
    'log-time.sh' => $run('log-time.sh', ['FOXDESK_TICKET_ID' => '123']),
    'log-time.sh with a date' => $run('log-time.sh', ['FOXDESK_TICKET_ID' => '123', 'FOXDESK_WORKED_ON' => '2026-07-20']),
    'prepare-report.sh' => $run('prepare-report.sh'),
];
foreach (glob($sandbox . '/bin/*') as $file) {
    unlink($file);
}
foreach (array_merge(glob($sandbox . '/*.sh'), [$sandbox . '/.env']) as $file) {
    unlink($file);
}
rmdir($sandbox . '/bin');
rmdir($sandbox);

$bodies = [];
foreach ($results as $name => [$status, $output, $errors]) {
    $assert($status === 0 && $errors === '', $name . ' must run without errors: ' . $errors);
    if ($name !== 'prepare-report.sh') {
        $bodies[$name] = json_decode($output, true);
        $assert(is_array($bodies[$name]), $name . ' must send valid JSON: ' . $output);
    }
}
$assert($bodies['create-ticket.sh']['title'] === 'Agent API smoke ticket', 'Values with spaces must load from .env.');
$assert($bodies['create-ticket.sh']['description'] === "First \"line\"\nSecond line", 'Quotes and new lines must survive escaping.');
$assert($bodies['add-comment.sh']['ticket_id'] === 123, 'Command-line values must win over .env.');
$assert(preg_match('/^\d{4}-\d{2}-\d{2}$/', $bodies['log-time.sh']['worked_on']) === 1, 'log-time.sh must always send the day of the work.');
$assert($bodies['log-time.sh with a date']['worked_on'] === '2026-07-20', 'log-time.sh must send the chosen day.');

echo "Agent API quickstart contract OK\n";
