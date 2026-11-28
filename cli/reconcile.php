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
 * Reconcile one or all active courses from the command line, or show the preview of one.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(
    ['courseid' => 0, 'all' => false, 'preview' => false, 'help' => false],
    ['c' => 'courseid', 'a' => 'all', 'p' => 'preview', 'h' => 'help']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}
if ($options['help'] || (!$options['courseid'] && !$options['all'])) {
    echo "Reconcile ADELE AutoGroup courses.

Options:
-c, --courseid=ID   One course.
-a, --all           Every active course.
-p, --preview       Compute only, write nothing (with --courseid).
-h, --help          This help.
";
    exit(0);
}

$reconciler = new \tool_adeleautogroup\local\reconciler();
$courseids = $options['courseid'] ? [(int) $options['courseid']]
    : $DB->get_fieldset_select('tool_adeleautogroup_course', 'courseid', 'enabled = 1');
$exit = 0;
foreach ($courseids as $courseid) {
    try {
        $result = $reconciler->run((int) $courseid, $options['preview'] ? 'preview' : 'cli', !$options['preview']);
        $counts = [];
        foreach ($result->counts as $key => $value) {
            $counts[] = "{$key}={$value}";
        }
        cli_writeln("course {$courseid}: {$result->status} " . implode(' ', $counts)
            . ($result->message ? " ({$result->message})" : ''));
    } catch (\Throwable $e) {
        cli_problem("course {$courseid}: " . $e->getMessage());
        $exit = 1;
    }
}
exit($exit);
