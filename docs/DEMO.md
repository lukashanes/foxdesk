# FoxDesk public demo

## Run locally

Use the demo Compose project and its own database volume. Add four independent random values to the local untracked `.env`. Use at least 32 characters per value. The web and seed database passwords accept letters, digits, underscores and hyphens. Running `openssl rand -hex 32` once per value produces suitable values.

| Variable | Used by |
| --- | --- |
| `FOXDESK_DEMO_WEB_PASSWORD` | MariaDB and the read-only web account |
| `FOXDESK_DEMO_SEED_PASSWORD` | MariaDB and the reset worker |
| `FOXDESK_DEMO_ROOT_PASSWORD` | MariaDB initialization |
| `FOXDESK_DEMO_RATE_KEY` | Web process, to hash addresses in rate-limit files |

```sh
docker compose -f docker-compose.demo.yml up --build -d --wait
```

Open [the local demo](http://127.0.0.1:8095/). Set `FOXDESK_DEMO_PORT` to change the loopback port. Choose **Open as agent** to see the workspace, queue, comments and work log, or **Open as client** to see the client's own tickets and public replies.

The web waits for the first seed. The reset worker checks UTC every 30 seconds and starts a new day at 03:00 UTC, or catches up at startup. Within the day it publishes the same fixtures again every hour and adds the work done since, so the dashboard has activity of the current day and nothing from the future. The CLI can also refresh the demo on demand. IDs and existing content stay the same within a day. The screenshot script uses the same source fixtures.

```sh
docker compose -f docker-compose.demo.yml exec -T reset php bin/demo-seed.php
```

## Access and isolation

- `FOXDESK_DEMO_MODE=1` enables the PHP gate. The Apache demo configuration routes PHP through that gate before loading configuration or opening a session. Its separate static file allowlist serves only the application assets.
- The gate allows selected GET and HEAD routes, including browser search, timeline and notification reads. Only the two demo account choices and sign-out accept POST. Both require CSRF tokens and the POST limit is 8 KiB.
- Password sign-in and reset, remember-me, Microsoft OAuth, impersonation, token API, settings, user administration, migrations, upgrades, uploaded files, sharing links and ordinary cron are blocked. The demo hides the reply form, file inputs and edit controls (`assets/css/demo.css`); the gate still returns 403 for every write attempt.
- The web account `foxdesk_demo_web` has only `SELECT` in the dedicated `foxdesk_demo` schema. It has no INSERT, UPDATE, DELETE or schema permissions. Sessions use private files. Page views, notification reads and last-seen timestamps skip database writes. The reset worker alone has write access to the demo schema.
- PHP stops outbound mail, Graph, IMAP, update checks, web push, cloud migration requests and pseudo-cron before transport. The web PHP configuration also disables mail/socket transports and URL file access. The web, database and reset containers run on an internal network without internet access, and MariaDB has no published port. The `entry` container publishes the loopback port and only forwards requests to the web container.
- The app limits dynamic requests to 120 per minute per IP and 90 per minute per session. Login POSTs also have limits of 8 per minute per IP and 4 per minute per session. The IP counter keeps keyed hashes in bounded files outside the web root. Sessions and counters are temporary.

## Before exposing the demo publicly

1. Use a dedicated demo hostname and keep the origin bound to loopback. Keep the origin inaccessible from the public internet.
2. Set Cloudflare rate limiting to **20 requests per 10 seconds per IP** for the demo's dynamic routes. Cover the root and PHP requests and keep fingerprinted static assets outside that rule. Serve HTTPS and bypass edge caching for dynamic responses. The free Cloudflare plan cannot match a hostname in this rule, so on a zone that also serves another app set the per-visitor limit in the host proxy instead. One page makes about three dynamic requests.
3. Set `FOXDESK_DEMO_TRUST_HOST_PROXY=1` only when a reverse proxy on the host serves the demo. Make that proxy overwrite `X-Real-IP` with a single verified client IP, and overwrite `X-Forwarded-Proto` and `X-Forwarded-Host`. When taking the IP from Cloudflare, accept the Cloudflare client-IP header only on verified Cloudflare connections. Without this setting, `entry` replaces these headers itself. If the `10.87.95.0/28` network is taken on the host, set `FOXDESK_DEMO_NETWORK` to other first three octets.
4. Verify `X-Robots-Tag: noindex` at the proxy and confirm that the web and database containers cannot reach the internet. Use a separate database volume and credentials for the demo.

## Verify

```sh
php tests/demo-gate-contract-test.php
php tests/demo-outbound-contract-test.php
node node_modules/@playwright/test/cli.js test -c tests/e2e-demo/playwright.config.js
```

The Playwright suite uses the running local Compose project. Wait a minute between runs, because its sign-ins count towards the login limit. It checks both roles, client visibility, blocked writes from the UI and API, administration, CSRF, the POST limit, indexing headers, the 390 px view and repeated resets. It runs the reset CLI in the existing reset container.

Check the web account grants from inside the container.

```sh
docker compose -f docker-compose.demo.yml exec -T web sh -c 'MYSQL_PWD="$FOXDESK_DEMO_WEB_PASSWORD" mariadb -h db -u foxdesk_demo_web -e "SHOW GRANTS"'
```

Expect only global `USAGE` and `SELECT` on `foxdesk_demo.*`. Run the seed CLI twice and verify both log messages show the same snapshot date. Check the reset service logs after 03:00 UTC for the following date.
