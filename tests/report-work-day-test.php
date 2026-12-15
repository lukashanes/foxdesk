<?php
require dirname(__DIR__) . '/includes/modules/reports/work-day.php';
require dirname(__DIR__) . '/includes/ticket-time-functions.php';
function column_exists($table,$field) { return true; }
$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE entries(started_at TEXT, worked_on TEXT, has_clock_times INT)');
$db->exec("INSERT INTO entries VALUES ('2026-11-30 23:00:00','2026-12-01',0),
    ('2026-12-31 23:15:00','2027-01-01',1),('2027-01-01 10:00:00',NULL,NULL)");
$actual = $db->query('SELECT te.*, ' . report_work_day_sql('te') . ' AS day FROM entries te')->fetchAll(PDO::FETCH_ASSOC);
$expected = ['2026-12-01','2026-12-31','2027-01-01'];
if (array_column($actual,'day') !== $expected || array_map('report_work_day',$actual) !== $expected) {
    throw new LogicException('Wrong report period');
}
foreach ([1, 45, 780, 1440] as $minutes) {
    $day = '2025-01-01';
    $anchor = ticket_time_date_anchor($day, $minutes);
    if (!str_starts_with($anchor['started_at'], $day)) throw new LogicException('Anchor crossed midnight');
}
// Exercise the actual report SELECT, including optional clock metadata.
require dirname(__DIR__) . '/includes/report-functions.php';
function schema_require(...$args) {}
function table_exists($table) { return $table !== 'comments'; }
function db_fetch_all($sql, $params) {
    $q = $GLOBALS['db']->prepare($sql);
    $q->execute($params);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
$db->exec('CREATE TABLE ticket_time_entries(id, ticket_id, user_id, started_at, ended_at, duration_minutes,
    is_billable, billable_rate, cost_rate, is_manual, has_clock_times, worked_on, summary)');
$db->exec('CREATE TABLE tickets(id INTEGER, organization_id INTEGER, hash, title, custom_billable_rate, tags, type)');
$db->exec('CREATE TABLE ticket_types(id, name)');
$db->exec('CREATE TABLE organizations(id, billable_rate)');
$db->exec('CREATE TABLE users(id, first_name, last_name, billable_rate, cost_rate)');
$db->exec('INSERT INTO tickets(id,organization_id) VALUES(5,7)');
$db->exec("INSERT INTO ticket_time_entries(id,ticket_id,started_at,ended_at,duration_minutes,has_clock_times,worked_on)
    VALUES(1,5,'2026-11-30 23:00:00','2026-12-01 12:00:00',780,0,'2026-12-01')");
foreach (['2026-11-30'=>0,'2026-12-01'=>1] as $day=>$count) {
    $rows = get_report_time_entries(['organization_id'=>7,'date_from'=>$day,'date_to'=>$day]);
    if (count($rows) !== $count || ($count && report_entry_clock_columns($rows[0]) !== ['known'=>false,'start'=>$day,'end'=>''])) {
        throw new LogicException('Legacy row shown in the wrong period or with guessed clock times.');
    }
}
echo "Report date, query and clock checks passed\n";
