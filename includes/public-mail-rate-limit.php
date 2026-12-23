<?php
require_once __DIR__ . '/rate-budget.php';

/** Shared, atomic budgets for unauthenticated password-reset mail. */
function public_auth_mail_reserve(string $email): bool
{
    $email = strtolower(trim($email));
    $ip = get_client_ip();
    if ($email === '' || $ip === '') {
        return false;
    }
    $recipient = substr(hash('sha256', $email), 0, 32);
    $ip_hash = substr(hash('sha256', $ip), 0, 32);
    $configured_limit = getenv('FOXDESK_PUBLIC_MAIL_DAILY_LIMIT');
    $daily_limit = $configured_limit === false || $configured_limit === '' ? 1000 : (int) $configured_limit;

    return rate_budget_reserve([
        'pubmail.ip:' . $ip_hash => [5, 900],
        'pubmail.to:' . $recipient => [5, 900],
        'pubmail.dayto:' . $recipient => [10, 86400],
        'pubmail.cool:' . $recipient => [1, 60],
        'pubmail.day' => [max(1, min(100000, $daily_limit)), 86400],
    ], 'Public authentication mail');
}
