<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * M07, process A: one run of a course with a barrier at a point of the reconciler's test seam.
 * At the point it announces itself (file A-ready) and waits up to --wait seconds for B (file
 * B-done), then carries on. Prints the result as JSON and the end time.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_adeleautogroup\local\reconciler;

[$options] = cli_get_params(['courseid' => 0, 'barrier' => '', 'point' => 'person', 'wait' => 60, 'revision' => null]);
if (getenv('ADELEAUTOGROUP_INTEGRATION') !== 'writes-test-data' || !$options['courseid'] || !is_dir($options['barrier'])) {
    cli_error('race_runner: integration site, --courseid and an existing --barrier directory required', 2);
}
\core\session\manager::set_user(get_admin());
$barrier = rtrim($options['barrier'], '/');
$stamp = fn(string $what) => cli_writeln(sprintf('%s %.6f', $what, microtime(true)));
$done = false;
reconciler::set_test_hook(function (string $point) use ($options, $barrier, $stamp, &$done) {
    if ($done || $point !== $options['point']) {
        return;
    }
    $done = true;
    touch("{$barrier}/A-ready");
    $stamp('A_AT_' . strtoupper($point));
    $until = microtime(true) + (int) $options['wait'];
    while (!file_exists("{$barrier}/B-done") && microtime(true) < $until) {
        usleep(50000);
    }
    $stamp(file_exists("{$barrier}/B-done") ? 'A_SAW_B_DONE' : 'A_GAVE_UP_WAITING');
});
$revision = $options['revision'] === null ? null : (int) $options['revision'];
$stamp('RUNNER_START');
$result = (new reconciler())->run((int) $options['courseid'], 'manual', true, $revision);
$stamp('RUNNER_END');
cli_writeln('RESULT ' . json_encode(['status' => $result->status, 'message' => $result->message, 'counts' => $result->counts]));
