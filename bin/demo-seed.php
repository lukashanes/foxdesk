<?php

require_once dirname(__DIR__) . '/includes/demo-gate.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
if (!is_demo_mode()) {
    fwrite(STDERR, "Run this command in CLI with FOXDESK_DEMO_MODE=1.\n");
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
define('DB_HOST', 'db');
define('DB_PORT', '3306');
define('DB_NAME', 'foxdesk_demo');
define('DB_USER', 'foxdesk_demo_seed');
define('DB_PASS', (string) getenv('FOXDESK_DEMO_SEED_PASSWORD'));

require_once BASE_PATH . '/includes/database.php';
require_once BASE_PATH . '/includes/demo-auth.php';
require_once BASE_PATH . '/includes/update-functions.php';
require_once BASE_PATH . '/includes/schema-migration-runner.php';

function demo_seed_data(PDO $pdo, DateTimeImmutable $day, array $fixtures): void
{
    $organizations = $fixtures['organizations'];
    $people = $fixtures['people'];
    $subjects = $fixtures['ticketSubjects'];
    $summaries = $fixtures['summaries'];
    $firstTicket = $fixtures['firstTicket'];
    $people[] = ['emma.carter@example.test', 'Emma', 'Carter', 'agent', 45, 110];
    $people[] = ['client@cedar.example', 'Client', 'Contact', 'user', 0, 0];
    $stamp = $day->format('Y-m-d H:i:s');

    $statuses = [
        ['New', 'new', '#0a84ff', 1, 0],
        ['Testing', 'testing', '#5e5ce6', 0, 0],
        ['Waiting for customer', 'waiting', '#ff9f0a', 0, 0],
        ['In progress', 'processing', '#30b0c7', 0, 0],
        ['Done', 'done', '#34c759', 0, 1],
    ];
    $priorities = [
        ['Low', 'low', '#34c759', 'fa-arrow-down', 0],
        ['Medium', 'medium', '#0a84ff', 'fa-minus', 1],
        ['High', 'high', '#ff9f0a', 'fa-arrow-up', 0],
        ['Urgent', 'urgent', '#ff3b30', 'fa-exclamation', 0],
    ];
    $types = [
        ['General', 'general', '#0a84ff', 'fa-file-alt', 1],
        ['Bug report', 'bug', '#ff3b30', 'fa-bug', 0],
    ];

    // The marker is created by the demo database entrypoint. This reset runs
    // exclusively in that schema, and publishes all fixture rows in one commit.
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach (array_diff($tables, ['demo_reset_state', 'foxdesk_schema_migrations']) as $table) {
            validate_sql_identifier($table);
            $pdo->exec('DELETE FROM `' . $table . '`');
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    $references = [];
    foreach (['statuses' => $statuses, 'priorities' => $priorities, 'ticket_types' => $types] as $table => $rows) {
        foreach ($rows as $index => [$name, $slug, $color, $fourth, $fifth]) {
            $id = $index + 1;
            $row = ['id' => $id, 'name' => $name, 'slug' => $slug, 'color' => $color, 'sort_order' => $id,
                'created_at' => $stamp, 'updated_at' => $stamp];
            $row += $table === 'statuses'
                ? ['is_default' => $fourth, 'is_closed' => $fifth]
                : ['icon' => $fourth, 'is_default' => $fifth];
            db_insert($table, $row);
            $references[$table][$slug] = $id;
        }
    }

    foreach ($organizations as $index => [$name, $email, $rate]) {
        db_insert('organizations', [
            'id' => $index + 1, 'name' => $name, 'contact_email' => $email, 'billable_rate' => $rate,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }
    $userIds = [];
    $agentIds = [];
    $agentCosts = [];
    foreach ($people as $index => [$email, $first, $last, $role, $cost, $rate]) {
        $id = $index + 1;
        $permissions = $role === 'user' ? ['ticket_scope' => 'own'] : null;
        if ($email === demo_account_email('agent')) {
            $permissions = ['ticket_scope' => 'all'];
        }
        $userIds[$email] = $id;
        if ($role === 'agent') {
            $agentIds[] = $id;
            $agentCosts[$id] = $cost;
        }
        db_insert('users', [
            'id' => $id, 'email' => $email, 'first_name' => $first, 'last_name' => $last, 'role' => $role,
            'password' => '!', // A disabled password hash, never a valid credential.
            'organization_id' => $role === 'user' ? ($email === demo_account_email('user') ? 1 : 2) : null,
            'permissions' => $permissions === null ? null : json_encode($permissions, JSON_THROW_ON_ERROR),
            'cost_rate' => $cost, 'billable_rate' => $rate, 'email_notifications_enabled' => 0,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }
    $client = $userIds[demo_account_email('user')];
    $otherClient = $userIds['client@cedar.example'];
    $agent = $userIds[demo_account_email('agent')];
    $agentCount = count($agentIds);

    foreach ($subjects as $index => $title) {
        $id = $index + 1;
        $org = $index % count($organizations) + 1;
        $owner = $org === 1 ? $client : $otherClient;
        $status = $index < 9 ? 'new' : ($index < 24 ? 'processing' : ($index < 30 ? 'waiting' : 'done'));
        $priority = $index % 11 === 0 ? 'urgent' : ($index % 4 === 0 ? 'high' : 'medium');
        $type = $index % 7 === 0 ? 'bug' : 'general';
        $source = $index % 5 === 0 ? 'agent' : ($index % 2 === 0 ? 'email' : 'web');
        $created = $day->modify('-' . ($index + 4) . ' days');
        $updated = $day->modify('-' . ($index * 7 % 72) . ' hours');
        $description = $index === 0
            ? $firstTicket['description']
            : '<p>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '. Please keep the request, work notes, and client-facing result together.</p>';
        db_insert('tickets', [
            'id' => $id, 'hash' => sprintf('demo%04d', $id), 'title' => $title, 'description' => $description,
            'type' => $type, 'priority_id' => $references['priorities'][$priority], 'user_id' => $owner,
            'organization_id' => $org, 'status_id' => $references['statuses'][$status],
            'ticket_type_id' => $references['ticket_types'][$type], 'source' => $source,
            'assignee_id' => $status === 'new' ? null : $agentIds[$index % $agentCount],
            'tags' => "demo,$source,$priority", 'created_at' => $created->format('Y-m-d H:i:s'),
            'updated_at' => $updated->format('Y-m-d H:i:s'),
            'due_date' => $status === 'done' ? null : $day->modify('+' . (1 + $index % 9) . ' days')->format('Y-m-d H:i:s'),
        ]);

        $commentRows = $id === 1
            ? array_map(static fn(array $comment): array => [
                $comment['staff'] ? $agent : $client, $comment['text'], $comment['internal'], $comment['minutes'],
            ], $firstTicket['comments'])
            : [[$index % 3 === 0 ? $owner : $agentIds[$index % $agentCount], $summaries[$index % count($summaries)] . '.',
                $index % 3 === 0 ? 0 : 1, 0]];
        foreach ($commentRows as $commentIndex => [$author, $content, $internal, $minutes]) {
            db_insert('comments', [
                'id' => $id * 10 + $commentIndex, 'ticket_id' => $id, 'user_id' => $author,
                'content' => '<p>' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '</p>', 'is_internal' => $internal,
                'time_spent' => $minutes,
                'created_at' => $created->modify('+' . ($commentIndex + 1) . ' days')->format('Y-m-d H:i:s'),
            ]);
        }

        $entryCount = $index < 18 ? 3 : ($index < 34 ? 2 : 0);
        for ($entry = 0; $entry < $entryCount; $entry++) {
            $duration = 24 + (($index * 17 + $entry * 13) % 74);
            $dayOffset = ($index * 2 + $entry * 3) % min(30, $index + 4);
            $started = $day->modify("-$dayOffset days")->setTime($dayOffset === 0 ? 0 : 8 + (($index + $entry) % 8), 5);
            $entryAgent = $agentIds[($index + $entry) % $agentCount];
            db_insert('ticket_time_entries', [
                'id' => $id * 10 + $entry, 'ticket_id' => $id, 'user_id' => $entryAgent,
                'worked_on' => $started->format('Y-m-d'), 'started_at' => $started->format('Y-m-d H:i:s'),
                'ended_at' => $started->modify("+$duration minutes")->format('Y-m-d H:i:s'),
                'duration_minutes' => $duration, 'billable_rate' => $organizations[$org - 1][2],
                'cost_rate' => $agentCosts[$entryAgent], 'is_manual' => 1,
                'summary' => $summaries[($index + $entry) % count($summaries)],
                'created_at' => $started->format('Y-m-d H:i:s'),
            ]);
        }
    }

    $settings = [
        'app_name' => 'FoxDesk', 'app_language' => 'en', 'currency' => 'EUR', 'time_format' => '24',
        'email_notifications_enabled' => '0', 'pseudo_cron_enabled' => '0', 'update_check_enabled' => '0',
    ];
    $id = 0;
    foreach ($settings as $key => $value) {
        db_insert('settings', [
            'id' => ++$id, 'setting_key' => $key, 'setting_value' => $value, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }
}

$scheduled = ($argv[1] ?? null) === '--scheduled';
if (DB_PASS === '' || ($argc !== 1 && !($argc === 2 && $scheduled))) {
    fwrite(STDERR, "Usage: php bin/demo-seed.php [--scheduled] with demo seed credentials.\n");
    exit(1);
}

try {
    // Connect explicitly so a connection failure always has a nonzero exit.
    $db = create_pdo_connection(DB_HOST);
    if ((int) $db->query("SELECT GET_LOCK('foxdesk_demo_reset', 10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Unable to lock the demo database.');
    }
    $state = $db->query('SELECT seeded_day FROM demo_reset_state WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    if (!$state) {
        throw new RuntimeException('Demo database marker is missing.');
    }

    $day = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-3 hours')->setTime(0, 0);
    $date = $day->format('Y-m-d');
    if ($scheduled && $state['seeded_day'] === $date) {
        exit(0);
    }

    $schema = (string) file_get_contents(BASE_PATH . '/includes/schema.sql');
    foreach (split_sql_statements($schema) as $statement) {
        $db->exec($statement);
    }
    $migration = foxdesk_run_versioned_migrations(BASE_PATH . '/migrations');
    if (!$migration['success']) {
        throw new RuntimeException(implode(' ', $migration['errors']));
    }

    $fixtures = json_decode((string) file_get_contents(__DIR__ . '/demo-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
    $db->beginTransaction();
    demo_seed_data($db, $day, $fixtures);
    db_query('UPDATE demo_reset_state SET seeded_day = ? WHERE id = 1', [$date]);
    $db->commit();
    fwrite(STDOUT, "FoxDesk demo reset for $date (UTC).\n");
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "FoxDesk demo reset failed: " . $error->getMessage() . "\n");
    exit(1);
}
