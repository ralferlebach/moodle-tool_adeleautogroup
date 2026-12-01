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
 * Browser and HTTP evidence of the audit of 01.12.2026 (AG-02, AG-05, T18, T19), on world A of
 * seed.php: real keyboard use and the focus on errors, German and English, the state changing
 * routes over HTTP (GET, missing or wrong sesskey, another course, a learner, foreign ids, a stale
 * preview), the hidden host on every page a teacher of the target course sees, automatic groups
 * in a new grouping that is renamed and deleted, and the preview under 10 parallel requests.
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { loginAs, open, submitForm } = require('./helpers');

const env = process.env;
const courseId = env.ADELEAUTOGROUP_A_COURSE_ID;
const toolPage = `/admin/tool/adeleautogroup/index.php?courseid=${courseId}`;
const hiddenName = env.ADELEAUTOGROUP_A_HIDDEN_NAME || '';

test.skip(!courseId, 'Seed the site first: eval "$(php seed.php)".');
test.describe.configure({ mode: 'serial' });

/**
 * The tool's strings of a language, read from the plugin's own language file.
 *
 * @param {string} lang en or de.
 * @returns {Object<string, string>} key => string.
 */
function strings(lang) {
  const file = path.join(__dirname, '..', '..', 'lang', lang, 'tool_adeleautogroup.php');
  const result = {};
  for (const m of fs.readFileSync(file, 'utf8').matchAll(/^\$string\['([^']+)'\] = '((?:[^'\\]|\\.)*)';$/gm)) {
    result[m[1]] = m[2].replace(/\\'/g, "'").replace(/\\\\/g, '\\');
  }
  return result;
}
const en = strings('en');
const de = strings('de');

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
 * The message of Moodle's error page, or '' if the page is none.
 *
 * @param {import('@playwright/test').APIResponse} response The response.
 * @returns {Promise<string>}
 */
async function errorOf(response) {
  const html = await response.text();
  const m = html.match(/<p class="errormessage">([\s\S]*?)<\/p>/);
  return m ? m[1].replace(/<[^>]+>/g, '').replace(/&#0?39;/g, "'").trim() : '';
}

/**
 * The sesskey of the logged-in page.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<string>}
 */
async function sesskey(page) {
  // On a page of this site, after its scripts have set M.cfg (right after the login the browser may
  // still be on its way to the dashboard).
  if (!/\/admin\/tool\/adeleautogroup\/|\/my\//.test(page.url())) {
    await open(page, '/my/');
  }
  await page.waitForFunction(() => window.M && window.M.cfg && window.M.cfg.sesskey);
  return page.evaluate(() => window.M.cfg.sesskey);
}

/**
 * Whether course A is active, as its course page says.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<string>} '1' or '0'.
 */
async function active(page) {
  await open(page, toolPage);
  return page.getByTestId('adeleautogroup-status').getAttribute('data-active');
}

/**
 * The current revision of course A, from the confirmation form of the preview.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<string>}
 */
async function revision(page) {
  await open(page, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`);
  return page.locator('form[action*="action.php"] input[name="revision"]').getAttribute('value');
}

/**
 * Move the keyboard focus to an element by pressing Tab (at most 60 times).
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} selector The element.
 * @returns {Promise<void>}
 */
async function tabTo(page, selector) {
  for (let i = 0; i < 60; i++) {
    if (await page.locator(selector).evaluate((el) => el === document.activeElement)) {
      return;
    }
    await page.keyboard.press('Tab');
  }
  throw new Error(`Tab never reached ${selector}`);
}

/**
 * Choose an option of a focused select with the arrow keys only.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} selector The select.
 * @param {string} value The value wanted.
 * @returns {Promise<void>}
 */
async function arrowTo(page, selector, value) {
  await tabTo(page, selector);
  for (let i = 0; i < 30; i++) {
    if ((await page.locator(selector).inputValue()) === value) {
      return;
    }
    await page.keyboard.press('ArrowDown');
  }
  throw new Error(`${selector} never reached ${value}`);
}

test.beforeEach(async ({ page }) => {
  await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
});

test('German and English: the pages use the language files, no string is missing', async ({ page }) => {
  for (const [lang, s] of [['de', de], ['en', en]]) {
    await open(page, `${toolPage}&lang=${lang}`);
    await expect(page.locator('[role="main"] h2').first()).toHaveText(s.coursepage);
    await expect(page.locator('body')).not.toContainText('[[');
    await open(page, `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}&lang=${lang}`);
    await expect(page.locator('label[for="id_mode"]')).toContainText(s.rule_mode);
    await expect(page.locator('body')).not.toContainText('[[');
  }
  expect(de.coursepage).not.toEqual(en.coursepage);
});

test('keyboard: an invalid rule shows its error at the field, a valid one is saved with keys only', async ({ page }) => {
  await open(page, `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}`);
  // Existing group without a group: the error is announced and the focus goes to the field.
  await page.locator('#id_role').focus();
  await arrowTo(page, '#id_mode', 'existing');
  await tabTo(page, '#id_submitbutton');
  await page.keyboard.press('Enter');
  const error = page.locator('#id_error_groupid');
  await expect(error).toBeVisible();
  await expect(error).toContainText(/\S/);
  await expect(page.locator('#id_groupid')).toBeFocused();
  await expect(page.locator('#id_groupid')).toHaveAttribute('aria-describedby', /id_error_groupid/);

  // A valid rule: one group per learning path in a new grouping - keys only.
  await open(page, `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}`);
  await page.locator('#id_role').focus();
  await arrowTo(page, '#id_mode', 'per_path');
  await arrowTo(page, '#id_groupingmode', 'new');
  await tabTo(page, '#id_groupingname');
  await page.keyboard.type('Audit-Gruppierung');
  await tabTo(page, '#id_submitbutton');
  await page.keyboard.press('Enter');
  await expect(page.locator('.alert-success')).toContainText(en.rulesaved);
  await expect(page.getByTestId('adeleautogroup-rules')).toContainText('Audit-Gruppierung');
});

test('the hidden host is named nowhere a teacher of the target course looks', async ({ page }) => {
  expect(hiddenName).not.toEqual('');
  await open(page, `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}`);
  await page.locator('#id_mode').selectOption('per_host');
  await expect(page.locator('#id_hostfilter')).not.toContainText(hiddenName);
  await submitForm(page);
  await expect(page.locator('.alert-success')).toBeVisible();
  for (const url of [toolPage, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}`,
    `/admin/tool/adeleautogroup/rule.php?courseid=${courseId}`]) {
    await open(page, url);
    expect(await page.content()).not.toContain(hiddenName);
  }
  await open(page, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}`);
  await expect(page.getByTestId('adeleautogroup-preview-targets')).toContainText(`#${env.ADELEAUTOGROUP_A_HIDDEN_ID}`);
});

