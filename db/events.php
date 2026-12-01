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
 * Event observers of tool_adeleautogroup: they only mark and queue (classes/observer.php).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [];
// Enrolments and roles in a course: the course itself and the courses having it as host.
foreach (
    [
    '\core\event\user_enrolment_created',
    '\core\event\user_enrolment_updated',
    '\core\event\user_enrolment_deleted',
    '\core\event\role_assigned',
    '\core\event\role_unassigned',
    '\core\event\enrol_instance_updated',
    ] as $eventname
) {
    $observers[] = ['eventname' => $eventname, 'callback' => '\tool_adeleautogroup\observer::course_changed'];
}
// Learning paths and their enrolments.
foreach (
    [
    '\local_adele\event\learnpath_created',
    '\local_adele\event\learnpath_updated',
    '\local_adele\event\learnpath_deleted',
    '\local_adele\event\user_path_updated',
    '\enrol_adele\event\learning_path_reconciled',
    '\enrol_adele\event\learning_path_purged',
    '\enrol_adele\event\user_access_revoked',
    ] as $eventname
) {
    $observers[] = ['eventname' => $eventname, 'callback' => '\tool_adeleautogroup\observer::path_changed'];
}
// Embeddings: mod_adele activities.
foreach (
    [
    '\core\event\course_module_created',
    '\core\event\course_module_updated',
    '\core\event\course_module_deleted',
    ] as $eventname
) {
    $observers[] = ['eventname' => $eventname, 'callback' => '\tool_adeleautogroup\observer::module_changed'];
}
$observers[] = [
    'eventname' => '\core\event\group_member_removed',
    'callback' => '\tool_adeleautogroup\observer::group_member_removed',
    'internal' => true,
];
$observers[] = ['eventname' => '\core\event\group_member_added', 'callback' => '\tool_adeleautogroup\observer::group_member_added'];
$observers[] = ['eventname' => '\core\event\group_deleted', 'callback' => '\tool_adeleautogroup\observer::group_deleted'];
$observers[] = ['eventname' => '\core\event\grouping_deleted', 'callback' => '\tool_adeleautogroup\observer::grouping_deleted'];
$observers[] = ['eventname' => '\core\event\course_deleted', 'callback' => '\tool_adeleautogroup\observer::course_deleted'];
$observers[] = ['eventname' => '\core\event\user_deleted', 'callback' => '\tool_adeleautogroup\observer::user_deleted'];
