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

use tool_adeleautogroup\local\adapter_unavailable;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Opt-in, revisions, events, the sweep, ADELE unavailable and repeated work (T13, T15, T21, T22).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 * @covers     \tool_adeleautogroup\observer
 * @covers     \tool_adeleautogroup\task\reconcile_course
 * @covers     \tool_adeleautogroup\task\sweep
 */
final class safety_test extends autogroup_testcase {
    /** @var \stdClass Activated course. */
    private $z1;
    /** @var \stdClass Configured, not activated course. */
    private $z2;
    /** @var \stdClass Host. */
    private $h;
    /** @var int Path with both node courses. */
    private $lp;
    /** @var \stdClass Group in Z1. */
    private $g1;
    /** @var \stdClass Group in Z2. */
    private $g2;

    /**
     * Two node courses of one path; only Z1 gets activated.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z1 = $gen->create_course();
        $this->z2 = $gen->create_course();
        $this->h = $gen->create_course();
        $this->lp = $this->path([(int) $this->z1->id, (int) $this->z2->id], 'Pfad');
        $this->embed($this->lp, (int) $this->h->id);
        $this->g1 = $gen->create_group(['courseid' => $this->z1->id]);
        $this->g2 = $gen->create_group(['courseid' => $this->z2->id]);
        course_config::set_roles((int) $this->z1->id, true, false);
        course_config::set_roles((int) $this->z2->id, true, false);
        $this->rule((int) $this->z1->id, ['groupid' => $this->g1->id, 'lpid' => $this->lp]);
        $this->rule((int) $this->z2->id, ['groupid' => $this->g2->id, 'lpid' => $this->lp]);
    }

    /**
     * Only the activated course changes - by event, task, CLI-like run or sweep (T21).
     *
     * @return void
     */
    public function test_only_activated_course_changes(): void {
        $this->preventResetByRollback();
        $u = $this->learner($this->lp, (int) $this->h->id);
        // Not active: a run is skipped, no task for an event.
        $result = $this->run_course((int) $this->z1->id);
        $this->assertEquals('skipped', $result->status);
        $this->assertEquals(0, $this->run_tool_tasks());

        course_config::activate((int) $this->z1->id);
        $this->assertEquals(0, $this->run_tool_tasks(), 'Activation through the API queues nothing on its own.');
        // An ADELE event for the path reaches Z1 through its routes once a run saved them.
        $this->run_course((int) $this->z1->id);
        $this->assertEquals([$u], $this->members((int) $this->g1->id));
        $v = $this->learner($this->lp, (int) $this->h->id);
        $this->assertGreaterThanOrEqual(1, $this->run_tool_tasks(), 'The enrolment event queued a run.');
        $this->assertEquals($this->sorted([$u, $v]), $this->members((int) $this->g1->id));

        $this->run_sweep();
        $this->assertEquals([], $this->members((int) $this->g2->id), 'Z2 is never touched.');
        $this->assertFalse(\core\task\manager::get_adhoc_tasks(reconcile_course::class) &&
            array_filter(
                \core\task\manager::get_adhoc_tasks(reconcile_course::class),
                fn($t) => (int) $t->get_custom_data()->courseid === (int) $this->z2->id
            ));
    }

    /**
     * A task queued before a deactivation does nothing; after reactivation the old task is stale
     * (T22).
     *
     * @return void
     */
    public function test_stale_revision_and_deactivation(): void {
        $this->preventResetByRollback();
        $u = $this->learner($this->lp, (int) $this->h->id);
        $config = course_config::activate((int) $this->z1->id);
        reconcile_course::queue((int) $this->z1->id, (int) $config->revision, 'test');
        course_config::deactivate((int) $this->z1->id);
        $this->run_tool_tasks();
        $this->assertEquals([], $this->members((int) $this->g1->id), 'Deactivated: no mutation.');

        $old = (int) $config->revision;
        course_config::activate((int) $this->z1->id);
        $result = (new reconciler())->run((int) $this->z1->id, 'test', true, $old);
        $this->assertEquals('skipped', $result->status);
        $this->assertEquals('stale revision', $result->message);
        $this->assertEquals([], $this->members((int) $this->g1->id));

        // A manual removal while deactivated stays an exception after reactivation.
        $this->run_course((int) $this->z1->id);
        $this->assertEquals([$u], $this->members((int) $this->g1->id));
        course_config::deactivate((int) $this->z1->id);
        groups_remove_member($this->g1->id, $u);
        course_config::activate((int) $this->z1->id);
        $this->run_course((int) $this->z1->id);
        $this->assertEquals([], $this->members((int) $this->g1->id));
    }

