<?php
/**
 * An agent limited to some clients looks up only those clients and their
 * people: on the client page, in search and in the people pickers.
 * In-memory fixture; the production rules and queries run unchanged.
 */
$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec("CREATE TABLE organizations (id INTEGER, name TEXT, contact_email TEXT, billable_rate REAL);
    CREATE TABLE users (id INTEGER, first_name TEXT, last_name TEXT, email TEXT, role TEXT, is_active INTEGER,
        organization_id INTEGER, permissions TEXT, avatar TEXT);
    CREATE TABLE tickets (id INTEGER, hash TEXT, title TEXT, status_id INTEGER, is_archived INTEGER,
        organization_id INTEGER, user_id INTEGER, assignee_id INTEGER, updated_at TEXT, created_at TEXT);
    CREATE TABLE statuses (id INTEGER, name TEXT, color TEXT, status_group TEXT);
    CREATE TABLE ticket_access (id INTEGER, ticket_id INTEGER, user_id INTEGER);
    INSERT INTO statuses VALUES (1, 'Open', '', 'active');
    INSERT INTO organizations VALUES (7, 'TEST-Alfa', 'alfa@example.test', 0), (8, 'TEST-Beta', 'beta@example.test', 0),
        (9, 'TEST-Gama', 'gama@example.test', 0);
    INSERT INTO users VALUES
        (1, 'TEST-Admin', 'One', 'admin@example.test', 'admin', 1, NULL, NULL, NULL),
        (10, 'TEST-Limited', 'Agent', 'limited@example.test', 'agent', 1, NULL, '{\"ticket_scope\":\"organization\",\"organization_ids\":[7]}', NULL),
        (11, 'TEST-Every', 'Agent', 'every@example.test', 'agent', 1, NULL, '{\"ticket_scope\":\"all\"}', NULL),
        (12, 'TEST-Assigned', 'Agent', 'assigned@example.test', 'agent', 1, NULL, NULL, NULL),
        (20, 'TEST-Anna', 'Alfa', 'anna@example.test', 'user', 1, 7, NULL, NULL),
        (21, 'TEST-Boris', 'Beta', 'boris@example.test', 'user', 1, 8, NULL, NULL),
        (22, 'TEST-Gita', 'Gama', 'gita@example.test', 'user', 1, 9, NULL, NULL),
        (23, 'TEST-Nora', 'Nobody', 'nora@example.test', 'user', 1, NULL, NULL, NULL);
    INSERT INTO tickets VALUES
        (1, 'one', 'TEST-Alfa ticket', 1, 0, 7, 20, NULL, '2026-10-01', '2026-10-01'),
        (2, 'two', 'TEST-Beta ticket', 1, 0, 8, 21, 12, '2026-10-01', '2026-10-01'),
        (3, 'three', 'TEST-Gama ticket', 1, 0, 9, 22, NULL, '2026-10-01', '2026-10-01'),
        (4, 'four', 'TEST-No client ticket', 1, 0, NULL, 23, 12, '2026-10-01', '2026-10-01')");

$viewer = null;
function db_fetch_all($sql, $params = []): array
{
    $statement = $GLOBALS['db']->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}
function db_fetch_one($sql, $params = []) { return db_fetch_all($sql, $params)[0] ?? null; }
function current_user() { return $GLOBALS['viewer']; }
function get_user($id) { return db_fetch_one('SELECT * FROM users WHERE id = ?', [(int) $id]); }
function get_organization($id) { return db_fetch_one('SELECT * FROM organizations WHERE id = ?', [(int) $id]); }
function table_exists($name): bool { return true; }
function column_exists($table, $column): bool { return false; }
function ticket_time_table_exists(): bool { return false; }
function get_statuses(): array { return db_fetch_all('SELECT * FROM statuses'); }
function get_status($id) { return db_fetch_one('SELECT * FROM statuses WHERE id = ?', [$id]); }
function url($page, $params = []) { return 'index.php?page=' . $page . '&' . http_build_query($params); }

$includes = dirname(__DIR__) . '/includes';
require_once $includes . '/user-functions.php';
require_once $includes . '/ticket-access-functions.php';
require_once $includes . '/ticket-query-functions.php';
require_once $includes . '/modules/tickets/ticket-status-groups.php';
require_once $includes . '/modules/tickets/ticket-list-views.php';
require_once $includes . '/modules/work/work-queues.php';
require_once $includes . '/modules/clients/client-overview.php';
require_once $includes . '/modules/search/global-search.php';

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};
$as = static function (int $id): array {
    $GLOBALS['viewer'] = get_user($id);
    return $GLOBALS['viewer'];
};
$titles = static fn(array $items): array => array_column($items, 'title');
$has_rule = function_exists('can_user_view_client') && function_exists('filter_people_visible_to_user');
$check($has_rule, 'one rule decides which clients and people a team member may look up');
$everyone = db_fetch_all('SELECT * FROM users ORDER BY id');
$visible_ids = static fn(array $viewer): array => $has_rule
    ? array_map('intval', array_column(filter_people_visible_to_user($GLOBALS['everyone'], $viewer), 'id'))
    : array_map('intval', array_column($GLOBALS['everyone'], 'id'));
