<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * CLI seed for the tool_adeleautogroup Playwright tests.
 *
 * Builds an ADELE world the way ADELE builds it: a learning path whose node course is the target
 * course Z, embedded with mod_adele in a host course H; three learners with an own enrolment in H
 * whose path makes enrol_adele enrol them in Z; a teacher of Z; two empty groups G1, G2 in Z.
 * Z is NOT activated - the browser does that, after the preview. Prints shell "export" lines.
 *
 * Every run creates new courses and users (unique suffix), so runs never share state.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->libdir . '/enrollib.php');

$suffix = substr(md5(uniqid('', true)), 0, 6);
$password = getenv('ADELEAUTOGROUP_E2E_PASS') ?: 'AutoGroup-E2E-1!';
$category = \core_course_category::get_default();
$z = create_course((object) ['fullname' => "Statistik Grundlagen {$suffix}", 'shortname' => "AGZ{$suffix}",
    'category' => $category->id]);
$h = create_course((object) ['fullname' => "Einführungswoche {$suffix}", 'shortname' => "AGH{$suffix}",
    'category' => $category->id]);

$user = function (string $username, string $firstname, string $lastname) use ($password, $CFG): int {
    return (int) user_create_user((object) [
        'username' => $username, 'password' => $password, 'firstname' => $firstname, 'lastname' => $lastname,
        'email' => "{$username}@example.invalid", 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
    ], true, false);
};
$manual = enrol_get_plugin('manual');
$enrol = function (int $userid, \stdClass $course, string $role) use ($manual, $DB): void {
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $manual->enrol_user($instance, $userid, (int) $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST));
};

$teacher = $user("agteacher{$suffix}", 'Tara', 'Teacher');
$enrol($teacher, $z, 'editingteacher');

// The path: Z is its only (starting) node; embedded in H.
$json = ['tree' => ['nodes' => [[
    'id' => 'dndnode_1', 'type' => 'courseNode', 'parentCourse' => ['starting_node'],
    'data' => ['course_node_id' => [(int) $z->id]],
]], 'edges' => []]];
$lpid = (int) $DB->insert_record('local_adele_learning_paths', (object) [
    'name' => "Lernpfad Statistik {$suffix}", 'description' => '', 'timecreated' => time(), 'timemodified' => time(),
    'createdby' => get_admin()->id, 'json' => json_encode($json),
]);
$DB->insert_record('adele', (object) [
    'course' => $h->id, 'name' => 'Lernpfad', 'intro' => '', 'introformat' => 1, 'learningpathid' => $lpid,
    'participantslist' => '1', 'hostenrolmentmode' => 'visible', 'userlist' => 1, 'view' => 1,
    'timecreated' => time(), 'timemodified' => time(),
]);

$learners = [];
foreach ([['Lena', 'Lernt'], ['Max', 'Muster'], ['Nora', 'Neu']] as $i => [$first, $last]) {
    $id = $user("aglearner{$i}{$suffix}", $first, $last);
    $enrol($id, $h, 'student');
    $json['user_path_relation'] = ['dndnode_1' => ['feedback' => ['status' => 'accessible']]];
    $existing = $DB->get_record('local_adele_path_user', ['learning_path_id' => $lpid, 'user_id' => $id, 'status' => 'active']);
    if ($existing) {
        $DB->set_field('local_adele_path_user', 'json', json_encode($json), ['id' => $existing->id]);
    } else {
        $DB->insert_record('local_adele_path_user', (object) [
            'user_id' => $id, 'course_id' => 0, 'learning_path_id' => $lpid, 'status' => 'active', 'timecreated' => time(),
            'timemodified' => time(), 'createdby' => $id, 'json' => json_encode($json),
        ]);
    }
    \enrol_adele\local\reconciler::reconcile_user($lpid, $id);
    $learners[] = "{$first} {$last}";
}
$g1 = groups_create_group((object) ['courseid' => $z->id, 'name' => "Übungsgruppe A {$suffix}"]);
$g2 = groups_create_group((object) ['courseid' => $z->id, 'name' => "Übungsgruppe B {$suffix}"]);
// Nothing of this may have queued work for the tool: Z is not active.

$out = [
    'ADELEAUTOGROUP_BASE_URL' => $CFG->wwwroot,
    'ADELEAUTOGROUP_MOODLE_ROOT' => $CFG->dirroot,
    'ADELEAUTOGROUP_COURSE_ID' => $z->id,
    'ADELEAUTOGROUP_COURSE_NAME' => $z->fullname,
    'ADELEAUTOGROUP_HOST_ID' => $h->id,
    'ADELEAUTOGROUP_LP_ID' => $lpid,
    'ADELEAUTOGROUP_LP_NAME' => "Lernpfad Statistik {$suffix}",
    'ADELEAUTOGROUP_G1_ID' => $g1,
    'ADELEAUTOGROUP_G1_NAME' => "Übungsgruppe A {$suffix}",
    'ADELEAUTOGROUP_G2_ID' => $g2,
    'ADELEAUTOGROUP_G2_NAME' => "Übungsgruppe B {$suffix}",
    'ADELEAUTOGROUP_TEACHER' => "agteacher{$suffix}",
    'ADELEAUTOGROUP_PASS' => $password,
    'ADELEAUTOGROUP_LEARNERS' => implode('|', $learners),
];
foreach ($out as $key => $value) {
    echo "export {$key}=" . escapeshellarg((string) $value) . "\n";
}
