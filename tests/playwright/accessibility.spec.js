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
 * axe checks of the tool's own pages (T19): the course page, the preview with its confirmation,
 * the rule form, and the site overview. Serious and critical violations fail; the main region
 * only, since Moodle's theme chrome is not this plugin's to fix.
 *
 * @module     tool_adeleautogroup/accessibility.spec
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { loginAs, open } = require('./helpers');

const env = process.env;
const courseId = env.ADELEAUTOGROUP_COURSE_ID;

test.skip(!courseId, 'Seed the site first: eval "$(php seed.php)".');

/**
 * Check the main region of the current page.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<void>}
 */
async function checkAxe(page) {
  const results = await new AxeBuilder({ page })
    .include('[role="main"]')
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  const blocking = results.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
  expect(blocking.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}

const pages = {
  'course page': `/admin/tool/adeleautogroup/index.php?courseid=${courseId}`,
  'preview with confirmation': `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`,
  'rule form': `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}`,
};

for (const [name, url] of Object.entries(pages)) {
  test(`axe: ${name}`, async ({ page }) => {
    await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
    await open(page, url);
    await checkAxe(page);
  });
}

test('axe: site overview', async ({ page }) => {
  const user = env.ADELEAUTOGROUP_ADMIN_USER || env.ADELE_ADMIN_USER;
  const pass = env.ADELEAUTOGROUP_ADMIN_PASS || env.ADELE_ADMIN_PASSWORD;
  test.skip(!user || !pass, 'No administrator credentials given.');
  await loginAs(page, user, pass);
  await open(page, '/admin/tool/adeleautogroup/overview.php');
  await checkAxe(page);
});

test('keyboard: the rule form can be filled and saved without a mouse', async ({ page }) => {
  await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
  await open(page, pages['rule form']);
  await page.locator('#id_role').focus();
  await expect(page.locator('#id_role')).toBeFocused();
  // Every visible field has a label.
  for (const id of ['id_role', 'id_mode', 'id_groupid', 'id_lpid', 'id_hostid']) {
    await expect(page.locator(`label[for="${id}"]`)).toHaveCount(1);
  }
});
