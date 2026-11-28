// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The teacher's journey with ADELE AutoGroup, in Moodle's own pages where Moodle owns the action:
 * a rule through the form, activation only from the preview (T21, D10), a manual removal and move
 * in Moodle's group UI that the tool respects (T10, T12), a rename that is kept (T06).
 *
 * Seed first: eval "$(php seed.php)". The site's adhoc tasks are run with Moodle's own CLI.
 *
 * @module     tool_adeleautogroup/autogroup.spec
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { loginAs, open, submitForm } = require('./helpers');

const env = process.env;
const courseId = env.ADELEAUTOGROUP_COURSE_ID;
const learners = (env.ADELEAUTOGROUP_LEARNERS || '').split('|').filter(Boolean);
const toolPage = `/admin/tool/adeleautogroup/index.php?courseid=${courseId}`;

test.skip(!courseId, 'Seed the site first: eval "$(php seed.php)".');
test.describe.configure({ mode: 'serial' });

/**
 * Run the tool's queued adhoc tasks with Moodle's CLI, as cron would.
 *
 * @returns {string} The CLI output.
 */
function runTasks() {
  return execFileSync('php', [
    `${env.ADELEAUTOGROUP_MOODLE_ROOT}/admin/cli/adhoc_task.php`,
    '--execute',
    '--classname=\\tool_adeleautogroup\\task\\reconcile_course',
  ], { encoding: 'utf8' });
}

/**
 * The names in a select of Moodle's group members page.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} groupId The group.
 * @returns {Promise<string>} The text of the current members list.
 */
async function groupMembers(page, groupId) {
  await open(page, `/group/members.php?group=${groupId}`);
  return (await page.locator('select#removeselect').innerText()) || '';
}

/**
 * Pick a person in one of the user selectors of the group members page and press its button.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} select addselect or removeselect.
 * @param {string} name The person's full name.
 * @param {string} button add or remove.
 * @returns {Promise<void>}
 */
async function moveMember(page, select, name, button) {
  const option = page.locator(`select#${select} option`, { hasText: name }).first();
  const value = await option.getAttribute('value');
  await page.locator(`select#${select}`).selectOption(value);
  await page.locator(`#${button}`).click();
  await page.waitForLoadState('domcontentloaded');
}

test.beforeEach(async ({ page }) => {
  await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
});

test('rule through the form, activation only after the preview', async ({ page }) => {
  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-status')).toHaveAttribute('data-active', '0');
  await expect(page.getByTestId('adeleautogroup-structure')).toContainText(env.ADELEAUTOGROUP_LP_NAME);

  await page.getByRole('button', { name: 'Add rule' }).click();
  await page.locator('#id_mode').selectOption('existing');
  await page.locator('#id_groupid').selectOption(env.ADELEAUTOGROUP_G1_ID);
  await page.locator('#id_lpid').selectOption(env.ADELEAUTOGROUP_LP_ID);
  await submitForm(page);
  await expect(page.locator('.alert-success')).toContainText('The rule has been saved.');
  await expect(page.getByTestId('adeleautogroup-rules')).toContainText(env.ADELEAUTOGROUP_G1_NAME);

  // Saving a rule of an inactive course changes nothing.
  runTasks();
  expect(await groupMembers(page, env.ADELEAUTOGROUP_G1_ID)).not.toContain(learners[0]);

  await open(page, toolPage);
  await page.getByRole('button', { name: 'Activate…' }).click();
  await expect(page.locator('[data-count="added"]')).toHaveText(String(learners.length));
  for (const name of learners) {
    await expect(page.getByTestId('adeleautogroup-preview-entries')).toContainText(name);
  }
  // The preview alone wrote nothing.
  expect(await groupMembers(page, env.ADELEAUTOGROUP_G1_ID)).not.toContain(learners[0]);

  await open(page, toolPage);
  await page.getByRole('button', { name: 'Activate…' }).click();
  await page.getByRole('button', { name: 'Continue' }).click();
  await expect(page.locator('.alert-success')).toContainText('The automation is active.');
  await expect(page.getByTestId('adeleautogroup-status')).toHaveAttribute('data-active', '1');

  runTasks();
  const members = await groupMembers(page, env.ADELEAUTOGROUP_G1_ID);
  for (const name of learners) {
    expect(members).toContain(name);
  }
});

test('a removal and move in Moodle\'s group page are respected', async ({ page }) => {
  const moved = learners[0];
  await open(page, `/group/members.php?group=${env.ADELEAUTOGROUP_G1_ID}`);
  await moveMember(page, 'removeselect', moved, 'remove');
  await open(page, `/group/members.php?group=${env.ADELEAUTOGROUP_G2_ID}`);
  await moveMember(page, 'addselect', moved, 'add');

  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-exceptions')).toContainText(moved);
  await page.getByRole('button', { name: 'Run now' }).click();
  runTasks();
  runTasks();

  expect(await groupMembers(page, env.ADELEAUTOGROUP_G1_ID)).not.toContain(moved);
  expect(await groupMembers(page, env.ADELEAUTOGROUP_G2_ID)).toContain(moved);
  expect(await groupMembers(page, env.ADELEAUTOGROUP_G1_ID)).toContain(learners[1]);
});

test('a rename in Moodle\'s group form is kept', async ({ page }) => {
  const renamed = `${env.ADELEAUTOGROUP_G1_NAME} (umbenannt)`;
  await open(page, `/group/group.php?courseid=${courseId}&id=${env.ADELEAUTOGROUP_G1_ID}`);
  await page.locator('#id_name').fill(renamed);
  await submitForm(page);
  await open(page, toolPage);
  await page.getByRole('button', { name: 'Run now' }).click();
  runTasks();
  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-rules')).toContainText(renamed);
  const members = await groupMembers(page, env.ADELEAUTOGROUP_G1_ID);
  expect(members).toContain(learners[1]);
  expect(members).toContain(learners[2]);
  await expect(page.locator('#groupeditform, body')).not.toContainText('Coding error');
});
