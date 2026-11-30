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
 * Playwright configuration for the tool_adeleautogroup browser tests.
 *
 * @module     tool_adeleautogroup/playwright.config
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: '.',
  timeout: 60000,
  expect: { timeout: 10000 },
  // No retries: a flaky pass would hide exactly the kind of race these journeys are about.
  retries: 0,
  // One worker: the journeys run the site's task queue, which is shared.
  workers: 1,
  use: {
    baseURL: process.env.ADELEAUTOGROUP_BASE_URL || 'http://localhost:8000',
    headless: true,
    // Captured on every run, not just on failure: a green run's trace documents the intended
    // journey end to end and its screenshots are usable as illustrations.
    screenshot: 'on',
    trace: 'on',
    // A recording of the failing run makes a diagnosis possible without reproducing it locally.
    video: 'on',
  },
  // results.json tells the workflow which videos belong to failed tests
  // (support/keep-failed-videos.mjs).
  reporter: [['list'], ['html', { open: 'never' }], ['json', { outputFile: 'results.json' }]],
});
