#!/bin/bash
# Release gate (re-audit 2026120101, N01) for exactly one commit ($GITHUB_SHA) of this repository,
# run by release.yml after the checkout; testable locally with a stand-in for `gh` (the gate
# counter-checks of the delivery). Writes its evidence to gate/. Exit 1 on any red check.
#
#  1 pins       every companion pinned (*_ADELE_SHA or *_ADELE_TREE, 40 hex)
#  2 tree       every path the workflows and CI scripts call is in this commit (tools/tree_check.py)
#  3 versions   the pins resolve (adele-companions.sh check) to exactly the versions version.php
#               requires; a tag names the release in version.php
#  4 stories    tools/story_coverage.py
#  5 runs/jobs  CI, browser and integration of exactly this commit successful, every required job
#               "success" (skipped, cancelled, missing = red), in every PHP x DB job the steps
#               PHPUnit, Behat and story coverage "success"
#  6 records    every required job uploaded adele-shas-<job>-<sha>: tool = this commit, every
#               companion = the resolved commit (and tree); the previous builds of the upgrade jobs
#               are shown separately and must be the ones integration.yml names
#  6b counts    what ran, from each job's record (ci-record.sh, <key>.counts): PHPUnit of the tool
#               >= $MIN_PHPUNIT tests OK and Behat >= $MIN_BEHAT scenarios all passed in every PHP x DB
#               job, PHPUnit in coverage, every scenario integration.yml names (scenarios, both
#               upgrade phases) with checks and 0 failed, T20 (three suites) and T18 OK - a required
#               case that did not run is never accepted
#  7 browser    per database at least $MIN_BROWSER passed, none failed, skipped or flaky
set -uo pipefail
: "${GITHUB_SHA:?}" "${GITHUB_REPOSITORY:?}"
MIN_BROWSER=${MIN_BROWSER:-19}
MIN_PHPUNIT=${MIN_PHPUNIT:-94}
MIN_BEHAT=${MIN_BEHAT:-4}
mkdir -p gate
rc=0
red() { echo "::error::$*"; echo "RED $*" >> gate/gate.txt; rc=1; }
green() { echo "ok  $*"; echo "ok  $*" >> gate/gate.txt; }
: > gate/gate.txt

# 1 pins
set -a; . .github/adele-pins.env; set +a
for c in LOCAL MOD ENROL; do
  s="${c}_ADELE_SHA"; t="${c}_ADELE_TREE"
  if [[ ${!s:-} =~ ^[0-9a-f]{40}$ || ${!t:-} =~ ^[0-9a-f]{40}$ ]]; then green "pin ${c,,}_adele ${!s:-}${!t:+tree ${!t}}"
  else red "${c,,}_adele is not pinned (neither ${s} nor ${t})"; fi
done

# 2 tree
if python3 tools/tree_check.py . > gate/tree-check.txt 2>&1; then green "tree check: $(head -1 gate/tree-check.txt)"
else cat gate/tree-check.txt; red "tree check: paths called but not in the commit"; fi

# 3 versions: resolve the pins exactly as the jobs do
version=$(grep -oE '\$plugin->version[[:space:]]*=[[:space:]]*[0-9]+' version.php | grep -oE '[0-9]+$')
release=$(sed -nE "s/^\\\$plugin->release[[:space:]]*=[[:space:]]*'([^']+)'.*/\\1/p" version.php)
if [[ ${GITHUB_REF_TYPE:-} == tag && ${GITHUB_REF_NAME:-} != "v$release" && ${GITHUB_REF_NAME:-} != "v$version" ]]; then
  red "tag ${GITHUB_REF_NAME} names neither v$release nor v$version"
fi
export PIN_DIR="$PWD/gate/pins" VERSION_PHP="$PWD/version.php" OWNER="${GITHUB_REPOSITORY_OWNER:-${GITHUB_REPOSITORY%%/*}}" REF="${REF:-development}"
if bash .github/scripts/adele-companions.sh check > gate/resolve.txt 2>&1; then
  green "companions resolve to the required versions"
