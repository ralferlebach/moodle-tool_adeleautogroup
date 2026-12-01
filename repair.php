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
 * Repair a target whose group is missing or whose name is taken: link an existing group or create
 * a new one with a free name. The tool never decides this on its own (D06, T19).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_adeleautogroup\form\repair_form;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\names;
use tool_adeleautogroup\local\targets;
use tool_adeleautogroup\task\reconcile_course;

require(__DIR__ . '/../../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$targetid = required_param('targetid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:manage', $context);
require_capability('moodle/course:managegroups', $context);

$target = $DB->get_record('tool_adeleautogroup_target', ['id' => $targetid, 'courseid' => $courseid], '*', MUST_EXIST);
if (!in_array($target->status, [targets::MISSING, targets::CONFLICT], true)) {
    // Only a target whose group is missing or whose name is taken can be repaired; a working one
    // keeps its ownership records and exceptions (AG-02).
    throw new moodle_exception('repair_notneeded', 'tool_adeleautogroup');
}
$url = new moodle_url('/admin/tool/adeleautogroup/repair.php', ['courseid' => $courseid, 'targetid' => $targetid]);
$back = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('repair', 'tool_adeleautogroup'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// The default name of a new group: the automatic name of the target; the group of existing-group
// rules has none (its name was the lost group's), the teacher names it (P0-03).
if (targets::is_existing($target)) {
    $defaultname = get_string('repair_newgroupname', 'tool_adeleautogroup');
} else {
    $pathnames = (new \tool_adeleautogroup\local\adele_adapter())->path_names(array_filter([(int) $target->lpid]));
    $defaultname = names::group($target->mapkey, $pathnames);
}
$form = new repair_form($url, ['target' => $target, 'name' => $defaultname]);
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    // Under the course lock and with a new revision, like every change of the configuration; the
    // target is read again there (a parallel repair finds it repaired and is refused).
    course_config::change($courseid, function () use ($DB, $target, $data) {
        $current = $DB->get_record('tool_adeleautogroup_target', ['id' => $target->id], '*', MUST_EXIST);
        if ($data->repairmode === 'link') {
            targets::link($current, (int) $data->groupid);
        } else {
            targets::recreate($current, trim($data->name));
        }
    });
    $config = course_config::get($courseid);
    if ($config && (int) $config->enabled === 1) {
        reconcile_course::queue($courseid, (int) $config->revision, 'manual');
    }
    redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('repair', 'tool_adeleautogroup'));
echo html_writer::tag('p', get_string('repair_intro_' . $target->status, 'tool_adeleautogroup'));
$form->display();
echo $OUTPUT->footer();
