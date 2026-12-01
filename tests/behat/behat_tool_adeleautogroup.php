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

/**
 * Behat page resolution for tool_adeleautogroup.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat page resolution for tool_adeleautogroup.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_adeleautogroup extends behat_base {
    /**
     * Pages of a course: "Course" (the course page of the tool) and "Preview".
     *
     * @param string $type Page type.
     * @param string $identifier The course shortname.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $courseid = $this->get_course_id($identifier);
        switch (strtolower($type)) {
            case 'course':
                return new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
            case 'preview':
                return new moodle_url('/admin/tool/adeleautogroup/preview.php', ['courseid' => $courseid]);
        }
        throw new Exception("Unrecognised tool_adeleautogroup page type '{$type}'.");
    }

    // phpcs:disable moodle.Files.LineLength.TooLong -- Behat step patterns are one line.
    /**
     * An ADELE learning path whose only node is a course, embedded in a host course - built with
     * the fixture every test level of the tool uses (tests/fixtures/adele_world.php).
     *
     * @Given /^the ADELE learning path "(?P<name_string>(?:[^"]|\\")*)" has the node course "(?P<node_string>(?:[^"]|\\")*)" and is embedded in "(?P<host_string>(?:[^"]|\\")*)"$/
     * @param string $name Path name.
     * @param string $node Shortname of the node course.
     * @param string $host Shortname of the host course.
     * @return void
     */
    public function the_adele_learning_path_has_node_course_and_is_embedded_in(string $name, string $node, string $host): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/adeleautogroup/tests/fixtures/adele_world.php');
        $lpid = \tool_adeleautogroup_adele_world::path([$this->get_course_id($node)], $name);
        \tool_adeleautogroup_adele_world::embed($lpid, $this->get_course_id($host));
    }
    // phpcs:enable moodle.Files.LineLength.TooLong

    /**
     * A user takes part in an ADELE learning path: a student of the host course with every node
     * accessible; enrol_adele's own reconciliation enrols them in the node course.
     *
     * @Given /^"(?P<user_string>(?:[^"]|\\")*)" takes part in the ADELE learning path "(?P<name_string>(?:[^"]|\\")*)"$/
     * @param string $username User name.
     * @param string $name Path name.
     * @return void
     */
    public function takes_part_in_the_adele_learning_path(string $username, string $name): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/admin/tool/adeleautogroup/tests/fixtures/adele_world.php');
        $lpid = (int) $DB->get_field('local_adele_learning_paths', 'id', ['name' => $name], MUST_EXIST);
        $userid = (int) $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        \tool_adeleautogroup_adele_world::grant($lpid, $userid);
    }
}
