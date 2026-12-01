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
 * World A for audit.spec.js: target course ZA of a path embedded in a visible host and in a HIDDEN
 * host, learners in both; a course the teacher has no role in, with a rule (foreign ids).
 *
 * World R for repair.spec.js: a rule on an existing group, a replacement group (P0-03).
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
require_once(__DIR__ . '/../fixtures/adele_world.php');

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

// The path: Z is its only (starting) node; embedded in H. The fixture of every test level.
$world = 'tool_adeleautogroup_adele_world';
$lpid = $world::path([(int) $z->id], "Lernpfad Statistik {$suffix}");
$world::embed($lpid, (int) $h->id);

$learners = [];
foreach ([['Lena', 'Lernt'], ['Max', 'Muster'], ['Nora', 'Neu']] as $i => [$first, $last]) {
    $id = $user("aglearner{$i}{$suffix}", $first, $last);
    $enrol($id, $h, 'student');
    $world::grant($lpid, $id);
    $learners[] = "{$first} {$last}";
}
// World A (audit.spec.js, audit 01.12.2026): its own target course, a visible and a HIDDEN host
// of one path, learners in both; a course the teacher has no role in, with a rule of its own.
$za = create_course((object) ['fullname' => "Audit Zielkurs {$suffix}", 'shortname' => "AGA{$suffix}",
    'category' => $category->id]);
$ha = create_course((object) ['fullname' => "Audit Host {$suffix}", 'shortname' => "AGAH{$suffix}",
    'category' => $category->id]);
$hiddenname = "Verborgener Host QX7 {$suffix}";
$hh = create_course((object) ['fullname' => $hiddenname, 'shortname' => "AGHH{$suffix}", 'category' => $category->id,
    'visible' => 0]);
$enrol($teacher, $za, 'editingteacher');
$lpaname = "Audit Pfad {$suffix}";
$lpa = $world::path([(int) $za->id], $lpaname);
foreach ([$ha, $hh] as $host) {
    $world::embed($lpa, (int) $host->id);
}
foreach ([['Anna', 'Audit', $ha], ['Ben', 'Audit', $ha], ['Cleo', 'Verborgen', $hh]] as $i => [$first, $last, $host]) {
    $id = $user("agaudit{$i}{$suffix}", $first, $last);
    $enrol($id, $host, 'student');
    $world::grant($lpa, $id);
}
$foreign = create_course((object) ['fullname' => "Fremdkurs {$suffix}", 'shortname' => "AGF{$suffix}",
    'category' => $category->id]);
$foreigngroup = groups_create_group((object) ['courseid' => $foreign->id, 'name' => "Fremdgruppe {$suffix}"]);
\tool_adeleautogroup\local\course_config::set_roles((int) $foreign->id, true, false);
$foreignrule = \tool_adeleautogroup\local\rules::save((object) ['id' => 0, 'courseid' => (int) $foreign->id,
    'role' => 'target', 'mode' => 'existing', 'groupid' => $foreigngroup, 'lpid' => $lpid, 'hostid' => 0,
    'groupingmode' => 'none', 'groupingid' => 0, 'groupingname' => '', 'removepolicy' => 0, 'enabled' => 1,
    'lpfilter' => [], 'hostfilter' => []]);

// World R (repair.spec.js, re-audit 01.12.2026, P0-03): a rule "existing group" on a group of its
// own course, a replacement group; the browser activates, deletes the group in Moodle, repairs.
$zr = create_course((object) ['fullname' => "Reparatur Zielkurs {$suffix}", 'shortname' => "AGR{$suffix}",
    'category' => $category->id]);
$hr = create_course((object) ['fullname' => "Reparatur Host {$suffix}", 'shortname' => "AGRH{$suffix}",
    'category' => $category->id]);
$enrol($teacher, $zr, 'editingteacher');
$lpr = $world::path([(int) $zr->id], "Reparatur Pfad {$suffix}");
$world::embed($lpr, (int) $hr->id);
$rlearner = $user("agrepair{$suffix}", 'Rita', 'Repariert');
$enrol($rlearner, $hr, 'student');
$world::grant($lpr, $rlearner);
$rgroup = groups_create_group((object) ['courseid' => $zr->id, 'name' => "Seminar R {$suffix}"]);
groups_create_group((object) ['courseid' => $zr->id, 'name' => "Ersatz R {$suffix}"]);
\tool_adeleautogroup\local\course_config::set_roles((int) $zr->id, true, false);
\tool_adeleautogroup\local\rules::save((object) ['id' => 0, 'courseid' => (int) $zr->id,
    'role' => 'target', 'mode' => 'existing', 'groupid' => $rgroup, 'lpid' => $lpr, 'hostid' => 0,
    'groupingmode' => 'none', 'groupingid' => 0, 'groupingname' => '', 'removepolicy' => 0, 'enabled' => 1,
    'lpfilter' => [], 'hostfilter' => []]);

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
    'ADELEAUTOGROUP_LEARNER_USER' => "aglearner0{$suffix}",
    'ADELEAUTOGROUP_A_COURSE_ID' => $za->id,
    'ADELEAUTOGROUP_A_HOST_ID' => $ha->id,
    'ADELEAUTOGROUP_A_HIDDEN_ID' => $hh->id,
    'ADELEAUTOGROUP_A_HIDDEN_NAME' => $hiddenname,
    'ADELEAUTOGROUP_A_LP_ID' => $lpa,
    'ADELEAUTOGROUP_A_LP_NAME' => $lpaname,
    'ADELEAUTOGROUP_FOREIGN_ID' => $foreign->id,
    'ADELEAUTOGROUP_FOREIGN_RULE_ID' => $foreignrule,
    'ADELEAUTOGROUP_R_COURSE_ID' => $zr->id,
    'ADELEAUTOGROUP_R_GROUP_ID' => $rgroup,
    'ADELEAUTOGROUP_R_GROUP_NAME' => "Seminar R {$suffix}",
    'ADELEAUTOGROUP_R_REPLACEMENT_NAME' => "Ersatz R {$suffix}",
    'ADELEAUTOGROUP_R_LEARNER' => 'Rita Repariert',
];
foreach ($out as $key => $value) {
    echo "export {$key}=" . escapeshellarg((string) $value) . "\n";
}
