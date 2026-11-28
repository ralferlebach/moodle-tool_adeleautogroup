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
 * The state changing actions of the course page - every one with sesskey and both capabilities.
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
require_sesskey();
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:manage', $context);
require_capability('moodle/course:managegroups', $context);

$back = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$params = [
    'ruleid' => optional_param('ruleid', 0, PARAM_INT),
    'memberid' => optional_param('memberid', 0, PARAM_INT),
    'confirm' => optional_param('confirm', 0, PARAM_BOOL),
];
$message = actions::perform($courseid, $action, $params);
redirect($back, $message, null, \core\output\notification::NOTIFY_SUCCESS);
