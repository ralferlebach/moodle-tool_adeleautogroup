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
 * The site overview (L12): which courses use the tool, how they are configured, the last run.
 * Counts only - no names of people.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_adeleautogroup_overview');
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$total = $DB->count_records('tool_adeleautogroup_course');
$records = $DB->get_records_sql(
    "SELECT ac.*, c.fullname, c.shortname,
            (SELECT COUNT(1) FROM {tool_adeleautogroup_rule} r WHERE r.courseid = ac.courseid) AS rules,
            (SELECT COUNT(1) FROM {tool_adeleautogroup_target} t WHERE t.courseid = ac.courseid) AS targets,
            (SELECT COUNT(1) FROM {tool_adeleautogroup_target} t
              WHERE t.courseid = ac.courseid AND t.status <> 'ok') AS blockedtargets,
            (SELECT COUNT(1) FROM {tool_adeleautogroup_member} m
              WHERE m.courseid = ac.courseid AND m.status = 'excluded') AS exceptions
       FROM {tool_adeleautogroup_course} ac
       JOIN {course} c ON c.id = ac.courseid
   ORDER BY ac.enabled DESC, c.fullname, ac.id",
    [],
    $page * $perpage,
    $perpage
);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('overview', 'tool_adeleautogroup'));
echo html_writer::tag('p', get_string('overview_intro', 'tool_adeleautogroup'));
if (!$records) {
    echo $OUTPUT->notification(get_string('overview_none', 'tool_adeleautogroup'), 'info');
} else {
    $table = new html_table();
    $table->head = [get_string('course'), get_string('status'), get_string('roles', 'tool_adeleautogroup'),
        get_string('rules', 'tool_adeleautogroup'), get_string('targets', 'tool_adeleautogroup'),
        get_string('count_blocked', 'tool_adeleautogroup'), get_string('exceptions', 'tool_adeleautogroup'),
        get_string('lastrun', 'tool_adeleautogroup')];
    $table->attributes['data-testid'] = 'adeleautogroup-overview';
    foreach ($records as $record) {
        $last = $DB->get_records(
            'tool_adeleautogroup_run',
            ['courseid' => $record->courseid],
            'timestart DESC, id DESC',
            'id, status, timestart',
            0,
            1
        );
        $last = reset($last);
        $roles = [];
        if ((int) $record->targetrole) {
            $roles[] = get_string('role_target', 'tool_adeleautogroup');
        }
        if ((int) $record->hostrole) {
            $roles[] = get_string('role_host', 'tool_adeleautogroup');
        }
        $table->data[] = [
            html_writer::link(
                new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $record->courseid]),
                format_string($record->fullname)
            ),
            (int) $record->enabled ? get_string('active', 'tool_adeleautogroup') : get_string('inactive', 'tool_adeleautogroup'),
            implode(', ', $roles),
            (int) $record->rules,
            (int) $record->targets,
            (int) $record->blockedtargets,
            (int) $record->exceptions,
            $last ? userdate($last->timestart) . ' (' . s($last->status) . ')' : '-',
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url('/admin/tool/adeleautogroup/overview.php'));
}
echo $OUTPUT->footer();
