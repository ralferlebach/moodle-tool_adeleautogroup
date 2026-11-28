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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/autogroup_testcase.php');

use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Event routing: which events queue which courses; the observer never changes a group itself.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\observer
 */
final class observer_test extends autogroup_testcase {
    /**
     * A change in a host course queues the active target course through its routes; an inactive
     * course is never queued; a deactivated one neither (T21, T22).
     *
     * @return void
     */
    public function test_routing(): void {
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $unrelated = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        course_config::set_roles((int) $z->id, true, false);

        $gen->enrol_user($gen->create_user()->id, $h->id, 'student');
        $this->assertEquals([], $this->queued(), 'Inactive: nothing.');

        $this->activate((int) $z->id);
        $this->run_course((int) $z->id);
        $gen->enrol_user($gen->create_user()->id, $h->id, 'student');
        $this->assertEquals([(int) $z->id], $this->queued(), 'Host change reaches the target course.');
        $this->clear();

        $gen->enrol_user($gen->create_user()->id, $unrelated->id, 'student');
        $this->assertEquals([], $this->queued());

        \enrol_adele\event\learning_path_reconciled::create([
            'context' => \context_system::instance(),
            'other' => ['learningpathid' => $lp],
        ])->trigger();
        $this->assertEquals([(int) $z->id], $this->queued(), 'A path event reaches the course.');
        $this->clear();

        course_config::deactivate((int) $z->id);
        $gen->enrol_user($gen->create_user()->id, $h->id, 'student');
        $this->assertEquals([], $this->queued(), 'Deactivated: nothing.');
    }

    /**
     * A deleted group makes its target missing; removing a member as a by-product of a full
     * unenrolment is no exception (T14, T09).
     *
     * @return void
     */
    public function test_group_events(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $u = $this->learner($lp, (int) $h->id);
        $this->run_course((int) $z->id);

        // Core removes the membership with the last enrolment: no exception.
        $this->unenrol($this->adele_ue($lp, (int) $z->id, $u));
        $this->assertEquals([], $this->members((int) $group->id));
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $group->id, $u)->status);
        $this->run_course((int) $z->id);
        $this->assertEquals(reconciler::ENDED, $this->member((int) $group->id, $u)->status);

        groups_delete_group($group->id);
        $this->assertEquals('missing', $DB->get_field('tool_adeleautogroup_target', 'status', ['courseid' => $z->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['courseid' => $z->id]));
    }

    /**
     * The courses with a queued run.
     *
     * @return int[]
     */
    private function queued(): array {
        $ids = [];
        foreach (\core\task\manager::get_adhoc_tasks(reconcile_course::class) as $task) {
            $ids[] = (int) $task->get_custom_data()->courseid;
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    }

    /**
     * Forget the queued tasks.
     *
     * @return void
     */
    private function clear(): void {
        global $DB;
        $DB->delete_records('task_adhoc');
    }
}
