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
 * The manual evidence M01-M08 of the audit of 01.12.2026 as automated scenarios (see lib.php).
 *
 *   ADELEAUTOGROUP_INTEGRATION=writes-test-data AG_DRIVER=pgsql AG_DATABASE=moodle \
 *   AG_CONNECTION="..." php scenario.php --scenario=M01 --out=/path/to/evidence
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/lib.php');

use tool_adeleautogroup\integration\scenario;
use tool_adeleautogroup\local\actions;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\labels;
use tool_adeleautogroup\local\rules;

/** @var string[] What the tool writes in a course. */
const TOOL_STATE = ['GROUP', 'GROUPING', 'GROUPING_LINK', 'CORE_MEMBER', 'LEDGER', 'SOURCE', 'TARGET', 'RUN'];

[$options] = cli_get_params(['scenario' => '', 'out' => '', 'help' => false], ['h' => 'help']);
if ($options['help'] || !$options['scenario'] || !$options['out']) {
    cli_writeln('Usage: php scenario.php --scenario=M01..M08 --out=DIR');
    exit(2);
}
$name = strtoupper($options['scenario']);
$function = 'scenario_' . strtolower($name);
if (!function_exists($function)) {
    cli_error("Unknown scenario {$name}");
}
$s = new scenario($name, $options['out']);
try {
    $function($s);
} catch (\Throwable $e) {
    $s->check(false, 'exception: ' . get_class($e) . ': ' . $e->getMessage()
        . (isset($e->debuginfo) ? ' (' . $e->debuginfo . ')' : '') . "\n" . $e->getTraceAsString());
}
exit($s->finish());

/**
 * The group of a target, read from a snapshot.
 *
 * @param array $snap Snapshot.
 * @param string $mapkey Target key.
 * @return int
 */
function target_group(array $snap, string $mapkey): int {
    foreach ($snap['TARGET'] ?? [] as $r) {
        if ($r[1] === $mapkey) {
            return (int) $r[2];
        }
    }
    return 0;
}

/**
 * Only the rows of the given tags, for comparing the state of a course that must not change.
 *
 * @param array $snap Snapshot.
 * @param string[] $tags Tags.
 * @return array
 */
function only(array $snap, array $tags): array {
    $result = [];
    foreach ($tags as $tag) {
        $result[$tag] = $snap[$tag] ?? [];
    }
    return $result;
}

