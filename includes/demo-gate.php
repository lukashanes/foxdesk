<?php

require_once __DIR__ . '/demo-mode.php';

/**
 * Allow only reviewed routes and query parameters. New routes are closed by default.
 */
function demo_request_allowed(string $entry, string $method, array $query, array $post = []): bool
{
    if (!is_demo_mode()) {
        return true;
    }

    if ($entry !== 'index.php') {
        return false;
    }

    $page = $query['page'] ?? 'work';
    if (!is_string($page)) {
        return false;
    }

    if ($method === 'POST') {
        if ($query !== ['page' => $page] || !is_string($post['csrf_token'] ?? null)) {
            return false;
        }
        if ($page === 'logout') {
            return array_keys($post) === ['csrf_token'];
        }
        return $page === 'login'
            && count($post) === 2
            && in_array($post['demo_role'] ?? null, ['agent', 'client'], true);
    }

    if (!in_array($method, ['GET', 'HEAD'], true)) {
        return false;
    }

    $pages = [
        'login' => [],
        'health' => [],
        'work' => ['queue', 'queue_page', 'period', 'time_scope', 'from_date', 'to_date'],
        'dashboard' => [],
        'inbox' => ['queue'],
        'tickets' => ['work_view', 'archived', 'view_mode', 'view', 'status', 'organization', 'priority',
            'assigned_to', 'assignment', 'search', 'search_scope', 'user', 'created_date', 'due_date',
            'tags', 'tag', 'sort', 'scope', 'p', 'page_size'],
        'ticket' => ['id', 't', 'hash', 'ref', 'nid'],
        'notifications' => ['filter'],
        'time' => ['time_range', 'period', 'from_date', 'to_date', 'time_scope', 'agent', 'client',
            'billable', 'search', 'p', 'page_size', 'export'],
        'client' => ['id', 'tab', 'work_view', 'period', 'time_range', 'from_date', 'to_date',
            'billable', 'search', 'p', 'page_size'],
    ];
    $api = [
        'csrf-token' => [],
        'get_active_timer' => [],
        'get_active_timers' => [],
        'get-notification-count' => [],
        'get-notifications' => ['limit', 'offset', 'include_resolved'],
        'get-timeline' => ['ticket_id'],
        'get-tags' => [],
        'search-tickets' => ['q'],
        'global-search' => ['q', 'limit'],
    ];

    if ($page === 'api') {
        $action = $query['action'] ?? null;
        if (!is_string($action) || !isset($api[$action])) {
            return false;
        }
        $keys = array_merge(['action'], $api[$action]);
    } elseif ($page === 'admin' && ($query['section'] ?? null) === 'reports') {
        $keys = ['section', 'tab', 'time_range', 'period', 'from_date', 'to_date',
            'organizations', 'agents', 'tags', 'show_money', 'export'];
    } elseif (isset($pages[$page])) {
        $keys = $pages[$page];
    } else {
        return false;
    }

    foreach ($query as $key => $value) {
        if (!in_array($key, $keys, true) && !in_array($key, ['page', 'lang'], true)) {
            return false;
        }
        if (is_string($value) && strlen($value) <= 1024 && !str_contains($value, "\0")
            && preg_match('//u', $value) === 1) {
            continue;
        }
        if ($page !== 'admin' || !in_array($key, ['organizations', 'agents'], true)
            || !is_array($value) || !array_is_list($value) || count($value) > 40) {
            return false;
        }
        foreach ($value as $id) {
            if (!is_string($id) || ($id !== '' && !ctype_digit($id)) || strlen($id) > 9) {
                return false;
            }
        }
    }
    return true;
}

function demo_peer_address(array $server): string
{
    $ip = filter_var($server['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '';
    $packed = $ip !== '' ? inet_pton($ip) : false;
    if ($packed !== false && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
        return inet_ntop(substr($packed, 12));
    }
    return $packed !== false ? inet_ntop($packed) : '';
}

function demo_uses_trusted_proxy(array $server): bool
{
    $peer = demo_peer_address($server);
    $trusted = array_map('trim', explode(',', (string) getenv('FOXDESK_TRUSTED_PROXIES')));
    return $peer !== '' && in_array($peer, $trusted, true);
}

function demo_client_address(array $server): string
{
    if (demo_uses_trusted_proxy($server)) {
        // The proxy must overwrite this header with one validated address.
        $forwarded = demo_peer_address(['REMOTE_ADDR' => $server['HTTP_X_REAL_IP'] ?? '']);
        if ($forwarded !== '') {
            return $forwarded;
        }
    }
    return demo_peer_address($server);
}

function demo_runtime_directory(string $subdirectory): ?string
{
    $configured = getenv('FOXDESK_DEMO_STATE_DIR');
    $root = realpath($configured !== false && $configured !== '' ? $configured : '/run/foxdesk-demo');
    $directory = $root === false ? false : realpath($root . '/' . $subdirectory);
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)) ?: dirname(__DIR__);
    if ($directory === false || $directory !== $root . DIRECTORY_SEPARATOR . $subdirectory || !is_writable($directory)) {
        return null;
    }
    foreach ([$documentRoot, dirname(__DIR__)] as $webroot) {
        if ($directory === $webroot || str_starts_with($directory, $webroot . DIRECTORY_SEPARATOR)) {
            return null;
        }
    }
    return $directory;
}

