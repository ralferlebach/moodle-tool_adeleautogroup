#!/bin/bash
# Install a disposable Moodle site (pgsql or mariadb service of the job) and a read-only database
# account for the auditor's snapshot tool. Writes $RUNNER_TEMP/snapshot.env (AG_DRIVER,
# AG_DATABASE, AG_CONNECTION) - the password of the read-only account only into files of mode 0600.
set -euo pipefail
db=${1:?pgsql or mariadb}
moodle=${2:?moodle dir}
tmp=${RUNNER_TEMP:?}
umask 077
mkdir -p "$tmp/moodledata"
case $db in
  pgsql) dbtype=pgsql; port=5432 ;;
  mariadb) dbtype=mariadb; port=3306 ;;
  *) echo "unknown database $db" >&2; exit 2 ;;
esac
php "$moodle/admin/cli/install.php" --non-interactive --agree-license \
  --dbtype="$dbtype" --dbhost=127.0.0.1 --dbport="$port" --dbname=moodle --dbuser=moodle --dbpass=moodle \
  --wwwroot=http://127.0.0.1:8000 --dataroot="$tmp/moodledata" --fullname=Integration --shortname=Integration \
  --adminpass='Integration-Admin-1!' --adminemail=ci@example.invalid > "$tmp/install.log" 2>&1 \
  || { tail -40 "$tmp/install.log"; exit 1; }
tail -2 "$tmp/install.log"
ro=$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')
if [[ $db == pgsql ]]; then
  PGPASSWORD=moodle psql -h 127.0.0.1 -U moodle -d moodle -v ON_ERROR_STOP=1 -q \
    -c "CREATE ROLE ag_audit LOGIN PASSWORD '$ro'" \
    -c "GRANT CONNECT ON DATABASE moodle TO ag_audit" -c "GRANT USAGE ON SCHEMA public TO ag_audit" \
    -c "GRANT SELECT ON ALL TABLES IN SCHEMA public TO ag_audit" \
    -c "ALTER DEFAULT PRIVILEGES FOR ROLE moodle IN SCHEMA public GRANT SELECT ON TABLES TO ag_audit"
  echo "127.0.0.1:5432:moodle:ag_audit:$ro" > "$HOME/.pgpass"; chmod 600 "$HOME/.pgpass"
  printf 'export AG_DRIVER=pgsql AG_DATABASE=moodle AG_CONNECTION="-h 127.0.0.1 -U ag_audit"\n' > "$tmp/snapshot.env"
  # The account can read and nothing else.
  if psql -h 127.0.0.1 -U ag_audit -d moodle -c "UPDATE mdl_config SET value = value WHERE id = 0" >/dev/null 2>&1; then
    echo "the snapshot account can write" >&2; exit 1
  fi
else
  # The runner image's package index can be older than its mirror (404 on install, 02.12.2026):
  # refresh it first.
  if ! command -v mariadb >/dev/null; then
    sudo apt-get update -qq >/dev/null
    sudo apt-get install -y -qq mariadb-client >/dev/null
  fi
  mariadb -h 127.0.0.1 -P 3306 -uroot -proot -e \
    "CREATE USER 'ag_audit'@'%' IDENTIFIED BY '$ro'; GRANT SELECT ON moodle.* TO 'ag_audit'@'%';"
  printf '[client]\nhost=127.0.0.1\nport=3306\nuser=ag_audit\npassword=%s\n' "$ro" > "$tmp/ag_ro.cnf"; chmod 600 "$tmp/ag_ro.cnf"
  printf 'export AG_DRIVER=mariadb AG_DATABASE=moodle AG_CONNECTION="--defaults-extra-file=%s"\n' "$tmp/ag_ro.cnf" > "$tmp/snapshot.env"
  if mariadb --defaults-extra-file="$tmp/ag_ro.cnf" moodle -e "UPDATE mdl_config SET value = value WHERE id = 0" >/dev/null 2>&1; then
    echo "the snapshot account can write" >&2; exit 1
  fi
fi
echo "read-only snapshot account ready ($db)"
