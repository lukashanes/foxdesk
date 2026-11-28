<?php

function critical_db_connection(): PDO
{
    $port = filter_var(getenv('FOXDESK_TEST_DB_PORT'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1024, 'max_range' => 65535],
    ]);
    if ($port === false) {
        throw new RuntimeException('Set FOXDESK_TEST_DB_PORT to the port of a disposable local MariaDB server.');
    }
    return new PDO("mysql:host=127.0.0.1;port={$port};charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function critical_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
