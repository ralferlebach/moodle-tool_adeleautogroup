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
 * Create or edit a rule of a course.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_adeleautogroup\form\rule_form;
use tool_adeleautogroup\local\adele_adapter;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\rules;
use tool_adeleautogroup\local\structure;
use tool_adeleautogroup\task\reconcile_course;

require(__DIR__ . '/../../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:manage', $context);
require_capability('moodle/course:managegroups', $context);

$url = new moodle_url('/admin/tool/adeleautogroup/rule.php', ['courseid' => $courseid, 'id' => $id]);
$back = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string($id ? 'editrule' : 'addrule', 'tool_adeleautogroup'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$rule = null;
if ($id) {
    // The rule must belong to this course: an id from another course is refused (T16).
    $rule = rules::get_rule($courseid, $id);
    if (!$rule) {
        throw new moodle_exception('invalidrecord', 'error');
    }
}
$config = course_config::get_or_default($courseid);
$adapter = new adele_adapter();
$adapter->assert_available();
$structure = structure::discover($courseid, $config, $adapter);

$form = new rule_form($url, ['structure' => $structure, 'config' => $config]);
if ($rule) {
    $form->set_data($rule);
}
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    $data->courseid = $courseid;
    $data->id = $rule ? (int) $rule->id : 0;
    $data->lpfilter = $data->lpfilter ?? [];
    $data->hostfilter = $data->hostfilter ?? [];
    rules::save($data);
    $config = course_config::get($courseid);
    if ($config && (int) $config->enabled === 1) {
        reconcile_course::queue($courseid, (int) $config->revision, 'manual');
    }
    redirect($back, get_string('rulesaved', 'tool_adeleautogroup'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'editrule' : 'addrule', 'tool_adeleautogroup'));
$form->display();
echo $OUTPUT->footer();