else
  cat gate/resolve.txt; red "companions do not resolve to the pins and versions version.php requires"
fi
expected="$PIN_DIR/adele-shas.txt"
for c in local mod enrol; do
  need=$(grep -oE "'${c}_adele'[[:space:]]*=>[[:space:]]*[0-9]+" version.php | grep -oE '[0-9]+$')
  have=$(awk -F'\t' -v c="${c}_adele" '$1 == c {print $4}' "$expected" 2>/dev/null)
  [[ -n "$have" && "$have" == "$need" ]] && green "${c}_adele version $have = required" \
    || red "${c}_adele: the pinned state is ${have:-unresolved}, version.php requires $need"
done

# 4 stories
if python3 tools/story_coverage.py . > gate/story-coverage.txt 2>&1; then green "$(tail -1 gate/story-coverage.txt)"
else cat gate/story-coverage.txt; red "story coverage"; fi

# 5 runs and jobs
declare -A need
need["Moodle Plugin CI Main"]="CI / MOODLE_405_STABLE / PHP 8.2 / pgsql|CI / MOODLE_405_STABLE / PHP 8.2 / mariadb|CI / MOODLE_405_STABLE / PHP 8.3 / pgsql|CI / MOODLE_405_STABLE / PHP 8.3 / mariadb|ADELE dependency versions|Release artefact contents|Coverage|Release gate|Stale files|CI complete"
need["Playwright (ADELE AutoGroup)"]="Browser / pgsql|Browser / mariadb"
need["Integration (ADELE AutoGroup)"]="Scenarios / pgsql|Scenarios / mariadb|Upgrade from 2026112800 / pgsql|Upgrade from 2026112800 / mariadb|Upgrade from 2026120100 / pgsql|Upgrade from 2026120100 / mariadb|T20, T18 full / pgsql|T20, T18 full / mariadb"
records="ci-8.2-pgsql ci-8.2-mariadb ci-8.3-pgsql ci-8.3-mariadb coverage browser-pgsql browser-mariadb scenarios-pgsql scenarios-mariadb upgrade-2026112800-pgsql upgrade-2026112800-mariadb upgrade-2026120100-pgsql upgrade-2026120100-mariadb t20-pgsql t20-mariadb"
: > gate/runs.tsv; : > gate/jobs.tsv
declare -A runid
for wf in "Moodle Plugin CI Main" "Playwright (ADELE AutoGroup)" "Integration (ADELE AutoGroup)"; do
  run=$(gh api "repos/$GITHUB_REPOSITORY/actions/runs?head_sha=$GITHUB_SHA&per_page=100" \
    --jq "[.workflow_runs[] | select(.name == \"$wf\" and .status == \"completed\")] | sort_by(.run_started_at) | last | [.id, .conclusion, .html_url] | @tsv")
  if [[ -z "$run" ]]; then red "$wf: no completed run for $GITHUB_SHA"; continue; fi
  printf '%s\t%s\n' "$wf" "$run" >> gate/runs.tsv
  id=$(cut -f1 <<< "$run"); runid[$wf]=$id
  [[ $(cut -f2 <<< "$run") == success ]] && green "$wf run $id success" || red "$wf: run $id is $(cut -f2 <<< "$run")"
  gh api --paginate "repos/$GITHUB_REPOSITORY/actions/runs/$id/jobs?per_page=100" > "gate/jobs-$id.json"
  jq -r '.jobs[] | [.name, .conclusion] | @tsv' "gate/jobs-$id.json" | sed "s|^|$wf	|" >> gate/jobs.tsv
  IFS='|' read -ra jobs <<< "${need[$wf]}"
  for job in "${jobs[@]}"; do
    c=$(jq -r --arg n "$job" '[.jobs[] | select(.name == $n)] | last | .conclusion // "missing"' "gate/jobs-$id.json")
    [[ "$c" == success ]] && green "$wf: $job" || red "$wf: job \"$job\" is $c"
    if [[ $job == "CI / "* ]]; then
      for step in "PHPUnit tests" "Behat features" "Story coverage T01-T25 (every story has evidence, every reference exists)"; do
        sc=$(jq -r --arg n "$job" --arg s "$step" '[.jobs[] | select(.name == $n)] | last | [.steps[]? | select(.name == $s)] | last | .conclusion // "missing"' "gate/jobs-$id.json")
        [[ "$sc" == success ]] || red "$wf: \"$job\" step \"$step\" is $sc"
      done
    fi
  done
