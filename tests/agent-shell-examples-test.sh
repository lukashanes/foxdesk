#!/usr/bin/env sh
# Runs the agent example scripts for real against a local curl substitute.
# No network is used. Guards against awk/sh differences (mawk, gawk, busybox).
set -eu

ROOT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
WORK_DIR=$(mktemp -d)
trap 'rm -rf "$WORK_DIR"' EXIT INT TERM

cp "$ROOT_DIR"/examples/agent-api/*.sh "$WORK_DIR/"
mkdir "$WORK_DIR/bin"
cat > "$WORK_DIR/bin/curl" <<'CURL'
#!/usr/bin/env sh
while [ "$#" -gt 0 ]; do
  if [ "$1" = "--data" ]; then printf '%s' "$2" > "$CURL_OUT"; fi
  shift
done
CURL
chmod +x "$WORK_DIR/bin/curl"

export PATH="$WORK_DIR/bin:$PATH" CURL_OUT="$WORK_DIR/payload"
export FOXDESK_BASE_URL="http://foxdesk.invalid" FOXDESK_API_TOKEN="TEST-token"
export FOXDESK_TICKET_ID=7
TEXT='First "line" \ path
Second line'
ESCAPED='First \"line\" \\ path\nSecond line'

check() {
  name="$1"
  expected="$2"
  : > "$CURL_OUT"
  if ! errors=$(sh "$WORK_DIR/$name" 2>&1 >/dev/null) || [ -n "$errors" ]; then
    echo "$name failed: $errors" >&2
    exit 1
  fi
  actual=$(cat "$CURL_OUT")
  if [ "$actual" != "$expected" ]; then
    printf '%s sent an unexpected body.\nexpected: %s\nactual:   %s\n' "$name" "$expected" "$actual" >&2
    exit 1
  fi
}

FOXDESK_TICKET_TITLE='TEST "title"' FOXDESK_TICKET_DESCRIPTION="$TEXT"
export FOXDESK_TICKET_TITLE FOXDESK_TICKET_DESCRIPTION
check create-ticket.sh "{\"title\":\"TEST \\\"title\\\"\",\"description\":\"$ESCAPED\"}"

FOXDESK_COMMENT="$TEXT"; export FOXDESK_COMMENT
check add-comment.sh "{\"ticket_id\":7,\"content\":\"$ESCAPED\",\"is_internal\":0}"

FOXDESK_TIME_SUMMARY="$TEXT" FOXDESK_WORKED_ON=2026-01-02; export FOXDESK_TIME_SUMMARY FOXDESK_WORKED_ON
check log-time.sh "{\"ticket_id\":7,\"worked_on\":\"2026-01-02\",\"duration_minutes\":30,\"summary\":\"$ESCAPED\",\"is_billable\":1}"

FOXDESK_MANUAL_DATE=2026-01-02 FOXDESK_MANUAL_START_TIME=09:00 FOXDESK_MANUAL_END_TIME=09:30 FOXDESK_DURATION_MINUTES=30
export FOXDESK_MANUAL_DATE FOXDESK_MANUAL_START_TIME FOXDESK_MANUAL_END_TIME FOXDESK_DURATION_MINUTES
check comment-with-time.sh "{\"ticket_id\":7,\"content\":\"$ESCAPED\",\"is_internal\":0,\"skip_notification\":1,\"manual_date\":\"2026-01-02\",\"manual_start_time\":\"09:00\",\"manual_end_time\":\"09:30\",\"duration_minutes\":30,\"is_billable\":1}"

echo "Agent shell examples OK"
