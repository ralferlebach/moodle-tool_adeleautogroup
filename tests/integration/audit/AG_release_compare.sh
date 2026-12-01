#!/usr/bin/env bash
# Compare a delivered ZIP to git archive of the exact target commit (export-ignore respected).
# Does not change the checkout or extract any archive onto the filesystem.
set -euo pipefail
if (( $# != 3 )); then
  echo "Usage: $0 REPO_DIRECTORY FULL_COMMIT_SHA RELEASE_ZIP" >&2; exit 2
fi
repo=$1; sha=$2; zip=$3
[[ $sha =~ ^[0-9a-fA-F]{40}$ ]] || { echo 'Provide a complete commit SHA' >&2; exit 2; }
[[ -f $zip ]] || { echo 'ZIP missing' >&2; exit 2; }
actual=$(git -C "$repo" rev-parse --verify "$sha^{commit}")
[[ ${sha,,} == "$actual" ]] || exit 2
umask 077
tmp=$(mktemp -d); trap 'rm -rf -- "$tmp"' EXIT
export LC_ALL=C
git -C "$repo" archive --format=zip --prefix=adeleautogroup/ "$actual" > "$tmp/reference.zip"
for f in "$tmp/reference.zip" "$zip"; do unzip -tq "$f" >&2; done
# Fail on duplicate file paths, and compare the file names exactly (directories are immaterial).
for which in reference actual; do
  if [[ $which == reference ]]; then f="$tmp/reference.zip"; else f="$zip"; fi
  unzip -Z1 "$f" | awk '!/\/$/' | sort > "$tmp/$which.list"
  if [[ -s "$tmp/$which.list" ]] && [[ -z $(uniq -d "$tmp/$which.list") ]]; then :; else
    echo "Empty or duplicate file list: $which" >&2; exit 1
  fi
done
printf 'Commit: %s\n' "$actual"
sha256sum -- "$zip"
diff -u "$tmp/reference.list" "$tmp/actual.list"
fail=0
while IFS= read -r entry; do
  # Reject glob metacharacters in paths: unzip -p uses pattern matching.
  if [[ $entry == *'['* || $entry == *']'* || $entry == *'?'* || $entry == *'*'* || $entry != adeleautogroup/* ]]; then
    echo "Unsupported archive entry: $entry" >&2; exit 2
  fi
  a=$(unzip -p "$tmp/reference.zip" "$entry" | sha256sum)
  b=$(unzip -p "$zip" "$entry" | sha256sum)
  if [[ $a != "$b" ]]; then printf 'CONTENT_MISMATCH %s\n' "$entry"; fail=1; fi
done < "$tmp/reference.list"
(( fail == 0 )) || exit 1
printf 'PASS: %s exported files byte-identical (file paths and SHA-256 contents).\n' "$(wc -l < "$tmp/reference.list")"
