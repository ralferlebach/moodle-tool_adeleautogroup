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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../autogroup_testcase.php');

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_adeleautogroup\autogroup_testcase;

/**
 * Privacy: metadata, export, deletion (T17).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\privacy\provider
 */
final class provider_test extends autogroup_testcase {
    /** @var \stdClass Course. */
    private $z;
    /** @var \stdClass Group. */
    private $group;
    /** @var int[] Two learners. */
    private $users;
    /** @var int Path. */
    private $lp;
    /** @var int Host. */
    private $h;

    /**
     * Two learners in a managed group.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $this->h = (int) $gen->create_course()->id;
        $this->lp = $lp = $this->path([(int) $this->z->id]);
        $this->embed($lp, $this->h);
        $this->group = $gen->create_group(['courseid' => $this->z->id]);
        $this->users = [$this->learner($lp, $this->h), $this->learner($lp, $this->h)];
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $lp, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
    }

    /**
     * Metadata names the tables and the link to core_group.
     *
     * @return void
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_adeleautogroup'))->get_collection();
        $names = array_map(fn($i) => $i->get_name(), $items);
        $this->assertContains('tool_adeleautogroup_member', $names);
        $this->assertContains('tool_adeleautogroup_source', $names);
        $this->assertContains('tool_adeleautogroup_hold', $names);
        $this->assertContains('core_group', $names);
    }

    /**
     * Contexts, users, export.
     *
     * @return void
     */
    public function test_contexts_users_export(): void {
        $context = \context_course::instance($this->z->id);
        $contexts = provider::get_contexts_for_userid($this->users[0])->get_contextids();
        $this->assertEquals([$context->id], array_values($contexts));
        $admincontexts = provider::get_contexts_for_userid((int) get_admin()->id)->get_contextids();
        $this->assertEquals([$context->id], array_values($admincontexts), 'The admin configured the course.');

        $userlist = new userlist($context, 'tool_adeleautogroup');
        provider::get_users_in_context($userlist);
        $expected = array_merge($this->users, [(int) get_admin()->id]);
        sort($expected);
        $actual = $userlist->get_userids();
        sort($actual);
        $this->assertEquals($expected, $actual);

        $user = \core_user::get_user($this->users[0]);
        provider::export_user_data(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'tool_adeleautogroup')]);
        $this->assertCount(1, $data->memberships);
        $this->assertEquals('managed', $data->memberships[0]['status']);
        $this->assertCount(1, $data->memberships[0]['sources']);
    }

    /**
     * Deleting one user, several users, everyone - the group memberships stay core's business.
     *
     * @return void
     */
    public function test_delete(): void {
        global $DB;
        $context = \context_course::instance($this->z->id);
        $user = \core_user::get_user($this->users[0]);
        provider::delete_data_for_user(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['userid' => $this->users[0]]));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_member', ['userid' => $this->users[1]]));

        provider::delete_data_for_users(new approved_userlist($context, 'tool_adeleautogroup', [(int) get_admin()->id]));
        $this->assertEquals(0, (int) $DB->get_field('tool_adeleautogroup_course', 'usermodified', ['courseid' => $this->z->id]));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['courseid' => $this->z->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_source', []));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_course', ['courseid' => $this->z->id]), 'Config stays.');
        $this->assertCount(2, $this->members((int) $this->group->id), 'Group memberships belong to core_group.');
    }

    /**
     * After the deletion of a person's records the automation leaves the person alone in the
     * course while the ADELE enrolment lasts: no re-adding after a manual removal, no taking over of
     * the old membership, no removal either; the hold is exported, and ends with the last ADELE
     * enrolment - a later enrolment is a new start (audit 01.12.2026, AG-05).
     *
     * @return void
     */
    public function test_deletion_holds_the_automation(): void {
        global $DB;
        $context = \context_course::instance($this->z->id);
        [$u0, $u1] = $this->users;
        $user = \core_user::get_user($u0);
        provider::delete_data_for_user(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['courseid' => $this->z->id, 'userid' => $u0]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u1]));

        // Export: the hold.
        provider::export_user_data(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'tool_adeleautogroup')]);
        $this->assertNotEmpty($data->hold['since']);
        $this->assertNotEmpty($data->hold['enrolments'], 'The export names the enrolments the hold is for.');
        $this->assertEquals([], $data->memberships);

        // Runs and the sweep: no new record, the membership stays as it is.
        $this->run_course((int) $this->z->id);
        $this->run_sweep();
        $this->assertNull($this->member((int) $this->group->id, $u0));
        $this->assertContains($u0, $this->members((int) $this->group->id));

        // Removed by hand: not added again.
        groups_remove_member($this->group->id, $u0);
        $this->run_course((int) $this->z->id);
        $this->run_sweep();
        $this->assertNotContains($u0, $this->members((int) $this->group->id));
        $this->assertNull($this->member((int) $this->group->id, $u0));

        // The ADELE enrolment ends: the hold ends with it; a new enrolment is a new start.
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $u0));
        $this->run_course((int) $this->z->id);
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u0]));
        $this->grant($this->lp, $u0);
        $this->run_course((int) $this->z->id);
        $this->assertContains($u0, $this->members((int) $this->group->id));
        $this->assertEquals('managed', $this->member((int) $this->group->id, $u0)->status);
    }

    /**
     * A person without an ADELE enrolment in the course gets no hold: there is nothing to hold.
     * The old marker of the tool is never taken for the tool's own again.
     *
     * @return void
     */
    public function test_deletion_without_adele_enrolment(): void {
        global $DB;
        $context = \context_course::instance($this->z->id);
        $u1 = $this->users[1];
        $this->getDataGenerator()->enrol_user($u1, $this->z->id, 'student', 'manual');
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $u1));
        $this->run_course((int) $this->z->id);
        // Removal on: the phase ended with the enrolment.
        $this->assertNotContains($u1, $this->members((int) $this->group->id));
        groups_add_member($this->group->id, $u1, 'tool_adeleautogroup', (int) $this->member((int) $this->group->id, $u1)->id);
        provider::delete_data_for_users(new approved_userlist($context, 'tool_adeleautogroup', [$u1]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u1]));

        $this->grant($this->lp, $u1);
        $this->run_course((int) $this->z->id);
        $m = $this->member((int) $this->group->id, $u1);
        $this->assertEquals('foreign', $m->status, 'The marker left behind is not the tool\'s own.');
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $u1));
        $this->run_course((int) $this->z->id);
        $this->assertContains($u1, $this->members((int) $this->group->id));
    }

    /**
     * The hold is bound to the enrolments it was made for: if they go and a new ADELE enrolment
     * comes before the next run (deleted and added again between two sweeps), the hold ends all the
     * same - the new enrolment is a new start. It also ends after holdmaxdays, and the sweep ends
     * holds of a course that is no longer active (E2).
     *
     * @return void
     */
    public function test_hold_identity_and_end(): void {
        global $DB;
        $context = \context_course::instance($this->z->id);
        [$u0, $u1] = $this->users;
        provider::delete_data_for_users(new approved_userlist($context, 'tool_adeleautogroup', [$u0, $u1]));
        $hold = $DB->get_record('tool_adeleautogroup_hold', ['courseid' => $this->z->id, 'userid' => $u0], '*', MUST_EXIST);
        $this->assertEquals((string) $this->adele_ue($this->lp, (int) $this->z->id, $u0)->id, $hold->ueids);

        // User u0: deleted and added again before anything runs.
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $u0));
        $this->grant($this->lp, $u0);
        $this->assertNotEmpty($this->adele_ue($this->lp, (int) $this->z->id, $u0));
        $this->run_course((int) $this->z->id);
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u0]), 'the held enrolment is gone');
        $this->assertContains($u0, $this->members((int) $this->group->id), 'new start');

        // User u1: still the held enrolment; the hold ends after holdmaxdays, by the sweep, also inactive.
        \tool_adeleautogroup\local\course_config::deactivate((int) $this->z->id);
        set_config('holdmaxdays', 30, 'tool_adeleautogroup');
        $this->run_sweep();
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u1]));
        $DB->set_field('tool_adeleautogroup_hold', 'timecreated', time() - 31 * DAYSECS, ['userid' => $u1]);
        $this->run_sweep();
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_hold', ['userid' => $u1]));
    }
}
