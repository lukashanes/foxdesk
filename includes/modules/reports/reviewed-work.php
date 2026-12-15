<?php
/** A monthly client copy contains only reviewed text, calendar days and minutes.
 * Existing configurable reports keep their original live/locked behavior. */
require_once __DIR__ . '/work-day.php';

function reviewed_month(string $month): array
{
    if (!preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)) {
        throw new InvalidArgumentException('Invalid month');
    }
    return [$month . '-01', (new DateTimeImmutable($month . '-01'))->format('Y-m-t')];
}

function reviewed_rows(array $entries, array &$omitted = []): array
{
    $rows = [];
    foreach ($entries as $entry) {
        // Never substitute a private time summary or a ticket title for a missing reply.
        $text = isset($entry['comment_is_internal']) && (int) $entry['comment_is_internal'] === 0
            ? trim(report_entry_comment_text($entry, true)) : '';
        $reason = match (true) {
            empty($entry['ended_at']) => 'In progress',
            !empty($entry['comment_is_internal']) => 'Internal note',
            empty($entry['is_billable']) => 'Non-billable',
            (int) $entry['duration_minutes'] <= 0 => '0 min',
            $text === '' => 'No public comment was added for this time entry.',
            default => null,
        };
        if ($reason !== null) {
            $omitted[$reason] = ($omitted[$reason] ?? 0) + 1;
        } else {
            $rows[] = ['day' => $entry['day'], 'text' => $text, 'minutes' => (int) $entry['duration_minutes']];
        }
    }
    return $rows;
}

function reviewed_entries(int $client, string $from, string $to): array
{
    $day = report_work_day_sql('te');
    $params = [$client, $from, $to];
    $scope = '';
    if (function_exists('current_tenant_id')) {
        $scope = ' AND t.tenant_id = ? AND te.tenant_id = t.tenant_id';
        $params[] = current_tenant_id();
    }
    $join = $scope === '' ? '' : ' AND c.tenant_id = t.tenant_id';
    return db_fetch_all("SELECT {$day} AS day, te.duration_minutes, te.is_billable, te.ended_at,
        CASE WHEN c.is_internal = 0 THEN c.content ELSE NULL END AS comment_content, c.is_internal AS comment_is_internal
        FROM ticket_time_entries te JOIN tickets t ON t.id = te.ticket_id
        LEFT JOIN comments c ON c.id = te.comment_id AND c.ticket_id = t.id {$join}
        WHERE t.organization_id = ? AND {$day} BETWEEN ? AND ? {$scope}
        ORDER BY day, te.started_at, te.id", $params);
}

function reviewed_selection(array $rows, string $selection): array
{
    if ($selection === 'all') {
        return $rows;
    }
    $ids = json_decode($selection, true, 3, JSON_THROW_ON_ERROR);
    if (!is_array($ids) || !array_is_list($ids) || !$ids) {
        throw new InvalidArgumentException('Missing selection');
    }
    $keep = [];
    foreach ($ids as $i) {
        if (!is_int($i) || !isset($rows[$i]) || isset($keep[$i])) {
            throw new InvalidArgumentException('Invalid row');
        }
        $keep[$i] = true;
    }
    return array_values(array_intersect_key($rows, $keep));
}

function reviewed_decode(array $template): ?array
{
    $copy = json_decode((string) ($template['reviewed_work'] ?? ''), true);
    if (!is_array($copy) || ($copy['version'] ?? null) !== 1 || empty($copy['rows'])
        || !is_array($copy['rows']) || !is_string($copy['client'] ?? null)
        || ($copy['from'] ?? null) !== $template['date_from'] || ($copy['to'] ?? null) !== $template['date_to']) {
        return null;
    }
    foreach ($copy['rows'] as $row) {
        if (!is_string($row['day'] ?? null) || !is_string($row['text'] ?? null)
            || !is_int($row['minutes'] ?? null) || $row['minutes'] <= 0) {
            return null;
        }
    }
    return $copy;
}

function reviewed_active_share(array $template): ?array
{
    if (!empty($template['is_archived']) || !empty($template['is_draft'])
        || (!empty($template['expires_at']) && strtotime($template['expires_at']) <= time())) {
        return null;
    }
    $share = get_active_report_template_share((int) $template['id']);
    return !empty($share['token']) && is_report_share_active($share) ? $share : null;
}

function reviewed_publish(int $organization, array $copy): int
{
    $db = get_db();
    $payload = json_encode($copy, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $params = [$organization];
    $scope = '';
    if (function_exists('current_tenant_id')) {
        $scope = ' AND tenant_id = ?';
        $params[] = current_tenant_id();
    }
    $db->beginTransaction();
    try {
        // Serialize double submissions even from two browser sessions.
        $client = db_fetch_one('SELECT name FROM organizations WHERE id = ? AND is_active = 1' . $scope . ' FOR UPDATE', $params);
        if (!$client || $client['name'] !== $copy['client']) {
            throw new RuntimeException('Client changed');
        }
        $existing = db_fetch_one('SELECT id, expires_at, reviewed_work FROM report_templates
            WHERE organization_id = ?' . $scope . ' AND date_from = ? AND date_to = ? AND report_language = ?
            AND is_archived = 0 AND is_draft = 0 AND reviewed_work IS NOT NULL ORDER BY id DESC LIMIT 1',
            array_merge($params, [$copy['from'], $copy['to'], $copy['lang']]));
        if ($existing && $existing['reviewed_work'] === $payload && reviewed_active_share($existing)) {
            $db->commit();
            return (int) $existing['id'];
        }
        $user = (int) current_user()['id'];
        $id = (int) db_insert('report_templates', [
            'uuid' => generate_uuid(), 'organization_id' => $organization, 'created_by_user_id' => $user,
            'title' => t('Work log') . ' · ' . substr($copy['from'], 0, 7), 'report_language' => $copy['lang'],
            'date_from' => $copy['from'], 'date_to' => $copy['to'], 'reviewed_work' => $payload,
            'is_draft' => 0, 'show_financials' => 0, 'show_team_attribution' => 0, 'rounding_minutes' => 0,
        ]);
        if (!$id || (get_report_template($id)['reviewed_work'] ?? null) !== $payload) {
            throw new RuntimeException('Incomplete report');
        }
        $expiry = function_exists('report_share_default_expires_at')
            ? report_share_default_expires_at() : date('Y-m-d 23:59:59', strtotime('+90 days'));
        $share = create_report_template_share_record($id, $organization, $user, $expiry);
        if (empty($share['id']) || empty($share['token'])) {
            throw new RuntimeException('Missing link');
        }
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