function demo_consume_limit(array &$state, string $scope, int $limit, int $seconds, int $now): bool
{
    $window = intdiv($now, $seconds);
    if (($state[$scope][0] ?? null) !== $window) {
        $state[$scope] = [$window, 0];
    }
    if ($state[$scope][1] >= $limit) {
        return false;
    }
    $state[$scope][1]++;
    return true;
}

function demo_ip_limit(array $server, bool $login): int
{
    $secret = (string) getenv('FOXDESK_DEMO_RATE_KEY');
    $directory = demo_runtime_directory('limits');
    if (strlen($secret) < 32 || $directory === null) {
        return 503;
    }
    $id = hash_hmac('sha256', demo_client_address($server), $secret);
    // At most 4096 files, with no raw addresses and bounded records per file.
    $file = @fopen($directory . '/' . substr($id, 0, 3), 'c+');
    if ($file === false) {
        return 503;
    }

    try {
        if (!flock($file, LOCK_EX)) {
            return 503;
        }
        $stored = stream_get_contents($file, 65536);
        $records = $stored === '' ? [] : json_decode((string) $stored, true);
        if (!is_array($records)) {
            return 503;
        }
        $now = time();
        $records = array_filter($records, static fn(array $record): bool => $record['expires'] > $now);
        if (!isset($records[$id]) && count($records) >= 128) {
            return 429;
        }
        $record = $records[$id] ?? [];
        if (!demo_consume_limit($record, 'requests', 120, 60, $now)
            || ($login && !demo_consume_limit($record, 'logins', 8, 60, $now))) {
            return 429;
        }
        $record['expires'] = (intdiv($now, 60) + 1) * 60;
        $records[$id] = $record;
        $encoded = json_encode($records, JSON_THROW_ON_ERROR);
        rewind($file);
        return fwrite($file, $encoded) === strlen($encoded) && ftruncate($file, strlen($encoded)) && fflush($file)
            ? 200 : 503;
    } finally {
        fclose($file);
    }
}

function demo_reject(int $status, bool $api = false): never
{
    $key = match ($status) {
        413 => 'demo.request_too_large',
        429 => 'demo.rate_limited',
        503 => 'demo.unavailable',
        default => 'demo.read_only',
    };
    // The early gate deliberately avoids config, database and session bootstrap.
    $locale = $_SESSION['lang'] ?? $_GET['lang'] ?? 'en';
    $catalogFile = is_string($locale) && preg_match('/^[a-zA-Z-]{2,20}$/D', $locale)
        ? __DIR__ . '/lang/' . $locale . '.php' : '';
    $catalog = $catalogFile !== '' && is_file($catalogFile) ? require $catalogFile : [];
    $message = $catalog[$key] ?? (require __DIR__ . '/lang/en.php')[$key];
    http_response_code($status);
    if ($status === 429) {
        header('Retry-After: 60');
    }
    if ($api) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><title>FoxDesk</title><p>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    exit;
}

function demo_guard(): void
{
    static $checked = false;
    if ($checked || !is_demo_mode() || PHP_SAPI === 'cli') {
        return;
    }
    $checked = true;
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');

    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $entry = $script === dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php'
        && empty($_SERVER['PATH_INFO']) ? 'index.php' : '';
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $page = $_GET['page'] ?? '';
    $api = $page === 'api' || $script === __DIR__ . DIRECTORY_SEPARATOR . 'api.php';
    $login = $entry === 'index.php' && $method === 'POST' && $page === 'login';
    $limit = demo_ip_limit($_SERVER, $login);
    if ($limit !== 200) {
        demo_reject($limit, $api);
    }

    if ($method === 'POST' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        demo_reject(413, $api);
    }
    if (!demo_request_allowed($entry, $method, $_GET, $_POST)
        || isset($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        demo_reject(403, $api);
    }
    if ($method === 'POST') {
        $body = file_get_contents('php://input', false, null, 0, 8193);
        if ($body === false || strlen($body) > 8192) {
            demo_reject(413);
        }
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/x-www-form-urlencoded') {
            demo_reject(403);
        }
    }
}

demo_guard();
