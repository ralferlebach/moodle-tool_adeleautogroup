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
use tool_adeleautogroup\local\migration;
use tool_adeleautogroup\local\reconciler;

/**
 * Data of the previous builds (E1, decided 01.12.2026): sources of unknown history keep carrying
 * their phase, are shown, and go only by an explicit review; the upgrade takes the identity of a
 * membership row only where the previous ownership rule held exactly.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\migration
 * @covers     \tool_adeleautogroup\local\reconciler::review_legacy
 */
final class legacy_test extends autogroup_testcase {
    /**
     * As 2026112800 left it: A effective, B never effective - both stored. After the upgrade, A
     * ends for good: B keeps the phase (E1), the course page shows it, the review drops B and the
     * next run ends the phase (removal on: the own membership goes).
     *
     * @return void
     */
    public function test_legacy_source_keeps_phase_until_review(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lpa = $this->path([(int) $z->id], 'A');
        $lpb = $this->path([(int) $z->id], 'B');
        $this->embed($lpa, (int) $h->id);
        $this->embed($lpb, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $userid = $this->learner($lpa, (int) $h->id);
        $this->grant($lpb, $userid);
        $ueb = $this->adele_ue($lpb, (int) $z->id, $userid);
        $this->set_ue($ueb, ENROL_USER_SUSPENDED);
        $gen->enrol_user($userid, $z->id, 'student', 'manual');
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'hostid' => $h->id, 'removepolicy' => 1]);
        $this->run_course((int) $z->id);
        $m = $this->member((int) $group->id, $userid);
        $this->assertCount(1, $this->stored_sources((int) $group->id, $userid));
        // What the previous build stored as well: B, never effective. Marked by the upgrade.
        $hostue = $this->manual_ue((int) $h->id, $userid);
        $DB->insert_record('tool_adeleautogroup_source', (object) ['memberid' => $m->id, 'ueid' => $ueb->id,
            'hostueid' => $hostue->id, 'lpid' => $lpb, 'hostid' => $h->id, 'timecreated' => time()]);
        migration::to_2026120101();
        $this->assertEquals(2, $DB->count_records('tool_adeleautogroup_source', ['memberid' => $m->id, 'legacy' => 1]));

        $this->unenrol($this->adele_ue($lpa, (int) $z->id, $userid));
        $this->run_course((int) $z->id);
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $group->id, $userid)->status, 'E1: B carries on');
        $this->assertEquals([$userid], $this->members((int) $group->id));

        $this->setAdminUser();
        $message = actions::perform((int) $z->id, 'reviewlegacy', ['confirm' => 1]);
        // Dropped: B (never effective) and A (gone for good); nothing qualifies now.
        $this->assertStringContainsString('0 kept, 2 dropped', $message);
        $this->run_course((int) $z->id);
        $this->assertEquals(reconciler::ENDED, $this->member((int) $group->id, $userid)->status);
        $this->assertEquals([], $this->members((int) $group->id), 'removal on: the own membership goes');
    }

    /**
     * The upgrade adopts a row as the tool's own only where the previous rule held exactly; a row
     * added before the record stays foreign; a review keeps a legacy source that qualifies now.
     *
     * @return void
     */
    public function test_migration_of_ownership_and_review_keeps_qualifying(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $a = $this->learner($lp, (int) $h->id);
        $b = $this->learner($lp, (int) $h->id);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        $ma = $this->member((int) $group->id, $a);
        $mb = $this->member((int) $group->id, $b);
        // As before 2026120101: no identity stored; B's row is older than its record.
        $DB->set_field('tool_adeleautogroup_member', 'gmid', 0);
        $DB->set_field('groups_members', 'timeadded', (int) $mb->timecreated - 10, ['groupid' => $group->id, 'userid' => $b]);
        migration::to_2026120101();
        $gma = $DB->get_record('groups_members', ['groupid' => $group->id, 'userid' => $a]);
        $this->assertEquals((int) $gma->id, (int) $DB->get_field('tool_adeleautogroup_member', 'gmid', ['id' => $ma->id]));
        $this->assertEquals(0, (int) $DB->get_field('tool_adeleautogroup_member', 'gmid', ['id' => $mb->id]));

        $this->setAdminUser();
        $message = actions::perform((int) $z->id, 'reviewlegacy', ['confirm' => 1]);
        $this->assertStringContainsString('2 kept, 0 dropped', $message);
        $this->assertEquals(0, $DB->count_records('tool_adeleautogroup_source', ['legacy' => 1]));
    }
}
