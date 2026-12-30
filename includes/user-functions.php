<?php
/**
 * User and Permission Functions
 *
 * This file contains functions for managing user permissions,
 * authorization checks, and avatar generation.
 */

/**
 * Get user permissions
 */
function get_user_permissions($user_id = null)
{
    $user = $user_id === null ? current_user() : get_user($user_id);

    if (!$user)
        return null;

    return user_permissions_from_user($user);
}

/** Resolve permissions from an already loaded user without another database lookup. */
function user_permissions_from_user(array $user): array
{
    // Default permissions
    $default_scope = 'own';
    if ($user['role'] === 'agent') {
        $default_scope = 'assigned';
    } elseif ($user['role'] === 'user' && !empty($user['organization_id'])) {
        $default_scope = 'organization';
    }

    $default = [
        'ticket_scope' => $default_scope,
        'organization_ids' => [],
        'can_archive' => false,
        'can_delete_tickets_permanently' => false,
        'can_view_edit_history' => false,
        'can_import_md' => false,
        'can_view_time' => ($user['role'] === 'agent'),
        'can_view_timeline' => ($user['role'] === 'agent')
    ];

    if (empty($user['permissions'])) {
        return $default;
    }

    $permissions = json_decode($user['permissions'], true);
    return is_array($permissions) ? array_merge($default, $permissions) : $default;
}

/**
 * Permanent ticket deletion is intentionally separate from ordinary delete
 * scopes used for comments and time entries.
 */
function can_permanently_delete_tickets($user = null): bool
{
    $user = $user ?: current_user();
    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $permissions = get_user_permissions((int) $user['id']);
    return !empty($permissions['can_delete_tickets_permanently']);
}

/**
 * Check if user can archive tickets
 */
function can_archive_tickets($user = null)
{
    if (is_admin())
        return true;

    if ($user === null) {
        $user = current_user();
    }

    if (!$user || $user['role'] !== 'agent')
        return false;

    $permissions = get_user_permissions($user['id']);
    return !empty($permissions['can_archive']);
}

/**
 * Check whether user can view ticket/comment edit history indicators
 */
function can_view_edit_history($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    if (!in_array($user['role'], ['agent', 'user'], true)) {
        return false;
    }

    $permissions = get_user_permissions($user['id']);
    return !empty($permissions['can_view_edit_history']);
}

/**
 * Check whether user can view time entries on tickets.
 * Admin → always true. Agent → true by default. User → opt-in via permissions.
 */
function can_view_time($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    if (!in_array($user['role'] ?? '', ['agent', 'user'], true)) {
        return false;
    }

    $permissions = get_user_permissions($user['id']);

    // Agents default to true (can see time), users default to false
    if (!isset($permissions['can_view_time'])) {
        return ($user['role'] === 'agent');
    }

    return !empty($permissions['can_view_time']);
}

/** Check whether a user can edit or delete a visible comment. */
function can_manage_comment($comment, $user = null): bool
{
    if ($user === null) {
        $user = current_user();
    }
    if (!$user || !is_array($comment)) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    return (int) ($comment['user_id'] ?? 0) === (int) ($user['id'] ?? 0);
}

/** Check whether a user can edit or delete a visible time entry. */
function can_manage_time_entry($entry, $user = null): bool
{
    if ($user === null) {
        $user = current_user();
    }
    if (!$user || !is_array($entry)) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    return (int) ($entry['user_id'] ?? 0) === (int) ($user['id'] ?? 0)
        && can_view_time($user);
}

/**
 * Check whether user can view ticket activity timeline.
 * Admin → always true. Agent → true by default. User → opt-in via permissions.
 */
function can_view_timeline($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    if (!in_array($user['role'] ?? '', ['agent', 'user'], true)) {
        return false;
    }

    $permissions = get_user_permissions($user['id']);

    // Agents default to true, users default to false
    if (!isset($permissions['can_view_timeline'])) {
        return ($user['role'] === 'agent');
    }

    return !empty($permissions['can_view_timeline']);
}

/**
 * Per-user email notifications toggle (agent/user only; admins always enabled)
 */
function user_email_notifications_enabled($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return true;
    }

    if (!in_array($user['role'], ['agent', 'user'], true)) {
        return true;
    }

    return (int) ($user['email_notifications_enabled'] ?? 1) === 1;
}

