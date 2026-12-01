# tool_adeleautogroup — Playwright tests

Browser journeys against a **live Moodle site** with the ADELE plugins and this tool installed.

* `autogroup.spec.js` — a rule through the form, activation only from the preview, a removal and a
  move in Moodle's own group page that the tool respects, a rename that is kept.
* `accessibility.spec.js` — axe (WCAG 2.1 A/AA, serious and critical fail) on the course page, the
  preview with its confirmation, the rule form and the site overview; labels and focus.
* `audit.spec.js` — the audit of 01.12.2026 on world A of the seed: German and English, the rule
  form with the keyboard only and the focus on an error, the hidden host on every page a teacher
  sees (DOM), the state changing routes over HTTP (GET, missing/wrong sesskey, stale revision,
  learner, another course, foreign ids, repair of a working target), a stale preview in the browser,
  activation by keyboard, a new grouping renamed and deleted in Moodle's forms, and the preview
  under 10 parallel requests (p95 < 3 s; the times are attached to the report). Needs the German
  language pack (the workflow installs it).
* `repair.spec.js` — the re-audit of 2026120100 (P0-03) on world R of the seed: a rule on an
  existing group, the group deleted in Moodle's group page, the replacement linked on the repair
  page, the rule following it, the next run filling it, a second repair refused, deactivation and
  activation from the preview again.

## Run locally

```bash
cd tests/playwright
npm ci                               # @playwright/test 1.49.1
eval "$(php seed.php)"               # new courses, path, learners; prints the exports
export ADELEAUTOGROUP_ADMIN_USER=admin ADELEAUTOGROUP_ADMIN_PASS=…   # for the overview check
npx playwright test
```

`seed.php` creates fresh courses and users on every run. The specs run Moodle's own
`admin/cli/adhoc_task.php` for the tool's tasks, so the test machine needs PHP and the Moodle tree
(`ADELEAUTOGROUP_MOODLE_ROOT`, set by the seed).
