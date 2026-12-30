<?php
/**
 * File Upload Functions
 *
 * Functions for handling file uploads and attachments.
 */

/**
 * Get ticket attachments
 */
function attachment_mime_can_render_inline(string $mime): bool
{
    return in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
}

function get_ticket_attachments($ticket_id) {
    static $has_ticket_message_attachments = null;
    if ($has_ticket_message_attachments === null) {
        try {
            $has_ticket_message_attachments = (bool) db_fetch_one("SHOW TABLES LIKE 'ticket_message_attachments'");
        } catch (Throwable $e) {
            $has_ticket_message_attachments = false;
        }
    }

    $storage_select = "NULL AS storage_path";
    $storage_join = "";

    if ($has_ticket_message_attachments) {
        $storage_select = "tma.storage_path";
        $storage_join = "LEFT JOIN (
                             SELECT attachment_id, MAX(storage_path) AS storage_path
                             FROM ticket_message_attachments
                             WHERE attachment_id IS NOT NULL
                             GROUP BY attachment_id
                         ) tma ON tma.attachment_id = a.id";
    }

    return db_fetch_all("SELECT a.*, u.first_name, u.last_name, {$storage_select}
                         FROM attachments a
                         LEFT JOIN users u ON a.uploaded_by = u.id
                         {$storage_join}
                         WHERE a.ticket_id = ?
                         ORDER BY a.created_at ASC", [$ticket_id]);
}

/**
 * Get max upload size from settings (in bytes)
 */
function get_max_upload_size() {
    // Get from setting, default to 10MB
    $size_mb = (int)get_setting('max_upload_size', '10');
    // Ensure reasonable limits (1MB - 100MB)
    $size_mb = max(1, min(100, $size_mb));
    $app_limit = $size_mb * 1024 * 1024;

    $limits = [$app_limit];
    $php_upload_limit = get_php_upload_max_size();
    $php_post_limit = get_php_post_max_size();

    if ($php_upload_limit > 0) {
        $limits[] = $php_upload_limit;
    }
    if ($php_post_limit > 0) {
        $limits[] = $php_post_limit;
    }

    return min($limits);
}

/**
 * Get max upload size in MB for display
 */
function get_max_upload_size_mb() {
    return max(1, (int) ceil(get_max_upload_size() / 1048576));
}

/**
 * Get PHP upload_max_filesize limit in bytes.
 */
function get_php_upload_max_size(): int
{
    return function_exists('foxdesk_parse_ini_size')
        ? foxdesk_parse_ini_size(ini_get('upload_max_filesize'))
        : 0;
}

/**
 * Get PHP post_max_size limit in bytes.
 */
function get_php_post_max_size(): int
{
    return function_exists('foxdesk_parse_ini_size')
        ? foxdesk_parse_ini_size(ini_get('post_max_size'))
        : 0;
}

/**
 * Get total request upload limit in bytes.
 */
function get_request_upload_limit(): int
{
    return get_php_post_max_size();
}

/**
 * Translate PHP upload error codes into user-facing messages.
 */
function get_upload_error_message(int $error_code, ?int $fallback_limit = null): string
{
    switch ($error_code) {
        case UPLOAD_ERR_INI_SIZE:
            $limit = get_php_upload_max_size();
            if ($limit <= 0 && $fallback_limit) {
                $limit = $fallback_limit;
            }
            $label = ($limit > 0 && function_exists('format_file_size')) ? format_file_size($limit) : '';
            return $label !== ''
                ? t('File exceeds the server upload limit of {size}.', ['size' => $label])
                : t('File upload failed.');

        case UPLOAD_ERR_FORM_SIZE:
            $limit = $fallback_limit ?: get_max_upload_size();
            return t('File is too large. Maximum size is {size}.', [
                'size' => function_exists('format_file_size') ? format_file_size($limit) : ((string) $limit . ' B')
            ]);

        case UPLOAD_ERR_PARTIAL:
            return t('File was only partially uploaded.');

        case UPLOAD_ERR_NO_FILE:
            return t('No file was uploaded.');

        case UPLOAD_ERR_NO_TMP_DIR:
            return t('Server is missing a temporary upload folder.');

        case UPLOAD_ERR_CANT_WRITE:
            return t('Server could not write the uploaded file to disk.');

        case UPLOAD_ERR_EXTENSION:
            return t('A PHP extension blocked the file upload.');

        default:
            return t('File upload failed.');
    }
}

