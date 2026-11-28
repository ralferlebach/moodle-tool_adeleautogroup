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

use tool_adeleautogroup\task\reconcile_course;

/**
 * The state changing actions of the course page. The page checks sesskey and capabilities; the
 * checks are repeated here, so no other caller can skip them (T16).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actions {
    /** @var string[] The actions there are. */
    const ACTIONS = ['activate', 'deactivate', 'runnow', 'togglerule', 'deleterule', 'resetexception',
        'toggletargetrole', 'togglehostrole'];

    /**
     * Carry out an action.
     *
     * @param int $courseid The course.
     * @param string $action The action.
     * @param array $params ruleid, memberid, confirm.
     * @return string The message to show.
     */
    public static function perform(int $courseid, string $action, array $params = []): string {
        global $DB;
        $context = \context_course::instance($courseid);
        require_capability('tool/adeleautogroup:manage', $context);
        require_capability('moodle/course:managegroups', $context);
        if (!in_array($action, self::ACTIONS, true)) {
            throw new \moodle_exception('invalidaction', 'tool_adeleautogroup');
        }
        $config = course_config::get_or_default($courseid);
        switch ($action) {
            case 'activate':
                // Only from the confirmation under the preview (D10).
                if (empty($params['confirm'])) {
                    throw new \moodle_exception('activate_needsconfirm', 'tool_adeleautogroup');
                }
                (new adele_adapter())->assert_available();
                $config = course_config::activate($courseid);
                reconcile_course::queue($courseid, (int) $config->revision, 'activation');
                return get_string('activated', 'tool_adeleautogroup');
            case 'deactivate':
                course_config::deactivate($courseid);
                return get_string('deactivated', 'tool_adeleautogroup');
            case 'runnow':
                if (!(int) $config->enabled) {
                    throw new \moodle_exception('notactive', 'tool_adeleautogroup');
                }
                reconcile_course::queue($courseid, (int) $config->revision, 'manual');
                return get_string('queued', 'tool_adeleautogroup');
            case 'toggletargetrole':
                course_config::set_roles($courseid, !(int) $config->targetrole, (bool) (int) $config->hostrole);
                self::requeue($courseid);
                return get_string('changessaved');
            case 'togglehostrole':
                course_config::set_roles($courseid, (bool) (int) $config->targetrole, !(int) $config->hostrole);
                self::requeue($courseid);
                return get_string('changessaved');
            case 'togglerule':
            case 'deleterule':
                $rule = rules::get_rule($courseid, (int) ($params['ruleid'] ?? 0));
                if (!$rule) {
                    throw new \moodle_exception('invalidrecord', 'error');
                }
                if ($action === 'togglerule') {
                    rules::set_enabled($rule, !(int) $rule->enabled);
                } else {
                    // Groups and memberships stay (D06).
                    rules::delete($rule);
                }
                self::requeue($courseid);
                return get_string('changessaved');
            case 'resetexception':
                $m = $DB->get_record('tool_adeleautogroup_member', ['id' => (int) ($params['memberid'] ?? 0),
                    'courseid' => $courseid, 'status' => reconciler::EXCLUDED]);
                if (!$m) {
                    throw new \moodle_exception('invalidrecord', 'error');
                }
                self::reset_exception($m);
                self::requeue($courseid);
                return get_string('exceptionreset', 'tool_adeleautogroup');
        }
        return '';
    }

    /**
     * Reset a manual exception: the phase ends, the next qualifying enrolment may add the person again.
     *
     * @param \stdClass $m The member record (status excluded).
     * @return void
     */
    public static function reset_exception(\stdClass $m): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('tool_adeleautogroup_member', (object) ['id' => $m->id, 'status' => reconciler::ENDED,
            'timemodified' => time()]);
        $DB->delete_records('tool_adeleautogroup_source', ['memberid' => $m->id]);
        $transaction->allow_commit();
        \tool_adeleautogroup\event\exception_reset::create([
            'context' => \context_course::instance((int) $m->courseid),
            'objectid' => $m->id,
            'relateduserid' => (int) $m->userid,
            'other' => ['groupid' => (int) $m->groupid],
        ])->trigger();
    }

    /**
     * Queue a run of an active course after a change of its configuration.
     *
     * @param int $courseid The course.
     * @return void
     */
    private static function requeue(int $courseid): void {
        $config = course_config::get($courseid);
        if ($config && (int) $config->enabled === 1) {
            reconcile_course::queue($courseid, (int) $config->revision, 'manual');
        }
    }
}