/**
 * M01 - D10, T21, T22: only the activated course changes; the preview writes nothing; a paused
 * course takes no change from old tasks; a manual removal during the pause holds after reactivation.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m01(scenario $s): void {
    global $DB;
    $z1 = $s->course('M01 Z1', ['groupmode' => SEPARATEGROUPS]);
    $z2 = $s->course('M01 Z2');
    $h = $s->course('M01 H');
    $lp = $s->path([$z1, $z2], 'M01 Pfad');
    $s->embed($lp, $h);
    $users = [$s->learner($lp, $h), $s->learner($lp, $h), $s->learner($lp, $h)];
    foreach ([$z1, $z2] as $z) {
        course_config::set_roles($z, true, false);
        $s->rule($z, ['mode' => 'per_path', 'removepolicy' => 1]);
    }
    $s0 = [$z1 => $s->snapshot($z1, 'vorher'), $z2 => $s->snapshot($z2, 'vorher')];

    foreach ([$z1, $z2] as $z) {
        $s->preview($z);
    }
    $s->cron('nach-vorschau');
    foreach ([$z1, $z2] as $z) {
        $snap = $s->snapshot($z, 'nach-vorschau');
        $s->diff($s0[$z], $snap);
        $s->check(
            only($snap, array_merge(TOOL_STATE, ['CONFIG', 'COURSE', 'ACTIVITY'])) ==
            only($s0[$z], array_merge(TOOL_STATE, ['CONFIG', 'COURSE', 'ACTIVITY'])),
            "course {$z}: the preview and an inactive course write nothing"
        );
    }

    $s->activate($z1);
    $s->cron('aktivierung');
    $s2 = $s->snapshot($z1, 'aktiv');
    $group = target_group($s2, 'p:' . $lp);
    $s->check($group > 0, 'the activated course has its group');
    foreach ($users as $u) {
        $row = $s->core_member($s2, $group, $u);
        $s->check($row && $row[3] === 'tool_adeleautogroup', "user {$u} added with the tool's marker");
    }
    $s->check(only($s->snapshot($z2, 'aktiv'), TOOL_STATE) == only($s0[$z2], TOOL_STATE), 'the inactive course is untouched');

    // Pause: a task queued under the old revision, a manual removal while paused.
    $late = $s->learner($lp, $h);
    $queued = $DB->count_records('task_adhoc', ['classname' => '\\tool_adeleautogroup\\task\\reconcile_course']);
    $s->check($queued > 0, 'the new enrolment queued a task under the old revision');
    $s->deactivate($z1);
    groups_remove_member($group, $users[0]);
    $s->cron('pause');
    $s3 = $s->snapshot($z1, 'pause');
    $s->check($s->core_member($s3, $group, $late) === null, 'the old task changed nothing in the paused course');
    $s->check(($s->ledger($s3, $group, $users[0])[4] ?? '') === 'excluded', 'the manual removal is recorded as an exception');
    $s->check(count($s3['RUN'] ?? []) === count($s2['RUN'] ?? []), 'no run of the paused course');

    $s->activate($z1);
    $s->cron('reaktivierung');
    $s4 = $s->snapshot($z1, 'reaktiviert');
    $s->check($s->core_member($s4, $group, $late) !== null, 'after reactivation the new learner is added');
    $s->check($s->core_member($s4, $group, $users[0]) === null, 'no refill after the manual exception');
    $config = $s4['CONFIG'][0] ?? [];
    $s->check(
        ($config[1] ?? '') === '1' && (int) ($config[4] ?? 0) > (int) ($s2['CONFIG'][0][4] ?? 0),
        'status and revision are traceable (enabled, revision raised)'
    );
    $s->check(only($s->snapshot($z2, 'ende'), TOOL_STATE) == only($s0[$z2], TOOL_STATE), 'the inactive course stays untouched');
}

/**
 * M02 - D03, D04, D05: only sources that qualified carry; the final unenrolment ends the phase and
 * removes exactly the tool's own membership; a new phase only with a real new qualification;
 * counter-test: a source that was effective and is suspended keeps the group.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m02(scenario $s): void {
    $z = $s->course('M02 Z');
    $h = $s->course('M02 H');
    $lpa = $s->path([$z], 'M02 A');
    $lpb = $s->path([$z], 'M02 B');
    $s->embed($lpa, $h);
    $s->embed($lpb, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'M02 G'])->id;
    // P: A effective, B never effective, a manual enrolment in Z besides.
    $p = $s->learner($lpa, $h);
    $s->grant($lpb, $p);
    $s->enrolment($s->adele_ue($lpb, $z, $p), ENROL_USER_SUSPENDED);
    $s->gen->enrol_user($p, $z, 'student', 'manual');
    // Q: A and B effective.
    $q = $s->learner($lpa, $h);
    $s->grant($lpb, $q);
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'hostid' => $h, 'removepolicy' => 1]);
    $s0 = $s->snapshot($z, 'vor-aktivierung');
    $s->check(($s0['LEDGER'] ?? []) === [], 'nothing recorded before the activation');

    $s->activate($z);
    $s->cron('aktivierung');
    $s1 = $s->snapshot($z, 'aktiv');
    $pm = $s->ledger($s1, $group, $p);
    $psources = array_values(array_filter($s1['SOURCE'] ?? [], fn($r) => $pm && $r[0] === $pm[0]));
    $s->check(
        count($psources) === 1 && (int) $psources[0][1] === (int) $s->adele_ue($lpa, $z, $p)->id,
        'P: only the effective enrolment A is stored as a source'
    );
    $qm = $s->ledger($s1, $group, $q);
    $s->check(count(array_filter($s1['SOURCE'] ?? [], fn($r) => $qm && $r[0] === $qm[0])) === 2, 'Q: both sources stored');
    $pcore = $s->core_member($s1, $group, $p);

    $s->enrolment($s->adele_ue($lpb, $z, $q), ENROL_USER_SUSPENDED);
    $s->enrolment($s->adele_ue($lpa, $z, $q), null);
    $s->enrolment($s->adele_ue($lpa, $z, $p), null);
    $s->cron('a-endgueltig-weg');
    $s2 = $s->snapshot($z, 'a-weg');
    $s->check(($s->ledger($s2, $group, $p)[4] ?? '') === 'ended', 'P: the phase ended with A');
    $s->check($s->core_member($s2, $group, $p) === null, 'P: remove on removed the tool\'s own membership');
    $s->check(
        count(array_filter($s2['ENROLMENT'] ?? [], fn($r) => (int) $r[0] === $z && (int) $r[7] === $p)) >= 1,
        'P: still enrolled in Z (manual, B) - the removal was the tool\'s, by the ended phase'
    );
    $s->check(
        $s->core_member($s2, $group, $q) !== null && ($s->ledger($s2, $group, $q)[4] ?? '') === 'managed',
        'Q (counter-test): B was effective and is suspended - the group stays'
    );

    $s->enrolment($s->adele_ue($lpb, $z, $p), ENROL_USER_ACTIVE);
    $s->cron('b-wird-wirksam');
    $s3 = $s->snapshot($z, 'neue-qualifikation');
    $new = $s->core_member($s3, $group, $p);
    $s->check(
        $new !== null && $new[3] === 'tool_adeleautogroup' && $new[0] !== ($pcore[0] ?? ''),
        'P: a new phase with a new membership once B really qualifies'
    );
    $s->check(($s->ledger($s3, $group, $p)[5] ?? '') === '2', 'P: phase 2');
}

/**
 * M03 - D05, D06: moved by hand from G1 to G2 and added to G1 again by hand: G2 untouched, the new
 * G1 membership is the person's own and never removed by the tool; a core clean-up on the final
 * unenrolment is not a removal by the tool.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m03(scenario $s): void {
    $z = $s->course('M03 Z');
    $h = $s->course('M03 H');
    $lp = $s->path([$z], 'M03 Pfad');
    $s->embed($lp, $h);
    $g1 = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'M03 G1'])->id;
    $g2 = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'M03 G2'])->id;
    $p = $s->learner($lp, $h);
    $p2 = $s->learner($lp, $h);
    $s->gen->enrol_user($p2, $z, 'student', 'manual');
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $g1, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    $s1 = $s->snapshot($z, 'aktiv');
    $old = $s->core_member($s1, $g1, $p2);
    $s->check($old !== null && $old[3] === 'tool_adeleautogroup', 'P2 in G1 by the tool');

    groups_remove_member($g1, $p2);
    groups_add_member($g2, $p2);
    groups_add_member($g1, $p2);
    $s->cron('verschoben');
    $s2 = $s->snapshot($z, 'verschoben');
    $new = $s->core_member($s2, $g1, $p2);
    $s->check($new !== null && $new[0] !== $old[0] && $new[3] === '', 'the new G1 membership has a new id and no marker');
    $s->check(($s->ledger($s2, $g1, $p2)[4] ?? '') === 'foreign', 'the tool knows it as the person\'s own');
    $s->check($s->core_member($s2, $g2, $p2) !== null, 'G2 untouched');

    $s->enrolment($s->adele_ue($lp, $z, $p2), null);
    $s->enrolment($s->adele_ue($lp, $z, $p), null);
    $s->cron('letzte-ue-weg');
    $s3 = $s->snapshot($z, 'letzte-ue-weg');
    $s->check($s->core_member($s3, $g1, $p2) !== null, 'the foreign G1 membership is never removed by the tool');
    $s->check($s->core_member($s3, $g2, $p2) !== null, 'G2 still untouched');
    $s->check(
        $s->core_member($s3, $g1, $p) === null && ($s->ledger($s3, $g1, $p)[4] ?? '') === 'ended',
        'P left Z completely: core removed the membership, the phase ended'
    );
    $runs = $s3['RUN'] ?? [];
    $removed = array_sum(array_map(fn($r) => (int) $r[5], array_slice($runs, count($s2['RUN'] ?? []))));
    $s->check($removed === 0, 'the tool removed nobody (the removal of P was core\'s clean-up)');
}

/**
 * M04 - L03, L04: renaming, taking a group out of its grouping, deleting the grouping, editing
 * the rule: ids stable, no re-assignment, a missing grouping is visible and never created again.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m04(scenario $s): void {
    $z = $s->course('M04 Z');
    $h = $s->course('M04 H');
    $lpa = $s->path([$z], 'M04 A');
    $s->embed($lpa, $h);
    $u = $s->learner($lpa, $h);
    course_config::set_roles($z, true, false);
    $ruleid = $s->rule($z, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'M04 Gruppierung']);
    $s->activate($z);
    $s->cron('aktivierung');
    $s1 = $s->snapshot($z, 'aktiv');
    $group = target_group($s1, 'p:' . $lpa);
    $grouping = (int) ($s1['GROUPING'][0][0] ?? 0);
    $s->check($group && $grouping && count($s1['GROUPING_LINK'] ?? []) === 1, 'group in its new grouping');

    groups_update_group((object) ['id' => $group, 'courseid' => $z, 'name' => 'M04 umbenannt']);
    groups_update_grouping((object) ['id' => $grouping, 'courseid' => $z, 'name' => 'M04 Gruppierung umbenannt']);
    groups_unassign_grouping($grouping, $group);
    actions::perform($z, 'runnow');
    $s->cron('umbenannt');
    $s2 = $s->snapshot($z, 'umbenannt');
    $s->check(target_group($s2, 'p:' . $lpa) === $group && (int) $s2['GROUPING'][0][0] === $grouping, 'ids stable');
    $s->check(
        $s2['GROUP'][0][1] !== $s1['GROUP'][0][1] && $s2['GROUPING'][0][1] !== $s1['GROUPING'][0][1],
        'the names changed once (by hand) and stay'
    );
    $s->check(($s2['GROUPING_LINK'] ?? []) === [], 'no re-assignment to the grouping');
    $s->check($s->core_member($s2, $group, $u) !== null, 'the membership stays');

    groups_delete_grouping($grouping);
    actions::perform($z, 'togglerule', ['ruleid' => $ruleid]);
    actions::perform($z, 'togglerule', ['ruleid' => $ruleid]);
    $lpb = $s->path([$z], 'M04 B');
    $s->embed($lpb, $h);
    $s->grant($lpb, $u);
    actions::perform($z, 'runnow');
    $s->cron('gruppierung-geloescht');
    $s3 = $s->snapshot($z, 'gruppierung-geloescht');
    $s->check(count($s3['MISSING_GROUPING'] ?? []) === 1, 'the missing grouping is visible (diagnosis row)');
    $s->check(($s3['GROUPING'] ?? []) === [], 'no grouping created again');
    $s->check(target_group($s3, 'p:' . $lpb) === 0 && count($s3['GROUP'] ?? []) === 1, 'no new group without its grouping');
    $last = end($s3['RUN']);
    $s->check((int) $last[8] >= 1, 'the run reports the target as blocked');
    $s->check(rules::get_rule($z, $ruleid) !== null, 'the rule is kept');
}

/**
 * M05 - L09: the name of a hidden host course appears neither in a group name nor in what a
 * teacher of the target course without rights in the host sees (the DOM check of the pages is the
 * Playwright test "hidden host").
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m05(scenario $s): void {
    global $CFG;
    $secret = 'M05-Verborgener-Host-QX7';
    $z = $s->course('M05 Z');
    $h = $s->course($secret, ['visible' => 0]);
    $lp = $s->path([$z], 'M05 Pfad');
    $s->embed($lp, $h);
    $s->learner($lp, $h);
    $teacher = $s->user();
    $s->gen->enrol_user($teacher->id, $z, 'editingteacher');
    course_config::set_roles($z, true, false);
    $s->rule($z, ['mode' => 'per_host']);
    $s->rule($z, ['mode' => 'per_path_host']);
    $preview = $s->preview($z);
    $s->activate($z);
    $s->cron('aktivierung');
    $snap = $s->snapshot($z, 'aktiv');
    $s->check(count($snap['GROUP'] ?? []) === 2, 'two automatic host groups');
    $s->check(($snap['HIDDEN_HOST_NAME_MATCH'] ?? []) === [], 'no HIDDEN_HOST_NAME_MATCH row');
    foreach ($preview->targets as $mapkey => $target) {
        $s->check(strpos($target->name, $secret) === false, "preview name of {$mapkey} without the hidden name");
    }
    foreach (groups_get_all_groups($z) as $group) {
        $s->check(strpos($group->name, $secret) === false, "group {$group->id} without the hidden name");
    }
    \core\session\manager::set_user($teacher);
    foreach (['h:' . $h, 'ph:' . $lp . ':' . $h] as $mapkey) {
        $s->check(
            strpos(labels::target($mapkey, [$lp => 'M05 Pfad']), $secret) === false,
            "label of {$mapkey} for the teacher without the hidden name"
        );
    }
    \core\session\manager::set_user(get_admin());
    $out = $s->exec(
        [PHP_BINARY, $CFG->dirroot . '/admin/tool/adeleautogroup/cli/audit_names.php', '--courseid=' . $z],
        'audit_names'
    );
    $s->check(strpos($out, $secret) === false, 'the inventory finds no exposed name');
}

/**
 * M06 - Privacy: after an approved deletion the next runs and the sweep neither add the person back
 * nor take over a membership; a later new enrolment is a new start.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m06(scenario $s): void {
    $z = $s->course('M06 Z');
    $h = $s->course('M06 H');
    $lp = $s->path([$z], 'M06 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'M06 G'])->id;
    $p1 = $s->learner($lp, $h);
    $p2 = $s->learner($lp, $h);
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    groups_remove_member($group, $p1);
    $s1 = $s->snapshot($z, 'mit-ausnahme');
    $s->check(($s->ledger($s1, $group, $p1)[4] ?? '') === 'excluded', 'P1: manual exception');
    $p2core = $s->core_member($s1, $group, $p2);

    $context = \context_course::instance($z);
    foreach ([$p1, $p2] as $userid) {
        $collection = new \core_privacy\local\request\contextlist_collection($userid);
        $collection->add_contextlist(new \core_privacy\local\request\approved_contextlist(
            \core_user::get_user($userid),
            'tool_adeleautogroup',
            [$context->id]
        ));
        (new \core_privacy\manager())->delete_data_for_user($collection);
    }
    $s->note('privacy deletion for P1, P2 in course ' . $z);
    $s->sweep();
    actions::perform($z, 'runnow');
    $s->cron('nach-loeschung');
    $s2 = $s->snapshot($z, 'nach-loeschung');
    $s->check($s->core_member($s2, $group, $p1) === null, 'P1 is not added back');
    $s->check(
        $s->ledger($s2, $group, $p1) === null && $s->ledger($s2, $group, $p2) === null,
        'no ledger restored for P1, P2'
    );
    $s->check($s->core_member($s2, $group, $p2) == $p2core, 'P2: the membership is left as it is, not taken over');

    $s->enrolment($s->adele_ue($lp, $z, $p2), null);
    $s->cron('p2-ausgeschrieben');
    $s->grant($lp, $p2);
    $s->cron('p2-neu');
    $s3 = $s->snapshot($z, 'p2-neu');
    $s->check(($s->ledger($s3, $group, $p2)[4] ?? '') === 'managed', 'P2: a new enrolment is a new start');
    $s->check($s->core_member($s3, $group, $p1) === null, 'P1 still not added back');
}

/**
 * M07 - T13, T22: two processes with a barrier between the snapshot of a run and its change:
 * (a) removal and re-adding by hand - the new foreign membership stays; (b) a rule change - it
 * waits for the run (course lock) and the old revision is discarded afterwards.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m07(scenario $s): void {
    $z = $s->course('M07 Z');
    $h = $s->course('M07 H');
    $lp = $s->path([$z], 'M07 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'M07 G'])->id;
    $p = $s->learner($lp, $h);
    $s->gen->enrol_user($p, $z, 'student', 'manual');
    course_config::set_roles($z, true, false);
    $ruleid = $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    $s1 = $s->snapshot($z, 'aktiv');
    $old = $s->core_member($s1, $group, $p);

    // Variant a: the plan says "remove"; B removes and adds again by hand between snapshot and change.
    $s->enrolment($s->adele_ue($lp, $z, $p), null);
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'a',
        ['--courseid=' . $z, '--point=person', '--wait=60'],
        ['--mode=readd', '--groupid=' . $group, '--userid=' . $p]
    );
    $s2 = $s->snapshot($z, 'race-a');
    $new = $s->core_member($s2, $group, $p);
    $s->check(
        $new !== null && $new[0] !== $old[0] && $new[3] === '',
        'old and new membership ids differ; the new one has no marker'
    );
    // The manual removal made the record an exception before the run's change; the run sees in the
    // person's transaction that its plan no longer holds and leaves the person to the next run
    // (re-audit 01.12.2026, P0-04: still_as_planned()). That run ends the phase without touching
    // the membership added by hand.
    $s->check(($s->ledger($s2, $group, $p)[4] ?? '') === 'excluded', 'the run left the changed person alone (excluded)');
    $s->check(strpos($results['runner'], '"removed":0') !== false, 'the run removed nothing');
    $s->cron('naechster-lauf');
    $s3 = $s->snapshot($z, 'naechster-lauf');
    $s->check(
        ($s->ledger($s3, $group, $p)[4] ?? '') === 'ended'
        && ($s->core_member($s3, $group, $p)[0] ?? null) === $new[0],
        'the next run ended the phase without removing the foreign membership'
    );

    // Variant b: B changes the rule while A holds the course lock between snapshot and change.
    $q = $s->learner($lp, $h);
    $revision = (int) course_config::get($z)->revision;
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'b',
        ['--courseid=' . $z, '--point=snapshot', '--wait=8', '--revision=' . $revision],
        ['--mode=rulechange', '--courseid=' . $z, '--ruleid=' . $ruleid]
    );
    preg_match('/RUNNER_END (\d+\.\d+)/', $results['runner'], $a);
    preg_match('/CHANGE_DONE (\d+\.\d+)/', $results['worker'], $b);
    $s->check($a && $b && (float) $b[1] >= (float) $a[1], 'the rule change waited for the run (course lock)');
    $stale = $s->exec([PHP_BINARY, __DIR__ . '/race_runner.php', '--courseid=' . $z, '--revision=' . $revision,
        '--barrier=' . $barrier, '--point=none'], 'alte-revision');
    $s->check(
        strpos($stale, '"status":"skipped"') !== false && strpos($stale, 'stale revision') !== false,
        'a task of the old revision is discarded'
    );
    $s3 = $s->snapshot($z, 'race-b');
    $s->check((int) $s3['CONFIG'][0][4] > $revision, 'the rule change raised the revision');
    $s->check($s->core_member($s3, $group, $q) !== null, 'the run before the change finished its work');
}

/**
 * A fresh barrier directory.
 *
 * @param scenario $s The scenario.
 * @return string
 */