function upload_base_dir(): string
{
    return rtrim((defined('UPLOAD_DIR') ? UPLOAD_DIR : 'uploads/'), '/\\') . '/';
}

function normalize_upload_relative_path(string $path): string
{
    $path = trim(str_replace('\\', '/', explode('?', $path)[0]));
    $path = ltrim($path, '/');
    $upload_dir = trim(upload_base_dir(), '/');

    if ($upload_dir !== '' && str_starts_with($path, $upload_dir . '/')) {
        $path = substr($path, strlen($upload_dir) + 1);
    }

    $parts = [];
    foreach (explode('/', $path) as $part) {
        if ($part === '' || $part === '.') {
            continue;
        }
        if ($part === '..') {
            return '';
        }
        $parts[] = $part;
    }

    return implode('/', $parts);
}

function upload_absolute_path(string $path): ?string
{
    $relative = normalize_upload_relative_path($path);
    if ($relative === '' || !preg_match('/^[A-Za-z0-9._\/-]+$/', $relative)) {
        return null;
    }

    return BASE_PATH . '/' . upload_base_dir() . $relative;
}

/**
 * File name as the person who downloads it will get it. Windows drops trailing
 * dots and spaces when it saves a file, so "x.js." would arrive as "x.js".
 */
function upload_clean_original_name(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = foxdesk_strip_bidi_controls(foxdesk_normalize_unicode($name));
    $name = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $name);
    $name = rtrim(mb_substr(trim($name), 0, 255), ' .');

    return $name !== '' ? $name : 'attachment';
}

/**
 * The extension must belong to the detected content. Windows opens a file by
 * its extension, so plain text named .js or .hta would run on the computer of
 * whoever downloads it. A file without an extension does not run anywhere.
 */
function upload_extension_matches_type(string $extension, string $mime_type): bool
{
    $extension = strtolower($extension);
    if ($extension === '') {
        return true;
    }

    // Phones and browsers often save one raster format under another's name.
    $raster = ['jpg', 'jpeg', 'jpe', 'jfif', 'png', 'gif', 'webp', 'ico'];
    $allowed = [
        'image/jpeg' => $raster,
        'image/png' => $raster,
        'image/gif' => $raster,
        'image/webp' => $raster,
        'image/x-icon' => ['ico'],
        'image/vnd.microsoft.icon' => ['ico'],
        'image/ico' => ['ico'],
        'image/svg+xml' => ['svg'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc', 'xls'],
        'application/vnd.ms-excel' => ['xls', 'doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        // Some Office files are detected only as the ZIP container they use.
        'application/zip' => ['zip', 'docx', 'xlsx'],
        'application/x-rar-compressed' => ['rar'],
        'text/plain' => ['txt', 'log', 'md', 'csv'],
    ];

    return in_array($extension, $allowed[strtolower($mime_type)] ?? [], true);
}

/**
 * Handle file upload
 */
function upload_file($file, $allowed_types = null, $max_size = null, string $visibility = 'private') {
    if ($allowed_types === null) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp',
                          'application/pdf', 'application/msword',
                          'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                          'application/vnd.ms-excel',
                          'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                          'text/plain', 'application/zip', 'application/x-rar-compressed'];
    }

    if ($max_size === null) {
        $max_size = get_max_upload_size();
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception(get_upload_error_message((int) $file['error'], $max_size));
    }

    if ($file['size'] > $max_size) {
        throw new Exception(t('File is too large. Maximum size is {size}.', [
            'size' => format_file_size($max_size)
        ]));
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime_type, $allowed_types)) {
        throw new Exception(t('This file type is not allowed.'));
    }

    $original_name = upload_clean_original_name((string) ($file['name'] ?? ''));
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!upload_extension_matches_type($ext, (string) $mime_type)) {
        throw new Exception(t('This file type is not allowed.'));
    }

    $upload_dir = upload_base_dir();
    $subdir = $visibility === 'public' ? 'public/' : '';
    $upload_path = BASE_PATH . '/' . $upload_dir . $subdir;

    if (!is_dir($upload_path)) {
        mkdir($upload_path, 0755, true);
    }

    $random = bin2hex(random_bytes(16));
    $filename = $random . '_' . time() . '.' . $ext;
    $relative_filename = $subdir . $filename;
    $filepath = $upload_path . $filename;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        throw new Exception(t('Failed to save the file.'));
    }

    return [
        'filename' => $relative_filename,
        'original_name' => $original_name,
        'mime_type' => $mime_type,
        'file_size' => $file['size']
    ];
}

