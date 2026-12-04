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

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * The tool in Moodle's admin tree (#7): registered only under parents that exist for the person
 * the tree is built for - no "parent does not exist!" for a teacher, a learner or a manager without
 * site configuration -, the overview reachable for whom tool/adeleautogroup:overview allows it and
 * refused to everybody else, the settings only for site administrators.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * settings.php is no class: it is exercised through admin_get_root() and admin_externalpage_setup().
 *
 * @coversNothing
 */
final class admin_navigation_test extends \advanced_testcase {
    /**
     * The admin tree as Moodle builds it for the current user, freshly.
     *
     * @return \admin_root
     */
    private function tree(): \admin_root {
        return admin_get_root(true, false);
    }

    /**
     * The name of the category or page the overview hangs under, or null.
     *
     * @param \admin_root $root
     * @return string|null
     */
    private function overview_parent(\admin_root $root): ?string {
        foreach (['tool_adeleautogroup_category', 'reports'] as $parent) {
            $node = $root->locate($parent);
            if ($node && $node->locate('tool_adeleautogroup_overview')) {
                return $parent;
            }
        }
        return null;
    }

    /**
     * Course users: a teacher and a learner build the admin tree without a debugging message and
     * see neither the overview nor the settings.
     */
    public function test_teacher_and_learner_build_the_tree_without_debugging(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        foreach (['editingteacher', 'student'] as $role) {
            $this->setUser($gen->create_and_enrol($course, $role));
            $root = $this->tree();
            $this->assertDebuggingNotCalled();
            $this->assertNull($root->locate('tools'), $role . ': Moodle builds no tools category here.');
            $this->assertNull($root->locate('tool_adeleautogroup'), $role . ': no settings.');
            $page = $root->locate('tool_adeleautogroup_overview', true);
            $this->assertFalse($page && $page->check_access(), $role . ': no overview.');
        }
    }

    /**
     * A manager without site configuration (the archetype holds tool/adeleautogroup:overview)
     * reaches the overview - under the reports, since there is no tools category -, not the
     * settings. Before #7 the page was missing from the tree and the overview refused.
     */
    public function test_manager_without_site_configuration_reaches_the_overview(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($roleid, $manager->id, \context_system::instance());
        $this->setUser($manager);
        $this->assertFalse(has_capability('moodle/site:config', \context_system::instance()));
        $this->assertTrue(has_capability('tool/adeleautogroup:overview', \context_system::instance()));

        $root = $this->tree();
        $this->assertDebuggingNotCalled();
        $this->assertSame('reports', $this->overview_parent($root));
        $this->assertTrue($root->locate('tool_adeleautogroup_overview', true)->check_access());
        $this->assertNull($root->locate('tool_adeleautogroup'), 'The settings stay with the site administrators.');
        $this->open_overview();
    }

    /**
     * The site administrator: category under tools, settings and overview in it, as before.
     */
    public function test_site_administrator_keeps_category_settings_and_overview(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = $this->tree();
        $this->assertDebuggingNotCalled();
        $category = $root->locate('tool_adeleautogroup_category');
        $this->assertInstanceOf(\admin_category::class, $category);
        $this->assertNotNull($root->locate('tools')->locate('tool_adeleautogroup_category'), 'Under tools.');
        $this->assertInstanceOf(\admin_settingpage::class, $root->locate('tool_adeleautogroup'));
        $this->assertSame('tool_adeleautogroup_category', $this->overview_parent($root));
        $this->open_overview();
    }

    /**
     * Direct access to the overview without tool/adeleautogroup:overview is refused - for a
     * teacher and for a manager whose role is denied the capability.
     */
    public function test_overview_without_the_capability_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_and_enrol($gen->create_course(), 'editingteacher');
        $this->setUser($teacher);
        $this->assert_overview_refused('teacher');

        $manager = $gen->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($roleid, $manager->id, \context_system::instance());
        assign_capability('tool/adeleautogroup:overview', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($manager);
        $this->assert_overview_refused('manager without the capability');
    }

    /**
     * Opens the overview as overview.php does (admin_externalpage_setup); fails on refusal.
     *
     * @return void
     */
    private function open_overview(): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        admin_externalpage_setup('tool_adeleautogroup_overview');
        $this->assertStringEndsWith('/admin/tool/adeleautogroup/overview.php', $PAGE->url->get_path(false));
    }

    /**
     * admin_externalpage_setup refuses the overview with "accessdenied".
     *
     * @param string $who
     * @return void
     */
    private function assert_overview_refused(string $who): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        admin_get_root(true, false);
        try {
            admin_externalpage_setup('tool_adeleautogroup_overview');
            $this->fail($who . ': the overview must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('accessdenied', $e->errorcode, $who);
        }
        $this->assertDebuggingNotCalled();
    }
}
