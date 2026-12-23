<?php

require __DIR__ . '/security-request-fixture.php';

$request = <<<'PHP'
<?php
[$script, $endpoint, $file, $identity, $token, $token_key] = array_pad($argv, 6, '');
$_GET = ['f' => $file];
if ($token !== '') {
    $_GET[$token_key ?: 'share_token'] = $token;
}
register_shutdown_function(static function (): void {
    echo "\nSTATUS:" . (http_response_code() ?: 200);
});
if (str_starts_with($endpoint, 'pages/')) {
    // Pages are loaded by index.php after the configuration and helpers.
    defined('BASE_PATH') || define('BASE_PATH', __DIR__);
    require __DIR__ . '/config.php';
    require_once __DIR__ . '/includes/ticket-functions.php';
    // Own scope: page variables must not replace the fixture globals.
    (static function () use ($endpoint): void {
        require __DIR__ . '/' . $endpoint . '.php';
    })();
    return;
}
require __DIR__ . '/' . $endpoint . '.php';
PHP;

$config = <<<'PHP'
<?php
define('UPLOAD_DIR', 'uploads/');
define('APP_URL', 'https://foxdesk.example.test/support');

$attachments = [
    'ticket.png' => ['id' => 1, 'ticket_id' => 31],
    'comment.png' => ['id' => 2, 'ticket_id' => 31, 'comment_id' => 61],
    'internal.png' => ['id' => 3, 'ticket_id' => 31, 'is_internal' => 1],
    'internal-comment.png' => ['id' => 4, 'ticket_id' => 31, 'comment_id' => 62],
    'deleted-comment.png' => ['id' => 5, 'ticket_id' => 31, 'is_comment_attachment' => 1],
    'missing-comment.png' => ['id' => 6, 'ticket_id' => 31, 'comment_id' => 63],
    'other-ticket.png' => ['id' => 7, 'ticket_id' => 32],
    'foreign-comment.png' => ['id' => 8, 'ticket_id' => 31, 'comment_id' => 64],
    'mail.png' => ['id' => 9, 'ticket_id' => 31, 'comment_id' => 61, 'storage_path' => 'storage/tickets/mail.png'],
];
$comments = [
    61 => ['ticket_id' => 31, 'is_internal' => 0, 'user_id' => 25,
        'content' => '<img src="image.php?f=legacy-comment.png">'],
    62 => ['ticket_id' => 31, 'is_internal' => 1, 'user_id' => 29,
        'content' => '<img src="image.php?f=legacy-internal.png"><img src="image.php?f=legacy-mixed.png">'],
    64 => ['ticket_id' => 32, 'is_internal' => 0, 'user_id' => 27,
        'content' => '<img src="image.php?f=legacy-other.png">'],
];
$descriptions = [
    31 => '<img src="https://foxdesk.example.test/support/image.php?f=uploads%2Fpublic%2Flegacy-description.png&amp;v=1">'
        . '<img src="image.php?f=legacy-near.png.extra"><img src="image.php?f=legacy-mixed.png">'
        . '<img src="image.php?f=internal.png"><img src="https://other.example.test/image.php?f=legacy-foreign.png">'
        . '<p>image.php?f=legacy-text.png</p>',
    32 => '',
];