done

# 6 records of every required job
mkdir -p gate/records
for wf in "${!runid[@]}"; do
  gh api --paginate "repos/$GITHUB_REPOSITORY/actions/runs/${runid[$wf]}/artifacts?per_page=100" \
    --jq '.artifacts[] | [.name, .id] | @tsv' >> gate/artifacts.tsv
done
for key in $records; do
  name="adele-shas-$key-$GITHUB_SHA"
  wf=$(for w in "${!runid[@]}"; do
         gh api --paginate "repos/$GITHUB_REPOSITORY/actions/runs/${runid[$w]}/artifacts?per_page=100" \
           --jq ".artifacts[] | select(.name == \"$name\") | .name" | grep -q . && echo "$w"; done | head -1)
  if [[ -z "$wf" ]]; then red "record $key: no artefact $name"; continue; fi
  gh run download "${runid[$wf]}" -n "$name" -D "gate/records/$key" >/dev/null 2>&1 || { red "record $key: download failed"; continue; }
  rec="gate/records/$key/$key.tsv"
  [[ -f "$rec" ]] || { red "record $key: $key.tsv missing in the artefact"; continue; }
  tool=$(awk -F'\t' '$1 == "tool_adeleautogroup" {print $3}' "$rec")
  [[ "$tool" == "$GITHUB_SHA" ]] || red "record $key: tested tool $tool, not $GITHUB_SHA"
  ok=1
  for c in local mod enrol; do
    want=$(awk -F'\t' -v c="${c}_adele" '$1 == c {print $3 "\t" $5}' "$expected" 2>/dev/null)
    got=$(awk -F'\t' -v c="${c}_adele" '$1 == c {print $3 "\t" $5}' "$rec")
    if [[ -z "$got" || "$got" != "$want" ]]; then
      ok=0; red "record $key: ${c}_adele tested $(cut -f1 <<< "${got:-none}"), pinned state $(cut -f1 <<< "${want:-unresolved}")"
    fi
  done
  [[ $ok == 1 && "$tool" == "$GITHUB_SHA" ]] && green "record $key: this commit and the pinned companions"
  if [[ $key == upgrade-* ]]; then
    prev="gate/records/$key/$key.previous.tsv"
    if [[ -f "$prev" ]]; then
      echo "previous build of $key:" >> gate/previous-builds.txt; cat "$prev" >> gate/previous-builds.txt
      from=${key#upgrade-}; from=${from%-*}
      for c in local mod enrol; do
        named=$(python3 - "$from" "$c" <<'PY'
import sys, yaml
d = yaml.safe_load(open('.github/workflows/integration.yml'))
for inc in d['jobs']['upgrade']['strategy']['matrix']['include']:
    if str(inc['from']) == sys.argv[1]:
        print(inc[sys.argv[2]])
PY
)
        used=$(awk -F'\t' -v c="${c}_adele" '$1 == c {print $3}' "$prev")
        [[ "$used" == "$named" ]] || red "record $key: previous ${c}_adele $used, integration.yml names $named"
      done
    else
      red "record $key: no record of the previous build"
    fi
  fi
done

# 6b what actually ran (counts in the records)
named_scenarios() {  # the IDs integration.yml passes to run.sh in a job
  python3 - "$1" <<'PY'
import re, sys, yaml
d = yaml.safe_load(open('.github/workflows/integration.yml'))
ids = []
for st in d['jobs'][sys.argv[1]]['steps']:
    run = str(st.get('run', ''))
    if 'tests/integration/run.sh' in run:
        tail = run.split('run.sh', 1)[1].replace('\\\n', ' ')
        ids += re.findall(r'\b[A-Z][0-9]{2}[A-Z]?\b', tail)
print(' '.join(ids))
PY
}
need() {  # key kind name min - one line of <key>.counts: kind name >= min and ok
  local f="gate/records/$1/$1.counts" got
  if [[ ! -f $f ]]; then red "counts $1: no $1.counts in the record (nothing proves the tests ran)"; return; fi
  got=$(awk -F'\t' -v k="$2" -v n="$3" '$1 == k && $2 == n {print $3 "\t" $4}' "$f" | tail -1)
  if [[ -z $got ]]; then red "counts $1: $2 $3 did not run"
  elif [[ $(cut -f2 <<< "$got") != ok || $(cut -f1 <<< "$got") -lt $4 ]]; then
    red "counts $1: $2 $3 = $(cut -f1 <<< "$got") ($(cut -f2 <<< "$got")), needs >= $4 and ok"
  else echo "ok  counts $1: $2 $3 $(cut -f1 <<< "$got")" >> gate/gate.txt; fi
}
for key in $records; do
  [[ -d "gate/records/$key" ]] || continue  # already red in 6
  case $key in
    ci-*) need "$key" phpunit phpunit "$MIN_PHPUNIT"; need "$key" behat scenarios "$MIN_BEHAT" ;;
    coverage) need "$key" phpunit phpunit "$MIN_PHPUNIT" ;;
    scenarios-*) for id in $(named_scenarios scenarios); do need "$key" scenario "$id" 1; done ;;
    upgrade-*) for id in $(named_scenarios upgrade); do need "$key" scenario "$id" 1; done ;;
    t20-*) for suite in local_adele_testsuite mod_adele_testsuite enrol_adele_testsuite; do
             need "$key" phpunit "t20-$suite" 1; done
           need "$key" phpunit t18-phpunit 1 ;;
  esac
