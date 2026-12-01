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

/**
 * The source and phase model (audit 01.12.2026, AG-03; T08, T09, T12, T24): only enrolments that
 * qualify start or carry a phase; a carrying enrolment that is suspended later keeps carrying it;
 * deletion and re-adding, a parallel manual enrolment - each with the remove policy off and on.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 */
final class sources_test extends autogroup_testcase {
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
        $this->z = $gen->create_course();
        $this->h1 = $gen->create_course();
        $this->h2 = $gen->create_course();
        $this->lp = $this->path([(int) $this->z->id], 'Pfad A');
        $this->embed($this->lp, (int) $this->h1->id);
        $this->embed($this->lp, (int) $this->h2->id);
        $this->group = $gen->create_group(['courseid' => $this->z->id, 'name' => 'G1']);
        $this->activate((int) $this->z->id);
    }

    /**
     * Remove policy off and on.
     *
     * @return array
     */
    public static function removepolicy_provider(): array {
        return ['remove off' => [0], 'remove on' => [1]];
    }

    /**
     * A target enrolment that never was effective starts nothing and is not stored; when it
     * becomes effective, the phase starts with it.
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_never_effective_target_enrolment(int $removepolicy): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $ue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        $this->set_ue($ue, ENROL_USER_SUSPENDED);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp,
            'removepolicy' => $removepolicy]);

        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id));
        $this->assertNull($this->member((int) $this->group->id, $userid), 'Nothing is recorded for a non-qualifying source.');

        $this->set_ue($ue, ENROL_USER_ACTIVE);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        $sources = $this->stored_sources((int) $this->group->id, $userid);
        $this->assertCount(1, $sources);
        $this->assertEquals((int) $ue->id, (int) $sources[0]->ueid);
    }

    /**
     * A host enrolment that never was effective, or without a participant role, is no source of a
     * host rule; it becomes one when it is effective with the role.
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_never_effective_host_enrolment_and_missing_role(int $removepolicy): void {
        $gen = $this->getDataGenerator();
        // Both keep their ADELE target enrolment through H2.
        $suspended = (int) $gen->create_user()->id;
        $gen->enrol_user($suspended, $this->h2->id, 'student');
        $gen->enrol_user($suspended, $this->h1->id, 'student');
        $this->set_ue($this->manual_ue((int) $this->h1->id, $suspended), ENROL_USER_SUSPENDED);
        $this->grant($this->lp, $suspended);
        $norole = (int) $gen->create_user()->id;
        $gen->enrol_user($norole, $this->h2->id, 'student');
        $gen->enrol_user($norole, $this->h1->id, 'teacher');
        $this->grant($this->lp, $norole);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'hostid' => $this->h1->id,
            'removepolicy' => $removepolicy]);

        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id));
        $this->assertNull($this->member((int) $this->group->id, $suspended));
        $this->assertNull($this->member((int) $this->group->id, $norole));

        // The never effective host enrolment goes: still nothing to end, nothing recorded.
        $this->unenrol($this->manual_ue((int) $this->h1->id, $suspended));
        $this->run_course((int) $this->z->id);
        $this->assertNull($this->member((int) $this->group->id, $suspended));

        // Effective with the role: the phase starts.
        $gen->enrol_user($suspended, $this->h1->id, 'student');
        role_assign(
            (int) $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'student']),
            $norole,
            \context_course::instance($this->h1->id)
        );
        // A new participation in a host subscribes the person to the path again (local_adele); in
        // the fixture the nodes are accessible again right away.
        $this->grant($this->lp, $suspended);
        $this->grant($this->lp, $norole);
        $this->run_course((int) $this->z->id);
        $this->assertEquals($this->ids([$suspended, $norole]), $this->members((int) $this->group->id));
        foreach ([$suspended, $norole] as $userid) {
            $this->assertCount(1, $this->stored_sources((int) $this->group->id, $userid));
        }
    }

    /**
     * A carrying source that is suspended later keeps carrying the phase: the membership stays,
     * the source stays stored; removed by hand meanwhile, the person is not added back on
     * reactivation; only the final unenrolment ends the phase (T09, T12).
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_effective_then_suspended_source(int $removepolicy): void {
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $ue = $this->adele_ue($this->lp, (int) $this->z->id, $userid);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp,
            'removepolicy' => $removepolicy]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));

        $this->set_ue($ue, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id), 'Suspended: kept.');
        $this->assertCount(1, $this->stored_sources((int) $this->group->id, $userid), 'The carrying source stays stored.');
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $this->group->id, $userid)->status);

        groups_remove_member($this->group->id, $userid);
        $this->assertEquals(reconciler::EXCLUDED, $this->member((int) $this->group->id, $userid)->status);
        $this->set_ue($ue, ENROL_USER_ACTIVE);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([], $this->members((int) $this->group->id), 'Reactivated: the exception holds.');
        $this->assertEquals(reconciler::EXCLUDED, $this->member((int) $this->group->id, $userid)->status);
    }

    /**
     * A second enrolment that never qualified is not stored, so it does not keep the phase alive
     * after the carrying one is gone.
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_non_qualifying_second_source_is_not_stored(int $removepolicy): void {
        $lp2 = $this->path([(int) $this->z->id], 'Pfad B');
        $this->embed($lp2, (int) $this->h1->id);
        $userid = $this->learner($this->lp, (int) $this->h1->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'hostid' => $this->h1->id,
            'removepolicy' => $removepolicy]);
        $this->run_course((int) $this->z->id);
        $this->assertCount(1, $this->stored_sources((int) $this->group->id, $userid));

        // A second path's enrolment in Z, suspended before any run saw it.
        $this->grant($lp2, $userid);
        $ue2 = $this->adele_ue($lp2, (int) $this->z->id, $userid);
        $this->set_ue($ue2, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->assertCount(1, $this->stored_sources((int) $this->group->id, $userid), 'Not qualifying: not stored.');

        // The carrying enrolment goes; the suspended second one is no reason to keep the phase.
        $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        $this->run_course((int) $this->z->id);
        $this->assertEquals(reconciler::ENDED, $this->member((int) $this->group->id, $userid)->status);
        $this->assertEquals($removepolicy ? [] : [$userid], $this->members((int) $this->group->id));
    }

    /**
     * Deleted and added again: the phase ends with the deletion, a new one starts with the new
     * enrolment (T24, D04); with a parallel manual enrolment in Z the membership outlives the
     * ADELE enrolment unless the remove policy is on.
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_delete_and_readd_with_parallel_manual_enrolment(int $removepolicy): void {
        $gen = $this->getDataGenerator();
        $only = $this->learner($this->lp, (int) $this->h1->id);
        $parallel = $this->learner($this->lp, (int) $this->h1->id);
        $gen->enrol_user($parallel, $this->z->id, 'student', 'manual');
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp,
            'removepolicy' => $removepolicy]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals($this->ids([$only, $parallel]), $this->members((int) $this->group->id));
        $this->assertCount(1, $this->stored_sources((int) $this->group->id, $parallel), 'A manual enrolment is no source.');

        foreach ([$only, $parallel] as $userid) {
            $this->unenrol($this->adele_ue($this->lp, (int) $this->z->id, $userid));
        }
        $this->run_course((int) $this->z->id);
        foreach ([$only, $parallel] as $userid) {
            $this->assertEquals(reconciler::ENDED, $this->member((int) $this->group->id, $userid)->status);
        }
        // Without any enrolment core removed the membership; with the manual one only the policy does.
        $this->assertEquals($removepolicy ? [] : [$parallel], $this->members((int) $this->group->id));

        foreach ([$only, $parallel] as $userid) {
            $this->grant($this->lp, $userid);
        }
        $this->run_course((int) $this->z->id);
        $this->assertEquals($this->ids([$only, $parallel]), $this->members((int) $this->group->id));
        foreach ([$only, $parallel] as $userid) {
            $m = $this->member((int) $this->group->id, $userid);
            $this->assertEquals(reconciler::MANAGED, $m->status);
            $this->assertEquals(2, (int) $m->phase);
            $sources = $this->stored_sources((int) $this->group->id, $userid);
            $this->assertCount(1, $sources);
            $this->assertEquals((int) $this->adele_ue($this->lp, (int) $this->z->id, $userid)->id, (int) $sources[0]->ueid);
        }
    }

    /**
     * A host source that was effective and is then suspended keeps the pair group; its final
     * unenrolment ends it.
     *
     * @dataProvider removepolicy_provider
     * @param int $removepolicy The policy.
     * @return void
     */
    public function test_host_source_effective_then_suspended(int $removepolicy): void {
        $gen = $this->getDataGenerator();
        $userid = (int) $gen->create_user()->id;
        $gen->enrol_user($userid, $this->h1->id, 'student');
        $gen->enrol_user($userid, $this->h2->id, 'student');
        $this->grant($this->lp, $userid);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp, 'hostid' => $this->h1->id,
            'removepolicy' => $removepolicy]);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));

        $hostue = $this->manual_ue((int) $this->h1->id, $userid);
        $this->set_ue($hostue, ENROL_USER_SUSPENDED);
        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $this->group->id));
        $this->assertCount(1, $this->stored_sources((int) $this->group->id, $userid));

        $this->unenrol($hostue);
        $this->run_course((int) $this->z->id);
        $this->assertEquals(reconciler::ENDED, $this->member((int) $this->group->id, $userid)->status);
        $this->assertEquals($removepolicy ? [] : [$userid], $this->members((int) $this->group->id));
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
