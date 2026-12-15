# FoxDesk MCP Server

FoxDesk includes a small stdio MCP server for local agents. It does not add a
new permission model. Every call still goes through the same scoped FoxDesk API
token, user role, organization visibility, idempotency, and audit logging.

## Start

Create a local env file first:

```bash
cp examples/agent-api/.env.example examples/agent-api/.env
```

Paste a token from **Profile → API access → Work log** into that file, then start the
server:

```bash
npm run agent:mcp
```

Use `FOXDESK_AGENT_ENV` when the secret lives somewhere else:

```bash
FOXDESK_AGENT_ENV=/secure/path/foxdesk.env node examples/agent-api/mcp-server.js
```

## MCP Client Config

Use absolute paths in real client configs:

```json
{
  "mcpServers": {
    "foxdesk": {
      "command": "node",
      "args": ["/absolute/path/to/examples/agent-api/mcp-server.js"],
      "env": {
        "FOXDESK_AGENT_ENV": "/absolute/path/to/examples/agent-api/.env"
      }
    }
  }
}
```

## Tools

- `foxdesk_agent_manifest` describes available tools, scopes, and safety rules.
- `foxdesk_agent_docs` loads the live API contract and current token capabilities.
- `foxdesk_list_tickets` reads visible tickets.
- `foxdesk_get_ticket` reads one ticket by id or hash.
- `foxdesk_create_ticket` creates a ticket.
- `foxdesk_add_comment` adds a public or internal comment.
- `foxdesk_add_work_entry` atomically adds a comment and its linked time entry.
- `foxdesk_add_work_entry` creates a work-only comment with its structured work
  date and duration.
- `foxdesk_plan_work_log` validates a complete multi-day plan and returns a
  signed preview without writing.
- `foxdesk_apply_work_log_plan` applies that unchanged plan only after the user
  explicitly approves the complete preview.
- `foxdesk_log_time` logs standalone time only when no comment belongs to the work.
- `foxdesk_prepare_report` prepares a report review.

## Scopes

- `tickets:read` for listing and reading tickets.
- `tickets:write` for creating tickets.
- `tickets:read` plus `comments:write` for comments.
- `tickets:read`, `comments:write`, and `time:write` for linked work entries.
- `tickets:read`, `tickets:write`, `comments:write`, and `time:write` for
  planning and applying multi-day work logs.
- `time:write` for standalone time entries.
- `reports:read` for report review.

401 means the key is missing or invalid. 403 means the key is valid but the
user or token scope cannot perform that action.

Never print `FOXDESK_API_TOKEN`. Rotate the key from **Profile → API access → Work log**
if it is exposed.

## Write Safety

Write tools do not execute unless the tool call includes `confirm:true`.
Use `dry_run:true` first to inspect the exact planned action and payload without
calling FoxDesk:

```json
{
  "title": "Printer issue",
  "description": "Office printer is offline.",
  "dry_run": true
}
```

Then repeat the call with `confirm:true` to execute it. Set
`FOXDESK_AGENT_DRY_RUN=1` to force all write tools into dry-run mode. Set
`FOXDESK_AGENT_CONFIRM_WRITES=0` only in a tightly controlled automation.

For multi-day work, collect the ticket structure, exact total minutes, work
dates, actual versus approved allocation, visibility, and billable state.
Show the complete `foxdesk_plan_work_log` preview, then pass its unchanged
`plan` and `plan_hash` to `foxdesk_apply_work_log_plan` with `confirm:true`.
Keep dates and durations out of ticket and comment prose unless the user
explicitly asks for them there.

## Verification

```bash
npm run test:agent-mcp
npm run test:agent-mcp-smoke
```

## One completed task

For a **new** task, call `foxdesk_plan_work_log` (HTTP action `agent-plan-work-log`) with just:

```json
{"client":"Ateliér Javor","content":"Checked the order form on mobile","worked_on":"2026-12-15","duration_minutes":45}
```

Use the exact active client name and a confirmed work date and duration. If the
name is missing or ambiguous, ask instead of guessing. Requires clients:read,
tickets:read, tickets:write, comments:write and time:write. The preview creates
no work. Show the client, day, client-facing result and billable minutes.
Only after explicit approval, pass the unchanged plan and plan_hash to
`foxdesk_apply_work_log_plan` with confirm=true and a stable idempotency_key.
Retry with the same plan and key. Never send a report as part of this step.
For an existing ticket use `foxdesk_add_work_entry`. Use the full plan format
for exact times, non-billable work or internal notes.
