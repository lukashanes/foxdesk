<?php
/**
 * Daily retention: technical records, unused editor images and, only when an
 * administrator turned it on, old closed tickets.
 */

/** Days to keep technical records. FOXDESK_LOG_RETENTION_DAYS in config.php can change it; 0 keeps them. */
function foxdesk_log_retention_days(): int
{
    $days = defined('FOXDESK_LOG_RETENTION_DAYS') ? (int) FOXDESK_LOG_RETENTION_DAYS : 90;
    return $days <= 0 ? 0 : max(30, $days);
}

/** Delete in batches so a first run on a large table does not hold long locks. */
function foxdesk_delete_older_than(string $table, string $column, string $cutoff, int $batches = 20): int
{
    validate_sql_identifier($table);
    validate_sql_identifier($column);
    if (!table_exists($table)) {
        return 0;
    }
    $deleted = 0;
    for ($i = 0; $i < $batches; $i++) {
        $count = db_query("DELETE FROM `{$table}` WHERE `{$column}` < ? LIMIT 5000", [$cutoff])->rowCount();
        $deleted += $count;
        if ($count < 5000) {
            break;
        }
    }
    return $deleted;
}

function foxdesk_cleanup_technical_records(): int
{
    $deleted = foxdesk_delete_older_than('rate_limits', 'updated_at', foxdesk_db_datetime_shift(-7, 'day'))
        + foxdesk_delete_older_than('api_idempotency_keys', 'expires_at', foxdesk_db_datetime_shift(-1, 'day'));
    $days = foxdesk_log_retention_days();
    if ($days === 0) {
        return $deleted;
    }
    $cutoff = foxdesk_db_datetime_shift(-$days, 'day');
    foreach (['page_views', 'debug_log', 'security_log', 'api_token_audit_logs'] as $table) {
        $deleted += foxdesk_delete_older_than($table, 'created_at', $cutoff);
    }
    if (table_exists('email_ingest_logs')) {
        // Mailbox and UID stay: without them an old message still lying in the
        // mailbox would be imported again. Personal details are removed.
        db_query('UPDATE email_ingest_logs SET sender_email = NULL, subject = NULL, error = NULL
                  WHERE created_at < ? AND (sender_email IS NOT NULL OR subject IS NOT NULL OR error IS NOT NULL)', [$cutoff]);
    }
    return $deleted;
}

/** Text that still shows the image keeps the file, even if its record is missing. */
function editor_image_is_used(string $filename): bool
{
    if (db_fetch_one('SELECT id FROM attachments WHERE filename = ? LIMIT 1', [$filename])) {
        return true;
    }
    $pattern = '%' . addcslashes($filename, '%_\\') . '%';
    foreach ([['tickets', 'description'], ['comments', 'content'], ['recurring_tasks', 'description']] as [$table, $column]) {
        if (table_exists($table) && db_fetch_one("SELECT id FROM `{$table}` WHERE `{$column}` LIKE ? LIMIT 1", [$pattern])) {
            return true;
        }
    }
    return false;
}

/**
 * Remove images pasted into an editor that was never saved.
 *
 * Only files with a marker written at upload are considered, so logos, avatars
 * and files from older versions are never touched.
 */
function foxdesk_cleanup_unused_editor_images(int $limit = 200): int
{
    $directory = editor_image_marker_dir();
    if (!is_dir($directory)) {
        return 0;
    }
    $deleted = 0;
    $checked = 0;
    foreach (new DirectoryIterator($directory) as $marker) {
        // Drafts can be saved for 24 hours; the extra hour covers a save in progress.
        if (!$marker->isFile() || $marker->getMTime() > time() - 90000) {
            continue;
        }
        if (++$checked > $limit) {
            break;
        }
        $filename = $marker->getFilename();
        if (!preg_match('/^[a-f0-9]{32}_[0-9]+\.[a-z0-9]+$/', $filename)) {
            continue;
        }
        if (!editor_image_is_used($filename)) {
            $path = upload_absolute_path($filename);
            if ($path && is_file($path) && !@unlink($path)) {
                continue;
            }
            $deleted++;
        }
        @unlink($marker->getPathname());
    }
    return $deleted;
}

/** Off by default. Deletes tickets closed and unchanged for three years, with their files. */
function foxdesk_cleanup_old_tickets(int $limit = 20): int
{
    if (get_setting('delete_old_tickets', '0') !== '1') {
        return 0;
    }
    $sql = "SELECT * FROM users WHERE role = 'admin' AND is_active = 1";
    if (column_exists('users', 'deleted_at')) {
        $sql .= ' AND deleted_at IS NULL';
    }
    $admin = db_fetch_one($sql . ' ORDER BY id LIMIT 1');
    if (!$admin) {
        return 0;
    }
    $cutoff = foxdesk_db_datetime_shift(-36, 'month');
    $cursor = (int) get_setting('delete_old_tickets_cursor', '0');
    $recent_time = table_exists('ticket_time_entries')
        ? 'AND NOT EXISTS (SELECT 1 FROM ticket_time_entries e WHERE e.ticket_id = t.id AND (e.created_at >= ? OR e.started_at >= ? OR (e.ended_at IS NULL AND e.started_at IS NOT NULL)))'
        : '';
    $params = array_merge([$cursor, $cutoff, $cutoff], $recent_time !== '' ? [$cutoff, $cutoff] : []);
    $tickets = db_fetch_all("SELECT t.id FROM tickets t JOIN statuses s ON s.id = t.status_id
        WHERE t.id > ? AND s.is_closed = 1 AND t.updated_at < ?
          AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.ticket_id = t.id AND c.created_at >= ?)
          {$recent_time}
        ORDER BY t.id LIMIT " . max(1, $limit), $params);
    $deleted = 0;
    foreach ($tickets as $ticket) {
        $id = (int) $ticket['id'];
        try {
            ticket_permanent_delete($id, ticket_permanent_delete_ticket_code($id), $admin);
            $deleted++;
        } catch (Throwable $e) {
            // The cursor moves on, so one bad record cannot block the others.
            error_log('Ticket retention could not delete one ticket.');
        }
        $cursor = $id;
    }
    save_setting('delete_old_tickets_cursor', (string) (count($tickets) < $limit ? 0 : $cursor));
    return $deleted;
}

/** Runs at most once a day, whichever scheduler calls it. */
function foxdesk_run_daily_cleanup(bool $force = false): array
{
    if (!$force && time() - (int) get_setting('daily_cleanup_last_run', '0') < 82800) {
        return ['skipped' => true];
    }
    save_setting('daily_cleanup_last_run', (string) time());
    $result = ['errors' => []];
    foreach ([
        'notifications' => static fn() => cleanup_old_notifications(90),
        'records' => 'foxdesk_cleanup_technical_records',
        'editor_images' => 'foxdesk_cleanup_unused_editor_images',
        'tickets' => 'foxdesk_cleanup_old_tickets',
    ] as $name => $job) {
        try {
            $result[$name] = $job();
        } catch (Throwable $e) {
            $result['errors'][] = $name . '_cleanup: ' . $e->getMessage();
        }
    }
    return $result;
}
