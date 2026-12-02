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

use tool_adeleautogroup\local\cleanup;
use tool_adeleautogroup\local\reconciler;

/**
 * Housekeeping under the course lock (re-audit 2026120101, N03): what is deleted is read again
 * under the lock and deleted in one transaction; a failure leaves everything as it was; the
 * deletion of a user takes their records and holds in every course. The two-process cases are the
 * integration scenarios C01-C03.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\cleanup
 */
final class cleanup_test extends autogroup_testcase {
    /**
     * A failure in the middle of the retention rolls back: the record and its sources stay; the next
     * sweep deletes both.
     *
     * @return void
     */
    public function test_retention_failure_rolls_back(): void {
        global $DB;
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $userid = $this->learner($lp, (int) $h->id);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        $this->unenrol($this->adele_ue($lp, (int) $z->id, $userid));
        $this->run_course((int) $z->id);
        $m = $this->member((int) $group->id, $userid);
        $this->assertEquals(reconciler::ENDED, $m->status);
        // An ended phase keeps no sources; one is added here, so that the rollback has two tables
        // to show (sources are deleted before the records).
        $DB->insert_record('tool_adeleautogroup_source', (object) ['memberid' => $m->id, 'ueid' => 0, 'hostueid' => 0,
            'lpid' => $lp, 'hostid' => $h->id, 'legacy' => 0, 'timecreated' => time()]);
        $sources = 1;
        $DB->set_field('tool_adeleautogroup_member', 'timemodified', time() - 400 * DAYSECS, ['id' => $m->id]);
        set_config('ledgerretention', 365, 'tool_adeleautogroup');

        reconciler::set_test_hook(function (string $point) {
            if ($point === 'cleanup-delete') {
                throw new \coding_exception('failure between sources and records');
            }
        });
        try {
            cleanup::expired_ledger();
            $this->fail('The failure must reach the caller.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('failure between sources and records', $e->getMessage());
        } finally {
            reconciler::set_test_hook(null);
        }
        $this->assertNotNull($this->member((int) $group->id, $userid), 'The record stays.');
        $this->assertEquals(
            $sources,
            $DB->count_records('tool_adeleautogroup_source', ['memberid' => $m->id]),
            'Its sources stay.'
        );

        $this->assertEquals(1, cleanup::expired_ledger());
        $this->assertNull($this->member((int) $group->id, $userid));
        $this->assertEquals(0, $DB->count_records('tool_adeleautogroup_source', ['memberid' => $m->id]));
    }

    /**
     * Deleting a user takes their records and their holds in every course, nothing of anyone else.
     *
     * @return void
     */
    public function test_user_deletion_in_every_course(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $h = $gen->create_course();
        $courses = [$gen->create_course(), $gen->create_course()];
        $lp = $this->path(array_map(fn($c) => (int) $c->id, $courses));
        $this->embed($lp, (int) $h->id);
        $u = $this->learner($lp, (int) $h->id);
        $v = $this->learner($lp, (int) $h->id);
        foreach ($courses as $c) {
            $group = $gen->create_group(['courseid' => $c->id]);
            $this->activate((int) $c->id);
            $this->rule((int) $c->id, ['groupid' => $group->id, 'lpid' => $lp]);
            $this->run_course((int) $c->id);
        }
        // A hold for U in the second course.
        \core_privacy\local\request\writer::reset();
        \tool_adeleautogroup\privacy\provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            \context_course::instance($courses[1]->id),
            'tool_adeleautogroup',
            [$u]
        ));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u]));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_member', ['userid' => $u]));

        delete_user(\core_user::get_user($u));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['userid' => $u]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u]));
        $this->assertEquals(2, $DB->count_records('tool_adeleautogroup_member', ['userid' => $v]));
    }

    /**
     * Records a run wrote after a course or a person was deleted (the cleanup did not get the lock
     * in time and went on without it) are removed by the sweep, under the lock; nothing of anyone
     * or anything else.
     *
     * @return void
     */
    public function test_sweep_removes_records_of_deleted_courses_and_people(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $u = $this->learner($lp, (int) $h->id);
        $v = $this->learner($lp, (int) $h->id);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        $this->assertEquals(0, cleanup::orphans(), 'Nothing to do while everything exists.');

        // Late writes of a run: a record of U after U was deleted, records of a course that is gone.
        $mu = $this->member((int) $group->id, $u);
        delete_user(\core_user::get_user($u));
        unset($mu->id);
        $mu->id = $DB->insert_record('tool_adeleautogroup_member', $mu);
        $DB->insert_record('tool_adeleautogroup_source', (object) ['memberid' => $mu->id, 'ueid' => 0, 'hostueid' => 0,
            'lpid' => $lp, 'hostid' => $h->id, 'legacy' => 0, 'timecreated' => time()]);
        $gone = 999999;
        $DB->insert_record('tool_adeleautogroup_run', (object) ['courseid' => $gone, 'origin' => 'event', 'status' => 'ok',
            'created' => 0, 'added' => 0, 'removed' => 0, 'excluded' => 0, 'skipped' => 0, 'blocked' => 0, 'errors' => 0,
            'timestart' => time(), 'timeend' => time()]);
        $DB->insert_record('tool_adeleautogroup_member', (object) ['targetid' => 0, 'courseid' => $gone, 'groupid' => 0,
            'userid' => $v, 'status' => reconciler::MANAGED, 'phase' => 1, 'gmid' => 0, 'timecreated' => time(),
            'timemodified' => time()]);

        $this->assertEquals(2, cleanup::orphans());
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['userid' => $u]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_source', ['memberid' => $mu->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_run', ['courseid' => $gone]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['courseid' => $gone]));
        $this->assertTrue(
            $DB->record_exists('tool_adeleautogroup_member', ['userid' => $v, 'courseid' => $z->id]),
            'V in the existing course stays.'
        );
        $this->assertEquals(0, cleanup::orphans());
    }

    /**
     * A suspended held enrolment still exists: the hold stays through sweeps and runs, the person is
     * not added back; when the enrolment is gone, the next sweep ends the hold (N03 d).
     *
     * @return void
     */
    public function test_hold_survives_suspension(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $u = $this->learner($lp, (int) $h->id);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        \tool_adeleautogroup\privacy\provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            \context_course::instance($z->id),
            'tool_adeleautogroup',
            [$u]
        ));
        groups_remove_member($group->id, $u);
        set_config('holdmaxdays', 0, 'tool_adeleautogroup');

        $ue = $this->adele_ue($lp, (int) $z->id, $u);
        $this->set_ue($ue, ENROL_USER_SUSPENDED);
        $this->run_sweep();
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u]), 'suspended: the hold stays');
        $this->set_ue($ue, ENROL_USER_ACTIVE);
        $this->run_course((int) $z->id);
        $this->run_sweep();
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u]), 'active again: the hold stays');
        $this->assertNotContains($u, $this->members((int) $group->id), 'not added back while held');

        $this->unenrol($ue);
        $this->run_sweep();
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u]), 'enrolment gone: the hold ends');
    }
}