/**
 * Per-user in-app toast notifications toggle
 */
function user_in_app_notifications_enabled($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return true;
    }

    return (int) ($user['in_app_notifications_enabled'] ?? 1) === 1;
}

/**
 * Per-user in-app notification sound toggle
 */
function user_in_app_sound_enabled($user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    return (int) ($user['in_app_sound_enabled'] ?? 0) === 1;
}

/**
 * Normalize organization IDs to unique positive integers.
 */
function normalize_organization_ids($organization_ids)
{
    $normalized = [];
    foreach ((array) $organization_ids as $org_id) {
        $id = (int) $org_id;
        if ($id > 0) {
            $normalized[$id] = $id;
        }
    }
    return array_values($normalized);
}

/**
 * Parse organization IDs from permissions payload.
 */
function get_permissions_organization_ids($permissions)
{
    if (!is_array($permissions)) {
        return [];
    }

    $org_ids = [];
    if (!empty($permissions['organization_ids']) && is_array($permissions['organization_ids'])) {
        $org_ids = $permissions['organization_ids'];
    } elseif (!empty($permissions['organization_id'])) {
        $org_ids = [$permissions['organization_id']];
    }

    return normalize_organization_ids($org_ids);
}

/**
 * Check whether a user can use the given organization in create/edit flows.
 */
function can_user_use_organization($organization_id, $user = null): bool
{
    $organization_id = (int) $organization_id;
    if ($organization_id <= 0) {
        return true;
    }

    if ($user === null) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $permissions = get_user_permissions((int) $user['id']) ?? [];
    if (($user['role'] ?? '') === 'agent' && ($permissions['ticket_scope'] ?? 'own') === 'all') {
        return true;
    }

    return in_array($organization_id, get_user_organization_ids((int) $user['id']), true);
}

/**
 * Clients a person may look up: the client page, search and the people of a client.
 *
 * Null means every client: administrators and agents who work with all tickets.
 * Any other agent gets the clients they are assigned to, plus the clients of the
 * tickets they can already open. A customer gets their own clients.
 *
 * @return int[]|null
 */
function user_visible_client_ids(?array $user = null): ?array
{
    if ($user === null) {
        $user = current_user();
    }
    if (!$user || empty($user['id'])) {
        return [];
    }

    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') {
        return null;
    }

    $permissions = get_user_permissions((int) $user['id']) ?? [];
    if ($role === 'agent' && ($permissions['ticket_scope'] ?? 'own') === 'all') {
        return null;
    }

    $ids = get_user_organization_ids((int) $user['id']);
    if ($role === 'agent') {
        foreach (user_visible_ticket_column_values($user, 'organization_id') as $organization_id) {
            $ids[] = $organization_id;
        }
    }

    return normalize_organization_ids($ids);
}

/**
 * Distinct client or requester ids of the tickets a person can open, using the
 * same rule as the ticket list.
 *
 * @return int[]
 */
function user_visible_ticket_column_values(array $user, string $column): array
{
    if (!in_array($column, ['organization_id', 'user_id'], true)) {
        return [];
    }
    require_once __DIR__ . '/ticket-query-functions.php';

    $params = [];
    $where = build_ticket_where_clause(build_ticket_visibility_filters_for_user($user, []), $params);
    $values = [];
    foreach (db_fetch_all("SELECT DISTINCT t.{$column} AS value FROM tickets t" . $where . " AND t.{$column} IS NOT NULL", $params) as $row) {
        $values[] = (int) $row['value'];
    }

    return $values;
}

/**
 * Whether a person may open the page of a client.
 */
function can_user_view_client($organization_id, ?array $user = null): bool
{
    $organization_id = (int) $organization_id;
    if ($organization_id <= 0) {
        return false;
    }

    $ids = user_visible_client_ids($user);
    return $ids === null || in_array($organization_id, $ids, true);
}

/**
 * Keep the people a team member may look up (profile, search, pickers).
 *
 * Administrators and agents who work with all tickets see everyone. Any other
 * agent sees colleagues, the people of the clients they may look up, and the
 * requesters of tickets they can open. Each row needs id and role.
 */
