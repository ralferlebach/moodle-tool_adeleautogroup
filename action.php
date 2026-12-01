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
 * The state changing actions of the course page: POST only, sesskey, both capabilities, and an
 * explicit confirmation where the action is destructive or decisive (audit 01.12.2026, AG-05).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_adeleautogroup\local\actions;

require(__DIR__ . '/../../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:manage', $context);
require_capability('moodle/course:managegroups', $context);
if (!data_submitted()) {
    // A link (GET) never changes anything, not even with a valid sesskey in it.
    throw new moodle_exception('postonly', 'tool_adeleautogroup');
}
require_sesskey();

$back = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$params = [
    'ruleid' => optional_param('ruleid', 0, PARAM_INT),
    'memberid' => optional_param('memberid', 0, PARAM_INT),
    'confirm' => optional_param('confirm', 0, PARAM_BOOL),
    'revision' => optional_param('revision', null, PARAM_INT),
];

if (in_array($action, actions::CONFIRM, true) && !$params['confirm']) {
    if ($action === 'activate') {
        // Activation is confirmed under the preview only.
        redirect(new moodle_url('/admin/tool/adeleautogroup/preview.php', ['courseid' => $courseid, 'activate' => 1]));
    }
    $url = new moodle_url('/admin/tool/adeleautogroup/action.php', ['courseid' => $courseid, 'action' => $action]);
    $PAGE->set_url($url);
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('admin');
    $PAGE->set_title(get_string('confirm'));
    $PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirm_' . $action, 'tool_adeleautogroup'),
        new single_button(new moodle_url('/admin/tool/adeleautogroup/action.php', ['courseid' => $courseid,
            'action' => $action, 'ruleid' => $params['ruleid'], 'memberid' => $params['memberid'], 'confirm' => 1,
            'sesskey' => sesskey()]), get_string('confirm'), 'post', single_button::BUTTON_PRIMARY),
        new single_button($back, get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    exit;
}

$message = actions::perform($courseid, $action, $params);
redirect($back, $message, null, \core\output\notification::NOTIFY_SUCCESS);
