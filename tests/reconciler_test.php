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

use enrol_adele\local\instance_manager;
use tool_adeleautogroup\local\reconciler;

/**
 * Membership lifecycle: who is added, what is kept, what is removed - and when the tool must keep
 * its hands off (T03, T04, T08–T12, T24).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 */
final class reconciler_test extends autogroup_testcase {
    /** @var \stdClass Target course Z. */
    private $z;
    /** @var \stdClass Host course H1. */
    private $h1;
    /** @var \stdClass Host course H2. */
    private $h2;
    /** @var int Learning path embedded in H1 and H2. */
    private $lp;
    /** @var \stdClass A group of Z. */
    private $group;

    /**
     * Z is the node course of a path embedded in H1 and H2.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course(['fullname' => 'Zielkurs']);
        $this->h1 = $gen->create_course(['fullname' => 'Host 1']);
        $this->h2 = $gen->create_course(['fullname' => 'Host 2']);
        $this->lp = $this->path([(int) $this->z->id], 'Pfad A');
        $this->embed($this->lp, (int) $this->h1->id);
        $this->embed($this->lp, (int) $this->h2->id);
        $this->group = $gen->create_group(['courseid' => $this->z->id, 'name' => 'G1']);
    }

    /**
     * The fixture is ADELE's own: the learner holds a target enrolment in Z made by enrol_adele.
     *
     * @return void
     */
    public function test_fixture_is_adeles_flow(): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $ue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        $this->assertNotNull($ue);
        $this->assertEquals(ENROL_USER_ACTIVE, $ue->status);
        $this->assertEquals(instance_manager::KIND_TARGET, (int) $this->instance_of($ue)->customint2);
    }

    /**
     * LP only, H only, LP and H: each its own predicate; no cross join of wrong pairs (T02, T03).
     *
     * @return void
     */
    public function test_predicates_and_qualification(): void {
        $gen = $this->getDataGenerator();
        $glp = $gen->create_group(['courseid' => $this->z->id, 'name' => 'nur LP']);
        $gh1 = $gen->create_group(['courseid' => $this->z->id, 'name' => 'nur H1']);
        $gpair = $gen->create_group(['courseid' => $this->z->id, 'name' => 'LP und H2']);

        $inh1 = $this->learner($this->lp, (int) $this->h1->id);
        $inh2 = $this->learner($this->lp, (int) $this->h2->id);
        $nohost = $this->learner($this->lp, null);
        // Only a teacher in H1: no participant there.
        $teacher = $this->learner($this->lp, null);
        $gen->enrol_user($teacher, $this->h1->id, 'editingteacher');
        // Only manual in Z, no ADELE enrolment at all.
        $manual = (int) $gen->create_user()->id;
        $gen->enrol_user($manual, $this->z->id, 'student');
        $gen->enrol_user($manual, $this->h1->id, 'student');

        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $glp->id, 'lpid' => $this->lp]);
        $this->rule((int) $this->z->id, ['groupid' => $gh1->id, 'hostid' => $this->h1->id]);
        $this->rule((int) $this->z->id, ['groupid' => $gpair->id, 'lpid' => $this->lp, 'hostid' => $this->h2->id]);
        $this->run_course((int) $this->z->id);

        $this->assertEquals($this->sorted([$inh1, $inh2, $nohost, $teacher]), $this->members((int) $glp->id));
        $this->assertEquals([$inh1], $this->members((int) $gh1->id), 'H1 needs an own participant enrolment in H1.');
        $this->assertEquals([$inh2], $this->members((int) $gpair->id));
        $this->assertNotContains($manual, $this->members((int) $glp->id), 'Manual in Z is no ADELE source.');
    }

    /**
     * A host grant made by ADELE is no independent host source (T03).
     *
     * @return void
     */
    public function test_adele_host_grant_is_no_host_source(): void {
        $userid = $this->learner($this->lp, null);
        \enrol_adele\local\reconciler::reconcile_host_user($this->lp, (int) $this->h1->id, $userid, true);
        $this->assertNotNull($this->adele_ue($this->lp, (int) $this->h1->id, $userid, instance_manager::KIND_HOST));
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'hostid' => $this->h1->id]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id));
    }

    /**
     * Suspension, expiry, disabled method keep the membership; the final unenrolment removes it
     * only with the remove policy on (T09).
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_lifecycle_of_target_enrolment(int $removepolicy): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'removepolicy' => $removepolicy]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        $gm = $this->gm($userid);
        $this->assertEquals(reconciler::COMPONENT, $gm->component);

        $ue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        // Suspended: stays.
        $this->set_ue($ue, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        // Expired: stays.
        $this->set_ue($ue, ENROL_USER_ACTIVE, time() - 10);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        // Method disabled: stays.
        $this->set_ue($ue, ENROL_USER_ACTIVE, 0);
        $instance = $this->instance_of($ue);
        enrol_get_plugin('adele')->update_status($instance, ENROL_INSTANCE_DISABLED);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        enrol_get_plugin('adele')->update_status($instance, ENROL_INSTANCE_ENABLED);

        // A parallel manual enrolment in Z keeps the course membership alive in core.
        $this->getDataGenerator()->enrol_user($userid, $this->z->id, 'student', 'manual');
        $this->unenrol($ue);
        $this->assertEquals([$userid], $this->members((int) $this->group->id), 'Core keeps it: still enrolled.');
        $this->run_course((int) $this->z->id);
        $this->assertEquals($removepolicy ? [] : [$userid], $this->members((int) $this->group->id));
        $this->assertEquals(reconciler::ENDED, $this->member((int) $this->group->id, $userid)->status);
    }

    /**
     * Remove on and off.
     *
     * @return array
     */
    public static function removepolicy_provider(): array {
        return ['remove off' => [0], 'remove on' => [1]];
    }

    /**
     * Two sources carry one membership: it stays until the last one is gone (T08, T24).
     *
     * @return void
     */
    public function test_two_sources_last_one_decides(): void {
        $lp2 = $this->path([(int) $this->z->id], 'Pfad B');
        $this->embed($lp2, (int) $this->h1->id);
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->grant($lp2, $userid);
        $this->getDataGenerator()->enrol_user($userid, $this->z->id, 'student', 'manual');

        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'hostid' => $this->h1->id, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        $this->assertCount(2, $this->sources($userid));

        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id), 'One source left.');

        $this->unenrol($this->adele_ue($lp2, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id), 'The last source is gone.');
    }

    /**
     * The final host unenrolment ends a pair source; the path group stays (T04). The learner keeps
     * an own enrolment in H2, so ADELE keeps the target enrolment unchanged - with H1 as the only
     * host, ADELE itself would end the target enrolment (participant left) and core would clear
     * the memberships in Z; that is ADELE's rule, not the tool's.
     *
     * @return void
     */
    public function test_host_unenrolment_ends_the_pair_only(): void {
        $gen = $this->getDataGenerator();
        $gpath = $gen->create_group(['courseid' => $this->z->id, 'name' => 'Pfad']);
        $userid = (int) $gen->create_user()->id;
        $gen->enrol_user($userid, $this->h1->id, 'student');
        $gen->enrol_user($userid, $this->h2->id, 'student');
        $this->grant($this->lp, $userid);
        $zue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $gpath->id, 'lpid' => $this->lp, 'removepolicy' => 1]);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'hostid' => $this->h1->id, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $gpath->id));
        $this->assertEquals([$userid], $this->members((int) $this->group->id));

        $hostue = $this->host_ue((int) $this->h1->id, $userid);
        $this->set_ue($hostue, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id), 'Suspended in H1: kept.');

        $this->unenrol($hostue);
        $this->assertEquals($zue, $this->adele_ue($this->lp, (int) $this->z->id, $userid), 'Target enrolment unchanged.');
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id), 'Gone from H1: the H1 group ends.');
        $this->assertEquals([$userid], $this->members((int) $gpath->id), 'The path group stays.');
    }

    /**
     * Removed by hand from G1, added by hand to G2: G1 stays without the person, G2 keeps them,
     * through runs and suspension/reactivation (T10, T12).
     *
     * @return void
     */
    public function test_manual_move_is_respected(): void {
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $this->z->id, 'name' => 'G2']);
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);

        groups_remove_member($this->group->id, $userid);
        groups_add_member($g2->id, $userid);
        $this->assertEquals(
            reconciler::EXCLUDED,
            $this->member((int) $this->group->id, $userid)->status,
            'The observer records the manual removal at once.'
        );
        for ($i = 0; $i < 3; $i++) {
            $this->run_course((int) $this->z->id);
        }
        $ue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        $this->set_ue($ue, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->set_ue($ue, ENROL_USER_ACTIVE);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id));
        $this->assertEquals([$userid], $this->members((int) $g2->id));

        // A new source in the same phase does not end the exception.
        $lp2 = $this->path([(int) $this->z->id], 'Pfad B');
        $this->grant($lp2, $userid);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $lp2, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id));
    }

    /**
     * After every source is gone for good, a real new enrolment starts a new phase (T12, T24).
     *
     * @return void
     */
    public function test_new_phase_after_final_unenrolment(): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp]);
        $this->run_course((int) $this->z->id);
        groups_remove_member($this->group->id, $userid);
        $this->assertEquals(reconciler::EXCLUDED, $this->member((int) $this->group->id, $userid)->status);

        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertEquals(reconciler::ENDED, $this->member((int) $this->group->id, $userid)->status);

        \enrol_adele\local\reconciler::reconcile_user($this->lp, $userid);
        $this->assertNotNull($this->adele_ue($this->lp, (int) $this->z->id, $userid), 'A new enrolment.');
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        $m = $this->member((int) $this->group->id, $userid);
        $this->assertEquals(reconciler::MANAGED, $m->status);
        $this->assertEquals(2, (int) $m->phase);
    }

    /**
     * A membership that existed before, or was re-added by hand, is never taken over or removed
     * (T11).
     *
     * @return void
     */
    public function test_foreign_membership_is_left_alone(): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        groups_add_member($this->group->id, $userid);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals('', $this->gm($userid)->component, 'Not taken over.');
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $this->group->id, $userid)->status);

        $this->getDataGenerator()->enrol_user($userid, $this->z->id, 'student', 'manual');
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id), 'Not removed: it is not the tool\'s.');

        // Re-added by hand after a manual removal: stays foreign.
        $other = $this->learner($this->lp, (int) $this->h1->id);
        $this->run_course((int) $this->z->id);
        groups_remove_member($this->group->id, $other);
        groups_add_member($this->group->id, $other);
        $this->run_course((int) $this->z->id);
        $this->assertEquals('', $this->gm($other)->component);
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $this->group->id, $other)->status);
    }

    /**
     * Counter-check: a naive refill would put the removed person back, a naive remover would take
     * out the foreign member. The assertions above fail for both - shown here on the raw state.
     *
     * @return void
     */
    public function test_counter_check_naive_refill_is_detected(): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp]);
        $this->run_course((int) $this->z->id);
        groups_remove_member($this->group->id, $userid);
        // Simulate a naive implementation: the exception is lost.
        global $DB;
        $DB->delete_records('tool_adeleautogroup_source');
        $DB->delete_records('tool_adeleautogroup_member');
        $this->run_course((int) $this->z->id);
        $this->assertEquals(
            [$userid],
            $this->members((int) $this->group->id),
            'Without the exception record the person is refilled - which is what the real tests rule out.'
        );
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

    /**
     * The group membership of a user in the group.
     *
     * @param int $userid The user.
     * @return \stdClass
     */
    private function gm(int $userid): \stdClass {
        global $DB;
        return $DB->get_record('groups_members', ['groupid' => $this->group->id, 'userid' => $userid], '*', MUST_EXIST);
    }

    /**
     * The sources the tool keeps for a user in the group.
     *
     * @param int $userid The user.
     * @return \stdClass[]
     */
    private function sources(int $userid): array {
        global $DB;
        $m = $this->member((int) $this->group->id, $userid);
        return $m ? $DB->get_records('tool_adeleautogroup_source', ['memberid' => $m->id]) : [];
    }

    /**
     * The manual enrolment of a user in a host course.
     *
     * @param int $hostid The host.
     * @param int $userid The user.
     * @return \stdClass
     */
    private function host_ue(int $hostid, int $userid): \stdClass {
        global $DB;
        return $DB->get_record_sql(
            "SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = ? AND e.enrol = 'manual' AND ue.userid = ?",
            [$hostid, $userid],
            MUST_EXIST
        );
    }
}
