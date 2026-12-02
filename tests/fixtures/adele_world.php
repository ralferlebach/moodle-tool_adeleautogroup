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
 * One fixture of the ADELE world for every test level of the tool (PHPUnit, Behat, integration,
 * Playwright seed): a learning path with node courses (and its row in local_adele's inverse node
 * index), its embedding in a host course, a learner's accessible path - and enrol_adele's own
 * reconciliation, which creates the ADELE enrolments. Only ADELE's own code decides who is enrolled.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_adeleautogroup_adele_world {
    /**
     * A learning path with one node per course, the first one as starting node.
     *
     * @param int[] $nodecourseids Node courses.
     * @param string $name Name.
     * @return int The path.
     */
    public static function path(array $nodecourseids, string $name = 'Pfad'): int {
        global $DB;
        $lpid = (int) $DB->insert_record('local_adele_learning_paths', (object) [
            'name' => $name,
            'description' => '',
            'timecreated' => time(),
            'timemodified' => time(),
            'createdby' => get_admin()->id,
            'json' => self::json($nodecourseids),
        ]);
        // Written past local_adele's API: keep its inverse node index, as its contract asks (from
        // local_adele 2026120101; an older local_adele - the upgrade scenarios - has none).
        if (class_exists('\\local_adele\\node_index')) {
            \local_adele\node_index::refresh($lpid);
        }
        return $lpid;
    }

    /**
     * The JSON of a path with one node per course, the first one as starting node.
     *
     * @param int[] $nodecourseids Node courses.
     * @return string
     */
    public static function json(array $nodecourseids): string {
        $nodes = [];
        foreach (array_values($nodecourseids) as $i => $courseid) {
            $nodes[] = [
                'id' => 'dndnode_' . ($i + 1),
                'type' => 'courseNode',
                'parentCourse' => $i === 0 ? ['starting_node'] : [],
                'data' => ['course_node_id' => [(int) $courseid]],
            ];
        }
        return json_encode(['tree' => ['nodes' => $nodes, 'edges' => []]]);
    }

    /**
     * Embed a learning path in a host course with a mod_adele activity.
     *
     * @param int $lpid The path.
     * @param int $hostid The host course.
     * @param string $participantslist mod_adele's subscription options.
     * @return int The activity record.
     */
    public static function embed(int $lpid, int $hostid, string $participantslist = '1'): int {
        global $DB;
        return (int) $DB->insert_record('adele', (object) [
            'course' => $hostid,
            'name' => 'LP',
            'intro' => '',
            'introformat' => 1,
            'learningpathid' => $lpid,
            'participantslist' => $participantslist,
            'hostenrolmentmode' => 'visible',
            'userlist' => 1,
            'view' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Give a user an active path with every node accessible and let enrol_adele enrol them.
     *
     * @param int $lpid The path.
     * @param int $userid The user.
     * @return void
     */
    public static function grant(int $lpid, int $userid): void {
        global $DB;
        $lp = $DB->get_record('local_adele_learning_paths', ['id' => $lpid], '*', MUST_EXIST);
        $json = json_decode($lp->json, true);
        foreach ($json['tree']['nodes'] as $node) {
            $json['user_path_relation'][$node['id']] = ['feedback' => ['status' => 'accessible']];
        }
        $existing = $DB->get_record('local_adele_path_user', ['learning_path_id' => $lpid, 'user_id' => $userid,
            'status' => 'active']);
        if ($existing) {
            $DB->set_field('local_adele_path_user', 'json', json_encode($json), ['id' => $existing->id]);
        } else {
            $DB->insert_record('local_adele_path_user', (object) [
                'user_id' => $userid, 'course_id' => 0, 'learning_path_id' => $lpid, 'status' => 'active',
                'timecreated' => time(), 'timemodified' => time(), 'createdby' => $userid, 'json' => json_encode($json),
            ]);
        }
        \enrol_adele\local\reconciler::reconcile_user($lpid, $userid);
    }
}
