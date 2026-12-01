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
        foreach (['rule', 'target', 'struct', 'run', 'hold', 'course'] as $table) {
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
        $DB->delete_records('tool_adeleautogroup_hold', ['userid' => $userid]);
    }

    /**
     * Ledger retention: member records of ended phases older than the setting ledgerretention
     * (days, 0 = keep) are deleted with their sources. Active phases, manual exceptions and holds
     * are never touched. A membership the tool created in a phase whose record is gone stays in its
     * group and is no longer taken for the tool's own.
     *
     * @param int|null $now The time (tests).
     * @return int How many records were deleted.
     */
    public static function expired_ledger(?int $now = null): int {
        global $DB;
        $days = (int) get_config('tool_adeleautogroup', 'ledgerretention');
        if ($days <= 0) {
            return 0;
        }
        $before = ($now ?? time()) - $days * DAYSECS;
        $ids = $DB->get_fieldset_select(
            'tool_adeleautogroup_member',
            'id',
            'status = :ended AND timemodified < :before',
            ['ended' => reconciler::ENDED, 'before' => $before]
        );
        self::sources($ids);
        foreach (array_chunk($ids, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('tool_adeleautogroup_member', "id {$insql}", $params);
        }
        return count($ids);
    }

    /**
     * Holds that have done their job (E2): a hold ends when none of the ADELE enrolments it was made
     * for exists any more - a new enrolment is a new start (D04), even if it came before this check -
     * or after holdmaxdays days (0 = no limit). Read in batches; for one course (a run) or all (the
     * sweep, also for courses that are inactive or have no rule).
     *
     * @param int|null $courseid The course, null for all.
     * @param int|null $now The time (tests).
     * @return int How many holds ended.
     */
    public static function expired_holds(?int $courseid = null, ?int $now = null): int {
        global $DB;
        $holds = $DB->get_records(
            'tool_adeleautogroup_hold',
            $courseid ? ['courseid' => $courseid] : null,
            'id',
            'id, ueids, timecreated'
        );
        if (!$holds) {
            return 0;
        }
        $days = (int) get_config('tool_adeleautogroup', 'holdmaxdays');
        $limit = $days > 0 ? ($now ?? time()) - $days * DAYSECS : null;
        $held = [];
        foreach ($holds as $hold) {
            $held[(int) $hold->id] = array_filter(array_map('intval', explode(',', (string) $hold->ueids)));
        }
        $exists = (new adele_adapter())->existing_enrolments(array_merge([], ...array_values($held)));
        $ended = [];
        foreach ($holds as $hold) {
            $alive = array_filter($held[(int) $hold->id], fn($ueid) => isset($exists[$ueid]));
            if (!$alive || ($limit !== null && (int) $hold->timecreated < $limit)) {
                $ended[] = (int) $hold->id;
            }
        }
        foreach (array_chunk($ended, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('tool_adeleautogroup_hold', "id {$insql}", $params);
        }
        return count($ended);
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
