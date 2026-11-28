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
use tool_adeleautogroup\local\course_config;

/**
 * The host role (T23): a course groups the learners ADELE enrolled into it as host course -
 * KIND_HOST only, never a teacher grant, never an independent enrolment; separately activated.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 * @covers     \tool_adeleautogroup\local\resolver
 */
final class hostrole_test extends autogroup_testcase {
    /** @var \stdClass Host course H, also a node course of path B. */
    private $h;
    /** @var \stdClass Another host course, not activated. */
    private $h2;
    /** @var int Path A, embedded in H and H2. */
    private $lpa;
    /** @var int Path B, H is its node course. */
    private $lpb;

    /**
     * H hosts A (option 2: host enrolments); H is also the node course of B.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->h = $gen->create_course(['fullname' => 'H']);
        $this->h2 = $gen->create_course(['fullname' => 'H2']);
        $node = $gen->create_course();
        $this->lpa = $this->path([(int) $node->id], 'A');
        $this->lpb = $this->path([(int) $this->h->id], 'B');
        $this->embed($this->lpa, (int) $this->h->id, '2');
        $this->embed($this->lpa, (int) $this->h2->id, '2');
    }

    /**
     * Only effective KIND_HOST enrolments count; the union with the target role is one group per
     * path; the other host course stays untouched (T23).
     *
     * @return void
     */
    public function test_host_role_sources(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $hostlearner = $this->hostgrant((int) $gen->create_user()->id, (int) $this->h->id);
        $suspended = $this->hostgrant((int) $gen->create_user()->id, (int) $this->h->id);
        \enrol_adele\local\reconciler::reconcile_host_user($this->lpa, (int) $this->h->id, $suspended, false);
        $this->assertEquals(
            ENROL_USER_SUSPENDED,
            $this->adele_ue($this->lpa, (int) $this->h->id, $suspended, instance_manager::KIND_HOST)->status
        );
        $independent = (int) $gen->create_user()->id;
        $gen->enrol_user($independent, $this->h->id, 'student');
        $teacher = (int) $gen->create_user()->id;
        $teacherinstance = instance_manager::ensure_teacher_instance((int) $this->h->id);
        $this->assertNotNull($teacherinstance, 'A teacher grant instance (KIND_TEACHER) exists.');
        enrol_get_plugin('adele')->enrol_user($teacherinstance, $teacher);
        $other = $this->hostgrant((int) $gen->create_user()->id, (int) $this->h2->id);
        // H is a node course of B as well: a target learner of B.
        $targetlearner = $this->learner($this->lpb, null);

        course_config::set_roles((int) $this->h->id, true, true);
        course_config::activate((int) $this->h->id);
        $this->rule((int) $this->h->id, ['role' => 'host', 'mode' => 'per_path']);
        $this->rule((int) $this->h->id, ['role' => 'target', 'mode' => 'per_path']);
        $this->run_course((int) $this->h->id);

        $ga = $this->target_group((int) $this->h->id, 'p:' . $this->lpa);
        $gb = $this->target_group((int) $this->h->id, 'p:' . $this->lpb);
        $this->assertEquals([$hostlearner], $this->members($ga), 'Only the effective host enrolment.');
        $this->assertEquals([$targetlearner], $this->members($gb));
        $this->assertFalse($DB->record_exists('groups', ['courseid' => $this->h2->id]), 'H2 is not activated.');
        $this->assertNotContains($other, $this->members($ga));
    }

    /**
     * Host role "existing group" with a path; a host predicate is refused there.
     *
     * @return void
     */
    public function test_host_role_existing_group(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->h->id]);
        $learner = $this->hostgrant((int) $this->getDataGenerator()->create_user()->id, (int) $this->h->id);
        course_config::set_roles((int) $this->h->id, false, true);
        course_config::activate((int) $this->h->id);
        $structure = \tool_adeleautogroup\local\structure::discover(
            (int) $this->h->id,
            course_config::get((int) $this->h->id),
            new \tool_adeleautogroup\local\adele_adapter()
        );
        $errors = \tool_adeleautogroup\local\rules::validate((object) ['id' => 0, 'role' => 'host', 'mode' => 'existing',
            'groupid' => $group->id, 'lpid' => $this->lpa, 'hostid' => $this->h2->id], $structure);
        $this->assertArrayHasKey('hostid', $errors);
        $errors = \tool_adeleautogroup\local\rules::validate((object) ['id' => 0, 'role' => 'host', 'mode' => 'per_host',
            'groupid' => 0, 'lpid' => 0, 'hostid' => 0], $structure);
        $this->assertArrayHasKey('mode', $errors);

        $this->rule((int) $this->h->id, ['role' => 'host', 'groupid' => $group->id, 'lpid' => $this->lpa]);
        $this->run_course((int) $this->h->id);
        $this->assertEquals([$learner], $this->members((int) $group->id));
    }

    /**
     * A host enrolment of path A for a user in course H, made by enrol_adele.
     *
     * @param int $userid The user.
     * @param int $hostid The host course.
     * @return int The user.
     */
    private function hostgrant(int $userid, int $hostid): int {
        \enrol_adele\local\reconciler::reconcile_host_user($this->lpa, $hostid, $userid, true);
        $this->assertNotNull($this->adele_ue($this->lpa, $hostid, $userid, instance_manager::KIND_HOST));
        return $userid;
    }
}
