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
 * M07, P01, C01-C03, process A: one run of a course (--job=run) or the sweep's cleanup of holds or
 * of the ledger (--job=holds|ledger) with a barrier at a point of the reconciler's test seam.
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

[$options] = cli_get_params(['courseid' => 0, 'barrier' => '', 'point' => 'person', 'wait' => 60, 'revision' => null,
    'job' => 'run', 'lpid' => 0, 'courses' => '']);
if (
    getenv('ADELEAUTOGROUP_INTEGRATION') !== 'writes-test-data' || !is_dir($options['barrier'])
        || (!$options['courseid'] && !$options['lpid'])
) {
    cli_error('race_runner: integration site, --courseid or --lpid and an existing --barrier directory required', 2);
}
require_once(__DIR__ . '/../fixtures/adele_world.php');
\core\session\manager::set_user(get_admin());
$barrier = rtrim($options['barrier'], '/');
$stamp = fn(string $what) => cli_writeln(sprintf('%s %.6f', $what, microtime(true)));
$done = false;
reconciler::set_test_hook(function (string $point, array $context = []) use ($options, $barrier, $stamp, &$done) {
    // Only at the course under test: the sweep's clean-up goes through every course with records,
    // and a barrier at another course would let the race happen where nothing is at stake.
    $othercourse = isset($context['courseid']) && $options['courseid']
        && (int) $context['courseid'] !== (int) $options['courseid'];
    if ($done || $point !== $options['point'] || $othercourse) {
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
// The same barrier at a point of local_adele's node index (X02: 'locked', 'listed').
\local_adele\node_index::set_test_hook(function (string $point, int $lpid) use ($options, $barrier, $stamp, &$done) {
    if ($done || $point !== $options['point'] || ($point === 'locked' && $options['lpid'] && $lpid !== (int) $options['lpid'])) {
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
switch ($options['job']) {
    case 'run':
        $result = (new reconciler())->run((int) $options['courseid'], 'manual', true, $revision);
        $out = ['status' => $result->status, 'message' => $result->message, 'counts' => $result->counts];
        break;
    case 'holds':
        // N03 (a): the sweep's hold cleanup, barrier at point 'cleanup' (before the course lock).
        $out = ['ended' => \tool_adeleautogroup\local\cleanup::expired_holds()];
        break;
    case 'ledger':
        // N03 (b): the ledger retention, barrier at point 'cleanup' (before the course lock).
        $out = ['deleted' => \tool_adeleautogroup\local\cleanup::expired_ledger()];
        break;
    case 'pathupdate':
        // X02 (a): a save of a path through local_adele, barrier with the path lock held.
        \local_adele\learning_paths::update_learning_path(['id' => (int) $options['lpid'],
            'json' => tool_adeleautogroup_adele_world::json(array_map('intval', explode(',', $options['courses'])))]);
        $out = ['index' => \local_adele\enrol_state::get_node_courseids_of_learningpath((int) $options['lpid'])];
        break;
    case 'rebuild':
        // X02 (b): the daily rebuild, barrier after the list of paths is read or with a lock held.
        $out = ['changed' => \local_adele\node_index::rebuild()];
        break;
    case 'refresh':
        // X02 (c): a refresh of one path, barrier with the path lock held.
        $out = ['courses' => \local_adele\node_index::refresh((int) $options['lpid'])];
        break;
    default:
        cli_error('race_runner: --job=run|holds|ledger|pathupdate|rebuild|refresh', 2);
}
$stamp('RUNNER_END');
cli_writeln('RESULT ' . json_encode($out));
