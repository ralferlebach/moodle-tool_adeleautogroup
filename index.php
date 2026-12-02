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
 * The course page: status, structure, rules, target groups, exceptions and the last runs (L07).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_adeleautogroup\local\adapter_unavailable;
use tool_adeleautogroup\local\adele_adapter;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\labels;
use tool_adeleautogroup\local\reconciler;
use tool_adeleautogroup\local\rules;
use tool_adeleautogroup\local\structure;
use tool_adeleautogroup\local\targets;

require(__DIR__ . '/../../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:view', $context);
$canmanage = has_all_capabilities(['tool/adeleautogroup:manage', 'moodle/course:managegroups'], $context);

$url = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('coursepage', 'tool_adeleautogroup'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$config = course_config::get_or_default($courseid);
$adapter = new adele_adapter();
$structure = null;
$adaptererror = '';
try {
    $adapter->assert_available();
    $structure = structure::discover($courseid, $config, $adapter);
} catch (adapter_unavailable $e) {
    $adaptererror = $e->a;
}
$action = fn(string $name, array $params = []) => new moodle_url(
    '/admin/tool/adeleautogroup/action.php',
    ['courseid' => $courseid, 'action' => $name] + $params
);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursepage', 'tool_adeleautogroup'));
echo html_writer::tag('p', get_string('coursepage_intro', 'tool_adeleautogroup'));

if ($adaptererror !== '') {
    echo $OUTPUT->notification(get_string('adapterunavailable', 'tool_adeleautogroup', s($adaptererror)), 'error');
}

// Status.
echo $OUTPUT->heading(get_string('status', 'tool_adeleautogroup'), 3);
$active = (int) $config->enabled === 1;
echo html_writer::tag('p', $active
    ? $OUTPUT->pix_icon('i/checked', '') . ' ' . get_string('status_active', 'tool_adeleautogroup', userdate($config->timeenabled))
    : get_string('status_inactive', 'tool_adeleautogroup'), ['data-testid' => 'adeleautogroup-status',
        'data-active' => $active ? '1' : '0']);
$rolesline = [];
if ((int) $config->targetrole === 1) {
    $rolesline[] = get_string('role_target', 'tool_adeleautogroup');
}
if ((int) $config->hostrole === 1) {
    $rolesline[] = get_string('role_host', 'tool_adeleautogroup');
}
echo html_writer::tag('p', get_string('roles', 'tool_adeleautogroup') . ': ' . ($rolesline ? implode(', ', $rolesline)
    : get_string('none')));
if ($canmanage) {
    $buttons = [];
    if ($active) {
        $buttons[] = $OUTPUT->single_button($action('deactivate'), get_string('deactivate', 'tool_adeleautogroup'));
        $buttons[] = $OUTPUT->single_button($action('runnow'), get_string('runnow', 'tool_adeleautogroup'));
    } else {
        $buttons[] = $OUTPUT->single_button(
            new moodle_url(
                '/admin/tool/adeleautogroup/preview.php',
                ['courseid' => $courseid, 'activate' => 1]
            ),
            get_string('activate', 'tool_adeleautogroup'),
            'get',
            ['type' => single_button::BUTTON_PRIMARY]
        );
    }
    $buttons[] = $OUTPUT->single_button(
        new moodle_url('/admin/tool/adeleautogroup/preview.php', ['courseid' => $courseid]),
        get_string('preview', 'tool_adeleautogroup'),
        'get'
    );
    $buttons[] = $OUTPUT->single_button($action('toggletargetrole'), get_string((int) $config->targetrole === 1
        ? 'targetrole_off' : 'targetrole_on', 'tool_adeleautogroup'));
    $buttons[] = $OUTPUT->single_button($action('togglehostrole'), get_string((int) $config->hostrole === 1
        ? 'hostrole_off' : 'hostrole_on', 'tool_adeleautogroup'));
    echo html_writer::div(implode(' ', $buttons), 'd-flex flex-wrap gap-2 mb-3');
}

// Structure.
if ($structure) {
    echo $OUTPUT->heading(get_string('structure', 'tool_adeleautogroup'), 3);
    $table = new html_table();
    $table->head = [get_string('learningpath', 'tool_adeleautogroup'), get_string('role', 'tool_adeleautogroup'),
        get_string('hostcourses', 'tool_adeleautogroup')];
    $table->attributes['data-testid'] = 'adeleautogroup-structure';
    foreach ($structure->targetpaths as $lpid => $hostids) {
        $table->data[] = [labels::path($lpid, $structure->pathnames), get_string('role_target', 'tool_adeleautogroup'),
            $hostids ? implode('<br>', array_map([labels::class, 'host'], $hostids)) : get_string('none')];
    }
    foreach ($structure->hostpaths as $lpid) {
        $table->data[] = [labels::path($lpid, $structure->pathnames), get_string('role_host', 'tool_adeleautogroup'), '-'];
    }
    echo $table->data ? html_writer::table($table)
        : $OUTPUT->notification(get_string('nostructure', 'tool_adeleautogroup'), 'info');
}

// Rules.
echo $OUTPUT->heading(get_string('rules', 'tool_adeleautogroup'), 3);
$allrules = rules::get_rules($courseid);
if ($allrules) {
    $table = new html_table();
    $table->head = [get_string('rule_role', 'tool_adeleautogroup'), get_string('rule_mode', 'tool_adeleautogroup'),
        get_string('rule_scope', 'tool_adeleautogroup'), get_string('rule_removepolicy', 'tool_adeleautogroup'),
        get_string('rule_enabled', 'tool_adeleautogroup'), get_string('actions')];
    $table->attributes['data-testid'] = 'adeleautogroup-rules';
    $names = $structure ? $structure->pathnames : [];
    foreach ($allrules as $rule) {
        if ($rule->mode === 'existing') {
            $group = groups_get_group((int) $rule->groupid);
            $scope = [get_string('rule_group', 'tool_adeleautogroup') . ': ' . ($group ? format_string($group->name)
                : get_string('missinggroup', 'tool_adeleautogroup'))];
            if ($rule->lpid) {
                $scope[] = labels::path((int) $rule->lpid, $names);
            }
            if ($rule->hostid) {
                $scope[] = labels::host((int) $rule->hostid);
            }
        } else {
            $scope = [];
            foreach ($rule->lpfilter as $id) {
                $scope[] = labels::path($id, $names);
            }
            foreach ($rule->hostfilter as $id) {
                $scope[] = labels::host($id);
            }
            if (!$scope) {
                $scope[] = get_string('filter_all', 'tool_adeleautogroup');
            }
            if ((int) $rule->groupingid) {
                $grouping = groups_get_grouping((int) $rule->groupingid);
                $scope[] = $grouping && (int) $grouping->courseid === $courseid
                    ? get_string('rule_grouping', 'tool_adeleautogroup') . ': ' . format_string($grouping->name)
                    : html_writer::span(
                        get_string('rule_groupingmissing', 'tool_adeleautogroup'),
                        'badge bg-danger text-white',
                        ['data-testid' => 'adeleautogroup-groupingmissing']
                    );
            }
        }
        $links = [];
        if ($canmanage) {
            $links[] = html_writer::link(new moodle_url(
                '/admin/tool/adeleautogroup/rule.php',
                ['courseid' => $courseid, 'id' => $rule->id]
            ), get_string('edit'));
            $links[] = $OUTPUT->single_button(
                $action('togglerule', ['ruleid' => $rule->id]),
                get_string($rule->enabled ? 'disable' : 'enable')
            );
            $links[] = $OUTPUT->single_button($action('deleterule', ['ruleid' => $rule->id]), get_string('delete'));
        }
        $table->data[] = [
            get_string('role_' . $rule->role, 'tool_adeleautogroup'),
            get_string('mode_' . $rule->mode, 'tool_adeleautogroup'),
            implode('<br>', $scope),
            $rule->removepolicy ? get_string('yes') : get_string('no'),
            $rule->enabled ? get_string('yes') : get_string('no'),
            implode(' ', $links),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('norules', 'tool_adeleautogroup'), 'info');
}
if ($canmanage && $structure) {
    echo $OUTPUT->single_button(
        new moodle_url('/admin/tool/adeleautogroup/rule.php', ['courseid' => $courseid]),
        get_string('addrule', 'tool_adeleautogroup'),
        'get'
    );
}

// Target groups.
$alltargets = targets::get_all($courseid);
if ($alltargets) {
    echo $OUTPUT->heading(get_string('targets', 'tool_adeleautogroup'), 3);
    $counts = $DB->get_records_sql(
        "SELECT " . $DB->sql_concat('targetid', "':'", 'status') . " AS k, targetid, status, COUNT(1) AS n
           FROM {tool_adeleautogroup_member} WHERE courseid = ? GROUP BY targetid, status",
        [$courseid]
    );
    $table = new html_table();
    $table->head = [get_string('target', 'tool_adeleautogroup'), get_string('group'),
        get_string('targetstatus', 'tool_adeleautogroup'),
        get_string('members_managed', 'tool_adeleautogroup'), get_string('members_foreign', 'tool_adeleautogroup'),
        get_string('members_excluded', 'tool_adeleautogroup'), get_string('actions')];
    $table->attributes['data-testid'] = 'adeleautogroup-targets';
    foreach ($alltargets as $target) {
        $group = $target->groupid ? groups_get_group((int) $target->groupid) : null;
        $n = fn($status) => (int) ($counts[$target->id . ':' . $status]->n ?? 0);
        $links = [];
        if ($canmanage && $target->status !== targets::OK) {
            $links[] = html_writer::link(new moodle_url(
                '/admin/tool/adeleautogroup/repair.php',
                ['courseid' => $courseid, 'targetid' => $target->id]
            ), get_string('repair', 'tool_adeleautogroup'));
        }
        $table->data[] = [
            html_writer::span(
                labels::target($target->mapkey, $structure ? $structure->pathnames : []),
                '',
                ['data-targetid' => $target->id, 'data-status' => $target->status]
            ),
            $group ? html_writer::link(new moodle_url('/group/members.php', ['group' => $group->id]), format_string($group->name))
                : '-',
            get_string('targetstatus_' . $target->status, 'tool_adeleautogroup'),
            $n(reconciler::MANAGED), $n(reconciler::FOREIGN), $n(reconciler::EXCLUDED),
            implode(' ', $links),
        ];
    }
    echo html_writer::table($table);
}

// Phases carried by sources of unknown history (stored before 2026120101, E1).
$legacy = (int) $DB->count_records_sql(
    "SELECT COUNT(DISTINCT m.id) FROM {tool_adeleautogroup_source} s
       JOIN {tool_adeleautogroup_member} m ON m.id = s.memberid
      WHERE m.courseid = :courseid AND s.legacy = 1 AND m.status <> :ended",
    ['courseid' => $courseid, 'ended' => reconciler::ENDED]
);
if ($legacy) {
    echo html_writer::div(
        $OUTPUT->notification(get_string('legacy_notice', 'tool_adeleautogroup', $legacy), 'warning', false)
            . $OUTPUT->single_button(
                new moodle_url('/admin/tool/adeleautogroup/action.php', ['courseid' => $courseid,
                'action' => 'reviewlegacy', 'sesskey' => sesskey()]),
                get_string('reviewlegacy', 'tool_adeleautogroup'),
                'post'
            ),
        '',
        ['data-testid' => 'adeleautogroup-legacy', 'data-count' => $legacy]
    );
}

// Marked memberships whose origin could not be proven at an upgrade (re-audit 2026120101, N02).
$unclear = $DB->count_records_select(
    'tool_adeleautogroup_member',
    'courseid = :courseid AND gmid = :unclear AND status <> :ended',
    ['courseid' => $courseid, 'unclear' => \tool_adeleautogroup\local\migration::UNCLEAR, 'ended' => reconciler::ENDED]
);
if ($unclear) {
    echo html_writer::div(
        $OUTPUT->notification(get_string('unclear_notice', 'tool_adeleautogroup', $unclear), 'info', false),
        '',
        ['data-testid' => 'adeleautogroup-unclear', 'data-count' => $unclear]
    );
}

// Exceptions.
$perpage = 50;
$excludedcount = $DB->count_records('tool_adeleautogroup_member', ['courseid' => $courseid, 'status' => reconciler::EXCLUDED]);
if ($excludedcount) {
    echo $OUTPUT->heading(get_string('exceptions', 'tool_adeleautogroup'), 3);
    echo html_writer::tag('p', get_string('exceptions_intro', 'tool_adeleautogroup'));
    $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $records = $DB->get_records_sql(
        "SELECT m.id, m.userid, m.groupid, m.phase, m.timemodified, {$userfields}
           FROM {tool_adeleautogroup_member} m
           JOIN {user} u ON u.id = m.userid
          WHERE m.courseid = :courseid AND m.status = :excluded
       ORDER BY u.lastname, u.firstname, m.id",
        ['courseid' => $courseid, 'excluded' => reconciler::EXCLUDED],
        $page * $perpage,
        $perpage
    );
    $table = new html_table();
    $table->head = [get_string('fullname'), get_string('group'), get_string('since', 'tool_adeleautogroup'), get_string('actions')];
    $table->attributes['data-testid'] = 'adeleautogroup-exceptions';
    foreach ($records as $record) {
        $group = groups_get_group((int) $record->groupid);
        $table->data[] = [
            fullname($record, has_capability('moodle/site:viewfullnames', $context)),
            $group ? format_string($group->name) : '-',
            userdate($record->timemodified),
            $canmanage ? $OUTPUT->single_button(
                $action('resetexception', ['memberid' => $record->id]),
                get_string('resetexception', 'tool_adeleautogroup')
            ) : '',
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($excludedcount, $page, $perpage, $url);
}

// Runs.
$runs = $DB->get_records('tool_adeleautogroup_run', ['courseid' => $courseid], 'timestart DESC, id DESC', '*', 0, 10);
if ($runs) {
    echo $OUTPUT->heading(get_string('runs', 'tool_adeleautogroup'), 3);
    $table = new html_table();
    $table->head = [get_string('time'), get_string('run_origin', 'tool_adeleautogroup'), get_string('status'),
        get_string('count_created', 'tool_adeleautogroup'), get_string('count_added', 'tool_adeleautogroup'),
        get_string('count_removed', 'tool_adeleautogroup'), get_string('count_excluded', 'tool_adeleautogroup'),
        get_string('count_blocked', 'tool_adeleautogroup'), get_string('count_errors', 'tool_adeleautogroup')];
    $table->id = 'adeleautogroup-runs';
    $table->attributes['data-testid'] = 'adeleautogroup-runs';
    foreach ($runs as $run) {
        $status = s($run->status) . ($run->message ? ': ' . s($run->message) : '');
        $table->data[] = [userdate($run->timestart), s($run->origin), $status,
            $run->created, $run->added, $run->removed, $run->excluded, $run->blocked, $run->errors];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
