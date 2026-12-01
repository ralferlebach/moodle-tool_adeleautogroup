#!/usr/bin/env bash
# Read-only evidence snapshot. Use a disposable fixture and a SELECT-only DB account.
set -euo pipefail
if (( $# < 4 )); then
  echo "Usage: $0 mariadb|pgsql DATABASE PREFIX COURSEID [connection options...]" >&2
  exit 2
fi
driver=$1; database=$2; prefix=$3; course=$4; shift 4
[[ $prefix =~ ^([A-Za-z_][A-Za-z0-9_]*)?$ ]] || { echo 'Invalid table prefix' >&2; exit 2; }
[[ $course =~ ^[1-9][0-9]{0,9}$ && $course != 1 ]] || { echo 'Use a non-site test-course ID' >&2; exit 2; }
[[ -n $database ]] || exit 2
here=$(cd -- "$(dirname -- "$0")" && pwd)
[[ -r "$here/AG_snapshot.sql" ]] || { echo 'SQL file missing' >&2; exit 2; }
umask 077
emit_sql() { sed -e "s/__P__/$prefix/g" -e "s/__C__/$course/g" "$here/AG_snapshot.sql"; }
case "$driver" in
  mariadb)
    { printf '%s\n' 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ;' 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;'; emit_sql; printf '%s\n' 'ROLLBACK;'; } |
      mariadb "$@" --batch --raw --skip-column-names --database="$database" ;;
  pgsql)
    { printf '%s\n' 'BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;'; emit_sql; printf '%s\n' 'ROLLBACK;'; } |
      psql -X -q -v ON_ERROR_STOP=1 -At -F $'\t' "$@" --dbname="$database" ;;
  *) echo 'Unknown driver' >&2; exit 2 ;;
esac
printf 'Snapshot completed UTC %s; course %s\n' "$(date -u +%FT%TZ)" "$course" >&2
