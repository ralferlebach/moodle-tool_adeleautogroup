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
 * Data migrations of upgrade steps.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class migration {
    /**
     * 2026120101 (re-audit 01.12.2026):
     * - Sources stored so far are marked as legacy: up to 2026120100 every current source was
     *   stored, so whether one ever qualified is unknown. They keep carrying their phase (E1);
     *   the course page shows them and offers an explicit review (reconciler::review_legacy()).
     * - Ownership moves to the identity of the membership row (gmid). A record takes the row it
     *   points to only where the previous rule held exactly - the tool's marker, the record's id,
     *   the record's group and person, added no earlier than the record - and only for managed
     *   and ended records (the tool believed the row to be its own). Every other marked row stays
     *   foreign for good.
     * - Holds are bound to the person's ADELE enrolments in the course at this moment.
     *
     * @return void
     */
    public static function to_2026120101(): void {
        global $DB;
        $DB->set_field('tool_adeleautogroup_source', 'legacy', 1);

        $rs = $DB->get_recordset_sql(
            "SELECT m.id, gm.id AS gmid
               FROM {tool_adeleautogroup_member} m
               JOIN {groups_members} gm ON gm.groupid = m.groupid AND gm.userid = m.userid
              WHERE m.status IN ('managed', 'ended') AND gm.component = :component AND gm.itemid = m.id
                AND gm.timeadded >= m.timecreated",
            ['component' => reconciler::COMPONENT]
        );
        foreach ($rs as $row) {
            $DB->set_field('tool_adeleautogroup_member', 'gmid', $row->gmid, ['id' => $row->id]);
        }
        $rs->close();

        $holds = $DB->get_records('tool_adeleautogroup_hold');
        $bycourse = [];
        foreach ($holds as $hold) {
            $bycourse[(int) $hold->courseid][(int) $hold->userid] = $hold;
        }
        $adapter = new adele_adapter();
        foreach ($bycourse as $courseid => $holdsofcourse) {
            $ueids = $adapter->adele_ueids($courseid, array_keys($holdsofcourse));
            foreach ($holdsofcourse as $userid => $hold) {
                $DB->set_field('tool_adeleautogroup_hold', 'ueids', implode(',', $ueids[$userid] ?? []), ['id' => $hold->id]);
            }
        }
    }
}
