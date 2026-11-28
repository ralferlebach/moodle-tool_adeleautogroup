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

namespace tool_adeleautogroup\local;

/**
 * Removing the tool's own records - never a group, a grouping, a membership or an enrolment.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup {
    /**
     * Everything the tool stored about a course.
     *
     * @param int $courseid The course.
     * @return void
     */
    public static function course(int $courseid): void {
        global $DB;
        $memberids = $DB->get_fieldset_select('tool_adeleautogroup_member', 'id', 'courseid = ?', [$courseid]);
        self::sources($memberids);
        $DB->delete_records('tool_adeleautogroup_member', ['courseid' => $courseid]);
        $ruleids = $DB->get_fieldset_select('tool_adeleautogroup_rule', 'id', 'courseid = ?', [$courseid]);
        foreach (array_chunk($ruleids, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('tool_adeleautogroup_filter', "ruleid {$insql}", $params);
        }
        foreach (['rule', 'target', 'struct', 'run', 'course'] as $table) {
            $DB->delete_records('tool_adeleautogroup_' . $table, ['courseid' => $courseid]);
        }
    }

    /**
     * Everything the tool stored about a person.
     *
     * @param int $userid The person.
     * @return void
     */
    public static function user(int $userid): void {
        global $DB;
        self::sources($DB->get_fieldset_select('tool_adeleautogroup_member', 'id', 'userid = ?', [$userid]));
        $DB->delete_records('tool_adeleautogroup_member', ['userid' => $userid]);
    }

    /**
     * The person's records in one course (privacy deletion in a course context).
     *
     * @param int $courseid The course.
     * @param int[] $userids The people.
     * @return void
     */
    public static function users_in_course(int $courseid, array $userids): void {
        global $DB;
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userids))), adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $params['courseid'] = $courseid;
            self::sources($DB->get_fieldset_select(
                'tool_adeleautogroup_member',
                'id',
                "courseid = :courseid AND userid {$insql}",
                $params
            ));
            $DB->delete_records_select('tool_adeleautogroup_member', "courseid = :courseid AND userid {$insql}", $params);
        }
    }

    /**
     * The sources of member records.
     *
     * @param int[] $memberids Member records.
     * @return void
     */
    private static function sources(array $memberids): void {
        global $DB;
        foreach (array_chunk($memberids, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('tool_adeleautogroup_source', "memberid {$insql}", $params);
        }
    }
}
