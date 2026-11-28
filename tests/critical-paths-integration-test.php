<?php

require __DIR__ . '/support/critical-db.php';

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/includes/database.php';
require BASE_PATH . '/includes/functions.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/upgrade-functions.php';

date_default_timezone_set('UTC');
$_SESSION = [];
$db = critical_db_connection();
$schema = 'foxdesk_test_' . bin2hex(random_bytes(8));
$workspace = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $schema;
$fixtures = $workspace . '/migrations';
$previousDirectory = getcwd();
mkdir($fixtures, 0700, true);
try {
    chdir($workspace);
    $db->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("USE $schema");
    foreach (split_sql_statements(file_get_contents(BASE_PATH . '/includes/schema.sql')) as $statement) {
        $db->exec($statement);
    }
    $db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('email_notifications_enabled', '0'), ('pseudo_cron_enabled', '0')");

    // Exercise the same upgrade entry point used by the installer with an old
    // schema and real legacy data. A second run must preserve the ledger.
    $legacyMissingTables = ['app_sessions', 'ticket_shares', 'report_shares', 'ticket_access', 'rate_limits', 'security_log'];
    foreach ($legacyMissingTables as $table) {
        $db->exec("DROP TABLE IF EXISTS $table");
    }
    $db->exec("ALTER TABLE users MODIFY language VARCHAR(5) DEFAULT 'en'");
    $db->exec("INSERT INTO users (email, password, first_name, role, language)
              VALUES ('owner@example.test', 'fixture-only', 'TEST Owner', 'user', 'en'),
                     ('legacy-agent@example.test', 'fixture-only', 'TEST Legacy Agent', 'agent', 'en')");
    $db->exec('ALTER TABLE ticket_time_entries DROP COLUMN paused_seconds, DROP COLUMN paused_at, DROP COLUMN summary');
    $upgrade = foxdesk_run_database_upgrade();
    critical_check(!preg_grep('/^ERROR:|\bfailed\b|changed after it was applied/i', $upgrade), implode("\n", $upgrade));
    $ledger = db_fetch_all('SELECT id, migration, checksum, applied_at FROM foxdesk_schema_migrations ORDER BY id');
    critical_check(array_column($ledger, 'migration') === array_map('basename', foxdesk_migration_files(BASE_PATH . '/migrations')), 'Every packaged migration must be recorded in order');
    $language = db_fetch_one("SHOW COLUMNS FROM users LIKE 'language'");
    critical_check($language['Type'] === 'varchar(35)' && $language['Null'] === 'YES', 'Legacy language column must be widened and allow inheritance');
    foreach ($legacyMissingTables as $table) {
        critical_check(table_exists($table), "Upgrade must restore $table");
    }
    foreach (['paused_seconds', 'paused_at', 'summary'] as $column) {
        critical_check(column_exists('ticket_time_entries', $column), "Upgrade must restore time-entry $column");
    }
    critical_check(db_fetch_one('SELECT language FROM users WHERE id = 1')['language'] === 'en', 'Upgrade must preserve the existing user language');
    critical_check(get_user_permissions(2)['ticket_scope'] === 'assigned', 'Legacy agents must receive assigned-ticket scope by default');
    $upgrade = foxdesk_run_database_upgrade();
    critical_check(!preg_grep('/^ERROR:|\bfailed\b|changed after it was applied/i', $upgrade), implode("\n", $upgrade));
    critical_check($ledger === db_fetch_all('SELECT id, migration, checksum, applied_at FROM foxdesk_schema_migrations ORDER BY id'), 'Repeated upgrade must leave the migration ledger intact');
    echo "ok - legacy upgrade and repeat upgrade\n";

    $sql = "CREATE TABLE test_migration_notes (note VARCHAR(32));\nINSERT INTO test_migration_notes VALUES ('one;two');\n";
    file_put_contents($fixtures . '/01_fixture.sql', $sql);
    file_put_contents($fixtures . '/02_fixture.php', '<?php return 1;');
    file_put_contents($fixtures . '/03_fixture.sql', "INSERT INTO test_migration_notes VALUES ('third');");
    $result = foxdesk_run_versioned_migrations($fixtures);
    critical_check(!$result['success'] && count($result['errors']) === 1 && str_contains($result['errors'][0], '02_fixture.php'), 'Runner must identify the failed PHP migration');
    critical_check(array_column(db_fetch_all('SELECT note FROM test_migration_notes'), 'note') === ['one;two'], 'Success before the failure must persist and later steps must wait');
    critical_check(array_column(db_fetch_all("SELECT migration FROM foxdesk_schema_migrations WHERE migration LIKE '%_fixture.%' ORDER BY id"), 'migration') === ['01_fixture.sql'], 'Only the successful migration belongs in the ledger');
    critical_check(!(bool) $db->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'Failed migration must restore native prepares');

    file_put_contents($fixtures . '/01_fixture.sql', str_replace("\n", "\r\n", $sql));
    file_put_contents($fixtures . '/02_fixture.php', "<?php return static function (PDO \$db): void { \$db->exec(\"INSERT INTO test_migration_notes VALUES ('second')\"); };");
    $result = foxdesk_run_versioned_migrations($fixtures);
    critical_check($result['success'], implode("\n", $result['errors']));
    critical_check(!(bool) $db->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'Successful migration must restore native prepares');
    critical_check(array_column(db_fetch_all('SELECT note FROM test_migration_notes ORDER BY FIELD(note, ?, ?, ?)', ['one;two', 'second', 'third']), 'note') === ['one;two', 'second', 'third'], 'Retry must resume without replaying the first write');
    critical_check(db_fetch_one('SELECT checksum FROM foxdesk_schema_migrations WHERE migration = ?', ['01_fixture.sql'])['checksum'] === hash_file('sha256', $fixtures . '/01_fixture.sql'), 'CRLF-only change must record the installed checksum');
    file_put_contents($fixtures . '/01_fixture.sql', "INSERT INTO test_migration_notes VALUES ('changed');");
    $result = foxdesk_run_versioned_migrations($fixtures);
    critical_check(!$result['success'] && str_contains($result['errors'][0], 'changed after it was applied'), 'Content changes to applied migrations must be rejected');
    critical_check((int) db_fetch_one('SELECT COUNT(*) AS total FROM test_migration_notes')['total'] === 3, 'Changed migration must leave data untouched');
    echo "ok - migration failure, resume and checksum protection\n";

    // The installer normally seeds these defaults after creating the tables.
    $db->exec("INSERT INTO statuses (name, slug, is_default) VALUES ('TEST New', 'new', 1)");
    $db->exec("INSERT INTO priorities (name, slug, is_default) VALUES ('TEST Medium', 'medium', 1)");
    $db->exec("INSERT INTO ticket_types (name, slug, is_default) VALUES ('TEST General', 'general', 1)");
    $org = (int) db_insert('organizations', ['name' => 'TEST Organization', 'billable_rate' => 120]);
    $otherOrg = (int) db_insert('organizations', ['name' => 'TEST Other organization']);
    $owner = 1;
    db_update('users', ['organization_id' => $org], 'id = ?', [$owner]);
    $makeUser = static function (string $name, string $role, array $extra = []): int {
        return (int) db_insert('users', [
            'email' => "$name@example.test", 'password' => 'fixture-only', 'first_name' => "TEST $name", 'role' => $role,
        ] + $extra);
    };
    $admin = $makeUser('admin', 'admin');
    $assigned = $makeUser('assigned', 'agent', ['cost_rate' => 25]);
    $peer = $makeUser('peer', 'user', ['organization_id' => $org]);
    $outsider = $makeUser('outsider', 'user', ['organization_id' => $otherOrg]);
    $orgAgent = $makeUser('org-agent', 'agent', ['permissions' => json_encode(['ticket_scope' => 'organization', 'organization_ids' => [$org]])]);

    $input = ['title' => 'TEST Ticket', 'user_id' => $owner, 'assignee_id' => $assigned];
    critical_check(create_ticket($input + ['due_date' => 'not-a-date']) === false, 'Invalid due date must reject creation');
    critical_check((int) db_fetch_one('SELECT COUNT(*) AS total FROM tickets')['total'] === 0, 'Rejected create must not leave a ticket');
    $ticketId = (int) create_ticket($input + ['due_date' => '2026-11-29', 'tags' => 'test, regression']);
    $ticket = get_ticket($ticketId);
    critical_check($ticket && (int) $ticket['organization_id'] === $org && (int) $ticket['assignee_id'] === $assigned, 'Create must persist organization and assignee');
    critical_check((int) $ticket['status_id'] === (int) get_default_status()['id'] && (int) $ticket['priority_id'] === (int) get_default_priority()['id'], 'Create must apply workflow defaults');
    critical_check((int) get_ticket_id_by_hash($ticket['hash']) === $ticketId, 'Generated ticket hash must resolve to the saved ticket');
    critical_check(update_ticket_with_history($ticketId, ['title' => 'TEST Edited'], $assigned) > 0, 'Edit must save');
    critical_check(get_ticket($ticketId)['title'] === 'TEST Edited', 'Read-back must contain edited title');
    $change = db_fetch_one('SELECT user_id, old_value, new_value FROM ticket_history WHERE ticket_id = ? AND field_name = ?', [$ticketId, 'title']);
    critical_check((int) $change['user_id'] === $assigned && $change['old_value'] === $input['title'] && $change['new_value'] === 'TEST Edited', 'History must record author and before/after values');
    $staffTicket = (int) create_ticket(['title' => 'TEST Staff ticket', 'user_id' => $admin]);
    $commentId = (int) add_comment($staffTicket, $admin, 'TEST Other ticket comment', 1);
    critical_check(get_comment_text_by_id($commentId) === 'TEST Other ticket comment', 'Comment must be readable after saving');
    critical_check((int) get_ticket_comments($staffTicket)[0]['is_internal'] === 1, 'Comment must retain its internal flag');
    echo "ok - ticket creation, rejected write, edit and history\n";

    foreach ([
        [$admin, true, true], [$owner, true, true], [$assigned, true, true],
        [$peer, true, false], [$outsider, false, false], [$orgAgent, true, true],
    ] as [$id, $canSee, $canEdit]) {
        $user = get_user($id);
        critical_check(can_see_ticket($ticket, $user) === $canSee, "Unexpected visibility for {$user['first_name']}");
        critical_check(can_edit_ticket($ticket, $user) === $canEdit, "Unexpected edit permission for {$user['first_name']}");
    }
    critical_check(!can_see_ticket(get_ticket($staffTicket), get_user($orgAgent)), 'Organization scope must not include company-less tickets');
    critical_check(add_ticket_access($ticketId, $outsider, $admin), 'Grant explicit access');
    critical_check(!add_ticket_access($ticketId, $outsider, $admin), 'Duplicate grant must be a no-op');
    critical_check(array_map('intval', array_column(get_ticket_access_users($ticketId), 'id')) === [$outsider], 'Grant must be persisted exactly once');
    critical_check(can_see_ticket($ticket, get_user($outsider)) && !can_edit_ticket($ticket, get_user($outsider)), 'Shared client may read, but may not edit the ticket');
    critical_check(remove_ticket_access($ticketId, $outsider) && !can_see_ticket($ticket, get_user($outsider)), 'Revocation must remove visibility');
    critical_check(!remove_ticket_access($ticketId, $outsider), 'Second revocation must be a no-op');
    critical_check(!can_permanently_delete_tickets(get_user($assigned)), 'Agent must not inherit permanent deletion permission');
    critical_check(can_permanently_delete_tickets(get_user($admin)), 'Administrator can permanently delete tickets');
    echo "ok - ticket permissions and explicit grant/revoke\n";

    $otherTicket = get_ticket((int) create_ticket(['title' => 'TEST Other organization ticket', 'user_id' => $outsider]));
    critical_check(!can_see_ticket($otherTicket, get_user($peer)), 'A client cannot view another organization by default');
    critical_check(add_user_organization_membership($peer, $otherOrg), 'Add secondary organization membership');
    // get_user() caches within a request. Read the saved row as the next request would.
    $peerUser = db_fetch_one('SELECT * FROM users WHERE id = ?', [$peer]);
    critical_check((int) $peerUser['organization_id'] === $org, 'Adding a secondary membership must preserve the primary organization');
    critical_check(in_array($otherOrg, user_organization_ids_from_user($peerUser), true), 'Secondary membership must be saved');
    critical_check(remove_user_organization_membership($peer, $otherOrg), 'Remove secondary organization membership');
    $peerUser = db_fetch_one('SELECT * FROM users WHERE id = ?', [$peer]);
    critical_check(user_organization_ids_from_user($peerUser) === [$org], 'Removing membership must leave only the primary organization');
    critical_check(can_user_use_organization($org, get_user($orgAgent)), 'Agent can use an organization in scope');
    critical_check(!can_user_use_organization($otherOrg, get_user($orgAgent)), 'Agent cannot use an organization out of scope');
    critical_check(can_user_create_ticket_for(get_user($owner), get_user($orgAgent)), 'Agent can create for a client in scope');
    critical_check(!can_user_create_ticket_for(get_user($outsider), get_user($orgAgent)), 'Agent cannot create for an out-of-scope client');
    critical_check(!can_user_create_ticket_for(get_user($owner), get_user($peer)), 'Client cannot create on behalf of a peer');
    critical_check(can_user_assign_to_staff(get_user($assigned), get_user($orgAgent)), 'Agent can assign work to staff');
    critical_check(!can_user_assign_to_staff(get_user($peer), get_user($orgAgent)), 'Client cannot be selected as assignee');
    critical_check(!can_user_assign_to_staff(get_user($assigned), get_user($peer)), 'Client cannot assign work to staff');
    echo "ok - secondary organization membership and ticket delegation\n";

    $time = ['started_at' => '2026-11-20 09:00:00', 'ended_at' => '2026-11-20 09:30:00', 'duration_minutes' => 30, 'summary' => 'TEST Manual'];
    critical_check(add_manual_time_entry($ticketId, $assigned, $time + ['comment_id' => $commentId]) === false, 'Reject a comment from a different ticket');
    critical_check(get_ticket_time_entries($ticketId, true) === [], 'Rejected time entry must leave no row');
    $entryId = (int) add_manual_time_entry($ticketId, $assigned, $time);
    $entries = get_ticket_time_entries($ticketId, true);
    critical_check(count($entries) === 1 && (int) $entries[0]['id'] === $entryId, 'Saved entry must be readable');
    $entry = $entries[0];
    critical_check($entry['worked_on'] === '2026-11-20' && (int) $entry['has_clock_times'] === 1, 'Exact entry must preserve worked date and clock times');
    critical_check((float) $entry['billable_rate'] === 120.0 && (float) $entry['cost_rate'] === 25.0, 'Time entry must inherit organization billing and author cost rates');
    critical_check(can_manage_time_entry($entry, get_user($assigned)) && can_manage_time_entry($entry, get_user($admin)), 'Author and admin can manage entry');
    critical_check(!can_manage_time_entry($entry, get_user($orgAgent)) && !can_view_time(get_user($owner)), 'Another agent cannot manage entry and client time visibility is opt-in');
    critical_check(update_time_entry($entryId, ['duration_minutes' => 45, 'ended_at' => '2026-11-20 09:45:00']), 'Edit saved time entry');
    critical_check(get_ticket_time_total($ticketId, true) === 45, 'Total must use updated duration');
    critical_check(delete_time_entry($entryId) === 1 && get_ticket_time_total($ticketId, true) === 0, 'Deleting an entry must clear its minutes');
    critical_check(!update_time_entry($entryId, ['duration_minutes' => 1]), 'Updating a deleted entry must fail');
    $ai = $makeUser('ai-agent', 'agent', ['is_ai_agent' => 1]);
    $aiId = (int) add_manual_time_entry($ticketId, $ai, array_replace($time, [
        'duration_minutes' => 20, 'ended_at' => '2026-11-20 09:20:00', 'source' => 'ai', 'billable_rate' => 75,
    ]));
    $humanId = (int) add_manual_time_entry($ticketId, $assigned, $time);
    critical_check(get_ticket_time_breakdown($ticketId, true) === ['total' => 50, 'human' => 30, 'ai' => 20], 'AI and human subtotals must add up to the ticket total');
    critical_check((float) db_fetch_one('SELECT billable_rate FROM ticket_time_entries WHERE id = ?', [$aiId])['billable_rate'] === 75.0, 'Explicit rate must override organization rate');
    critical_check(delete_time_entry($aiId) === 1 && delete_time_entry($humanId) === 1, 'Remove both booked fixtures before timer scenario');
    echo "ok - manual time entry and read-back\n";

    critical_check(save_agent_client_billable_rate($org, $assigned, 160), 'Set an agent rate for the client');
    critical_check(get_ticket_effective_billable_rate($ticketId, $assigned) === 160.0, 'Agent/client rate must take precedence over organization rate');
    critical_check(update_ticket($ticketId, ['custom_billable_rate' => 190]) === 1, 'Set a ticket-level rate');
    critical_check(get_ticket_effective_billable_rate($ticketId, $assigned) === 190.0, 'Ticket rate must take precedence over agent/client rate');
    $rateId = (int) db_fetch_one('SELECT id FROM agent_client_billable_rates WHERE organization_id = ? AND user_id = ?', [$org, $assigned])['id'];
    critical_check(delete_agent_client_billable_rate($rateId), 'Remove the agent/client override');
    critical_check(update_ticket($ticketId, ['custom_billable_rate' => null]) === 1, 'Remove the ticket override');
    critical_check(get_ticket_effective_billable_rate($ticketId, $assigned) === 120.0, 'Removing overrides must restore organization rate');
    echo "ok - billable rate precedence and fallback\n";

    // Keep the fixture several seconds from the next whole-minute boundary.
    $timerId = (int) db_insert('ticket_time_entries', [
        'ticket_id' => $ticketId, 'user_id' => $assigned, 'started_at' => date('Y-m-d H:i:s', time() - 135),
        'is_manual' => 0,
    ]);
    critical_check(!pause_ticket_timer($ticketId, $admin)['success'], 'Another user cannot pause this timer');
    critical_check(pause_ticket_timer($ticketId, $assigned)['success'], 'Author can pause timer');
    critical_check(is_timer_paused(get_active_ticket_timer($ticketId, $assigned)), 'Pause must be persisted');
    critical_check(!pause_ticket_timer($ticketId, $assigned)['success'], 'Cannot pause an already paused timer');
    critical_check(resume_ticket_timer($ticketId, $assigned)['success'], 'Author can resume timer');
    critical_check(!is_timer_paused(get_active_ticket_timer($ticketId, $assigned)), 'Resume must clear pause state');
    critical_check(!resume_ticket_timer($ticketId, $assigned)['success'], 'Cannot resume a running timer');
    $stopped = stop_active_ticket_timer($ticketId, $assigned);
    critical_check($stopped === ['entry_id' => $timerId, 'duration_minutes' => 2], 'Stop must persist two complete minutes');
    critical_check(!get_active_ticket_timer($ticketId, $assigned) && get_ticket_time_total($ticketId, true) === 2, 'Stopped timer must contribute to total and no longer be active');
    critical_check(stop_active_ticket_timer($ticketId, $assigned) === null, 'Stopping again must not log another entry');
    $discard = (int) db_insert('ticket_time_entries', [
        'ticket_id' => $ticketId, 'user_id' => $assigned, 'started_at' => date('Y-m-d H:i:s'),
        'is_manual' => 0,
    ]);
    critical_check(discard_ticket_timer($ticketId, $assigned)['success'] && !db_fetch_one('SELECT id FROM ticket_time_entries WHERE id = ?', [$discard]), 'Discard deletes only the active timer');
    critical_check(get_ticket_time_total($ticketId, true) === 2, 'Discard must leave booked minutes intact');
    echo "ok - timer pause, resume, stop and discard\n";
} finally {
    try {
        $db->exec("DROP DATABASE IF EXISTS $schema");
    } finally {
        chdir($previousDirectory);
        foreach (glob($fixtures . '/*') as $file) {
            unlink($file);
        }
        rmdir($fixtures);
        if (is_dir($workspace . '/uploads')) {
            rmdir($workspace . '/uploads');
        }
        rmdir($workspace);
    }
}
