#!/bin/bash
# The commits a job actually tested, for the release gate (re-audit 2026120101, N01): writes
# ci-record/<key>.tsv - one line per plugin: component, source, commit, version, tree - from the
# checkout of this plugin and the companions' record of adele-companions.sh. For the upgrade job
# the previous build goes to ci-record/<key>.previous.tsv. Upload ci-record as artefact
# "adele-shas-<key>-<sha>". Never fails the job itself (if: always()); a missing record fails the gate.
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
