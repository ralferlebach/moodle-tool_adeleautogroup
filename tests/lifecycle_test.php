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

use tool_adeleautogroup\local\adele_adapter;
use tool_adeleautogroup\local\course_config;

/**
 * Course and user deletion, backup and restore, and the adapter's agreement with local_adele
 * (T17, T25, T03).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\observer
 * @covers     \tool_adeleautogroup\local\cleanup
 * @covers     \tool_adeleautogroup\local\adele_adapter
 */
final class lifecycle_test extends autogroup_testcase {
    /** @var \stdClass Course. */
    private $z;
    /** @var \stdClass Host. */
    private $h;
    /** @var int Path. */
    private $lp;
    /** @var \stdClass Group. */
    private $group;

    /**
     * One active course with a managed group.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $this->h = $gen->create_course();
        $this->lp = $this->path([(int) $this->z->id]);
        $this->embed($this->lp, (int) $this->h->id);
        $this->group = $gen->create_group(['courseid' => $this->z->id]);
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $this->lp]);
    }

    /**
     * Deleting a user or the course removes the tool's records only (T17).
     *
     * @return void
     */
    public function test_user_and_course_deletion(): void {
        global $DB;
        $u = $this->learner($this->lp, (int) $this->h->id);
        $v = $this->learner($this->lp, (int) $this->h->id);
        $this->run_course((int) $this->z->id);
        delete_user(\core_user::get_user($u));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['userid' => $u]));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_member', ['userid' => $v]));

        delete_course($this->z, false);
        foreach (['course', 'rule', 'target', 'member', 'struct', 'run'] as $table) {
            $this->assertFalse($DB->record_exists('tool_adeleautogroup_' . $table, ['courseid' => $this->z->id]), $table);
        }
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_source', []));
    }

    /**
     * A restored or copied course is not active and has no mappings; the groups come back as core
     * restores them (T25, T17).
     *
     * @return void
     */
    public function test_restore_is_inactive(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $u = $this->learner($this->lp, (int) $this->h->id);
        $this->run_course((int) $this->z->id);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->z->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $dir = 'tool_adeleautogroup_restore';
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($dir));
        $newid = \restore_dbops::create_new_course('Kopie', 'kopie', $this->z->category);
        $rc = new \restore_controller(
            $dir,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $this->assertFalse(course_config::is_active($newid));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_rule', ['courseid' => $newid]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_target', ['courseid' => $newid]));
        $this->assertTrue($DB->record_exists('groups', ['courseid' => $newid, 'name' => $this->group->name]));
        $this->assertTrue(course_config::is_active((int) $this->z->id), 'The original is unchanged.');
        $this->assertEquals([$u], $this->members((int) $this->group->id));
    }

    /**
     * The batch reading of the adapter agrees with local_adele's own test of a participant source,
     * with and without counting suspended enrolments (T03).
     *
     * @dataProvider suspended_provider
     * @param bool $includesuspended mod_adele/sourcesincludesuspended.
     * @return void
     */
    public function test_adapter_agrees_with_local_adele(bool $includesuspended): void {
        set_config('sourcesincludesuspended', $includesuspended ? 1 : 0, 'mod_adele');
        $gen = $this->getDataGenerator();
        $cases = [];
        $cases['student'] = (int) $gen->create_user()->id;
        $gen->enrol_user($cases['student'], $this->h->id, 'student');
        $cases['teacher'] = (int) $gen->create_user()->id;
        $gen->enrol_user($cases['teacher'], $this->h->id, 'editingteacher');
        $cases['suspended'] = (int) $gen->create_user()->id;
        $gen->enrol_user($cases['suspended'], $this->h->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $cases['expired'] = (int) $gen->create_user()->id;
        $gen->enrol_user($cases['expired'], $this->h->id, 'student', 'manual', 0, time() - 10);
        $cases['adelehost'] = (int) $gen->create_user()->id;
        \enrol_adele\local\reconciler::reconcile_host_user($this->lp, (int) $this->h->id, $cases['adelehost'], true);
        $cases['none'] = (int) $gen->create_user()->id;

        $adapter = new adele_adapter();
        $independent = $adapter->independent_enrolments((int) $this->h->id, array_values($cases));
        $participants = $adapter->participants((int) $this->h->id, array_values($cases));
        foreach ($cases as $name => $userid) {
            $ours = !empty(array_filter($independent[$userid] ?? [])) && isset($participants[$userid]);
            $theirs = \local_adele\enrol_state::is_effective_participant((int) $this->h->id, $userid);
            $this->assertSame($theirs, $ours, $name);
        }
        $this->assertTrue(\local_adele\enrol_state::is_effective_participant((int) $this->h->id, $cases['student']));
        $this->assertFalse(\local_adele\enrol_state::is_effective_participant((int) $this->h->id, $cases['adelehost']));
    }

    /**
     * Suspended enrolments counted or not.
     *
     * @return array
     */
    public static function suspended_provider(): array {
        return ['suspended do not count' => [false], 'suspended count' => [true]];
    }
}