test('HTTP: GET, missing or wrong sesskey, a stale revision, a learner, another course and foreign ids change nothing',
  async ({ page, browser }) => {
    const action = '/admin/tool/adeleautogroup/action.php';
    const current = await revision(page);
    const key = await sesskey(page);
    const form = (extra) => ({ form: { courseid: courseId, action: 'activate', confirm: '1', revision: current, ...extra } });

    let r = await page.request.get(`${action}?courseid=${courseId}&action=activate&confirm=1&revision=${current}&sesskey=${key}`);
    expect(await errorOf(r)).toContain(en.postonly);
    r = await page.request.post(action, form({}));
    expect(await errorOf(r)).toContain('A required parameter (sesskey) was missing');
    r = await page.request.post(action, form({ sesskey: 'wrong' }));
    expect(await errorOf(r)).toContain('Your session has most likely timed out');
    r = await page.request.post(action, form({ sesskey: key, revision: String(Number(current) - 1) }));
    expect(await errorOf(r)).toContain(en.previewstale);
    r = await page.request.post(action, { ...form({ sesskey: key, confirm: '0' }), maxRedirects: 0 });
    expect(r.status()).toBe(303);
    expect(r.headers().location).toContain('preview.php');
    expect(await active(page)).toBe('0');

    // A rule of another course, through this course.
    r = await page.request.post(action, { form: { courseid: courseId, action: 'togglerule',
      ruleid: env.ADELEAUTOGROUP_FOREIGN_RULE_ID, sesskey: key }, maxRedirects: 0 });
    expect(r.status()).not.toBe(303);
    expect(await errorOf(r)).toContain("Can't find data record");

    // Another course: the teacher has no role there.
    r = await page.request.post(action, { form: { courseid: env.ADELEAUTOGROUP_FOREIGN_ID, action: 'runnow', sesskey: key },
      maxRedirects: 0 });
    expect(r.status() === 303 ? r.headers().location : '').not.toContain('adeleautogroup/index.php');
    expect(await r.text()).not.toContain(en.queued);

    // A learner of the course.
    const learner = await browser.newContext();
    const lpage = await learner.newPage();
    await loginAs(lpage, env.ADELEAUTOGROUP_LEARNER_USER, env.ADELEAUTOGROUP_PASS);
    await open(lpage, '/my/');
    const lkey = await sesskey(lpage);
    r = await lpage.request.post(action, form({ sesskey: lkey, courseid: env.ADELEAUTOGROUP_COURSE_ID }));
    expect(await errorOf(r)).toContain('Sorry, but you do not currently have permissions to do that');
    r = await lpage.request.get(`/admin/tool/adeleautogroup/index.php?courseid=${env.ADELEAUTOGROUP_COURSE_ID}`);
    expect(await r.text()).not.toContain('data-testid="adeleautogroup-status"');
    await learner.close();
    expect(await active(page)).toBe('0');
  });

