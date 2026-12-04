#!/bin/bash
# The plugins local_adele's own CI installs next to the three ADELE plugins - local_wunderbyte_table
# and the catquiz family - so that T20 runs the ADELE test suites in the same environment as their
# own CI (local_adele .github/workflows/moodle-plugin-ci.yml, same repositories and branches).
# Without local_catquiz, local_adele's suite skips its catquiz tests ("OK, but incomplete, skipped,
# or risky tests!", 12 skipped) and T20 is red (CI 04.12.2026, run 128014188141).
#
#   catquiz-family.sh add-plugin          moodle-plugin-ci add-plugin for each (before "install")
#   catquiz-family.sh copy <moodle-dir>   the same checkouts copied into <moodle-dir> (local check)
#
# Record: $PIN_DIR/extra-plugins.txt (default $RUNNER_TEMP/adele-pins or /tmp/adele-pins) - one line
# per plugin: path, repository@branch, commit, version. Network steps are retried (3 attempts).
set -euo pipefail
mode=${1:?add-plugin or copy}
PIN_DIR=${PIN_DIR:-${RUNNER_TEMP:-/tmp}/adele-pins}
mkdir -p "$PIN_DIR"
record="$PIN_DIR/extra-plugins.txt"
: > "$record"
CATQUIZ_REF=ALiSe-v-1.2.0-legacy
# Order matters: the catquiz model lives inside mod/adaptivequiz.
PLUGINS=(
  "local/wunderbyte_table|Wunderbyte-GmbH/moodle-local_wunderbyte_table|MOODLE_405_DEV"
  "mod/adaptivequiz|ralferlebach/moodle-mod_adaptivequiz|$CATQUIZ_REF"
  "mod/adaptivequiz/catmodel/catquiz|ralferlebach/moodle-adaptivequizcatmodel_catquiz|$CATQUIZ_REF"
  "local/catquiz|ralferlebach/moodle-local_catquiz|$CATQUIZ_REF"
)
retry() {
  local n
  for n in 1 2 3; do "$@" && return 0; echo "::warning::attempt $n failed: $*"; sleep $((n * 5)); done
  return 1
}
# A submodule pinned to a commit its repository no longer has falls back to the repository's
# default branch, with a warning (as local_adele's CI does).
submodules() {
  local dir=$1 key subpath name url
  [[ -f "$dir/.gitmodules" ]] || return 0
  git -C "$dir" config -f .gitmodules --get-regexp '^submodule\..*\.path$' | while read -r key subpath; do
    name=${key#submodule.}; name=${name%.path}
    url=$(git -C "$dir" config -f .gitmodules --get "submodule.$name.url")
    git -C "$dir" submodule update --init --depth 1 -- "$subpath" >/dev/null 2>&1 || {
      echo "::warning::$(basename "$dir"): submodule $subpath is pinned to a commit $url does not have - using its default branch."
      rm -rf "${dir:?}/$subpath"; retry git clone --quiet --depth 1 "$url" "$dir/$subpath"
    }
  done
}
for entry in "${PLUGINS[@]}"; do
  IFS='|' read -r path repo ref <<< "$entry"
  case $mode in
    add-plugin)
      retry moodle-plugin-ci add-plugin --branch "$ref" "$repo"
      dir="moodle-plugin-ci-plugins/$(basename "$repo")" ;;
    copy)
      dir="$PIN_DIR/src_$(basename "$repo")"
      rm -rf "$dir"; retry git clone --quiet --depth 1 --branch "$ref" "https://github.com/$repo.git" "$dir" ;;
    *) echo "unknown mode $mode" >&2; exit 2 ;;
  esac
  submodules "$dir"
  version=$(grep -oE '\$plugin->version *= *[0-9]+' "$dir/version.php" | grep -oE '[0-9]+$' || echo '?')
  printf '%s\t%s@%s\t%s\t%s\n' "$path" "$repo" "$ref" "$(git -C "$dir" rev-parse HEAD)" "$version" | tee -a "$record"
  if [[ $mode == copy ]]; then
    dest="${2:?moodle dir}/$path"
    rm -rf "$dest"; mkdir -p "$dest"
    (cd "$dir" && tar --exclude=.git -cf - .) | tar -xf - -C "$dest"
  fi
done
