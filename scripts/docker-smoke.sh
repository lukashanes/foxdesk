#!/usr/bin/env bash
# Usage: bash scripts/docker-smoke.sh [--config-only]
# Runs a fresh self-hosted installation with Docker Compose v2 (or newer).
set -euo pipefail

if (( $# > 1 )) || [[ ${1:-} != '' && ${1:-} != --config-only ]]; then
    echo 'Usage: bash scripts/docker-smoke.sh [--config-only]' >&2
    exit 2
fi

repo_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
work_dir=$(mktemp -d)
project="foxdesk-smoke-$$-$RANDOM-$RANDOM"
stack_started=0
image_built=0

cleanup() {
    local status=$?
    trap - EXIT
    trap '' INT TERM
    if (( stack_started )); then
        if (( status != 0 )); then
            "${compose[@]}" ps --all >&2 || true
            "${compose[@]}" logs --no-color --tail 100 app db >&2 || true
        fi
        "${compose[@]}" down --volumes || status=1
    fi
    if (( image_built )); then
        "${docker_cli[@]}" image rm "$FOXDESK_IMAGE" || status=1
    fi
    rm -f -- "$work_dir/compose.env" "$work_dir/cookies" "$work_dir/body" || status=1
    rmdir -- "$work_dir" || status=1
    exit "$status"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Public fixture values for this disposable database and installer account.
# An explicit env file keeps a developer's project .env out of the test.
export DB_NAME=foxdesk DB_USER=foxdesk
export DB_PASSWORD=TEST-foxdesk-db DB_ROOT_PASSWORD=TEST-foxdesk-root
export FOXDESK_IMAGE="foxdesk-selfhosted:$project"
export FOXDESK_HTTP_BIND=127.0.0.1 FOXDESK_HTTP_PORT=0
admin_password=TEST-foxdesk-admin
: > "$work_dir/compose.env"

unset DOCKER_HOST BUILDX_BUILDER
context=$(docker context show)
endpoint=$(docker context inspect "$context" --format '{{.Endpoints.docker.Host}}')
case "$endpoint" in
    unix://*|npipe://*) ;;
    *) echo 'Docker smoke test requires a local Docker context.' >&2; exit 1 ;;
esac

docker_cli=(docker --context "$context")
compose=("${docker_cli[@]}" compose --project-name "$project"
    --env-file "$work_dir/compose.env" --file "$repo_root/docker-compose.yml")

"${compose[@]}" config --quiet
echo 'Smoke Compose configuration is valid.'
if [[ ${1:-} == --config-only ]]; then
    exit 0
fi

"${docker_cli[@]}" info --format '{{.ServerVersion}}' >/dev/null
"${compose[@]}" build app
image_built=1
stack_started=1
# Starting app also starts db. The scheduler is outside this installation test.
"${compose[@]}" up --detach --no-build --wait --wait-timeout 180 app

binding=$("${compose[@]}" port app 80)
if [[ ! $binding =~ ^127\.0\.0\.1:[1-9][0-9]*$ ]]; then
    echo 'Expected Docker to publish the app on an assigned loopback port.' >&2
    exit 1
fi
base_url="http://$binding"
body="$work_dir/body"
cookies="$work_dir/cookies"

request() {
    local expected_status=$1 path=$2 status
    shift 2
    status=$(curl --disable --noproxy '*' --silent --show-error --max-time 30 \
        --output "$body" --write-out '%{http_code}' "$@" "$base_url$path")
    if [[ $status != "$expected_status" ]]; then
        echo "$path returned HTTP $status, expected $expected_status." >&2
        return 1
    fi
}

installer_token() {
    local token
    token=$(sed -n 's/.*name="csrf_token" value="\([a-f0-9]\{64\}\)".*/\1/p' "$body")
    if [[ ! $token =~ ^[a-f0-9]{64}$ ]]; then
        echo 'Installer did not return a CSRF token.' >&2
        return 1
    fi
    printf '%s\n' "$token"
}

echo 'Installing FoxDesk through the web installer.'
request 200 '/install.php' --cookie-jar "$cookies"
token=$(installer_token)
request 302 '/install.php' --cookie "$cookies" --cookie-jar "$cookies" \
    --data-urlencode "csrf_token=$token" --data-urlencode 'db_host=db' \
    --data-urlencode 'db_port=3306' --data-urlencode "db_name=$DB_NAME" \
    --data-urlencode "db_user=$DB_USER" --data-urlencode "db_pass=$DB_PASSWORD"

request 200 '/install.php?step=2' --cookie "$cookies" --cookie-jar "$cookies"
token=$(installer_token)
request 302 '/install.php?step=2' --cookie "$cookies" \
    --data-urlencode "csrf_token=$token" --data-urlencode 'app_name=FoxDesk Docker Smoke' \
    --data-urlencode 'admin_email=admin@example.test' --data-urlencode 'admin_name=TEST' \
    --data-urlencode 'admin_surname=Smoke' --data-urlencode "admin_pass=$admin_password" \
    --data-urlencode "admin_pass2=$admin_password"

request 200 '/index.php?page=login'
if ! grep -Fq 'name="email"' "$body" || ! grep -Fq 'name="password"' "$body"; then
    echo 'Login page did not contain the email and password fields.' >&2
    exit 1
fi
echo 'Login page returned HTTP 200 and the login form.'

request 200 '/index.php?page=health'
"${compose[@]}" exec -T app php -r '
    $health = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    if (($health["status"] ?? null) !== "ok" || ($health["db"] ?? null) !== true) {
        fwrite(STDERR, "Health endpoint did not report status=ok and db=true.\n");
        exit(1);
    }
' < "$body"
echo 'Health endpoint returned HTTP 200, status=ok and db=true.'