function filter_people_visible_to_user(array $people, ?array $viewer = null): array
{
    if ($viewer === null) {
        $viewer = current_user();
    }
    if (!$viewer || empty($viewer['id'])) {
        return [];
    }

    $viewer_id = (int) $viewer['id'];
    $team = ['admin', 'agent'];
    $client_ids = in_array($viewer['role'] ?? '', $team, true) ? user_visible_client_ids($viewer) : [];
    if ($client_ids === null) {
        return array_values($people);
    }

    $requester_ids = null;
    $visible = [];
    foreach ($people as $person) {
        $person_id = (int) ($person['id'] ?? 0);
        if ($person_id <= 0) {
            continue;
        }
        if ($person_id === $viewer_id) {
            $visible[] = $person;
            continue;
        }
        if (!in_array($viewer['role'] ?? '', $team, true)) {
            continue;
        }
        if (in_array($person['role'] ?? '', $team, true)) {
            $visible[] = $person;
            continue;
        }

        $person_clients = array_key_exists('permissions', $person) && array_key_exists('organization_id', $person) && isset($person['role'])
            ? user_organization_ids_from_user($person)
            : get_user_organization_ids($person_id);
        if (array_intersect($person_clients, $client_ids)) {
            $visible[] = $person;
            continue;
        }

        if ($requester_ids === null) {
            $requester_ids = array_flip(user_visible_ticket_column_values($viewer, 'user_id'));
        }
        if (isset($requester_ids[$person_id])) {
            $visible[] = $person;
        }
    }

    return $visible;
}

/**
 * Whether a team member may look up one person.
 */
function can_user_view_person(array $person, ?array $viewer = null): bool
{
    return count(filter_people_visible_to_user([$person], $viewer)) === 1;
}

/**
 * Check whether a user can create a ticket on behalf of another user.
 */
function can_user_create_ticket_for($target_user, $actor = null): bool
{
    if ($actor === null) {
        $actor = current_user();
    }

    if (!$actor || !$target_user) {
        return false;
    }

    if ((int) ($target_user['id'] ?? 0) === (int) ($actor['id'] ?? 0)) {
        return true;
    }

    if (($actor['role'] ?? '') === 'admin') {
        return true;
    }

    if (($actor['role'] ?? '') !== 'agent') {
        return false;
    }

    $permissions = get_user_permissions((int) $actor['id']) ?? [];
    if (($permissions['ticket_scope'] ?? 'own') === 'all') {
        return true;
    }

    $target_orgs = get_user_organization_ids((int) $target_user['id']);
    if (empty($target_orgs) && !empty($target_user['organization_id'])) {
        $target_orgs = [(int) $target_user['organization_id']];
    }

    $actor_orgs = get_user_organization_ids((int) $actor['id']);
    return !empty(array_intersect($actor_orgs, $target_orgs));
}

/**
 * Check whether a user can assign a ticket to the given staff user.
 */
function can_user_assign_to_staff($assignee, $actor = null): bool
{
    if ($actor === null) {
        $actor = current_user();
    }

    if (!$actor || !$assignee) {
        return false;
    }

    if (!in_array((string) ($assignee['role'] ?? ''), ['agent', 'admin'], true)) {
        return false;
    }

    if (($actor['role'] ?? '') === 'admin') {
        return true;
    }

    if (($actor['role'] ?? '') !== 'agent') {
        return false;
    }

    return true;
}

/**
 * Save user organization memberships.
 * Primary organization is synced to users.organization_id.
 */
function set_user_organization_memberships($user_id, $organization_ids, $primary_organization_id = null)
{
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return false;
    }

    $user = get_user($user_id);
    if (!$user) {
        return false;
    }

    $org_ids = normalize_organization_ids($organization_ids);

    if ($primary_organization_id !== null) {
        $primary_organization_id = (int) $primary_organization_id;
        if ($primary_organization_id > 0 && !in_array($primary_organization_id, $org_ids, true)) {
            array_unshift($org_ids, $primary_organization_id);
            $org_ids = normalize_organization_ids($org_ids);
        }
    }

    $primary = null;
    if ($primary_organization_id !== null && (int) $primary_organization_id > 0) {
        $primary = (int) $primary_organization_id;
    } elseif (!empty($org_ids)) {
        $primary = (int) $org_ids[0];
    }

    $updates = ['organization_id' => $primary];
    $permissions = [];
    if (!empty($user['permissions'])) {
        $decoded = json_decode((string) $user['permissions'], true);
        if (is_array($decoded)) {
            $permissions = $decoded;
        }
    }

    $default_scope = 'own';
    if ($user['role'] === 'agent') {
        $default_scope = 'assigned';
    } elseif ($user['role'] === 'admin') {
        $default_scope = 'all';
    } elseif (!empty($primary)) {
        $default_scope = 'organization';
    }
    $permissions = array_merge([
        'ticket_scope' => $default_scope,
        'organization_ids' => [],
        'can_archive' => $user['role'] === 'admin',
        'can_delete_tickets_permanently' => $user['role'] === 'admin',
        'can_view_edit_history' => $user['role'] === 'admin',
        'can_import_md' => $user['role'] === 'admin'
    ], $permissions);
    $permissions['organization_ids'] = $org_ids;

    $updates['permissions'] = json_encode($permissions);

    db_update('users', $updates, 'id = ?', [$user_id]);
    return true;
}

