<?php
/**
 * The email address of an account signs the person in and decides which
 * incoming mail belongs to them. A new address therefore counts only after its
 * owner has opened the link sent to it.
 */
$root = dirname(__DIR__);
define('SECRET_KEY', 'TEST-installation-secret');

$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT UNIQUE, password TEXT, role TEXT, first_name TEXT);
    INSERT INTO users VALUES (10, 'test-customer@example.test', 'TEST-hash-A', 'user', 'TEST-Customer'),
        (11, 'test-other@example.test', 'TEST-hash-B', 'user', 'TEST-Other')");
$state = ['mail' => [], 'mail_ok' => true, 'budget_ok' => true, 'log' => []];

function db_fetch_one($sql, $params = [])
{
    $statement = $GLOBALS['db']->prepare($sql);
    $statement->execute($params);
    return $statement->fetch() ?: null;
}
function db_update($table, $data, $where, $where_params = [])
{
    $set = implode(' = ?, ', array_keys($data)) . ' = ?';
    $statement = $GLOBALS['db']->prepare("UPDATE {$table} SET {$set} WHERE {$where}");
    $statement->execute(array_merge(array_values($data), $where_params));
    return $statement->rowCount();
}
function rate_budget_reserve(array $budgets, string $label): bool { return $GLOBALS['state']['budget_ok']; }
function get_app_url() { return 'https://helpdesk.example.test'; }
function send_email_change_confirmation($to, $link)
{
    $GLOBALS['state']['mail'][] = ['to' => $to, 'link' => $link];
    return $GLOBALS['state']['mail_ok'];
}
function log_security_event($type, $user_id = null, $context = '') { $GLOBALS['state']['log'][] = $type; }

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $message . "\n";
    $failures += $ok ? 0 : 1;
};
$account = static fn(int $id): array => db_fetch_one('SELECT * FROM users WHERE id = ?', [$id]);
$token_of = static function (string $link): string {
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    return (string) ($query['confirm_email'] ?? '');
};

// The profile page must not write the new address for a customer or an agent.
$page = (string) file_get_contents($root . '/pages/profile.php');
$direct = preg_match_all('/db_update\(\'users\', \[\'email\' => \$new_email\]/', $page, $writes, PREG_OFFSET_CAPTURE);
$guarded = $direct === 1
    && preg_match('/\(\$user\[\'role\'\] \?\? \'\'\) === \'admin\'\) \{\s*(\/\/[^\n]*\s*)*$/', substr($page, 0, $writes[0][0][1])) === 1;
$check($direct === 0 || $guarded, 'only an administrator changes their own address without confirmation');
$check(str_contains($page, 'email_change_request($user, $new_email)'), 'the profile page asks for confirmation of a new address');
$check(str_contains($page, "email_change_confirm(\$user, (string) \$_GET['confirm_email'])"), 'the profile page applies a confirmed address');

if (!is_file($root . '/includes/email-change.php')) {
    $check(false, 'the confirmation of a new address exists');
    echo "Email change confirmation test FAILED ({$failures})\n";
    exit(1);
}
require $root . '/includes/email-change.php';

// Asking for a change sends a link and leaves the account as it is.
$customer = $account(10);
$check(email_change_request($customer, 'test-new@example.test') === 'sent', 'asking for a change sends a confirmation');
$check($account(10)['email'] === 'test-customer@example.test', 'the account keeps its address until the link is opened');
$mail = end($state['mail']);
$check($mail['to'] === 'test-new@example.test' && str_starts_with($mail['link'], 'https://helpdesk.example.test/index.php?page=profile&confirm_email='),
    'the link goes to the new address only');
$token = $token_of($mail['link']);

// Links that must not work.
$check(email_change_confirm($account(11), $token) === 'invalid', 'the link does not work for another account');
$forged = explode('.', $token);
$forged[1] = rtrim(strtr(base64_encode('test-victim@example.test'), '+/', '-_'), '=');
$check(email_change_confirm($customer, implode('.', $forged)) === 'invalid', 'the address in a link cannot be replaced');
$check(email_change_confirm($customer, '') === 'invalid' && email_change_confirm($customer, 'x.y.z') === 'invalid', 'a malformed link is refused');
$old = email_change_token_create($customer, 'test-new@example.test', time() - FOXDESK_EMAIL_CHANGE_SECONDS - 60);
$check(email_change_token_address($customer, $old) === null, 'an expired link is refused');
$check(email_change_token_address(['password' => 'TEST-hash-changed'] + $customer, $token) === null, 'a link stops working after a password change');
$check($account(10)['email'] === 'test-customer@example.test', 'refused links change nothing');

// The owner of the new address opens the link.
$check(email_change_confirm($customer, $token) === 'changed', 'the link applies the change');
$check($account(10)['email'] === 'test-new@example.test', 'the account has the confirmed address');
$check(email_change_confirm($account(10), $token) === 'invalid', 'the link works once');

// An address that someone else took in the meantime.
$customer = $account(10);
email_change_request($customer, 'test-other@example.test');
$check(email_change_confirm($customer, $token_of(end($state['mail'])['link'])) === 'taken', 'an address of another account is refused');
$check($account(10)['email'] === 'test-new@example.test', 'the account keeps its address when the new one is taken');

// Limits and delivery problems.
$sent_before = count($state['mail']);
$state['budget_ok'] = false;
$check(email_change_request($customer, 'test-third@example.test') === 'limited' && count($state['mail']) === $sent_before,
    'too many requests send nothing');
$state['budget_ok'] = true;
$state['mail_ok'] = false;
$check(email_change_request($customer, 'test-third@example.test') === 'failed', 'a confirmation that cannot be sent is reported');
$check($account(10)['email'] === 'test-new@example.test', 'the account keeps its address when the confirmation cannot be sent');

if ($failures > 0) {
    echo "Email change confirmation test FAILED ({$failures})\n";
    exit(1);
}
echo "Email change confirmation test passed\n";
