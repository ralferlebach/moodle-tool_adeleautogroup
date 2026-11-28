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

namespace tool_adeleautogroup\event;

/**
 * A manual exception was reset explicitly (audit, D04).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exception_reset extends \core\event\base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'tool_adeleautogroup_member';
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_exception_reset', 'tool_adeleautogroup');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' reset the manual exception of the user with id '{$this->relateduserid}'"
            . " in the group with id '{$this->other['groupid']}'"
            . " of the course with id '{$this->courseid}'.";
    }

    /**
     * Where to look.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $this->courseid]);
    }

    /**
     * Validation.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid) || !isset($this->other['groupid'])) {
            throw new \coding_exception('relateduserid and other[groupid] are required.');
        }
    }

    /**
     * Mapping for restore: none, the tool's data is not backed up.
     *
     * @return false
     */
    public static function get_objectid_mapping() {
        return false;
    }

    /**
     * Mapping of other for restore: none.
     *
     * @return false
     */
    public static function get_other_mapping() {
        return false;
    }
}