function make_barrier(scenario $s): string {
    $dir = make_request_directory();
    $s->note('barrier ' . $dir);
    return $dir;
}

/**
 * Start the runner (A) and the worker (B) at the same time, wait for both, keep both logs.
 *
 * @param scenario $s The scenario.
 * @param string $barrier Barrier directory.
 * @param string $label Label.
 * @param string[] $runner Runner arguments.
 * @param string[] $worker Worker arguments.
 * @return string[] runner, worker output.
 */
function run_pair(scenario $s, string $barrier, string $label, array $runner, array $worker): array {
    $procs = [];
    $commands = ['runner' => [__DIR__ . '/race_runner.php', $runner], 'worker' => [__DIR__ . '/race_worker.php', $worker]];
    foreach ($commands as $k => $c) {
        $cmd = array_merge([PHP_BINARY, $c[0], '--barrier=' . $barrier], $c[1]);
        $procs[$k] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$k]);
        $s->note("started {$k}: " . implode(' ', $cmd));
    }
    $out = [];
    foreach ($procs as $k => $proc) {
        $out[$k] = stream_get_contents($pipes[$k][1]);
        fclose($pipes[$k][1]);
        $rc = proc_close($proc);
        $s->note("{$k} exit {$rc}");
        $s->check($rc === 0, "{$label}: {$k} finished");
        file_put_contents($s->file("proc-race-{$label}-{$k}.log"), $out[$k]);
    }
    return $out;
}

