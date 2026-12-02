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
use tool_adeleautogroup\local\rules;
use tool_adeleautogroup\local\targets;
use tool_adeleautogroup\task\reconcile_course;

/**
 * Groupings, repair, revision and routing (audit 01.12.2026, AG-02 and AG-04).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\rules
 * @covers     \tool_adeleautogroup\local\targets
 * @covers     \tool_adeleautogroup\local\course_config
 * @covers     \tool_adeleautogroup\observer
 */
final class config_test extends autogroup_testcase {
    /** @var \stdClass Target course Z. */
    private $z;
    /** @var \stdClass Host. */
    private $h;
    /** @var int Path A. */
    private $lpa;

    /**
     * Z is the node course of path A, embedded in H.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $this->h = $gen->create_course();
        $this->lpa = $this->path([(int) $this->z->id], 'A');
        $this->embed($this->lpa, (int) $this->h->id);
        course_config::set_roles((int) $this->z->id, true, false);
    }

    /**
     * A new grouping is created with its rule; renamed it stays the rule's; deleted, it is not
     * created again, new groups of the rule are blocked and visible as such, the activation is
     * refused; existing groups of the rule go on (L03, L04).
     *
     * @return void
     */
    public function test_grouping_new_renamed_deleted(): void {
        global $DB;
        $z = (int) $this->z->id;
        $ruleid = $this->rule($z, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'Pfade']);
        $rule = rules::get_rule($z, $ruleid);
        $this->assertEquals('existing', $rule->groupingmode);
        $grouping = groups_get_grouping((int) $rule->groupingid);
        $this->assertEquals('Pfade', $grouping->name, 'Created together with the rule.');

        $userid = $this->learner($this->lpa, (int) $this->h->id);
        $this->activate($z);
        $this->run_course($z);
        $groupa = $this->target_group($z, 'p:' . $this->lpa);
        $this->assertNotEmpty($groupa);
        $this->assertTrue($DB->record_exists('groupings_groups', ['groupingid' => $grouping->id, 'groupid' => $groupa]));

        // Renamed: still the rule's grouping.
        groups_update_grouping((object) ['id' => $grouping->id, 'name' => 'Umbenannt', 'courseid' => $z]);
        $lpb = $this->path([$z], 'B');
        $this->embed($lpb, (int) $this->h->id);
        $this->grant($lpb, $userid);
        $this->run_course($z);
        $groupb = $this->target_group($z, 'p:' . $lpb);
        $this->assertTrue($DB->record_exists('groupings_groups', ['groupingid' => $grouping->id, 'groupid' => $groupb]));

        // Deleted: blocked, not created again.
        groups_delete_grouping($grouping->id);
        $this->assertNotEmpty(\core\task\manager::get_adhoc_tasks(reconcile_course::class), 'The deletion queues a run.');
        $lpc = $this->path([$z], 'C');
        $this->embed($lpc, (int) $this->h->id);
        $this->grant($lpc, $userid);
        $groupings = $DB->count_records('groupings', ['courseid' => $z]);
        $preview = $this->run_course($z, false);
        $this->assertEquals('grouping', $preview->targets['p:' . $lpc]->state);
        $result = $this->run_course($z);
        $this->assertEquals(0, $this->target_group($z, 'p:' . $lpc), 'No group without its grouping.');
        $this->assertGreaterThanOrEqual(1, $result->counts['blocked']);
        $this->assertEquals($groupings, $DB->count_records('groupings', ['courseid' => $z]), 'No grouping created again.');
        $this->assertContains($userid, $this->members($groupa), 'Existing groups go on.');

