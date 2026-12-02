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
        // Under the course lock when it can be had in time (N03); the course is gone either way, so
        // its records go without the lock rather than stay behind.
        $timeout = (int) get_config('tool_adeleautogroup', 'locktimeout') ?: lock::TIMEOUT;
        if (lock::try_course($courseid, fn() => self::course_records($courseid), $timeout) === null) {
            self::course_records($courseid);
        }
    }

    /**
     * The records of a course, deleted in one transaction.
     *
     * @param int $courseid The course.
     * @return bool True.
     */
    private static function course_records(int $courseid): bool {
        return self::in_transaction(fn() => self::course_records_in($courseid));
    }

    /**
     * The records of a course, deleted (caller holds a transaction).
     *
     * @param int $courseid The course.
     * @return bool True.
     */
    private static function course_records_in(int $courseid): bool {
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
        return true;
    }

    /**
     * Everything the tool stored about a person.
     *
     * @param int $userid The person.
     * @return void
     */
    public static function user(int $userid): void {
        global $DB;
        // Course by course under the course lock when it can be had in time (N03); the user is gone
        // either way, so the records go without the lock rather than stay behind.
        $timeout = (int) get_config('tool_adeleautogroup', 'locktimeout') ?: lock::TIMEOUT;
        $courses = $DB->get_fieldset_sql(
            "SELECT courseid FROM {tool_adeleautogroup_member} WHERE userid = :u1
              UNION SELECT courseid FROM {tool_adeleautogroup_hold} WHERE userid = :u2",
            ['u1' => $userid, 'u2' => $userid]
        );
        foreach ($courses as $courseid) {
            $courseid = (int) $courseid;
            $work = fn() => self::in_transaction(function () use ($courseid, $userid) {
                self::users_in_course($courseid, [$userid]);
                $GLOBALS['DB']->delete_records('tool_adeleautogroup_hold', ['courseid' => $courseid, 'userid' => $userid]);
                return true;
            });
            if (lock::try_course($courseid, $work, $timeout) === null) {
                $work();
            }
        }
    }

    /**
     * Records of courses and people that no longer exist (the sweep). A course or person deleted
     * while a run held the course lock longer than the cleanup waited is cleaned up without the lock
     * (course(), user()); a record that run wrote afterwards is caught here, under the lock.
     *
     * @return int How many courses and people were cleaned up.
     */
    public static function orphans(): int {
        global $DB;
        $courses = [];
        foreach (['course', 'rule', 'target', 'struct', 'member', 'hold', 'run'] as $table) {
            $courses = array_merge($courses, $DB->get_fieldset_sql(
                "SELECT DISTINCT t.courseid FROM {tool_adeleautogroup_{$table}} t
                  WHERE NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = t.courseid)"
            ));
        }
        $users = [];
        foreach (['member', 'hold'] as $table) {
            $users = array_merge($users, $DB->get_fieldset_sql(
                "SELECT DISTINCT t.userid FROM {tool_adeleautogroup_{$table}} t
                  WHERE NOT EXISTS (SELECT 1 FROM {user} u WHERE u.id = t.userid AND u.deleted = 0)"
            ));
        }
        $courses = array_unique(array_map('intval', $courses));
        $users = array_unique(array_map('intval', $users));
        foreach ($courses as $courseid) {
            self::course($courseid);
        }
        foreach ($users as $userid) {
            self::user($userid);
        }
        return count($courses) + count($users);
    }

    /**
     * Ledger retention: member records of ended phases older than the setting ledgerretention
     * (days, 0 = keep) are deleted with their sources. Active phases, manual exceptions and holds
     * are never touched. A membership the tool created in a phase whose record is gone stays in its
     * group and is no longer taken for the tool's own.
     *
     * Course by course under the course lock, like every run (re-audit 2026120101, N03): what is
     * expired is read again under the lock and deleted in one transaction, so a phase a run starts
     * again in the meantime is never lost. A busy course is left for the next sweep.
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
        $where = 'status = :ended AND timemodified < :before';
        $params = ['ended' => reconciler::ENDED, 'before' => $before];
        $courses = $DB->get_fieldset_sql("SELECT DISTINCT courseid FROM {tool_adeleautogroup_member} WHERE {$where}", $params);
        $count = 0;
        foreach ($courses as $courseid) {
            $courseid = (int) $courseid;
            reconciler::hook('cleanup', ['what' => 'ledger', 'courseid' => $courseid]);
            $delete = function () use ($DB, $courseid, $where, $params) {
                $ids = $DB->get_fieldset_select(
                    'tool_adeleautogroup_member',
                    'id',
                    "courseid = :courseid AND {$where}",
                    ['courseid' => $courseid] + $params
                );
                self::sources($ids);
                reconciler::hook('cleanup-delete', ['what' => 'ledger', 'courseid' => $courseid, 'ids' => $ids]);
                foreach (array_chunk($ids, adele_adapter::CHUNK) as $chunk) {
                    [$insql, $inparams] = $DB->get_in_or_equal($chunk);
                    $DB->delete_records_select('tool_adeleautogroup_member', "id {$insql}", $inparams);
                }
                return count($ids);
            };
            $count += (int) lock::try_course($courseid, fn() => self::in_transaction($delete));
        }
        return $count;
    }

    /**
     * Holds that have done their job (E2): a hold ends when none of the ADELE enrolments it was made
     * for exists any more - a new enrolment is a new start (D04), even if it came before this check -
     * or after holdmaxdays days (0 = no limit). For one course (a run) or all (the sweep, also for
     * courses that are inactive or have no rule).
     *
     * Course by course under the course lock (re-audit 2026120101, N03): the holds are read under
     * the lock, so a privacy request that extends a hold meanwhile is never lost. A run passes
     * $locked, it holds the lock already; the sweep leaves a busy course for the next sweep.
     *
     * @param int|null $courseid The course, null for all.
     * @param int|null $now The time (tests).
     * @param bool $locked The caller holds the lock of $courseid.
     * @return int How many holds ended.
     */
    public static function expired_holds(?int $courseid = null, ?int $now = null, bool $locked = false): int {
        global $DB;
        $courses = $courseid ? [$courseid] : $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {tool_adeleautogroup_hold}');
        $count = 0;
        foreach ($courses as $id) {
            $id = (int) $id;
            if ($locked && $id === (int) $courseid) {
                $count += self::expired_holds_of($id, $now);
                continue;
            }
            reconciler::hook('cleanup', ['what' => 'holds', 'courseid' => $id]);
            $count += (int) lock::try_course($id, fn() => self::expired_holds_of($id, $now));
        }
        return $count;
    }

    /**
     * The expired holds of one course, read and deleted in one transaction (caller holds the lock).
     *
     * @param int $courseid The course.
     * @param int|null $now The time (tests).
     * @return int How many holds ended.
     */
    private static function expired_holds_of(int $courseid, ?int $now): int {
        return self::in_transaction(fn() => self::expired_holds_in($courseid, $now));
    }

    /**
     * The expired holds of one course, read and deleted (caller holds the lock and a transaction).
     *
     * @param int $courseid The course.
     * @param int|null $now The time (tests).
     * @return int How many holds ended.
     */
    private static function expired_holds_in(int $courseid, ?int $now): int {
        global $DB;
        $holds = $DB->get_records('tool_adeleautogroup_hold', ['courseid' => $courseid], 'id', 'id, ueids, timecreated');
        $days = (int) get_config('tool_adeleautogroup', 'holdmaxdays');
        $limit = $days > 0 ? ($now ?? time()) - $days * DAYSECS : null;
        $held = [];
        foreach ($holds as $hold) {
            $held[(int) $hold->id] = array_filter(array_map('intval', explode(',', (string) $hold->ueids)));
        }
        $exists = $held ? (new adele_adapter())->existing_enrolments(array_merge([], ...array_values($held))) : [];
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
     * Run $work in a delegated transaction: committed when it returns, rolled back when it throws.
     *
     * @param callable $work The work.
     * @return mixed Its return value.
     */
    private static function in_transaction(callable $work) {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        try {
            $result = $work();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
        return $result;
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
