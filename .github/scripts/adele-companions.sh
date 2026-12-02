#!/bin/bash
# Pick, pin and install the ADELE companion plugins this tool requires (local_adele, mod_adele,
# enrol_adele) - and prove afterwards which exact commits were installed.
#
#   adele-companions.sh add-plugin          moodle-plugin-ci add-plugin for each companion (pinned SHA)
#   adele-companions.sh copy <moodle-dir>   copy each companion at its pinned SHA into <moodle-dir>/<type>/adele
#   adele-companions.sh verify <moodle-dir> the installed files are byte-identical to the pinned SHAs
#   adele-companions.sh check               only resolve and report the choice (fails if none fits)
#
# Environment:
#   OWNER         GitHub owner of the companions
#   REF           branch under test (first candidate)
#   VERSION_PHP   this plugin's version.php (default plugin/version.php)
#   LOCAL_ADELE_SHA, MOD_ADELE_SHA, ENROL_ADELE_SHA
#                 exact commits (40 hex). Set: exactly this commit, nothing else (release, audit).
#   LOCAL_ADELE_TREE, MOD_ADELE_TREE, ENROL_ADELE_TREE
#                 exact content (the git tree id, 40 hex) when no commit is pinned: the newest commit
#                 of $REF, development, main (last 200 each) whose tree is exactly this one - the
#                 delivered state, whoever committed it (re-audit 2026120101, N01). None: an error.
#                 Both empty: the first of $REF, development, main that reaches the version
#                 version.php requires; its commit is resolved once and used from then on.
#   ADELE_REPO_BASE
#                 where the companions are cloned from (default https://github.com/$OWNER); the local
#                 replay of a job points it at local repositories.
#   PIN_DIR       where the pinned clones and the record stay (default $RUNNER_TEMP/adele-pins or
#                 /tmp/adele-pins); "verify" compares against them.
#
# Record: $PIN_DIR/adele-shas.txt - one line per companion: component, owner@branch, commit,
# version, tree. It goes to the job summary and into the artefacts of every workflow. Network steps are
# retried (3 attempts); a version below the requirement moves on to the next candidate - with a
# pinned SHA it is an error (audit 01.12.2026, AG-01/06: pinned, logged, verified).
set -euo pipefail
mode=${1:?add-plugin, copy, verify or check}
OWNER=${OWNER:?owner}
REF=${REF:-main}
VERSION_PHP=${VERSION_PHP:-plugin/version.php}
PIN_DIR=${PIN_DIR:-${RUNNER_TEMP:-/tmp}/adele-pins}
ADELE_REPO_BASE=${ADELE_REPO_BASE:-https://github.com/$OWNER}
mkdir -p "$PIN_DIR"
record="$PIN_DIR/adele-shas.txt"

retry() {
  local n=1
  until "$@"; do
    if (( n >= 3 )); then return 1; fi
    echo "  retry $n: $*" >&2
    sleep $(( n * 5 )); n=$(( n + 1 ))
  done
}

version_of() { grep -oE '\$plugin->version[[:space:]]*=[[:space:]]*[0-9]+' "$1" | grep -oE '[0-9]+$'; }

resolve() {
  # Leaves the companion's clone at $PIN_DIR/$sib on the chosen commit; prints "branch sha version".
  local sib=$1 need=$2 pin=$3 tree=$4 url="$ADELE_REPO_BASE/moodle-${sib}_adele.git" dir="$PIN_DIR/$sib"
  if [[ ! -d "$dir/.git" ]]; then
    rm -rf "$dir"
    retry git clone -q --no-checkout "$url" "$dir" >&2
  else
    retry git -C "$dir" fetch -q origin >&2
  fi
  if [[ -n "$pin" ]]; then
    [[ $pin =~ ^[0-9a-f]{40}$ ]] || { echo "::error::${sib}_adele: pinned SHA must be 40 hex digits" >&2; return 1; }
    git -C "$dir" cat-file -e "$pin^{commit}" 2>/dev/null || retry git -C "$dir" fetch -q origin "$pin" >&2 \
      || { echo "::error::${sib}_adele: pinned commit $pin does not exist in $url" >&2; return 1; }
    git -C "$dir" -c advice.detachedHead=false checkout -q "$pin" \
      || { echo "::error::${sib}_adele: pinned commit $pin cannot be checked out" >&2; return 1; }
    local have; have=$(version_of "$dir/version.php")
    if [[ "$have" -lt "$need" ]]; then
      echo "::error::${sib}_adele: pinned $pin has $have, required $need" >&2; return 1
    fi
    if [[ -n "$tree" && $(git -C "$dir" rev-parse "$pin^{tree}") != "$tree" ]]; then
      echo "::error::${sib}_adele: pinned $pin does not have the pinned tree $tree" >&2; return 1
    fi
    echo "pinned $pin $have"
    return 0
  fi
  local br sha have c
  if [[ -n "$tree" ]]; then
    [[ $tree =~ ^[0-9a-f]{40}$ ]] || { echo "::error::${sib}_adele: pinned tree must be 40 hex digits" >&2; return 1; }
    for br in "$REF" development main; do
      git -C "$dir" rev-parse -q --verify "refs/remotes/origin/$br^{commit}" >/dev/null 2>&1 || continue
      for c in $(git -C "$dir" rev-list -n 200 "refs/remotes/origin/$br"); do
        if [[ $(git -C "$dir" rev-parse "$c^{tree}") == "$tree" ]]; then
          git -C "$dir" -c advice.detachedHead=false checkout -q "$c"
          have=$(version_of "$dir/version.php")
          if [[ "$have" -lt "$need" ]]; then
            echo "::error::${sib}_adele: the pinned tree ($c) has $have, required $need" >&2; return 1
          fi
          echo "tree@$br $c $have"
          return 0
        fi
      done
    done
    echo "::error::${sib}_adele: no commit of $REF, development, main has the pinned tree $tree (delivery not pushed completely?)" >&2
    return 1
  fi
  for br in "$REF" development main; do
    sha=$(git -C "$dir" rev-parse -q --verify "refs/remotes/origin/$br^{commit}" 2>/dev/null) || continue
    git -C "$dir" -c advice.detachedHead=false checkout -q "$sha"
    have=$(version_of "$dir/version.php")
    if [[ "$have" -ge "$need" ]]; then
      echo "$br $sha $have"
      return 0
    fi
    echo "  ${sib}_adele@$br ($sha) is $have, required $need - next candidate" >&2
  done
  echo "::error::${sib}_adele: no branch of $OWNER/moodle-${sib}_adele ($REF, development, main) reaches $need" >&2
  return 1
}

rc=0
if [[ $mode != verify ]]; then
  : > "$record"
fi
for sib in local mod enrol; do
  need=$(grep -oE "'${sib}_adele'[[:space:]]*=>[[:space:]]*[0-9]+" "$VERSION_PHP" | grep -oE '[0-9]+$' || true)
  [[ -n "$need" ]] || { echo "::error::${sib}_adele: no requirement in $VERSION_PHP"; exit 1; }
  pinvar="$(echo "$sib" | tr a-z A-Z)_ADELE_SHA"
  pin=${!pinvar:-}
  treevar="$(echo "$sib" | tr a-z A-Z)_ADELE_TREE"
  tree=${!treevar:-}
  dir="$PIN_DIR/$sib"
  if [[ $mode == verify ]]; then
    dest="${2:?moodle dir}/${sib}/adele"
    sha=$(git -C "$dir" rev-parse HEAD)
    v="$PIN_DIR/verify-$sib"
    # Every file of the commit with its exact blob, and no file besides (.git, the marker aside).
    git -C "$dir" ls-tree -r --full-tree "$sha" | awk -F'\t' '{split($1, a, " "); if (a[2] == "blob") print a[3] "\t" $2}' \
      | sort -t$'\t' -k2 > "$v.expected"
    cut -f2 "$v.expected" > "$v.expected.list"
    # Files Moodle's test setup writes into every component (moodle-plugin-ci install runs
    # admin/tool/phpunit/cli/util.php --buildcomponentconfigs): a phpunit.xml the commit does not
    # have and that is Moodle's generated configuration. Everything else must match exactly.
    (cd "$dest" && find . -type f ! -path './.git/*' ! -name .adele-sha | sed 's|^\./||' | LC_ALL=C sort) \
      | while IFS= read -r f; do
          if [[ $(basename "$f") == phpunit.xml ]] && ! grep -qxF "$f" "$v.expected.list" \
              && grep -q 'lib/phpunit/bootstrap.php' "$dest/$f"; then
            echo "  generated by Moodle's test setup, not compared: $f" >&2
            continue
          fi
          echo "$f"
        done > "$v.installed.list"
    LC_ALL=C sort -o "$v.expected.list" "$v.expected.list"
    problems=$(LC_ALL=C comm -3 "$v.expected.list" "$v.installed.list" | sed 's/^\t/  installed only: /; t; s/^/  missing: /')
    while IFS=$'\t' read -r blob path; do
      [[ -f "$dest/$path" ]] || continue
      [[ $(git hash-object --no-filters "$dest/$path") == "$blob" ]] || problems+=$'\n'"  differs: $path"
    done < "$v.expected"
    if [[ -z "${problems//[$'\n ']/}" ]]; then
      echo "verified ${sib}_adele = $sha ($(version_of "$dest/version.php")), $(wc -l < "$v.expected") files"
    else
      echo "::error::${sib}_adele installed in $dest is not $sha:"; echo "$problems" | head -50; rc=1
    fi
    continue
  fi
  if ! choice=$(resolve "$sib" "$need" "$pin" "$tree"); then rc=1; continue; fi
  read -r branch sha have <<< "$choice"
  printf '%s\t%s@%s\t%s\t%s\t%s\n' "${sib}_adele" "$OWNER" "$branch" "$sha" "$have" \
    "$(git -C "$dir" rev-parse "$sha^{tree}")" | tee -a "$record"
  case $mode in
    add-plugin)
      # moodle-plugin-ci clones a branch: a local branch at exactly the pinned commit.
      git -C "$dir" branch -f adele-pinned "$sha"
      moodle-plugin-ci add-plugin --clone "file://$dir" --branch adele-pinned ;;
    copy)
      dest="${2:?moodle dir}/${sib}/adele"
      rm -rf "$dest"; mkdir -p "$(dirname "$dest")"
      # The commit as checked out - every tracked file (git archive would drop export-ignore files,
      # which a plugin installation from the repository keeps).
      mkdir -p "$dest"
      (cd "$dir" && git ls-files -z | tar --null -T - -cf -) | tar -xf - -C "$dest"
      echo "$sha" > "$dest/.adele-sha" ;;
    check) ;;
  esac
done
if [[ $mode != verify && -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
  { echo "### ADELE companions"; echo; echo '| component | source | commit | version |'; echo '|---|---|---|---|';
    awk -F'\t' '{printf "| %s | %s | `%s` | %s |\n", $1, $2, $3, $4}' "$record"; } >> "$GITHUB_STEP_SUMMARY"
fi
exit $rc
