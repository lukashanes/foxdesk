<?php
/**
 * A backup code signs in once. When two requests arrive together, both read the
 * same stored list; only the one that actually removes the code may succeed.
 */
$stored = json_encode([hash('sha256', 'abcd-1234'), hash('sha256', 'efgh-5678')]);
$GLOBALS['backup_test'] = ['stored' => $stored, 'updates' => []];

function db_fetch_one($sql, $params = [])
{
    // Every request in the race sees the list as it was before any of them wrote.
    return ['id' => 7, 'totp_backup_codes' => $GLOBALS['backup_test']['read'] ?? $GLOBALS['backup_test']['stored']];
}

function db_update($table, $data, $where, $where_params = [])
{
    $GLOBALS['backup_test']['updates'][] = [$where, $where_params];
    // Behave like the database: the row changes only if every condition holds.
    $expects_current = str_contains($where, 'totp_backup_codes = ?');
    if ($expects_current && end($where_params) !== $GLOBALS['backup_test']['stored']) {
        return 0;
    }
    $GLOBALS['backup_test']['stored'] = $data['totp_backup_codes'];
    return 1;
}

function log_security_event($type, $user_id = null, $context = '')
{
}

require dirname(__DIR__) . '/includes/totp.php';

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};

// Both requests read the list before either one writes.
$GLOBALS['backup_test']['read'] = $stored;
$first = verify_backup_code(7, 'ABCD-1234');
$second = verify_backup_code(7, 'abcd1234');
$check($first === true, 'the first request signs in with the code');
$check($second === false, 'a second request that read the same list is refused');
$check(count(json_decode($GLOBALS['backup_test']['stored'], true)) === 1, 'exactly one code was used up');

unset($GLOBALS['backup_test']['read']);
$check(verify_backup_code(7, 'abcd-1234') === false, 'the used code does not work again');
$check(verify_backup_code(7, 'efgh-5678') === true, 'another code still works');
$check(verify_backup_code(7, 'zzzz-0000') === false, 'an unknown code is refused');

if ($failures > 0) {
    echo "Backup code single use test FAILED ({$failures})\n";
    exit(1);
}
echo "Backup code single use test passed\n";
