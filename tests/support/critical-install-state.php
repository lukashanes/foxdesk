<?php

require __DIR__ . '/critical-db.php';

$schema = $argv[1] ?? '';
if (!preg_match('/^foxdesk_test_[a-f0-9]{16}$/D', $schema)) {
    throw new InvalidArgumentException('Expected a generated test database name.');
}
$db = critical_db_connection();
if (($argv[2] ?? '') === 'drop') {
    $db->exec("DROP DATABASE IF EXISTS $schema");
    exit;
}

$exists = $db->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
$exists->execute([$schema]);
if (!(int) $exists->fetchColumn()) {
    echo 'null';
    exit;
}

$db->exec("USE $schema");
$state = [
    'users' => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'activeAdmins' => (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn(),
    'notifications' => $db->query("SELECT setting_value FROM settings WHERE setting_key = 'email_notifications_enabled'")->fetchColumn(),
    'statuses' => (int) $db->query('SELECT COUNT(*) FROM statuses')->fetchColumn(),
    'hasMigrationLedger' => (bool) $db->query("SHOW TABLES LIKE 'foxdesk_schema_migrations'")->fetchColumn(),
];
if ($state['hasMigrationLedger']) {
    $state['migrations'] = $db->query('SELECT migration FROM foxdesk_schema_migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
}
echo json_encode($state, JSON_THROW_ON_ERROR);
