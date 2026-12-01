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
 * The state changing actions of the course page. The page checks POST, sesskey and capabilities;
 * the capability checks are repeated here, so no other caller can skip them (T16).
 *
 * Every action that changes what a run would do goes through course_config::change() (course
 * lock, revision). Activating, deactivating, deleting a rule and resetting an exception need an
 * explicit confirmation; activating needs the confirmation under the preview of the current
 * revision, and a valid enabled rule (audit 01.12.2026, AG-02/AG-05).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actions {
    /** @var string[] The actions there are. */
    const ACTIONS = ['activate', 'deactivate', 'runnow', 'togglerule', 'deleterule', 'resetexception',
        'toggletargetrole', 'togglehostrole', 'reviewlegacy'];

    /** @var string[] The actions that need an explicit confirmation. */
    const CONFIRM = ['activate', 'deactivate', 'deleterule', 'resetexception', 'reviewlegacy'];

    /**
     * Carry out an action.
     *
     * @param int $courseid The course.
     * @param string $action The action.
     * @param array $params ruleid, memberid, confirm, revision.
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
        if (in_array($action, self::CONFIRM, true) && empty($params['confirm'])) {
            throw new \moodle_exception('needsconfirm', 'tool_adeleautogroup');
        }
        $config = course_config::get_or_default($courseid);
        switch ($action) {
            case 'activate':
                // Only from the confirmation under the preview of the current revision (D07, D10).
                if (!isset($params['revision']) || $params['revision'] === '' || $params['revision'] === null) {
                    throw new \moodle_exception('previewstale', 'tool_adeleautogroup');
                }
                $adapter = new adele_adapter();
                $adapter->assert_available();
                self::assert_configured($courseid, $adapter);
                $config = course_config::activate($courseid, (int) $params['revision']);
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
            case 'reviewlegacy':
                // E1: sources of unknown history are kept until a teacher asks for this review.
                $counts = course_config::change($courseid, fn() => (new reconciler())->review_legacy($courseid));
                self::requeue($courseid);
                return get_string('legacyreviewed', 'tool_adeleautogroup', (object) $counts);
            case 'resetexception':
                course_config::change($courseid, function () use ($DB, $courseid, $params) {
                    // Read under the lock: only an exception of this course that is still one.
                    $m = $DB->get_record('tool_adeleautogroup_member', ['id' => (int) ($params['memberid'] ?? 0),
                        'courseid' => $courseid, 'status' => reconciler::EXCLUDED]);
                    if (!$m) {
                        throw new \moodle_exception('invalidrecord', 'error');
                    }
                    self::reset_exception($m);
                });
                self::requeue($courseid);
                return get_string('exceptionreset', 'tool_adeleautogroup');
        }
        return '';
    }

    /**
     * A course is activated only with at least one enabled rule, and every enabled rule valid for
     * the course as it is now (no unconfigured activation).
     *
     * @param int $courseid The course.
     * @param adele_adapter $adapter The read facade.
     * @return void
     */
    public static function assert_configured(int $courseid, adele_adapter $adapter): void {
        $enabled = rules::get_rules($courseid, true);
        if (!$enabled) {
            throw new \moodle_exception('activate_norules', 'tool_adeleautogroup');
        }
        $structure = structure::discover($courseid, course_config::get_or_default($courseid), $adapter);
        foreach ($enabled as $rule) {
            $errors = rules::validate($rule, $structure);
            // Rules that disagree about removing block only the targets concerned (state policy,
            // shown in the preview), not the activation.
            unset($errors['removepolicy']);
            if ($errors) {
                throw new \moodle_exception('activate_invalidrule', 'tool_adeleautogroup', '', (int) $rule->id);
            }
        }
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
