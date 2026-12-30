<?php
/**
 * Sending a copy of a comment to extra people is a team action. The reply form
 * of a customer has no such choice, so a choice that arrives anyway is ignored,
 * and so are the team-only link actions on the ticket page.
 */
require dirname(__DIR__) . '/includes/ticket-conversation-access.php';

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};

$customer = ['id' => 10, 'role' => 'user'];
$agent = ['id' => 12, 'role' => 'agent'];
$admin = ['id' => 1, 'role' => 'admin'];

$check(function_exists('ticket_comment_cc_user_ids'), 'one rule decides who may choose copy recipients');
if (function_exists('ticket_comment_cc_user_ids')) {
    $check(ticket_comment_cc_user_ids(['1', '12', '14'], $customer) === [], 'a customer cannot choose copy recipients');
    $check(ticket_comment_cc_user_ids(['1', '14'], null) === [], 'nobody signed in cannot choose copy recipients');
    $check(ticket_comment_cc_user_ids(['14', '14', '0', '-3', 'x', ['9']], $agent) === [14], 'an agent chooses real, distinct people');
    $check(ticket_comment_cc_user_ids(['14', '15'], $admin) === [14, 15], 'an administrator chooses copy recipients');
    $check(ticket_comment_cc_user_ids('14', $agent) === [], 'a malformed choice is ignored');
    $check(count(ticket_comment_cc_user_ids(range(1, 500), $agent)) === 50, 'the number of copies is limited');
}

$handlers = (string) file_get_contents(dirname(__DIR__) . '/includes/components/ticket-form-handlers.php');
$check(str_contains($handlers, "ticket_comment_cc_user_ids(\$_POST['cc_users'] ?? [], \$user)"),
    'the ticket page takes copy recipients through that rule');
$check(!preg_match('/array_map\(\s*\'intval\'\s*,\s*\$_POST\[\'cc_users\'\]/', $handlers),
    'the ticket page does not read the submitted list directly');
foreach (['create_share_link', 'revoke_share_link', 'add_shared_user', 'remove_shared_user'] as $action) {
    $check(preg_match('/if \(isset\(\$_POST\[\'' . $action . '\'\]\) && is_agent\(\)\)/', $handlers) === 1,
        "{$action} is accepted from the team only");
}

if ($failures > 0) {
    echo "Comment copy recipient test FAILED ({$failures})\n";
    exit(1);
}
echo "Comment copy recipient test passed\n";
