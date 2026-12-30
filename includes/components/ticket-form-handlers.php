<?php
/**
 * Ticket Detail — POST Form Handlers
 *
 * Handles all form submissions on the ticket detail page:
 * - Share links, ticket edit
 * - Timer start/stop, comment submission
 * - Status change, assignment, due date, company
 * - Archive/restore, time entry CRUD
 *
 * Required variables (set by ticket-detail.php before include):
 *   $ticket, $ticket_id, $user,
 *   $organizations, $org_billable_rate, $ticket_effective_billable_rate, $user_cost_rate
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    // Create share link (offered to the team only)
    if (isset($_POST['create_share_link']) && is_agent()) {
        $expires_input = trim($_POST['share_expires_at'] ?? '');
        $expires_at = null;

        if ($expires_input !== '') {
            $timestamp = strtotime($expires_input);
            if ($timestamp === false) {
                flash(t('Invalid expiration date.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }
            if ($timestamp <= time()) {
                flash(t('Expiration must be in the future.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }
            $expires_at = date('Y-m-d H:i:s', $timestamp);
        }

        try {
            $share = create_ticket_share($ticket_id, $user['id'], $expires_at);
            $_SESSION['share_token'] = $share['token'];
            $_SESSION['share_token_ticket_id'] = $ticket_id;
            log_activity($ticket_id, $user['id'], 'share_created', 'Public share link created');
            flash(t('Share link created.'), 'success');
        } catch (Exception $e) {
            flash(t('Failed to create share link.'), 'error');
        }

        redirect('ticket', ['id' => $ticket_id]);
    }

    // Revoke share link
    if (isset($_POST['revoke_share_link']) && is_agent()) {
        $revoked = revoke_ticket_shares($ticket_id);
        if ($revoked > 0) {
            log_activity($ticket_id, $user['id'], 'share_revoked', 'Public share link revoked');
            flash(t('Share link revoked.'), 'success');
        } else {
            flash(t('No active share link to revoke.'), 'error');
        }
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Add shared access user
    if (isset($_POST['add_shared_user']) && is_agent()) {
        $shared_user_id = (int) ($_POST['shared_user_id'] ?? 0);
        if ($shared_user_id > 0) {
            $added = add_ticket_access($ticket_id, $shared_user_id, $user['id']);
            if ($added) {
                $shared_user = get_user($shared_user_id);
                $label = $shared_user ? ($shared_user['first_name'] . ' ' . $shared_user['last_name']) : ('User ID ' . $shared_user_id);
                log_activity($ticket_id, $user['id'], 'access_granted', "Access granted to {$label}");
                flash(t('User access added.'), 'success');
            } else {
                flash(t('User already has access or could not be added.'), 'error');
            }
        } else {
            flash(t('Select a user to add.'), 'error');
        }
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Remove shared access user
    if (isset($_POST['remove_shared_user']) && is_agent()) {
        $shared_user_id = (int) ($_POST['shared_user_id'] ?? 0);
        if ($shared_user_id > 0) {
            $removed = remove_ticket_access($ticket_id, $shared_user_id);
            if ($removed) {
                $shared_user = get_user($shared_user_id);
                $label = $shared_user ? ($shared_user['first_name'] . ' ' . $shared_user['last_name']) : ('User ID ' . $shared_user_id);
                log_activity($ticket_id, $user['id'], 'access_revoked', "Access revoked for {$label}");
                flash(t('User access removed.'), 'success');
            } else {
                flash(t('User access could not be removed.'), 'error');
            }
        }
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Update ticket (edit)
    if (isset($_POST['update_ticket'])) {
        if (!can_edit_ticket($ticket, $user)) {
            flash(t('You do not have permission to edit this ticket.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $new_title = trim($_POST['edit_title'] ?? '');
        $new_description = trim($_POST['edit_description'] ?? '');
        $new_tags = trim($_POST['edit_tags'] ?? '');

        if (empty($new_title)) {
            flash(t('Subject is required.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        if (mb_strlen($new_title) > 255) {
            flash($error instanceof DomainException ? $error->getMessage() : t('Failed to update ticket.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $update_data = [
            'title' => $new_title,
            'description' => $new_description
        ];
        if (function_exists('ticket_tags_column_exists') && ticket_tags_column_exists()) {
            $normalized_tags = normalize_ticket_tags($new_tags);
            $update_data['tags'] = $normalized_tags !== '' ? $normalized_tags : null;
        }

        $requested_status = null;
        $assigned_user = null;
        $old_assignee_id = isset($ticket['assignee_id']) ? (int) $ticket['assignee_id'] : null;

        if (is_agent()) {
            if (array_key_exists('edit_status_id', $_POST)) {
                $new_status_id = (int) ($_POST['edit_status_id'] ?? 0);
                $new_status = $new_status_id > 0 ? get_status($new_status_id) : null;
                if (!$new_status) {
                    flash(t('Failed to update ticket.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }
                if ($new_status_id !== (int) ($ticket['status_id'] ?? 0)) {
                    $requested_status = [
                        'old' => get_status((int) ($ticket['status_id'] ?? 0)) ?: [],
                        'new' => $new_status,
                    ];
                }
            }

            if (array_key_exists('edit_priority_id', $_POST)) {
                $priority_input = trim((string) ($_POST['edit_priority_id'] ?? ''));
                $new_priority_id = $priority_input === '' ? null : (int) $priority_input;
                if ($new_priority_id !== null && !get_priority($new_priority_id)) {
                    flash(t('Failed to update ticket.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }
                $update_data['priority_id'] = $new_priority_id;
            }

            if (array_key_exists('edit_assignee_id', $_POST)) {
                $assignee_input = trim((string) ($_POST['edit_assignee_id'] ?? ''));
                $new_assignee_id = $assignee_input === '' ? null : (int) $assignee_input;
                $assigned_user = $new_assignee_id ? get_user($new_assignee_id) : null;
                if ($new_assignee_id && (!$assigned_user || !can_user_assign_to_staff($assigned_user, $user))) {
                    flash(t('User not found.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }
                $update_data['assignee_id'] = $new_assignee_id;
            }

            if (array_key_exists('edit_organization_id', $_POST)) {
                $new_org_id = null;
                $org_input = trim((string) ($_POST['edit_organization_id'] ?? ''));
                if ($org_input !== '') {
                    $candidate_org_id = (int) $org_input;
                    $org_allowed = false;
                    foreach ($organizations as $org) {
                        if ((int) ($org['id'] ?? 0) === $candidate_org_id) {
                            $org_allowed = true;
                            break;
                        }
                    }
                    if (!$org_allowed) {
                        flash(t('Selected organization is not available.'), 'error');
                        redirect('ticket', ['id' => $ticket_id]);
                    }
                    $new_org_id = $candidate_org_id;
                }
                $update_data['organization_id'] = $new_org_id;
            }

            if (array_key_exists('edit_due_date', $_POST)) {
                $due_date_input = trim((string) ($_POST['edit_due_date'] ?? ''));
                $due_date = normalize_due_date_input($due_date_input);
                if ($due_date_input !== '' && $due_date === false) {
                    flash(t('Invalid due date.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }
                $update_data['due_date'] = $due_date;
            }
        }

        if (
            is_admin()
            && function_exists('ensure_ticket_custom_billable_rate_column')
            && ensure_ticket_custom_billable_rate_column()
            && array_key_exists('edit_custom_billable_rate', $_POST)
        ) {
            $update_data['custom_billable_rate'] = function_exists('parse_optional_rate_value')
                ? parse_optional_rate_value($_POST['edit_custom_billable_rate'])
                : null;
        }

        $id_fields = ['priority_id', 'assignee_id', 'organization_id'];
        $changed_data = [];
        foreach ($update_data as $field => $value) {
            $old_value = $ticket[$field] ?? null;
            if (in_array($field, $id_fields, true)) {
                $old_value = $old_value === null || $old_value === '' ? null : (int) $old_value;
                $value = $value === null || $value === '' ? null : (int) $value;
            } elseif ($field === 'custom_billable_rate') {
                $old_value = $old_value === null || $old_value === '' ? null : (float) $old_value;
                $value = $value === null || $value === '' ? null : (float) $value;
            } else {
                $old_value = $old_value === null ? null : (string) $old_value;
                $value = $value === null ? null : (string) $value;
            }
            if ($old_value !== $value) {
                $changed_data[$field] = $value;
            }
        }

        if ($changed_data === [] && $requested_status === null) {
            flash(t('No changes to save.'), 'success');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $db = get_db();
        $status_transition = null;
        try {
            $db->beginTransaction();
            $ticket = ticket_workflow_lock($ticket, $user, (string) ($_POST['expected_revision'] ?? ''));
            if ($changed_data !== [] && !update_ticket_with_history($ticket_id, $changed_data, $user['id'])) {
                throw new RuntimeException('Ticket fields could not be updated.');
            }
            if ($requested_status !== null) {
                $status_transition = ticket_transition_status(
                    $ticket,
                    $requested_status['old'],
                    $requested_status['new'],
                    (int) $user['id']
                );
                if (!empty($status_transition['status_changed']) && function_exists('log_ticket_history')) {
                    log_ticket_history(
                        $ticket_id,
                        (int) $user['id'],
                        'status_id',
                        (int) ($ticket['status_id'] ?? 0),
                        (int) ($requested_status['new']['id'] ?? 0)
                    );
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            flash(t('Failed to update ticket.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $updated_ticket = get_ticket($ticket_id) ?: $ticket;

        if ($changed_data !== []) {
            if (
                function_exists('sync_ticket_time_entry_billable_rates')
                && (array_key_exists('organization_id', $changed_data) || array_key_exists('custom_billable_rate', $changed_data))
            ) {
                sync_ticket_time_entry_billable_rates($ticket_id);
            }
            log_activity($ticket_id, $user['id'], 'ticket_edited', 'Ticket details updated');
        }

        if (array_key_exists('assignee_id', $changed_data)) {
            $new_assignee_id = $changed_data['assignee_id'];
            if ($new_assignee_id && $assigned_user) {
                require_once BASE_PATH . '/includes/mailer.php';
                send_ticket_assignment_notification($updated_ticket, $assigned_user, $user);
                if (function_exists('ticket_event_dispatch_in_app')) {
                    ticket_event_dispatch_in_app('ticket.assigned', $ticket_id, $user['id'], [
                        'assignee_id' => (int) $new_assignee_id,
                    ]);
                }
            }
            if ($old_assignee_id && function_exists('resolve_action_notifications')) {
                resolve_action_notifications($ticket_id, $old_assignee_id);
            }
        }

        if ($requested_status !== null && !empty($status_transition['status_changed'])) {
            require_once BASE_PATH . '/includes/mailer.php';
            send_status_change_notification($updated_ticket, $requested_status['old'], $requested_status['new'], '', 0);
            if (function_exists('ticket_event_dispatch_in_app')) {
                ticket_event_dispatch_in_app('ticket.status_changed', $ticket_id, $user['id'], [
                    'old_status' => $requested_status['old']['name'] ?? '',
                    'new_status' => $requested_status['new']['name'] ?? '',
                ]);
            }
            if (!empty($requested_status['new']['is_closed']) && function_exists('resolve_action_notifications')) {
                resolve_action_notifications($ticket_id);
            }
        }

        flash(t('Ticket updated.'), 'success');
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Start timer
    if (isset($_POST['start_timer']) && is_agent()) {
        if (ticket_detail_is_done($ticket) || !empty($ticket['is_archived'])) {
            flash(t('workflow.reopen'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }
        if (!ticket_time_table_exists()) {
            flash(t('Time tracking is not available.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $active = get_active_ticket_timer($ticket_id, $user['id']);
        if ($active) {
            flash(t('Timer is already running.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $timer_insert = [
            'ticket_id' => $ticket_id,
            'user_id' => $user['id'],
            'started_at' => date('Y-m-d H:i:s'),
            'ended_at' => null,
            'duration_minutes' => 0,
            'is_billable' => 1,
            'billable_rate' => $ticket_effective_billable_rate ?? $org_billable_rate,
            'cost_rate' => $user_cost_rate,
            'is_manual' => 0,
            'created_at' => date('Y-m-d H:i:s')
        ];
        if (function_exists('time_entry_source_column_exists') && time_entry_source_column_exists()) {
            $timer_insert['source'] = 'timer';
        }
        db_insert('ticket_time_entries', $timer_insert);
        log_activity($ticket_id, $user['id'], 'time_started', 'Timer started');
        flash(t('Timer started.'), 'success');
        redirect('ticket', ['id' => $ticket_id]);
    }

    if (isset($_POST['stop_timer_now']) && is_agent()) {
        if (!ticket_time_table_exists()) {
            flash(t('Time tracking is not available.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $active = get_active_ticket_timer($ticket_id, $user['id']);
        if (!$active) {
            flash(t('No active timer found.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        stop_active_ticket_timer($ticket_id, $user['id']);
        flash(t('Timer stopped.'), 'success');
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Add comment
    if (isset($_POST['add_comment'])) {
        $workflow_draft = substr((string) ($_POST['workflow_draft'] ?? ''), 0, 64);
        if ($workflow_draft !== '' && hash_equals((string) ($_SESSION['ticket_workflow_ack'][$ticket_id] ?? ''), $workflow_draft)) {
            redirect('ticket', ['id' => $ticket_id]);
        }

        $skip_notification = isset($_POST['skip_notification']) && $_POST['skip_notification'] == '1';
        $attachment_upload_errors = [];
        $has_uploadable_attachments = false;
        if (!empty($_FILES['comment_attachments']['name'][0])) {
            $attachment_names = $_FILES['comment_attachments']['name'] ?? [];
            $attachment_errors = $_FILES['comment_attachments']['error'] ?? [];
            foreach ($attachment_names as $attachment_index => $attachment_name) {
                if (trim((string) $attachment_name) === '') {
                    continue;
                }

                $error_code = (int) ($attachment_errors[$attachment_index] ?? UPLOAD_ERR_NO_FILE);
                if ($error_code === UPLOAD_ERR_OK) {
                    $has_uploadable_attachments = true;
                    continue;
                }

                if ($error_code !== UPLOAD_ERR_NO_FILE) {
                    $attachment_upload_errors[] = $attachment_name . ': ' . get_upload_error_message($error_code, get_max_upload_size());
                }
            }
        }
        $has_attachments = $has_uploadable_attachments;

        $pending_is_internal = isset($_POST['is_internal']) && is_agent() ? 1 : 0;
        $pending_content = $pending_is_internal && !empty($_POST['internal_text'])
            ? trim((string) $_POST['internal_text'])
            : trim((string) ($_POST['comment'] ?? ''));
        $pending_public_comment_text = trim(html_entity_decode(strip_tags($pending_content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $will_send_public_comment_notification = !$pending_is_internal
            && $pending_public_comment_text !== ''
            && !$skip_notification;

        $new_status = null;
        $old_status = get_status((int) $ticket['status_id']);
        $new_status_id = (int) $ticket['status_id'];
        if (isset($_POST['change_status_with_comment']) && is_agent()) {
            $outcome = (string) ($_POST['workflow_outcome'] ?? '');
            $new_status_id = in_array($outcome, ['done', 'waiting'], true)
                ? (int) ticket_workflow_target(get_statuses(), $outcome)
                : (int) ($_POST['status_id'] ?? $ticket['status_id']);
            $new_status = get_status($new_status_id);
            if (!$new_status || !can_edit_ticket($ticket, $user)) {
                flash(t('workflow.save_failed'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }
        }

        $is_internal = $pending_is_internal;
        $content = $pending_content;
        $comment_created_at_input = trim((string) ($_POST['comment_created_at'] ?? ''));
        $comment_created_at = date('Y-m-d H:i:s');
        if ($comment_created_at_input !== '') {
            if (!foxdesk_can_backdate_records($user)) {
                flash(t('Only admins and agents can set historical dates.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }

            $normalized_comment_created_at = foxdesk_normalize_backdated_datetime_input($comment_created_at_input);
            if ($normalized_comment_created_at === false) {
                flash(t('Invalid created date.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }
            if ($normalized_comment_created_at !== null) {
                $comment_created_at = $normalized_comment_created_at;
            }
        }

        require_once BASE_PATH . '/includes/ticket-conversation-access.php';
        $cc_users = ticket_comment_cc_user_ids($_POST['cc_users'] ?? [], $user);
        $stop_timer = is_agent() && (isset($_POST['stop_timer']) || ($new_status && ticket_status_group_from_status($new_status) === 'done'));
        $manual_date_input = trim($_POST['manual_date'] ?? date('Y-m-d'));
        $manual_duration_input = trim((string) ($_POST['manual_duration_minutes'] ?? ''));
        $manual_start_time_input = trim($_POST['manual_start_time'] ?? '');
        $manual_end_time_input = trim($_POST['manual_end_time'] ?? '');
        $manual_start_at_input = trim((string) ($_POST['manual_start_at'] ?? ''));
        $manual_end_at_input = trim((string) ($_POST['manual_end_at'] ?? ''));
        $manual_start_input = '';
        $manual_end_input = '';
        $manual_duration_minutes = $manual_duration_input !== '' ? (int) $manual_duration_input : 0;
        $manual_quick_requested = is_agent() && $manual_duration_input !== '';

        if ($manual_start_time_input !== '' || $manual_end_time_input !== '') {
            $base_date = $manual_date_input !== '' ? $manual_date_input : date('Y-m-d');
            $manual_start_input = $base_date . 'T' . $manual_start_time_input;
            // Midnight overflow: if end time is earlier than start time, it's the next day
            $end_date = $base_date;
            if ($manual_end_time_input < $manual_start_time_input) {
                $end_date = date('Y-m-d', strtotime($base_date . ' +1 day'));
            }
            $manual_end_input = $end_date . 'T' . $manual_end_time_input;
        }

        $manual_range_requested = is_agent() && ($manual_start_input !== '' || $manual_end_input !== '' || $manual_start_time_input !== '' || $manual_end_time_input !== '');
        $manual_snapshot_requested = $manual_quick_requested && $manual_start_at_input !== '' && $manual_end_at_input !== '';
        $manual_requested = $manual_range_requested || $manual_quick_requested;
        $reply_manual_requested = is_agent() && !empty($_POST['reply_manual_time']);
        if ($reply_manual_requested && !$manual_requested) {
            flash(t('Please fill in all required fields.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }
        // The composer also accepts time-only work. Empty Quill markup is not a reply.
        if ($reply_manual_requested && trim(str_replace("\xC2\xA0", ' ', $pending_public_comment_text)) === '' && !preg_match('/<img\\b/i', $content)) {
            $content = '';
        }
        $log_time_requested = $stop_timer || $manual_requested;
        $comment_time_spent = 0;
        $duration_only = $reply_manual_requested && $manual_quick_requested && !$manual_range_requested && !$manual_snapshot_requested;
        $manual_start_dt = null;
        $manual_end_dt = null;
        $manual_duration = 0;
        $active_timer = null;
        $timer_duration = 0;

        if ($log_time_requested && !ticket_time_table_exists()) {
            flash(t('Time tracking is not available.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        if ($manual_requested) {
            if ($reply_manual_requested) {
                $work_date = DateTime::createFromFormat('!Y-m-d', $manual_date_input);
                if (!$work_date || $work_date->format('Y-m-d') !== $manual_date_input || ($manual_quick_requested && !preg_match('/^[0-9]+$/', $manual_duration_input))) {
                    flash(t('Invalid time range.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }
            }
            if ($manual_quick_requested && ($manual_duration_minutes < 1 || $manual_duration_minutes > 1440)) {
                flash(t('Duration must be between 1 and 1440 minutes.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }

            if ($manual_snapshot_requested) {
                $manual_start_dt = DateTime::createFromFormat('Y-m-d\\TH:i', $manual_start_at_input);
                $manual_end_dt = DateTime::createFromFormat('Y-m-d\\TH:i', $manual_end_at_input);
            } elseif ($duration_only) {
                $anchor = ticket_time_date_anchor($manual_date_input, $manual_duration_minutes);
                $manual_start_dt = new DateTime($anchor['started_at']);
                $manual_end_dt = new DateTime($anchor['ended_at']);
            } elseif ($manual_quick_requested && !$manual_range_requested) {
                $manual_end_dt = new DateTime($comment_created_at);
                $manual_start_dt = (clone $manual_end_dt)->modify('-' . $manual_duration_minutes . ' minutes');
            } else {
                if ($manual_start_input === '' || $manual_end_input === '') {
                    flash(t('Start and end time are required.'), 'error');
                    redirect('ticket', ['id' => $ticket_id]);
                }

                $manual_start_dt = DateTime::createFromFormat('Y-m-d\\TH:i', $manual_start_input);
                $manual_end_dt = DateTime::createFromFormat('Y-m-d\\TH:i', $manual_end_input);
            }

            if (!$manual_start_dt || !$manual_end_dt) {
                flash(t('Invalid time range.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }

            if (!$duration_only && $manual_end_dt <= $manual_start_dt) {
                flash(t('End time must be after start time.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }

            $manual_duration = $duration_only ? $manual_duration_minutes : max(0, (int) floor(($manual_end_dt->getTimestamp() - $manual_start_dt->getTimestamp()) / 60));
            $comment_time_spent += $manual_duration;
        }

        if ($stop_timer) {
            $active_timer = get_active_ticket_timer($ticket_id, $user['id']);
            if (!$active_timer) {
                // No active timer — silently ignore stop request (stale checkbox)
                $stop_timer = false;
                $log_time_requested = $manual_requested;
            } else {
                // Calculate duration accounting for paused time
                $elapsed_seconds = calculate_timer_elapsed($active_timer);
                $timer_duration = max(0, (int) floor($elapsed_seconds / 60));
                $comment_time_spent += $timer_duration;
            }
        }

        if ($manual_requested && $stop_timer && $active_timer) {
            flash(t('workflow.timer_manual_conflict'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        $workflow_db = get_db();
        try {
            $workflow_db->beginTransaction();
            $ticket = ticket_workflow_lock($ticket, $user, (string) ($_POST['expected_revision'] ?? ''));
            if ($new_status && (int) $ticket['status_id'] !== $new_status_id) {
                $old_status = get_status((int) $ticket['status_id']);
                ticket_transition_status($ticket, $old_status, $new_status, (int) $user['id'], ['stop_timer' => false]);
            }

        // Add comment only if there's content or attachments
        $comment_id = null;
        $should_create_comment = (!empty($content) || $has_attachments);
        if ($should_create_comment) {
            $comment_id = db_insert('comments', [
                'ticket_id' => $ticket_id,
                'user_id' => $user['id'],
                'content' => $content,
                'is_internal' => $is_internal,
                'time_spent' => $comment_time_spent,
                'created_at' => $comment_created_at
            ]);

            // Touch ticket so "Last updated" sorting works
            db_update('tickets', ['updated_at' => $comment_created_at], 'id = ?', [$ticket_id]);

            log_activity($ticket_id, $user['id'], 'commented', 'Comment added');
        }

        // Handle file uploads for comment (if any)
        $uploaded_attachments = [];
        if ($comment_id && !empty($_FILES['comment_attachments']['name'][0])) {
            $files = $_FILES['comment_attachments'];

            for ($i = 0; $i < count($files['name']); $i++) {
                if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                    continue;
                }

                try {
                    $file = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i]
                    ];

                    $result = upload_file($file);

                    db_insert('attachments', [
                        'ticket_id' => $ticket_id,
                        'comment_id' => $comment_id,
                        'is_comment_attachment' => 1,
                        'filename' => $result['filename'],
                        'original_name' => $result['original_name'],
                        'mime_type' => $result['mime_type'],
                        'file_size' => $result['file_size'],
                        'uploaded_by' => $user['id'],
                        'created_at' => $comment_created_at
                    ]);

                    $uploaded_attachments[] = $result;
                } catch (Exception $e) {
                    $attachment_upload_errors[] = $files['name'][$i] . ': ' . $e->getMessage();
                }
            }

            if (!empty($uploaded_attachments)) {
                $attachment_names = [];
                foreach ($uploaded_attachments as $attachment_row) {
                    $attachment_names[] = $attachment_row['original_name'] ?? $attachment_row['filename'] ?? '';
                }
                $attachment_names = array_values(array_filter($attachment_names, function ($name) {
                    return trim((string) $name) !== '';
                }));

                if (!empty($attachment_names)) {
                    log_activity($ticket_id, $user['id'], 'attachments_added', 'Added attachments: ' . implode(', ', $attachment_names));
                    if (function_exists('log_ticket_history')) {
                        foreach ($attachment_names as $attachment_name) {
                            log_ticket_history($ticket_id, $user['id'], 'attachment_added', null, $attachment_name);
                        }
                    }
                }
            }
        }

        // Log time entries (if requested)
        if ($log_time_requested) {
            if ($stop_timer && $active_timer) {
                db_update('ticket_time_entries', [
                    'ended_at' => date('Y-m-d H:i:s'),
                    'duration_minutes' => $timer_duration,
                    'comment_id' => $comment_id
                ], 'id = ?', [$active_timer['id']]);
                log_activity($ticket_id, $user['id'], 'time_stopped', "Timer stopped ({$timer_duration} min)");
                notify_saved_time_entry((int) $active_timer['id'], (int) $user['id']);
            }

            if ($manual_requested && !($stop_timer && $active_timer) && $manual_start_dt && $manual_end_dt) {
                $manual_insert = [
                    'ticket_id' => $ticket_id,
                    'user_id' => $user['id'],
                    'comment_id' => $comment_id,
                    'started_at' => $manual_start_dt->format('Y-m-d H:i:s'),
                    'ended_at' => $manual_end_dt->format('Y-m-d H:i:s'),
                    'duration_minutes' => $manual_duration,
                    'is_billable' => 1,
                    'billable_rate' => $ticket_effective_billable_rate ?? $org_billable_rate,
                    'cost_rate' => $user_cost_rate,
                    'is_manual' => 1,
                    'created_at' => date('Y-m-d H:i:s')
                ];
                if (function_exists('time_entry_source_column_exists') && time_entry_source_column_exists()) {
                    $manual_insert['source'] = 'manual';
                }
                if ($reply_manual_requested && function_exists('ticket_time_work_metadata_columns_exist') && ticket_time_work_metadata_columns_exist()) {
                    $manual_insert['worked_on'] = $manual_start_dt->format('Y-m-d');
                    $manual_insert['time_precision'] = $duration_only ? 'duration_only' : 'exact';
                }
                if ($reply_manual_requested && ticket_time_clock_times_column_exists()) {
                    $manual_insert['has_clock_times'] = $duration_only ? 0 : 1;
                }
                $manual_entry_id = db_insert('ticket_time_entries', $manual_insert);
                notify_saved_time_entry((int) $manual_entry_id, (int) $user['id']);
                log_activity($ticket_id, $user['id'], 'time_manual', "Manual time added ({$manual_duration} min)");
            }
        }

            if ($reply_manual_requested && !$comment_id) {
                db_update('tickets', ['updated_at' => $comment_created_at], 'id = ?', [$ticket_id]);
            }
            $workflow_db->commit();
        } catch (Throwable $error) {
            if ($workflow_db->inTransaction()) $workflow_db->rollBack();
            error_log('Ticket update failed');
            flash($error instanceof DomainException ? $error->getMessage() : t('workflow.save_failed'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }
        $_SESSION['ticket_workflow_ack'][$ticket_id] = substr((string) ($_POST['workflow_draft'] ?? ''), 0, 64);
        if ($new_status && (int) $old_status['id'] !== $new_status_id) {
            ticket_workflow_notify(array_merge($ticket, ['status_id' => (int) $old_status['id']]), get_ticket($ticket_id), $user, !$skip_notification && !$will_send_public_comment_notification);
        }

        if ($comment_id && !$is_internal && !empty($content)) {
            ticket_workflow_comment_notify(get_ticket($ticket_id), ['content' => $content, 'time_spent' => $comment_time_spent], $user, (int) $comment_id, $uploaded_attachments, $cc_users, !$skip_notification);
        }

        // If assignee is commenting, resolve their action-required notifications
        if ($comment_id && !empty($ticket['assignee_id']) && (int)$ticket['assignee_id'] === (int)$user['id']
            && function_exists('resolve_action_notifications')) {
            resolve_action_notifications($ticket_id, (int)$user['id']);
        }

        // Flash message based on what was done
        if (!empty($content)) {
            flash(t('Comment added.'), 'success');
        } elseif ($log_time_requested) {
            flash(t('Time entry added.'), 'success');
        } elseif (isset($_POST['change_status_with_comment']) && is_agent()) {
            flash(t('Status updated.'), 'success');
        }

        if (!empty($attachment_upload_errors)) {
            flash(t('Some attachments could not be uploaded: {errors}', ['errors' => implode(', ', $attachment_upload_errors)]), 'error');
        }

        // Redirect to referrer if provided (e.g. back to ticket list after status change)
        $redirect_back = trim($_POST['redirect_to'] ?? '');
        if ($redirect_back !== '' && str_starts_with($redirect_back, 'index.php')) {
            header('Location: ' . $redirect_back);
            exit;
        }
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Change status
    if (isset($_POST['change_status']) && is_agent()) {
        if (!empty($_POST['expected_revision'])) {
            try {
                ticket_workflow_apply($ticket, $user, ['operation' => 'status', 'status_id' => (int) ($_POST['status_id'] ?? 0), 'expected_revision' => (string) $_POST['expected_revision']]);
                flash(t('workflow.saved'), 'success');
            } catch (DomainException $error) { flash($error->getMessage(), 'error'); }
            redirect('ticket', ['id' => $ticket_id]);
        }

        $new_status_id = (int) $_POST['status_id'];
        $status_comment = trim($_POST['status_comment'] ?? '');
        $old_status = get_status($ticket['status_id']);
        $new_status = get_status($new_status_id);
        $status_changed = $new_status_id !== (int) $ticket['status_id'];

        $should_stop_timer_on_complete = !empty($_POST['stop_timer_on_complete'])
            || (
                function_exists('ticket_status_group_from_status')
                && ticket_status_group_from_status($new_status) === 'done'
            );
        $transition = ticket_transition_status($ticket, $old_status, $new_status, (int) $user['id'], [
            'comment' => $status_comment,
            'stop_timer' => $should_stop_timer_on_complete,
        ]);
        $status_changed = !empty($transition['status_changed']);
        $stopped_timer = $transition['timer_stopped'] ?? null;

        if ($status_changed) {
            require_once BASE_PATH . '/includes/mailer.php';
            send_status_change_notification($ticket, $old_status, $new_status, $status_comment, 0);
        }

        // In-app notification for status change
        if ($status_changed && function_exists('ticket_event_dispatch_in_app')) {
            ticket_event_dispatch_in_app('ticket.status_changed', $ticket_id, $user['id'], [
                'old_status' => $old_status['name'] ?? '',
                'new_status' => $new_status['name'] ?? '',
            ]);
        }

        // Auto-resolve action notifications if ticket is now closed
        if ($status_changed && !empty($new_status['is_closed']) && function_exists('resolve_action_notifications')) {
            resolve_action_notifications($ticket_id);
        }

        flash($stopped_timer ? t('Ticket completed and timer stopped.') : ($status_changed ? t('Status updated.') : t('No changes to save.')), 'success');
        // Redirect to referrer (tickets list / dashboard) if provided, otherwise stay on ticket
        $redirect_back = trim($_POST['redirect_to'] ?? '');
        if ($redirect_back !== '' && str_starts_with($redirect_back, 'index.php')) {
            header('Location: ' . $redirect_back);
            exit;
        }
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Assign to agent
    if (isset($_POST['assign_agent']) && is_agent()) {
        $old_assignee_id = $ticket['assignee_id'] ?? null;
        $assignee_id = !empty($_POST['assignee_id']) ? (int) $_POST['assignee_id'] : null;
        $assigned_user = $assignee_id ? get_user($assignee_id) : null;
        if ($assignee_id && (!$assigned_user || !in_array((string) ($assigned_user['role'] ?? ''), ['agent', 'admin'], true))) {
            flash(t('User not found.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        db_update('tickets', ['assignee_id' => $assignee_id], 'id = ?', [$ticket_id]);
        if (function_exists('log_ticket_history')) {
            log_ticket_history($ticket_id, $user['id'], 'assignee_id', $old_assignee_id, $assignee_id);
        }

        if ($assignee_id) {
            log_activity($ticket_id, $user['id'], 'assigned', "Ticket assigned to {$assigned_user['first_name']} {$assigned_user['last_name']}");

            // Send email notification to assigned agent
            require_once BASE_PATH . '/includes/mailer.php';
            send_ticket_assignment_notification($ticket, $assigned_user, $user);

            // In-app notification for assignment
            if (function_exists('ticket_event_dispatch_in_app')) {
                ticket_event_dispatch_in_app('ticket.assigned', $ticket_id, $user['id'], [
                    'assignee_id' => $assignee_id,
                ]);
            }

            // Resolve old assignee's action notifications on reassign
            if ($old_assignee_id && function_exists('resolve_action_notifications')) {
                resolve_action_notifications($ticket_id, (int)$old_assignee_id);
            }

            flash(t('Ticket assigned.'), 'success');
        } else {
            log_activity($ticket_id, $user['id'], 'unassigned', "Assignment removed");
            flash(t('Assignment removed.'), 'success');
        }

        redirect('ticket', ['id' => $ticket_id]);
    }

    // Update due date
    if (isset($_POST['update_due_date']) && is_agent()) {
        $old_due_date = $ticket['due_date'] ?? null;
        $due_date_input = trim((string) ($_POST['due_date'] ?? ''));
        $due_date = normalize_due_date_input($due_date_input);
        if ($due_date_input !== '' && $due_date === false) {
            flash(t('Invalid due date.'), 'error');
            redirect('ticket', ['id' => $ticket_id]);
        }

        db_update('tickets', ['due_date' => $due_date], 'id = ?', [$ticket_id]);
        if (function_exists('log_ticket_history')) {
            log_ticket_history($ticket_id, $user['id'], 'due_date', $old_due_date, $due_date);
        }

        if ($due_date) {
            log_activity($ticket_id, $user['id'], 'due_date_updated', "Due date set to " . format_date($due_date));
            flash(t('Due date updated.'), 'success');
        } else {
            log_activity($ticket_id, $user['id'], 'due_date_removed', "Due date removed");
            flash(t('Due date removed.'), 'success');
        }

        redirect('ticket', ['id' => $ticket_id]);
    }

    // Update company (quick sidebar form)
    if (isset($_POST['update_company']) && is_agent()) {
        $new_org_id = null;
        $org_input = trim((string) ($_POST['organization_id'] ?? ''));
        if ($org_input !== '') {
            $new_org_id = (int) $org_input;
            if ($new_org_id <= 0 || !get_organization($new_org_id)) {
                flash(t('Selected organization is not available.'), 'error');
                redirect('ticket', ['id' => $ticket_id]);
            }
        }
        $old_org_id = $ticket['organization_id'] ?? null;
        db_update('tickets', ['organization_id' => $new_org_id], 'id = ?', [$ticket_id]);
        if (function_exists('log_ticket_history')) {
            log_ticket_history($ticket_id, $user['id'], 'organization_id', $old_org_id, $new_org_id);
        }
        if (function_exists('sync_ticket_time_entry_billable_rates')) {
            sync_ticket_time_entry_billable_rates($ticket_id);
        }
        log_activity($ticket_id, $user['id'], 'company_updated', 'Company updated');
        flash(t('Company updated.'), 'success');
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Update ticket billing rate directly from the sidebar
    if (isset($_POST['update_ticket_billing_rate']) && is_admin()) {
        $new_rate = function_exists('parse_optional_rate_value')
            ? parse_optional_rate_value($_POST['custom_billable_rate'] ?? null)
            : null;

        if (update_ticket_with_history($ticket_id, ['custom_billable_rate' => $new_rate], $user['id'])) {
            if (function_exists('sync_ticket_time_entry_billable_rates')) {
                sync_ticket_time_entry_billable_rates($ticket_id);
            }
            log_activity($ticket_id, $user['id'], 'ticket_edited', 'Ticket billing rate updated');
            flash(t('Ticket updated.'), 'success');
        } else {
            flash(t('Failed to update ticket.'), 'error');
        }

        redirect('ticket', ['id' => $ticket_id]);
    }

    // Archive ticket
    if (isset($_POST['archive_ticket']) && (is_admin() || (is_agent() && can_archive_tickets()))) {
        db_update('tickets', ['is_archived' => 1], 'id = ?', [$ticket_id]);
        log_activity($ticket_id, $user['id'], 'archived', 'Ticket archived');
        flash(t('Ticket moved to archive.'), 'success');
        redirect('tickets');
    }

    // Restore from archive
    if (isset($_POST['restore_ticket']) && (is_admin() || (is_agent() && can_archive_tickets()))) {
        db_update('tickets', ['is_archived' => 0], 'id = ?', [$ticket_id]);
        log_activity($ticket_id, $user['id'], 'restored', 'Ticket restored from archive');
        flash(t('Ticket restored from archive.'), 'success');
        redirect('ticket', ['id' => $ticket_id]);
    }

    // Update time entry fallback for non-JS form submissions.
    if (isset($_POST['update_time_entry'])) {
        $entry_id = (int) $_POST['entry_id'];
        $entry = db_fetch_one("SELECT * FROM ticket_time_entries WHERE id = ?", [$entry_id]);

        if ($entry && ($entry['ticket_id'] == $ticket_id) && can_manage_time_entry($entry, $user)) {
            require_once BASE_PATH . '/includes/ticket-time-functions.php';

            $started_at = $_POST['started_at'] ?? '';
            $ended_at = $_POST['ended_at'] ?? '';
            $summary = trim($_POST['summary'] ?? '');
            $is_billable = isset($_POST['is_billable']) ? 1 : 0;

            if (!empty($started_at) && !empty($ended_at)) {
                $start_ts = strtotime($started_at);
                $end_ts = strtotime($ended_at);

                if ($start_ts && $end_ts && $end_ts > $start_ts) {
                    $duration_minutes = max(1, (int) floor(($end_ts - $start_ts) / 60));

                    $update_data = [
                        'started_at' => date('Y-m-d H:i:s', $start_ts),
                        'ended_at' => date('Y-m-d H:i:s', $end_ts),
                        'duration_minutes' => $duration_minutes,
                        'summary' => $summary ?: null,
                        'is_billable' => $is_billable
                    ];

                    if (
                        $is_billable
                        && ((int) ($entry['is_billable'] ?? 0) === 0 || (float) ($entry['billable_rate'] ?? 0) <= 0)
                        && function_exists('get_ticket_effective_billable_rate')
                    ) {
                        $update_data['billable_rate'] = get_ticket_effective_billable_rate($ticket_id);
                    }

                    if (update_time_entry($entry_id, $update_data)) {
                        log_activity($ticket_id, $user['id'], 'time_updated', "Updated time entry to " . format_duration_minutes($duration_minutes));
                        flash(t('Time entry updated.'), 'success');
                    } else {
                        flash(t('Failed to update time entry.'), 'error');
                    }
                } else {
                    flash(t('End time must be after start time.'), 'error');
                }
            } else {
                flash(t('Please provide both start and end times.'), 'error');
            }
        }
        redirect('ticket', ['id' => $ticket_id]);
    }
}
