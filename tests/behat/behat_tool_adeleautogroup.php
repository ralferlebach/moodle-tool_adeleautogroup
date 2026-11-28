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
}
