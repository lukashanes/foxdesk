<?php

define('BASE_PATH', sys_get_temp_dir() . '/foxdesk-editor-image-' . bin2hex(random_bytes(4)));
register_shutdown_function(static function (): void {
    foreach (glob(BASE_PATH . '/uploads/.pending/*') ?: [] as $marker) unlink($marker);
    foreach (['/uploads/.pending', '/uploads', ''] as $directory) @rmdir(BASE_PATH . $directory);
});
require dirname(__DIR__) . '/includes/upload-functions.php';

$user = ['id' => 17];
$records = [];
function current_user() { return $GLOBALS['user']; }
function get_db() { return new stdClass(); }
function db_begin_owned($db) { return true; }
function db_commit_owned($owns, $db) { $GLOBALS['committed'] = true; }
function db_rollback_owned($owns, $db) { $GLOBALS['rolled_back'] = true; }
function foxdesk_db_datetime() { return '2026-12-21 10:00:00'; }
function db_fetch_one($sql, $params = []) { return null; }
function db_insert($table, $row) {
    if (!empty($GLOBALS['write_failed'])) throw new RuntimeException('TEST DB write failed');
    $GLOBALS['records'][] = [$table, $row];
    return 40;
}

$file = ['filename' => 'draft.png', 'original_name' => 'TEST-image.png', 'mime_type' => 'image/png', 'file_size' => 8];
$html = '<p>TEST description</p><img src="image.php?f=draft.png">';
editor_image_stage($file, 17, 0);
$user['id'] = 18;
save_with_editor_images($html, 0, static fn() => 31);
if ($records) throw new RuntimeException('A user claimed an image from a different owner.');

$user['id'] = 17;
save_with_editor_images($html, 99, static fn() => 32, 0, true);
if ($records) throw new RuntimeException('A draft image was claimed by a different kind of save.');

$write_failed = true;
try {
    save_with_editor_images($html, 0, static fn() => 31);
    throw new LogicException('Expected an attachment write error.');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'TEST DB write failed') throw $error;
}
if (empty($rolled_back) || !editor_image_pending('draft.png', 17) || !empty($committed)) {
    throw new RuntimeException('A failed attachment save was not rolled back or could not be retried.');
}

$write_failed = false;
if (save_with_editor_images($html, 0, static fn() => 31) !== 31
    || $records[0][0] !== 'attachments' || $records[0][1]['ticket_id'] !== 31
    || $records[0][1]['comment_id'] !== null || !$committed || editor_image_pending('draft.png', 17)) {
    throw new RuntimeException('New ticket did not claim its private image.');
}

editor_image_stage($file, 17, 31);
save_with_editor_images($html, 31, static fn() => 61, 0, true);
if ($records[1][1]['ticket_id'] !== 31 || $records[1][1]['comment_id'] !== 61 || $records[1][1]['is_internal'] !== 1) {
    throw new RuntimeException('Internal comment image lost comment visibility.');
}
echo "Editor image save binds real ticket and comment metadata and preserves rollback\n";
