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
 * Upgrade steps for tool_adeleautogroup.
 *
 * Ship this file from the start: Moodle calls the function on every version bump, and the
 * validation of the Moodle plugins directory rejects a plugin without it.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the tool_adeleautogroup plugin.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_tool_adeleautogroup_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120100) {
        // Audit 01.12.2026: runs count the people whose change was rolled back (AG-03), and a
        // privacy deletion leaves a hold instead of letting the next run start over (AG-05).
        $table = new xmldb_table('tool_adeleautogroup_run');
        $field = new xmldb_field('errors', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'blocked');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('tool_adeleautogroup_hold');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('courseid-userid', XMLDB_INDEX_UNIQUE, ['courseid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120100, 'tool', 'adeleautogroup');
    }

    // Add steps as "if ($oldversion < <version>) { ... upgrade_plugin_savepoint(...); }".
    //
    // Never declare DEFAULT="" on a CHAR NOT NULL column: XMLDB emits a debugging message for it,
    // and moodle-plugin-ci treats any debugging message during PHPUnit initialisation as a failure.
    if ($oldversion < 2026120101) {
        // Re-audit 01.12.2026, AG-03/AG-05: ownership by the identity of the membership row the tool
        // added (gmid); sources of unknown history marked (E1); a hold bound to the enrolments it
        // was made for (ueids).
        $table = new xmldb_table('tool_adeleautogroup_member');
        $field = new xmldb_field('gmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'phase');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('tool_adeleautogroup_source');
        $field = new xmldb_field('legacy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'hostid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('tool_adeleautogroup_hold');
        $field = new xmldb_field('ueids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'userid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        \tool_adeleautogroup\local\migration::to_2026120101();
        upgrade_plugin_savepoint(true, 2026120101, 'tool', 'adeleautogroup');
    }

    if ($oldversion < 2026120200) {
        // Re-audit 2026120101, N02: marked rows of unprovable origin are not taken over (UNCLEAR);
        // identities the first version of the 2026120101 step adopted are checked again.
        \tool_adeleautogroup\local\migration::to_2026120200();
        upgrade_plugin_savepoint(true, 2026120200, 'tool', 'adeleautogroup');
    }

    return true;
}
