#!/bin/bash
# After the four commits of a delivery are pushed: write the exact companion commits into
# .github/adele-pins.env (re-audit 01.12.2026, P0-01). Resolves like the CI does - the first of
# $REF, development, main of each companion that reaches the version version.php requires - and
# refuses if one does not. Review the change and commit it; the release gate then checks it.
#
#   bash .github/scripts/set-pins.sh            # OWNER=ralferlebach REF=development
#   OWNER=someone REF=feature bash .github/scripts/set-pins.sh
set -euo pipefail
here=$(cd "$(dirname "$0")/../.." && pwd)
pins="$here/.github/adele-pins.env"
PIN_DIR=$(mktemp -d)
export PIN_DIR VERSION_PHP="$here/version.php" OWNER="${OWNER:-ralferlebach}" REF="${REF:-development}"
LOCAL_ADELE_SHA='' MOD_ADELE_SHA='' ENROL_ADELE_SHA='' bash "$here/.github/scripts/adele-companions.sh" check
while IFS=$'\t' read -r component source sha version; do
  var="$(echo "${component%_adele}" | tr '[:lower:]' '[:upper:]')_ADELE_SHA"
  [[ $sha =~ ^[0-9a-f]{40}$ ]] || { echo "$component: no commit resolved" >&2; exit 1; }
  sed -i "s/^${var}=.*/${var}=${sha}/" "$pins"
  echo "${var}=${sha}  (${source}, version ${version})"
done < "$PIN_DIR/adele-shas.txt"
rm -rf "$PIN_DIR"
grep -E '^(LOCAL|MOD|ENROL)_ADELE_SHA=' "$pins"
