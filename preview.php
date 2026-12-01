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
 * The preview (L08): the same reconciliation code with apply = false - nothing is written. Before
 * an activation, it is the confirmation page (D10).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_adeleautogroup\local\actions;
use tool_adeleautogroup\local\adele_adapter;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\labels;
use tool_adeleautogroup\local\reconciler;

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/user/lib.php');

$courseid = required_param('courseid', PARAM_INT);
$activate = optional_param('activate', 0, PARAM_BOOL);
$page = optional_param('page', 0, PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/adeleautogroup:manage', $context);
require_capability('moodle/course:managegroups', $context);

$url = new moodle_url('/admin/tool/adeleautogroup/preview.php', ['courseid' => $courseid, 'activate' => (int) $activate]);
$back = new moodle_url('/admin/tool/adeleautogroup/index.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('preview', 'tool_adeleautogroup'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// The revision the preview is made for, read before computing it: the confirmation below can only
// activate this very configuration; any change since raises the revision and the activation is
// refused (D07, D10).
$revision = (int) course_config::get_or_default($courseid)->revision;
$adapter = new adele_adapter();
$result = (new reconciler($adapter))->run($courseid, 'preview', false);
$configerror = '';
try {
    actions::assert_configured($courseid, $adapter);
} catch (moodle_exception $e) {
    $configerror = $e->getMessage();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('preview', 'tool_adeleautogroup'));
echo html_writer::tag('p', get_string('preview_intro', 'tool_adeleautogroup'));

$summary = new html_table();
$summary->attributes['data-testid'] = 'adeleautogroup-preview-counts';
foreach (['created', 'added', 'removed', 'excluded', 'skipped', 'blocked'] as $key) {
    $summary->data[] = [get_string('count_' . $key, 'tool_adeleautogroup'),
        html_writer::span((int) $result->counts[$key], '', ['data-count' => $key])];
}
echo html_writer::table($summary);

// Targets: what would be created, linked or is blocked.
if ($result->targets) {
    $table = new html_table();
    $table->head = [get_string('target', 'tool_adeleautogroup'), get_string('group'),
        get_string('targetstatus', 'tool_adeleautogroup')];
    $table->attributes['data-testid'] = 'adeleautogroup-preview-targets';
    $names = $result->pathnames;
    foreach ($result->targets as $mapkey => $target) {
        $table->data[] = [
            labels::target($mapkey, $names),
            s($target->name),
            get_string('previewstate_' . $target->state, 'tool_adeleautogroup'),
        ];
    }
    echo html_writer::table($table);
}

// Entries, paged.
$perpage = 50;
$total = count($result->entries);
if ($total) {
    $slice = array_slice($result->entries, $page * $perpage, $perpage);
    $users = user_get_users_by_id(array_unique(array_map(fn($e) => (int) $e->userid, $slice)));
    $table = new html_table();
    $table->head = [get_string('fullname'), get_string('target', 'tool_adeleautogroup'), get_string('action')];
    $table->attributes['data-testid'] = 'adeleautogroup-preview-entries';
    $viewfull = has_capability('moodle/site:viewfullnames', $context);
    foreach ($slice as $entry) {
        $user = $users[(int) $entry->userid] ?? null;
        $table->data[] = [
            $user ? fullname($user, $viewfull) : (int) $entry->userid,
            s($result->targets[$entry->mapkey]->name ?: $entry->mapkey),
            get_string('count_' . $entry->action, 'tool_adeleautogroup'),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
} else {
    echo $OUTPUT->notification(get_string('preview_nothing', 'tool_adeleautogroup'), 'info');
}

if ($activate && $configerror !== '') {
    echo $OUTPUT->notification($configerror, 'error');
    echo $OUTPUT->single_button($back, get_string('back'), 'get');
} else if ($activate) {
    echo $OUTPUT->confirm(
        get_string('activate_confirm', 'tool_adeleautogroup'),
        new single_button(
            new moodle_url('/admin/tool/adeleautogroup/action.php', ['courseid' => $courseid,
            'action' => 'activate', 'confirm' => 1, 'revision' => $revision, 'sesskey' => sesskey()]),
            get_string('continue'),
            'post',
            single_button::BUTTON_PRIMARY
        ),
        new single_button($back, get_string('cancel'), 'get')
    );
} else {
    echo $OUTPUT->single_button($back, get_string('back'), 'get');
}
echo $OUTPUT->footer();
