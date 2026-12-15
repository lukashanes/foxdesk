<?php
require_once __DIR__ . '/../includes/modules/reports/report-totals.php';
require_once __DIR__ . '/../includes/modules/reports/reviewed-work.php';

function check_review(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

$one = ['day' => '2024-02-29', 'ended_at' => '2024-02-29 12:00:00', 'duration_minutes' => 33,
    'is_billable' => 1, 'comment_content' => '<p>Reviewed text</p>', 'comment_is_internal' => 0,
    'time_entry_summary' => 'private', 'ticket_title' => 'secret', 'billable_rate' => 999];
$entries = [$one];
foreach (['ended_at' => null, 'duration_minutes' => 0, 'is_billable' => 0, 'comment_content' => '<br>', 'comment_is_internal' => 1] as $k => $v) {
    $entries[] = [$k => $v] + $one;
}
$entries[] = ['comment_is_internal' => null] + $one;
$omitted = [];
$rows = reviewed_rows($entries, $omitted);
check_review(array_sum($omitted) === 6 && $omitted['Internal note'] === 1, 'Excluded row accounting');
check_review($rows === [['day' => $one['day'], 'text' => 'Reviewed text', 'minutes' => 33]], 'Allow only public work fields');
check_review(reviewed_month('2024-02') === ['2024-02-01', '2024-02-29'], 'Leap day');
check_review(reviewed_selection($rows, 'all') === $rows, 'No JavaScript');
check_review(reviewed_selection([[], $rows[0]], '[1]') === $rows, 'Subset');
foreach (['[]','[0,0]','[-1]','[1]','["0"]','null','x'] as $invalid) {
    try {
        reviewed_selection($rows, $invalid);
        throw new RuntimeException('Unexpected selection');
    } catch (InvalidArgumentException | JsonException $expected) {
    }
}
foreach (['2024-13', '2024-00', '2024-1', '2024-11-01'] as $month) {
    try {
        reviewed_month($month);
        throw new RuntimeException('Unexpected month');
    } catch (InvalidArgumentException $expected) {
    }
}
$template = ['date_from' => '2024-02-01', 'date_to' => '2024-02-29'];
$copy = ['version' => 1, 'client' => 'Oak', 'rows' => $rows, 'from' => $template['date_from'], 'to' => $template['date_to']];
$template['reviewed_work'] = json_encode($copy);
check_review(reviewed_decode($template) === $copy, 'Read back approved report');
check_review(reviewed_decode(['reviewed_work' => '{'] + $template) === null, 'Corrupt copies cannot become live reports');
check_review(reviewed_decode(['date_to' => '2024-03-01'] + $template) === null, 'Wrong period');
echo "Reviewed work contract passed\n";
