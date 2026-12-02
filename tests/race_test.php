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

use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Ownership, races and retry (audit 01.12.2026, AG-03): what happens between the snapshot of a run
 * and its change of a person is played deterministically through the reconciler's test seam - a
 * manual removal and re-adding, a manual adding, a failure, a Groups API that returns false or
 * throws, a duplicate task, a manual override during the run, a marker of an earlier installation,
 * and the portioned run. The same races with two processes and a barrier run in the integration
 * workflow (M07).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 * @covers     \tool_adeleautogroup\task\reconcile_course
 */
final class race_test extends autogroup_testcase {
    /** @var \stdClass Target course Z. */
    private $z;
    /** @var \stdClass Host course H. */
    private $h;
    /** @var int Learning path. */
    private $lp;
    /** @var \stdClass A group of Z. */
    private $group;

    /**
     * Z is the node course of a path embedded in H; one existing-group rule with removal on.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        // The rollbacks under test need real transactions: no reset of the test by a rollback of
        // an outer transaction (it would turn every rollback here into a nested, deferred one).
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $this->h = $gen->create_course();
        $this->lp = $this->path([(int) $this->z->id]);
        $this->embed($this->lp, (int) $this->h->id);
        $this->group = $gen->create_group(['courseid' => $this->z->id]);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'removepolicy' => 1]);
    }

    /**
     * A learner who also holds a manual enrolment in Z (so core keeps the group membership when the
     * ADELE enrolment goes), already in the group by the tool.
     *
     * @return int The user.
     */
    private function managed_learner(): int {
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $this->getDataGenerator()->enrol_user($userid, $this->z->id, 'student', 'manual');
        $this->run_course((int) $this->z->id);
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $this->group->id, $userid)->status);
        return $userid;
    }

    /**
     * The membership row.
     *
     * @param int $userid The user.
     * @return \stdClass|null
     */
    private function gm(int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('groups_members', ['groupid' => $this->group->id, 'userid' => $userid]) ?: null;
    }

    /**
     * Removed and added again by hand between the snapshot and the removal: the new membership is
     * the person's own and stays, although the plan said "remove".
     *
     * @return void
     */
    public function test_readd_between_snapshot_and_removal(): void {
        $userid = $this->managed_learner();
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $groupid = (int) $this->group->id;
        reconciler::set_test_hook(function (string $point, array $context) use ($groupid, $userid) {
            if ($point === 'person' && $context['userid'] === $userid && $context['plan']->remove) {
                groups_remove_member($groupid, $userid);
                groups_add_member($groupid, $userid);
            }
        });
        $result = $this->run_course((int) $this->z->id);
        $this->assertEquals(0, $result->counts['removed']);
        $this->assertEquals(0, $result->counts['errors']);
        $gm = $this->gm($userid);
        $this->assertNotNull($gm, 'The membership added by hand stays.');
        $this->assertEquals('', (string) $gm->component);
        // The manual removal made the record an exception before the run's change; the run noticed
        // and left the person to the next run, which ends the phase without touching the group.
        reconciler::set_test_hook(null);
        $again = $this->run_course((int) $this->z->id);
        $this->assertEquals(0, $again->counts['removed']);
        $this->assertEquals(reconciler::ENDED, $this->member($groupid, $userid)->status);
        $this->assertEquals((int) $gm->id, (int) $this->gm($userid)->id);
    }

    /**
     * The removal does not take (a membership is there again right after the Groups API removed it,
     * as an observer of another plugin could do): an error, the person is rolled back completely and
     * nothing reads as removed (re-audit 01.12.2026, P0-04).
     *
     * @return void
     */
    public function test_removal_that_does_not_take_is_an_error(): void {
        $userid = $this->managed_learner();
        $groupid = (int) $this->group->id;
        $before = $this->gm($userid);
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        reconciler::set_test_hook(function (string $point, array $context) use ($groupid, $userid) {
            if ($point === 'removed' && $context['userid'] === $userid) {
                groups_add_member($groupid, $userid);
            }
        });
        $result = $this->run_course((int) $this->z->id);
        $this->resetDebugging();
        reconciler::set_test_hook(null);
        $this->assertEquals(1, $result->counts['errors']);
        $this->assertEquals(0, $result->counts['removed']);
        $m = $this->member($groupid, $userid);
        $this->assertEquals(reconciler::MANAGED, $m->status, 'Rolled back: the phase has not ended.');
        $this->assertEquals((int) $before->id, (int) $m->gmid, 'Rolled back: the own membership is still the own one.');
        $this->assertEquals((int) $before->id, (int) $this->gm($userid)->id);

        // The next run, without the interference, removes it.
        $again = $this->run_course((int) $this->z->id);
        $this->assertEquals(1, $again->counts['removed']);
        $this->assertNull($this->gm($userid));
        $this->assertEquals(0, (int) $this->member($groupid, $userid)->gmid);
    }

    /**
     * Added by hand between the snapshot and the adding: no second adding, the membership is the
     * person's own (foreign) and the tool never removes it.
     *
     * @return void
     */
    public function test_manual_add_between_snapshot_and_add(): void {
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $this->getDataGenerator()->enrol_user($userid, $this->z->id, 'student', 'manual');
        $groupid = (int) $this->group->id;
        reconciler::set_test_hook(function (string $point, array $context) use ($groupid, $userid) {
            if ($point === 'person' && $context['userid'] === $userid && $context['plan']->add) {
                groups_add_member($groupid, $userid);
            }
        });
        $result = $this->run_course((int) $this->z->id);
        reconciler::set_test_hook(null);
        $this->assertEquals(0, $result->counts['added']);
        $this->assertEquals(reconciler::FOREIGN, $this->member($groupid, $userid)->status);
        $this->assertEquals('', (string) $this->gm($userid)->component);

        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertNotNull($this->gm($userid), 'A foreign membership is never removed.');
    }

    /**
     * A failure in the middle of one person rolls that person back completely (no record, no
     * source, no membership), the others go on, the run is partial, a follow-up task is queued,
     * and the retry does it.
     *
     * @return void
     */
    public function test_failure_rolls_back_and_is_retried(): void {
        global $DB;
        $a = $this->learner($this->lp, (int) $this->h->id);
        $b = $this->learner($this->lp, (int) $this->h->id);
        $fail = true;
        reconciler::set_test_hook(function (string $point, array $context) use ($b, &$fail) {
            if ($point === 'person' && $context['userid'] === $b && $fail) {
                throw new \coding_exception('injected');
            }
        });
        // Only the task under test (the enrolments queued their own).
        $DB->delete_records('task_adhoc', ['component' => 'tool_adeleautogroup']);
        $config = \tool_adeleautogroup\local\course_config::get((int) $this->z->id);
        $task = new reconcile_course();
        $task->set_custom_data(['courseid' => (int) $this->z->id, 'revision' => (int) $config->revision, 'origin' => 'test']);
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->resetDebugging();
        $this->assertEquals([$a], $this->members((int) $this->group->id));
        $this->assertNull($this->member((int) $this->group->id, $b), 'Rolled back: no record.');
        $run = $DB->get_records('tool_adeleautogroup_run', ['courseid' => $this->z->id], 'id DESC', '*', 0, 1);
        $run = reset($run);
        $this->assertEquals('partial', $run->status);
        $this->assertEquals(1, (int) $run->errors);
        $retries = \core\task\manager::get_adhoc_tasks(reconcile_course::class);
        $this->assertCount(1, $retries, 'A follow-up task is queued.');
        $retry = reset($retries);
        $this->assertGreaterThan(time(), (int) $retry->get_next_run_time(), 'Errors wait before the retry.');

        $fail = false;
        $this->run_course((int) $this->z->id);
        $this->assertEquals($this->ids([$a, $b]), $this->members((int) $this->group->id));
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $this->group->id, $b)->status);
    }

    /**
     * The Groups API returns false (the person is no longer enrolled): rolled back, no record that
     * would later read as an exception.
     *
     * @return void
     */
    public function test_groups_api_false_is_an_error(): void {
        $userid = $this->learner($this->lp, (int) $this->h->id);
        reconciler::set_test_hook(function (string $point, array $context) use ($userid) {
            if ($point === 'person' && $context['userid'] === $userid) {
                $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
            }
        });
        $result = $this->run_course((int) $this->z->id);
        $this->resetDebugging();
        reconciler::set_test_hook(null);
        $this->assertEquals(1, $result->counts['errors']);
        $this->assertEquals(0, $result->counts['added']);
        $this->assertNull($this->member((int) $this->group->id, $userid));

        $again = $this->run_course((int) $this->z->id);
        $this->assertEquals(0, $again->counts['errors'] + $again->counts['excluded']);
        $this->assertNull($this->member((int) $this->group->id, $userid));
    }

    /**
     * The Groups API throws (the group was deleted meanwhile): rolled back; the target is missing,
     * nobody is marked as an exception.
     *
     * @return void
     */
    public function test_groups_api_exception_is_an_error(): void {
        global $DB;
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $groupid = (int) $this->group->id;
        reconciler::set_test_hook(function (string $point, array $context) use ($groupid) {
            if ($point === 'person') {
                groups_delete_group($groupid);
            }
        });
        $result = $this->run_course((int) $this->z->id);
        $this->resetDebugging();
        reconciler::set_test_hook(null);
        $this->assertEquals(1, $result->counts['errors']);
        $this->assertNull($this->member($groupid, $userid));
        $this->assertEquals(0, $DB->count_records('tool_adeleautogroup_member', ['status' => reconciler::EXCLUDED]));
        $this->assertEquals(
            \tool_adeleautogroup\local\targets::MISSING,
            $DB->get_field('tool_adeleautogroup_target', 'status', ['courseid' => $this->z->id, 'groupid' => $groupid])
        );
    }

    /**
     * Two tasks of the same course and revision (a continuation next to an event task): the
     * second finds nothing to do; nobody is added twice.
     *
     * @return void
     */
    public function test_duplicate_task(): void {
        global $DB;
        $a = $this->learner($this->lp, (int) $this->h->id);
        $b = $this->learner($this->lp, (int) $this->h->id);
        $DB->delete_records('task_adhoc', ['component' => 'tool_adeleautogroup']);
        $revision = (int) \tool_adeleautogroup\local\course_config::get((int) $this->z->id)->revision;
        reconcile_course::queue((int) $this->z->id, $revision, 'event');
        $twin = new reconcile_course();
        $twin->set_custom_data(['courseid' => (int) $this->z->id, 'revision' => $revision, 'origin' => 'continue']);
        \core\task\manager::queue_adhoc_task($twin);
        $this->assertEquals(2, $this->run_tool_tasks());
        $this->assertEquals($this->ids([$a, $b]), $this->members((int) $this->group->id));
        $this->assertEquals(2, $DB->count_records('groups_members', ['groupid' => $this->group->id]));
        $runs = array_values($DB->get_records('tool_adeleautogroup_run', ['courseid' => $this->z->id], 'id'));
        $last = end($runs);
        $this->assertEquals(0, (int) $last->added);
    }

    /**
     * A manual removal of a person the run already handled, made while the run goes on: an
     * exception, and the run does not undo it - neither now nor later.
     *
     * @return void
     */
    public function test_override_during_run(): void {
        $a = $this->learner($this->lp, (int) $this->h->id);
        $b = $this->learner($this->lp, (int) $this->h->id);
        $groupid = (int) $this->group->id;
        reconciler::set_test_hook(function (string $point, array $context) use ($groupid, $a, $b) {
            if ($point === 'person' && $context['userid'] === $b) {
                groups_remove_member($groupid, $a);
            }
        });
        $this->run_course((int) $this->z->id);
        reconciler::set_test_hook(null);
        $this->assertEquals([$b], $this->members($groupid));
        $this->assertEquals(reconciler::EXCLUDED, $this->member($groupid, $a)->status);
        $this->run_course((int) $this->z->id);
        $this->run_sweep();
        $this->assertEquals([$b], $this->members($groupid));
    }

    /**
     * Ownership is the identity of the row the tool added, not its marker or its time: a row with
     * the tool's marker and the record's id, added by someone else in the same second (an earlier
     * installation, a reused id, a script), is not the tool's own and is never removed.
     *
     * @return void
     */
    public function test_marker_of_earlier_installation(): void {
        global $DB;
        $userid = $this->managed_learner();
        $m = $this->member((int) $this->group->id, $userid);
        $gm = $this->gm($userid);
        $this->assertTrue(reconciler::owns($gm, $m));
        $this->assertEquals((int) $gm->id, (int) $m->gmid, 'The record remembers the row it added.');
        // Same marker, same itemid, same second - but another row.
        $DB->delete_records('groups_members', ['id' => $gm->id]);
        $DB->insert_record('groups_members', (object) ['groupid' => $this->group->id, 'userid' => $userid,
            'timeadded' => (int) $gm->timeadded, 'component' => reconciler::COMPONENT, 'itemid' => (int) $m->id]);
        $this->assertFalse(reconciler::owns($this->gm($userid), $m));

        $this->run_course((int) $this->z->id);
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $this->group->id, $userid)->status);
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertNotNull($this->gm($userid), 'Not the tool\'s: not removed.');
    }

    /**
     * A privacy deletion between the snapshot of a run and its change for the person: the run does
     * not write the deleted record back, does not add the person and leaves the hold in place.
     *
     * @return void
     */
    public function test_privacy_deletion_during_run(): void {
        global $DB;
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $context = \context_course::instance($this->z->id);
        reconciler::set_test_hook(function (string $point, array $context2) use ($userid, $context) {
            if ($point === 'person' && $context2['userid'] === $userid) {
                \tool_adeleautogroup\privacy\provider::delete_data_for_users(
                    new \core_privacy\local\request\approved_userlist($context, 'tool_adeleautogroup', [$userid])
                );
            }
        });
        $result = $this->run_course((int) $this->z->id);
        reconciler::set_test_hook(null);
        $this->assertEquals(0, $result->counts['added']);
        $this->assertNull($this->gm($userid));
        $this->assertNull($this->member((int) $this->group->id, $userid), 'No record written back.');
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['courseid' => $this->z->id, 'userid' => $userid]));
        $this->run_course((int) $this->z->id);
        $this->assertNull($this->gm($userid), 'Held: not added later either.');
    }

    /**
     * The row is replaced between the snapshot and the removal without any event (another plugin
     * writing groups_members directly): the record is unchanged, so the plan still holds - but the
     * row the run locks is not the tool's own any more and stays (the fresh check before removing).
     *
     * @return void
     */
    public function test_row_swapped_without_event_is_not_removed(): void {
        global $DB;
        $userid = $this->managed_learner();
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $groupid = (int) $this->group->id;
        $swapped = null;
        reconciler::set_test_hook(function (string $point, array $context) use ($DB, $groupid, $userid, &$swapped) {
            if ($point === 'person' && $context['userid'] === $userid && $context['plan']->remove) {
                $DB->delete_records('groups_members', ['groupid' => $groupid, 'userid' => $userid]);
                $swapped = $DB->insert_record('groups_members', (object) ['groupid' => $groupid, 'userid' => $userid,
                    'timeadded' => time(), 'component' => '', 'itemid' => 0]);
            }
        });
        try {
            $result = $this->run_course((int) $this->z->id);
        } finally {
            reconciler::set_test_hook(null);
        }
        $this->assertNotNull($swapped, 'The run planned the removal.');
        $this->assertEquals(0, $result->counts['removed']);
        $this->assertEquals((int) $swapped, (int) $this->gm($userid)->id, 'The row that is not the own one stays.');
    }

    /**
     * A held person is not even planned for: the run skips them before the plan (the check in the
     * person's transaction is the second line, for a hold that comes after the snapshot).
     *
     * @return void
     */
    public function test_held_person_is_not_planned(): void {
        $userid = $this->managed_learner();
        \tool_adeleautogroup\privacy\provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            \context_course::instance($this->z->id),
            'tool_adeleautogroup',
            [$userid]
        ));
        $planned = [];
        reconciler::set_test_hook(function (string $point, array $context) use (&$planned) {
            if ($point === 'person') {
                $planned[] = (int) $context['userid'];
            }
        });
        try {
            $this->run_course((int) $this->z->id);
        } finally {
            reconciler::set_test_hook(null);
        }
        $this->assertNotContains($userid, $planned);
        $this->assertNotNull($this->gm($userid), 'The membership stays as it was.');
        $this->assertNull($this->member((int) $this->group->id, $userid), 'No record written back.');
    }

    /**
     * Uninstalled and installed again: the markers stay in groups_members, the tool's records are
     * gone. The tool takes none of these memberships for its own.
     *
     * @return void
     */
    public function test_reinstall_with_markers_left(): void {
        global $DB;
        $userid = $this->managed_learner();
        $old = $this->gm($userid);
        $this->assertEquals(reconciler::COMPONENT, $old->component);
        $DB->delete_records('tool_adeleautogroup_source');
        $DB->delete_records('tool_adeleautogroup_member');

        $this->run_course((int) $this->z->id);
        $m = $this->member((int) $this->group->id, $userid);
        $this->assertEquals(reconciler::FOREIGN, $m->status);
        $this->assertNotEquals((int) $old->itemid, (int) $m->id);
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertNotNull($this->gm($userid));
    }

    /**
     * At most maxchanges changes per run; the task continues in follow-up tasks until done.
     *
     * @return void
     */
    public function test_portioned_run(): void {
        global $DB;
        set_config('maxchanges', 2, 'tool_adeleautogroup');
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $users[] = $this->learner($this->lp, (int) $this->h->id);
        }
        $first = $this->run_course((int) $this->z->id);
        $this->assertTrue($first->more);
        $this->assertEquals('partial', $first->status);
        $this->assertEquals(2, $first->counts['added']);

        $DB->delete_records('task_adhoc', ['component' => 'tool_adeleautogroup']);
        reconcile_course::queue(
            (int) $this->z->id,
            (int) \tool_adeleautogroup\local\course_config::get((int) $this->z->id)->revision,
            'manual'
        );
        $this->assertEquals(2, $this->run_tool_tasks(), 'One task and one continuation.');
        $this->assertEquals($this->ids($users), $this->members((int) $this->group->id));
    }

    /**
     * Sorted ids.
     *
     * @param int[] $ids The ids.
     * @return int[]
     */
    private function ids(array $ids): array {
        sort($ids);
        return $ids;
    }
}
