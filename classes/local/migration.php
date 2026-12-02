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
    /** gmid of a marked row whose origin could not be proven at an upgrade: treated as foreign. */
    const UNCLEAR = -1;

    /**
     * 2026120101 (re-audit 01.12.2026):
     * - Sources stored so far are marked as legacy: up to 2026120100 every current source was
     *   stored, so whether one ever qualified is unknown. They keep carrying their phase (E1);
     *   the course page shows them and offers an explicit review (reconciler::review_legacy()).
     * - Ownership moves to the identity of the membership row (gmid): see adopt_proven().
     * - Holds are bound to the person's ADELE enrolments in the course at this moment.
     *
     * @return void
     */
    public static function to_2026120101(): void {
        global $DB;
        $DB->set_field('tool_adeleautogroup_source', 'legacy', 1);
        self::adopt_proven();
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

    /**
     * 2026120200 (re-audit 2026120101, N02): sites that already ran the first version of the
     * 2026120101 step took over marked rows added in the same second as their record. Every
     * identity whose row is not younger than that step is checked again with the proof of
     * adopt_proven(); one that does not hold becomes UNCLEAR. Rows added after the step carry the
     * identity the tool stored when it added them and are not touched.
     *
     * @return void
     */
    public static function to_2026120200(): void {
        global $DB;
        $step = $DB->get_field_sql(
            "SELECT MAX(timemodified) FROM {upgrade_log}
              WHERE plugin = :plugin AND version = :version AND info = :info",
            ['plugin' => 'tool_adeleautogroup', 'version' => '2026120101', 'info' => 'Upgrade savepoint reached']
        );
        if (!$step) {
            return;
        }
        [$proof, $params] = self::proof();
        // Read first, then update: MySQL/MariaDB refuse a subquery on the table being updated.
        $ids = $DB->get_fieldset_sql(
            "SELECT m.id FROM {tool_adeleautogroup_member} m
               JOIN {groups_members} gm ON gm.id = m.gmid
              WHERE m.gmid > 0 AND gm.timeadded <= :step AND NOT ($proof)",
            ['step' => (int) $step] + $params
        );
        foreach (array_chunk($ids, 1000) as $chunk) {
            [$in, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $DB->set_field_select('tool_adeleautogroup_member', 'gmid', self::UNCLEAR, "id $in", $inparams);
            self::mark_foreign("id $in", $inparams);
        }
    }

    /**
     * An unclear row is foreign from the upgrade on, not only after the next run: a managed record
     * whose row could not be proven becomes foreign (an ended one stays ended), so the ledger, the
     * course page and every report agree with what the automation does with it (never remove it).
     *
     * @param string $select Selects the member records just set to UNCLEAR.
     * @param array $params Its params.
     * @return void
     */
    private static function mark_foreign(string $select, array $params): void {
        global $DB;
        $DB->execute(
            "UPDATE {tool_adeleautogroup_member} SET status = :foreign, timemodified = :now
              WHERE status = :managed AND gmid = :unclear AND $select",
            [
                'foreign' => reconciler::FOREIGN,
                'now' => time(),
                'managed' => reconciler::MANAGED,
                'unclear' => self::UNCLEAR,
            ] + $params
        );
    }

    /**
     * Take over the marked rows whose origin is proven, for managed and ended records (the ones
     * the tool believed to be its own). Proof - besides the tool's marker, the record's id as
     * itemid and the record's group and person:
     * - the row was added after the record was created (strictly: a row of an earlier
     *   installation is older than every record of this one), or
     * - the row was added after this installation of the tool started (strictly: every row of an
     *   earlier installation is older; the time comes from Moodle's upgrade log).
     * A marked row added in the same second as both is not taken over: it becomes UNCLEAR, a
     * managed record of it becomes foreign (never removed by the automation) and the course page
     * names it. Ids are
     * not reused within one installation (PostgreSQL sequences, persistent InnoDB auto-increment).
     *
     * @return void
     */
    public static function adopt_proven(): void {
        global $DB;
        [$proof, $params] = self::proof();
        $base = "FROM {tool_adeleautogroup_member} m
                 JOIN {groups_members} gm ON gm.groupid = m.groupid AND gm.userid = m.userid
                WHERE m.status IN ('managed', 'ended') AND gm.component = :component AND gm.itemid = m.id
                  AND m.gmid = 0";
        $params['component'] = reconciler::COMPONENT;
        $rs = $DB->get_recordset_sql(
            "SELECT m.id, gm.id AS gmid, CASE WHEN $proof THEN 1 ELSE 0 END AS proven $base",
            $params
        );
        $unclear = [];
        foreach ($rs as $row) {
            $DB->set_field(
                'tool_adeleautogroup_member',
                'gmid',
                $row->proven ? (int) $row->gmid : self::UNCLEAR,
                ['id' => $row->id]
            );
            if (!$row->proven) {
                $unclear[] = (int) $row->id;
            }
        }
        $rs->close();
        foreach (array_chunk($unclear, 1000) as $chunk) {
            [$in, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            self::mark_foreign("id $in", $inparams);
        }
    }

    /**
     * The SQL condition that proves a marked row (gm) belongs to a record (m), with its params.
     *
     * @return array [string sql, array params]
     */
    private static function proof(): array {
        global $DB;
        $installed = (int) $DB->get_field_sql(
            "SELECT MAX(timemodified) FROM {upgrade_log} WHERE plugin = :plugin AND info = :info",
            ['plugin' => 'tool_adeleautogroup', 'info' => 'Starting plugin installation']
        );
        // Without a known installation time only the first proof is used.
        return ['(gm.timeadded > m.timecreated OR gm.timeadded > :installed)',
            ['installed' => $installed ?: PHP_INT_MAX >> 1]];
    }
}
