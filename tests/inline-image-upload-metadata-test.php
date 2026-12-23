<?php
// Execute the real browser upload handler with a file-storage fixture.
require dirname(__DIR__) . '/includes/api/upload-handler.php';

$attachments = [];
$drafts = [];
function require_csrf_token(...$args) {}
function current_user() { return ['id' => 10]; }
function get_ticket($id) { return ['id' => $id]; }
function can_see_ticket($ticket, $user) { return $ticket['id'] === 1; }
function upload_file($file, $types, $max = null, $visibility = 'private') {
    $GLOBALS['visibility'] = $visibility;
    return ['filename' => ($visibility === 'public' ? 'public/' : '') . 'test.png',
        'original_name' => 'TEST-image.png', 'mime_type' => 'image/png', 'file_size' => 100];
}
function editor_image_stage($upload, $user, $ticket) { $GLOBALS['drafts'][] = [$upload['filename'], $user, $ticket]; }
function db_insert($table, $row) { $GLOBALS['attachments'][] = [$table, $row]; return 20; }
function rate_limit_table_exists() { return false; }
class InlineUploadResponse extends Error {
    function __construct(public array $data) {}
}
function api_success($data) { throw new InlineUploadResponse($data); }
function api_error($message, $status = 400) { throw new Error($message, $status); }

session_start();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_FILES = ['file' => ['name' => 'TEST-image.png']];
foreach ([[], ['ticket_id' => '1']] as $fields) {
    $_POST = $fields + ['purpose' => 'editor-image'];
    try { api_upload(); } catch (InlineUploadResponse $response) {}
    if ($visibility !== 'private' || $attachments || $response->data['file']['url'] !== 'image.php?f=test.png') {
        throw new RuntimeException('An editor image left private draft storage before save.');
    }
}
if ($drafts !== [['test.png', 10, 0], ['test.png', 10, 1]]) {
    throw new RuntimeException('Draft upload did not bind the browser user and target ticket.');
}
$_POST = ['ticket_id' => '1'];
try { api_upload(); } catch (InlineUploadResponse $response) {}
if (count($attachments) !== 1 || $attachments[0][1]['ticket_id'] !== 1
    || ($response->data['file']['attachment_id'] ?? 0) !== 20) {
    throw new RuntimeException('Ordinary API upload lost its attachment ID or ticket ownership.');
}
echo "Private editor upload and normal ticket upload metadata OK\n";
