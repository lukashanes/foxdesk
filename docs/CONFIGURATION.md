# Configure a self-hosted FoxDesk instance

Complete the [PHP installation](../INSTALL.md) or [Docker Compose
installation](DOCKER.md) before configuring the workspace.

## First configuration steps

Sign in as the administrator created by the installer. Use these sections
of **Settings** to set up the workspace.

| Section | What to configure |
| --- | --- |
| **Workspace** | Workspace name, branding, language, currency, and time rounding. |
| **Team & access** | Staff accounts and roles. Create managed agents under **AI agents**. |
| **Companies** and **Contacts** | Create a client company and link client accounts to it. |
| **Ticket workflow** | Statuses, priorities, and ticket types for new requests. |
| **Email** | SMTP delivery, IMAP intake, or Microsoft 365 OAuth2. Configure allowed senders before enabling inbound mail. |
| **System** | Updates, backups, page-triggered background tasks, and upload limits. |

See the [user manual](../MANUAL.md) for daily use, the [Microsoft 365 setup
guide](MICROSOFT_365_MAIL.md) for OAuth2, and the [Agent API quick
start](AGENT_API_QUICKSTART.md) for scoped tokens.

## Compose variables

Copy [`.env.example`](../.env.example) to `.env` next to
[`docker-compose.yml`](../docker-compose.yml). Compose reads these variables
when it creates containers.

| Variable | Default | Purpose |
| --- | --- | --- |
| `FOXDESK_IMAGE` | `foxdesk-selfhosted:local` | Image for both `app` and `cron`. Set a GHCR release tag to use a prebuilt image. |
| `FOXDESK_HTTP_BIND` | `127.0.0.1` | Host address for the published web port. |
| `FOXDESK_HTTP_PORT` | `8080` | Host port. The app listens on port `80` inside the container. |
| `DB_NAME` | `foxdesk` | Database created when MariaDB initializes an empty volume. |
| `DB_USER` | `foxdesk` | Application database user created during initialization. |
| `DB_PASSWORD` | Required | Password for the application database user. Use this in the installer. |
| `DB_ROOT_PASSWORD` | Required | Password for the MariaDB root user. Used for database administration. |
| `TZ` | `UTC` | Time zone in all three containers. The installer uses a valid `TZ` for PHP's saved time zone. |
| `PHP_UPLOAD_MAX_FILESIZE` | `32M` | PHP size limit per uploaded file. |
| `PHP_POST_MAX_SIZE` | `40M` | PHP size limit for the whole HTTP request body. |
| `PHP_MEMORY_LIMIT` | `256M` | PHP memory limit per request. |
| `FOXDESK_CRON_INTERVAL` | `60` | Scheduler loop interval in seconds, with a minimum of 30. |
| `FOXDESK_UPGRADE_BACKUP` | `1` | Backs up the database and release files before an image upgrades an installed app. Set to `0` only when a verified external backup is available. |

MariaDB initializes its database and accounts the first time it starts with
an empty `db` volume. To rotate a password later, update the existing
database account and its matching configuration. For the application database
user, also update `DB_PASS` in `config.php`.

After changing container settings, rerun Compose so it can recreate the
affected containers. For a prebuilt setup, use
`docker compose up -d --no-build`. See the [HTTPS
guide](DOCKER.md#https-and-reverse-proxies) for setting a public address.

## Application configuration

The installer writes `config.php` after creating the first admin. Use
**Settings** for workspace, mail, and workflow preferences and keep
`config.php` for deployment settings.

| Setting | Where it is used |
| --- | --- |
| `APP_URL` | The public base URL used in notifications, shared reports, and OAuth callbacks. Set it to the final URL without a trailing slash. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Database connection. On the supplied Compose network the host is `db` and the port is `3306`. |
| `SECRET_KEY` | The installer-generated application secret. Preserve the original value in backups and restores. |
| `date_default_timezone_set(...)` | PHP's application time zone. Update both `config.php` and `.env` to keep the time zones aligned on an installed Docker instance. |
| `UPLOAD_DIR` | Path used for uploaded files. Keep `uploads/` with the supplied Compose mounts. |

For attachment size, use **Settings > System > Board and uploads**. PHP's
upload and request body limits still apply. Allow room in the request body
for other form fields and multiple attachments.

### Editing config.php in Docker

The file lives at `/var/lib/foxdesk/config/config.php` inside the app
container. Work from your Compose directory and keep the editable copy in a
private directory outside the checkout and web root. Substitute your own
private absolute path in both copy commands.

```bash
docker compose cp app:/var/lib/foxdesk/config/config.php /private/path/config.php
# Edit the private copy.
docker compose cp /private/path/config.php app:/var/lib/foxdesk/config/config.php
docker compose restart app cron
```

The app entrypoint reapplies ownership and permissions on startup. Check
that FoxDesk loads and links use the intended base URL. Remove the temporary
copy after verifying the change.
