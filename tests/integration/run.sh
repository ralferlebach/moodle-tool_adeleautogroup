#!/usr/bin/env bash
# The audit's manual evidence M01-M08 as automated scenarios on a disposable Moodle site.
#
#   run.sh MOODLE_DIR OUT_DIR [M01 M02 ...]
#
# Environment (all required):
#   ADELEAUTOGROUP_INTEGRATION=writes-test-data   the site is disposable; the scenarios create data
#   AG_DRIVER=pgsql|mariadb                       for the auditor's snapshot tool
#   AG_DATABASE=<database name>
#   AG_CONNECTION="<connection options>"          read-only account, e.g. "--defaults-extra-file=..."
#                                                 for MariaDB; for PostgreSQL use PGSERVICE/.pgpass
# Writes per scenario: snapshots (*.tsv), diffs (*.diff), process logs (*-proc-*.log), the scenario
# log and its result (PASS/FAIL per check). Exit code 1 if any scenario failed.
set -uo pipefail
moodle=${1:?moodle dir}
out=${2:?evidence dir}
shift 2
scenarios=("$@")
[[ ${#scenarios[@]} -gt 0 ]] || scenarios=(M01 M02 M03 M04 M05 M06 M07 M08)
here=$(cd -- "$(dirname -- "$0")" && pwd)
: "${ADELEAUTOGROUP_INTEGRATION:?}" "${AG_DRIVER:?}" "${AG_DATABASE:?}"
[[ $ADELEAUTOGROUP_INTEGRATION == writes-test-data ]] || { echo "not a disposable site" >&2; exit 2; }
umask 077
mkdir -p "$out"

# The auditor's tools exactly as delivered (PROVENANCE.md).
(cd "$here/audit" && sed -n 's/^| `\(AG_[^`]*\)` | `\([0-9a-f]\{64\}\)` |$/\2  \1/p' PROVENANCE.md | sha256sum -c -) \
  > "$out/00-audit-tools-sha256.txt" 2>&1 || { cat "$out/00-audit-tools-sha256.txt"; echo "audit tools changed" >&2; exit 2; }

# One deviation, recorded: AG_snapshot.sql reads groups.enablemessaging, a column Moodle 4.5 does not
# have (group messaging lives in message_conversations). The run uses a copy of the auditor's
# tools in which exactly that expression is replaced by the equivalent read of the group's
# conversation; the diff goes into the evidence. The files in audit/ stay as delivered.
tools="$out/00-audit-tools"
mkdir -p "$tools"
cp "$here/audit/AG_snapshot.sh" "$tools/"
sed 's/SELECT '"'"'GROUP'"'"', id, MD5(name), enablemessaging FROM __P__groups/SELECT '"'"'GROUP'"'"', g.id, MD5(g.name), (SELECT COUNT(1) FROM __P__message_conversations mc WHERE mc.component = '"'"'core_group'"'"' AND mc.itemtype = '"'"'groups'"'"' AND mc.itemid = g.id AND mc.enabled = 1) FROM __P__groups g/' \
  "$here/audit/AG_snapshot.sql" > "$tools/AG_snapshot.sql"
sed -i 's/^\(SELECT '"'"'GROUP'"'"'.*\) WHERE courseid = __C__ ORDER BY id;$/\1 WHERE g.courseid = __C__ ORDER BY g.id;/' "$tools/AG_snapshot.sql"
diff -u "$here/audit/AG_snapshot.sql" "$tools/AG_snapshot.sql" > "$out/00-audit-tools-abweichung.diff"
[[ $(grep -c '^[-+]SELECT' "$out/00-audit-tools-abweichung.diff") -eq 2 ]] || { echo "unexpected deviation" >&2; exit 2; }
export AG_TOOLDIR="$tools"

{
  echo "date: $(date -u +%FT%TZ)"
  echo "php: $(php -r 'echo PHP_VERSION;')"
  echo "driver: $AG_DRIVER"
  php -r 'define("CLI_SCRIPT", true); require($argv[1] . "/config.php");
    echo "moodle: " . $CFG->release . "\n";
    echo "db: " . $DB->get_server_info()["description"] . " " . $DB->get_server_info()["version"] . "\n";
    foreach (["tool_adeleautogroup", "local_adele", "mod_adele", "enrol_adele"] as $p) {
      echo $p . ": " . get_config($p, "version") . "\n";
    }' "$moodle"
  for d in admin/tool/adeleautogroup local/adele mod/adele enrol/adele; do
    if [[ -f "$moodle/$d/.adele-sha" ]]; then echo "$d sha: $(cat "$moodle/$d/.adele-sha")"; fi
  done
} > "$out/00-environment.txt" 2>&1
cat "$out/00-environment.txt"

# The scenarios run from the copy installed in the site (they include its config.php relative to
# themselves); this script may be called from the repository checkout next to it (the CI does).
installed="$moodle/admin/tool/adeleautogroup/tests/integration"
[[ -f "$installed/scenario.php" ]] || { echo "no scenario driver installed in $installed" >&2; exit 2; }
rc=0
for m in "${scenarios[@]}"; do
  echo "== $m"
  if php "$installed/scenario.php" --scenario="$m" --out="$out" > "$out/$m-stdout.txt" 2>&1; then
    tail -1 "$out/$m-result.txt"
  else
    rc=1
    tail -25 "$out/$m-stdout.txt"
    [[ -f "$out/$m-result.txt" ]] && grep '^FAIL' "$out/$m-result.txt"
  fi
done
for m in "${scenarios[@]}"; do
  tail -1 "$out/$m-result.txt" 2>/dev/null || echo "$m: no result"
done > "$out/00-summary.txt"
cat "$out/00-summary.txt"
exit $rc
