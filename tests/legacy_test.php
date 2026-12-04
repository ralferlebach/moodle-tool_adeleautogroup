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
     * The upgrade adopts a row as the tool's own only with a proof of its origin; a row added
     * before the record and before this installation stays foreign; a review keeps a legacy source
     * that qualifies now.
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
        // As before 2026120101: no identity stored; B's row is older than its record and than this
        // installation (a row of an earlier one).
        $DB->set_field('tool_adeleautogroup_member', 'gmid', 0);
        $DB->set_field('groups_members', 'timeadded', 1000, ['groupid' => $group->id, 'userid' => $b]);
        migration::to_2026120101();
        $gma = $DB->get_record('groups_members', ['groupid' => $group->id, 'userid' => $a]);
        $this->assertEquals((int) $gma->id, (int) $DB->get_field('tool_adeleautogroup_member', 'gmid', ['id' => $ma->id]));
        $this->assertEquals(migration::UNCLEAR, (int) $DB->get_field('tool_adeleautogroup_member', 'gmid', ['id' => $mb->id]));

        $this->setAdminUser();
        $message = actions::perform((int) $z->id, 'reviewlegacy', ['confirm' => 1]);
        $this->assertStringContainsString('2 kept, 0 dropped', $message);
        $this->assertEquals(0, $DB->count_records('tool_adeleautogroup_source', ['legacy' => 1]));
    }

    /**
     * Policies for the removal at the end of the phase.
     *
     * @return array
     */
    public static function policy_provider(): array {
        return ['removal on' => [1], 'removal off' => [0]];
    }

    /**
     * Re-audit 2026120101, N02: a row is taken over only with a proof of its origin. A real own row
     * (added after the installation started) is taken over; a marked row with a reused itemid
     * added in exactly the same second as the installation and the record becomes UNCLEAR - treated
     * as foreign, shown on the course page, never removed; a membership removed and added again by
     * hand has no marker and stays the person's own. With removal on, only the proven row goes at
     * the end of the phase; with removal off, none.
     *
     * @dataProvider policy_provider
     * @param int $policy The removal policy of the rule.
     * @return void
     */
    public function test_migration_needs_proof_of_origin(int $policy): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        [$a, $c, $d] = [$this->learner($lp, (int) $h->id), $this->learner($lp, (int) $h->id),
            $this->learner($lp, (int) $h->id)];
        foreach ([$a, $c, $d] as $userid) {
            $gen->enrol_user($userid, $z->id, 'student', 'manual');
        }
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp, 'removepolicy' => $policy]);
        $this->run_course((int) $z->id);
        // D: removed and added again by hand - no marker any more.
        groups_remove_member($group->id, $d);
        groups_add_member($group->id, $d);
        $this->run_course((int) $z->id);

        // As before 2026120101: no identity stored. The installation started at $t; C's marked row
        // and C's record are of exactly that second (an earlier installation's row, reused itemid).
        $t = time() - 100;
        $this->installation_started($t);
        $DB->set_field('tool_adeleautogroup_member', 'gmid', 0, ['groupid' => $group->id]);
        // A: the tool's own row, added in the same second as its record, after the installation
        // started (proven by the installation time, not by the record).
        $ma = $this->member((int) $group->id, $a);
        $DB->set_field('tool_adeleautogroup_member', 'timecreated', $t + 50, ['id' => $ma->id]);
        $DB->set_field('groups_members', 'timeadded', $t + 50, ['groupid' => $group->id, 'userid' => $a]);
        $mc = $this->member((int) $group->id, $c);
        $DB->set_field('tool_adeleautogroup_member', 'timecreated', $t, ['id' => $mc->id]);
        $DB->set_field('groups_members', 'timeadded', $t, ['groupid' => $group->id, 'userid' => $c]);

        migration::adopt_proven();
        $gma = $DB->get_record('groups_members', ['groupid' => $group->id, 'userid' => $a]);
        $this->assertEquals((int) $gma->id, (int) $this->member((int) $group->id, $a)->gmid, 'A: proven, taken over');
        $this->assertEquals(migration::UNCLEAR, (int) $this->member((int) $group->id, $c)->gmid, 'C: same second, unclear');
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $group->id, $c)->status, 'C: foreign from the upgrade on');
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $group->id, $a)->status, 'A: stays managed');
        $this->assertEquals(0, (int) $this->member((int) $group->id, $d)->gmid, 'D: no marker, never taken over');
        $this->assertEquals(1, $DB->count_records('tool_adeleautogroup_member', ['gmid' => migration::UNCLEAR]));

        // The next run keeps C as a membership of its own; the phases end.
        $this->run_course((int) $z->id);
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $group->id, $c)->status);
        foreach ([$a, $c, $d] as $userid) {
            $this->unenrol($this->adele_ue($lp, (int) $z->id, $userid));
        }
        $this->run_course((int) $z->id);
        $expected = $policy ? [$c, $d] : [$a, $c, $d];
        sort($expected);
        $this->assertEquals($expected, $this->members((int) $group->id), 'only the proven row may go');
        $this->assertEquals('', (string) $DB->get_field('groups_members', 'component', ['groupid' => $group->id,
            'userid' => $d]));
    }

    /**
     * A site that ran the first version of the 2026120101 step (marked rows of the same second as
     * their record were taken over): 2026120200 checks every identity whose row is not younger
     * than that step again; rows the tool added afterwards keep their identity.
     *
     * @return void
     */
    public function test_identities_of_the_first_migration_are_checked_again(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        [$a, $c] = [$this->learner($lp, (int) $h->id), $this->learner($lp, (int) $h->id)];
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        $t = time() - 100;
        $this->installation_started($t);
        $DB->insert_record('upgrade_log', (object) ['type' => 0, 'plugin' => 'tool_adeleautogroup', 'targetversion' => '',
            'details' => null, 'backtrace' => null, 'userid' => 0, 'version' => '2026120101',
            'info' => 'Upgrade savepoint reached', 'timemodified' => time()]);
        // C: the first version took over a row of exactly the installation second.
        $mc = $this->member((int) $group->id, $c);
        $DB->set_field('tool_adeleautogroup_member', 'timecreated', $t, ['id' => $mc->id]);
        $DB->set_field('groups_members', 'timeadded', $t, ['groupid' => $group->id, 'userid' => $c]);
        // E: added by the tool after that step.
        $e = $this->learner($lp, (int) $h->id);
        $this->run_course((int) $z->id);
        $DB->set_field('groups_members', 'timeadded', time() + 10, ['groupid' => $group->id, 'userid' => $e]);
        $before = [$a => $this->member((int) $group->id, $a)->gmid, $e => $this->member((int) $group->id, $e)->gmid];

        migration::to_2026120200();
        $this->assertEquals($before[$a], $this->member((int) $group->id, $a)->gmid, 'A: proven again');
        $this->assertEquals(migration::UNCLEAR, (int) $this->member((int) $group->id, $c)->gmid, 'C: unclear now');
        $this->assertEquals(reconciler::FOREIGN, $this->member((int) $group->id, $c)->status, 'C: foreign from the upgrade on');
        $this->assertEquals($before[$e], $this->member((int) $group->id, $e)->gmid, 'E: added after the step');
    }

    /**
     * The installation of the tool started at $time - and at no other time. The test site has its
     * own installation row from the PHPUnit initialisation, and migration::proof() takes the
     * newest: run less than 50 s after the tool was installed there, a test judged its rows
     * against that row instead of $time (shown with a probe on 04.12.2026; the CI job PHP 8.2
     * pgsql of 02.12.2026 failed with exactly this assertion, 13 s after its initialisation).
     *
     * @param int $time
     * @return void
     */
    private function installation_started(int $time): void {
        global $DB;
        $DB->delete_records('upgrade_log', ['plugin' => 'tool_adeleautogroup', 'info' => 'Starting plugin installation']);
        $DB->insert_record('upgrade_log', (object) ['type' => 0, 'plugin' => 'tool_adeleautogroup', 'version' => '',
            'targetversion' => '', 'info' => 'Starting plugin installation', 'details' => null, 'backtrace' => null,
            'userid' => 0, 'timemodified' => $time]);
    }
}
