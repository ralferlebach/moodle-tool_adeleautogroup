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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Rules and automatic profiles of a group course (L01, L02; Pflichtenheft 4.1).
 *
 * A rule either names an existing group ("existing", with a learning path, a host course or both
 * as its predicate - a rule without a predicate is refused) or is an automatic profile that
 * expands to one group per learning path, per host course or per pair, optionally restricted to
 * chosen paths and hosts. As host course, a course knows only its own embedded paths: there the
 * modes are "existing" with a learning path and "per_path".
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rules {
    /** @var string Table. */
    const TABLE = 'tool_adeleautogroup_rule';

    /** @var string Filter table. */
    const FILTERS = 'tool_adeleautogroup_filter';

    /** @var string[] Modes. */
    const MODES = ['existing', 'per_path', 'per_host', 'per_path_host'];

    /** @var string[] Modes a course has in its role as host course. */
    const HOST_MODES = ['existing', 'per_path'];

    /**
     * The rules of a course, each with its filters (->lpfilter, ->hostfilter).
     *
     * @param int $courseid The course.
     * @param bool $enabledonly Only enabled rules.
     * @return \stdClass[] id => rule
     */
    public static function get_rules(int $courseid, bool $enabledonly = false): array {
        global $DB;
        $conditions = ['courseid' => $courseid];
        if ($enabledonly) {
            $conditions['enabled'] = 1;
        }
        $rules = $DB->get_records(self::TABLE, $conditions, 'id');
        foreach ($rules as $rule) {
            $rule->lpfilter = [];
            $rule->hostfilter = [];
        }
        if ($rules) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($rules), SQL_PARAMS_NAMED, 'r');
            foreach ($DB->get_records_select(self::FILTERS, "ruleid {$insql}", $params, 'id') as $filter) {
                $rules[$filter->ruleid]->{$filter->kind === 'host' ? 'hostfilter' : 'lpfilter'}[] = (int) $filter->itemid;
            }
        }
        return $rules;
    }

    /**
     * One rule of a course.
     *
     * @param int $courseid The course.
     * @param int $ruleid The rule.
     * @return \stdClass|null
     */
    public static function get_rule(int $courseid, int $ruleid): ?\stdClass {
        return self::get_rules($courseid)[$ruleid] ?? null;
    }

    /**
     * Check a rule against the course and its structure, and against the other rules of the
     * course: rules sharing a group must agree on removal and grouping (D05).
     *
     * @param \stdClass $rule The rule (id 0 for a new one).
     * @param structure $structure The course's structure.
     * @return string[] Field => error message; empty when valid.
     */
    public static function validate(\stdClass $rule, structure $structure): array {
        $errors = [];
        $role = $rule->role ?? 'target';
        $mode = $rule->mode ?? '';
        if (!in_array($role, ['target', 'host'], true) || empty($structure->roles[$role])) {
            $errors['role'] = get_string('error_role', 'tool_adeleautogroup');
            return $errors;
        }
        if (!in_array($mode, $role === 'host' ? self::HOST_MODES : self::MODES, true)) {
            $errors['mode'] = get_string('error_mode', 'tool_adeleautogroup');
            return $errors;
        }
        $lpid = (int) ($rule->lpid ?? 0);
        $hostid = (int) ($rule->hostid ?? 0);
        $paths = $role === 'host' ? $structure->hostpaths : array_keys($structure->targetpaths);
        if ($mode === 'existing') {
            $group = groups_get_group((int) ($rule->groupid ?? 0));
            if (!$group || (int) $group->courseid !== (int) $structure->courseid) {
                $errors['groupid'] = get_string('error_group', 'tool_adeleautogroup');
            }
            if (!$lpid && !$hostid) {
                $errors['lpid'] = get_string('error_nopredicate', 'tool_adeleautogroup');
            }
            if ($lpid && !in_array($lpid, $paths, true)) {
                $errors['lpid'] = get_string('error_path', 'tool_adeleautogroup');
            }
            if ($hostid) {
                if ($role === 'host') {
                    $errors['hostid'] = get_string('error_hostinhostrole', 'tool_adeleautogroup');
                } else if (!in_array($hostid, $structure->hosts(), true)) {
                    $errors['hostid'] = get_string('error_host', 'tool_adeleautogroup');
                } else if ($lpid && !$structure->has_pair($lpid, $hostid)) {
                    $errors['hostid'] = get_string('error_pair', 'tool_adeleautogroup');
                }
            }
        } else {
            foreach ($rule->lpfilter ?? [] as $id) {
                if (!in_array((int) $id, $paths, true)) {
                    $errors['lpfilter'] = get_string('error_path', 'tool_adeleautogroup');
                }
            }
            foreach ($rule->hostfilter ?? [] as $id) {
                if ($role === 'host' || !in_array((int) $id, $structure->hosts(), true)) {
                    $errors['hostfilter'] = get_string('error_host', 'tool_adeleautogroup');
                }
            }
            $groupingmode = $rule->groupingmode ?? 'none';
            if (!in_array($groupingmode, ['none', 'existing', 'new'], true)) {
                $errors['groupingmode'] = get_string('error_grouping', 'tool_adeleautogroup');
            } else if ($groupingmode === 'existing') {
                $grouping = groups_get_grouping((int) ($rule->groupingid ?? 0));
                if (!$grouping || (int) $grouping->courseid !== (int) $structure->courseid) {
                    $errors['groupingid'] = get_string('error_grouping', 'tool_adeleautogroup');
                }
            }
        }
        if ($errors) {
            return $errors;
        }
        // Against the other rules: one group, one removal policy, one grouping.
        $others = self::get_rules((int) $structure->courseid);
        $candidate = clone $rule;
        $candidate->id = (int) ($rule->id ?? 0) ?: -1;
        $candidate->enabled = 1;
        $candidate->groupingid = ($rule->groupingmode ?? 'none') === 'none' ? 0 : (int) ($rule->groupingid ?? 0);
        $others[$candidate->id] = $candidate;
        foreach ($others as $other) {
            $other->enabled = 1;
        }
        foreach (resolver::resolve($others, $structure) as $spec) {
            if ($spec->conflict && in_array($candidate->id, $spec->ruleids, true)) {
                $errors['removepolicy'] = get_string('error_policyconflict', 'tool_adeleautogroup', $spec->mapkey);
                break;
            }
        }
        if (
            $mode === 'existing' && !$errors && targets::group_taken_by_other_target(
                (int) $structure->courseid,
                (int) $rule->groupid,
                'g:' . (int) $rule->groupid
            )
        ) {
            $errors['groupid'] = get_string('error_grouptaken', 'tool_adeleautogroup');
        }
        return $errors;
    }

    /**
     * Save a rule (validated before) and its filters; creates a new grouping when asked to.
     *
     * @param \stdClass $rule The rule.
     * @return int The rule id.
     */
    public static function save(\stdClass $rule): int {
        return course_config::change((int) $rule->courseid, fn() => self::save_locked($rule));
    }

    /**
     * Save a rule under the course lock: the rule, its filters and a new grouping in one transaction.
     *
     * @param \stdClass $rule The rule.
     * @return int The rule id.
     */
    private static function save_locked(\stdClass $rule): int {
        global $DB, $USER;
        $now = time();
        $record = (object) [
            'courseid' => (int) $rule->courseid,
            'role' => $rule->role,
            'mode' => $rule->mode,
            'groupid' => $rule->mode === 'existing' ? (int) $rule->groupid : 0,
            'lpid' => $rule->mode === 'existing' ? (int) ($rule->lpid ?? 0) : 0,
            'hostid' => $rule->mode === 'existing' ? (int) ($rule->hostid ?? 0) : 0,
            'groupingmode' => $rule->mode === 'existing' ? 'none' : ($rule->groupingmode ?? 'none'),
            'groupingid' => 0,
            'removepolicy' => empty($rule->removepolicy) ? 0 : 1,
            'enabled' => empty($rule->enabled) ? 0 : 1,
            'usermodified' => (int) $USER->id,
            'timemodified' => $now,
        ];
        $transaction = $DB->start_delegated_transaction();
        if ($record->groupingmode === 'new') {
            // Created now, on the user's explicit request in the rule form ("New grouping" with its
            // name), together with the rule or not at all; from then on an existing grouping that
            // the tool never re-asserts (L03). Not an automatic creation (D10).
            $record->groupingid = groups_create_grouping((object) [
                'courseid' => $record->courseid,
                'name' => \core_text::substr(trim((string) ($rule->groupingname ?? ''))
                    ?: names::grouping($rule->mode), 0, 254),
            ]);
            $record->groupingmode = 'existing';
        } else if ($record->groupingmode === 'existing') {
            $record->groupingid = (int) $rule->groupingid;
        }
        if (!empty($rule->id)) {
            $record->id = (int) $rule->id;
            $DB->update_record(self::TABLE, $record);
            $DB->delete_records(self::FILTERS, ['ruleid' => $record->id]);
            $eventclass = \tool_adeleautogroup\event\rule_updated::class;
        } else {
            $record->timecreated = $now;
            $record->id = $DB->insert_record(self::TABLE, $record);
            $eventclass = \tool_adeleautogroup\event\rule_created::class;
        }
        if ($rule->mode !== 'existing') {
            $filters = [];
            foreach (['lp' => $rule->lpfilter ?? [], 'host' => $rule->hostfilter ?? []] as $kind => $ids) {
                foreach (array_unique(array_map('intval', $ids)) as $id) {
                    $filters[] = ['ruleid' => $record->id, 'kind' => $kind, 'itemid' => $id];
                }
            }
            if ($filters) {
                $DB->insert_records(self::FILTERS, $filters);
            }
        }
        $transaction->allow_commit();
        $eventclass::create([
            'context' => \context_course::instance($record->courseid),
            'objectid' => $record->id,
            'other' => ['mode' => $record->mode, 'enabled' => $record->enabled],
        ])->trigger();
        return (int) $record->id;
    }

    /**
     * Switch a rule on or off.
     *
     * @param \stdClass $rule The rule.
     * @param bool $enabled On or off.
     * @return void
     */
    public static function set_enabled(\stdClass $rule, bool $enabled): void {
        global $DB, $USER;
        course_config::change((int) $rule->courseid, fn() => $DB->update_record(self::TABLE, (object) [
            'id' => $rule->id, 'enabled' => $enabled ? 1 : 0, 'usermodified' => (int) $USER->id, 'timemodified' => time(),
        ]));
        \tool_adeleautogroup\event\rule_updated::create([
            'context' => \context_course::instance((int) $rule->courseid),
            'objectid' => $rule->id,
            'other' => ['mode' => $rule->mode, 'enabled' => $enabled ? 1 : 0],
        ])->trigger();
    }

    /**
     * Delete a rule. Groups, groupings and what the tool knows about memberships stay (L04, D06):
     * without a rule the target is simply no longer computed, so nothing is removed.
     *
     * @param \stdClass $rule The rule.
     * @return void
     */
    public static function delete(\stdClass $rule): void {
        global $DB;
        course_config::change((int) $rule->courseid, function () use ($DB, $rule) {
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records(self::FILTERS, ['ruleid' => $rule->id]);
            $DB->delete_records(self::TABLE, ['id' => $rule->id]);
            $transaction->allow_commit();
        });
        \tool_adeleautogroup\event\rule_deleted::create([
            'context' => \context_course::instance((int) $rule->courseid),
            'objectid' => $rule->id,
            'other' => ['mode' => $rule->mode],
        ])->trigger();
    }
}