/**
 * M08 - no-op: an unchanged active course reconciled twice; only RUN rows change.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_m08(scenario $s): void {
    $z = $s->course('M08 Z');
    $h = $s->course('M08 H');
    $lp = $s->path([$z], 'M08 Pfad');
    $s->embed($lp, $h);
    for ($i = 0; $i < 3; $i++) {
        $s->learner($lp, $h);
    }
    course_config::set_roles($z, true, false);
    $s->rule($z, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'M08']);
    $s->rule($z, ['mode' => 'per_host']);
    $s->activate($z);
    $s->cron('aktivierung');
    actions::perform($z, 'runnow');
    $s->cron('lauf-1');
    $s1 = $s->snapshot($z, 'lauf-1');
    actions::perform($z, 'runnow');
    $s->cron('lauf-2');
    $s2 = $s->snapshot($z, 'lauf-2');
    $s->check($s->diff($s1, $s2, true) === '', 'without the RUN lines the state is identical');
    $s->check(count($s2['RUN'] ?? []) === count($s1['RUN'] ?? []) + 1, 'exactly one more RUN row');
    $last = end($s2['RUN']);
    $s->check((int) $last[3] + (int) $last[4] + (int) $last[5] + (int) $last[6] === 0, 'the second run changed nothing');
}

/**
 * U01, first phase - on the previous build: a course with managed members, a manual exception, a
 * foreign membership and an automatic group in a new grouping. Kept for the second phase.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u01a(scenario $s): void {
    $z = $s->course('U01 Z');
    $h = $s->course('U01 H');
    $lp = $s->path([$z], 'U01 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'U01 G'])->id;
    $a = $s->learner($lp, $h);
    $b = $s->learner($lp, $h);
    $c = $s->learner($lp, $h);
    $s->gen->enrol_user($c, $z, 'student', 'manual');
    groups_add_member($group, $c);
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->rule($z, ['mode' => 'per_path', 'groupingmode' => 'new', 'groupingname' => 'U01 Gruppierung']);
    $s->activate($z);
    $s->cron('aktivierung');
    groups_remove_member($group, $b);
    $snap = $s->snapshot($z, 'vor-upgrade');
    $s->check(($s->ledger($snap, $group, $a)[4] ?? '') === 'managed', 'A managed');
    $s->check(($s->ledger($snap, $group, $b)[4] ?? '') === 'excluded', 'B manual exception');
    $s->check(($s->ledger($snap, $group, $c)[4] ?? '') === 'foreign', 'C foreign');
    $s->put_state('U01', ['z' => $z, 'h' => $h, 'lp' => $lp, 'group' => $group, 'a' => $a, 'b' => $b, 'c' => $c,
        'snapshot' => $snap['_file'], 'version' => get_config('tool_adeleautogroup', 'version')]);
}

/**
 * U01, second phase - after the upgrade to this build: the upgrade changes no state, the first
 * run after it is a no-op (no ownership lost, no exception undone, no refill), and the new
 * protections hold on the records of the previous build.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u01b(scenario $s): void {
    global $DB;
    $st = $s->get_state('U01');
    $s->note('upgraded from ' . $st['version'] . ' to ' . get_config('tool_adeleautogroup', 'version'));
    $s->check((int) get_config('tool_adeleautogroup', 'version') > (int) $st['version'], 'the tool was upgraded');
    $dbman = $DB->get_manager();
    $s->check($dbman->table_exists('tool_adeleautogroup_hold')
        && $dbman->field_exists('tool_adeleautogroup_run', 'errors'), 'the upgrade step created the new table and field');
    $before = ['_file' => $st['snapshot']];
    $after = $s->snapshot($st['z'], 'nach-upgrade');
    $s->check($s->diff($before, $after, true, ['VERSION']) === '', 'the upgrade itself changes no state (VERSION aside)');
    actions::perform($st['z'], 'runnow');
    $s->cron('erster-lauf');
    $run = $s->snapshot($st['z'], 'erster-lauf');
    $s->check($s->diff($before, $run, true, ['VERSION']) === '', 'the first run after the upgrade is a no-op');
    $s->enrolment($s->adele_ue($st['lp'], $st['z'], $st['a']), null);
    $s->cron('a-ausgeschrieben');
    $end = $s->snapshot($st['z'], 'a-ausgeschrieben');
    $s->check(
        $s->core_member($end, $st['group'], $st['a']) === null,
        'A: the own membership of the previous build is still the tool\'s'
    );
    $s->check($s->core_member($end, $st['group'], $st['c']) !== null, 'C: the foreign one stays');
    $s->check($s->core_member($end, $st['group'], $st['b']) === null, 'B: the exception holds');
}

/**
 * L01 - lifecycle with active exceptions: deactivate and reactivate, backup and restore, course
 * copy, uninstall and reinstall with the markers left in groups_members (id reuse).
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_l01(scenario $s): void {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
    require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
    $z = $s->course('L01 Z');
    $h = $s->course('L01 H');
    $lp = $s->path([$z], 'L01 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'L01 G'])->id;
    $a = $s->learner($lp, $h);
    $s->gen->enrol_user($a, $z, 'student', 'manual');
    $b = $s->learner($lp, $h);
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    groups_remove_member($group, $b);
    $s1 = $s->snapshot($z, 'aktiv-mit-ausnahme');
    $s->check(($s->ledger($s1, $group, $b)[4] ?? '') === 'excluded', 'B: exception');

    // Deactivate, a newcomer, reactivate.
    $s->deactivate($z);
    $d = $s->learner($lp, $h);
    $s->cron('pausiert');
    $s->check($s->core_member($s->snapshot($z, 'pausiert'), $group, $d) === null, 'paused: no change');
    $s->activate($z);
    $s->cron('reaktiviert');
    $s2 = $s->snapshot($z, 'reaktiviert');
    $s->check($s->core_member($s2, $group, $d) !== null, 'reactivated: the newcomer is added');
    $s->check($s->core_member($s2, $group, $b) === null, 'reactivated: the exception holds');

    // Backup and restore: the restored course is not active, and nothing of the tool comes with it.
    $dir = make_request_directory();
    $s->exec([PHP_BINARY, $CFG->dirroot . '/admin/cli/backup.php', '--courseid=' . $z, '--destination=' . $dir], 'backup');
    $files = glob($dir . '/*.mbz');
    $s->check(count($files) === 1, 'one backup file');
    $known = $DB->get_fieldset_select('course', 'id', 'id > 1');
    $s->exec([PHP_BINARY, $CFG->dirroot . '/admin/cli/restore_backup.php', '--file=' . $files[0], '--categoryid=1'], 'restore');
    $restored = array_values(array_diff($DB->get_fieldset_select('course', 'id', 'id > 1'), $known));
    $s->check(count($restored) === 1, 'one restored course');
    if ($restored) {
        $r = $s->snapshot((int) $restored[0], 'wiederhergestellt');
        $s->check(
            ($r['CONFIG'] ?? []) === [] && ($r['RULE'] ?? []) === [] && ($r['LEDGER'] ?? []) === [],
            'restored: not configured, not active, no records'
        );
        $s->check(
            !array_filter($r['CORE_MEMBER'] ?? [], fn($m) => $m[3] === 'tool_adeleautogroup'),
            'restored: no membership carries the tool\'s marker'
        );
    }

    // Course copy (with user data): the same.
    $known = $DB->get_fieldset_select('course', 'id', 'id > 1');
    \copy_helper::create_copy(\copy_helper::process_formdata((object) ['courseid' => $z, 'fullname' => 'L01 Kopie',
        'shortname' => 'L01-copy-' . substr(md5(uniqid('', true)), 0, 8), 'category' => 1, 'visible' => 1,
        'startdate' => time(), 'enddate' => 0, 'idnumber' => '', 'userdata' => 1]));
    $s->cron('kopie');
    $copied = array_values(array_diff($DB->get_fieldset_select('course', 'id', 'id > 1'), $known));
    $s->check(count($copied) === 1, 'one copied course');
    if ($copied) {
        $c = $s->snapshot((int) $copied[0], 'kopie');
        $s->check(($c['CONFIG'] ?? []) === [] && ($c['LEDGER'] ?? []) === [], 'copy: not active, no records');
        $s->check(
            !array_filter($c['CORE_MEMBER'] ?? [], fn($m) => $m[3] === 'tool_adeleautogroup'),
            'copy: no membership carries the tool\'s marker'
        );
    }

    // Uninstall: core keeps the memberships with the markers; reinstall: empty tables, new ids.
    $before = $s->core_inventory($z, 'vor-deinstallation');
    $s->exec(
        [PHP_BINARY, $CFG->dirroot . '/admin/cli/uninstall_plugins.php', '--plugins=tool_adeleautogroup', '--run'],
        'deinstallation'
    );
    \cache_helper::purge_all();
    $after = $s->core_inventory($z, 'nach-deinstallation');
    $s->check($after == $before, 'uninstall leaves the memberships and their markers in groups_members');
    sleep(2);
    $s->exec([PHP_BINARY, $CFG->dirroot . '/admin/cli/upgrade.php', '--non-interactive'], 'neuinstallation');
    \cache_helper::purge_all();
    // Force the id reuse: the next record of the new installation gets the id A's old marker names.
    $markerof = $before[(int) ($s->core_member($s1, $group, $a)[0] ?? 0)][3] ?? 0;
    $filler = ['targetid' => 0, 'courseid' => 0, 'groupid' => 0, 'status' => 'ended', 'phase' => 0,
        'timecreated' => 0, 'timemodified' => 0];
    $n = 0;
    do {
        $id = (int) $DB->insert_record('tool_adeleautogroup_member', (object) (['userid' => ++$n] + $filler));
    } while ($id < $markerof - 1);
    $DB->delete_records('tool_adeleautogroup_member', ['courseid' => 0]);
    $s->note("filled the new sequence up to {$id}; A's old marker names {$markerof}");
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('nach-neuinstallation');
    $s3 = $s->snapshot($z, 'nach-neuinstallation');
    $ma = $s->ledger($s3, $group, $a);
    $s->note("A: old marker itemid {$markerof}, new record " . ($ma[0] ?? '-'));
    $s->check((int) ($ma[0] ?? 0) === (int) $markerof, 'A: the new record has the id the old marker names (id reuse)');
    $s->check(($ma[4] ?? '') === 'foreign', 'A: the marker of the earlier installation is not taken for the tool\'s own');
    $s->enrolment($s->adele_ue($lp, $z, $a), null);
    $s->cron('a-ausgeschrieben');
    $s4 = $s->snapshot($z, 'a-ausgeschrieben');
    $s->check($s->core_member($s4, $group, $a) !== null, 'A: never removed by the reinstalled tool');

    // A new phase on the record whose id the old marker names: still not the tool's membership.
    $s->grant($lp, $a);
    $s->cron('a-neue-phase');
    $s5 = $s->snapshot($z, 'a-neue-phase');
    $ma = $s->ledger($s5, $group, $a);
    $s->check(($ma[4] ?? '') === 'foreign' && ($ma[5] ?? '') === '2', 'A: new phase on the reused id - foreign, not taken over');
    $s->enrolment($s->adele_ue($lp, $z, $a), null);
    $s->cron('a-wieder-ausgeschrieben');
    $s->check(
        $s->core_member($s->snapshot($z, 'a-wieder-ausgeschrieben'), $group, $a) !== null,
        'A: the old membership survives the end of the new phase too'
    );
}

/**
 * U02, first phase - on the previous build (E1): A effective, B never effective; the previous
 * build stores both as sources.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u02a(scenario $s): void {
    $z = $s->course('U02 Z');
    $h = $s->course('U02 H');
    $lpa = $s->path([$z], 'U02 A');
    $lpb = $s->path([$z], 'U02 B');
    $s->embed($lpa, $h);
    $s->embed($lpb, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'U02 G'])->id;
    $p = $s->learner($lpa, $h);
    $s->grant($lpb, $p);
    $s->enrolment($s->adele_ue($lpb, $z, $p), ENROL_USER_SUSPENDED);
    $s->gen->enrol_user($p, $z, 'student', 'manual');
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'hostid' => $h, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    $snap = $s->snapshot($z, 'vor-upgrade');
    $m = $s->ledger($snap, $group, $p);
    $sources = array_values(array_filter($snap['SOURCE'] ?? [], fn($r) => $m && $r[0] === $m[0]));
    $s->note('sources stored by the previous build: ' . count($sources));
    $s->check($m !== null && ($m[4] ?? '') === 'managed', 'P managed');
    $s->put_state('U02', ['z' => $z, 'lpa' => $lpa, 'lpb' => $lpb, 'group' => $group, 'p' => $p,
        'sources' => count($sources), 'snapshot' => $snap['_file']]);
}

/**
 * U02, second phase - after the upgrade: A ends for good, the legacy source B keeps the phase (E1)
 * and is shown; the explicit review drops it and the next run ends the phase.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u02b(scenario $s): void {
    global $DB;
    $st = $s->get_state('U02');
    $z = $st['z'];
    $s->check($DB->count_records_sql('SELECT COUNT(1) FROM {tool_adeleautogroup_source} s
        JOIN {tool_adeleautogroup_member} m ON m.id = s.memberid WHERE m.courseid = ? AND s.legacy = 1', [$z])
        === (int) $st['sources'], 'every source of the previous build is marked as legacy');
    $s->enrolment($s->adele_ue($st['lpa'], $z, $st['p']), null);
    $s->cron('a-endgueltig-weg');
    $after = $s->snapshot($z, 'a-weg');
    $legacyb = (int) $st['sources'] > 1;
    $s->note('previous build stored B as well: ' . ($legacyb ? 'yes' : 'no'));
    $s->check(
        ($s->ledger($after, $st['group'], $st['p'])[4] ?? '') === ($legacyb ? 'managed' : 'ended'),
        $legacyb ? 'E1: the legacy source B keeps the phase' : 'without a legacy source the phase ends'
    );
    if ($legacyb) {
        actions::perform($z, 'reviewlegacy', ['confirm' => 1]);
        $s->note('review of legacy sources (explicit, confirmed)');
        $s->cron('nach-pruefung');
        $end = $s->snapshot($z, 'nach-pruefung');
        $s->check(($s->ledger($end, $st['group'], $st['p'])[4] ?? '') === 'ended', 'after the review the phase ends');
        $s->check($s->core_member($end, $st['group'], $st['p']) === null, 'removal on: the own membership goes');
    }
}

/**
 * P01 - privacy deletion and a run at the same time (two processes, barrier): the run holds the
 * course lock between its snapshot and its change; the deletion waits for it, then forgets the
 * records and leaves a hold. Afterwards no record comes back, nobody is added again or taken over.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_p01(scenario $s): void {
    $z = $s->course('P01 Z');
    $h = $s->course('P01 H');
    $lp = $s->path([$z], 'P01 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'P01 G'])->id;
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $s->cron('aktivierung');
    $p = $s->learner($lp, $h);
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'privacy',
        ['--courseid=' . $z, '--point=person', '--wait=8'],
        ['--mode=privacy', '--courseid=' . $z, '--userid=' . $p]
    );
    preg_match('/RUNNER_END (\d+\.\d+)/', $results['runner'], $a);
    preg_match('/CHANGE_DONE (\d+\.\d+)/', $results['worker'], $b);
    $s->check($a && $b && (float) $b[1] >= (float) $a[1], 'the deletion waited for the run (course lock)');
    $s1 = $s->snapshot($z, 'nach-loeschung');
    $s->check($s->ledger($s1, $group, $p) === null, 'no record of the person after the deletion');
    $core = $s->core_member($s1, $group, $p);
    $s->sweep();
    actions::perform($z, 'runnow');
    $s->cron('danach');
    $s2 = $s->snapshot($z, 'danach');
    $s->check($s->ledger($s2, $group, $p) === null, 'no record restored by later runs');
    $s->check($s->core_member($s2, $group, $p) == $core, 'the membership is left exactly as it was');
}

/**
 * G01 - the group of an existing-group rule is deleted and repaired twice through the repair code
 * of the course page (link, then create): the rule follows, the new group gets the members, the
 * other rule's group and exception stay (P0-03).
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_g01(scenario $s): void {
    global $DB;
    $z = $s->course('G01 Z');
    $h = $s->course('G01 H');
    $lp = $s->path([$z], 'G01 Pfad');
    $s->embed($lp, $h);
    $g = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'G01 Seminar'])->id;
    $other = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'G01 Andere'])->id;
    $a = $s->learner($lp, $h);
    $b = $s->learner($lp, $h);
    course_config::set_roles($z, true, false);
    $rule = $s->rule($z, ['groupid' => $g, 'lpid' => $lp]);
    $s->rule($z, ['groupid' => $other, 'lpid' => $lp]);
    $s->activate($z);
    $s->cron('aktivierung');
    groups_remove_member($other, $b);
    groups_delete_group($g);
    $s->cron('gruppe-geloescht');
    $s1 = $s->snapshot($z, 'gruppe-geloescht');
    $old = array_values(array_filter($s1['TARGET'] ?? [], fn($t) => $t[1] === 'g:' . $g));
    $s->check(($old[0][5] ?? '') === 'missing', 'the target of the lost group is missing');

    $replacement = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'G01 Ersatz'])->id;
    $target = $DB->get_record('tool_adeleautogroup_target', ['courseid' => $z, 'mapkey' => 'g:' . $g], '*', MUST_EXIST);
    course_config::change($z, fn() => \tool_adeleautogroup\local\targets::link($target, $replacement));
    actions::perform($z, 'runnow');
    $s->cron('verknuepft');
    $s2 = $s->snapshot($z, 'verknuepft');
    $rows = array_values(array_filter($s2['RULE'] ?? [], fn($r) => (int) $r[0] === $rule));
    $s->check((int) ($rows[0][3] ?? 0) === $replacement, 'the rule names the linked group');
    $s->check(
        $s->core_member($s2, $replacement, $a) !== null && $s->core_member($s2, $replacement, $b) !== null,
        'the linked group gets the members'
    );
    $s->check(
        $s->core_member($s2, $other, $b) === null && ($s->ledger($s2, $other, $b)[4] ?? '') === 'excluded',
        'the other rule\'s exception stays'
    );

    groups_delete_group($replacement);
    $s->cron('ersatz-geloescht');
    $target = $DB->get_record(
        'tool_adeleautogroup_target',
        ['courseid' => $z, 'mapkey' => 'g:' . $replacement],
        '*',
        MUST_EXIST
    );
    course_config::change($z, fn() => \tool_adeleautogroup\local\targets::recreate($target, 'G01 Neu'));
    actions::perform($z, 'runnow');
    $s->cron('neu-angelegt');
    $s3 = $s->snapshot($z, 'neu-angelegt');
    $new = (int) $DB->get_field('groups', 'id', ['courseid' => $z, 'name' => 'G01 Neu']);
    $rows = array_values(array_filter($s3['RULE'] ?? [], fn($r) => (int) $r[0] === $rule));
    $s->check($new > 0 && (int) ($rows[0][3] ?? 0) === $new, 'the rule names the new group');
    $s->check($s->core_member($s3, $new, $a) !== null, 'the new group gets the members');
    course_config::deactivate($z);
    $s->activate($z);
    $s->check(course_config::is_active($z), 'activated again with the repaired rule');
}


/**
 * X01 - query plan of local_adele's inverse node-course API (re-audit 01.12.2026, P1-06, local
 * #20): many paths that do not name the course, few that do. After 200 and after 2000 unrelated
 * paths the plan of the API's query and of the earlier LIKE search over the path JSON are written
 * (PostgreSQL: EXPLAIN ANALYZE BUFFERS; MariaDB: ANALYZE FORMAT=JSON). The API must answer
 * exactly the relevant paths with a constant number of reads, reach the paths through the index,
 * and look at as many index rows with 2000 unrelated paths as with 200: its cost grows with the
 * relevant set, not with the number of paths. The LIKE search is shown for comparison only.
 *
 * Only on a disposable test site (the scenario writes 2000 paths).
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_x01(scenario $s): void {
    global $DB, $CFG;
    $z = $s->course('X01 Z');
    $relevant = [];
    foreach ([1, 2, 3] as $i) {
        $relevant[] = $s->path([$s->course("X01 Nachbar {$i}"), $z], "X01 relevant {$i}");
    }
    sort($relevant);
    $pg = $DB->get_dbfamily() === 'postgres';
    $sql = 'SELECT n.learningpathid, p.json
              FROM {local_adele_lp_nodes} n
              JOIN {local_adele_learning_paths} p ON p.id = n.learningpathid
             WHERE n.courseid = :courseid
          ORDER BY n.learningpathid';
    $like = "SELECT p.id, p.json FROM {local_adele_learning_paths} p
              WHERE p.json LIKE :a AND p.json LIKE :b";
    $plan = function (string $query, array $params, string $label) use ($DB, $pg, $s, $CFG): string {
        $query = str_replace(['{', '}'], [$CFG->prefix, ''], $query);
        foreach ($params as $k => $v) {
            $query = str_replace(':' . $k, is_int($v) ? (string) $v : "'" . str_replace("'", "''", $v) . "'", $query);
        }
        // A field set, not a recordset: PostgreSQL cannot declare a cursor for EXPLAIN.
        $text = implode("\n", $DB->get_fieldset_sql(($pg ? 'EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) '
            : 'ANALYZE FORMAT=JSON ') . $query)) . "\n";
        file_put_contents($s->file("plan-{$label}.txt"), $query . "\n\n" . $text);
        return $text;
    };
    $observe = [];
    $made = 0;
    foreach ([200, 2000] as $total) {
        // Unrelated paths: three node courses each that are not Z (ids that need no course).
        for (; $made < $total; $made++) {
            $s->path([900000 + 3 * $made, 900001 + 3 * $made, 900002 + 3 * $made], "X01 fremd {$made}");
        }
        if ($pg) {
            $DB->execute("ANALYZE {local_adele_lp_nodes}");
            $DB->execute("ANALYZE {local_adele_learning_paths}");
        } else {
            $DB->execute("ANALYZE TABLE {local_adele_lp_nodes}");
            $DB->execute("ANALYZE TABLE {local_adele_learning_paths}");
        }
        $reads = $DB->perf_get_reads();
        $answer = \local_adele\enrol_state::get_learningpaths_with_node_course($z);
        $reads = $DB->perf_get_reads() - $reads;
        $paths = $DB->count_records('local_adele_learning_paths');
        $index = $DB->count_records('local_adele_lp_nodes');
        $s->note("{$total} unrelated paths: {$paths} paths, {$index} index rows; API answered "
            . implode(',', $answer) . " with {$reads} reads");
        $s->check($answer === $relevant, "{$total}: the API answers exactly the three relevant paths");
        $new = $plan($sql, ['courseid' => $z], "api-{$total}");
        $plan($like, ['a' => '%course_node_id%', 'b' => '%' . $z . '%'], "like-{$total}");
        if ($pg) {
            // The index table is never read whole; the path table not at the large size (with a few
            // hundred paths the planner may read the small table whole - a cost decision, not a
            // missing index; the looked-at rows below show the work).
            $seq = preg_match('/Seq Scan on \S*local_adele_lp_nodes\b/', $new)
                || ($total >= 2000 && preg_match('/Seq Scan on \S*local_adele_learning_paths\b/', $new));
            // The index access to lp_nodes: an index (only) scan, or a bitmap heap scan fed by the index.
            preg_match_all('/(?:Index (?:Only )?Scan using \S+|Bitmap Heap Scan) on \S*local_adele_lp_nodes\b[^\n]*?'
                . 'actual time=\S+ rows=(\d+)/', $new, $m);
            $looked = $m[1] ? array_sum(array_map('intval', $m[1])) : -1;
        } else {
            $json = json_decode(trim($new), true);
            $tables = [];
            $walk = function ($node) use (&$walk, &$tables) {
                if (is_array($node)) {
                    if (isset($node['table_name'])) {
                        $tables[$node['table_name']] = $node;
                    }
                    foreach ($node as $child) {
                        $walk($child);
                    }
                }
            };
            $walk($json);
            $seq = 0;
            $looked = -1;
            foreach ($tables as $name => $t) {
                $isindex = preg_match('/lp_nodes$/', $name) || $name === 'n';
                if (($t['access_type'] ?? '') === 'ALL' && ($isindex || $total >= 2000)) {
                    $seq = 1;
                }
                if (preg_match('/lp_nodes$/', $name) || $name === 'n') {
                    $looked = (int) round((float) ($t['r_rows'] ?? -1) * (float) ($t['r_loops'] ?? 1));
                }
            }
        }
        $s->check(!$seq, "{$total}: no full scan of the index (nor, at 2000, of the path table) in the API's plan");
        $observe[$total] = ['reads' => $reads, 'looked' => $looked];
        $s->note("{$total}: index rows looked at by the plan: {$looked}");
    }
    $s->check($observe[200]['reads'] === $observe[2000]['reads'], 'the same number of reads with 200 and 2000 paths');
    $s->check(
        $observe[200]['looked'] === 3 && $observe[2000]['looked'] === 3,
        'the plan looks at the three relevant index rows only, with 200 and with 2000 paths'
    );
}

/**
 * The hold of a person in a course, as the database has it now (logged).
 *
 * @param scenario $s The scenario.
 * @param int $courseid The course.
 * @param int $userid The person.
 * @param string $label Label.
 * @return \stdClass|null
 */
