<?php
/**
 * Limits for e-mails that FoxDesk sends in response to incoming mail, and the
 * rule for accepting files from senders nobody has confirmed yet.
 *
 * Incoming messages are always saved. Only the automatic replies are limited.
 */
require_once __DIR__ . '/rate-budget.php';

function email_ingest_reply_limit($value, int $default): int
{
    $value = trim((string) $value);
    return ctype_digit($value) ? min(100000, (int) $value) : $default;
}

/** Zero turns automatic replies off. */
function email_ingest_reply_limits(): array
{
    $settings = email_ingest_load_settings();
    return [
        'total' => email_ingest_reply_limit($settings['imap_reply_daily_limit'] ?? '', 200),
        'per_sender' => email_ingest_reply_limit($settings['imap_reply_daily_limit_per_sender'] ?? '', 10),
    ];
}

/** Reserve one automatic e-mail. Tells administrators once a day when a limit is reached. */
function email_ingest_reserve_reply(string $recipient): bool
{
    $recipient = strtolower(trim($recipient));
    $limits = email_ingest_reply_limits();
    if ($recipient === '' || $limits['total'] === 0 || $limits['per_sender'] === 0) {
        return false;
    }
    $allowed = rate_budget_reserve([
        'inmail.day' => [$limits['total'], 86400],
        'inmail.to:' . substr(hash('sha256', $recipient), 0, 32) => [$limits['per_sender'], 86400],
    ], 'Incoming mail replies');
    if (!$allowed) {
        email_ingest_alert_reply_limit();
    }
    return $allowed;
}

function email_ingest_alert_reply_limit(): void
{
    if (!function_exists('send_email') || !rate_budget_reserve(['inmail.alert' => [1, 86400]], 'Incoming mail alert')) {
        return;
    }
    $sql = "SELECT email FROM users WHERE role = 'admin' AND is_active = 1";
    if (column_exists('users', 'deleted_at')) {
        $sql .= ' AND deleted_at IS NULL';
    }
    $subject = t('Incoming e-mail limit reached');
    $body = t('FoxDesk reached the daily limit of automatic replies to incoming e-mails. New messages are still saved as tickets, but some senders do not get a confirmation. Check the incoming e-mail log for unusual traffic.');
    foreach (db_fetch_all($sql . ' ORDER BY id LIMIT 10') as $admin) {
        @send_email((string) $admin['email'], $subject, $body);
    }
}

/**
 * Files are accepted from allowed senders and from confirmed accounts.
 *
 * The first message from an unknown address creates an account. Until its owner
 * sets a password, or an administrator completes the account or allows the
 * address, later messages must not count as coming from a known person.
 */
function email_ingest_sender_may_attach(?array $allowed_sender): bool
{
    if (!$allowed_sender) {
        return false;
    }
    if (($allowed_sender['source'] ?? '') !== 'workspace_user') {
        return true;
    }
    $user = db_fetch_one('SELECT * FROM users WHERE id = ? LIMIT 1', [(int) ($allowed_sender['user_id'] ?? 0)]);
    if (!$user) {
        return false;
    }
    $unconfirmed = ($user['role'] ?? '') === 'user'
        && (int) ($user['auth_version'] ?? 0) === 0
        && empty($user['organization_id'])
        && trim((string) ($user['last_name'] ?? '')) === ''
        && !empty($user['reset_token']);
    return !$unconfirmed;
}

/** Tell the reader that files are missing, so nobody has to guess. */
function email_ingest_with_attachment_notice(string $body): string
{
    $notice = t('Attachments were not saved because the sender is not confirmed. Allow the sender and ask for the files again.');
    return $body !== strip_tags($body)
        ? $body . '<p>' . htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') . '</p>'
        : rtrim($body) . "\n\n" . $notice;
}
