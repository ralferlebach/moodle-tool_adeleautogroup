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
 * M07, process B: waits for A at its barrier (file A-ready), then changes what A is about to act
 * on - removes and adds a person by hand (readd), or changes a rule (rulechange) - and announces
 * the end (file B-done).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/group/lib.php');

use tool_adeleautogroup\local\rules;

[$options] = cli_get_params(['barrier' => '', 'mode' => '', 'groupid' => 0, 'userid' => 0, 'courseid' => 0, 'ruleid' => 0]);
if (getenv('ADELEAUTOGROUP_INTEGRATION') !== 'writes-test-data' || !is_dir($options['barrier'])) {
    cli_error('race_worker: integration site and an existing --barrier directory required', 2);
}
\core\session\manager::set_user(get_admin());
$barrier = rtrim($options['barrier'], '/');
$stamp = fn(string $what) => cli_writeln(sprintf('%s %.6f', $what, microtime(true)));
$until = microtime(true) + 60;
while (!file_exists("{$barrier}/A-ready") && microtime(true) < $until) {
    usleep(50000);
}
if (!file_exists("{$barrier}/A-ready")) {
    cli_error('race_worker: A never reached its barrier', 1);
}
$stamp('B_SAW_A_READY');
switch ($options['mode']) {
    case 'readd':
        $before = $DB->get_record('groups_members', ['groupid' => $options['groupid'], 'userid' => $options['userid']]);
        groups_remove_member((int) $options['groupid'], (int) $options['userid']);
        groups_add_member((int) $options['groupid'], (int) $options['userid']);
        $after = $DB->get_record('groups_members', ['groupid' => $options['groupid'], 'userid' => $options['userid']]);
        cli_writeln('READD membership ' . ($before->id ?? '-') . ' -> ' . ($after->id ?? '-'));
        $stamp('CHANGE_DONE');
        break;
    case 'rulechange':
        $stamp('CHANGE_START');
        rules::set_enabled(rules::get_rule((int) $options['courseid'], (int) $options['ruleid']), false);
        $stamp('CHANGE_DONE');
        break;
    case 'privacy':
        $stamp('CHANGE_START');
        $context = context_course::instance((int) $options['courseid']);
        \tool_adeleautogroup\privacy\provider::delete_data_for_users(
            new \core_privacy\local\request\approved_userlist($context, 'tool_adeleautogroup', [(int) $options['userid']])
        );
        $stamp('CHANGE_DONE');
        break;
    default:
        cli_error('race_worker: --mode=readd|rulechange|privacy', 2);
}
touch("{$barrier}/B-done");