/**
 * Add a single organization membership to user.
 */
function add_user_organization_membership($user_id, $organization_id)
{
    $organization_id = (int) $organization_id;
    if ($organization_id <= 0) {
        return false;
    }

    $org_ids = get_user_organization_ids($user_id);
    if (!in_array($organization_id, $org_ids, true)) {
        $org_ids[] = $organization_id;
    }

    $current_user = get_user($user_id);
    if (!$current_user) {
        return false;
    }

    $primary = !empty($current_user['organization_id']) ? (int) $current_user['organization_id'] : null;
    if ($primary === null || $primary <= 0) {
        $primary = $organization_id;
    }

    return set_user_organization_memberships($user_id, $org_ids, $primary);
}

/**
 * Remove a single organization membership from user.
 */
function remove_user_organization_membership($user_id, $organization_id)
{
    $organization_id = (int) $organization_id;
    if ($organization_id <= 0) {
        return false;
    }

    $current_user = get_user($user_id);
    if (!$current_user) {
        return false;
    }

    $org_ids = array_values(array_filter(get_user_organization_ids($user_id), function ($id) use ($organization_id) {
        return (int) $id !== $organization_id;
    }));

    $primary = !empty($current_user['organization_id']) ? (int) $current_user['organization_id'] : null;
    if ($primary === $organization_id) {
        $primary = !empty($org_ids) ? (int) $org_ids[0] : null;
    }

    return set_user_organization_memberships($user_id, $org_ids, $primary);
}

/**
 * Check if user can see ticket based on permissions
 */