    /**
     * ADELE switched off: nothing is changed, the run is logged as blocked; back on: converges (T15).
     *
     * @return void
     */
    public function test_adele_disabled_blocks_without_mutation(): void {
        global $DB;
        $u = $this->learner($this->lp, (int) $this->h->id);
        $this->activate((int) $this->z1->id);
        $this->run_course((int) $this->z1->id);
        $this->assertEquals([$u], $this->members((int) $this->g1->id));
        $v = $this->learner($this->lp, (int) $this->h->id);

        $enabled = explode(',', get_config('core', 'enrol_plugins_enabled'));
        set_config('enrol_plugins_enabled', implode(',', array_diff($enabled, ['adele'])));
        try {
            $this->run_course((int) $this->z1->id);
            $this->fail('A run must refuse without ADELE.');
        } catch (adapter_unavailable $e) {
            $this->assertStringContainsString('disabled', $e->a);
        }
        $this->assertEquals([$u], $this->members((int) $this->g1->id), 'No mass removal, no addition.');
        $this->assertEquals('blocked', $DB->get_field_sql(
            'SELECT status FROM {tool_adeleautogroup_run} WHERE courseid = ? ORDER BY id DESC',
            [$this->z1->id],
            IGNORE_MULTIPLE
        ));

        set_config('enrol_plugins_enabled', implode(',', $enabled));
        $this->run_course((int) $this->z1->id);
        $this->assertEquals($this->sorted([$u, $v]), $this->members((int) $this->g1->id), 'Converges.');
    }

    /**
     * A missed event is caught by the sweep; repeated runs and duplicate events are idempotent
     * (T13, T15). Lock contention needs two processes - see the local concurrency check.
     *
     * @return void
     */
    public function test_missed_event_and_duplicates(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->activate((int) $this->z1->id);
        $this->run_course((int) $this->z1->id);
        $u = $this->learner($this->lp, (int) $this->h->id);
        // The event is lost.
        $DB->delete_records('task_adhoc');
        $this->assertEquals([], $this->members((int) $this->g1->id));
        $this->run_sweep();
        $this->assertEquals([$u], $this->members((int) $this->g1->id), 'The sweep converges.');

        // Duplicate tasks: one run adds, the others do nothing.
        $config = course_config::get((int) $this->z1->id);
        $v = $this->learner($this->lp, (int) $this->h->id);
        for ($i = 0; $i < 3; $i++) {
            $task = new reconcile_course();
            $task->set_custom_data(['courseid' => (int) $this->z1->id, 'revision' => (int) $config->revision, 'origin' => 'dup']);
            \core\task\manager::queue_adhoc_task($task);
        }
        $this->run_tool_tasks();
        $this->assertEquals($this->sorted([$u, $v]), $this->members((int) $this->g1->id));
        $this->assertEquals(1, $DB->count_records('groups_members', ['groupid' => $this->g1->id, 'userid' => $v]));
    }

    /**
     * Group member added by the tool is not taken for a manual addition; a manual removal during
     * the run's absence is an exception (T13).
     *
     * @return void
     */
    public function test_own_events_are_not_manual(): void {
        $u = $this->learner($this->lp, (int) $this->h->id);
        $this->activate((int) $this->z1->id);
        $this->run_course((int) $this->z1->id);
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $this->g1->id, $u)->status);
        // Re-running with the membership in place stays managed.
        $this->run_course((int) $this->z1->id);
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $this->g1->id, $u)->status);
    }

    /**
     * Ascending ints.
     *
     * @param int[] $ids Ids.
     * @return int[]
     */
    private function sorted(array $ids): array {
        sort($ids);
        return $ids;
    }
}
