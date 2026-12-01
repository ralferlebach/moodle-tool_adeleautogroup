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
 * Inventory, read only: groups the tool created whose name contains the name of a host course
 * that is hidden now (the course or its category). Up to build 2026112800 a group name used the
 * host's name whatever its visibility (audit 01.12.2026, AG-05). The script changes nothing; the
 * groups found can be renamed by hand - a renamed group stays the target's group (L03).
 *
 * Output: one line per finding, tab separated: courseid, groupid, mapkey, hostid, group name.
 * Exit code 0 without findings, 2 with findings.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['courseid' => 0, 'help' => false], ['c' => 'courseid', 'h' => 'help']);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}
if ($options['help']) {
    echo "List groups created by ADELE AutoGroup whose name contains the name of a hidden host course.
Read only.

Options:
-c, --courseid=ID   Only this course (default: all courses).
-h, --help          This help.
";
    exit(0);
}

$params = ['origin' => 'created'];
$where = 't.origin = :origin AND t.groupid > 0';
if ($options['courseid']) {
    $where .= ' AND t.courseid = :courseid';
    $params['courseid'] = (int) $options['courseid'];
}
$rs = $DB->get_recordset_sql(
    "SELECT t.id, t.courseid, t.groupid, t.mapkey, t.hostid, g.name AS groupname,
            c.fullname, c.shortname, c.visible, cc.visible AS catvisible
       FROM {tool_adeleautogroup_target} t
       JOIN {groups} g ON g.id = t.groupid
       JOIN {course} c ON c.id = t.hostid
       LEFT JOIN {course_categories} cc ON cc.id = c.category
      WHERE {$where} AND t.hostid > 0
   ORDER BY t.courseid, t.id",
    $params
);
$found = 0;
foreach ($rs as $row) {
    if ((int) $row->visible === 1 && (int) $row->catvisible === 1) {
        continue;
    }
    $needles = array_filter(array_unique([
        trim($row->fullname),
        trim(format_string($row->fullname, true, ['context' => context_system::instance()])),
        trim($row->shortname),
    ]), fn($s) => $s !== '');
    foreach ($needles as $needle) {
        if (core_text::strpos(core_text::strtolower($row->groupname), core_text::strtolower($needle)) !== false) {
            cli_writeln(implode("\t", [$row->courseid, $row->groupid, $row->mapkey, $row->hostid, $row->groupname]));
            $found++;
            break;
        }
    }
}
$rs->close();
if (!$found) {
    cli_writeln(get_string('auditnames_none', 'tool_adeleautogroup'));
}
exit($found ? 2 : 0);
