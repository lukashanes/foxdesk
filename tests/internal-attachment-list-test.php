<?php

// A client must not see an image from an internal note in the ticket's attachments.
$root = getenv('FOXDESK_TEST_SOURCE') ?: dirname(__DIR__);
define('BASE_PATH', $root);
define('UPLOAD_DIR', 'uploads/');
define('APP_URL', 'https://example.test');

$role = 'user';
function current_user() { global $role; return ['id' => 1, 'tenant_id' => 1, 'role' => $role]; }
function is_agent() { global $role; return $role !== 'user'; }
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
        return [['content' => '<img src="image.php?f=TEST-internal.png">']];
    }
    $row = ['ticket_id' => 7, 'tenant_id' => 1, 'comment_id' => null, 'mime_type' => 'image/png', 'is_internal' => 0];
    return [
        ['id' => 1, 'filename' => 'TEST-public.png'] + $row,
        ['id' => 2, 'filename' => 'TEST-internal.png', 'is_internal' => 1] + $row,
    ];
}

require $root . '/includes/upload-functions.php';
require $root . '/includes/modules/tickets/ticket-detail-read-model.php';

$names = static fn(): array => array_column(ticket_detail_activity_data(7)['attachments'], 'filename');
if ($names() !== ['TEST-public.png']) {
    fwrite(STDERR, 'A client sees an internal note image: ' . implode(', ', $names()) . PHP_EOL);
    exit(1);
}
$role = 'agent';
if (count($names()) !== 2) {
    fwrite(STDERR, "Staff must still see every attachment.\n");
    exit(1);
}
echo "Internal note images stay out of the client's attachment list\n";