/**
 * Delete an attachment file
 */
function delete_attachment_file($filename) {
    $filepath = upload_absolute_path((string) $filename);

    if ($filepath && file_exists($filepath)) {
        return unlink($filepath);
    }
    return false;
}

/** Draft images are previewable only in the uploading browser session. */
function editor_image_stage(array $upload, int $user_id, int $ticket_id): void
{
    $_SESSION['editor_images'][$upload['filename']] = [
        'file' => $upload,
        'user_id' => $user_id,
        'ticket_id' => $ticket_id,
        'expires_at' => time() + 86400,
    ];
    // The marker lets maintenance remove the file when it is never saved.
    $directory = editor_image_marker_dir();
    if ((!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))
        || !@touch($directory . '/' . basename((string) $upload['filename']))) {
        error_log('FoxDesk could not mark an unsaved editor image.');
    }
}

function editor_image_marker_dir(): string
{
    return BASE_PATH . '/' . upload_base_dir() . '.pending';
}

function editor_image_pending(string $filename, int $user_id): ?array
{
    $draft = $_SESSION['editor_images'][$filename] ?? null;
    if (!$draft || $draft['user_id'] !== $user_id) {
        return null;
    }
    if ($draft['expires_at'] <= time()) {
        unset($_SESSION['editor_images'][$filename]);
        return null;
    }
    return $draft;
}

/**
 * Persist the content and its attachment metadata together. Existing callers
 * without editor images keep their normal transaction and return value.
 * A zero comment ID means the save callback returns the new comment ID.
 */
function save_with_editor_images(string $html, int $draft_ticket_id, callable $save, ?int $comment_id = null, bool $is_internal = false)
{
    if (empty($_SESSION['editor_images']) || !str_contains($html, 'image.php?f=')) {
        return $save();
    }

    $user = current_user();
    $user_id = (int) ($user['id'] ?? 0);
    if (!$user_id) {
        return $save();
    }

    $drafts = [];
    preg_match_all('~<img\b[^>]*\s+src=["\']image\.php\?f=([a-z0-9._%-]+)["\']~i', $html, $matches);
    foreach (array_unique($matches[1]) as $encoded) {
        $filename = rawurldecode($encoded);
        $draft = editor_image_pending($filename, $user_id);
        if ($draft && $draft['ticket_id'] === $draft_ticket_id) {
            $drafts[$filename] = $draft['file'];
        }
    }
    if (!$drafts) {
        return $save();
    }

    $db = get_db();
    $owns_transaction = db_begin_owned($db);
    try {
        $result = $save();
        if ($result !== false) {
            $ticket_id = $draft_ticket_id ?: (int) $result;
            $attachment_comment_id = $comment_id === 0 ? (int) $result : $comment_id;
            foreach ($drafts as $filename => $file) {
                if (find_attachment_by_relative_path(upload_base_dir() . $filename)) {
                    continue;
                }
                db_insert('attachments', [
                    'ticket_id' => $ticket_id,
                    'comment_id' => $attachment_comment_id,
                    'is_comment_attachment' => (int) ($attachment_comment_id !== null),
                    'is_internal' => (int) $is_internal,
                    'filename' => $filename,
                    'original_name' => $file['original_name'],
                    'mime_type' => $file['mime_type'],
                    'file_size' => $file['file_size'],
                    'uploaded_by' => $user_id,
                    'created_at' => foxdesk_db_datetime(),
                ]);
            }
        }
        db_commit_owned($owns_transaction, $db);
        if ($result !== false && $owns_transaction) {
            foreach ($drafts as $filename => $file) {
                unset($_SESSION['editor_images'][$filename]);
                $marker = editor_image_marker_dir() . '/' . basename((string) $filename);
                if (is_file($marker)) {
                    @unlink($marker);
                }
            }
        }
        return $result;
    } catch (Throwable $e) {
        db_rollback_owned($owns_transaction, $db);
        throw $e;
    }
}

