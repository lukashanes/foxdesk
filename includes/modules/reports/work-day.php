<?php
// The internal interval may cross midnight. For duration-only work the
// approved calendar day is authoritative, even on rows written before this fix.
function report_work_day_sql(string $alias): string
{
    $fallback = "DATE({$alias}.started_at)";
    if (!function_exists('column_exists') || !column_exists('ticket_time_entries', 'worked_on')) {
        return $fallback;
    }
    $known = column_exists('ticket_time_entries', 'has_clock_times')
        ? "{$alias}.has_clock_times = 1" : '0 = 1';
    return "CASE WHEN {$known} THEN {$fallback} ELSE COALESCE({$alias}.worked_on, {$fallback}) END";
}

function report_work_day(array $row): string
{
    if (empty($row['has_clock_times']) && !empty($row['worked_on'])) {
        return (string) $row['worked_on'];
    }
    return substr((string) ($row['entry_date'] ?? $row['started_at'] ?? ''), 0, 10);
}
