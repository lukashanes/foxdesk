<?php
/**
 * Changing the email address of one's own account.
 *
 * The address signs the person in and decides which incoming mail belongs to
 * them, so a new address counts only after its owner has opened a link sent
 * to it. Nothing is stored for a pending change: the link carries the address
 * and a signature only this installation can produce for this account.
 */

const FOXDESK_EMAIL_CHANGE_SECONDS = 86400;

/**
 * Signing key of one account. It mixes the installation secret with the stored
 * password hash, so a link stops working once the password changes.
 */
function email_change_signing_key(array $user): string
{
    $secret = defined('SECRET_KEY') ? (string) SECRET_KEY : '';

    return hash('sha256', 'email-change|' . $secret . '|' . (string) ($user['password'] ?? ''), true);
}

function email_change_token_signature(array $user, string $new_email, int $expires): string
{
    // The current address is part of the signature: once the account has moved
    // to another address, links issued before that no longer match.
    $data = implode('|', [
        (int) ($user['id'] ?? 0),
        strtolower((string) ($user['email'] ?? '')),
        strtolower($new_email),
        $expires,
    ]);

    return hash_hmac('sha256', $data, email_change_signing_key($user));
}

function email_change_token_create(array $user, string $new_email, ?int $now = null): string
{
    $expires = ($now ?? time()) + FOXDESK_EMAIL_CHANGE_SECONDS;
    $address = rtrim(strtr(base64_encode($new_email), '+/', '-_'), '=');

    return $expires . '.' . $address . '.' . email_change_token_signature($user, $new_email, $expires);
}

/**
 * The address a link confirms for this account, or null when the link is not
 * valid for it (wrong account, changed, expired, already used).
 */
function email_change_token_address(array $user, string $token, ?int $now = null): ?string
{
    if (empty($user['id']) || empty($user['password']) || strlen($token) > 1024) {
        return null;
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || strlen($parts[0]) > 12
        || !preg_match('/^[A-Za-z0-9_-]+$/', $parts[1]) || !preg_match('/^[0-9a-f]{64}$/', $parts[2])) {
        return null;
    }

    $expires = (int) $parts[0];
    if ($expires < ($now ?? time())) {
        return null;
    }

    $new_email = base64_decode(strtr($parts[1], '-_', '+/'), true);
    if ($new_email === false || !filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    if (!hash_equals(email_change_token_signature($user, $new_email, $expires), $parts[2])) {
        return null;
    }

    return $new_email;
}

/**
 * Send the confirmation link to the new address. The account is not changed.
 *
 * @return string 'sent', 'limited' or 'failed'
 */
function email_change_request(array $user, string $new_email): string
{
    if (!function_exists('rate_budget_reserve')) {
        require_once __DIR__ . '/rate-budget.php';
    }
    if (!rate_budget_reserve(['profile.email_change:' . (int) $user['id'] => [5, 3600]], 'Email change')) {
        return 'limited';
    }

    if (!function_exists('send_email_change_confirmation')) {
        require_once __DIR__ . '/mailer.php';
    }
    $link = get_app_url() . '/index.php?page=profile&confirm_email='
        . rawurlencode(email_change_token_create($user, $new_email));
    $sent = (bool) send_email_change_confirmation($new_email, $link);

    if (function_exists('log_security_event')) {
        log_security_event('email_change_requested', (int) $user['id'], $sent ? 'sent' : 'send_failed');
    }

    return $sent ? 'sent' : 'failed';
}

/**
 * Apply the change a link confirms.
 *
 * @return string 'changed', 'taken' or 'invalid'
 */
function email_change_confirm(array $user, string $token): string
{
    $new_email = email_change_token_address($user, $token);
    if ($new_email === null) {
        return 'invalid';
    }

    try {
        if (db_fetch_one('SELECT id FROM users WHERE email = ? AND id != ?', [$new_email, (int) $user['id']])) {
            return 'taken';
        }
        // Only while the account still has the address the link was issued for.
        $changed = db_update('users', ['email' => $new_email], 'id = ? AND email = ?', [(int) $user['id'], (string) $user['email']]);
    } catch (Throwable $e) {
        return 'taken';
    }
    if ((int) $changed !== 1) {
        return 'invalid';
    }

    if (function_exists('log_security_event')) {
        log_security_event('email_changed', (int) $user['id'], 'confirmed');
    }

    return 'changed';
}
