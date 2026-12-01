/*
 * This file is part of Moodle - https://moodle.org/
 *
 * Moodle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Moodle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Moodle.  If not, see <https://www.gnu.org/licenses/>.
 */

/*
 * Repair of a rule on an existing group in the browser (re-audit 01.12.2026, P0-03, AG-02 AK2), on
 * world R of seed.php: the course is activated from the preview, the group of the rule is deleted
 * in Moodle's own group page, the repair page links the replacement group, the rule then names
 * it, the next run fills it, a second repair is refused and the course can be deactivated and
 * activated again from the preview.
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { loginAs, open, submitForm } = require('./helpers');

const env = process.env;
const courseId = env.ADELEAUTOGROUP_R_COURSE_ID;
const toolPage = `/admin/tool/adeleautogroup/index.php?courseid=${courseId}`;
const previewPage = `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`;

test.skip(!courseId, 'Seed the site first: eval "$(php seed.php)".');
test.describe.configure({ mode: 'serial' });

/**
 * The tool's English strings, read from the plugin's own language file.
 *
 * @returns {Object<string, string>} key => string.
 */
function strings() {
  const file = path.join(__dirname, '..', '..', 'lang', 'en', 'tool_adeleautogroup.php');
  const result = {};
  for (const m of fs.readFileSync(file, 'utf8').matchAll(/^\$string\['([^']+)'\] = '((?:[^'\\]|\\.)*)';$/gm)) {
    result[m[1]] = m[2].replace(/\\'/g, "'").replace(/\\\\/g, '\\');
  }
  return result;
}
const en = strings();

/**
 * Run the tool's queued adhoc tasks with Moodle's CLI, as cron would.
 *
 * @returns {string} The output.
 */
function runTasks() {
  return execFileSync('php', [
    `${env.ADELEAUTOGROUP_MOODLE_ROOT}/admin/cli/adhoc_task.php`,
    '--execute',
    '--classname=\\tool_adeleautogroup\\task\\reconcile_course',
  ], { encoding: 'utf8' });
}

/**
 * The members Moodle's group overview lists in the row of one group of course R.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} group The group name.
 * @returns {Promise<string>} The members cell of the group's row, '' if the group has no row.
 */
async function membersOf(page, group) {
  await open(page, `/group/overview.php?id=${courseId}`);
  const row = page.locator('[role="main"] tr').filter({ has: page.locator('td:first-child', { hasText: group }) });
  if (await row.count() === 0) {
    return '';
  }
  return row.first().locator('td').nth(1).innerText();
}

/**
 * Activate course R from the current preview.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<void>}
 */
async function activateFromPreview(page) {
  await open(page, previewPage);
  await expect(page.locator('.alert-danger, .alert-error')).toHaveCount(0);
  await page.getByRole('button', { name: 'Continue' }).click();
  await expect(page.locator('.alert-success')).toContainText(en.activated);
}

test.beforeEach(async ({ page }) => {
  await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
});

test('a rule on an existing group: activated, the group filled', async ({ page }) => {
  await activateFromPreview(page);
  runTasks();
  expect(await membersOf(page, env.ADELEAUTOGROUP_R_GROUP_NAME)).toContain(env.ADELEAUTOGROUP_R_LEARNER);
});

test('the group is deleted in Moodle, linked to a replacement on the repair page, and filled', async ({ page }) => {
  // Deleted in Moodle's own group page.
  await open(page, `/group/delete.php?courseid=${courseId}&groups=${env.ADELEAUTOGROUP_R_GROUP_ID}`);
  await page.locator('[role="main"]').getByRole('button', { name: 'Yes' }).click();
  await open(page, toolPage);
  const missing = page.getByTestId('adeleautogroup-targets').locator('[data-targetid][data-status="missing"]');
  await expect(missing).toHaveCount(1);
  expect(await membersOf(page, env.ADELEAUTOGROUP_R_GROUP_NAME)).toBe('');
  expect(await membersOf(page, env.ADELEAUTOGROUP_R_REPLACEMENT_NAME)).not.toContain(env.ADELEAUTOGROUP_R_LEARNER);
  await open(page, toolPage);
  const oldTargetId = await missing.getAttribute('data-targetid');

  // The repair page opens for a target of an existing-group rule (it threw before: P0-03).
  await page.getByTestId('adeleautogroup-targets').getByRole('link', { name: en.repair }).click();
  await expect(page.locator('h2', { hasText: en.repair })).toBeVisible();
  await page.locator('#id_repairmode').selectOption('link');
  await page.locator('#id_groupid').selectOption({ label: env.ADELEAUTOGROUP_R_REPLACEMENT_NAME });
  await page.locator('#id_confirmrepair').check();
  await submitForm(page);
  await expect(page.locator('.alert-success')).toBeVisible();

  // The rule names the replacement, the target works, nothing is missing any more.
  await expect(page.getByTestId('adeleautogroup-rules')).toContainText(env.ADELEAUTOGROUP_R_REPLACEMENT_NAME);
  await expect(page.getByTestId('adeleautogroup-targets').locator('[data-status="missing"]')).toHaveCount(0);
  await expect(page.getByTestId('adeleautogroup-targets').locator('[data-status="ok"]')).toHaveCount(1);

  // The repair queued a run; it fills the replacement.
  runTasks();
  expect(await membersOf(page, env.ADELEAUTOGROUP_R_REPLACEMENT_NAME)).toContain(env.ADELEAUTOGROUP_R_LEARNER);

  // A second repair is refused: the old target is gone, the new one works.
  const again = await page.request.get(`/admin/tool/adeleautogroup/repair.php?courseid=${courseId}&targetid=${oldTargetId}`);
  expect(await again.text()).not.toContain('id_confirmrepair');
  await open(page, toolPage);
  const okId = await page.getByTestId('adeleautogroup-targets').locator('[data-status="ok"]').first()
    .getAttribute('data-targetid');
  const ok = await page.request.get(`/admin/tool/adeleautogroup/repair.php?courseid=${courseId}&targetid=${okId}`);
  const html = await ok.text();
  expect(html).not.toContain('id_confirmrepair');
  expect(html).toContain(en.repair_notneeded);
});

test('after the repair the course is deactivated and activated again from the preview', async ({ page }) => {
  await open(page, toolPage);
  await page.getByRole('button', { name: en.deactivate }).click();
  await expect(page.locator('[role="main"]')).toContainText(en.confirm_deactivate);
  await page.getByRole('button', { name: 'Confirm' }).click();
  await expect(page.getByTestId('adeleautogroup-status')).toHaveAttribute('data-active', '0');
  await activateFromPreview(page);
  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-status')).toHaveAttribute('data-active', '1');
  runTasks();
  expect(await membersOf(page, env.ADELEAUTOGROUP_R_REPLACEMENT_NAME)).toContain(env.ADELEAUTOGROUP_R_LEARNER);
});
