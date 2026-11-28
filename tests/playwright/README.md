# tool_adeleautogroup — Playwright tests

Browser journeys against a **live Moodle site** with the ADELE plugins and this tool installed.

* `autogroup.spec.js` — a rule through the form, activation only from the preview, a removal and a
  move in Moodle's own group page that the tool respects, a rename that is kept.
* `accessibility.spec.js` — axe (WCAG 2.1 A/AA, serious and critical fail) on the course page, the
  preview with its confirmation, the rule form and the site overview; labels and focus.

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