function hold_of(scenario $s, int $courseid, int $userid, string $label): ?\stdClass {
    global $DB;
    $hold = $DB->get_record('tool_adeleautogroup_hold', ['courseid' => $courseid, 'userid' => $userid]) ?: null;
    $s->note("{$label}: hold " . ($hold ? json_encode($hold) : 'none'));
    return $hold;
}

/**
 * C01 - N03 (a): the sweep has read that a hold expired (its enrolment is gone, the person came
 * back with a new one) and waits before the course lock; meanwhile a second privacy request for
 * the person extends the hold to the new enrolment. The sweep reads the hold again under the lock
 * and keeps it: the second request is not lost, the person is not added back.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_c01(scenario $s): void {
    $z = $s->course('C01 Z');
    $h = $s->course('C01 H');
    $lp = $s->path([$z], 'C01 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'C01 G'])->id;
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp]);
    $s->activate($z);
    $p = $s->learner($lp, $h);
    $s->cron('aktivierung');
    $context = \context_course::instance($z);
    \tool_adeleautogroup\privacy\provider::delete_data_for_users(
        new \core_privacy\local\request\approved_userlist($context, 'tool_adeleautogroup', [$p])
    );
    $first = hold_of($s, $z, $p, 'nach-erstem-antrag');
    // The enrolment of the hold ends, a new one starts - no run, no sweep in between.
    $s->enrolment($s->adele_ue($lp, $z, $p), null);
    $s->grant($lp, $p);
    $new = $s->adele_ue($lp, $z, $p);
    $s->check(
        $first && $new && strpos(',' . $first->ueids . ',', ',' . $new->id . ',') === false,
        'the hold is expired as read: its enrolment is gone, the new one is not in it'
    );
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'holds',
        ['--job=holds', '--courseid=' . $z, '--point=cleanup', '--wait=8'],
        ['--mode=privacy', '--courseid=' . $z, '--userid=' . $p]
    );
    $s->check(strpos($results['worker'], 'CHANGE_DONE') !== false, 'the second request ran while the sweep waited');
    $after = hold_of($s, $z, $p, 'nach-sweep');
    $s->check(
        $after !== null && strpos(',' . $after->ueids . ',', ',' . $new->id . ',') !== false,
        'the hold extended to the new enrolment is kept'
    );
    $s->cron('danach');
    $s1 = $s->snapshot($z, 'danach');
    $s->check(
        $s->ledger($s1, $group, $p) === null && $s->core_member($s1, $group, $p) === null,
        'the person is not added back'
    );
}

/**
 * C02 - N03 (b): the ledger retention has read that a course has an ended phase past the
 * retention and waits before the course lock; meanwhile a run starts the phase again (the person
 * came back). The retention reads again under the lock and deletes nothing: neither the record
 * nor its sources are lost.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_c02(scenario $s): void {
    global $DB;
    $z = $s->course('C02 Z');
    $h = $s->course('C02 H');
    $lp = $s->path([$z], 'C02 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'C02 G'])->id;
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->activate($z);
    $p = $s->learner($lp, $h);
    $s->cron('aktivierung');
    $s->enrolment($s->adele_ue($lp, $z, $p), null);
    $s->cron('ausgeschrieben');
    $s1 = $s->snapshot($z, 'beendet');
    $s->check(($s->ledger($s1, $group, $p)[4] ?? '') === 'ended', 'the phase ended');
    // Past the retention (test data of the disposable site), then the person comes back - no run.
    set_config('ledgerretention', 1, 'tool_adeleautogroup');
    $DB->set_field(
        'tool_adeleautogroup_member',
        'timemodified',
        time() - 3 * DAYSECS,
        ['courseid' => $z, 'userid' => $p]
    );
    $s->grant($lp, $p);
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'ledger',
        ['--job=ledger', '--courseid=' . $z, '--point=cleanup', '--wait=8'],
        ['--mode=run', '--courseid=' . $z]
    );
    set_config('ledgerretention', 365, 'tool_adeleautogroup');
    $s->check(strpos($results['runner'], '"deleted":0') !== false, 'the retention deleted nothing');
    $s2 = $s->snapshot($z, 'nach-retention');
    $s->check(($s->ledger($s2, $group, $p)[4] ?? '') === 'managed', 'the phase started again is kept');
    $sources = $DB->count_records_sql(
        "SELECT COUNT(1) FROM {tool_adeleautogroup_source} s JOIN {tool_adeleautogroup_member} m ON m.id = s.memberid
          WHERE m.courseid = :c AND m.userid = :u",
        ['c' => $z, 'u' => $p]
    );
    $s->check($sources > 0, 'its sources are kept');
    $s->check($s->core_member($s2, $group, $p) !== null, 'the person is in the group');
}

/**
 * C03 - N03 (c): a run is adding a new person (barrier between its plan and its change, course
 * lock held) while everyone's data in the course is deleted through the privacy API. The deletion
 * waits for the lock and reads the people under it: the new person is included, no record stays.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_c03(scenario $s): void {
    $z = $s->course('C03 Z');
    $h = $s->course('C03 H');
    $lp = $s->path([$z], 'C03 Pfad');
    $s->embed($lp, $h);
    $group = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'C03 G'])->id;
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $group, 'lpid' => $lp]);
    $s->activate($z);
    $p1 = $s->learner($lp, $h);
    $s->cron('aktivierung');
    $q = $s->learner($lp, $h);
    $barrier = make_barrier($s);
    $results = run_pair(
        $s,
        $barrier,
        'privacyall',
        ['--courseid=' . $z, '--point=person', '--wait=8'],
        ['--mode=privacyall', '--courseid=' . $z]
    );
    preg_match('/RUNNER_END (\d+\.\d+)/', $results['runner'], $a);
    preg_match('/CHANGE_DONE (\d+\.\d+)/', $results['worker'], $b);
    $s->check($a && $b && (float) $b[1] >= (float) $a[1], 'the deletion waited for the run (course lock)');
    $s->check(strpos($results['runner'], '"added":1') !== false, 'the run added the new person');
    $s1 = $s->snapshot($z, 'nach-loeschung');
    $s->check(
        $s->ledger($s1, $group, $q) === null && $s->ledger($s1, $group, $p1) === null,
        'no record stays, also not of the person added meanwhile'
    );
    $s->check(hold_of($s, $z, $q, 'Q') !== null && hold_of($s, $z, $p1, 'P1') !== null, 'both are held');
    $s->cron('danach');
    $s2 = $s->snapshot($z, 'danach');
    $s->check($s->ledger($s2, $group, $q) === null, 'no record comes back');
    $s->check($s->core_member($s2, $group, $q) == $s->core_member($s1, $group, $q), 'the membership stays as it was');
}

/**
 * The node courses of a path in the index and in its stored JSON (logged).
 *
 * @param scenario $s The scenario.
 * @param int $lpid The path.
 * @param string $label Label.
 * @return array [int[] index, int[] json]
 */
