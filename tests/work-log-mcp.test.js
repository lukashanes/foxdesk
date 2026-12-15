'use strict';
const assert = require('node:assert/strict');
process.env.FOXDESK_BASE_URL = 'https://example.test';
process.env.FOXDESK_API_TOKEN = 'local-placeholder';
process.env.FOXDESK_AGENT_CONFIRM_WRITES = '1';
const sent = [];
global.fetch = async (url, opts) => {
  sent.push({action: new URL(url).searchParams.get('action'), data: JSON.parse(opts.body)});
  return {ok: true, text: async () => '{}'};
};
const {TOOL_HANDLERS: tools} = require('../examples/agent-api/mcp-server.js');
(async () => {
  const item = {client:'Ateliér Javor', content:'Kontrola formuláře', worked_on:'2026-12-01', duration_minutes:45};
  await tools.foxdesk_plan_work_log(item);
  assert.deepEqual(sent[0], {action:'agent-plan-work-log',data:item});
  assert.throws(() => tools.foxdesk_plan_work_log({...item,is_internal:true}));
  const full = {structure:'one_ticket',allocation_basis:'actual',total_minutes:45,tickets:[]};
  await tools.foxdesk_plan_work_log(full);
  assert.deepEqual(sent[1].data,full);
  await assert.rejects(() => tools.foxdesk_apply_work_log_plan({plan:{},plan_hash:'local'}));
  assert.equal(sent.length,2);
  console.log('MCP compact, full and confirmation checks passed');
})().catch(err => {console.error(err.message); process.exitCode = 1;});