        course_config::deactivate($z);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('activate_invalidrule', 'tool_adeleautogroup', $ruleid));
        actions::perform($z, 'activate', ['confirm' => 1, 'revision' => (int) course_config::get($z)->revision]);
    }

    /**
     * Only a missing or conflicting target can be repaired; a working one keeps its group, its
     * ownership records and exceptions (AG-02).
     *
     * @return void
     */
    public function test_repair_only_when_needed(): void {
        global $DB;
        $z = (int) $this->z->id;
        $this->rule($z, ['mode' => 'per_path']);
        $userid = $this->learner($this->lpa, (int) $this->h->id);
        $this->activate($z);
        $this->run_course($z);
        $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'p:' . $this->lpa]);
        $this->assertEquals(targets::OK, $target->status);
        $other = $this->getDataGenerator()->create_group(['courseid' => $z]);
        foreach ([fn() => targets::link($target, (int) $other->id), fn() => targets::recreate($target, 'Neu')] as $call) {
            try {
                $call();
                $this->fail('A working target is not repaired.');
            } catch (\moodle_exception $e) {
                $this->assertEquals('repair_notneeded', $e->errorcode);
            }
        }
        $this->assertEquals((int) $target->groupid, $this->target_group($z, 'p:' . $this->lpa));
        $this->assertContains($userid, $this->members((int) $target->groupid));

        // Missing: the repair links the group and raises the revision.
        groups_delete_group((int) $target->groupid);
        $target = $DB->get_record('tool_adeleautogroup_target', ['id' => $target->id]);
        $this->assertEquals(targets::MISSING, $target->status);
        $before = (int) course_config::get($z)->revision;
        course_config::change($z, fn() => targets::link($target, (int) $other->id));
        $this->assertGreaterThan($before, (int) course_config::get($z)->revision);
        $this->assertEquals((int) $other->id, $this->target_group($z, 'p:' . $this->lpa));
    }

    /**
     * Every change of rules and roles takes the course lock and raises the revision; a task
     * queued under the old revision changes nothing (T22, AG-04).
     *
     * @return void
     */
    public function test_rule_changes_raise_the_revision(): void {
        $z = (int) $this->z->id;
        $group = $this->getDataGenerator()->create_group(['courseid' => $z]);
        $this->learner($this->lpa, (int) $this->h->id);
        $ruleid = $this->rule($z, ['groupid' => $group->id, 'lpid' => $this->lpa]);
        $this->activate($z);
        $old = (int) course_config::get($z)->revision;
        $revisions = [$old];
        rules::set_enabled(rules::get_rule($z, $ruleid), false);
        $revisions[] = (int) course_config::get($z)->revision;
        rules::set_enabled(rules::get_rule($z, $ruleid), true);
        $revisions[] = (int) course_config::get($z)->revision;
        course_config::set_roles($z, true, true);
        $revisions[] = (int) course_config::get($z)->revision;
        for ($i = 1; $i < count($revisions); $i++) {
            $this->assertGreaterThan($revisions[$i - 1], $revisions[$i]);
        }
        $stale = (new \tool_adeleautogroup\local\reconciler())->run($z, 'event', true, $old);
        $this->assertEquals('skipped', $stale->status);
        $this->assertEquals([], $this->members((int) $group->id));
    }

    /**
     * A learning path created after the last run of a course reaches it by its own event, before
     * any route was saved for it; the sweep reaches it anyway (AG-04).
     *
     * @return void
     */
    public function test_routing_of_a_new_path(): void {
        global $DB;
        $z = (int) $this->z->id;
        $this->rule($z, ['mode' => 'per_path']);
        $this->activate($z);
        $this->run_course($z);
        $DB->delete_records('task_adhoc');

        $lpnew = $this->path([$z], 'Neu');
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_struct', ['lpid' => $lpnew]), 'No route yet.');
        \local_adele\event\learnpath_created::create([
            'objectid' => $lpnew,
            'context' => \context_system::instance(),
            'other' => ['learningpathname' => 'Neu', 'learningpathid' => $lpnew, 'userid' => 0],
        ])->trigger();
        $queued = array_map(
            fn($t) => (int) $t->get_custom_data()->courseid,
            \core\task\manager::get_adhoc_tasks(reconcile_course::class)
        );
        $this->assertContains($z, $queued);

        // A path that has Z only as the course of its embedding (host role) reaches Z as well.
        $lphost = $this->path([(int) $this->h->id], 'Host');
        $adapter = new \tool_adeleautogroup\local\adele_adapter();
        $this->assertContains($z, $adapter->courses_of_path($lpnew));
        $this->assertNotContains($z, $adapter->courses_of_path($lphost));
        $this->embed($lphost, $z);
        $this->assertContains($z, (new \tool_adeleautogroup\local\adele_adapter())->courses_of_path($lphost));
    }

    /**
     * The replacement is the group of a rule that is saved but has not run yet - no target of its
     * own (re-audit 2026120101, N05): refused while the rules would then disagree on removal,
     * accepted when they agree; the two rules then share the group (union of their sources), other
     * targets and their exceptions stay as they were.
     *
     * @covers \tool_adeleautogroup\local\targets::link
     * @covers \tool_adeleautogroup\local\targets::link_refusal
     * @return void
     */
    public function test_repair_onto_group_of_rule_without_target(): void {
        global $DB;
        $z = (int) $this->z->id;
        $gen = $this->getDataGenerator();
        $g = $gen->create_group(['courseid' => $z, 'name' => 'Seminar']);
        $third = $gen->create_group(['courseid' => $z, 'name' => 'Dritte']);
        $lpb = $this->path([$z], 'B');
        $this->embed($lpb, (int) $this->h->id);
        $a = $this->learner($this->lpa, (int) $this->h->id);
        $b = $this->learner($lpb, (int) $this->h->id);
        $rulea = $this->rule($z, ['groupid' => $g->id, 'lpid' => $this->lpa]);
        $this->rule($z, ['groupid' => $third->id, 'lpid' => $this->lpa]);
        $this->activate($z);
        $this->run_course($z);
        groups_remove_member($third->id, $a);
        $this->assertEquals('excluded', $this->member((int) $third->id, $a)->status);

        // A rule on a new group, saved, never run: no target of its own.
        $n = $gen->create_group(['courseid' => $z, 'name' => 'Neu']);
        $ruleb = $this->rule($z, ['groupid' => $n->id, 'lpid' => $lpb, 'removepolicy' => 1]);
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $n->id]));

        groups_delete_group($g->id);
        $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $g->id]);
        $this->assertEquals(targets::MISSING, $target->status);

        // Removal policies differ: refused, nothing changed.
        $this->assertEquals('error_policyconflict', targets::link_refusal($target, (int) $n->id));
        try {
            targets::link($target, (int) $n->id);
            $this->fail('A repair onto a group whose rules would disagree must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('error_policyconflict', $e->errorcode);
        }
        $this->assertEquals((int) $g->id, (int) $DB->get_field('tool_adeleautogroup_rule', 'groupid', ['id' => $rulea]));
        $this->assertEquals(targets::MISSING, $DB->get_field('tool_adeleautogroup_target', 'status', ['id' => $target->id]));

        // The rules agree: accepted; both rules share the group, both paths' learners are added.
        $DB->set_field('tool_adeleautogroup_rule', 'removepolicy', 0, ['id' => $ruleb]);
        $this->assertNull(targets::link_refusal($target, (int) $n->id));
        targets::link($target, (int) $n->id);
        $this->assertEquals((int) $n->id, (int) $DB->get_field('tool_adeleautogroup_rule', 'groupid', ['id' => $rulea]));
        $this->assertEquals(1, $DB->count_records('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $n->id]));
        $this->run_course($z);
        $this->assertEquals([$a, $b], $this->sorted($this->members((int) $n->id)));
        // The other target and its exception are untouched.
        $this->assertEquals('excluded', $this->member((int) $third->id, $a)->status);
        $this->assertFalse(groups_is_member($third->id, $a));
        // A second repair is refused.
        $new = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $n->id]);
        $this->expectException(\moodle_exception::class);
        targets::link($new, (int) $third->id);
    }

    /**
     * The group of an existing-group rule is deleted: the repair links another group or creates a
     * new one; the rule follows (rules.groupid), the target is the new group's, the activation, the
     * preview and the next run work; a second repair of the repaired target is refused; another
     * rule's group, foreign memberships and its exceptions stay as they are (P0-03).
     *
     * @return void
     */
    public function test_repair_of_existing_group_rule(): void {
        global $DB;
        $z = (int) $this->z->id;
        $gen = $this->getDataGenerator();
        $g = $gen->create_group(['courseid' => $z, 'name' => 'Seminar']);
        $other = $gen->create_group(['courseid' => $z, 'name' => 'Andere']);
        $users = [$this->learner($this->lpa, (int) $this->h->id), $this->learner($this->lpa, (int) $this->h->id)];
        $ruleid = $this->rule($z, ['groupid' => $g->id, 'lpid' => $this->lpa]);
        $otherrule = $this->rule($z, ['groupid' => $other->id, 'lpid' => $this->lpa]);
        $this->activate($z);
        $this->run_course($z);
        groups_remove_member($other->id, $users[1]);
        $excluded = $this->member((int) $other->id, $users[1]);
        $this->assertEquals('excluded', $excluded->status);

        groups_delete_group($g->id);
        $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $g->id]);
        $this->assertEquals(targets::MISSING, $target->status);
        // The default name of the repair page: no exception for a g: target.
        $this->assertTrue(targets::is_existing($target));

        foreach (['link', 'create'] as $round) {
            if ($round === 'link') {
                $new = $gen->create_group(['courseid' => $z, 'name' => 'Ersatz']);
                course_config::change($z, fn() => targets::link($target, (int) $new->id));
                $newid = (int) $new->id;
            } else {
                groups_delete_group($newid);
                $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $newid]);
                $this->assertEquals(targets::MISSING, $target->status);
                course_config::change($z, fn() => targets::recreate($target, 'Neu angelegt'));
                $newid = (int) $DB->get_field('groups', 'id', ['courseid' => $z, 'name' => 'Neu angelegt'], MUST_EXIST);
            }
            $this->assertEquals($newid, (int) rules::get_rule($z, $ruleid)->groupid, "{$round}: the rule follows");
            $this->assertEquals((int) $other->id, (int) rules::get_rule($z, $otherrule)->groupid, 'other rule untouched');
            $this->assertFalse($DB->record_exists('tool_adeleautogroup_target', ['id' => $target->id]));
            $fresh = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $newid], '*', MUST_EXIST);
            $this->assertEquals(targets::OK, $fresh->status);
            try {
                targets::link($fresh, (int) $other->id);
                $this->fail('A repaired target is not repaired again.');
            } catch (\moodle_exception $e) {
                $this->assertEquals('repair_notneeded', $e->errorcode);
            }
            $preview = $this->run_course($z, false);
            $this->assertEquals('ok', $preview->targets['g:' . $newid]->state);
            $this->run_course($z);
            $this->assertEquals($this->sorted($users), $this->members($newid), "{$round}: the new group gets the members");
            $this->assertEquals([$users[0]], $this->members((int) $other->id), 'the other exception stands');
        }
        // Deactivated and activated again: the rule is valid.
        course_config::deactivate($z);
        actions::perform($z, 'activate', ['confirm' => 1, 'revision' => (int) course_config::get($z)->revision]);
        $this->assertTrue(course_config::is_active($z));
    }

    /**
     * A new group for a target whose rule's grouping is gone is refused until the rule is edited;
     * nothing is created silently without the grouping.
     *
     * @return void
     */
    public function test_repair_refused_while_grouping_missing(): void {
        global $DB;
        $z = (int) $this->z->id;
        $this->learner($this->lpa, (int) $this->h->id);
        $this->rule($z, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'Pfade']);
        $this->activate($z);
        $this->run_course($z);
        $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'p:' . $this->lpa]);
        groups_delete_grouping((int) $target->groupingid);
        groups_delete_group((int) $target->groupid);
        $target = $DB->get_record('tool_adeleautogroup_target', ['id' => $target->id]);
        $groups = $DB->count_records('groups', ['courseid' => $z]);
        try {
            targets::recreate($target, 'Neu');
            $this->fail('Refused while the grouping is missing.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('repair_groupingmissing', $e->errorcode);
        }
        $this->assertEquals($groups, $DB->count_records('groups', ['courseid' => $z]));
    }

    /**
     * Sorted ids.
     *
     * @param int[] $ids Ids.
     * @return int[]
     */
    private function sorted(array $ids): array {
        sort($ids);
        return $ids;
    }
}