function current_user() {
    return match ($GLOBALS['identity']) {
        'owner', 'enrollment' => ['id' => 17, 'role' => 'user'],
        'other' => ['id' => 20, 'role' => 'user'],
        'agent' => ['id' => 25, 'role' => 'agent'],
        default => null,
    };
}
function is_logged_in() { return current_user() !== null; }
function is_agent() { return (current_user()['role'] ?? '') === 'agent'; }
function auth_requires_2fa_setup() { return $GLOBALS['identity'] === 'enrollment'; }
function get_ticket($id) {
    $description = $GLOBALS['descriptions'][$id] ?? null;
    return $description === null ? null : ['id' => (int) $id, 'description' => $description, 'type' => 'TEST',
        'title' => 'TEST ticket', 'status_color' => '#000000', 'status_name' => 'TEST', 'created_at' => '2026-01-01'];
}
function can_see_ticket($ticket, $user) { return in_array($user['id'], [17, 25], true) && $ticket['id'] === 31; }
function get_ticket_comments($ticket_id) {
    $rows = [];
    foreach ($GLOBALS['comments'] as $id => $comment) {
        if ($comment['ticket_id'] === $ticket_id) {
            $rows[] = $comment + ['id' => $id, 'first_name' => 'TEST', 'last_name' => 'Author', 'created_at' => '2026-01-01'];
        }
    }
    return $rows;
}
function fixture_attachment_row($name) {
    $attachment = $GLOBALS['attachments'][$name] ?? null;
    if (!$attachment) {
        return null;
    }
    $comment_id = $attachment['comment_id'] ?? null;
    return $attachment + ['filename' => $name, 'original_name' => $name, 'mime_type' => 'image/png',
        'comment_id' => $comment_id, 'is_comment_attachment' => (int) ($comment_id !== null), 'is_internal' => 0,
        'comment_is_internal' => $GLOBALS['comments'][$comment_id]['is_internal'] ?? null];
}
function db_fetch_one($sql, $params = []) {
    if (str_starts_with($sql, 'SHOW TABLES')) return ['table' => 'ticket_message_attachments'];
    if (str_contains($sql, 'WHERE a.filename = ?')) return fixture_attachment_row($params[0]);
    if (str_contains($sql, 'FROM ticket_message_attachments tma')) {
        return $params === ['storage/tickets/mail.png'] ? fixture_attachment_row('mail.png') : null;
    }
    if (str_contains($sql, 'FROM ticket_shares')) {
        $share = match ($params[0]) {
            hash('sha256', 'TEST-share') => ['ticket_id' => 31],
            hash('sha256', 'TEST-expired') => ['ticket_id' => 31, 'expires_at' => '2000-01-01'],
            hash('sha256', 'TEST-revoked') => ['ticket_id' => 31, 'is_revoked' => 1],
            hash('sha256', 'TEST-other-share') => ['ticket_id' => 32],
            default => null,
        };
        return $share === null ? null : $share + ['id' => 1, 'is_revoked' => 0, 'expires_at' => null];
    }
    if (str_contains($sql, 'FROM comments')) {
        $comment = $GLOBALS['comments'][$params[0]] ?? null;
        return $comment && $comment['ticket_id'] === $params[1] && !$comment['is_internal'] ? ['id' => $params[0]] : null;
    }
    if (str_contains($sql, 'FROM settings')) {
        $setting = ['uploads/public/logo.png' => 'app_logo', 'uploads/favicon.ico' => 'favicon',
            'uploads/report-logo.png' => 'report_company_logo'][$params[0]] ?? null;
        return $setting ? ['setting_key' => $setting] : null;
    }
    if (str_contains($sql, 'FROM organizations')) {
        return $params[0] === 'uploads/org-logo.png' ? ['id' => 1] : null;
    }
    if (str_contains($sql, 'FROM users u JOIN comments')) {
        return $params[0] === 'uploads/avatar.png' ? ['id' => 25] : null;
    }
    if (str_contains($sql, 'FROM users')) {
        return in_array($params[0], ['uploads/avatar.png', 'uploads/private-avatar.png'], true) ? ['id' => 25] : null;
    }
    return null;
}
function db_fetch_all($sql, $params = []) {
    if (str_contains($sql, 'FROM attachments a')) {
        $rows = array_map('fixture_attachment_row', array_keys($GLOBALS['attachments']));
        return array_filter($rows, static fn($row) => $row['ticket_id'] === $params[0]);
    }
    if (str_contains($sql, 'UNION ALL')) {
        return array_merge($GLOBALS['comments'], [
            ['ticket_id' => 31, 'is_internal' => 0, 'content' => $GLOBALS['descriptions'][31]],
        ]);
    }
    throw new LogicException('Unexpected fixture query: ' . $sql);
}
function db_update($table, $values, $where, $params) {}
function get_base_url() { return APP_URL; }
function get_settings() { return []; }
function get_ticket_code($id) { return 'TEST-' . $id; }
function get_app_language() { return 'en'; }
function get_app_direction() { return 'ltr'; }
function get_type_label($type) { return $type; }
function format_date($date) { return $date; }
function t($message, $params = []) { return $message; }
function tn($message, $count) { return (string) $count; }
function e($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function url($page) { return 'index.php?page=' . $page; }
function is_image_mime($mime) { return str_starts_with($mime, 'image/'); }
function safe_html($html) { return $html; }
function render_content($html) { return safe_html($html); }
PHP;

$bootstrap = <<<'PHP'
<?php
function foxdesk_bootstrap_session() {
    $_SESSION['editor_images'] = [
        'draft.png' => ['user_id' => 17, 'ticket_id' => 0, 'expires_at' => time() + 30],
        'expired.png' => ['user_id' => 17, 'ticket_id' => 0, 'expires_at' => time() - 1],
    ];
}
PHP;

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1EAAAAASUVORK5CYII=', true);
$ico = pack('vvvCCCCvvVV', 0, 1, 1, 1, 1, 0, 0, 1, 32, strlen($png), 22) . $png;
$files = ['request.php' => $request, 'config.php' => $config,
    'includes/session-bootstrap.php' => $bootstrap,
    'includes/ticket-functions.php' => '<?php require_once __DIR__ . "/upload-functions.php"; require_once __DIR__ . "/ticket-share-functions.php";',
    'uploads/favicon.ico' => $ico, 'storage/tickets/mail.png' => $png];
foreach ([
    'ticket.png', 'comment.png', 'internal.png', 'internal-comment.png', 'deleted-comment.png', 'missing-comment.png',
    'other-ticket.png', 'foreign-comment.png', 'draft.png', 'expired.png', 'orphan.png', 'public/unregistered.png',
    'public/logo.png', 'report-logo.png', 'org-logo.png', 'avatar.png', 'private-avatar.png',
    'public/legacy-description.png', 'legacy-comment.png', 'legacy-internal.png', 'legacy-mixed.png', 'legacy-other.png',
    'legacy-foreign.png', 'legacy-text.png', 'legacy-near.png',
] as $file) {
    $files['uploads/' . $file] = $png;
}
$root = security_fixture_app([
    'attachment.php', 'image.php', 'includes/upload-functions.php', 'includes/runtime-error-log.php',
    'includes/security-helpers.php',
    'includes/ticket-share-functions.php', 'pages/ticket-share.php',
], $files);

$assert_access = static function ($endpoint, $file, $identity, $token, $expected, $token_key = 'share_token') use ($root): void {
    [$body, $errors] = security_fixture_request($root, $endpoint, $file, $identity, $token, $token_key);
    if ($body !== ($expected === false ? "\nSTATUS:403" : $expected . "\nSTATUS:200") || $errors !== '') {
        throw new RuntimeException("Unexpected file access for $endpoint / $file / $identity / $token. $errors");
    }
};

// main allowed any file in public/ without checking metadata.
$assert_access('image', 'public/unregistered.png', 'anonymous', '', false);
foreach (['attachment', 'image'] as $endpoint) {
    foreach ([
        ['ticket.png', 'anonymous', '', false],
        ['ticket.png', 'anonymous', 'TEST-share', true],
        ['comment.png', 'anonymous', 'TEST-share', true],
        ['ticket.png', 'anonymous', 'TEST-expired', false],
        ['ticket.png', 'anonymous', 'TEST-revoked', false],
        ['ticket.png', 'anonymous', 'TEST-invalid', false],
        ['ticket.png', 'owner', 'TEST-revoked', true],
        ['ticket.png', 'other', '', false],
        ['ticket.png', 'enrollment', '', false],
        ['ticket.png', 'owner', '', true],
        ['internal.png', 'owner', '', false],
        ['internal.png', 'agent', '', true],
        ['internal.png', 'agent', 'TEST-share', true],
        ['internal.png', 'owner', 'TEST-share', false],
        ['ticket.png', 'other', 'TEST-revoked', false],
        ['internal-comment.png', 'anonymous', 'TEST-share', false],
        ['deleted-comment.png', 'anonymous', 'TEST-share', false],
        ['missing-comment.png', 'anonymous', 'TEST-share', false],
        ['foreign-comment.png', 'anonymous', 'TEST-share', false],
        ['other-ticket.png', 'anonymous', 'TEST-share', false],
        ['other-ticket.png', 'anonymous', 'TEST-other-share', true],
    ] as [$file, $identity, $token, $allowed]) {
        $assert_access($endpoint, 'uploads/' . $file, $identity, $token, $allowed ? $png : false);
    }
}
$assert_access('attachment', 'storage/tickets/mail.png', 'anonymous', 'TEST-share', $png);
$assert_access('image', 'comment.png', 'anonymous', 'TEST-share', $png, 'token');
foreach (['public/logo.png', 'report-logo.png', 'org-logo.png', 'avatar.png'] as $file) {
    $assert_access('image', $file, 'anonymous', '', $png);
}
$assert_access('image', 'favicon.ico', 'anonymous', '', $ico);
foreach ([
    ['private-avatar.png', 'anonymous', '', false],
    ['private-avatar.png', 'owner', '', true],
    ['draft.png', 'anonymous', 'TEST-share', false],
    ['draft.png', 'other', '', false],
    ['draft.png', 'owner', '', true],
    ['expired.png', 'owner', '', false],
    ['orphan.png', 'agent', '', false],
    ['public/legacy-description.png', 'anonymous', '', false],
    ['public/legacy-description.png', 'owner', '', true],
    ['public/legacy-description.png', 'other', '', false],
    ['public/legacy-description.png', 'enrollment', '', false],
    ['public/legacy-description.png', 'anonymous', 'TEST-share', true],
    ['public/legacy-description.png', 'anonymous', 'TEST-expired', false],
    ['public/legacy-description.png', 'anonymous', 'TEST-revoked', false],
    ['legacy-comment.png', 'owner', '', true],
    ['legacy-comment.png', 'anonymous', 'TEST-share', true],
    ['legacy-internal.png', 'owner', '', false],
    ['legacy-internal.png', 'agent', '', true],
    ['legacy-internal.png', 'anonymous', 'TEST-share', false],
    ['legacy-mixed.png', 'owner', '', false],
    ['legacy-mixed.png', 'anonymous', 'TEST-share', false],
    ['legacy-other.png', 'anonymous', 'TEST-share', false],
    ['legacy-other.png', 'anonymous', 'TEST-other-share', true],
    ['legacy-foreign.png', 'owner', '', false],
    ['legacy-text.png', 'owner', '', false],
    ['legacy-near.png', 'owner', '', false],
] as [$file, $identity, $token, $allowed]) {
    $assert_access('image', $file, $identity, $token, $allowed ? $png : false);
}

[$page, $errors] = security_fixture_request($root, 'pages/ticket-share', '', 'anonymous', 'TEST-share', 'token');
foreach ([
    'attachment.php?f=uploads%2Fticket.png&amp;share_token=TEST-share',
    'attachment.php?f=uploads%2Fcomment.png&amp;share_token=TEST-share',
    'image.php?f=uploads%2Fpublic%2Flegacy-description.png&amp;share_token=TEST-share',
    'image.php?f=legacy-comment.png&amp;share_token=TEST-share',
    'https://other.example.test/image.php?f=legacy-foreign.png"',
] as $url) {
    if (!str_contains($page, $url) || $errors !== '') {
        throw new RuntimeException('The shared ticket did not render its expected image or attachment URL. ' . $errors);
    }
}
foreach (['deleted-comment.png', 'missing-comment.png', 'foreign-comment.png', 'internal-comment.png', 'legacy-internal.png'] as $file) {
    if (str_contains($page, $file)) {
        throw new RuntimeException('The shared ticket rendered an unavailable attachment or comment.');
    }
}
echo "Shared attachments, branding, avatars and legacy editor images respect their access rules\n";
