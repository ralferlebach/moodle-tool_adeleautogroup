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
     * The revision a preview of the course would be made for now.
     *
     * @return int
     */
    private function revision(): int {
        return (int) course_config::get_or_default((int) $this->z->id)->revision;
    }

    /**
     * A valid enabled rule in Z.
     *
     * @return int The rule.
     */
    private function configure(): int {
        course_config::set_roles((int) $this->z->id, true, false);
        return $this->rule((int) $this->z->id, ['mode' => 'per_path']);
    }

    /**
     * Without both capabilities nothing happens; a non-editing teacher may only look (T16).
     *
     * @return void
     */
    public function test_capabilities(): void {
        $this->configure();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->z->id, 'teacher');
        $editor = $gen->create_user();
        $gen->enrol_user($editor->id, $this->z->id, 'editingteacher');
        $context = \context_course::instance($this->z->id);
        $activate = fn(int $courseid) => actions::perform($courseid, 'activate', ['confirm' => 1,
            'revision' => (int) course_config::get_or_default($courseid)->revision]);

        $this->setUser($teacher);
        $this->assertFalse(has_capability('tool/adeleautogroup:view', $context));
        $this->assert_throws(fn() => $activate((int) $this->z->id), 'nopermissions');
        $this->assertFalse(course_config::is_active((int) $this->z->id));

        $this->setUser($editor);
        $this->assertTrue(has_capability('tool/adeleautogroup:view', $context));
        // Without moodle/course:managegroups the tool's own capability is not enough.
        $roleid = (int) $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:managegroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assert_throws(fn() => $activate((int) $this->z->id), 'nopermissions');
        assign_capability('moodle/course:managegroups', CAP_INHERIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        // In another course the editor has nothing.
        $this->assert_throws(fn() => $activate((int) $this->other->id), 'nopermissions');
        // A learner neither.
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $this->z->id, 'student');
        $this->setUser($learner);
        $this->assert_throws(fn() => $activate((int) $this->z->id), 'nopermissions');
        $this->assert_throws(fn() => actions::perform((int) $this->z->id, 'runnow'), 'nopermissions');

        $this->setUser($editor);
        $activate((int) $this->z->id);
        $this->assertTrue(course_config::is_active((int) $this->z->id));
    }

    /**
     * An activation needs the confirmation under the preview of the current revision, an enabled
     * valid rule, and queues the first run (D10; audit 01.12.2026, AG-02).
     *
     * @return void
     */
    public function test_activation_needs_confirmation(): void {
        $z = (int) $this->z->id;
        // Unconfigured: no rule.
        course_config::set_roles($z, true, false);
        $this->assert_throws(
            fn() => actions::perform($z, 'activate', ['confirm' => 1, 'revision' => $this->revision()]),
            'activate_norules'
        );
        $ruleid = $this->rule($z, ['mode' => 'per_path']);

        // No confirmation, no revision: refused.
        $this->assert_throws(fn() => actions::perform($z, 'activate'), 'needsconfirm');
        $this->assert_throws(fn() => actions::perform($z, 'activate', ['confirm' => 1]), 'previewstale');
        $this->assert_throws(fn() => actions::perform($z, 'activate', ['confirm' => 1, 'revision' => '']), 'previewstale');

        // A preview, then a change of the configuration: the old preview cannot activate.
        $previewed = $this->revision();
        \tool_adeleautogroup\local\rules::set_enabled(\tool_adeleautogroup\local\rules::get_rule($z, $ruleid), true);
        $this->assertGreaterThan($previewed, $this->revision(), 'Every change raises the revision.');
        $this->assert_throws(
            fn() => actions::perform($z, 'activate', ['confirm' => 1, 'revision' => $previewed]),
            'previewstale'
        );
        $this->assertFalse(course_config::is_active($z));

        // An enabled rule that is no longer valid: refused.
        $group = $this->getDataGenerator()->create_group(['courseid' => $z]);
        $broken = $this->rule($z, ['groupid' => $group->id, 'lpid' => $this->lp]);
        groups_delete_group($group->id);
        $this->assert_throws(
            fn() => actions::perform($z, 'activate', ['confirm' => 1, 'revision' => $this->revision()]),
            'activate_invalidrule'
        );
        actions::perform($z, 'deleterule', ['ruleid' => $broken, 'confirm' => 1]);

        actions::perform($z, 'activate', ['confirm' => 1, 'revision' => $this->revision()]);
        $this->assertTrue(course_config::is_active($z));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(reconcile_course::class));
        $this->assert_throws(fn() => actions::perform($z, 'deactivate'), 'needsconfirm');
        $this->assertTrue(course_config::is_active($z));
        actions::perform($z, 'deactivate', ['confirm' => 1]);
        $this->assertFalse(course_config::is_active($z));
        $this->assert_throws(fn() => actions::perform($z, 'runnow'), 'notactive');
        $this->assert_throws(fn() => actions::perform($z, 'nosuchaction'), 'invalidaction');
    }

    /**
     * Deleting a rule and resetting an exception need the confirmation; every change of rules
     * and roles raises the revision (audit 01.12.2026, AG-04/AG-05).
     *
     * @return void
     */
    public function test_confirmation_and_revision(): void {
        $z = (int) $this->z->id;
        $ruleid = $this->configure();
        $revisions = [$this->revision()];
        actions::perform($z, 'togglerule', ['ruleid' => $ruleid]);
        $revisions[] = $this->revision();
        actions::perform($z, 'toggletargetrole');
        $revisions[] = $this->revision();
        actions::perform($z, 'togglehostrole');
        $revisions[] = $this->revision();
        for ($i = 1; $i < count($revisions); $i++) {
            $this->assertGreaterThan($revisions[$i - 1], $revisions[$i], 'Every change raises the revision.');
        }

        $this->assert_throws(fn() => actions::perform($z, 'deleterule', ['ruleid' => $ruleid]), 'needsconfirm');
        $this->assertNotNull(\tool_adeleautogroup\local\rules::get_rule($z, $ruleid));
        $before = $this->revision();
        actions::perform($z, 'deleterule', ['ruleid' => $ruleid, 'confirm' => 1]);
        $this->assertNull(\tool_adeleautogroup\local\rules::get_rule($z, $ruleid) ?: null);
        $this->assertGreaterThan($before, $this->revision());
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
            ['togglerule' => ['ruleid' => $ruleid], 'deleterule' => ['ruleid' => $ruleid, 'confirm' => 1],
                'resetexception' => ['memberid' => $memberid, 'confirm' => 1]] as $action => $params
        ) {
            $this->assert_throws(fn() => actions::perform((int) $this->z->id, $action, $params), 'invalidrecord');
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

        $this->assert_throws(
            fn() => actions::perform((int) $this->z->id, 'resetexception', ['memberid' => $m->id]),
            'needsconfirm'
        );
        $this->assertEquals(reconciler::EXCLUDED, $this->member((int) $group->id, $userid)->status);
        $sink = $this->redirectEvents();
        actions::perform((int) $this->z->id, 'resetexception', ['memberid' => $m->id, 'confirm' => 1]);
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
     * Assert that a call throws a Moodle exception with the given error code, and carry on.
     *
     * @param callable $call The call.
     * @param string $errorcode The expected error code.
     * @return void
     */
    private function assert_throws(callable $call, string $errorcode): void {
        try {
            $call();
            $this->fail("The exception {$errorcode} was expected.");
        } catch (\moodle_exception $e) {
            $this->assertEquals($errorcode, $e->errorcode, $e->getMessage());
        }
    }
}
