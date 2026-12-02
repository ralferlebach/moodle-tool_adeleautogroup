#!/bin/bash
# After the four commits of a delivery are pushed: write the exact companion commits into
# .github/adele-pins.env (re-audit 01.12.2026, P0-01; re-audit 2026120101, N01). Resolves like the
# CI does: with a tree pin (*_ADELE_TREE, the content the delivery names) the newest commit of $REF,
# development, main with exactly that tree - a push that is incomplete or different is refused;
# without one the first of $REF, development, main that reaches the version version.php requires.
# The commit and its tree are written; review the change and commit it, the release gate checks it.
# Never lowers a requirement and never falls back to a moving branch: it refuses instead.
#
#   bash .github/scripts/set-pins.sh            # OWNER=ralferlebach REF=development
#   OWNER=someone REF=feature bash .github/scripts/set-pins.sh
set -euo pipefail
here=$(cd "$(dirname "$0")/../.." && pwd)
pins="$here/.github/adele-pins.env"
PIN_DIR=$(mktemp -d)
trap 'rm -rf "$PIN_DIR"' EXIT
export PIN_DIR VERSION_PHP="$here/version.php" OWNER="${OWNER:-ralferlebach}" REF="${REF:-development}"
set -a
# shellcheck disable=SC1090
. "$pins"
set +a
# The commit pin is what is being determined: only the tree pins (if any) steer the resolution.
LOCAL_ADELE_SHA='' MOD_ADELE_SHA='' ENROL_ADELE_SHA='' bash "$here/.github/scripts/adele-companions.sh" check
while IFS=$'\t' read -r component source sha version tree; do
  prefix="$(echo "${component%_adele}" | tr '[:lower:]' '[:upper:]')_ADELE"
  [[ $sha =~ ^[0-9a-f]{40}$ && $tree =~ ^[0-9a-f]{40}$ ]] || { echo "$component: no commit resolved" >&2; exit 1; }
  sed -i -e "s/^${prefix}_SHA=.*/${prefix}_SHA=${sha}/" -e "s/^${prefix}_TREE=.*/${prefix}_TREE=${tree}/" "$pins"
  echo "${prefix}_SHA=${sha} ${prefix}_TREE=${tree}  (${source}, version ${version})"
done < "$PIN_DIR/adele-shas.txt"
grep -E '^(LOCAL|MOD|ENROL)_ADELE_(SHA|TREE)=' "$pins"
