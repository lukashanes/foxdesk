<p align="center">
  <img src="assets/img/logo.png" width="76" height="76" alt="FoxDesk logo">
</p>

<h1 align="center">FoxDesk</h1>

<p align="center"><strong>Client requests, recorded work, and clear reports on your own server.</strong></p>

<p align="center">
  Open-source help desk and time tracking for freelancers, agencies, and service teams.
</p>

<p align="center">
  <a href="https://github.com/lukashanes/foxdesk/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/lukashanes/foxdesk?display_name=tag&sort=semver&style=flat-square&color=2b59eb"></a>
  <a href="https://github.com/lukashanes/foxdesk/actions/workflows/tests.yml"><img alt="Tests" src="https://img.shields.io/github/actions/workflow/status/lukashanes/foxdesk/tests.yml?branch=main&style=flat-square&label=tests"></a>
  <a href="LICENSE.md"><img alt="AGPL-3.0 license" src="https://img.shields.io/github/license/lukashanes/foxdesk?style=flat-square"></a>
  <img alt="PHP 8.1 or newer" src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white">
  <img alt="24 application languages" src="https://img.shields.io/badge/languages-24-159E72?style=flat-square">
</p>

<p align="center">
  <a href="https://foxdesk.net/getting-started/introduction/">Documentation</a> ·
  <a href="https://github.com/lukashanes/foxdesk/releases/latest">Download</a> ·
  <a href="https://github.com/lukashanes/foxdesk/discussions">Discussions</a> ·
  <a href="https://foxdesk.net/comparison/">FoxDesk Cloud</a>
</p>

[![FoxDesk self-hosted dashboard with client work and recorded time](docs/screenshots/dashboard-light.png)](docs/screenshots/dashboard-light.png)

FoxDesk keeps the request, its owner, the work performed, and the client report in one record. A client can write by email or through the portal. Your team assigns the ticket, records time beside the work, and shares a report without rebuilding the month from inboxes and spreadsheets.

It runs on ordinary PHP hosting, a VPS, or Docker. There is no per-agent fee, no hosted dependency, and no requirement to send client data to FoxDesk Cloud.

## The workflow

| 1. Receive | 2. Take ownership | 3. Record work | 4. Report |
| --- | --- | --- | --- |
| Turn portal and email requests into tickets with their full context. | Assign an owner, priority, due date, status, and client organization. | Use a timer or an exact manual entry. Keep every note beside the ticket. | Review real time, rates, and completed work before sharing or exporting. |

## Choose how to run FoxDesk

