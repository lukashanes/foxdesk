<?php
/** Old request log rows could hold form contents. The update removes them once and keeps other channels. */

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$purge = require dirname(__DIR__) . '/migrations/2026122101_purge_legacy_request_logs.php';
$purge($pdo); // No table yet: nothing to do.

$pdo->exec('CREATE TABLE debug_log (id INTEGER PRIMARY KEY, channel TEXT, context TEXT)');
$insert = $pdo->prepare('INSERT INTO debug_log (channel, context) VALUES (?, ?)');
$insert->execute(['general', 'TEST-keep']);
for ($i = 0; $i < 501; $i++) {
    $insert->execute(['request', 'TEST-legacy']);
}
$purge($pdo);
$purge($pdo);
if ($pdo->query('SELECT channel FROM debug_log')->fetchAll(PDO::FETCH_COLUMN) !== ['general']) {
    throw new RuntimeException('The migration must remove every old request row and keep other channels.');
}

$cron = (string) file_get_contents(dirname(__DIR__) . '/pages/cron.php');
$cleanup = (string) file_get_contents(dirname(__DIR__) . '/includes/maintenance-cleanup.php');
if (!str_contains($cron, 'foxdesk_run_daily_cleanup();') || !str_contains($cleanup, "'debug_log'")) {
    throw new RuntimeException('Daily maintenance must prune request log rows.');
}
echo "Request log purge OK\n";
