<?php
/**
 * Deleting a comment clears the link from its files. Nothing then says whether
 * the comment was an internal note, so such a file stays with the team: it is
 * not listed to the customer and the customer cannot download it.
 */
$root = getenv('FOXDESK_TEST_SOURCE') ?: dirname(__DIR__);
define('BASE_PATH', $root);
define('UPLOAD_DIR', 'uploads/');
define('APP_URL', 'https://example.test');

$role = 'user';
function current_user() { global $role; return ['id' => 1, 'role' => $role]; }
function is_agent() { global $role; return $role !== 'user'; }
function auth_requires_2fa_setup() { return false; }
function get_ticket($id) { return ['id' => (int) $id, 'user_id' => 1]; }
function can_see_ticket($ticket, $user) { return true; }
function safe_html($html) { return $html; }
function get_ticket_comments($id) { return []; }
function get_ticket_time_entries($id, $strict = false) { return []; }
function get_ticket_time_breakdown($id, $strict = false) { return []; }
function table_exists($name) { return false; }
function column_exists($table, $column) { return true; }
function db_fetch_one($sql, $params = []) { return false; }
function db_fetch_all($sql, $params = [])
{
    if (str_contains($sql, 'FROM comments')) {
        return [];
    }
    $row = ['ticket_id' => 7, 'mime_type' => 'application/pdf', 'is_internal' => 0];
    return [
        ['id' => 1, 'filename' => 'TEST-ticket-file.pdf', 'comment_id' => null, 'is_comment_attachment' => 0] + $row,
        ['id' => 2, 'filename' => 'TEST-public-comment.pdf', 'comment_id' => 31, 'is_comment_attachment' => 1] + $row,
        ['id' => 3, 'filename' => 'TEST-deleted-comment.pdf', 'comment_id' => null, 'is_comment_attachment' => 1] + $row,
    ];
}

require $root . '/includes/upload-functions.php';
require $root . '/includes/modules/tickets/ticket-detail-read-model.php';
require $root . '/includes/modules/tickets/ticket-audience-preview.php';
require $root . '/includes/api/app-handler.php';

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};
$names = static fn(array $attachments): array => array_values(array_map(
    static fn(array $a): string => (string) ($a['filename'] ?? ''), $attachments));
$all = db_fetch_all('FROM attachments');
$kept = ['TEST-ticket-file.pdf', 'TEST-public-comment.pdf'];
$public_comments = [['id' => 31, 'is_internal' => 0]];

// Customer
$check($names(ticket_detail_activity_data(7)['attachments']) === $kept, 'the ticket activity does not list the file to the customer');
$check($names(ticket_detail_visible_attachments($all, [31 => true], false)) === $kept, 'the ticket page does not list the file to the customer');
$check($names(ticket_audience_preview_filter(['role' => 'user'], $public_comments, $all, [])['attachments']) === $kept,
    'the "view as customer" preview does not list the file');
$check($names(api_app_ticket_attachments(7, $public_comments)) === $kept, 'the app does not list the file to the customer');
$check(attachment_user_can_access($all[2], ['id' => 1, 'role' => 'user']) === false, 'the customer cannot download the file');
$check(attachment_user_can_access($all[0], ['id' => 1, 'role' => 'user']) === true, 'a file attached to the ticket itself stays available');
$check(attachment_user_can_access($all[1], ['id' => 1, 'role' => 'user']) === true, 'a file of an existing public comment stays available');

// Team
$role = 'agent';
$check(count(ticket_detail_activity_data(7)['attachments']) === 3, 'the team still sees every file in the activity');
$check(count(ticket_detail_visible_attachments($all, [], true)) === 3, 'the team still sees every file on the ticket page');
$check(count(ticket_audience_preview_filter(['role' => 'agent'], $public_comments, $all, [])['attachments']) === 3,
    'the preview for a colleague keeps every file');
$check(count(api_app_ticket_attachments(7, $public_comments)) === 3, 'the app still lists every file to the team');
$check(attachment_user_can_access($all[2], ['id' => 2, 'role' => 'agent']) === true, 'the team can still download the file');

if ($failures > 0) {
    echo "Deleted comment attachment test FAILED ({$failures})\n";
    exit(1);
}
echo "Deleted comment attachment test passed\n";
