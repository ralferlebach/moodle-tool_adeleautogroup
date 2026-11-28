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

namespace tool_adeleautogroup\privacy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../autogroup_testcase.php');

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_adeleautogroup\autogroup_testcase;

/**
 * Privacy: metadata, export, deletion (T17).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\privacy\provider
 */
final class provider_test extends autogroup_testcase {
    /** @var \stdClass Course. */
    private $z;
    /** @var \stdClass Group. */
    private $group;
    /** @var int[] Two learners. */
    private $users;

    /**
     * Two learners in a managed group.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $gen = $this->getDataGenerator();
        $this->z = $gen->create_course();
        $h = $gen->create_course();
        $lp = $this->path([(int) $this->z->id]);
        $this->embed($lp, (int) $h->id);
        $this->group = $gen->create_group(['courseid' => $this->z->id]);
        $this->users = [$this->learner($lp, (int) $h->id), $this->learner($lp, (int) $h->id)];
        $this->activate((int) $this->z->id);
        $this->rule((int) $this->z->id, ['groupid' => $this->group->id, 'lpid' => $lp]);
        $this->run_course((int) $this->z->id);
    }

    /**
     * Metadata names the tables and the link to core_group.
     *
     * @return void
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_adeleautogroup'))->get_collection();
        $names = array_map(fn($i) => $i->get_name(), $items);
        $this->assertContains('tool_adeleautogroup_member', $names);
        $this->assertContains('tool_adeleautogroup_source', $names);
        $this->assertContains('core_group', $names);
    }

    /**
     * Contexts, users, export.
     *
     * @return void
     */
    public function test_contexts_users_export(): void {
        $context = \context_course::instance($this->z->id);
        $contexts = provider::get_contexts_for_userid($this->users[0])->get_contextids();
        $this->assertEquals([$context->id], array_values($contexts));
        $admincontexts = provider::get_contexts_for_userid((int) get_admin()->id)->get_contextids();
        $this->assertEquals([$context->id], array_values($admincontexts), 'The admin configured the course.');

        $userlist = new userlist($context, 'tool_adeleautogroup');
        provider::get_users_in_context($userlist);
        $expected = array_merge($this->users, [(int) get_admin()->id]);
        sort($expected);
        $actual = $userlist->get_userids();
        sort($actual);
        $this->assertEquals($expected, $actual);

        $user = \core_user::get_user($this->users[0]);
        provider::export_user_data(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'tool_adeleautogroup')]);
        $this->assertCount(1, $data->memberships);
        $this->assertEquals('managed', $data->memberships[0]['status']);
        $this->assertCount(1, $data->memberships[0]['sources']);
    }

    /**
     * Deleting one user, several users, everyone - the group memberships stay core's business.
     *
     * @return void
     */
    public function test_delete(): void {
        global $DB;
        $context = \context_course::instance($this->z->id);
        $user = \core_user::get_user($this->users[0]);
        provider::delete_data_for_user(new approved_contextlist($user, 'tool_adeleautogroup', [$context->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['userid' => $this->users[0]]));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_member', ['userid' => $this->users[1]]));

        provider::delete_data_for_users(new approved_userlist($context, 'tool_adeleautogroup', [(int) get_admin()->id]));
        $this->assertEquals(0, (int) $DB->get_field('tool_adeleautogroup_course', 'usermodified', ['courseid' => $this->z->id]));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_member', ['courseid' => $this->z->id]));
        $this->assertFalse($DB->record_exists('tool_adeleautogroup_source', []));
        $this->assertTrue($DB->record_exists('tool_adeleautogroup_course', ['courseid' => $this->z->id]), 'Config stays.');
        $this->assertCount(2, $this->members((int) $this->group->id), 'Group memberships belong to core_group.');
    }
}
