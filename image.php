<?php
/**
 * Image Proxy - serves uploaded images through PHP.
 *
 * Protected images use ticket, share or draft authorization.
 */

defined('BASE_PATH') || define('BASE_PATH', __DIR__);
defined('SESSION_LIFETIME') || define('SESSION_LIFETIME', 2592000);
defined('REMEMBER_ME_DURATION') || define('REMEMBER_ME_DURATION', 30 * 86400);
require_once BASE_PATH . '/includes/runtime-error-log.php';
foxdesk_register_runtime_error_log();

require_once BASE_PATH . '/includes/security-helpers.php';
security_enforce_public_request_limit();

$raw = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$token = $_GET['share_token'] ?? $_GET['token'] ?? '';
$share_token = is_string($token) ? trim($token) : '';
$requested = trim(str_replace('\\', '/', explode('?', $raw)[0]));
$requested = ltrim($requested, '/');

if ($requested === '' || str_contains($requested, '..') || !preg_match('/^[A-Za-z0-9._\/-]+$/', $requested)) {
    http_response_code(400);
    exit;
}

$upload_dir = 'uploads';

if (file_exists(BASE_PATH . '/config.php')) {
    require_once BASE_PATH . '/config.php';
    $upload_dir = trim((defined('UPLOAD_DIR') ? UPLOAD_DIR : 'uploads/'), '/\\');

    if (file_exists(BASE_PATH . '/includes/session-bootstrap.php')) {
        require_once BASE_PATH . '/includes/session-bootstrap.php';
    }
    if (file_exists(BASE_PATH . '/includes/database.php')) {
        require_once BASE_PATH . '/includes/database.php';
    }
    if (function_exists('foxdesk_bootstrap_session')) {
        foxdesk_bootstrap_session();
    }
    if (file_exists(BASE_PATH . '/includes/functions.php')) {
        require_once BASE_PATH . '/includes/functions.php';
    }
    if (file_exists(BASE_PATH . '/includes/auth.php')) {
        require_once BASE_PATH . '/includes/auth.php';
    }
    if (file_exists(BASE_PATH . '/includes/ticket-functions.php')) {
        require_once BASE_PATH . '/includes/ticket-functions.php';
    }
}

if (!function_exists('image_upload_visibility')) {
    http_response_code(403);
    exit;
}
$requested = normalize_upload_relative_path($requested);

$path = BASE_PATH . '/' . $upload_dir . '/' . $requested;
$upload_root = realpath(BASE_PATH . '/' . $upload_dir);
$real_path = realpath($path);

if ($upload_root === false || $real_path === false || !str_starts_with($real_path, rtrim($upload_root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || !is_file($real_path)) {
    http_response_code(public_file_failure_status(404));
    exit;
}

$visibility = image_upload_visibility($requested, $share_token);
if ($visibility === null) {
    http_response_code(public_file_failure_status(403));
    exit;
}

$mime = function_exists('mime_content_type') ? mime_content_type($real_path) : false;
$is_icon = $visibility === 'favicon' && in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon', 'image/ico'], true);
if (!is_string($mime) || (!attachment_mime_can_render_inline($mime) && !$is_icon)) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($real_path));
header('Cache-Control: ' . ($visibility === 'private' ? 'private, no-store' : 'public, max-age=3600'));
header('X-Content-Type-Options: nosniff');

readfile($real_path);
exit;
