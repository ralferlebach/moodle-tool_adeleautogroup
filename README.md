moodle-tool_adeleautogroup — ADELE AutoGroup
=============================================

Puts the participants of ADELE learning paths into Moodle groups of a course — on the teacher's
explicit opt-in, after a preview, and without ever taking a manual decision back.

Part of the ADELE family: `local_adele` (learning paths), `mod_adele` (embedding in host courses),
`enrol_adele` (enrolments), and this optional admin tool. No ADELE plugin depends on it.


Requirements
------------

* Moodle 4.5 (MOODLE_405_STABLE). No claim for Moodle 5.x (decision D08).
* PHP 8.2 or 8.3. MariaDB or PostgreSQL.
* `local_adele`, `mod_adele` and `enrol_adele` at version 2026120100 or newer (local_adele #20: inverse read API), `enrol_adele`
  enabled. Without them, or with `enrol_adele` disabled, the tool changes nothing and says why.


Installation
------------

Copy to `admin/tool/adeleautogroup` and run the upgrade (`admin/cli/upgrade.php`). Installing does
not activate any course.


What it does
------------

A course takes part in up to two roles, switched on separately:

* **Target course** (default): the course is a node course of learning paths. People whom
  `enrol_adele` enrolled here for a path qualify.
* **Host course**: a learning path is embedded here with `mod_adele`. People whom `enrol_adele`
  enrolled here as host learners qualify.

Rules say which group a qualifying person goes into:

| Mode | Group |
|---|---|
| Existing group | one chosen group, for a learning path, a host course, or a pair of both |
| One group per learning path | created by the tool, named by a pattern |
| One group per host course | created by the tool (target role) |
| One group per path and host course | created by the tool (target role) |

A host course in a rule means: the person also takes part in that host course **by their own
right** — an own, effective enrolment there (not one made by ADELE) and a graded role there
(local_adele's definition of a participant).

The rules for keeping hands off:

* Nothing happens until the course is **activated** — from the confirmation under the preview.
* The tool adds people with Moodle's Groups API and marks the membership as its own
  (`component = tool_adeleautogroup`).
* Somebody **removed by hand** is not added back while the enrolment that carried them lasts — also
  not after suspension and reactivation. The exception ends with the final unenrolment from every
  source, or when a teacher resets it.
* Memberships the tool did not create are never taken over or removed.
* **Remove** is off by default. When it is on, the tool removes only its own membership, only after
  the final unenrolment of every source. Suspension or expiry never removes.
* Groups and groupings are **never deleted**. Renaming them is kept. A deleted group is not created
  again: its target shows "Group missing" until a teacher repairs it.
* A name that is already taken blocks the target until a teacher links a group or picks a name.
* Group messaging stays off; visibility and participation are Moodle's defaults.


Pages and capabilities
----------------------

* Course: *More → ADELE – automatic groups* (`/admin/tool/adeleautogroup/index.php?courseid=…`) —
  status, roles, learning paths of the course, rules, target groups, manual exceptions, last runs.
* Preview (`preview.php`) — the same reconciliation code with nothing written.
* Site administration → Plugins → Admin tools → ADELE AutoGroup — name patterns, sweep budget, run
  retention, changes per run (`maxchanges`, default 1000), retention of ended records
  (`ledgerretention`, days, default 365, 0 keeps them), and an overview of all configured courses
  (counts only).

| Capability | Context | Default | Use |
|---|---|---|---|
| `tool/adeleautogroup:view` | course | editing teacher, manager | see the course page |
| `tool/adeleautogroup:manage` | course | editing teacher, manager | rules, activation, repair, reset — always together with `moodle/course:managegroups` |
| `tool/adeleautogroup:overview` | system | manager | site overview |

Every change is a POST with sesskey; a link (GET) never changes anything. Activating, deactivating,
deleting a rule, resetting an exception and repairing need an explicit confirmation; activating
needs it under the preview of the current configuration (a change since the preview refuses it)
and at least one enabled, valid rule.


How it runs
-----------

Events (enrolments, roles, learning paths, mod_adele activities, group changes) only queue an
ad-hoc task per active course; the task reconciles the course under a course lock and only for the
configuration revision it was queued under. A scheduled sweep (every 15 minutes, time-boxed)
catches anything an event missed. A run makes at most `maxchanges` group changes and continues in a
follow-up task; a person whose change fails is rolled back completely and retried a minute later.
CLI: `php admin/tool/adeleautogroup/cli/reconcile.php --courseid=ID [--preview]` or `--all`.

Group names never contain the name of a host course that is hidden (itself or by its category);
such a host appears as `#<id>`. Groups created by 2026112800 or earlier may still carry such a
name: `php admin/tool/adeleautogroup/cli/audit_names.php` lists them (read only); rename them by
hand.


Privacy, backup, uninstall
--------------------------

* Privacy provider: the tool's own membership and source records (per course), and the author of
  configuration changes. Group memberships belong to `core_group`. After a deletion the tool keeps a
  *hold* (course, person, time) while the person still has an ADELE enrolment in the course: it
  neither adds the person again nor takes over or removes the membership. The hold ends with the
  last ADELE enrolment in the course.
* Backup/restore and course copy: the tool's configuration is not backed up; a restored or copied
  course is inactive and has no rules. Groups are restored by Moodle.
* Uninstall removes the tool's tables only. Groups and memberships stay; memberships marked with
  the tool's component can still be removed by hand. After a reinstallation such markers are never
  taken for the tool's own (a marker counts only if it was added after the tool's record), even
  when an id is used again.


Development
-----------

* PHPUnit: `vendor/bin/phpunit --testsuite tool_adeleautogroup_testsuite` (on both databases).
* Behat: `--tags=@tool_adeleautogroup`.
* Playwright: `tests/playwright/` — `eval "$(php seed.php)" && npx playwright test`.
* Integration (the audit's evidence M01–M08, upgrade U01, lifecycle L01) on a disposable site:
  `tests/integration/run.sh` (see `tests/integration/README.md`); in CI: `integration.yml`.
* Story coverage T01–T25: `tests/stories.json`, checked by `tools/story_coverage.py`.
* `make check` runs the local quality gates.
* Release: `release.yml` accepts a commit only with pinned companions (`.github/adele-pins.env`) and
  green CI, Playwright and integration runs of exactly that commit; it builds the archive from git
  and compares it byte for byte (`tests/integration/audit/AG_release_compare.sh`).

Specification and design: `docs/Lastenheft.md`, `docs/Pflichtenheft.md`, `docs/architektur.md`,
`docs/testabdeckung.md`.


License
-------

GNU GPL v3 or later.
