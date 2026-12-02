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
 * Target groups: the stable mapping key -> native group, and creating groups (Pflichtenheft 4.3).
 *
 * - An automatic group is created once, with Moodle's Groups API, and its id stored with it in one
 *   transaction under the course lock; the unique key (course, mapkey) makes a second one
 *   impossible, also after a failure half-way.
 * - A name already taken in the course is a conflict: the group is not created and nothing is
 *   claimed by name, until a user links the existing group or confirms a distinct name (L02).
 * - A deleted group is not created again: the target is "missing" until a user repairs it (L04).
 * - Messaging off, Moodle's defaults otherwise (D09); the grouping only on creation (L03).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class targets {
    /** @var string Table. */
    const TABLE = 'tool_adeleautogroup_target';

    /** @var string Status: the group exists and is used. */
    const OK = 'ok';

    /** @var string Status: the group was deleted. */
    const MISSING = 'missing';

    /** @var string Status: the wanted name is taken by a group of the course. */
    const CONFLICT = 'conflict';

    /**
     * The targets of a course.
     *
     * @param int $courseid The course.
     * @return \stdClass[] mapkey => record
     */
    public static function get_all(int $courseid): array {
        global $DB;
        $result = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $courseid], 'mapkey') as $record) {
            $result[$record->mapkey] = $record;
        }
        return $result;
    }

    /**
     * Whether a group is already the group of another target of the course (one group, one target).
     *
     * @param int $courseid The course.
     * @param int $groupid The group.
     * @param string $mapkey The target asking.
     * @return bool
     */
    public static function group_taken_by_other_target(int $courseid, int $groupid, string $mapkey): bool {
        global $DB;
        return $DB->record_exists_select(
            self::TABLE,
            'courseid = :courseid AND groupid = :groupid AND mapkey <> :mapkey AND status = :ok',
            ['courseid' => $courseid, 'groupid' => $groupid, 'mapkey' => $mapkey, 'ok' => self::OK]
        );
    }

    /**
     * Bring the targets of the specs into being, or - in a preview - say what would happen.
     *
     * The groups and groupings of the course and the names of the host courses are read once for
     * all targets (AG-04: no query per target).
     *
     * @param int $courseid The course.
     * @param \stdClass[] $specs resolver::resolve().
     * @param string[] $pathnames lpid => name, for initial names.
     * @param bool $apply False for a preview: nothing is written.
     * @param array $counts Counters, created and blocked are raised here.
     * @return \stdClass[] mapkey => target {record fields..., state, name, spec}; state is ok, new,
     *     missing, conflict, grouping or policy - only "ok" (and "new" in a preview) is reconciled.
     */
    public static function provide(int $courseid, array $specs, array $pathnames, bool $apply, array &$counts): array {
        $existing = self::get_all($courseid);
        $groups = groups_get_all_groups($courseid);
        $groupings = groups_get_all_groupings($courseid);
        $byname = [];
        foreach ($groups as $group) {
            $byname[$group->name] = $group;
        }
        $hostids = [];
        foreach (array_keys($specs) as $mapkey) {
            $parts = explode(':', $mapkey);
            if ($parts[0] === 'h') {
                $hostids[] = (int) $parts[1];
            } else if ($parts[0] === 'ph') {
                $hostids[] = (int) $parts[2];
            }
        }
        names::preload_hosts($hostids);
        $result = [];
        foreach ($specs as $mapkey => $spec) {
            $target = $existing[$mapkey] ?? null;
            $state = null;
            $name = '';
            if ($spec->conflict) {
                $state = 'policy';
            } else if ($target && $target->status === self::OK) {
                $group = $groups[(int) $target->groupid] ?? null;
                if (!$group) {
                    // Deleted behind our back without the event having been seen: same as the event.
                    if ($apply) {
                        self::mark_missing($target);
                    }
                    $state = self::MISSING;
                } else {
                    $state = 'ok';
                    $name = $group->name;
                }
            } else if ($target && $target->status === self::MISSING) {
                $state = self::MISSING;
            } else if ($spec->kind === 'existing') {
                $group = $groups[(int) $spec->groupid] ?? null;
                if (!$group) {
                    $state = self::MISSING;
                } else {
                    $name = $group->name;
                    $state = 'ok';
                    if ($apply) {
                        $target = self::store($courseid, $mapkey, $spec, (int) $group->id, 'linked');
                    } else {
                        $state = 'new';
                    }
                }
            } else if ((int) $spec->groupingid && !isset($groupings[(int) $spec->groupingid])) {
                // The rule's grouping was deleted: no new group until the rule is repaired - neither
                // without the grouping nor with a grouping created again on the tool's own (L03, L04).
                $state = 'grouping';
                $name = names::group($mapkey, $pathnames);
            } else {
                $name = names::group($mapkey, $pathnames);
                $taken = $byname[$name] ?? null;
                if ($target && $target->status === self::CONFLICT && !$taken) {
                    // The name became free in the meantime: still a conflict to be resolved by
                    // hand - the tool does not decide on its own what was meant.
                    $state = self::CONFLICT;
                } else if ($taken || ($target && $target->status === self::CONFLICT)) {
                    $state = self::CONFLICT;
                    if ($apply && !$target) {
                        $target = self::store($courseid, $mapkey, $spec, 0, 'created', self::CONFLICT);
                    }
                } else {
                    $state = $apply ? 'ok' : 'new';
                    if ($apply) {
                        $target = self::create_group($courseid, $mapkey, $spec, $name);
                        $byname[$name] = (object) ['id' => $target->groupid, 'name' => $name];
                    }
                    $counts['created']++;
                }
            }
            if (in_array($state, [self::MISSING, self::CONFLICT, 'policy', 'grouping'], true)) {
                $counts['blocked']++;
            }
            $result[$mapkey] = (object) [
                'record' => $target,
                'state' => $state,
                'name' => $name,
                'spec' => $spec,
            ];
        }
        return $result;
    }

    /**
     * Create an automatic group and its mapping in one transaction.
     *
     * @param int $courseid The course.
     * @param string $mapkey The key.
     * @param \stdClass $spec The spec.
     * @param string $name The name (free).
     * @return \stdClass The target record.
     */
    public static function create_group(int $courseid, string $mapkey, \stdClass $spec, string $name): \stdClass {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $groupid = groups_create_group((object) [
            'courseid' => $courseid,
            'name' => $name,
            'enablemessaging' => 0,
        ]);
        $existing = $DB->get_record(self::TABLE, ['courseid' => $courseid, 'mapkey' => $mapkey]);
        if ($existing) {
            $existing->groupid = $groupid;
            $existing->status = self::OK;
            $existing->origin = 'created';
            $existing->timemodified = time();
            $DB->update_record(self::TABLE, $existing);
            $target = $existing;
        } else {
            $target = self::store($courseid, $mapkey, $spec, $groupid, 'created');
        }
        $grouping = $spec->groupingid ? groups_get_grouping($spec->groupingid) : null;
        if ($grouping && (int) $grouping->courseid === $courseid) {
            groups_assign_grouping($spec->groupingid, $groupid);
            $DB->set_field(self::TABLE, 'groupingid', $spec->groupingid, ['id' => $target->id]);
        }
        $transaction->allow_commit();
        return $DB->get_record(self::TABLE, ['id' => $target->id]);
    }

    /**
     * Resolve a conflict or repair a missing target: use an existing group of the course.
     *
     * @param \stdClass $target The target record.
     * @param int $groupid A group of the same course, not the group of another target.
     * @return void
     */
    public static function link(\stdClass $target, int $groupid): void {
        global $DB;
        self::assert_needs_repair($target);
        $refusal = self::link_refusal($target, $groupid);
        if ($refusal !== null) {
            throw new \moodle_exception($refusal, 'tool_adeleautogroup', '', 'g:' . $groupid);
        }
        if (self::is_existing($target)) {
            self::repoint($target, $groupid, 'linked');
            return;
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $target->id, 'groupid' => $groupid, 'status' => self::OK, 'origin' => 'linked', 'timemodified' => time(),
        ]);
        self::forget_members($target);
    }

    /**
     * Why a group cannot replace the group of a target, or null when it can (re-audit 2026120101, N05).
     *
     * Refused: a group of another course, the group of another working target, and - for the
     * target of existing-group rules - a group that already has its own target (its memberships
     * and exceptions would have two owners). A group that rules name but that has no target yet
     * (rule saved, never run) is accepted only when the rules then sharing it agree on removal and
     * grouping, as rules::validate() demands of every rule; otherwise error_policyconflict.
     *
     * @param \stdClass $target The target record.
     * @param int $groupid The group wanted.
     * @return string|null A language string key of the tool, or null.
     */
    public static function link_refusal(\stdClass $target, int $groupid): ?string {
        global $DB;
        $courseid = (int) $target->courseid;
        $group = groups_get_group($groupid);
        if (
            !$group || (int) $group->courseid !== $courseid
                || self::group_taken_by_other_target($courseid, $groupid, (string) $target->mapkey)
        ) {
            return 'error_group';
        }
        if (!self::is_existing($target)) {
            return null;
        }
        if ($DB->record_exists(self::TABLE, ['courseid' => $courseid, 'mapkey' => 'g:' . $groupid])) {
            return 'error_group';
        }
        // The rules as they would be after the repair: the union is fine only if they agree.
        $old = (int) substr((string) $target->mapkey, 2);
        $rules = rules::get_rules($courseid, true);
        foreach ($rules as $rule) {
            if ($rule->mode === 'existing' && (int) $rule->groupid === $old) {
                $rule->groupid = $groupid;
            }
        }
        $structure = structure::discover($courseid, course_config::get_or_default($courseid), new adele_adapter());
        foreach (resolver::resolve($rules, $structure) as $spec) {
            if ($spec->mapkey === 'g:' . $groupid && $spec->conflict) {
                return 'error_policyconflict';
            }
        }
        return null;
    }

    /**
     * Resolve a conflict or repair a missing target: create a new group with a free name. The new
     * group goes into the grouping the rule names now; if that grouping is gone, the repair is
     * refused until the rule says what is wanted (no group silently without its grouping).
     *
     * @param \stdClass $target The target record.
     * @param string $name The name wanted; made unique in the course.
     * @return void
     */
    public static function recreate(\stdClass $target, string $name): void {
        self::assert_needs_repair($target);
        $spec = self::current_spec($target);
        $groupingid = (int) ($spec->groupingid ?? 0);
        if ($groupingid && !groups_get_grouping($groupingid)) {
            throw new \moodle_exception('repair_groupingmissing', 'tool_adeleautogroup');
        }
        $name = names::unique((int) $target->courseid, $name);
        if (self::is_existing($target)) {
            $groupid = groups_create_group((object) ['courseid' => (int) $target->courseid, 'name' => $name,
                'enablemessaging' => 0]);
            self::repoint($target, (int) $groupid, 'created');
            return;
        }
        self::forget_members($target);
        self::create_group((int) $target->courseid, $target->mapkey, (object) ['groupingid' => $groupingid,
            'lpid' => $target->lpid, 'hostid' => $target->hostid], $name);
    }

    /**
     * Whether a target is the group of existing-group rules ("g:<groupid>").
     *
     * @param \stdClass $target The target record.
     * @return bool
     */
    public static function is_existing(\stdClass $target): bool {
        return strpos((string) $target->mapkey, 'g:') === 0;
    }

    /**
     * The spec the rules of the course give a target now, or null when no enabled rule does.
     *
     * @param \stdClass $target The target record.
     * @return \stdClass|null
     */
    public static function current_spec(\stdClass $target): ?\stdClass {
        $courseid = (int) $target->courseid;
        $structure = structure::discover($courseid, course_config::get_or_default($courseid), new adele_adapter());
        $specs = resolver::resolve(rules::get_rules($courseid, true), $structure);
        return $specs[$target->mapkey] ?? null;
    }

    /**
     * Repair the target of existing-group rules (re-audit 01.12.2026, P0-03): every rule of the
     * course that named the lost group names the new one, and the target becomes the new group's
     * ("g:<new>"). The old target and what it knew went with the old group; the next run starts
     * new phases in the new group. Rules of other groups, manual memberships and exceptions of other
     * targets are not touched.
     *
     * @param \stdClass $target The old target record (g:<old>).
     * @param int $groupid The new group.
     * @param string $origin linked or created.
     * @return void
     */
    private static function repoint(\stdClass $target, int $groupid, string $origin): void {
        global $DB;
        $old = (int) substr((string) $target->mapkey, 2);
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field_select(
            'tool_adeleautogroup_rule',
            'groupid',
            $groupid,
            "courseid = :courseid AND mode = 'existing' AND groupid = :old",
            ['courseid' => (int) $target->courseid, 'old' => $old]
        );
        self::forget_members($target);
        $DB->delete_records(self::TABLE, ['id' => $target->id]);
        $spec = (object) ['lpid' => (int) $target->lpid, 'hostid' => (int) $target->hostid];
        self::store((int) $target->courseid, 'g:' . $groupid, $spec, $groupid, $origin);
        $transaction->allow_commit();
    }

    /**
     * A repair is for a target whose group is missing or whose name is taken - never for a working
     * one, whose ownership records and exceptions it would otherwise throw away (AG-02).
     *
     * @param \stdClass $target The target record, read again here.
     * @return void
     */
    private static function assert_needs_repair(\stdClass $target): void {
        global $DB;
        $status = $DB->get_field(self::TABLE, 'status', ['id' => $target->id]);
        if (!in_array($status, [self::MISSING, self::CONFLICT], true)) {
            throw new \moodle_exception('repair_notneeded', 'tool_adeleautogroup');
        }
    }

    /**
     * Mark a target whose group is gone; the memberships it knew went with the group.
     *
     * @param \stdClass $target The target record.
     * @return void
     */
    public static function mark_missing(\stdClass $target): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $target->id, 'status' => self::MISSING, 'timemodified' => time()]);
        self::forget_members($target);
    }

    /**
     * Store a target record.
     *
     * @param int $courseid The course.
     * @param string $mapkey The key.
     * @param \stdClass $spec The spec.
     * @param int $groupid The group, 0 for none.
     * @param string $origin created or linked.
     * @param string $status Status.
     * @return \stdClass
     */
    private static function store(
        int $courseid,
        string $mapkey,
        \stdClass $spec,
        int $groupid,
        string $origin,
        string $status = self::OK
    ): \stdClass {
        global $DB;
        $now = time();
        $record = (object) [
            'courseid' => $courseid, 'mapkey' => $mapkey, 'groupid' => $groupid, 'groupingid' => 0, 'origin' => $origin,
            'status' => $status, 'lpid' => (int) $spec->lpid, 'hostid' => (int) $spec->hostid,
            'timecreated' => $now, 'timemodified' => $now,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * Forget what the tool knew about the memberships of a target's previous group.
     *
     * @param \stdClass $target The target record.
     * @return void
     */
    private static function forget_members(\stdClass $target): void {
        global $DB;
        $memberids = $DB->get_fieldset_select('tool_adeleautogroup_member', 'id', 'targetid = ?', [$target->id]);
        foreach (array_chunk($memberids, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('tool_adeleautogroup_source', "memberid {$insql}", $params);
        }
        $DB->delete_records('tool_adeleautogroup_member', ['targetid' => $target->id]);
    }
}
