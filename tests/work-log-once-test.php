<?php
define('SECRET_KEY', 'local-work-log-test');
require dirname(__DIR__) . '/includes/modules/agent/work-log-planner.php';
$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE agent_plan_receipts (plan_hash TEXT PRIMARY KEY, tenant_id INTEGER, user_id INTEGER, expires_at TEXT, response_json TEXT)');
$db->exec('CREATE TABLE entries (id INTEGER PRIMARY KEY, minutes INTEGER)');
function get_db() { return $GLOBALS['db']; }
function db_begin_owned($db) { return !$db->inTransaction() && $db->beginTransaction(); }
function db_commit_owned($own,$db) { if ($own) $db->commit(); }
function db_rollback_owned($own,$db) { if ($own) $db->rollBack(); }
function get_user($id) { return ['id'=>$id]; }
function can_user_create_ticket_for() { return true; }
function create_ticket() { static $id=0; return ++$id; }
function add_comment() { return 1; }
function ticket_time_date_anchor($day,$minutes) { return ['started_at'=>$day.' 11:15:00','ended_at'=>$day.' 12:00:00']; }
function add_manual_time_entry($id,$uid,$data) {
    get_db()->prepare('INSERT INTO entries(minutes) VALUES (?)')->execute([$data['duration_minutes']]);
    if (!empty($GLOBALS['fail'])) throw new RuntimeException('fixture rollback');
    return (int) get_db()->lastInsertId();
}
function db_fetch_one($sql,$params=[]) {
    if (str_contains($sql,'FROM tickets')) return ['id'=>$params[0],'hash'=>'test'];
    if (str_contains($sql,'unique_linked')) return ['total'=>1,'linked'=>1,'unique_linked'=>1];
    throw new Exception($sql);
}
function api_agent_ticket_url() { return 'about:blank'; }
$user=['id'=>12,'tenant_id'=>7];
$input=['structure'=>'one_ticket','allocation_basis'=>'approved_total','total_minutes'=>45,
    'tickets'=>[['title'=>'Form','description'=>'Order form','entries'=>[['worked_on'=>'2026-12-15',
    'content'=>'Form check','duration_minutes'=>45,'time_precision'=>'allocated']]]]];
$plan=foxdesk_agent_normalize_work_log_plan($input,$user);
$apply=static fn($p)=>foxdesk_agent_apply_work_log_plan_data($p,foxdesk_agent_plan_signature($p,$user),$user);
$fail=true;
try { $apply($plan); throw new LogicException('Expected rollback'); }
catch (RuntimeException $e) { if ($e->getMessage()!=='fixture rollback') throw $e; }
$fail=false;
$db->beginTransaction();
$a=$apply($plan);
if (!$db->inTransaction()) throw new LogicException('Outer transaction lost');
$db->commit();
$b=$apply($plan);
if ($a!==$b || (int)$db->query('SELECT SUM(minutes) FROM entries')->fetchColumn()!==45) throw new LogicException('Duplicate plan');
$next=foxdesk_agent_normalize_work_log_plan($input,$user);
$apply($next);
if ((int)$db->query('SELECT SUM(minutes) FROM entries')->fetchColumn()!==90) throw new LogicException('New plan lost');
echo "Work log rollback, replay, ownership and fresh approval passed\n";
