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

use tool_adeleautogroup\local\cleanup;
use tool_adeleautogroup\local\labels;
use tool_adeleautogroup\local\reconciler;

/**
 * Disclosure and retention (audit 01.12.2026, AG-05): the name of a hidden host course - hidden
 * itself or by its category - appears neither in a group name nor in the preview; the labels of
 * the pages show it only to who may see the course; ended records are deleted after the retention
 * period.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\names
 * @covers     \tool_adeleautogroup\local\labels
 * @covers     \tool_adeleautogroup\local\cleanup
 */
final class security_test extends autogroup_testcase {
    /**
     * Three hosts: visible, hidden, in a hidden category; a per-host and a per-pair rule.
     *
     * @return void
     */
    public function test_hidden_host_name_is_not_disclosed(): void {
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $hiddencat = $gen->create_category(['visible' => 0]);
        $hosts = [
            'visible' => $gen->create_course(['fullname' => 'Sichtbarer Host']),
            'hidden' => $gen->create_course(['fullname' => 'Geheimer Host', 'visible' => 0]),
            'hiddencat' => $gen->create_course(['fullname' => 'Host in verborgener Kategorie', 'category' => $hiddencat->id]),
        ];
        $lp = $this->path([(int) $z->id]);
        foreach ($hosts as $host) {
            $this->embed($lp, (int) $host->id);
            $this->learner($lp, (int) $host->id);
        }
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['mode' => 'per_host']);
        $this->rule((int) $z->id, ['mode' => 'per_path_host']);

        $preview = $this->run_course((int) $z->id, false);
        $this->run_course((int) $z->id);
        foreach ($hosts as $kind => $host) {
            foreach (['h:' . $host->id, 'ph:' . $lp . ':' . $host->id] as $mapkey) {
                $name = groups_get_group($this->target_group((int) $z->id, $mapkey))->name;
                $previewname = $preview->targets[$mapkey]->name;
                if ($kind === 'visible') {
                    $this->assertStringContainsString('Sichtbarer Host', $name);
                    $this->assertStringContainsString('Sichtbarer Host', $previewname);
                } else {
                    $this->assertStringNotContainsString('Host', $name, "{$kind}: no name in the group name.");
                    $this->assertStringNotContainsString('Host', $previewname, "{$kind}: no name in the preview.");
                    $this->assertStringContainsString((string) $host->id, $name);
                }
            }
        }

        // The labels of the pages: by the viewer's right to see the course.
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $z->id, 'editingteacher');
        $this->setUser($teacher);
        $this->assertStringContainsString('Sichtbarer Host', labels::host((int) $hosts['visible']->id));
        $this->assertStringNotContainsString('Geheimer', labels::host((int) $hosts['hidden']->id));
        $this->assertStringNotContainsString('verborgener', labels::host((int) $hosts['hiddencat']->id));
        $this->setAdminUser();
        $this->assertStringContainsString('Geheimer', labels::host((int) $hosts['hidden']->id));
    }

    /**
     * Ended records older than the retention period go, with their sources; 0 keeps them; the
     * sweep runs the clean-up.
     *
     * @return void
     */
    public function test_ledger_retention(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $z->id]);
        $this->embed($lp, (int) $h->id);
        $group = $gen->create_group(['courseid' => $z->id]);
        $ended = $this->learner($lp, (int) $h->id);
        $current = $this->learner($lp, (int) $h->id);
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp]);
        $this->run_course((int) $z->id);
        $this->unenrol($this->adele_ue($lp, (int) $z->id, $ended));
        $this->run_course((int) $z->id);
        $m = $this->member((int) $group->id, $ended);
        $this->assertEquals(reconciler::ENDED, $m->status);
        $DB->set_field('tool_adeleautogroup_member', 'timemodified', time() - 400 * DAYSECS, ['id' => $m->id]);
        // An old record that is still current is never deleted.
        $DB->set_field(
            'tool_adeleautogroup_member',
            'timemodified',
            time() - 400 * DAYSECS,
            ['groupid' => $group->id, 'userid' => $current]
        );

        set_config('ledgerretention', 0, 'tool_adeleautogroup');
        $this->assertEquals(0, cleanup::expired_ledger());
        $this->assertNotNull($this->member((int) $group->id, $ended));

        set_config('ledgerretention', 365, 'tool_adeleautogroup');
        $this->run_sweep();
        $this->assertNull($this->member((int) $group->id, $ended));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_source', ['memberid' => $m->id]));
        $this->assertEquals(reconciler::MANAGED, $this->member((int) $group->id, $current)->status);
    }
}
