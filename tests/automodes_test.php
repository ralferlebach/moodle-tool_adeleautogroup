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

use tool_adeleautogroup\local\targets;

/**
 * Automatic groups: creation, preview, names, conflicts, renaming, groupings, deleted groups and
 * rules (T05, T06, T07, T14, T25).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\targets
 * @covers     \tool_adeleautogroup\local\names
 * @covers     \tool_adeleautogroup\local\reconciler
 */
final class automodes_test extends autogroup_testcase {
    /** @var \stdClass Target course. */
    private $z;
    /** @var \stdClass Host 1. */
    private $h1;
    /** @var \stdClass Host 2. */
    private $h2;
    /** @var int Path A (H1, H2). */
    private $lpa;
    /** @var int Path B (H2). */
    private $lpb;

    /**
     * Z in A and B; A in H1 and H2; B in H2.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        set_config('pattern_path', 'Lernpfad {lpname} (id: {lpid})', 'tool_adeleautogroup');
        set_config('pattern_host', 'Kurs {coursename} (id: {courseid})', 'tool_adeleautogroup');
        set_config(
            'pattern_pathhost',
            'Lernpfad {lpname} (id: {lpid}) – Kurs {coursename} (id: {courseid})',
            'tool_adeleautogroup'
        );
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course(['fullname' => 'Z']);
        $this->h1 = $gen->create_course(['fullname' => 'Host Eins']);
        $this->h2 = $gen->create_course(['fullname' => 'Host Zwei']);
        $this->lpa = $this->path([(int) $this->z->id], 'A');
        $this->lpb = $this->path([(int) $this->z->id], 'B');
        $this->embed($this->lpa, (int) $this->h1->id);
        $this->embed($this->lpa, (int) $this->h2->id);
        $this->embed($this->lpb, (int) $this->h2->id);
    }

    /**
     * Preview writes nothing; the run creates what the preview showed, once (T05, T21).
     *
     * @return void
     */
    public function test_preview_then_create_per_path(): void {
        global $DB;
        $a = $this->learner($this->lpa, (int) $this->h1->id);
        $b = $this->learner($this->lpb, (int) $this->h2->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['mode' => 'per_path']);

        $before = $this->snapshot();
        $preview = $this->run_course((int) $this->z->id, false);
        $this->assertEquals($before, $this->snapshot(), 'The preview writes nothing.');
        $this->assertEquals(2, $preview->counts['created']);
        $this->assertEquals(2, $preview->counts['added']);

        $result = $this->run_course((int) $this->z->id);
        $this->assertEquals($preview->counts['created'], $result->counts['created']);
        $this->assertEquals($preview->counts['added'], $result->counts['added']);
        $ga = groups_get_group($this->target_group((int) $this->z->id, 'p:' . $this->lpa));
        $gb = groups_get_group($this->target_group((int) $this->z->id, 'p:' . $this->lpb));
        $this->assertEquals("Lernpfad A (id: {$this->lpa})", $ga->name);
        $this->assertEquals([$a], $this->members((int) $ga->id));
        $this->assertEquals([$b], $this->members((int) $gb->id));
        // Native defaults, messaging off (T25).
        $this->assertFalse($DB->record_exists('message_conversations', ['component' => 'core_group', 'itemtype' => 'groups',
            'itemid' => $ga->id]), 'No group conversation: messaging off (D09).');
        $this->assertEquals(GROUPS_VISIBILITY_ALL, (int) $ga->visibility);
        $this->assertEquals(1, (int) $ga->participation);

        $count = $DB->count_records('groups', ['courseid' => $this->z->id]);
        $again = $this->run_course((int) $this->z->id);
        $this->assertEquals(0, $again->counts['created'] + $again->counts['added']);
        $this->assertEquals($count, $DB->count_records('groups', ['courseid' => $this->z->id]), 'No duplicates.');
    }

    /**
     * Per host and per pair, with filters; names from the patterns.
     *
     * @return void
     */
    public function test_per_host_and_pair_with_filters(): void {
        $u1 = $this->learner($this->lpa, (int) $this->h1->id);
        $u2 = $this->learner($this->lpb, (int) $this->h2->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['mode' => 'per_host', 'hostfilter' => [$this->h2->id]]);
        $this->rule((int) $this->z->id, ['mode' => 'per_path_host', 'lpfilter' => [$this->lpa]]);
        $this->run_course((int) $this->z->id);

        $this->assertEquals(0, $this->target_group((int) $this->z->id, 'h:' . $this->h1->id), 'Filtered out.');
        $gh2 = $this->target_group((int) $this->z->id, 'h:' . $this->h2->id);
        $this->assertEquals("Kurs Host Zwei (id: {$this->h2->id})", groups_get_group($gh2)->name);
        $this->assertEquals([$u2], $this->members($gh2));
        $gpair = $this->target_group((int) $this->z->id, "ph:{$this->lpa}:{$this->h1->id}");
        $this->assertEquals([$u1], $this->members($gpair));
        $this->assertNotEmpty(
            $this->target_group((int) $this->z->id, "ph:{$this->lpa}:{$this->h2->id}"),
            'Created even while empty.'
        );
        $this->assertEquals(0, $this->target_group((int) $this->z->id, "ph:{$this->lpb}:{$this->h2->id}"));
    }

