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

use enrol_adele\local\instance_manager;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\local\rules;

/**
 * The ADELE world the tests run in, built the way ADELE builds it: a learning path whose node
 * course is Z, mod_adele embeddings in host courses H, learners with an own enrolment in H, a user
 * path with the node accessible, and enrol_adele's own reconciler creating the enrolment in Z.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class autogroup_testcase extends \advanced_testcase {
    /**
     * Skip without the ADELE family in the version the tool needs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        foreach (['\local_adele\enrol_state', '\mod_adele\local\host_policy', '\enrol_adele\local\instance_manager'] as $class) {
            if (!class_exists($class)) {
                $this->markTestSkipped("{$class} is required.");
            }
        }
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A learning path with one node per course.
     *
     * @param int[] $nodecourseids The node courses.
     * @param string $name Its name.
     * @return int The learning path.
     */
    protected function path(array $nodecourseids, string $name = 'Pfad'): int {
        global $DB;
        $nodes = [];
        foreach (array_values($nodecourseids) as $i => $courseid) {
            $nodes[] = [
                'id' => 'dndnode_' . ($i + 1),
                'type' => 'courseNode',
                'parentCourse' => $i === 0 ? ['starting_node'] : [],
                'data' => ['course_node_id' => [(int) $courseid]],
            ];
        }
        return (int) $DB->insert_record('local_adele_learning_paths', (object) [
            'name' => $name,
            'description' => '',
            'timecreated' => time(),
            'timemodified' => time(),
            'createdby' => get_admin()->id,
            'json' => json_encode(['tree' => ['nodes' => $nodes, 'edges' => []]]),
        ]);
    }

    /**
     * Embed a learning path in a host course with a mod_adele activity.
     *
     * @param int $lpid The path.
     * @param int $hostid The host course.
     * @param string $participantslist mod_adele's subscription options.
     * @return int The activity record.
     */
    protected function embed(int $lpid, int $hostid, string $participantslist = '1'): int {
        global $DB;
        return (int) $DB->insert_record('adele', (object) [
            'course' => $hostid,
            'name' => 'LP',
            'intro' => '',
            'introformat' => 1,
            'learningpathid' => $lpid,
            'participantslist' => $participantslist,
            'hostenrolmentmode' => 'visible',
            'userlist' => 1,
            'view' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Give a user an active path with every node accessible and let enrol_adele enrol them.
     *
     * @param int $lpid The path.
     * @param int $userid The user.
     * @return void
     */
    protected function grant(int $lpid, int $userid): void {
        global $DB;
        $lp = $DB->get_record('local_adele_learning_paths', ['id' => $lpid], '*', MUST_EXIST);
        $json = json_decode($lp->json, true);
        foreach ($json['tree']['nodes'] as $node) {
            $json['user_path_relation'][$node['id']] = ['feedback' => ['status' => 'accessible']];
        }
        $existing = $DB->get_record('local_adele_path_user', ['learning_path_id' => $lpid, 'user_id' => $userid,
            'status' => 'active']);
        if ($existing) {
            $DB->set_field('local_adele_path_user', 'json', json_encode($json), ['id' => $existing->id]);
        } else {
            $DB->insert_record('local_adele_path_user', (object) [
                'user_id' => $userid, 'course_id' => 0, 'learning_path_id' => $lpid, 'status' => 'active',
                'timecreated' => time(), 'timemodified' => time(), 'createdby' => $userid, 'json' => json_encode($json),
            ]);
        }
        \enrol_adele\local\reconciler::reconcile_user($lpid, $userid);
    }

    /**
     * A learner: own enrolment in the host as a student, then the ADELE enrolment in the node course.
     *
     * @param int $lpid The path.
     * @param int|null $hostid The host course (null: no host enrolment).
     * @param string $method The host enrolment method.
     * @return int The user.
     */
    protected function learner(int $lpid, ?int $hostid, string $method = 'manual'): int {
        $user = $this->getDataGenerator()->create_user();
        if ($hostid) {
            $this->getDataGenerator()->enrol_user($user->id, $hostid, 'student', $method);
        }
        $this->grant($lpid, (int) $user->id);
        return (int) $user->id;
    }

    /**
     * The ADELE enrolment of a user in a course.
     *
     * @param int $lpid The path.
     * @param int $courseid The course.
     * @param int $userid The user.
     * @param int $kind Target or host.
     * @return \stdClass|null The user enrolment.
     */
    protected function adele_ue(int $lpid, int $courseid, int $userid, int $kind = instance_manager::KIND_TARGET): ?\stdClass {
        global $DB;
        $instance = instance_manager::get_instances($lpid, $kind)[$courseid] ?? null;
        if (!$instance) {
            return null;
        }
        return $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]) ?: null;
    }

    /**
     * The enrol instance of an enrolment.
     *
     * @param \stdClass $ue The user enrolment.
     * @return \stdClass
     */
    protected function instance_of(\stdClass $ue): \stdClass {
        global $DB;
        return $DB->get_record('enrol', ['id' => $ue->enrolid], '*', MUST_EXIST);
    }

    /**
     * Unenrol a user enrolment the way the enrolment plugin does it.
     *
     * @param \stdClass $ue The user enrolment.
     * @return void
     */
    protected function unenrol(\stdClass $ue): void {
        $instance = $this->instance_of($ue);
        enrol_get_plugin($instance->enrol)->unenrol_user($instance, (int) $ue->userid);
    }

    /**
     * Suspend or reactivate a user enrolment.
     *
     * @param \stdClass $ue The user enrolment.
     * @param int $status ENROL_USER_ACTIVE or ENROL_USER_SUSPENDED.
     * @param int|null $timeend A new end, if any.
     * @return void
     */
    protected function set_ue(\stdClass $ue, int $status, ?int $timeend = null): void {
        $instance = $this->instance_of($ue);
        enrol_get_plugin($instance->enrol)->update_user_enrol($instance, (int) $ue->userid, $status, null, $timeend);
    }

    /**
     * Configure and activate a course.
     *
     * @param int $courseid The course.
     * @param bool $target Target role.
     * @param bool $host Host role.
     * @return void
     */
    protected function activate(int $courseid, bool $target = true, bool $host = false): void {
        course_config::set_roles($courseid, $target, $host);
        course_config::activate($courseid);
    }

    /**
     * Save a rule.
     *
     * @param int $courseid The course.
     * @param array $fields The rule.
     * @return int The rule id.
     */
    protected function rule(int $courseid, array $fields): int {
        $rule = (object) array_merge([
            'id' => 0, 'courseid' => $courseid, 'role' => 'target', 'mode' => 'existing', 'groupid' => 0, 'lpid' => 0,
            'hostid' => 0, 'groupingmode' => 'none', 'groupingid' => 0, 'groupingname' => '', 'removepolicy' => 0,
            'enabled' => 1, 'lpfilter' => [], 'hostfilter' => [],
        ], $fields);
        return rules::save($rule);
    }

    /**
     * Reconcile a course now.
     *
     * @param int $courseid The course.
     * @param bool $apply Write or preview.
     * @return \stdClass The result.
     */
    protected function run_course(int $courseid, bool $apply = true): \stdClass {
        return (new reconciler())->run($courseid, 'test', $apply);
    }

    /**
     * The members of a group.
     *
     * @param int $groupid The group.
     * @return int[] User ids, ascending.
     */
    protected function members(int $groupid): array {
        global $DB;
        $ids = array_map('intval', $DB->get_fieldset_select('groups_members', 'userid', 'groupid = ?', [$groupid]));
        sort($ids);
        return $ids;
    }

    /**
     * The tool's record about a person in a group.
     *
     * @param int $groupid The group.
     * @param int $userid The person.
     * @return \stdClass|null
     */
    protected function member(int $groupid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('tool_adeleautogroup_member', ['groupid' => $groupid, 'userid' => $userid]) ?: null;
    }

    /**
     * Run the queued adhoc tasks of the tool (and drop the others).
     *
     * @return int How many of the tool's tasks ran.
     */
    protected function run_tool_tasks(): int {
        $ran = 0;
        while ($task = \core\task\manager::get_next_adhoc_task(time() + 1)) {
            if ($task instanceof \tool_adeleautogroup\task\reconcile_course) {
                ob_start();
                try {
                    $task->execute();
                } finally {
                    ob_end_clean();
                }
                $ran++;
            }
            \core\task\manager::adhoc_task_complete($task);
        }
        return $ran;
    }

    /**
     * Run the sweep, quietly.
     *
     * @return void
     */
    protected function run_sweep(): void {
        ob_start();
        try {
            (new \tool_adeleautogroup\task\sweep())->execute();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The automatic group of a target.
     *
     * @param int $courseid The course.
     * @param string $mapkey The target key.
     * @return int The group, 0 for none.
     */
    protected function target_group(int $courseid, string $mapkey): int {
        global $DB;
        return (int) $DB->get_field('tool_adeleautogroup_target', 'groupid', ['courseid' => $courseid, 'mapkey' => $mapkey]);
    }

    /**
     * The carrying sources the tool stored for a person in a group.
     *
     * @param int $groupid The group.
     * @param int $userid The person.
     * @return \stdClass[]
     */
    protected function stored_sources(int $groupid, int $userid): array {
        global $DB;
        $m = $this->member($groupid, $userid);
        return $m ? array_values($DB->get_records('tool_adeleautogroup_source', ['memberid' => $m->id], 'id')) : [];
    }

    /**
     * The own (manual) enrolment of a user in a course.
     *
     * @param int $courseid The course.
     * @param int $userid The user.
     * @return \stdClass
     */
    protected function manual_ue(int $courseid, int $userid): \stdClass {
        global $DB;
        return $DB->get_record_sql(
            "SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = ? AND e.enrol = 'manual' AND ue.userid = ?",
            [$courseid, $userid],
            MUST_EXIST
        );
    }

    /**
     * Run a course until no portion is left.
     *
     * @param int $courseid The course.
     * @return \stdClass[] The results of the runs.
     */
    protected function run_until_done(int $courseid): array {
        $results = [];
        do {
            $results[] = $result = $this->run_course($courseid);
        } while ($result->more && count($results) < 50);
        return $results;
    }

    /**
     * No test seam of the reconciler survives a test.
     *
     * @return void
     */
    protected function tearDown(): void {
        \tool_adeleautogroup\local\reconciler::set_test_hook(null);
        parent::tearDown();
    }
}
