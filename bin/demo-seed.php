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

function demo_seed_data(PDO $pdo, DateTimeImmutable $day, DateTimeImmutable $now, array $fixtures): void
{
    $organizations = $fixtures['organizations'];
    $people = $fixtures['people'];
    $subjects = $fixtures['ticketSubjects'];
    $summaries = $fixtures['summaries'];
    $firstTicket = $fixtures['firstTicket'];
    $people[] = ['emma.carter@example.test', 'Emma', 'Carter', 'agent', 45, 110];
    foreach ($fixtures['contacts'] as [$email, $first, $last]) {
        $people[] = [$email, $first, $last, 'user', 0, 0];
    }
    $stamp = $now->format('Y-m-d H:i:s');

    $statuses = [
        ['New', 'new', '#0a84ff', 1, 0],
        ['In progress', 'processing', '#30b0c7', 0, 0],
        ['Testing', 'testing', '#5e5ce6', 0, 0],
        ['Waiting for customer', 'waiting', '#ff9f0a', 0, 0],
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
    $names = [];
    $owners = [];
    foreach ($people as $index => [$email, $first, $last, $role, $cost, $rate]) {
        $id = $index + 1;
        $names[$id] = "$first $last";
        // The first contact belongs to the first organization, and so on.
        $organization = $role === 'user' ? count($owners) + 1 : null;
        if ($organization !== null) {
            $owners[$organization] = $id;
        }
        $permissions = $role === 'user' ? ['ticket_scope' => 'own', 'can_view_time' => true] : null;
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
            'organization_id' => $organization,
            'permissions' => $permissions === null ? null : json_encode($permissions, JSON_THROW_ON_ERROR),
            'cost_rate' => $cost, 'billable_rate' => $rate, 'email_notifications_enabled' => 0,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }
    $client = $userIds[demo_account_email('user')];
    $agent = $userIds[demo_account_email('agent')];
    $agentCount = count($agentIds);
    $pick = static fn(array $pool, int $seed): string => $pool[$seed % count($pool)];
    $at = static fn(int $daysAgo, int $minutes): DateTimeImmutable => $day->modify("-$daysAgo days")->modify("+$minutes minutes");
    $sql = static fn(DateTimeImmutable $time): string => $time->format('Y-m-d H:i:s');

    // Every ticket has a lifetime in days before the reset. Work, replies and the
    // activity feed below stay inside it, so all pages tell the same story.
    $tickets = [];
    $events = [];
    $comments = [];
    foreach ($subjects as $index => $title) {
        $status = match (true) {
            $index === 0 => 'processing',
            $index < 7 => 'new',
            $index < 20 => 'processing',
            $index < 23 => 'testing',
            $index < 29 => 'waiting',
            default => 'done',
        };
        $closed = $status === 'done' ? 1 + intdiv(($index - 29) * 58, 42) : 0;
        $created = match ($status) {
            'new' => $index === 1 && $at(0, 560) <= $now ? 0 : 1 + $index % 3,
            'done' => $closed + 4 + $index * 5 % 9,
            default => $index === 0 ? 6 : 6 + $index * 3 % 17,
        };
        $id = $index + 1;
        $org = $index % count($organizations) + 1;
        $assignee = $status === 'new' ? null : $agentIds[$index % $agentCount];
        $tickets[$id] = compact('title', 'status', 'closed', 'created', 'org', 'assignee') + ['owner' => $owners[$org]];

        $opened = $at($created, 480 + $index * 37 % 420);
        $tickets[$id]['opened'] = $opened;
        $events[] = [$opened, $id, $owners[$org], 'created', 'Ticket created', null];
        if ($assignee === null) {
            continue;
        }
        $events[] = [$opened->modify('+25 minutes'), $id, $agentIds[($index + 1) % $agentCount], 'assigned',
            "Ticket assigned to {$names[$assignee]}", null];
        $events[] = [$opened->modify('+40 minutes'), $id, $assignee, 'status_changed',
            "Status changed from 'New' to 'In progress'", 'In progress'];

        if ($id === 1) {
            foreach ($firstTicket['comments'] as $position => $comment) {
                $comments[] = [$at(5 - $position * 2, 560 + $position * 45), $id, $comment['staff'] ? $agent : $client,
                    $comment['text'], $comment['internal'], $comment['minutes']];
            }
            continue;
        }
        $last = max(1, $closed);
        $middle = intdiv($created + $last, 2);
        $comments[] = [$at($created - 1, 540 + $index * 23 % 200), $id, $assignee, $pick($fixtures['agentReplies'], $index), 0, 0];
        if ($index % 2 === 0) {
            $comments[] = [$at($middle, 600 + $index * 11 % 90), $id, $assignee, $pick($fixtures['internalNotes'], intdiv($index, 2)), 1, 0];
        }
        if ($index % 3 !== 0) {
            $comments[] = [$at($middle, 760 + $index * 13 % 120), $id, $owners[$org], $pick($fixtures['clientReplies'], $index), 0, 0];
        }
        // Most client replies have an answer; a few still wait for one.
        if ($status !== 'waiting' && $index % 7 !== 1) {
            $comments[] = [$at($middle, 930 + $index * 5 % 40), $id, $assignee, $pick($fixtures['agentReplies'], $index + 2), 0, 0];
        }
        if ($status === 'done') {
            $comments[] = [$at($closed, 900 + $index * 7 % 60), $id, $assignee, $pick($fixtures['closingReplies'], $index), 0, 0];
            $events[] = [$at($closed, 965 + $index * 7 % 20), $id, $assignee, 'status_changed',
                "Status changed from 'In progress' to 'Done'", 'Done'];
        } elseif ($status !== 'processing') {
            $label = $status === 'waiting' ? 'Waiting for customer' : 'Testing';
            if ($status === 'waiting') {
                $comments[] = [$at(1 + $index % 3, 880), $id, $assignee, $fixtures['agentReplies'][3], 0, 0];
            }
            $events[] = [$at(1 + $index % 3, 890), $id, $assignee, 'status_changed', "Status changed from 'In progress' to '$label'", $label];
        }
    }

    // Saved work: every agent logs three or four blocks on each working day. The running day
    // is filled up to the current hour, so the demo never shows work from the future.
    $work = [];
    for ($daysAgo = 62; $daysAgo >= 0; $daysAgo--) {
        if ((int) $at($daysAgo, 0)->format('N') >= 6) {
            continue;
        }
        foreach ($agentIds as $position => $worker) {
            $active = array_keys(array_filter($tickets, static fn(array $ticket): bool =>
                $ticket['assignee'] !== null && $ticket['created'] > $daysAgo && $ticket['closed'] <= $daysAgo));
            $own = array_values(array_filter($active, static fn(int $id): bool => $tickets[$id]['assignee'] === $worker));
            $queue = $own !== [] ? $own : $active;
            $minute = 485 + $position * 10 + $daysAgo * 7 % 25;
            for ($block = 0; $queue !== [] && $block < 3 + ($daysAgo + $position) % 2; $block++) {
                $duration = 55 + ($daysAgo * 17 + $position * 29 + $block * 41) % 71;
                if ($at($daysAgo, $minute + $duration) > $now) {
                    break;
                }
                $work[] = [$queue[($daysAgo + $block) % count($queue)], $worker, $at($daysAgo, $minute), $duration];
                $minute += $duration + 20 + ($daysAgo + $block * 5) % 30;
            }
        }
    }
    foreach ([[575, 13, false, 0], [640, 11, true, 2], [715, 9, false, 1], [790, 16, true, 1], [865, 17, false, 3],
        [935, 21, true, 4], [1010, 14, true, 0]] as [$minute, $id, $byAgent, $text]) {
        if ((int) $day->format('N') < 6 && $at(0, $minute) <= $now) {
            $comments[] = [$at(0, $minute), $id, $byAgent ? $tickets[$id]['assignee'] : $tickets[$id]['owner'],
                $fixtures[$byAgent ? 'agentReplies' : 'clientReplies'][$text], 0, 0];
        }
    }
    foreach ($work as $index => [$ticketId, $worker, $started, $duration]) {
        $events[] = [$started->modify("+$duration minutes"), $ticketId, $worker, 'time_manual', "Manual time added ($duration min)", null];
    }
    foreach ($comments as [$time, $ticketId, $author]) {
        $events[] = [$time, $ticketId, $author, 'commented', 'Comment added', null];
    }
    usort($events, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    $updated = [];
    foreach ($events as [$time, $ticketId]) {
        $updated[$ticketId] = $time;
    }

    foreach ($tickets as $id => $ticket) {
        $index = $id - 1;
        $priority = $index % 11 === 0 ? 'urgent' : ($index % 4 === 0 ? 'high' : ($index % 9 === 0 ? 'low' : 'medium'));
        $type = $index % 3 === 0 ? 'bug' : 'general';
        $due = in_array($id, [9, 18], true) ? $at($id === 9 ? 1 : 2, 960) : $at(0, 960)->modify('+' . (1 + $index % 9) . ' days');
        db_insert('tickets', [
            'id' => $id, 'hash' => sprintf('demo%04d', $id), 'title' => $ticket['title'],
            'description' => $id === 1 ? $firstTicket['description']
                : '<p>' . htmlspecialchars($pick($fixtures['descriptions'], $index), ENT_QUOTES, 'UTF-8') . '</p>',
            'type' => $type, 'priority_id' => $references['priorities'][$priority], 'user_id' => $ticket['owner'],
            'organization_id' => $ticket['org'], 'status_id' => $references['statuses'][$ticket['status']],
            'ticket_type_id' => $references['ticket_types'][$type], 'source' => $index % 2 === 0 ? 'email' : 'web',
            'assignee_id' => $ticket['assignee'], 'tags' => $fixtures['ticketTags'][$index],
            'created_at' => $sql($ticket['opened']), 'updated_at' => $sql($updated[$id]),
            'due_date' => $ticket['status'] === 'done' ? null : $sql($due),
        ]);
    }
    foreach ($comments as $index => [$time, $ticketId, $author, $content, $internal, $minutes]) {
        db_insert('comments', [
            'id' => $index + 1, 'ticket_id' => $ticketId, 'user_id' => $author,
            'content' => '<p>' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '</p>', 'is_internal' => $internal,
            'time_spent' => $minutes, 'created_at' => $sql($time),
        ]);
    }
    foreach ($work as $index => [$ticketId, $worker, $started, $duration]) {
        db_insert('ticket_time_entries', [
            'id' => $index + 1, 'ticket_id' => $ticketId, 'user_id' => $worker,
            'worked_on' => $started->format('Y-m-d'), 'started_at' => $sql($started),
            'ended_at' => $sql($started->modify("+$duration minutes")), 'duration_minutes' => $duration,
            'is_billable' => $index % 11 === 5 ? 0 : 1, 'billable_rate' => $organizations[$tickets[$ticketId]['org'] - 1][2],
            'cost_rate' => $agentCosts[$worker], 'is_manual' => 1, 'summary' => $pick($summaries, $index * 7),
            'created_at' => $sql($started->modify("+$duration minutes")),
        ]);
    }
    foreach ($events as $index => [$time, $ticketId, $actor, $action, $details]) {
        db_insert('activity_log', [
            'id' => $index + 1, 'ticket_id' => $ticketId, 'user_id' => $actor, 'action' => $action,
            'details' => $details, 'created_at' => $sql($time),
        ]);
    }

    // Notifications of the two demo accounts. Internal notes never reach the client.
    $internalAt = [];
    foreach ($comments as [$time, $ticketId, , , $internal]) {
        $internalAt[$ticketId . $sql($time)] = $internal;
    }
    $notified = [$agent => 0, $client => 0];
    foreach (array_reverse($events) as [$time, $ticketId, $actor, $action, , $newStatus]) {
        $ticket = $tickets[$ticketId];
        $internal = !empty($internalAt[$ticketId . $sql($time)]);
        foreach ($notified as $recipient => $count) {
            $isAgent = $recipient === $agent;
            $mine = $isAgent ? $ticket['assignee'] === $agent : $ticket['owner'] === $client;
            $type = match (true) {
                $actor === $recipient || $count >= 14 => null,
                $action === 'commented' && $mine && ($isAgent || !$internal) => 'new_comment',
                $action === 'assigned' && $mine && $isAgent => 'assigned_to_you',
                $action === 'status_changed' && $mine && !$isAgent => 'status_changed',
                default => null,
            };
            if ($type === null) {
                continue;
            }
            db_insert('notifications', [
                'user_id' => $recipient, 'ticket_id' => $ticketId, 'type' => $type, 'actor_id' => $actor,
                'data' => json_encode(array_filter([
                    'ticket_subject' => $ticket['title'], 'actor_name' => $names[$actor], 'new_status' => $newStatus,
                ]), JSON_THROW_ON_ERROR),
                'is_read' => $count >= 3 ? 1 : 0, 'is_resolved' => $type === 'assigned_to_you' && $count >= 6 ? 1 : 0,
                'created_at' => $sql($time),
            ]);
            $notified[$recipient]++;
        }
    }

    // Published client reports: last month for everyone, the running month so far for two clients.
    $monthStart = $day->modify('first day of this month');
    $reports = [];
    foreach ($organizations as $index => [$name]) {
        $reports[] = [$index + 1, $monthStart->modify('-1 month'), $monthStart->modify('-1 day'), $monthStart->modify('+9 hours')];
        if ($index % 2 === 0 && $day->modify('-7 days') > $monthStart) {
            $reports[] = [$index + 1, $monthStart, $day->modify('-7 days'), $day->modify('-6 days')->modify('+10 hours')];
        }
    }
    foreach ($reports as $index => [$org, $from, $to, $published]) {
        db_insert('report_templates', [
            'id' => $index + 1, 'uuid' => sprintf('00000000-0000-4000-8000-%012d', $index + 1), 'organization_id' => $org,
            'created_by_user_id' => $agent, 'title' => $organizations[$org - 1][0] . ' ' . $from->format('F Y'),
            'date_from' => $from->format('Y-m-d'), 'date_to' => $to->format('Y-m-d'), 'is_draft' => 0,
            'created_at' => $sql(min($published, $now)), 'updated_at' => $sql(min($published, $now)),
        ]);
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

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $day = $now->modify('-3 hours')->setTime(0, 0);
    $date = $day->format('Y-m-d');
    // Within the day the same fixtures are published again every hour, with the work done since.
    if ($scheduled && $state['seeded_day'] === $date
        && (string) $db->query('SELECT MAX(updated_at) FROM settings')->fetchColumn() >= $now->format('Y-m-d H:00:00')) {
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
    demo_seed_data($db, $day, $now, $fixtures);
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
