#!/bin/bash
# The commits a job actually tested, for the release gate (re-audit 2026120101, N01): writes
# ci-record/<key>.tsv - one line per plugin: component, source, commit, version, tree - from the
# checkout of this plugin and the companions' record of adele-companions.sh. For the upgrade job
# the previous build goes to ci-record/<key>.previous.tsv. Upload ci-record as artefact
# "adele-shas-<key>-<sha>". Never fails the job itself (if: always()); a missing record fails the gate.
# Since 02.12.2026 also ci-record/<key>.counts: what actually ran, read from the job's own logs
# (kind, name, number, state) - PHPUnit (ci-logs/phpunit.log, evidence/t20-*.log, t18-phpunit.log),
# Behat (ci-logs/behat.log), scenarios (last line of evidence/<id>-result.txt, both upgrade phases). The release gate checks them: a
# required case that did not run is never accepted.
#   ci-record.sh KEY PLUGIN_DIR [PREVIOUS_PIN_DIR]
set -uo pipefail
key=${1:?key}; plugin=${2:?plugin dir}; previous=${3:-}
pins=${PIN_DIR:-${RUNNER_TEMP:-/tmp}/adele-pins}
mkdir -p ci-record
out="ci-record/$key.tsv"
sha=$(git -C "$plugin" rev-parse HEAD 2>/dev/null || echo unknown)
tree=$(git -C "$plugin" rev-parse 'HEAD^{tree}' 2>/dev/null || echo unknown)
version=$(grep -oE '\$plugin->version[[:space:]]*=[[:space:]]*[0-9]+' "$plugin/version.php" | grep -oE '[0-9]+$')
printf 'tool_adeleautogroup\tcheckout\t%s\t%s\t%s\n' "$sha" "$version" "$tree" > "$out"
if [[ -f "$pins/adele-shas.txt" ]]; then cat "$pins/adele-shas.txt" >> "$out"; else echo "no companion record in $pins" >&2; fi
if [[ -n "$previous" && -f "$previous/adele-shas.txt" ]]; then cp "$previous/adele-shas.txt" "ci-record/$key.previous.tsv"; fi
cat "$out"
counts="ci-record/$key.counts"; : > "$counts"
for f in ci-logs/phpunit.log evidence/t20-*.log evidence/t18-phpunit.log; do
  [[ -f $f ]] || continue
  n=$(grep -aoE '^OK \([0-9]+ tests?' "$f" | tail -1 | grep -oE '[0-9]+')
  if [[ -n $n ]]; then printf 'phpunit\t%s\t%s\tok\n' "$(basename "$f" .log)" "$n" >> "$counts"
  else printf 'phpunit\t%s\t%s\tnot-ok\n' "$(basename "$f" .log)" \
    "$(grep -aoE 'Tests: [0-9]+' "$f" | tail -1 | grep -oE '[0-9]+' || echo 0)" >> "$counts"; fi
done
if [[ -f ci-logs/behat.log ]]; then
  line=$(grep -aoE '^[0-9]+ scenarios? \([^)]*\)' ci-logs/behat.log | tail -1)
  total=$(grep -oE '^[0-9]+' <<< "$line"); passed=$(grep -oE '[0-9]+ passed' <<< "$line" | grep -oE '[0-9]+')
  if [[ -n $total && "$total" == "${passed:-}" ]]; then printf 'behat\tscenarios\t%s\tok\n' "$total" >> "$counts"
  else printf 'behat\tscenarios\t%s\tnot-ok\n' "${passed:-0}" >> "$counts"; fi
fi
for f in evidence/*-result.txt; do
  [[ -f $f ]] || continue
  tail -1 "$f" | grep -aE '^[A-Z][0-9]{2}[A-Z]?: [0-9]+ checks, [0-9]+ failed' \
    | awk -F'[: ,]+' '{printf "scenario\t%s\t%s\t%s\n", $1, $2, ($4 == 0 ? "ok" : "not-ok")}' >> "$counts"
done
cat "$counts"
