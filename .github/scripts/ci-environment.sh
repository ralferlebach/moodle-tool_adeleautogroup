#!/bin/bash
# Log - and check - the environment a job actually tested: PHP, database server, Moodle release
# and commit, the four plugins with version and commit. Fails if a pinned Moodle commit
# (PIN_MOODLE_SHA) is not the installed one.
#
#   ci-environment.sh <moodle-dir> <out-file> [plugin-checkout-dir]
set -euo pipefail
moodle=${1:?moodle dir}
out=${2:?out file}
plugin=${3:-plugin}
mkdir -p "$(dirname "$out")"
{
  echo "date: $(date -u +%FT%TZ)"
  echo "runner: ${RUNNER_OS:-local} ${ImageOS:-} ${ImageVersion:-}"
  echo "php: $(php -r 'echo PHP_VERSION;')"
  if git -C "$moodle" rev-parse HEAD >/dev/null 2>&1; then
    echo "moodle commit: $(git -C "$moodle" rev-parse HEAD)"
  fi
  php -r 'define("CLI_SCRIPT", true); require($argv[1] . "/config.php");
    $info = $DB->get_server_info();
    echo "moodle release: {$CFG->release}\n";
    echo "moodle version: {$CFG->version}\n";
    echo "db: " . $DB->get_dbfamily() . " " . $info["version"] . " (" . $info["description"] . ")\n";
    foreach (["tool_adeleautogroup", "local_adele", "mod_adele", "enrol_adele"] as $p) {
      echo "{$p} installed version: " . (get_config($p, "version") ?: "-") . "\n";
    }' "$moodle"
  echo "tool_adeleautogroup commit: $(git -C "$plugin" rev-parse HEAD 2>/dev/null || echo -)"
  record="${PIN_DIR:-${RUNNER_TEMP:-/tmp}/adele-pins}/adele-shas.txt"
  if [[ -f $record ]]; then
    awk -F'\t' '{print $1 " commit: " $3 " (" $2 ", " $4 ")"}' "$record"
  fi
} | tee "$out"
if [[ -n "${PIN_MOODLE_SHA:-}" ]]; then
  have=$(git -C "$moodle" rev-parse HEAD)
  [[ $have == "$PIN_MOODLE_SHA" ]] || { echo "::error::Moodle is $have, pinned $PIN_MOODLE_SHA"; exit 1; }
fi
if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
  { echo "### Tested environment"; echo; echo '```'; cat "$out"; echo '```'; } >> "$GITHUB_STEP_SUMMARY"
fi