function index_and_json(scenario $s, int $lpid, string $label): array {
    global $DB;
    $index = array_map('intval', $DB->get_fieldset_select('local_adele_lp_nodes', 'courseid', 'learningpathid = ?', [$lpid]));
    sort($index);
    $json = \local_adele\enrol_state::get_node_courseids_of_learningpath($lpid);
    sort($json);
    $s->note("{$label}: path {$lpid} index [" . implode(',', $index) . '] json [' . implode(',', $json) . ']');
    return [$index, $json];
}

/**
 * X02 - local_adele's node index under concurrent writes (re-audit 2026120101, N04), two
 * processes with a barrier at a point of node_index's test seam:
 * (a) two saves of the same path: the second waits for the path lock; index = stored JSON;
 * (b) the rebuild has read its list of paths, meanwhile a path is saved: the rebuild indexes the
 *     JSON stored when it gets there, never an older copy;
 * (c) the rebuild has read its list, meanwhile a path is deleted: its rows go, no error;
 * (d) the rebuild holds the lock of a path, a save of it waits and wins afterwards;
 * (e) two refreshes of the same path at once: no duplicate key, one set of rows.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_x02(scenario $s): void {
    global $DB;
    $c = [];
    foreach ([1, 2, 3, 4, 5] as $i) {
        $c[$i] = $s->course("X02 K{$i}");
    }
    $consistent = function (int $lpid, string $label, array $expected) use ($s) {
        [$index, $json] = index_and_json($s, $lpid, $label);
        sort($expected);
        $s->check($index === $json && $json === $expected, "{$label}: index = stored JSON = [" . implode(',', $expected) . ']');
    };
    $waited = function (array $results, string $label) use ($s) {
        preg_match('/RUNNER_END (\d+\.\d+)/', $results['runner'], $a);
        preg_match('/CHANGE_DONE (\d+\.\d+)/', $results['worker'], $b);
        $s->check($a && $b && (float) $b[1] >= (float) $a[1], "{$label}: the second writer waited for the path lock");
    };

    // Part (a): two saves of the same path.
    $p = $s->path([$c[1]], 'X02 a');
    $results = run_pair($s, make_barrier($s), 'a', ['--job=pathupdate', '--lpid=' . $p, '--courses=' . $c[2],
        '--point=locked', '--wait=3'], ['--mode=pathupdate', '--lpid=' . $p, '--courses=' . $c[3]]);
    $waited($results, '(a)');
    $consistent($p, '(a)', [$c[3]]);

    // Part (b): saved while the rebuild is under way.
    $p = $s->path([$c[1]], 'X02 b');
    run_pair(
        $s,
        make_barrier($s),
        'b',
        ['--job=rebuild', '--lpid=' . $p, '--point=listed', '--wait=8'],
        ['--mode=pathupdate', '--lpid=' . $p, '--courses=' . $c[4]]
    );
    $consistent($p, '(b)', [$c[4]]);

    // Part (c): deleted while the rebuild is under way.
    $p = $s->path([$c[1], $c[5]], 'X02 c');
    run_pair(
        $s,
        make_barrier($s),
        'c',
        ['--job=rebuild', '--lpid=' . $p, '--point=listed', '--wait=8'],
        ['--mode=pathdelete', '--lpid=' . $p]
    );
    $s->check(!$DB->record_exists('local_adele_learning_paths', ['id' => $p])
        && !$DB->record_exists('local_adele_lp_nodes', ['learningpathid' => $p]), '(c): path and rows gone, no error');

    // Part (d): the rebuild holds the lock of the path; a save waits and wins.
    $p = $s->path([$c[1]], 'X02 d');
    $results = run_pair(
        $s,
        make_barrier($s),
        'd',
        ['--job=rebuild', '--lpid=' . $p, '--point=locked', '--wait=3'],
        ['--mode=pathupdate', '--lpid=' . $p, '--courses=' . $c[2] . ',' . $c[5]]
    );
    $waited($results, '(d)');
    $consistent($p, '(d)', [$c[2], $c[5]]);

    // Part (e): two refreshes at once, after a write past local_adele that the index does not know yet.
    $p = $s->path([$c[1]], 'X02 e');
    $DB->set_field('local_adele_learning_paths', 'json', \tool_adeleautogroup_adele_world::json([$c[3], $c[4]]), ['id' => $p]);
    $results = run_pair(
        $s,
        make_barrier($s),
        'e',
        ['--job=refresh', '--lpid=' . $p, '--point=locked', '--wait=3'],
        ['--mode=refresh', '--lpid=' . $p]
    );
    $waited($results, '(e)');
    $s->check(strpos($results['runner'] . $results['worker'], 'uplicate') === false, '(e): no duplicate key');
    $consistent($p, '(e)', [$c[3], $c[4]]);
}

/**
 * A fingerprint of tables (rows ordered by id), to show that nothing was written.
 *
 * @param string[] $tables Tables without prefix.
 * @return string[] table => sha1 of its rows
 */
