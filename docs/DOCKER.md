# Run FoxDesk with Docker Compose

The self-hosted stack requires Docker with the Compose plugin and Git to
download the release files. The examples use Bash. On Windows, run the
backup and restore examples from WSL with Docker integration. See the
[configuration reference](CONFIGURATION.md) for Compose and application
settings.

## What the stack contains

| Service | Image | Purpose |
| --- | --- | --- |
| `app` | FoxDesk on PHP 8.2 and Apache | Web app. The default mapping is `127.0.0.1:8080` to container port `80`. |
| `cron` | Same FoxDesk image | Runs email intake, recurring tickets, reminders, reports, and maintenance. |
| `db` | `mariadb:11` | Database. The Compose file publishes no database port. |

| Named volume | Container path | Contents |
| --- | --- | --- |
| `app` | `/var/www/html` | Application files. The entrypoint copies them from the image and the in-app updater can modify them. |
| `config` | `/var/lib/foxdesk/config` | Installer-generated `config.php`, linked from the web root. |
| `uploads` | `/var/www/html/uploads` | Uploaded files. |
| `storage` | `/var/www/html/storage` | Email attachments and fallback sessions. |
| `backups` | `/var/www/html/backups` | In-app restore points and image upgrade backups. |
| `db` | `/var/lib/mysql` | MariaDB data. |

Compose scopes volumes to the project name. Keep the same project name when
restarting or updating an existing installation.

## Quick start

### Use the release image

The [image workflow](../.github/workflows/docker-publish.yml) builds the
repository's [Dockerfile](../Dockerfile) for Linux amd64 and arm64. Image tags
use the release version without the `v` prefix. This example pins a matching
checkout and image.

```bash
git clone --branch v0.3.153 --depth 1 https://github.com/lukashanes/foxdesk.git
cd foxdesk
cp .env.example .env
```

Edit `.env` and set `DB_PASSWORD` and `DB_ROOT_PASSWORD` to different strong
passwords. Add or uncomment `FOXDESK_IMAGE` and give it this value:

```dotenv
FOXDESK_IMAGE=ghcr.io/lukashanes/foxdesk:0.3.153
```

```bash
docker compose config --quiet
docker compose pull app cron db
docker compose up -d --no-build
docker compose ps
```

### Build from source

From a checkout of the source you want to build, copy `.env.example` to
`.env` if needed and set both database passwords. Leave `FOXDESK_IMAGE` unset
so Compose uses the local tag `foxdesk-selfhosted:local`. Build and start the
stack:

```bash
docker compose up -d --build
docker compose ps
```

To preview source changes that keep the same `APP_VERSION`, use a fresh
disposable Compose project and its own free HTTP port. Rebuilding the image
with the same version keeps the application files in an existing app volume.

### Complete the web installer