$can_view_person = static fn(int $person_id, array $viewer): bool => $has_rule ? can_user_view_person(get_user($person_id), $viewer) : true;

// Agent limited to the client TEST-Alfa.
$limited = $as(10);
$check(client_overview(7) !== null, 'limited agent opens the page of their client');
$check(client_overview(8) === null, 'limited agent cannot open the page of another client');
$check(client_overview(9) === null, 'limited agent cannot read the contacts of another client');
$check($titles(global_search_clients('TEST', $limited, 10)) === ['TEST-Alfa'], 'limited agent finds only their client');
$found = $titles(global_search_contacts('TEST', $limited, 20));
$check(in_array('TEST-Anna Alfa', $found, true) && in_array('TEST-Every Agent', $found, true),
    'limited agent finds the people of their client and colleagues');
$check(!in_array('TEST-Boris Beta', $found, true) && !in_array('TEST-Gita Gama', $found, true) && !in_array('TEST-Nora Nobody', $found, true),
    'limited agent does not find the people of other clients');
$check($visible_ids($limited) === [1, 10, 11, 12, 20], 'people pickers offer the limited agent colleagues and their client only');
$check($can_view_person(20, $limited) && !$can_view_person(21, $limited), 'limited agent opens only profiles of their people');

// Agent who works on assigned tickets: clients and requesters of those tickets.
$assigned = $as(12);
$check(client_overview(8) !== null, 'agent opens the client of a ticket assigned to them');
$check(client_overview(7) === null && client_overview(9) === null, 'agent cannot open clients they do not work for');
$check($titles(global_search_clients('TEST', $assigned, 10)) === ['TEST-Beta'], 'agent finds only the client they work for');
$check($visible_ids($assigned) === [1, 10, 11, 12, 21, 23], 'agent sees colleagues, the client they work for and the requester of their ticket');

// Agent who works with all tickets, and an administrator, keep everything.
$every = $as(11);
$check(client_overview(7) !== null && client_overview(8) !== null && client_overview(9) !== null, 'agent with all tickets opens every client');
$check(count(global_search_clients('TEST', $every, 10)) === 3, 'agent with all tickets finds every client');
$check(count($visible_ids($every)) === 8, 'agent with all tickets sees everyone');
$admin = $as(1);
$check(client_overview(9) !== null && count(global_search_clients('TEST', $admin, 10)) === 3 && count($visible_ids($admin)) === 8,
    'an administrator keeps everything');

// The remaining entry points use the same rule.
$root = dirname(__DIR__);
$check(str_contains((string) file_get_contents($root . '/pages/user-profile.php'), 'can_user_view_person($user, current_user())'),
    'the profile page asks the rule');
$check(str_contains((string) file_get_contents($root . '/includes/api/user-handler.php'), 'filter_people_visible_to_user($users, $viewer)'),
    'the people search asks the rule');
foreach (['includes/modules/tickets/ticket-detail-context.php', 'includes/modules/tickets/ticket-list-page-controller.php', 'pages/new-ticket.php'] as $file) {
    $check(str_contains((string) file_get_contents($root . '/' . $file), 'filter_people_visible_to_user(get_all_users()'),
        $file . ' narrows its people picker');
}

if ($failures > 0) {
    echo "Client visibility scope test FAILED ({$failures})\n";
    exit(1);
}
echo "Client visibility scope test passed\n";