function can_see_ticket($ticket, $user = null)
{
    if ($user === null) {
        $user = current_user();
    }

    if (!$user)
        return false;

    // Admin sees everything
    if ($user['role'] === 'admin')
        return true;

    // Owner sees their tickets
    if ((int) $ticket['user_id'] === (int) $user['id'])
        return true;

    // Assignee always sees the ticket
    if (!empty($ticket['assignee_id']) && (int) $ticket['assignee_id'] === (int) $user['id'])
        return true;

    // Explicit shared access
    if (!empty($ticket['id']) && user_has_ticket_access($ticket['id'], $user['id'])) {
        return true;
    }

    // For agents, check permissions
    if ($user['role'] === 'agent') {
        $permissions = get_user_permissions($user['id']);

        switch ($permissions['ticket_scope']) {
            case 'all':
                return true;
            case 'assigned':
                return (int) ($ticket['assignee_id'] ?? 0) === (int) $user['id'];
            case 'organization':
                // Support multiple organizations
                $org_ids = !empty($permissions['organization_ids']) ? $permissions['organization_ids'] :
                    (!empty($permissions['organization_id']) ? [$permissions['organization_id']] : []);

                if (!empty($org_ids) && !empty($ticket['organization_id'])) {
                    return in_array($ticket['organization_id'], $org_ids);
                }
                return false;
            default:
                return false;
        }
    }

    // For regular users, check permissions
    if ($user['role'] === 'user') {
        $permissions = get_user_permissions($user['id']);
        $scope = $permissions['ticket_scope'] ?? 'own';

        if ($scope === 'all') {
            return true;
        }

        if ($scope === 'organization') {
            $org_ids = get_user_organization_ids($user['id']);
            if (!empty($ticket['organization_id']) && in_array((int) $ticket['organization_id'], $org_ids, true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Generate avatar from initials
 */
function generate_avatar($name, $size = 100)
{
    $initials = '';
    $words = explode(' ', trim($name));
    foreach ($words as $word) {
        if (!empty($word)) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            if (mb_strlen($initials) >= 2)
                break;
        }
    }
    if (empty($initials))
        $initials = '?';

    // Generate unique color based on name
    $hash = md5($name);
    $hue = hexdec(substr($hash, 0, 4)) % 360;

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '">';
    $svg .= '<rect width="100%" height="100%" fill="hsl(' . $hue . ', 60%, 65%)"/>';
    $svg .= '<text x="50%" y="55%" dominant-baseline="middle" text-anchor="middle" ';
    $svg .= 'fill="white" font-family="Arial, sans-serif" font-size="' . ($size * 0.4) . 'px" font-weight="bold">';
    $svg .= htmlspecialchars($initials);
    $svg .= '</text></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function user_avatar_display_name(array $user): string
{
    $name = trim((string) (($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')));
    if ($name !== '') {
        return $name;
    }

    $name = trim((string) ($user['name'] ?? ''));
    if ($name !== '') {
        return $name;
    }

    return trim((string) ($user['email'] ?? 'User'));
}

function user_avatar_initials(array $user): string
{
    $parts = [];
    foreach (['first_name', 'last_name'] as $field) {
        $value = trim((string) ($user[$field] ?? ''));
        if ($value !== '') {
            $parts[] = mb_strtoupper(mb_substr($value, 0, 1));
        }
    }

    if (empty($parts)) {
        $name = user_avatar_display_name($user);
        foreach (preg_split('/\s+/', $name) ?: [] as $part) {
            $part = trim((string) $part);
            if ($part !== '') {
                $parts[] = mb_strtoupper(mb_substr($part, 0, 1));
            }
            if (count($parts) >= 2) {
                break;
            }
        }
    }

    if (empty($parts) && !empty($user['email'])) {
        $parts[] = mb_strtoupper(mb_substr((string) $user['email'], 0, 1));
    }

    return implode('', array_slice($parts ?: ['?'], 0, 2));
}

function user_avatar_tone_class(array $user): string
{
    $seed = user_avatar_display_name($user) . '|' . (string) ($user['email'] ?? '');
    return 'user-avatar--tone-' . (abs(crc32($seed)) % 12);
}

function render_user_avatar(array $user, string $size = 'md', string $class = '', array $options = []): string
{
    $size = in_array($size, ['xs', 'sm', 'md', 'lg', 'edit', 'xl'], true) ? $size : 'md';
    $name = user_avatar_display_name($user);
    $initials = user_avatar_initials($user);
    $classes = trim('user-avatar user-avatar--' . $size . ' ' . user_avatar_tone_class($user) . ' ' . $class);
    $title = !empty($options['title']) ? ' title="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"' : '';
    $aria = array_key_exists('aria_hidden', $options) && !$options['aria_hidden'] ? '' : ' aria-hidden="true"';

    $html = '<span class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '"' . $title . $aria . '>';
    $html .= '<span class="user-avatar__initials">' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</span>';

    $avatar = trim((string) ($user['avatar'] ?? ''));
    if ($avatar !== '' && (!function_exists('is_safe_avatar_url') || is_safe_avatar_url($avatar))) {
        $src = function_exists('upload_url') ? upload_url($avatar) : $avatar;
        if ($src !== '') {
            $html .= '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="" class="user-avatar__image" loading="lazy" decoding="async" onerror="this.hidden=true;this.classList.add(\'is-hidden\');this.removeAttribute(\'src\');">';
        }
    }

    $html .= '</span>';
    return $html;
}


/**
 * Get organization IDs for a user (works for both agents and regular users)
 * Checks permissions.organization_ids first, then falls back to user's organization_id
 */
function get_user_organization_ids($user_id)
{
    $user = get_user($user_id);
    return $user ? user_organization_ids_from_user($user) : [];
}

/** Include permission-based memberships and the primary organization. */
function user_organization_ids_from_user(array $user): array
{
    $permissions = user_permissions_from_user($user);
    $org_ids = get_permissions_organization_ids($permissions);

    // Always include primary organization_id as fallback/source of truth.
    if (!empty($user['organization_id'])) {
        $org_ids[] = (int) $user['organization_id'];
    }

    return normalize_organization_ids($org_ids);
}