function fingerprint(array $tables): array {
    global $DB;
    $out = [];
    foreach ($tables as $table) {
        $out[$table] = sha1(json_encode(array_values($DB->get_records($table, null, 'id'))));
    }
    return $out;
}

/**
 * X03 - the preview reads, it never writes (re-audit 2026120101, N04; Pflichtenheft 7, T21), also on
 * a deliberately stale index: a row of a path whose JSON does not name the course, and a path whose
 * row is missing (both written past local_adele). The inverse API leaves the stale hit out, misses
 * the unindexed path until it is refreshed, and the preview changes no table - no index row, no
 * group, no membership, nothing of the tool.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_x03(scenario $s): void {
    global $DB;
    $z = $s->course('X03 Z');
    $h = $s->course('X03 H');
    $other = $s->course('X03 Anderer');
    $p = $s->path([$z], 'X03 richtig');
    $stale = $s->path([$other], 'X03 veraltet');
    $missing = $s->path([$other], 'X03 fehlend');
    $s->embed($p, $h);
    $s->embed($missing, $h);
    $s->learner($p, $h);
    course_config::set_roles($z, true, false);
    $s->rule($z, ['mode' => 'per_path', 'groupingmode' => 'none']);
    // Past local_adele (test data): a stale row, and a path naming Z whose row is not there.
    $DB->insert_record('local_adele_lp_nodes', (object) ['learningpathid' => $stale, 'courseid' => $z, 'timemodified' => time()]);
    $DB->set_field('local_adele_learning_paths', 'json', \tool_adeleautogroup_adele_world::json([$z]), ['id' => $missing]);
    $tables = ['local_adele_lp_nodes', 'local_adele_learning_paths', 'groups', 'groups_members', 'groupings',
        'groupings_groups', 'tool_adeleautogroup_course', 'tool_adeleautogroup_rule', 'tool_adeleautogroup_target',
        'tool_adeleautogroup_member', 'tool_adeleautogroup_source', 'tool_adeleautogroup_struct', 'tool_adeleautogroup_run',
        'tool_adeleautogroup_hold'];
    $before = fingerprint($tables);
    $api = \local_adele\enrol_state::get_learningpaths_with_node_course($z);
    $s->note('API: ' . implode(',', $api));
    $s->check($api === [$p], 'the API answers the indexed path only: the stale hit is left out, the unindexed path missing');
    $preview = $s->preview($z);
    $s->note('preview: ' . json_encode($preview->counts));
    $after = fingerprint($tables);
    $changed = array_keys(array_filter($tables, fn($t) => $before[$t] !== $after[$t]));
    $s->check($changed === [], 'API and preview wrote nothing' . ($changed ? ' (changed: ' . implode(',', $changed) . ')' : ''));
    $s->check((int) ($preview->counts['added'] ?? 0) === 1, 'the preview still plans the learner of the indexed path');
    // The maintenance path puts it right.
    \local_adele\node_index::rebuild();
    $api = \local_adele\enrol_state::get_learningpaths_with_node_course($z);
    sort($api);
    $expected = [$p, $missing];
    sort($expected);
    $s->check($api === $expected, 'after the rebuild: the unindexed path is found, the stale row is gone');
}

/**
 * U03, first phase - on the previous build (re-audit 2026120101, N02): a course with a rule whose
 * removal is on (G1) and one whose removal is off (G0), three people in both groups:
 * A - the tool's own rows; C - marked rows of exactly the second of the installation and of the
 * record (as a reused itemid of an earlier installation would look); D - removed and added again
 * by hand (no marker). The ids of the native rows are kept for the comparison after the upgrade.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u03a(scenario $s): void {
    global $DB;
    $z = $s->course('U03 Z');
    $h = $s->course('U03 H');
    $lp = $s->path([$z], 'U03 Pfad');
    $s->embed($lp, $h);
    $g1 = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'U03 G1 entfernen an'])->id;
    $g0 = (int) $s->gen->create_group(['courseid' => $z, 'name' => 'U03 G0 entfernen aus'])->id;
    $people = [];
    foreach (['a', 'c', 'd'] as $k) {
        $people[$k] = $s->learner($lp, $h);
        $s->gen->enrol_user($people[$k], $z, 'student', 'manual');
    }
    course_config::set_roles($z, true, false);
    $s->rule($z, ['groupid' => $g1, 'lpid' => $lp, 'removepolicy' => 1]);
    $s->rule($z, ['groupid' => $g0, 'lpid' => $lp, 'removepolicy' => 0]);
    $s->activate($z);
    $s->cron('aktivierung');
    foreach ([$g1, $g0] as $g) {
        groups_remove_member($g, $people['d']);
        groups_add_member($g, $people['d']);
    }
    $s->cron('d-von-hand');
    // C: test data of the disposable site - the marked row and the record of exactly the second the
    // tool was installed in (the previous build's own rule accepts it; no proof is possible).
    $installed = (int) $DB->get_field_sql("SELECT MAX(timemodified) FROM {upgrade_log}
        WHERE plugin = 'tool_adeleautogroup' AND info = 'Starting plugin installation'");
    $s->note("installation of the tool started at {$installed}");
    foreach ([$g1, $g0] as $g) {
        $DB->set_field('groups_members', 'timeadded', $installed, ['groupid' => $g, 'userid' => $people['c']]);
        $DB->set_field('tool_adeleautogroup_member', 'timecreated', $installed, ['groupid' => $g, 'userid' => $people['c']]);
    }
    $snap = $s->snapshot($z, 'vor-upgrade');
    $rows = [];
    foreach ([$g1, $g0] as $g) {
        foreach ($people as $k => $u) {
            $core = $s->core_member($snap, $g, $u);
            $rows["{$g}:{$k}"] = $core[0] ?? null;
            $s->check($core !== null, "before: {$k} is in group {$g}");
        }
        $s->check(($s->ledger($snap, $g, $people['d'])[4] ?? '') === 'foreign', "before: D's own membership in {$g}");
    }
    $s->put_state('U03', ['z' => $z, 'lp' => $lp, 'g1' => $g1, 'g0' => $g0, 'people' => $people, 'rows' => $rows,
        'installed' => $installed]);
}

/**
 * U03, second phase - after the upgrade: A's rows are proven and taken over, C's are UNCLEAR
 * (treated as foreign, named on the course page), D's stay the person's own. When the phases end,
 * only A's row in the group with removal on goes; every other native row stays exactly as it was.
 *
 * @param scenario $s The scenario.
 * @return void
 */
