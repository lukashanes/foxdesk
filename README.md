# FoxDesk

FoxDesk is a self-hosted, open-source help desk with built-in time tracking and
client reports. Freelancers, agencies, and service teams can receive a request,
assign it, record the work, and share a report from the same workspace.

[Installation](INSTALL.md) · [Docker Compose](docs/DOCKER.md) ·
[Configuration](docs/CONFIGURATION.md) · [User manual](MANUAL.md) ·
[Releases](https://github.com/lukashanes/foxdesk/releases)

[![FoxDesk dashboard showing open tickets, recorded time, and recent activity](docs/screenshots/dashboard-light.png)](docs/screenshots/dashboard-light.png)

## What you can do

- **Handle requests.** Accept tickets from the client portal or by email. Assign
  an owner, priority, status, and due date. Keep public replies, internal notes,
  and attachments on the same ticket.
- **Track time.** Use timers or enter exact start and end times manually. Mark
  entries as billable or internal and set billing rates for client work.
- **Report to clients.** Review work by client, agent, tag, or date range. Share
  reports by link, export CSV, or print a report.
- **Set up your team.** Give admins, agents, and clients separate permissions.
  Configure ticket workflows, recurring tickets, and two-factor authentication.
- **Connect mail and automations.** Use SMTP and IMAP or Microsoft 365 with
  OAuth2. Integrate other tools with the scoped [Agent API](docs/AGENT_API_QUICKSTART.md)
  or the [MCP server](docs/AGENT_MCP_SERVER.md).

## Quick start with Docker Compose

Install Docker with the Compose plugin (`docker compose`) and Git. The stack
runs PHP 8.2 on Apache, MariaDB 11, and a separate scheduler. The release image
supports Linux amd64 and arm64.

```bash
git clone --branch v0.3.153 --depth 1 https://github.com/lukashanes/foxdesk.git
cd foxdesk
cp .env.example .env
```

In `.env`, set `DB_PASSWORD` and `DB_ROOT_PASSWORD` to different strong
passwords, then set `FOXDESK_IMAGE=ghcr.io/lukashanes/foxdesk:0.3.153`.
Use matching release and image versions when choosing a different release.

```bash
docker compose config --quiet
docker compose pull app cron db
docker compose up -d --no-build
docker compose ps
```

When `app` and `db` are healthy, open
[http://127.0.0.1:8080/install.php](http://127.0.0.1:8080/install.php).
Enter database host `db`, port `3306`, and the values of `DB_NAME`,
`DB_USER`, and `DB_PASSWORD` from `.env`. Create the admin account in the
second step, then sign in. The [Docker guide](docs/DOCKER.md) also covers
building from source and setting up HTTPS.

## Requirements for PHP hosting

- PHP 8.1 or later with `pdo_mysql`, `mbstring`, `json`, `openssl`, and `zip`.
- MySQL 5.7 or later, or MariaDB 10.2 or later, with an empty database and a
  dedicated database user for a fresh install.
- A web server with HTTPS and writable paths for configuration during setup,
  uploads, storage, and backups.

Follow the [PHP installation guide](INSTALL.md) for file permissions, web
server configuration, and scheduled tasks. The Docker image and stack
provide PHP, the web server, and the database.

## Screenshots

[Ticket queue](docs/screenshots/tickets-light.png) ·
[Ticket with work log](docs/screenshots/ticket-detail-light.png) ·
[Time reports](docs/screenshots/reports-light.png) ·
[Client directory](docs/screenshots/clients-light.png)

<a href="docs/screenshots/ticket-detail-mobile-light.png"><img src="docs/screenshots/ticket-detail-mobile-light.png" width="390" alt="FoxDesk ticket detail on a 390-pixel phone viewport"></a>

The [screenshot gallery](docs/screenshots/README.md) includes dark-mode views.
All screens use fictional data.

## Updates and backups

Use **Settings > System > Updates** to apply a FoxDesk release or upload a
release update package. For Docker, you can also pin a newer release image.
Updating application files in the browser leaves the container image and its
PHP, Apache, and OS packages at their existing versions. See
[Updating FoxDesk](docs/DOCKER.md#updating-foxdesk).

The in-app updater creates a restore point for release files and attempts a
database dump. For a full recovery, also keep the deployment configuration,
uploads, and storage with a verified database backup. Store backups outside
the installation and test a restore. See
[Backups and restore](docs/DOCKER.md#backups-and-restore) for the Compose
commands and [the PHP backup checklist](INSTALL.md#backups-and-updates) for
other installations.

## Help and contributions

Use [GitHub Discussions](https://github.com/lukashanes/foxdesk/discussions)
for setup questions and [GitHub Issues](https://github.com/lukashanes/foxdesk/issues)
for reproducible bugs. Read the [contributor guide](CONTRIBUTING.md) before
submitting a change. The [security policy](SECURITY.md) explains how to
report vulnerabilities privately.

This is the public self-hosted PHP FoxDesk release channel. Managed hosting
and subscription features are maintained in the FoxDesk SaaS repository.
The self-hosted edition includes a
[one-way self-hosted to SaaS migration bridge](SELF_HOSTED_TO_SAAS_MIGRATION.md).

## License

FoxDesk is licensed under the
[GNU Affero General Public License, version 3](LICENSE.md) (AGPL-3.0).

Created by [Lukas Hanes](https://lukashanes.com) and [AENZE](https://aenze.com/work/foxdesk/).