done
grep -q '^RED counts' gate/gate.txt || green "counts: every required case ran (PHPUnit, Behat, scenarios, T20, T18)"

# 7 browser results per database
for db in pgsql mariadb; do
  id=${runid["Playwright (ADELE AutoGroup)"]:-}
  [[ -n "$id" ]] || { red "browser $db: no run"; continue; }
  art=$(gh api "repos/$GITHUB_REPOSITORY/actions/runs/$id/artifacts?per_page=100" \
    --jq "[.artifacts[] | select(.name | startswith(\"playwright-report-tool_adeleautogroup-$db-\"))] | last | .name")
  [[ -n "$art" && "$art" != null ]] || { red "browser $db: no report artefact"; continue; }
  gh run download "$id" -n "$art" -D "gate/browser-$db" >/dev/null 2>&1
  res=$(find "gate/browser-$db" -name results.json | head -1)
  [[ -n "$res" ]] || { red "browser $db: no results.json"; continue; }
  read -r ok bad skip flaky < <(jq -r '.stats | "\(.expected) \(.unexpected) \(.skipped) \(.flaky)"' "$res")
  echo "browser $db: passed=$ok failed=$bad skipped=$skip flaky=$flaky" >> gate/browser.txt
  if (( ok >= MIN_BROWSER && bad == 0 && skip == 0 && flaky == 0 )); then green "browser $db: $ok passed, none failed, skipped or flaky"
  else red "browser $db: passed=$ok failed=$bad skipped=$skip flaky=$flaky (needs >= $MIN_BROWSER, 0, 0, 0)"; fi
done

{ echo "### Release gate ${GITHUB_SHA}"; echo; echo '```'; cat gate/gate.txt; echo '```'; } >> "${GITHUB_STEP_SUMMARY:-/dev/null}"
[[ $rc == 0 ]] && echo "RELEASE GATE GREEN" || echo "RELEASE GATE RED"
exit $rc
