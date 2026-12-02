# Integration scenarios (audit 01.12.2026, re-audits 2026120100 and 2026120101)

The audit's manual evidence as automated scenarios on a **disposable** Moodle site. They create
courses, users and enrolments and run Moodle's task CLI; never run them on a production site.

| Scenario | Audit | What it proves |
|---|---|---|
| M01 | D10, T21, T22 | only the activated course changes; the preview writes nothing; a paused course takes no change from old tasks; a manual removal during the pause holds |
| M02 | D03, D04, D05 | only sources that qualified are stored; the final unenrolment removes exactly the own membership; a new phase only on a real new qualification; counter-test: effective then suspended keeps the group |
| M03 | D05, D06 | a move G1→G2 by hand: G2 untouched, the new G1 membership is foreign and never removed; core's clean-up is not a removal by the tool |
| M04 | L03, L04 | rename, take out of the grouping, delete the grouping, edit the rule: ids stable, no re-assignment, missing grouping visible, nothing re-created |
| M05 | L09 | a hidden host's name in no group name, preview, label or inventory (the DOM check is `tests/playwright/audit.spec.js`) |
| M06 | Privacy | after a deletion: no re-adding, no take-over; a later enrolment is a new start |
| M07 | T13, T22 | two processes with a barrier: remove/re-add between snapshot and change (the foreign membership stays); a rule change waits for the run and the old revision is discarded |
| M08 | no-op | an unchanged course reconciled twice: only RUN rows change |
| L01 | T17, T25 | deactivate/reactivate, backup/restore, course copy, uninstall/reinstall with an enforced id reuse |
| U01A/U01B | AG-01/06 | a fixture on the previous build, the upgrade, a no-op first run, the protections on old records |
| U02A/U02B | E1, P0-04 | on the previous build A effective and B never effective, the upgrade marks both as legacy; A finally gone: B keeps the phase (E1); after the confirmed review the phase ends and the own membership goes |
| U03A/U03B | N02 | on the previous build, rules with removal on (G1) and off (G0): A the tool's own rows, C marked rows of exactly the second of the installation and of the record (a reused itemid of an earlier installation), D removed and added again by hand; after the upgrade A is proven and taken over, C is unclear and foreign at once (named on the course page), D stays the person's own; when the phases end only A's row in G1 goes |
| P01 | E2, P0-05 | two processes: a privacy deletion while a run is between its plan and its change; the deletion waits for the course lock, no record comes back, the membership stays as it was |
| G01 | P0-03 | the group of an existing-group rule is deleted and repaired twice (link, create): the rule follows, the new group gets the members, another rule's group and exception stay, reactivation works |
| X01 | P1-06, local #20 | query plan of local_adele's inverse API with 200 and 2000 unrelated paths and 3 relevant ones (EXPLAIN ANALYZE / ANALYZE FORMAT=JSON): exactly the relevant paths, same reads, index access, same rows looked at; the old LIKE search for comparison |
| C01 | N03 (a) | two processes: the sweep has read that a hold expired and waits before the course lock; a second privacy request extends the hold; the sweep reads again under the lock and keeps it |
| C02 | N03 (b) | two processes: the ledger retention waits before the course lock while a run starts an ended phase again; nothing of the record or its sources is lost |
| C03 | N03 (c) | two processes: a run is adding a person (course lock held) while all users' data is deleted through the privacy API; the deletion waits and includes the new person |
| X02 | N04, local #20 | two processes at local_adele's node index: (a) two saves of one path, (b) rebuild listed, then a save, (c) rebuild listed, then a delete, (d) rebuild holds a path's lock while it is saved, (e) two refreshes at once: index = stored JSON, no duplicate key, no error |
| X03 | N04, T21 | the preview on a deliberately stale index (a stale row, a missing row) changes no table; the inverse API leaves the stale hit out |

Snapshots are taken with the auditor's read-only tool (`audit/`, unchanged, SHA-256 in
`audit/PROVENANCE.md`) through a read-only database account. `AG_snapshot.sql` reads
`groups.enablemessaging`, which Moodle 4.5 does not have; `run.sh` uses a copy in which only that
expression is replaced and records the diff (`00-audit-tools-abweichung.diff`).

```sh
export ADELEAUTOGROUP_INTEGRATION=writes-test-data
export AG_DRIVER=pgsql AG_DATABASE=moodle AG_CONNECTION="-h 127.0.0.1 -U ag_audit"   # .pgpass
# or: AG_DRIVER=mariadb AG_CONNECTION="--defaults-extra-file=/path/ro.cnf"
bash tests/integration/run.sh /path/to/moodle /path/to/evidence M01 M02 M03 M04 M05 M06 M07 M08 L01 P01 G01 X01 C01 C02 C03 X02 X03
```

Every scenario writes its snapshots (`*.tsv`), diffs, process logs, its log and a result file with
one PASS/FAIL line per check; `00-summary.txt` sums up. U01A/U02A/U03A run on a previous build
(2026112800 or 2026120100, with `tests/integration` and `tests/fixtures` of this build copied into
it), then the code is replaced, the site upgraded and U01B/U02B/U03B/M08 run. The two-process
scenarios start `race_runner.php` (process A, stops at a barrier at a point of a test seam) and
`race_worker.php` (process B) as separate PHP processes; the barrier is a pair of files, the
waiting is bounded (`--wait`), no sleep decides the order. `ci/site.sh` installs a site and the
read-only account as the workflow does.
