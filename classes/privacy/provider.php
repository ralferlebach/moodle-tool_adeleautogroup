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

namespace tool_adeleautogroup\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_adeleautogroup\local\cleanup;

/**
 * Privacy provider: the tool keeps, per course, which group memberships it manages for a person
 * and which enrolments carried them; and who changed a course's configuration or rules. The group
 * memberships themselves belong to core_group.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the data.
     *
     * @param collection $collection The collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('tool_adeleautogroup_member', [
            'courseid' => 'privacy:metadata:member:courseid',
            'groupid' => 'privacy:metadata:member:groupid',
            'userid' => 'privacy:metadata:member:userid',
            'status' => 'privacy:metadata:member:status',
            'phase' => 'privacy:metadata:member:phase',
            'timecreated' => 'privacy:metadata:member:timecreated',
            'timemodified' => 'privacy:metadata:member:timemodified',
        ], 'privacy:metadata:member');
        $collection->add_database_table('tool_adeleautogroup_source', [
            'memberid' => 'privacy:metadata:source:memberid',
            'ueid' => 'privacy:metadata:source:ueid',
            'hostueid' => 'privacy:metadata:source:hostueid',
            'lpid' => 'privacy:metadata:source:lpid',
            'hostid' => 'privacy:metadata:source:hostid',
        ], 'privacy:metadata:source');
        $collection->add_database_table('tool_adeleautogroup_hold', [
            'courseid' => 'privacy:metadata:hold:courseid',
            'userid' => 'privacy:metadata:hold:userid',
            'ueids' => 'privacy:metadata:hold:ueids',
            'timecreated' => 'privacy:metadata:hold:timecreated',
        ], 'privacy:metadata:hold');
        $collection->add_database_table('tool_adeleautogroup_course', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:course');
        $collection->add_database_table('tool_adeleautogroup_rule', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:rule');
        $collection->add_subsystem_link('core_group', [], 'privacy:metadata:core_group');
        return $collection;
    }

    /**
     * The course contexts with data about the user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $params = ['level' => CONTEXT_COURSE, 'userid' => $userid];
        $sources = ['member' => 'userid', 'hold' => 'userid', 'course' => 'usermodified', 'rule' => 'usermodified'];
        foreach ($sources as $table => $field) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {tool_adeleautogroup_{$table}} t
                   JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                  WHERE t.{$field} = :userid",
                $params
            );
        }
        return $contextlist;
    }

    /**
     * The users with data in a context.
     *
     * @param userlist $userlist The list.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_adeleautogroup_member} WHERE courseid = :courseid', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_adeleautogroup_hold} WHERE courseid = :courseid', $params);
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {tool_adeleautogroup_course} WHERE courseid = :courseid',
            $params
        );
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {tool_adeleautogroup_rule} WHERE courseid = :courseid',
            $params
        );
    }

    /**
     * Export the user's data.
     *
     * @param approved_contextlist $contextlist The contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $courseid = (int) $context->instanceid;
            $memberships = [];
            foreach ($DB->get_records('tool_adeleautogroup_member', ['courseid' => $courseid, 'userid' => $userid], 'id') as $m) {
                $sources = [];
                foreach ($DB->get_records('tool_adeleautogroup_source', ['memberid' => $m->id], 'id') as $s) {
                    $sources[] = [
                        'enrolment' => (int) $s->ueid,
                        'hostenrolment' => (int) $s->hostueid,
                        'learningpath' => (int) $s->lpid,
                        'hostcourse' => (int) $s->hostid,
                    ];
                }
                $memberships[] = [
                    'group' => (int) $m->groupid,
                    'status' => $m->status,
                    'phase' => (int) $m->phase,
                    'timecreated' => transform::datetime($m->timecreated),
                    'timemodified' => transform::datetime($m->timemodified),
                    'sources' => $sources,
                ];
            }
            $changes = [];
            $config = $DB->get_record('tool_adeleautogroup_course', ['courseid' => $courseid, 'usermodified' => $userid]);
            if ($config) {
                $changes[] = ['what' => 'configuration', 'timemodified' => transform::datetime($config->timemodified)];
            }
            foreach ($DB->get_records('tool_adeleautogroup_rule', ['courseid' => $courseid, 'usermodified' => $userid]) as $rule) {
                $changes[] = ['what' => 'rule ' . $rule->id, 'timemodified' => transform::datetime($rule->timemodified)];
            }
            $hold = $DB->get_record('tool_adeleautogroup_hold', ['courseid' => $courseid, 'userid' => $userid]);
            $holdinfo = $hold ? ['since' => transform::datetime($hold->timecreated),
                'enrolments' => array_values(array_filter(array_map('intval', explode(',', (string) $hold->ueids))))] : null;
            if ($memberships || $changes || $holdinfo) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'tool_adeleautogroup')],
                    (object) ['memberships' => $memberships, 'changes' => $changes, 'hold' => $holdinfo]
                );
            }
        }
    }

    /**
     * Delete everything about everyone in a context.
     *
     * @param \context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if (!$context instanceof \context_course) {
            return;
        }
        $courseid = (int) $context->instanceid;
        // Everyone with a record in the course, read under the course lock (re-audit 2026120101,
        // N03): a person a run is adding right now is included once the run is done.
        self::hold_and_forget($courseid, null);
        $DB->set_field('tool_adeleautogroup_course', 'usermodified', 0, ['courseid' => $courseid]);
        $DB->set_field('tool_adeleautogroup_rule', 'usermodified', 0, ['courseid' => $courseid]);
    }

    /**
     * Delete the user's data in the given contexts.
     *
     * @param approved_contextlist $contextlist The contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::delete_users((int) $context->instanceid, [$userid]);
            }
        }
    }

    /**
     * Delete the data of several users in one context.
     *
     * @param approved_userlist $userlist The users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            self::delete_users((int) $context->instanceid, $userlist->get_userids());
        }
    }

    /**
     * Remove the records about people in a course; keep the configuration, without its author.
     *
     * @param int $courseid The course.
     * @param int[] $userids The people.
     * @return void
     */
    private static function delete_users(int $courseid, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        self::hold_and_forget($courseid, array_map('intval', $userids));
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['courseid'] = $courseid;
        foreach (['course', 'rule'] as $table) {
            $DB->set_field_select(
                'tool_adeleautogroup_' . $table,
                'usermodified',
                0,
                "courseid = :courseid AND usermodified {$insql}",
                $params
            );
        }
    }

    /**
     * Forget the people's records in a course - and keep the automation away from them there.
     *
     * Without its records the tool would read a person removed by hand as a newcomer and add them
     * again, or take the person's membership for nobody's (audit 01.12.2026, AG-05). So a person
     * who still holds an ADELE enrolment in the course gets a hold: the bare fact (course, person,
     * time) that the tool leaves them alone there. Group memberships stay as they are; a membership
     * with the tool's marker but without its record is never taken for the tool's own again
     * (reconciler::owns()). The hold ends by itself with the person's last ADELE enrolment in the
     * course it was made for - a later enrolment is a new start (D04) -, after holdmaxdays, or with
     * the deletion of the user (E2, decided 01.12.2026).
     *
     * @param int $courseid The course.
     * @param int[]|null $userids The people; null: everyone with a record in the course, read under the lock.
     * @return void
     */
    private static function hold_and_forget(int $courseid, ?array $userids): void {
        global $DB;
        if ($userids !== null) {
            $userids = array_values(array_unique(array_map('intval', $userids)));
            if (!$userids) {
                return;
            }
        }
        // Under the course lock, like every run of the course: a run cannot be between its snapshot
        // and its change for these people while their records go (re-audit 01.12.2026, AG-05). The
        // run also reads the hold again in each person's transaction.
        $lock = \tool_adeleautogroup\local\lock::course($courseid);
        $transaction = null;
        try {
            $transaction = $DB->start_delegated_transaction();
            if ($userids === null) {
                $userids = array_map('intval', $DB->get_fieldset_select(
                    'tool_adeleautogroup_member',
                    'DISTINCT userid',
                    'courseid = ?',
                    [$courseid]
                ));
                if (!$userids) {
                    $transaction->allow_commit();
                    return;
                }
            }
            $ueids = (new \tool_adeleautogroup\local\adele_adapter())->adele_ueids($courseid, $userids);
            foreach ($userids as $userid) {
                $mine = $ueids[$userid] ?? [];
                $hold = $DB->get_record('tool_adeleautogroup_hold', ['courseid' => $courseid, 'userid' => $userid]);
                if (!$mine) {
                    continue;
                }
                if ($hold) {
                    // Held already: the hold now covers the enrolments of today as well.
                    $all = array_unique(array_merge(array_filter(array_map('intval', explode(',', (string) $hold->ueids))), $mine));
                    sort($all);
                    $DB->set_field('tool_adeleautogroup_hold', 'ueids', implode(',', $all), ['id' => $hold->id]);
                } else {
                    $DB->insert_record('tool_adeleautogroup_hold', (object) ['courseid' => $courseid, 'userid' => $userid,
                        'ueids' => implode(',', $mine), 'timecreated' => time()]);
                }
            }
            cleanup::users_in_course($courseid, $userids);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if ($transaction) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