/**
 * Get attachment by ID
 */
function get_attachment($id) {
    return db_fetch_one("SELECT * FROM attachments WHERE id = ?", [$id]);
}

/**
 * Resolve an attachment row from its relative storage path.
 */
function find_attachment_by_relative_path($relative_path)
{
    static $has_ticket_message_attachments = null;

    $relative_path = ltrim(str_replace('\\', '/', trim((string) $relative_path)), '/');
    if ($relative_path === '') {
        return null;
    }

    if ($has_ticket_message_attachments === null) {
        $has_ticket_message_attachments = (bool) db_fetch_one("SHOW TABLES LIKE 'ticket_message_attachments'");
    }

    $upload_dir = trim((defined('UPLOAD_DIR') ? UPLOAD_DIR : 'uploads/'), '/\\');
    if (
        $upload_dir !== ''
        && str_starts_with($relative_path, $upload_dir . '/')
    ) {
        $filename = substr($relative_path, strlen($upload_dir) + 1);
        $attachment = db_fetch_one(
            "SELECT a.*, c.is_internal AS comment_is_internal
             FROM attachments a
             LEFT JOIN comments c ON c.id = a.comment_id
             WHERE a.filename = ?
             LIMIT 1",
            [$filename]
        );
        if ($attachment) {
            return $attachment;
        }
    }

    if (!$has_ticket_message_attachments) {
        return null;
    }

    return db_fetch_one(
        "SELECT a.*, c.is_internal AS comment_is_internal, tma.storage_path
         FROM ticket_message_attachments tma
         LEFT JOIN attachments a ON a.id = tma.attachment_id
         LEFT JOIN comments c ON c.id = a.comment_id
         WHERE tma.storage_path = ?
         ORDER BY tma.id DESC
         LIMIT 1",
        [$relative_path]
    );
}

/**
 * Whether a file was attached to a comment that no longer exists.
 *
 * Deleting a comment clears the link from its files, so such a file can no
 * longer be matched to a comment the reader may see. It stays with the team.
 */
function attachment_lost_its_comment(array $attachment): bool
{
    return empty($attachment['comment_id']) && !empty($attachment['is_comment_attachment']);
}

/**
 * Check whether the current logged-in user can access an attachment.
 */
function attachment_user_can_access($attachment, $user = null)
{
    if (empty($attachment['ticket_id'])) {
        return false;
    }

    if ($user === null) {
        $user = current_user();
    }

    if (!$user || auth_requires_2fa_setup()) {
        return false;
    }

    $ticket = get_ticket((int) $attachment['ticket_id']);
    if (!$ticket || !can_see_ticket($ticket, $user)) {
        return false;
    }

    if ((!empty($attachment['is_internal']) || !empty($attachment['comment_is_internal'])
            || attachment_lost_its_comment((array) $attachment))
        && !in_array($user['role'] ?? '', ['admin', 'agent'], true)) {
        return false;
    }

    return true;
}

/**
 * Resolve browser identity for file requests, including remember-me login.
 */
function attachment_request_user(): ?array
{
    $user = current_user();
    if (!$user && !empty($_COOKIE['foxdesk_remember']) && validate_remember_token()) {
        $user = current_user();
    }
    return $user ?: null;
}

/** Check public attachment visibility independently of the visitor's session. */
function attachment_is_public_for_ticket(array $attachment, int $ticket_id): bool
{
    if ($ticket_id <= 0 || (int) ($attachment['ticket_id'] ?? 0) !== $ticket_id
        || !array_key_exists('is_comment_attachment', $attachment)
        || !empty($attachment['is_internal']) || !empty($attachment['comment_is_internal'])) {
        return false;
    }

    if (empty($attachment['comment_id'])) {
        // The foreign key becomes NULL when a comment is deleted.
        return empty($attachment['is_comment_attachment']);
    }

    return (bool) db_fetch_one(
        'SELECT id FROM comments WHERE id = ? AND ticket_id = ? AND COALESCE(is_internal, 0) = 0',
        [(int) $attachment['comment_id'], $ticket_id]
    );
}

function attachment_share_token_can_access($attachment, $share_token): bool
{
    $share_token = trim((string) $share_token);
    if (empty($attachment['ticket_id']) || $share_token === '') {
        return false;
    }

    $share = get_ticket_share_by_token($share_token);
    return is_ticket_share_active($share) && attachment_is_public_for_ticket($attachment, (int) $share['ticket_id']);
}

