<?php

require_once __DIR__ . '/demo-gate.php';

function demo_account_email(string $role): string
{
    return match ($role) {
        'agent' => 'sarah.mitchell@example.test',
        'user' => 'ava.collins@example.test',
    };
}

function demo_session_start(): void
{
    $directory = demo_runtime_directory('sessions');
    $api = ($_GET['page'] ?? '') === 'api';
    if ($directory === null) {
        demo_reject(503, $api);
    }

    session_name('foxdesk_demo');
    ini_set('session.save_handler', 'files');
    session_save_path($directory);
    foxdesk_configure_session_cookie();
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    if (!session_start()) {
        demo_reject(503, $api);
    }

    $now = time();
    $state = $_SESSION['demo_limits'] ?? [];
    $login = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['page'] ?? '') === 'login';
    if (!demo_consume_limit($state, 'requests', 90, 60, $now)
        || ($login && !demo_consume_limit($state, 'logins', 4, 60, $now))) {
        demo_reject(429, $api);
    }
    $_SESSION['demo_limits'] = $state;
}

function demo_handle_auth_post(string $page): void
{
    if (!csrf_is_valid($_POST['csrf_token'])) {
        demo_reject(403);
    }
    if ($page === 'logout') {
        logout();
        header('Location: index.php?page=login', true, 303);
        exit;
    }

    $role = $_POST['demo_role'] === 'agent' ? 'agent' : 'user';
    $user = db_fetch_one(
        'SELECT id, email, first_name, last_name, role, language FROM users
         WHERE email = ? AND role = ? AND is_active = 1 AND deleted_at IS NULL',
        [demo_account_email($role), $role]
    );
    if (!$user || !session_regenerate_id(true)) {
        demo_reject(503);
    }

    $_SESSION = [
        'demo_limits' => $_SESSION['demo_limits'],
        'demo_expires' => time() + foxdesk_get_session_lifetime(),
        'user_id' => (int) $user['id'],
        'user_email' => $user['email'],
        'user_name' => $user['first_name'] . ' ' . $user['last_name'],
        'user_role' => $role,
        'lang' => $_SESSION['lang'] ?? foxdesk_effective_user_language($user),
    ];
    header('Location: index.php?page=work', true, 303);
    exit;
}
