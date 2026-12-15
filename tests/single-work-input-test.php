<?php
require dirname(__DIR__) . '/includes/modules/agent/work-log-planner.php';
function get_organizations() { return $GLOBALS['orgs']; }
function can_user_use_organization($id, $user) { return $id !== 99; }
function api_token_has_scope($scope) { return $GLOBALS['allowed']; }
$user = ['id'=>7, 'tenant_id'=>3];
$orgs = [['id'=>99,'name'=>'Hidden'], ['id'=>8,'name'=>'Javor']];
$is_api_token_auth = true;
$allowed = true;
$input = ['client'=>'Javor','content'=>'Kontrola formuláře','worked_on'=>'2026-12-01','duration_minutes'=>45];
$normalize = fn($data) => foxdesk_agent_normalize_work_log_plan($data, $user);
$plan = $normalize($input);
$ticket = foxdesk_agent_work_log_preview($plan)['tickets'][0];
$entry = $ticket['entries'][0];
if ($ticket['client'] !== 'Javor' || $ticket['organization_id'] !== 8 || $entry['time_precision'] !== 'duration_only'
    || $entry['started_at'] !== null || !$entry['is_billable'] || $entry['is_internal'] || $plan['total_minutes'] !== 45) {
    throw new LogicException('Invalid single work preview');
}
$reject = function($patch) use ($normalize, $input) {
    try { $normalize($patch + $input); } catch (InvalidArgumentException $e) { return; }
    throw new LogicException('Invalid short input accepted');
};
foreach ([['duration_minutes'=>0],['duration_minutes'=>1.5],['worked_on'=>'2026-02-31'],
    ['client'=>'Jav'],['client'=>'Hidden'],['tickets'=>[]],['is_internal'=>true]] as $bad) $reject($bad);
$allowed = false;
$reject([]);
$allowed = true;
$orgs[] = ['id'=>9,'name'=>'Javor'];
$reject([]);
echo "Single work preview passed\n";
