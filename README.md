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
* `local_adele`, `mod_adele` and `enrol_adele` at version 2026112800 or newer, `enrol_adele`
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
  retention, and an overview of all configured courses (counts only).

| Capability | Context | Default | Use |
|---|---|---|---|
| `tool/adeleautogroup:view` | course | editing teacher, manager | see the course page |
| `tool/adeleautogroup:manage` | course | editing teacher, manager | rules, activation, repair, reset — always together with `moodle/course:managegroups` |
| `tool/adeleautogroup:overview` | system | manager | site overview |

Every change is a POST with sesskey.


How it runs
-----------

Events (enrolments, roles, learning paths, mod_adele activities, group changes) only queue an
ad-hoc task per active course; the task reconciles the course under a course lock and only for the
configuration revision it was queued under. A scheduled sweep (every 15 minutes, time-boxed)
catches anything an event missed. CLI: `php admin/tool/adeleautogroup/cli/reconcile.php --courseid=ID
[--preview]` or `--all`.


Privacy, backup, uninstall
--------------------------

* Privacy provider: the tool's own membership and source records (per course), and the author of
  configuration changes. Group memberships belong to `core_group`.
* Backup/restore and course copy: the tool's configuration is not backed up; a restored or copied
  course is inactive and has no rules. Groups are restored by Moodle.
* Uninstall removes the tool's tables only. Groups and memberships stay; memberships marked with
  the tool's component can still be removed by hand.


Development
-----------

* PHPUnit: `vendor/bin/phpunit --testsuite tool_adeleautogroup_testsuite` (on both databases).
* Behat: `--tags=@tool_adeleautogroup`.
* Playwright: `tests/playwright/` — `eval "$(php seed.php)" && npx playwright test`.
* `make check` runs the local quality gates.

Specification and design: `docs/Lastenheft.md`, `docs/Pflichtenheft.md`, `docs/architektur.md`,
`docs/testabdeckung.md`.


License
-------

GNU GPL v3 or later.
