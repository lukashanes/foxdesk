<?php
/** Daily cleanup removes only never-saved editor images and leaves tickets alone by default. */
define('BASE_PATH', sys_get_temp_dir() . '/foxdesk-cleanup-' . bin2hex(random_bytes(4)));
$settings = $attachments = $text = $queries = [];
function get_setting($key, $default = null) { return $GLOBALS['settings'][$key] ?? $default; }
function save_setting($key, $value) { $GLOBALS['settings'][$key] = $value; }
function table_exists($table) { return true; }
function validate_sql_identifier($name) { return $name; }
function foxdesk_db_datetime_shift($amount, $unit) { return date('Y-m-d H:i:s', strtotime("$amount $unit")); }
function cleanup_old_notifications($days) { return 0; }
function db_query($sql, $params = []) {
    $GLOBALS['queries'][] = $sql;
    return new class { function rowCount() { return 0; } };
}
function db_fetch_one($sql, $params = []) {
    if (str_contains($sql, 'FROM attachments')) return in_array($params[0], $GLOBALS['attachments'], true) ? ['id' => 1] : null;
    foreach ($GLOBALS['text'] as $html) {
        if (str_contains($html, str_replace('\\', '', trim($params[0], '%')))) return ['id' => 1];
    }
    return null;
}
require dirname(__DIR__) . '/includes/upload-functions.php';
require dirname(__DIR__) . '/includes/maintenance-cleanup.php';
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$uploads = BASE_PATH . '/uploads';
mkdir($uploads, 0755, true);
register_shutdown_function(static function () use ($uploads): void {
    foreach (array_merge(glob($uploads . '/.pending/*') ?: [], array_filter(glob($uploads . '/*') ?: [], 'is_file')) as $file) unlink($file);
    foreach ([$uploads . '/.pending', $uploads, BASE_PATH] as $directory) @rmdir($directory);
});
$names = [];
foreach (['unused', 'fresh', 'saved', 'in-text'] as $i => $case) {
    $names[$case] = str_repeat((string) $i, 32) . '_1700000000.png';
    file_put_contents($uploads . '/' . $names[$case], 'TEST');
    editor_image_stage(['filename' => $names[$case]], 1, 0);
    if ($case !== 'fresh') touch(editor_image_marker_dir() . '/' . $names[$case], time() - 90001);
}
file_put_contents($uploads . '/logo.png', 'TEST');
$attachments = [$names['saved']];
$text = ['<img src="image.php?f=' . $names['in-text'] . '">'];

$result = foxdesk_run_daily_cleanup();
$check($result['errors'] === [] && $result['editor_images'] === 1, 'Exactly one unused image must be removed.');
$check(!is_file($uploads . '/' . $names['unused']), 'The unused image must be gone.');
foreach (['fresh', 'saved', 'in-text'] as $case) {
    $check(is_file($uploads . '/' . $names[$case]), 'Image must be kept: ' . $case);
}
$check(is_file($uploads . '/logo.png'), 'Files without a marker must never be touched.');
$check(array_values(array_diff(scandir(editor_image_marker_dir()), ['.', '..'])) === [$names['fresh']], 'Only the fresh marker may remain.');
$check($result['tickets'] === 0 && !preg_grep('/FROM tickets t/', $queries), 'Tickets must stay untouched by default.');
$check(!preg_grep('/DELETE FROM `?(email_ingest_logs|tickets|comments|attachments|activity_log)/', $queries), 'Business data and import keys must not be deleted.');
$check(foxdesk_run_daily_cleanup() === ['skipped' => true], 'Cleanup must run once a day.');
echo "Daily cleanup OK\n";
