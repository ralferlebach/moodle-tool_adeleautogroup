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

namespace tool_adeleautogroup\local;

/**
 * The structure around one group course: Z -> LP -> H, discovered from the paths themselves, not
 * from enrolments, so a node nobody is enrolled in yet is not invisible (T01).
 *
 * As target course: every learning path that has the course as a node course, each with every
 * host course embedding it. As host course: every learning path embedded in the course. Several
 * nodes of one path with the course, several activities of one path in a host: one entry.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class structure {
    /** @var int The group course. */
    public $courseid;

    /** @var array Target role: lpid => int[] host course ids. */
    public $targetpaths = [];

    /** @var int[] Host role: learning paths embedded in the course. */
    public $hostpaths = [];

    /** @var string[] lpid => name, for every path above. */
    public $pathnames = [];

    /** @var bool[] The roles switched on: target, host. */
    public $roles = ['target' => false, 'host' => false];

    /**
     * Discover the structure of a course for the roles it has.
     *
     * @param int $courseid The group course.
     * @param \stdClass $config Its configuration (course_config::get_or_default()).
     * @param adele_adapter $adapter The read facade.
     * @return self
     */
    public static function discover(int $courseid, \stdClass $config, adele_adapter $adapter): self {
        $structure = new self();
        $structure->courseid = $courseid;
        $structure->roles = ['target' => (int) $config->targetrole === 1, 'host' => (int) $config->hostrole === 1];
        if ((int) $config->targetrole === 1) {
            foreach ($adapter->paths_with_node_course($courseid) as $lpid) {
                $structure->targetpaths[$lpid] = $adapter->hosts_of_path($lpid);
            }
        }
        if ((int) $config->hostrole === 1) {
            $structure->hostpaths = $adapter->paths_embedded_in($courseid);
        }
        $structure->pathnames = $adapter->path_names(array_merge(array_keys($structure->targetpaths), $structure->hostpaths));
        return $structure;
    }

    /**
     * Every host course of the target role, deduplicated.
     *
     * @return int[]
     */
    public function hosts(): array {
        $hosts = [];
        foreach ($this->targetpaths as $hostids) {
            foreach ($hostids as $hostid) {
                $hosts[$hostid] = $hostid;
            }
        }
        ksort($hosts);
        return array_values($hosts);
    }

    /**
     * Whether the pair (learning path, host) exists in the target role.
     *
     * @param int $lpid The path.
     * @param int $hostid The host course.
     * @return bool
     */
    public function has_pair(int $lpid, int $hostid): bool {
        return isset($this->targetpaths[$lpid]) && in_array($hostid, $this->targetpaths[$lpid], true);
    }

    /**
     * Remember the structure for routing events to this course (table tool_adeleautogroup_struct).
     *
     * @return void
     */
    public function save_routes(): void {
        global $DB;
        $rows = [];
        foreach ($this->targetpaths as $lpid => $hostids) {
            $rows[] = ['courseid' => $this->courseid, 'lpid' => $lpid, 'hostid' => 0, 'role' => 'target'];
            foreach ($hostids as $hostid) {
                $rows[] = ['courseid' => $this->courseid, 'lpid' => $lpid, 'hostid' => $hostid, 'role' => 'target'];
            }
        }
        foreach ($this->hostpaths as $lpid) {
            $rows[] = ['courseid' => $this->courseid, 'lpid' => $lpid, 'hostid' => 0, 'role' => 'host'];
        }
        // Unchanged routes are not written again: a run with nothing to do writes nothing (T18).
        $key = fn($r) => "{$r['role']}:{$r['lpid']}:{$r['hostid']}";
        $current = array_map(fn($r) => $key((array) $r), $DB->get_records(
            'tool_adeleautogroup_struct',
            ['courseid' => $this->courseid],
            '',
            'id, lpid, hostid, role'
        ));
        $wanted = array_map($key, $rows);
        sort($current);
        sort($wanted);
        if ($current === $wanted) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('tool_adeleautogroup_struct', ['courseid' => $this->courseid]);
        if ($rows) {
            $DB->insert_records('tool_adeleautogroup_struct', $rows);
        }
        $transaction->allow_commit();
    }
}
