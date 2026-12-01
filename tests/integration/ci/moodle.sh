#!/bin/bash
# Clone Moodle at the pinned branch (PIN_MOODLE_BRANCH) and, if pinned, exactly PIN_MOODLE_SHA.
set -euo pipefail
branch=${PIN_MOODLE_BRANCH:?PIN_MOODLE_BRANCH}
for attempt in 1 2 3; do
  rm -rf moodle
  if git clone -q --depth 1 --branch "$branch" https://github.com/moodle/moodle.git moodle; then break; fi
  [[ $attempt -lt 3 ]] || exit 1
  sleep $(( attempt * 10 ))
done
if [[ -n "${PIN_MOODLE_SHA:-}" ]]; then
  git -C moodle fetch -q --depth 1 origin "$PIN_MOODLE_SHA"
  git -C moodle -c advice.detachedHead=false checkout -q "$PIN_MOODLE_SHA"
fi
echo "moodle $branch at $(git -C moodle rev-parse HEAD)"
