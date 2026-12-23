<?php
/** Incoming mail is always saved; automatic replies and files from unknown senders are limited. */
$rows = $settings = $sent = [];
$account = null;
class ReplyLimitTransaction {
    private bool $active = false;
    private array $snapshot = [];
    function inTransaction() { return $this->active; }
    function beginTransaction() { $this->snapshot = $GLOBALS['rows']; $this->active = true; }
    function commit() { $this->active = false; }
    function rollBack() { $GLOBALS['rows'] = $this->snapshot; $this->active = false; }
}
$db = new ReplyLimitTransaction();
function get_db() { return $GLOBALS['db']; }
function rate_limit_table_exists() { return empty($GLOBALS['missing_table']); }
function column_exists(...$args) { return true; }
function t($text) { return $text; }
function email_ingest_load_settings() { return $GLOBALS['settings']; }
function send_email($to, $subject, $body) { $GLOBALS['sent'][] = $to; return true; }
function db_fetch_all($sql, $params = []) { return [['email' => 'admin@example.test']]; }
function db_query($sql, $params) {
    if (str_starts_with($sql, 'INSERT IGNORE')) {
        $GLOBALS['rows'][$params[0]] ??= ['id' => $params[0], 'attempts' => 0, 'window_start' => $params[1]];
    } else {
        $GLOBALS['rows'][$params[3]] = ['id' => $params[3], 'attempts' => $params[0], 'window_start' => $params[1]];
    }
}
function db_fetch_one($sql, $params = []) {
    return str_contains($sql, 'FROM users') ? $GLOBALS['account'] : ($GLOBALS['rows'][$params[0]] ?? null);
}
require dirname(__DIR__) . '/includes/email-ingest-limits.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$replies = static function (int $count, callable $address): int {
    $GLOBALS['rows'] = $GLOBALS['sent'] = [];
    return count(array_filter(range(1, $count), static fn($i) => email_ingest_reserve_reply($address($i))));
};
$one = static fn($i) => $i % 2 ? 'Person@example.test' : ' person@EXAMPLE.test ';
$many = static fn($i) => "person{$i}@example.test";

$check($replies(60, $one) === 10, 'One sender must get at most ten replies a day by default.');
$check($sent === ['admin@example.test'], 'Administrators must get exactly one alert.');
$check($replies(60, $many) === 60 && $sent === [], 'Ordinary traffic below the total must not be limited.');
$settings = ['imap_reply_daily_limit' => '25', 'imap_reply_daily_limit_per_sender' => '5'];
$check($replies(60, $many) === 25 && count($sent) === 1, 'The configured total must hold across senders.');
$rows['inmail.day']['window_start'] = date('Y-m-d H:i:s', time() - 86401);
$check(email_ingest_reserve_reply('late@example.test'), 'The next day must allow replies again.');
$settings = ['imap_reply_daily_limit' => '0'];
$check($replies(5, $many) === 0 && $sent === [], 'Zero must turn replies off without an alert.');
$settings = ['imap_reply_daily_limit' => 'abc', 'imap_reply_daily_limit_per_sender' => '-1'];
$check(email_ingest_reply_limits() === ['total' => 200, 'per_sender' => 10], 'Invalid settings must use the defaults.');
$settings = [];
$missing_table = true;
$check($replies(3, $many) === 0, 'Replies must stop when the counter cannot be stored.');

$new = ['role' => 'user', 'auth_version' => 0, 'organization_id' => null, 'last_name' => '', 'reset_token' => 'x'];
$known = ['source' => 'workspace_user', 'user_id' => 5];
$check(!email_ingest_sender_may_attach(null), 'Unknown senders must not add files.');
$check(email_ingest_sender_may_attach(['source' => 'allowlist', 'user_id' => null]), 'Allowed senders must keep adding files.');
$account = $new;
$check(!email_ingest_sender_may_attach($known), 'The second message of an unknown sender must not add files.');
foreach ([['reset_token' => null], ['auth_version' => 1], ['organization_id' => 3], ['last_name' => 'Test'], ['role' => 'agent']] as $confirmed) {
    $account = $confirmed + $new;
    $check(email_ingest_sender_may_attach($known), 'Confirmed accounts must keep adding files: ' . key($confirmed));
}
$check(str_starts_with(email_ingest_with_attachment_notice('TEST text'), "TEST text\n\nAttachments"), 'Plain text must be kept.');
$check(str_starts_with(email_ingest_with_attachment_notice('<p>TEST</p>'), '<p>TEST</p><p>Attachments'), 'HTML must be kept.');

$root = dirname(__DIR__);
foreach (['includes/email-ingest-functions.php', 'includes/microsoft-email-ingest.php'] as $file) {
    $check(str_contains((string) file_get_contents($root . '/' . $file), 'email_ingest_sender_may_attach('), 'File rule is missing: ' . $file);
}
echo "Incoming mail reply limits and attachment rule OK\n";