test('a preview made before a change cannot activate the course', async ({ page }) => {
  await open(page, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`);
  const stale = await page.locator('form[action*="action.php"] input[name="revision"]').getAttribute('value');
  // Meanwhile, in another tab: a rule is switched off and on again (two changes).
  const other = await page.context().newPage();
  await open(other, toolPage);
  await other.getByTestId('adeleautogroup-rules').getByRole('button', { name: 'Disable' }).first().click();
  await open(other, toolPage);
  await other.getByTestId('adeleautogroup-rules').getByRole('button', { name: 'Enable' }).first().click();
  await other.close();
  // The old preview's confirmation.
  expect(await page.locator('form[action*="action.php"] input[name="revision"]').getAttribute('value')).toBe(stale);
  await page.getByRole('button', { name: 'Continue' }).click();
  await expect(page.locator('body')).toContainText(en.previewstale);
  expect(await active(page)).toBe('0');
});

test('activation from the current preview with the keyboard; groups, grouping and no hidden name', async ({ page }) => {
  await open(page, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`);
  await tabTo(page, '[role="main"] form[action*="action.php"] button[type="submit"]');
  await page.keyboard.press('Enter');
  await expect(page.locator('.alert-success')).toContainText(en.activated);
  runTasks();
  await open(page, `/group/index.php?id=${courseId}`);
  const groups = await page.locator('select#groups').innerText();
  expect(groups).toContain(env.ADELEAUTOGROUP_A_LP_NAME);
  expect(groups).not.toContain(hiddenName);
  await open(page, `/group/groupings.php?id=${courseId}`);
  await expect(page.locator('[role="main"]')).toContainText('Audit-Gruppierung');
  await open(page, `/group/overview.php?id=${courseId}`);
  expect(await page.content()).not.toContain(hiddenName);
});

test('repair of a working target is refused; a deleted grouping is shown and blocks', async ({ page }) => {
  await open(page, toolPage);
  // No repair link for a working target, and the direct route refuses.
  await expect(page.getByTestId('adeleautogroup-targets').getByRole('link', { name: en.repair })).toHaveCount(0);
  const target = page.getByTestId('adeleautogroup-targets').locator('[data-targetid][data-status="ok"]').first();
  const targetId = await target.getAttribute('data-targetid');
  const r = await page.request.get(`/admin/tool/adeleautogroup/repair.php?courseid=${courseId}&targetid=${targetId}`);
  expect(await errorOf(r)).toContain(en.repair_notneeded);

  // Rename the grouping in Moodle's form: kept; delete it: blocked and visible.
  await open(page, `/group/groupings.php?id=${courseId}`);
  const row = page.locator('tr', { hasText: 'Audit-Gruppierung' });
  const editHref = await row.locator('a[href*="grouping.php?id="]').first().getAttribute('href');
  await open(page, editHref);
  await page.locator('#id_name').fill('Audit-Gruppierung umbenannt');
  await submitForm(page);
  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-rules')).toContainText('Audit-Gruppierung umbenannt');
  const groupingId = new URL(editHref, 'http://x').searchParams.get('id');
  await open(page, `/group/grouping.php?id=${groupingId}&delete=1`);
  await page.getByRole('button', { name: /Yes|Ja|Continue|Delete/ }).first().click();
  await open(page, toolPage);
  await expect(page.getByTestId('adeleautogroup-groupingmissing')).toContainText(en.rule_groupingmissing);

  // Deactivate (confirmed), then the activation is refused while the rule is broken.
  await page.getByRole('button', { name: en.deactivate }).click();
  await expect(page.locator('[role="main"]')).toContainText(en.confirm_deactivate);
  await page.getByRole('button', { name: 'Confirm' }).click();
  await expect(page.getByTestId('adeleautogroup-status')).toHaveAttribute('data-active', '0');
  await open(page, `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}&activate=1`);
  await expect(page.locator('.alert-danger, .alert-error')).toContainText(/not valid|nicht gültig/);
  await expect(page.locator('form[action*="action.php"] input[name="revision"]')).toHaveCount(0);
});

test('the preview answers 10 parallel requests with p95 under 3 s (T18)', async ({ browser }, testInfo) => {
  const contexts = [];
  for (let i = 0; i < 10; i++) {
    const context = await browser.newContext();
    const page = await context.newPage();
    await loginAs(page, env.ADELEAUTOGROUP_TEACHER, env.ADELEAUTOGROUP_PASS);
    contexts.push({ context, page });
  }
  const url = `/admin/tool/adeleautogroup/preview.php?courseid=${courseId}`;
  const times = await Promise.all(contexts.map(async ({ page }) => {
    const start = Date.now();
    const r = await page.request.get(url);
    expect(r.status()).toBe(200);
    expect(await r.text()).toContain('adeleautogroup-preview-counts');
    return Date.now() - start;
  }));
  times.sort((a, b) => a - b);
  const p95 = times[Math.ceil(0.95 * times.length) - 1];
  const line = `T18 preview, 10 parallel requests: ${times.join(', ')} ms; p95 ${p95} ms`;
  console.log(line);
  await testInfo.attach('t18-preview-parallel.txt', { body: line + '\n', contentType: 'text/plain' });
  for (const { context } of contexts) {
    await context.close();
  }
  expect(p95).toBeLessThan(3000);
});