| Self-hosted | FoxDesk Cloud |
| --- | --- |
| The edition in this repository. Install it on your infrastructure and keep operational control. | The managed service for teams that do not want to install, update, back up, or operate FoxDesk. |
| AGPL-3.0. PHP 8.1+ with MySQL or MariaDB, or the included Docker Compose setup. | Hosted separately at [foxdesk.net](https://foxdesk.net/comparison/?utm_source=github.com&utm_medium=referral&utm_campaign=foxdesk_open_source). |
| Includes tickets, clients, time tracking, reports, email integration, API access, updates, and all 24 locale catalogs. | Adds managed hosting, tenant lifecycle, subscriptions, backups, and Cloud operations. Those modules are not part of this repository. |

## Install in a few minutes

### With Docker Compose and the prebuilt image

Every release is published as an image for amd64 and arm64: `ghcr.io/lukashanes/foxdesk:<version>`. Nothing is built on your machine.

```bash
git clone https://github.com/lukashanes/foxdesk.git
cd foxdesk
cp .env.example .env          # set DB_PASSWORD and DB_ROOT_PASSWORD
echo "FOXDESK_IMAGE=ghcr.io/lukashanes/foxdesk:0.3.159" >> .env
docker compose pull app cron
docker compose up -d --no-build
```

Open `http://localhost:8080/install.php` and use `db` as the database host with the credentials from `.env`. Use the newest version from [Releases](https://github.com/lukashanes/foxdesk/releases) and pin it instead of `latest`, so a restart never changes the release unexpectedly.

The stack includes PHP 8.2 with Apache, MariaDB 11, a scheduler container for background tasks, and persistent volumes for configuration, uploads, and backups. Backups, upgrades, and HTTPS proxy examples are in the [Docker guide](docs/DOCKER.md).

### With Docker Compose, built from source

Skip the `FOXDESK_IMAGE`, `pull` and `--no-build` lines above and build the image locally instead:

```bash
docker compose up -d --build
```

### On PHP hosting or a VPS

1. [Download the latest release](https://github.com/lukashanes/foxdesk/releases/latest) and extract it on the server.
2. Create an empty MySQL or MariaDB database.
3. Open `https://your-domain.example/install.php`, enter the database credentials, and complete the installer. It creates the tables and writes `config.php`.
4. Delete `install.php`, sign in, and create the first client organization.

| Requirement | Minimum |
| --- | --- |
| PHP | 8.1 |
| Database | MySQL 5.7+ or MariaDB 10.2+ |
| PHP extensions | `pdo_mysql`, `mbstring`, `json`, `openssl`, `zip` |
| Initial disk space | 50 MB plus uploaded files and backups |

The detailed guide covers [shared hosting, VPS, Nginx, Docker, scheduled tasks, email, upgrades, and recovery](INSTALL.md).

## See the product

### A populated ticket queue

[![FoxDesk ticket queue with multiple clients, owners, priorities, due dates, and recorded time](docs/screenshots/tickets-light.png)](docs/screenshots/tickets-light.png)

### Work and time in the same client context

[![FoxDesk ticket detail with client messages, internal notes, ownership, and work logs](docs/screenshots/ticket-detail-light.png)](docs/screenshots/ticket-detail-light.png)

### Real time before the report is shared

[![FoxDesk time report with five clients, four agents, and detailed work logs](docs/screenshots/reports-light.png)](docs/screenshots/reports-light.png)

### Client organizations with their own rates and work history

[![FoxDesk client organizations with rates and recorded time](docs/screenshots/clients-light.png)](docs/screenshots/clients-light.png)

### The same ticket remains usable on mobile

<p align="center">
  <a href="docs/screenshots/ticket-detail-mobile-light.png"><img src="docs/screenshots/ticket-detail-mobile-light.png" width="390" alt="FoxDesk mobile ticket detail"></a>
</p>

Dark-mode versions and the reproducible screenshot workflow are in [docs/screenshots](docs/screenshots).

## What is included

### Client requests and ownership

- Email-to-ticket through IMAP or Microsoft 365 OAuth2
- Portal requests, public replies, internal notes, attachments, and secure share links
- Custom statuses, priorities, ticket types, tags, assignees, and due dates
- List and board views, bulk actions, full-text search, and edit history
- Separate company and contact records with client-specific access

### Recorded work and client reports

- Start, pause, resume, and stop timers from the ticket or global sidebar
- Exact manual entries, billable or internal work, and optional rounding
- Cost rates per user, billing rates per client, and ticket-level overrides
- Report review by client, agent, tag, and period
- Shareable client reports plus CSV and print export
- Scheduled weekly, monthly, quarterly, or custom recurring tickets

### Email, access, and operations

- Microsoft 365 and Outlook OAuth2 for inbound and outbound mail
- IMAP intake, SMTP delivery, ticket attachments, CC, and BCC
- Admin, agent, and client roles with organization-scoped access
- TOTP two-factor authentication and backup codes
- Automatic backups before updates, recovery mode, and health checks
- Pseudo-cron fallback for shared hosting plus optional system cron

### Languages and devices

- 24 application locale catalogs from one shared registry
- All 24 locales are selectable in the application; translation maturity varies by locale
- Right-to-left layouts for Arabic, Hebrew, Persian, and Urdu
- CJK-aware input handling for Chinese, Japanese, and Korean
- Responsive interface, dark mode, and installable PWA

## Connect coding agents and automations

FoxDesk exposes scoped bearer-token endpoints for ticket lookup and creation, status changes, comments, and time entries. A connected coding agent can report completed work to the correct client ticket instead of leaving the useful result inside a closed thread.

The repository includes:

- [Agent API quick start](docs/AGENT_API_QUICKSTART.md)
- [MCP server setup for Codex, Claude Code, Cursor, and compatible clients](docs/AGENT_MCP_SERVER.md)
- [Example MCP implementation](examples/agent-api/README.md)
- [Permission and operating guidance](docs/AGENT_API_CONTROL.md)

Tokens inherit the creating user's permissions and can be limited by capability. Do not paste production tokens into prompts, issues, or logs.

Calls use `index.php?page=api&action=agent-*`. Load `agent-docs`, then `agent-me`, at the start of an integration session, and send an `Idempotency-Key` header on write requests. Tokens are created in **Settings > Team & access > AI agents** (managed agents) or **Settings > API access** or **Profile > API access** (personal work-log keys or custom scopes).

## Releases and updates

FoxDesk 0.3.159 (December 30, 2026) is a security release. All installations should update. Text written by customers is escaped more strictly on the ticket page and in notifications, a new email address in the profile takes effect only after its owner confirms it, agents limited to some clients look up only those clients and their people, files of a deleted comment stay with the team, and update packages are accepted only from the project's GitHub releases.

FoxDesk 0.3.158 (December 23, 2026) limits what strangers can cause. Automatic replies to incoming e-mail have a daily limit while every message is still saved, attachments from unconfirmed senders are refused, public pages have stricter limits, and images that were never saved and old technical logs are removed. Agents and clients see ticket status and dates in the list again.

FoxDesk 0.3.157 (December 23, 2026) is a security release. All installations should update. It limits images and files to the people who can open their ticket, keeps form contents out of the logs, ends other sessions and API keys after a password change and applies required two-factor authentication to the API.

FoxDesk 0.3.156 (December 15, 2026) adds a monthly review and share link to the client record, simplifies agent work logs and keeps optional fields out of the way on phones and desktops.

FoxDesk 0.3.155 (December 10, 2026) redesigns the Reports page and the client report, which now reads as one document and prints on A4, lowers the corner radius across the app and writes durations as "1 h 20 min". 0.3.154 (December 8, 2026) was a security release: the cleaner for formatted text in ticket descriptions, comments and shared reports let active content through, so a person able to create a ticket or e-mail the helpdesk could run script in the browser of whoever opened it. All installations should update. 0.3.153 fixed time windows when PHP and the database run in different time zones (password reset, share links, dashboard, notifications and the API rate limit), kept exact work-log times and added agent-update-work-entry. 0.3.152 brought the flight deck interface: a new dashboard, a redesigned ticket list, a consolidated ticket workspace, an icon rail sidebar and a bottom navigation on phones.

The [latest release page](https://github.com/lukashanes/foxdesk/releases/latest) always shows the current version, its changelog, and its download assets. Earlier versions are listed under [GitHub Releases](https://github.com/lukashanes/foxdesk/releases).

Use the in-app updater or download the release assets. Every release includes upgrade notes, rollback guidance, a manifest, and SHA-256 evidence. Docker installations use the same in-app updater; see [Updating FoxDesk](docs/DOCKER.md#updating-foxdesk) in the Docker guide.

## Development

FoxDesk uses PHP without a backend framework, MySQL or MariaDB, Alpine.js, Tailwind CSS, and a custom token-based UI system.

```text
index.php              Entry point and router
includes/              Authentication, data access, API, email, and shared modules
includes/components/   Reusable interface components
pages/                 Page controllers and views
assets/js/             Browser modules
locales/catalogs/      Translation source catalogs
bin/                   Maintenance, localization, build, and audit tools
tests/                 PHP contracts and Playwright workflows
```

Install JavaScript test dependencies with `npm ci`. The most important repository checks are:

```bash
npm run test:i18n
npm run test:shared-behavior
npm run test:core-parity
npm run test:security-boundary
```

See [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request. Questions and installation help belong in [GitHub Discussions](https://github.com/lukashanes/foxdesk/discussions). Reproducible bugs belong in [GitHub Issues](https://github.com/lukashanes/foxdesk/issues).

## Repository scope

This repository is the public self-hosted PHP FoxDesk release channel. Contributions should improve self-hosted installation, security, local email, ticket and reporting workflows, API integrations, translations, updates, or recovery.

FoxDesk Cloud billing, subscription trials, tenant lifecycle, managed storage, operator administration, and platform deployment are commercial service modules maintained in the private FoxDesk SaaS repository. They are intentionally not published here; the self-hosted side keeps only the one-way self-hosted to SaaS migration bridge. The self-hosted reporting rates in this repository are client-work features, not FoxDesk subscription billing.

## Security

Please do not disclose vulnerabilities in public issues. Use [GitHub private vulnerability reporting](https://github.com/lukashanes/foxdesk/security/advisories/new) and follow [SECURITY.md](SECURITY.md).

## License

FoxDesk self-hosted is licensed under the [GNU Affero General Public License v3.0](LICENSE.md).

Created by [Lukas Hanes](https://lukashanes.com) and [AENZE](https://aenze.com/work/foxdesk/).