    /**
     * A group with the planned name exists: no takeover, the target is blocked until repaired by
     * hand - by linking or creating (T05, T14).
     *
     * @return void
     */
    public function test_name_conflict_and_repair(): void {
        global $DB;
        $u = $this->learner($this->lpa, (int) $this->h1->id);
        $taken = $this->getDataGenerator()->create_group(['courseid' => $this->z->id, 'name' => "Lernpfad A (id: {$this->lpa})"]);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['mode' => 'per_path', 'lpfilter' => [$this->lpa]]);
        $result = $this->run_course((int) $this->z->id);
        $this->assertEquals(1, $result->counts['blocked']);
        $this->assertEquals([], $this->members((int) $taken->id), 'No takeover of the name.');
        $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $this->z->id, 'mapkey' => 'p:' . $this->lpa]);
        $this->assertEquals(targets::CONFLICT, $target->status);

        // Freeing the name does not resolve it on its own.
        groups_delete_group($taken->id);
        $this->run_course((int) $this->z->id);
        $this->assertEquals(targets::CONFLICT, $DB->get_field('tool_adeleautogroup_target', 'status', ['id' => $target->id]));

        targets::recreate($target, "Lernpfad A (id: {$this->lpa})");
        $this->run_course((int) $this->z->id);
        $groupid = $this->target_group((int) $this->z->id, 'p:' . $this->lpa);
        $this->assertEquals([$u], $this->members($groupid));
    }

    /**
     * Renaming a group or grouping by hand is kept; ids and members stay, nothing is recreated (T06,
     * T07).
     *
     * @return void
     */
    public function test_rename_and_grouping_are_kept(): void {
        global $DB;
        $u = $this->learner($this->lpa, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'ADELE Pfade']);
        $this->run_course((int) $this->z->id);
        $groupid = $this->target_group((int) $this->z->id, 'p:' . $this->lpa);
        $grouping = $DB->get_record('groupings', ['courseid' => $this->z->id, 'name' => 'ADELE Pfade'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('groupings_groups', ['groupingid' => $grouping->id, 'groupid' => $groupid]));

        groups_update_group((object) ['id' => $groupid, 'courseid' => $this->z->id, 'name' => 'Umbenannt']);
        groups_update_grouping((object) ['id' => $grouping->id, 'courseid' => $this->z->id, 'name' => 'Eigene Gruppierung']);
        groups_unassign_grouping($grouping->id, $groupid);
        $count = $DB->count_records('groups', ['courseid' => $this->z->id]);
        $this->run_course((int) $this->z->id);
        $this->run_course((int) $this->z->id);
        $this->assertEquals('Umbenannt', groups_get_group($groupid)->name);
        $this->assertEquals('Eigene Gruppierung', groups_get_grouping($grouping->id)->name);
        $this->assertFalse(
            $DB->record_exists('groupings_groups', ['groupingid' => $grouping->id, 'groupid' => $groupid]),
            'The grouping is not re-asserted.'
        );
        $this->assertEquals($count, $DB->count_records('groups', ['courseid' => $this->z->id]));
        $this->assertEquals([$u], $this->members($groupid));
    }

    /**
     * A deleted group is reported missing and not recreated; a disabled or deleted rule changes no
     * membership; groups are never deleted by the tool (T14, D06).
     *
     * @return void
     */
    public function test_deleted_group_and_rule(): void {
        global $DB;
        $u = $this->learner($this->lpa, (int) $this->h1->id);
        $this->activate((int) $this->z->id);
        $ruleid = $this->rule((int) $this->z->id, ['mode' => 'per_path', 'lpfilter' => [$this->lpa], 'removepolicy' => 1]);
        $this->run_course((int) $this->z->id);
        $groupid = $this->target_group((int) $this->z->id, 'p:' . $this->lpa);

        $rule = \tool_adeleautogroup\local\rules::get_rule((int) $this->z->id, $ruleid);
        \tool_adeleautogroup\local\rules::set_enabled($rule, false);
        $this->unenrol($this->adele_ue($this->lpa, (int) $this->z->id, $u));
        $this->run_course((int) $this->z->id);
        $this->assertNotFalse(groups_get_group($groupid), 'Never deleted.');

        \tool_adeleautogroup\local\rules::delete($rule);
        $this->run_course((int) $this->z->id);
        $this->assertNotFalse(groups_get_group($groupid));

        // A deleted group: missing, not recreated.
        $this->rule((int) $this->z->id, ['mode' => 'per_path', 'lpfilter' => [$this->lpa], 'removepolicy' => 1]);
        groups_delete_group($groupid);
        $this->assertEquals(targets::MISSING, $DB->get_field(
            'tool_adeleautogroup_target',
            'status',
            ['courseid' => $this->z->id, 'mapkey' => 'p:' . $this->lpa]
        ));
        $count = $DB->count_records('groups', ['courseid' => $this->z->id]);
        $result = $this->run_course((int) $this->z->id);
        $this->assertEquals(1, $result->counts['blocked']);
        $this->assertEquals($count, $DB->count_records('groups', ['courseid' => $this->z->id]));
    }

    /**
     * What the tool and core store about groups, for "writes nothing".
     *
     * @return array
     */
    private function snapshot(): array {
        global $DB;
        $snapshot = [];
        foreach (
            ['groups', 'groups_members', 'groupings', 'groupings_groups', 'tool_adeleautogroup_target',
                'tool_adeleautogroup_member', 'tool_adeleautogroup_source', 'tool_adeleautogroup_run',
                'tool_adeleautogroup_struct'] as $table
        ) {
            $snapshot[$table] = $DB->get_records($table);
        }
        return $snapshot;
    }
}
