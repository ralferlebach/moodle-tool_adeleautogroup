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

use enrol_adele\local\instance_manager;
use local_adele\enrol_state;

/**
 * The one read facade onto the ADELE plugins (Pflichtenheft 2.2).
 *
 * Every question this tool asks about learning paths, embeddings and ADELE enrolments goes
 * through here, so that the rule engine never depends on another plugin's internals and a change
 * there is a change in one class. Nothing here writes, anywhere.
 *
 * What comes from which plugin:
 * - course to learning paths in which it is a node course: local_adele\enrol_state::
 *   get_learningpaths_with_node_course() (local_adele #20, from 2026120100);
 * - learning paths to host courses: local_adele\enrol_state::get_host_embeddings_for_paths() (one
 *   query for all paths; one entry per activity, deduplicated here);
 * - learning path names: local_adele\enrol_state::get_learningpath_names();
 * - host course to learning paths: local_adele\enrol_state::get_learningpaths_embedded_in_course();
 * - which enrol_adele instance is what: enrol_adele\local\instance_manager::KIND_* (customint1 is
 *   the learning path, customint2 the kind; KIND_TEACHER is no path enrolment and never read);
 * - an independent, effective enrolment of one's own and taking part as a participant: the one
 *   definition in local_adele\enrol_state::effective_enrolment_sql() and participant_roleids().
 *
 * No table of another plugin is read directly for structure any more (audit 01.12.2026, AG-04);
 * the enrolment and role reads below are core tables, with ADELE's definitions.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class adele_adapter {
    /** @var int The ADELE build this adapter is released with (lockstep, local_adele #21; read API of local_adele #20). */
    const MIN_VERSION = 2026120400;

    /** @var int How many ids go into one IN (...) list. */
    const CHUNK = 1000;

    /** @var array Cache: learning path id => host course ids. */
    private $hosts = [];

    /**
     * Make sure the ADELE plugins can be read; throw otherwise.
     *
     * @throws adapter_unavailable
     * @return void
     */
    public function assert_available(): void {
        $plugins = \core_plugin_manager::instance();
        foreach (['local_adele', 'mod_adele', 'enrol_adele'] as $component) {
            $info = $plugins->get_plugin_info($component);
            if (!$info || empty($info->versiondb)) {
                throw new adapter_unavailable("{$component} is not installed");
            }
            if ((int) $info->versiondb < self::MIN_VERSION) {
                throw new adapter_unavailable("{$component} {$info->versiondb} is older than " . self::MIN_VERSION);
            }
        }
        if (
            !class_exists(enrol_state::class) || !class_exists(instance_manager::class)
            || !method_exists(enrol_state::class, 'get_learningpaths_with_node_course')
        ) {
            throw new adapter_unavailable('the ADELE read API is not loadable');
        }
        if (!enrol_is_enabled('adele')) {
            // Switched off: ADELE neither grants nor withdraws anything; what it says now is not
            // the state its enrolments will be in (T15).
            throw new adapter_unavailable('enrol_adele is disabled');
        }
    }

    /**
     * Learning paths in which a course is a node course, enrolled or not (T01).
     *
     * @param int $courseid The course.
     * @return int[] Learning path ids, ascending.
     */
    public function paths_with_node_course(int $courseid): array {
        $result = array_values(array_unique(array_map('intval', enrol_state::get_learningpaths_with_node_course($courseid))));
        sort($result);
        return $result;
    }

    /**
     * Learning paths embedded in a course by a mod_adele activity.
     *
     * @param int $courseid The host course.
     * @return int[] Learning path ids, ascending.
     */
    public function paths_embedded_in(int $courseid): array {
        $result = array_values(array_unique(array_map('intval', enrol_state::get_learningpaths_embedded_in_course($courseid))));
        sort($result);
        return $result;
    }

    /**
     * Host courses of learning paths: every course with an activity embedding the path,
     * deduplicated; all paths in one query.
     *
     * @param int[] $lpids Learning paths.
     * @return array lpid => int[] course ids, ascending (every given path, empty if none)
     */
    public function hosts_of_paths(array $lpids): array {
        $missing = array_values(array_diff(array_unique(array_map('intval', $lpids)), array_keys($this->hosts)));
        if ($missing) {
            $embeddings = enrol_state::get_host_embeddings_for_paths($missing);
            foreach ($missing as $lpid) {
                $hosts = array_values(array_unique(array_map(fn($e) => (int) $e['courseid'], $embeddings[$lpid] ?? [])));
                sort($hosts);
                $this->hosts[$lpid] = $hosts;
            }
        }
        $result = [];
        foreach ($lpids as $lpid) {
            $result[(int) $lpid] = $this->hosts[(int) $lpid];
        }
        return $result;
    }

    /**
     * Every course a learning path concerns: its node courses and its host courses. Used to route
     * an event of a path to courses that have no stored route to it yet (a new path, a new node).
     *
     * @param int $lpid The learning path.
     * @return int[] Course ids.
     */
    public function courses_of_path(int $lpid): array {
        $courses = enrol_state::get_node_courseids_of_learningpath($lpid);
        foreach ($this->hosts_of_paths([$lpid])[$lpid] as $hostid) {
            $courses[] = $hostid;
        }
        return array_values(array_unique(array_map('intval', $courses)));
    }

    /**
     * Names of learning paths.
     *
     * @param int[] $lpids Learning path ids.
     * @return string[] Learning path id => name (missing paths are left out).
     */
    public function path_names(array $lpids): array {
        return enrol_state::get_learningpath_names($lpids);
    }

    /**
     * Whether a person holds any ADELE enrolment (target or host kind) in a course, in any state.
     *
     * @param int $courseid The course.
     * @param int $userid The person.
     * @return bool
     */
    public function has_adele_enrolment(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND e.enrol = 'adele' AND e.customint2 IN (:kt, :kh) AND ue.userid = :userid",
            ['courseid' => $courseid, 'userid' => $userid, 'kt' => instance_manager::KIND_TARGET,
                'kh' => instance_manager::KIND_HOST]
        );
    }

    /**
     * The ADELE enrolments (target or host kind) of people in a course, in every state.
     *
     * @param int $courseid The course.
     * @param int[] $userids The people.
     * @return int[][] userid => ue ids, ascending
     */
    public function adele_ueids(int $courseid, array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        $result = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $params += ['courseid' => $courseid, 'kt' => instance_manager::KIND_TARGET, 'kh' => instance_manager::KIND_HOST];
            $rs = $DB->get_recordset_sql(
                "SELECT ue.id, ue.userid FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :courseid AND e.enrol = 'adele' AND e.customint2 IN (:kt, :kh) AND ue.userid {$insql}
               ORDER BY ue.id",
                $params
            );
            foreach ($rs as $row) {
                $result[(int) $row->userid][] = (int) $row->id;
            }
            $rs->close();
        }
        return $result;
    }

    /**
     * The ADELE enrolments of one kind in a course for the given learning paths, in every state.
     *
     * @param int $courseid The course.
     * @param int $kind instance_manager::KIND_TARGET or KIND_HOST - never KIND_TEACHER.
     * @param int[] $lpids Learning paths.
     * @return \stdClass[] ueid => {id, userid, lpid, effective}
     */
    public function adele_enrolments(int $courseid, int $kind, array $lpids): array {
        global $DB;
        if (!in_array($kind, [instance_manager::KIND_TARGET, instance_manager::KIND_HOST], true)) {
            throw new \coding_exception('Only target and host enrolments are learning path enrolments.');
        }
        $lpids = array_values(array_unique(array_map('intval', $lpids)));
        if (!$lpids) {
            return [];
        }
        $now = \core\di::get(\core\clock::class)->time();
        [$insql, $params] = $DB->get_in_or_equal($lpids, SQL_PARAMS_NAMED, 'lp');
        $params += ['courseid' => $courseid, 'kind' => $kind];
        $rs = $DB->get_recordset_sql(
            "SELECT ue.id, ue.userid, ue.status, ue.timestart, ue.timeend, e.customint1 AS lpid, e.status AS estatus
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND e.enrol = 'adele' AND e.customint2 = :kind AND e.customint1 {$insql}",
            $params
        );
        $result = [];
        foreach ($rs as $row) {
            $result[(int) $row->id] = (object) [
                'id' => (int) $row->id,
                'userid' => (int) $row->userid,
                'lpid' => (int) $row->lpid,
                'effective' => self::is_effective($row, $now),
            ];
        }
        $rs->close();
        return $result;
    }

    /**
     * The independent enrolments (not made by ADELE) of the given users in a host course, in
     * every state, with whether each one counts as effective by local_adele's definition.
     *
     * @param int $courseid The host course.
     * @param int[] $userids Users.
     * @return array userid => [ueid => bool effective]
     */
    public function independent_enrolments(int $courseid, array $userids): array {
        global $DB;
        $result = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userids))), self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            $params['courseid'] = $courseid;
            $rows = $DB->get_records_sql(
                "SELECT ue.id, ue.userid
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :courseid AND e.enrol <> 'adele' AND ue.userid {$insql}",
                $params
            );
            [$effsql, $effparams] = enrol_state::effective_enrolment_sql();
            $effective = $DB->get_fieldset_sql(
                "SELECT ue.id
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :courseid AND ue.userid {$insql} AND {$effsql}",
                $params + $effparams
            );
            $effective = array_flip(array_map('intval', $effective));
            foreach ($rows as $row) {
                $result[(int) $row->userid][(int) $row->id] = isset($effective[(int) $row->id]);
            }
        }
        return $result;
    }

    /**
     * Of the given users: those who take part in a course as participants by their own right -
     * a graded role there or above, not assigned by enrol_adele. The batch form of
     * local_adele\enrol_state::is_participant().
     *
     * @param int $courseid The course.
     * @param int[] $userids Users.
     * @return array userid => true
     */
    public function participants(int $courseid, array $userids): array {
        global $DB;
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        $roleids = enrol_state::participant_roleids();
        if (!$context || !$roleids) {
            return [];
        }
        $contextids = array_map('intval', explode('/', trim($context->path, '/')));
        $result = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userids))), self::CHUNK) as $chunk) {
            [$usql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
            [$csql, $cparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'ctx');
            [$rsql, $rparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'r');
            $ids = $DB->get_fieldset_sql(
                "SELECT DISTINCT ra.userid
                   FROM {role_assignments} ra
                  WHERE ra.userid {$usql} AND ra.contextid {$csql} AND ra.roleid {$rsql}
                        AND ra.component <> 'enrol_adele'",
                $params + $cparams + $rparams
            );
            foreach ($ids as $id) {
                $result[(int) $id] = true;
            }
        }
        return $result;
    }

    /**
     * Which of the given user enrolments still exist: a missing one is a final unenrolment, a
     * suspended or expired one is not (D03).
     *
     * @param int[] $ueids User enrolment ids.
     * @return array ueid => true
     */
    public function existing_enrolments(array $ueids): array {
        global $DB;
        $result = [];
        foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $ueids)))), self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ue');
            foreach ($DB->get_fieldset_select('user_enrolments', 'id', "id {$insql}", $params) as $id) {
                $result[(int) $id] = true;
            }
        }
        return $result;
    }

    /**
     * Whether a user enrolment row is effective: method enabled, enrolment active, inside its window.
     *
     * @param \stdClass $row With status, timestart, timeend, estatus.
     * @param int $now The time.
     * @return bool
     */
    private static function is_effective(\stdClass $row, int $now): bool {
        return (int) $row->estatus === ENROL_INSTANCE_ENABLED
            && (int) $row->status === ENROL_USER_ACTIVE
            && ((int) $row->timestart === 0 || (int) $row->timestart <= $now)
            && ((int) $row->timeend === 0 || (int) $row->timeend > $now);
    }
}
