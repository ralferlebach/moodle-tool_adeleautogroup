#!/bin/bash
# Pick and install the ADELE companion plugins this tool requires (local_adele, mod_adele, enrol_adele).
#
#   adele-companions.sh add-plugin          moodle-plugin-ci add-plugin for each companion
#   adele-companions.sh copy <moodle-dir>   clone each companion into <moodle-dir>/<type>/adele
#   adele-companions.sh check               only report the choice (fails if none fits)
#
# Environment: OWNER (GitHub owner of the companions), REF (branch under test), VERSION_PHP
# (this plugin's version.php; default plugin/version.php).
#
# For each companion the first branch of "$REF", development, main that exists AND carries at least
# the version version.php requires is taken. The plain rule "same-named branch, otherwise main"
# installed ADELE main (2026100728) for this tool's main branch, below the required 2026112800, and
# Moodle refused the installation ("Dependencies check failed") - a failure the tool could not fix.
# Choosing by the requirement says exactly which companion state was tested, and fails loudly when
# no branch is new enough.
set -euo pipefail
mode=${1:?add-plugin, copy or check}
OWNER=${OWNER:?owner}
REF=${REF:-main}
VERSION_PHP=${VERSION_PHP:-plugin/version.php}
work=$(mktemp -d)
rc=0
for sib in local mod enrol; do
  need=$(grep -oE "'${sib}_adele'[[:space:]]*=>[[:space:]]*[0-9]+" "$VERSION_PHP" | grep -oE '[0-9]+$' || true)
  [[ -n "$need" ]] || { echo "::error::${sib}_adele: no requirement in $VERSION_PHP"; exit 1; }
  url="https://github.com/$OWNER/moodle-${sib}_adele.git"
  chosen=""
  for br in "$REF" development main; do
    git ls-remote --exit-code --heads "$url" "$br" >/dev/null 2>&1 || continue
    rm -rf "$work/$sib"
    git clone -q --depth 1 --branch "$br" "$url" "$work/$sib"
    have=$(grep -oE '\$plugin->version[[:space:]]*=[[:space:]]*[0-9]+' "$work/$sib/version.php" | grep -oE '[0-9]+$')
    if [[ "$have" -ge "$need" ]]; then
      chosen=$br
      echo "companion ${sib}_adele: $OWNER@$br ($have, required $need)"
      break
    fi
    echo "  ${sib}_adele@$br is $have, required $need - next candidate"
  done
  if [[ -z "$chosen" ]]; then
    echo "::error::${sib}_adele: no branch of $OWNER/moodle-${sib}_adele ($REF, development, main) reaches $need"
    rc=1
    continue
  fi
  case $mode in
    add-plugin) moodle-plugin-ci add-plugin --branch "$chosen" "$OWNER/moodle-${sib}_adele" ;;
    copy)
      dest="${2:?moodle dir}/${sib}/adele"
      rm -rf "$dest"; mkdir -p "$(dirname "$dest")"
      cp -a "$work/$sib" "$dest"; rm -rf "$dest/.git" ;;
    check) ;;
  esac
done
rm -rf "$work"
exit $rc