/** Resolve only image or attachment proxy URLs belonging to this installation. */
function attachment_editor_url_reference(string $source): ?array
{
    $url = parse_url(html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $base = parse_url(get_base_url());
    if (!is_array($url) || isset($url['user']) || isset($url['pass'])) {
        return null;
    }
    if (isset($url['host']) || isset($url['scheme'])) {
        if (empty($base['host']) || strcasecmp($url['host'] ?? '', $base['host']) !== 0
            || strcasecmp($url['scheme'] ?? '', $base['scheme'] ?? '') !== 0
            || ($url['port'] ?? null) !== ($base['port'] ?? null)) {
            return null;
        }
    }

    $path = $url['path'] ?? '';
    $endpoint = basename($path);
    $base_path = rtrim($base['path'] ?? '', '/');
    if (!in_array($endpoint, ['image.php', 'attachment.php'], true)
        || ($path !== $base_path . '/' . $endpoint && ($path !== $endpoint || isset($url['host'])))) {
        return null;
    }

    parse_str($url['query'] ?? '', $query);
    $file = $query['f'] ?? null;
    return is_string($file) && $file !== '' ? ['endpoint' => $endpoint, 'file' => $file] : null;
}

/** Add the token only to local proxy URLs in already-sanitized content. */
function render_ticket_share_content(string $content, string $token): string
{
    return preg_replace_callback('~(<img\s+src=")([^"]+)(")~i', static function ($match) use ($token) {
        $reference = attachment_editor_url_reference($match[2]);
        if (!$reference) {
            return $match[0];
        }

        $url = $reference['endpoint'] . '?f=' . rawurlencode($reference['file']) . '&share_token=' . rawurlencode($token);
        return $match[1] . e($url) . $match[3];
    }, render_content($content));
}

/** Existing editor files inherit the most restrictive ACL of their references. */
function legacy_editor_image_can_access(string $filename, ?array $user, int $shared_ticket_id): bool
{
    $name = '%' . strtr(basename($filename), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $references = db_fetch_all(
        "SELECT id AS ticket_id, description AS content, 0 AS is_internal FROM tickets WHERE description LIKE ? ESCAPE '!'
         UNION ALL SELECT ticket_id, content, is_internal FROM comments WHERE content LIKE ? ESCAPE '!'",
        [$name, $name]
    );
    $authorized = false;
    $team_member = in_array($user['role'] ?? '', ['admin', 'agent'], true);
    foreach ($references as $reference) {
        $html = safe_html($reference['content']);
        preg_match_all('~<img\s+src="([^"]+)"~i', $html, $matches);
        foreach ($matches[1] as $source) {
            $image = attachment_editor_url_reference($source);
            if (($image['endpoint'] ?? null) !== 'image.php' || normalize_upload_relative_path($image['file']) !== $filename) {
                continue;
            }

            $ticket_id = (int) $reference['ticket_id'];
            if ($shared_ticket_id > 0) {
                if ($ticket_id !== $shared_ticket_id || !empty($reference['is_internal'])) {
                    return false;
                }
            } else {
                $ticket = get_ticket($ticket_id);
                if (!$ticket || !can_see_ticket($ticket, $user) || (!empty($reference['is_internal']) && !$team_member)) {
                    return false;
                }
            }
            $authorized = true;
            break;
        }
    }

    return $authorized;
}

function image_upload_visibility(string $filename, string $share_token = ''): ?string
{
    $stored_path = upload_base_dir() . $filename;
    try {
        $attachment = find_attachment_by_relative_path($stored_path);
        if ($attachment) {
            if ($share_token !== '' && attachment_share_token_can_access($attachment, $share_token)) {
                return 'private';
            }
            $user = attachment_request_user();
            return $user && attachment_user_can_access($attachment, $user) ? 'private' : null;
        }

        $paths = [$stored_path, '/' . $stored_path, $filename, '/' . $filename];
        $branding = db_fetch_one(
            "SELECT setting_key FROM settings WHERE setting_key IN ('app_logo', 'favicon', 'report_company_logo')
             AND BINARY SUBSTRING_INDEX(setting_value, '?', 1) IN (?, ?, ?, ?)
             ORDER BY setting_key = 'favicon' DESC LIMIT 1",
            $paths
        );
        if ($branding) {
            return $branding['setting_key'] === 'favicon' ? 'favicon' : 'public';
        }
        if (db_fetch_one("SELECT id FROM organizations WHERE BINARY SUBSTRING_INDEX(logo, '?', 1) IN (?, ?, ?, ?) LIMIT 1", $paths)) {
            return 'public';
        }

        // Public comment authors' avatars are available while their ticket is shared.
        if (db_fetch_one(
            "SELECT u.id FROM users u JOIN comments c ON c.user_id = u.id JOIN ticket_shares s ON s.ticket_id = c.ticket_id
             WHERE BINARY SUBSTRING_INDEX(u.avatar, '?', 1) IN (?, ?, ?, ?) AND COALESCE(c.is_internal, 0) = 0
               AND COALESCE(s.is_revoked, 0) = 0 AND (s.expires_at IS NULL OR s.expires_at > ?) LIMIT 1",
            [...$paths, date('Y-m-d H:i:s')]
        )) {
            return 'private';
        }

        if ($share_token !== '') {
            $share = get_ticket_share_by_token($share_token);
            if (is_ticket_share_active($share) && legacy_editor_image_can_access($filename, null, (int) $share['ticket_id'])) {
                return 'private';
            }
        }

        $user = attachment_request_user();
        if (!$user || auth_requires_2fa_setup()) {
            return null;
        }
        $draft = editor_image_pending($filename, (int) $user['id']);
        if ($draft) {
            $ticket = $draft['ticket_id'] ? get_ticket($draft['ticket_id']) : null;
            return !$draft['ticket_id'] || ($ticket && can_see_ticket($ticket, $user)) ? 'private' : null;
        }

        if (db_fetch_one("SELECT id FROM users WHERE BINARY SUBSTRING_INDEX(avatar, '?', 1) IN (?, ?, ?, ?) LIMIT 1", $paths)
            || legacy_editor_image_can_access($filename, $user, 0)) {
            return 'private';
        }
    } catch (Throwable $e) {
        // Missing metadata must not grant access.
    }
    return null;
}

/**
 * Resolve attachment storage path relative to BASE_PATH.
 */
function attachment_storage_relative_path($attachment) {
    $storage_path = trim((string)($attachment['storage_path'] ?? ''));
    if ($storage_path !== '') {
        return ltrim(str_replace('\\', '/', $storage_path), '/');
    }

    $filename = normalize_upload_relative_path((string) ($attachment['filename'] ?? ''));
    if ($filename === '') {
        return '';
    }

    $upload_dir = trim((defined('UPLOAD_DIR') ? UPLOAD_DIR : 'uploads/'), '/\\');
    return $upload_dir . '/' . $filename;
}

/**
 * Resolve absolute attachment file path on disk.
 */
function attachment_absolute_path($attachment) {
    $relative_path = attachment_storage_relative_path($attachment);
    if ($relative_path === '') {
        return '';
    }

    return BASE_PATH . '/' . $relative_path;
}

/**
 * Generate URL for serving an attachment file.
 */
function attachment_download_url($attachment, $share_token = null) {
    $relative_path = attachment_storage_relative_path($attachment);
    if ($relative_path === '') {
        return '';
    }

    $url = 'attachment.php?f=' . rawurlencode($relative_path);
    return $share_token ? $url . '&share_token=' . rawurlencode((string) $share_token) : $url;
}

/** Check whether the current user may delete an attachment they can access. */
function attachment_user_can_delete($attachment, $user = null): bool
{
    if (!attachment_user_can_access($attachment, $user)) {
        return false;
    }
    if ($user === null) {
        $user = current_user();
    }
    if (!$user) {
        return false;
    }
    if (in_array((string) ($user['role'] ?? ''), ['admin', 'agent'], true)) {
        return true;
    }
    return !empty($attachment['uploaded_by'])
        && (int) $attachment['uploaded_by'] === (int) ($user['id'] ?? 0);
}

/** Permanently remove the file after the undo window expires. */
function delete_attachment_storage(array $attachment): bool
{
    $filename = (string) ($attachment['filename'] ?? '');
    return $filename !== '' && delete_attachment_file($filename);
}
