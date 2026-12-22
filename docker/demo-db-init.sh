#!/bin/sh

# MariaDB runs this script during initialization of the dedicated volume.
case "$FOXDESK_DEMO_WEB_PASSWORD" in
    *[!A-Za-z0-9_-]*|'') echo 'Invalid demo web database password format.' >&2; exit 1 ;;
esac
case "$MARIADB_PASSWORD" in
    *[!A-Za-z0-9_-]*|'') echo 'Invalid demo seed database password format.' >&2; exit 1 ;;
esac
if [ "${#FOXDESK_DEMO_WEB_PASSWORD}" -lt 32 ] || [ "${#MARIADB_PASSWORD}" -lt 32 ] \
    || [ "${#MARIADB_ROOT_PASSWORD}" -lt 32 ] \
    || [ "$FOXDESK_DEMO_WEB_PASSWORD" = "$MARIADB_PASSWORD" ] \
    || [ "$FOXDESK_DEMO_WEB_PASSWORD" = "$MARIADB_ROOT_PASSWORD" ] \
    || [ "$MARIADB_PASSWORD" = "$MARIADB_ROOT_PASSWORD" ]; then
    echo 'Use three distinct demo database passwords of at least 32 characters.' >&2
    exit 1
fi

MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --protocol=socket --user=root <<SQL
CREATE USER 'foxdesk_demo_web'@'%' IDENTIFIED BY '$FOXDESK_DEMO_WEB_PASSWORD';
GRANT SELECT ON foxdesk_demo.* TO 'foxdesk_demo_web'@'%';
CREATE TABLE foxdesk_demo.demo_reset_state (id INT PRIMARY KEY, seeded_day DATE NULL) ENGINE=InnoDB;
INSERT INTO foxdesk_demo.demo_reset_state (id) VALUES (1);
SQL