Wait for `app` and `db` to show as healthy, then open
[http://127.0.0.1:8080/install.php](http://127.0.0.1:8080/install.php).
Use your configured host port if you changed it. For a public deployment,
open the installer through the final HTTPS address so it saves the correct
`APP_URL`. Enter these values in the first step.

| Field | Value |
| --- | --- |
| Database host | `db` |
| Database port | `3306` |
| Database name | `DB_NAME` from `.env`, defaults to `foxdesk` |
| Database user | `DB_USER` from `.env`, defaults to `foxdesk` |
| Database password | `DB_PASSWORD` from `.env` |

In the second step, name the workspace and create the administrator with a
password of at least 12 characters. The installer applies the bundled
migrations and writes `config.php` to the config volume. Subsequent visits
to the installer redirect to FoxDesk during normal operation. Sign in and
follow the [first configuration steps](CONFIGURATION.md#first-configuration-steps).

## Background tasks (cron)

The `cron` service invokes the task runner every `FOXDESK_CRON_INTERVAL`
seconds, with a default of 60 and a minimum of 30. Individual tasks keep their
own schedules and share a run lock with the page-triggered runner
(pseudo-cron). The scheduler waits until the installer creates `config.php`.

```bash
docker compose logs --tail=50 cron
```

Once the scheduler is running, you can disable the page-triggered runner
under **Settings > System > Background tasks**.

## Updating FoxDesk

Make and verify a [full backup](#backups-and-restore) before updating.
Read the [release notes](https://github.com/lukashanes/foxdesk/releases) for
the version you plan to install.

### Update from the web interface

Open **Settings > System > Updates**. Check for updates or use **Upload
update package** with a FoxDesk update ZIP. The updater writes release
files to the persistent `app` volume. PHP, Apache, and OS packages still
come from the existing container image.

### Update the container image

For the published image, set `FOXDESK_IMAGE` in `.env` to the target release
tag and refresh the two services that use it:

```bash
docker compose pull app cron
docker compose up -d --no-build
docker compose ps
docker compose logs --tail=50 app
```

For a local build, check out the target release or source revision, then
refresh the base image and rebuild:

```bash
docker compose build --pull app
docker compose up -d --no-build
docker compose ps
docker compose logs --tail=50 app
```

The entrypoint compares the version in the image with the version in the
`app` volume. When the image version is newer, it backs up an installed
application to `backups/docker-upgrades/`, replaces release files, and runs
database migrations via `upgrade.php`. If the pre-upgrade backup fails, it
keeps the existing files and logs the error. An image with an older or equal
version keeps the application files already in the volume. Use a restore
point for rollback.

After an update, check the installed version in FoxDesk, review the
application log, and confirm that existing tickets and attachments open.
The health check tests the installer before setup and the database connection
after setup.

Refresh the database image separately when planned. The Compose file uses
the moving `mariadb:11` tag and sets `MARIADB_AUTO_UPGRADE=1`.

## Backups and restore

**Settings > System > Backups** lists in-app restore points. They contain
release files and a database dump when the dump succeeds. The UI's **Restore**
action restores application files. Configuration, attachments, and storage
need their own copies. The entrypoint's automatic image-upgrade backup also
excludes these paths.

### Make a full copy

Pick a maintenance window. Run from the Compose project directory. Pause web
and scheduler writes while you save the database and all five FoxDesk file
volumes. Pause any other integrations that write to the database as well.

```bash
umask 077
backup_dir="$(mktemp -d "${TMPDIR:-/tmp}/foxdesk-backup-XXXXXXXX")"
docker compose stop cron app
```

Run both exports and check that they exit successfully.

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --triggers "$MARIADB_DATABASE"' > "$backup_dir/database.sql"
docker compose run --rm --no-deps --pull never -T --user root --entrypoint tar app \
  -czf - -C /var/www html -C /var/lib/foxdesk config > "$backup_dir/files.tar.gz"
test -s "$backup_dir/database.sql"
tar -tzf "$backup_dir/files.tar.gz" > /dev/null
```

Restart the services after the copy, even if an export fails.

```bash
docker compose start app cron
```

Save the archive and SQL dump off-host along with a protected copy of
`.env`, Compose files and overrides, and a record of the running FoxDesk
and MariaDB images. The archive includes `config.php` and can contain
customer records and secrets.

### Restore into an empty stack

Use a separate Compose project with empty volumes, the backed-up Compose
configuration and database credentials, and the recorded images. Select an
unused local HTTP port for a restore test. Have the FoxDesk image pulled or
built before running the archive import. Keep external access and background
jobs disabled during a recovery test.

In the restore project directory, assign `backup_dir` to the absolute path
of the backup directory. Start only MariaDB. Run the imports in order and
check the result of each command before moving to the next.

```bash
docker compose up -d --wait db
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot "$MARIADB_DATABASE"' < "$backup_dir/database.sql"
docker compose run --rm --no-deps --pull never -T --user root --entrypoint tar app \
  -xzf - -C /var/www html < "$backup_dir/files.tar.gz"
docker compose run --rm --no-deps --pull never -T --user root --entrypoint tar app \
  -xzf - -C /var/lib/foxdesk config < "$backup_dir/files.tar.gz"
docker compose up -d --no-build app
docker compose ps
```

Check the installed version, sign-in, tickets, and attachment downloads.
If the hostname changed, update the saved
[`APP_URL`](CONFIGURATION.md#application-configuration). Start `cron` when
the restored installation is ready to run background jobs.

## HTTPS and reverse proxies

The default loopback binding is for local access. For public access, put
a TLS reverse proxy in front of the app. The proxy should send the public
host and HTTPS scheme and replace client-supplied forwarding headers.
FoxDesk recognizes forwarding headers from loopback and private networks.
Restrict access to the backend to the proxy and trusted local clients.

### Caddy on the host

With the default `FOXDESK_HTTP_BIND=127.0.0.1` and
`FOXDESK_HTTP_PORT=8080`, configure:

```caddyfile
helpdesk.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

### Traefik in Docker

In `docker-compose.override.yml`, remove the published app port and attach
`app` to the network that Traefik uses. Use a Compose plugin that supports
the `!reset` tag.

```yaml
services:
  app:
    ports: !reset []
    networks: [default, traefik]
    labels:
      - traefik.enable=true
      - traefik.docker.network=traefik
      - traefik.http.routers.foxdesk.rule=Host(`helpdesk.example.com`)
      - traefik.http.routers.foxdesk.entrypoints=websecure
      - traefik.http.routers.foxdesk.tls.certresolver=letsencrypt
      - traefik.http.services.foxdesk.loadbalancer.server.port=80

networks:
  traefik:
    external: true
```

Adjust the hostname, network, entry point, and certificate resolver to match
your proxy.

## Configuration reference

See [Compose variables](CONFIGURATION.md#compose-variables) for defaults
and [editing config.php](CONFIGURATION.md#editing-configphp-in-docker) for
settings saved by the installer.

## Troubleshooting

- **Compose refuses to start.** Run `docker compose config --quiet` from
  the project directory and check that both required passwords are set.
- **Database access denied.** Use `db:3306` inside the stack and enter the
  application user's credentials. Editing `.env` alone leaves the credentials
  in an existing database unchanged.
- **The browser redirects to HTTPS.** Use the loopback URL for local access
  or reach the app through the HTTPS proxy.
- **An update reports unwritable files.** Check `docker compose logs app`.
  Starting the app container reapplies ownership for `www-data`.
- **The app reports a required database upgrade.** After backing up the stack,
  run `docker compose exec -u www-data app php upgrade.php` and check the output.
- **Stop the stack.** `docker compose down` keeps named volumes by default.
  The `--volumes` option removes the database and all named file volumes.
