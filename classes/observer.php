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

namespace tool_adeleautogroup;

use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\local\targets;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Event observers: mark what is affected and queue the work, never reconcile in the request
 * (Pflichtenheft 7.2, step 1).
 *
 * Only active courses are queued. Two things are recorded even in a course that is paused,
 * because they are facts about the tool's own records that a later run could no longer see:
 * a membership of the tool removed by hand (the exception, L06), and a group that was deleted
 * (the repair status, L04). Nothing here changes a group.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An enrolment or a role changed in a course: the course itself, and every active course that
     * has it as host course (a change of the host enrolment re-evaluates the target courses even
     * though their own enrolments did not change).
     *
     * @param \core\event\base $event user_enrolment_* or role_* event.
     * @return void
     */
    public static function course_changed(\core\event\base $event): void {
        global $DB;
        $courseid = (int) $event->courseid;
        if ($courseid <= SITEID) {
            return;
        }
        $courseids = [$courseid];
        foreach ($DB->get_fieldset_select('tool_adeleautogroup_struct', 'DISTINCT courseid', 'hostid = ?', [$courseid]) as $id) {
            $courseids[] = (int) $id;
        }
        self::queue($courseids);
    }

    /**
     * A learning path changed, was created or deleted, was reconciled or purged by enrol_adele,
     * or a user's path changed: every active course related to it.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function path_changed(\core\event\base $event): void {
        $lpid = (int) ($event->other['learningpathid'] ?? 0);
        if (!$lpid && isset($event->other['userpath'])) {
            $userpath = (object) $event->other['userpath'];
            $lpid = (int) ($userpath->learning_path_id ?? 0);
        }
        if (!$lpid && in_array($event->objecttable, ['local_adele_learning_paths'], true)) {
            $lpid = (int) $event->objectid;
        }
        if ($lpid) {
            self::queue_for_path($lpid);
        }
    }

    /**
     * A mod_adele activity was added, changed or deleted: the structure of its host and of the
     * target courses of its path changed.
     *
     * @param \core\event\base $event course_module_created, _updated or _deleted.
     * @return void
     */
    public static function module_changed(\core\event\base $event): void {
        global $DB;
        if (($event->other['modulename'] ?? '') !== 'adele') {
            return;
        }
        self::course_changed($event);
        if ($event->eventname !== '\core\event\course_module_deleted') {
            $lpid = (int) $DB->get_field('adele', 'learningpathid', ['id' => (int) ($event->other['instanceid'] ?? 0)]);
            if ($lpid) {
                self::queue_for_path($lpid);
            }
        }
    }

    /**
     * A member was removed from a group. When it was the tool's own membership, or one the tool
     * knew as somebody's own, and the person is still enrolled in the course, it was a manual
     * change: an exception for the rest of the phase (L06). When the person is no longer enrolled
     * at all, Moodle removed the group memberships with the enrolment - no exception; the run
     * ends the phase (Pflichtenheft 6.1).
     *
     * @param \core\event\group_member_removed $event The event.
     * @return void
     */
    public static function group_member_removed(\core\event\group_member_removed $event): void {
        global $DB;
        $groupid = (int) $event->objectid;
        $userid = (int) $event->relateduserid;
        $records = $DB->get_records_select(
            'tool_adeleautogroup_member',
            'groupid = :groupid AND userid = :userid AND status IN (:managed, :foreign)',
            ['groupid' => $groupid, 'userid' => $userid, 'managed' => reconciler::MANAGED, 'foreign' => reconciler::FOREIGN]
        );
        if (!$records) {
            return;
        }
        $stillenrolled = $DB->record_exists_sql(
            'SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ? AND ue.userid = ?',
            [(int) $event->courseid, $userid]
        );
        if ($stillenrolled) {
            foreach ($records as $record) {
                $DB->update_record('tool_adeleautogroup_member', (object) [
                    'id' => $record->id, 'status' => reconciler::EXCLUDED, 'timemodified' => time(),
                ]);
            }
        }
        self::queue([(int) $event->courseid]);
    }

    /**
     * A member was added to a group: by the tool itself - nothing to do; by hand - the next run
     * sees it (a person removed and added again is the person's own membership, T11).
     *
     * @param \core\event\group_member_added $event The event.
     * @return void
     */
    public static function group_member_added(\core\event\group_member_added $event): void {
        global $DB;
        if (($event->other['component'] ?? '') === reconciler::COMPONENT) {
            return;
        }
        if (
            $DB->record_exists('tool_adeleautogroup_member', ['groupid' => (int) $event->objectid,
                'userid' => (int) $event->relateduserid])
        ) {
            self::queue([(int) $event->courseid]);
        }
    }

    /**
     * A group was deleted: its target is missing and stays so until a user repairs it - the tool
     * never creates a deliberately deleted group again (L04, D06).
     *
     * @param \core\event\group_deleted $event The event.
     * @return void
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        global $DB;
        foreach (
            $DB->get_records('tool_adeleautogroup_target', ['groupid' => (int) $event->objectid,
                'status' => targets::OK]) as $target
        ) {
            targets::mark_missing($target);
        }
    }

    /**
     * A course was deleted: the tool's records of it go with it.
     *
     * @param \core\event\course_deleted $event The event.
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        \tool_adeleautogroup\local\cleanup::course((int) $event->objectid);
    }

    /**
     * A user was deleted: the tool's records of the person go with them.
     *
     * @param \core\event\user_deleted $event The event.
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        \tool_adeleautogroup\local\cleanup::user((int) $event->objectid);
    }

    /**
     * A grouping was deleted: the rules that put new groups into it are blocked until repaired, and
     * the course page shows it (L03, L04). Nothing is created again; the run makes it visible.
     *
     * @param \core\event\grouping_deleted $event The event.
     * @return void
     */
    public static function grouping_deleted(\core\event\grouping_deleted $event): void {
        self::queue([(int) $event->courseid]);
    }

    /**
     * Queue every active course related to a learning path: the courses with a stored route to it,
     * and - for a new path or a path with new nodes or hosts, which have no route yet - its node
     * and host courses as ADELE reports them now (AG-04). A course that only an old version of the
     * path concerned is still reached through its route.
     *
     * @param int $lpid The learning path.
     * @return void
     */
    private static function queue_for_path(int $lpid): void {
        global $DB;
        $courseids = array_map('intval', $DB->get_fieldset_select(
            'tool_adeleautogroup_struct',
            'DISTINCT courseid',
            'lpid = ?',
            [$lpid]
        ));
        try {
            $courseids = array_merge($courseids, (new \tool_adeleautogroup\local\adele_adapter())->courses_of_path($lpid));
        } catch (\Throwable $e) {
            // ADELE not readable right now: the routes and the sweep still reach every course.
            debugging('tool_adeleautogroup: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::queue($courseids);
    }

    /**
     * Queue a deduplicated run for each of the courses that is active.
     *
     * @param int[] $courseids Courses.
     * @return void
     */
    private static function queue(array $courseids): void {
        global $DB;
        $courseids = array_values(array_unique(array_filter($courseids)));
        if (!$courseids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids);
        $active = $DB->get_records_select(
            'tool_adeleautogroup_course',
            "enabled = 1 AND courseid {$insql}",
            $params,
            '',
            'courseid, revision'
        );
        foreach ($active as $config) {
            reconcile_course::queue((int) $config->courseid, (int) $config->revision, 'event');
        }
    }
}
