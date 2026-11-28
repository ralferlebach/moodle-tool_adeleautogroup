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

use tool_adeleautogroup\local\actions;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Actions of the course page: capabilities, ids of other courses, the activation confirmation and
 * resetting an exception (T16, T12, D10).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\actions
 */
final class actions_test extends autogroup_testcase {
    /** @var \stdClass Course. */
    private $z;
    /** @var \stdClass Another course. */
    private $other;
    /** @var int Path. */
    private $lp;
    /** @var \stdClass Host. */
    private $h;

    /**
     * Two courses of one path.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $this->other = $gen->create_course();
        $this->h = $gen->create_course();
        $this->lp = $this->path([(int) $this->z->id, (int) $this->other->id]);
        $this->embed($this->lp, (int) $this->h->id);
    }

    /**
     * Without both capabilities nothing happens; a non-editing teacher may only look (T16).
     *
     * @return void
     */
    public function test_capabilities(): void {
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->z->id, 'teacher');
        $editor = $gen->create_user();
        $gen->enrol_user($editor->id, $this->z->id, 'editingteacher');
        $context = \context_course::instance($this->z->id);

        $this->setUser($teacher);
        $this->assertFalse(has_capability('tool/adeleautogroup:view', $context));
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'activate', ['confirm' => 1]));
        $this->assertFalse(course_config::is_active((int) $this->z->id));

        $this->setUser($editor);
        $this->assertTrue(has_capability('tool/adeleautogroup:view', $context));
        // Without moodle/course:managegroups the tool's own capability is not enough.
        $roleid = (int) $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:managegroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'activate', ['confirm' => 1]));
        assign_capability('moodle/course:managegroups', CAP_INHERIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        // In another course the editor has nothing.
        $this->assert_throws(fn() => actions::perform((int) $this->other->id, 'activate', ['confirm' => 1]));

        actions::perform((int) $this->z->id, 'activate', ['confirm' => 1]);
        $this->assertTrue(course_config::is_active((int) $this->z->id));
    }

    /**
     * An activation needs the confirmation and queues the first run (D10).
     *
     * @return void
     */
    public function test_activation_needs_confirmation(): void {
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'activate'));
        $this->assertFalse(course_config::is_active((int) $this->z->id));
        actions::perform((int) $this->z->id, 'activate', ['confirm' => 1]);
        $this->assertTrue(course_config::is_active((int) $this->z->id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(reconcile_course::class));
        actions::perform((int) $this->z->id, 'deactivate');
        $this->assertFalse(course_config::is_active((int) $this->z->id));
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'runnow'));
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'nosuchaction'));
    }

    /**
     * Ids of another course are refused: rule and member record (T16).
     *
     * @return void
     */
    public function test_foreign_ids_are_refused(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->other->id]);
        course_config::set_roles((int) $this->other->id, true, false);
        $ruleid = $this->rule((int) $this->other->id, ['groupid' => $group->id, 'lpid' => $this->lp]);
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $this->activate((int) $this->other->id);
        $this->run_course((int) $this->other->id);
        groups_remove_member($group->id, $userid);
        $memberid = (int) $this->member((int) $group->id, $userid)->id;

        foreach (
            ['togglerule' => ['ruleid' => $ruleid], 'deleterule' => ['ruleid' => $ruleid],
                'resetexception' => ['memberid' => $memberid]] as $action => $params
        ) {
            $this->assert_throws(fn() => actions::perform((int) $this->z->id, $action, $params));
        }
        $this->assertNotNull(\tool_adeleautogroup\local\rules::get_rule((int) $this->other->id, $ruleid));
        $this->assertEquals(reconciler::EXCLUDED, $this->member((int) $group->id, $userid)->status);
    }

    /**
     * Resetting an exception ends the phase; the next run adds the person again (T12).
     *
     * @return void
     */
    public function test_reset_exception(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->z->id]);
        course_config::set_roles((int) $this->z->id, true, false);
        $this->rule((int) $this->z->id, ['groupid' => $group->id, 'lpid' => $this->lp]);
        $userid = $this->learner($this->lp, (int) $this->h->id);
        $this->activate((int) $this->z->id);
        $this->run_course((int) $this->z->id);
        groups_remove_member($group->id, $userid);
        $m = $this->member((int) $group->id, $userid);
        $this->assertEquals(reconciler::EXCLUDED, $m->status);

        $sink = $this->redirectEvents();
        actions::perform((int) $this->z->id, 'resetexception', ['memberid' => $m->id]);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\exception_reset);
        $sink->close();
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertEquals($userid, $event->relateduserid);
        $this->assertEquals($group->id, $event->other['groupid']);

        $this->run_course((int) $this->z->id);
        $this->assertEquals([$userid], $this->members((int) $group->id));
        $this->assertEquals(2, (int) $this->member((int) $group->id, $userid)->phase);
    }

    /**
     * Assert that a call throws a Moodle exception, and carry on.
     *
     * @param callable $call The call.
     * @return void
     */
    private function assert_throws(callable $call): void {
        try {
            $call();
            $this->fail('An exception was expected.');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->errorcode);
        }
    }
}
