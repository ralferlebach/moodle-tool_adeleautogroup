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
 * Callbacks of tool_adeleautogroup.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The course page "ADELE - automatic groups" in the course administration.
 *
 * @param navigation_node $navigation The course administration node.
 * @param stdClass $course The course.
 * @param context $context Its context.
 * @return void
 */
function tool_adeleautogroup_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context) {
    if ((int) $course->id === SITEID || !has_capability('tool/adeleautogroup:view', $context)) {
        return;
    }
    $navigation->add(
        get_string('coursepage', 'tool_adeleautogroup'),
        new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'tool_adeleautogroup',
        new pix_icon('i/group', '')
    );
}

/**
 * Whether a membership created by this tool may be removed in Moodle's group pages: always.
 * Manual changes come first (L06) - the tool marks its memberships, it does not lock them.
 *
 * @param int $itemid The member record.
 * @param int $groupid The group.
 * @param int $userid The member.
 * @return bool
 */
function tool_adeleautogroup_allow_group_member_remove($itemid, $groupid, $userid) {
    return true;
}