function scenario_u03b(scenario $s): void {
    global $DB;
    $st = $s->get_state('U03');
    $z = (int) $st['z'];
    $p = $st['people'];
    foreach (['g1', 'g0'] as $gk) {
        $g = (int) $st[$gk];
        $gmid = fn(string $k) => (int) $DB->get_field('tool_adeleautogroup_member', 'gmid', ['groupid' => $g, 'userid' => $p[$k]]);
        $s->check($gmid('a') === (int) $st['rows']["{$g}:a"], "{$gk}: A proven, the identity of its row is taken over");
        $s->check($gmid('c') === \tool_adeleautogroup\local\migration::UNCLEAR, "{$gk}: C unclear (same second)");
        $s->check($gmid('d') === 0, "{$gk}: D without marker, never taken over");
    }
    $unclear = $DB->count_records_select(
        'tool_adeleautogroup_member',
        'courseid = ? AND gmid = ?',
        [$z, \tool_adeleautogroup\local\migration::UNCLEAR]
    );
    $s->check($unclear === 2, 'the course page names 2 memberships of unclear origin');
    $s0 = $s->snapshot($z, 'nach-upgrade');
    foreach (['g1', 'g0'] as $gk) {
        $g = (int) $st[$gk];
        $s->check(($s->ledger($s0, $g, $p['c'])[4] ?? '') === 'foreign', "{$gk}: C is foreign right after the upgrade");
    }
    actions::perform($z, 'runnow');
    $s->cron('erster-lauf');
    $s1 = $s->snapshot($z, 'erster-lauf');
    foreach (['g1', 'g0'] as $gk) {
        $g = (int) $st[$gk];
        $s->check(($s->ledger($s1, $g, $p['c'])[4] ?? '') === 'foreign', "{$gk}: C is treated as foreign");
        $s->check(($s->ledger($s1, $g, $p['a'])[4] ?? '') === 'managed', "{$gk}: A stays managed");
    }
    foreach ($p as $u) {
        $s->enrolment($s->adele_ue((int) $st['lp'], $z, $u), null);
    }
    $s->cron('phasen-enden');
    $s2 = $s->snapshot($z, 'phasen-enden');
    foreach (['g1', 'g0'] as $gk) {
        $g = (int) $st[$gk];
        foreach ($p as $k => $u) {
            $core = $s->core_member($s2, $g, $u);
            if ($gk === 'g1' && $k === 'a') {
                $s->check($core === null, 'G1 (removal on): the proven own row of A goes');
            } else {
                $s->check(
                    ($core[0] ?? null) === $st['rows']["{$g}:{$k}"],
                    "{$gk}: {$k}'s native row is exactly as before the upgrade"
                );
            }
        }
    }
}
