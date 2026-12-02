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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Memberships of the target groups of one course: the state machine of Pflichtenheft 6.
 *
 * Per target group and person:
 * - Sources. A source is one ADELE enrolment of the person in the group course for a learning path
 *   of the target (KIND_TARGET as target course, KIND_HOST as host course) - for host rules paired
 *   with an independent enrolment of the person in that host course. A source qualifies for a NEW
 *   membership only while it is effective: ADELE enrolment effective, and for host rules the host
 *   enrolment effective and the person a participant there (D02).
 * - Phase. A phase starts with the first qualifying source. It is carried only by sources that
 *   qualified at some point: the ones that started it and every one that qualifies later during
 *   it. A source that never qualified carries nothing (audit 01.12.2026, P0). A carrying source
 *   keeps carrying while its enrolments exist - suspended, expired or switched off included - and
 *   the phase ends only when every carrying enrolment is deleted (D03, D04). Within a phase nothing
 *   is added back; a manual change is final for the phase.
 * - Ownership. The tool owns exactly the memberships it created itself: groups_add_member() with
 *   component tool_adeleautogroup, the member record id as itemid, added no earlier than the member
 *   record (so a marker left by an earlier installation, whose ids may come again, is not taken
 *   for the tool's own). A membership that was there before, or was added again by hand, is
 *   "foreign" and never claimed (L05, L06).
 * - Removal. Only with the group's removal policy on, only at the end of the phase, and only the
 *   tool's own, unchanged membership (D05) - checked again on the locked row right before the
 *   removal, since Moodle's group pages do not take the tool's course lock. Off: nothing is ever
 *   removed by the tool.
 * - Atomicity. The member record, its sources and the native group change of one person are written
 *   in one database transaction; a failing native call rolls all of it back and the person is
 *   counted as an error, to be done again by the next run.
 *
 * Nothing changes in a course that is not explicitly active, under a stale revision, or when the
 * ADELE state cannot be read (D10, L10). The preview runs the same code without writing.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconciler {
    /** @var string Member status: the tool's own membership. */
    const MANAGED = 'managed';

    /** @var string Member status: a membership the tool did not create. */
    const FOREIGN = 'foreign';

    /** @var string Member status: removed by hand, not added again during this phase. */
    const EXCLUDED = 'excluded';

    /** @var string Member status: the phase is over. */
    const ENDED = 'ended';

    /** @var string The component marker of the tool's own memberships. */
    const COMPONENT = 'tool_adeleautogroup';

    /** @var int Default of the setting maxchanges: group changes per run before it yields. */
    const MAXCHANGES = 1000;

    /** @var callable|null Test seam: called as ($point, $context) at fixed points of a run. */
    private static $hook = null;

    /** @var adele_adapter */
    private $adapter;

    /** @var int Group changes made in this run. */
    private $changes = 0;

    /** @var int The most group changes this run may make. */
    private $maxchanges = self::MAXCHANGES;

    /**
     * Constructor.
     *
     * @param adele_adapter|null $adapter The read facade (a test may pass its own).
     */
    public function __construct(?adele_adapter $adapter = null) {
        $this->adapter = $adapter ?? new adele_adapter();
    }

    /**
     * Install a test seam (PHPUnit and the integration scripts only): a callable that is called at
     * the points 'snapshot' (after reading, before any change of a course), 'person' (before the
     * change of one person, with its plan) and 'removed' (right after the Groups API removed a
     * membership, before the result is checked), so a test can put a concurrent change exactly there.
     *
     * @param callable|null $hook The callable, null to remove it.
     * @return void
     */
    public static function set_test_hook(?callable $hook): void {
        self::$hook = $hook;
    }

    /**
     * Call the test seam (also from cleanup: point 'cleanup', after the candidates are read and
     * before the course lock is taken).
     *
     * @param string $point The point.
     * @param array $context What the point knows.
     * @return void
     */
    public static function hook(string $point, array $context): void {
        if (self::$hook) {
            (self::$hook)($point, $context);
        }
    }

    /**
     * Reconcile a course, or compute its plan without writing anything.
     *
     * @param int $courseid The course.
     * @param string $origin event, sweep, manual, activation, cli, preview.
     * @param bool $apply False: preview, no write of any kind.
     * @param int|null $revision The revision the work was queued under; null: the current one.
     * @return \stdClass {status, counts, targets, entries, message, pathnames, more, stats}
     */
    public function run(int $courseid, string $origin, bool $apply, ?int $revision = null): \stdClass {
        $result = (object) [
            'status' => 'ok',
            'counts' => ['created' => 0, 'added' => 0, 'removed' => 0, 'excluded' => 0, 'skipped' => 0, 'blocked' => 0,
                'errors' => 0],
            'targets' => [],
            'entries' => [],
            'message' => '',
            'pathnames' => [],
            'more' => false,
            'stats' => ['corereads' => 0, 'corewrites' => 0],
        ];
        $timestart = time();
        $this->changes = 0;
        names::reset_cache();
        $this->maxchanges = max(1, (int) (get_config('tool_adeleautogroup', 'maxchanges') ?: self::MAXCHANGES));
        $config = course_config::get_or_default($courseid);
        if ($apply && (!(int) $config->enabled || ($revision !== null && $revision !== (int) $config->revision))) {
            // Not active, or the course was switched since this work was queued (T21, T22).
            $result->status = 'skipped';
            $result->message = (int) $config->enabled ? 'stale revision' : 'course not active';
            return $result;
        }
        $lock = null;
        try {
            $this->adapter->assert_available();
            if ($apply) {
                $lock = lock::course($courseid);
                // Read again under the lock: a deactivation or a change of the configuration that won
                // the race ends this run here (every such change takes the same lock and raises the
                // revision).
                $config = course_config::get_or_default($courseid);
                if (!(int) $config->enabled || ($revision !== null && $revision !== (int) $config->revision)) {
                    $result->status = 'skipped';
                    $result->message = 'switched while waiting';
                    return $result;
                }
            }
            $structure = structure::discover($courseid, $config, $this->adapter);
            $result->pathnames = $structure->pathnames;
            if ($apply) {
                $structure->save_routes();
            }
            $specs = resolver::resolve(rules::get_rules($courseid, true), $structure);
            $result->targets = targets::provide($courseid, $specs, $structure->pathnames, $apply, $result->counts);
            $this->memberships($courseid, $result, $apply);
            if ($result->counts['errors']) {
                $result->status = 'partial';
                $result->message = 'errors: ' . $result->counts['errors'];
            } else if ($result->more) {
                $result->status = 'partial';
                $result->message = 'more';
            }
        } catch (adapter_unavailable $e) {
            $result->status = 'blocked';
            $result->message = $e->a;
            if ($apply) {
                $this->log($courseid, $origin, $result, $timestart);
            }
            throw $e;
        } catch (\Throwable $e) {
            $result->status = 'error';
            $result->message = \core_text::substr(get_class($e) . ': ' . $e->getMessage(), 0, 250);
            if ($apply) {
                $this->log($courseid, $origin, $result, $timestart);
            }
            throw $e;
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
        if ($apply) {
            $this->log($courseid, $origin, $result, $timestart);
        }
        return $result;
    }

    /**
     * Read everything a course needs, then compare and act, target by target.
     *
     * @param int $courseid The course.
     * @param \stdClass $result The result being built.
     * @param bool $apply Write or only plan.
     * @return void
     */
    private function memberships(int $courseid, \stdClass $result, bool $apply): void {
        $live = array_filter($result->targets, fn($t) => $t->state === 'ok' || $t->state === 'new');
        if ($apply) {
            // Before anything else, and also for a course without live targets (AG-05); the run
            // holds the course lock already.
            cleanup::expired_holds($courseid, null, true);
        }
        if (!$live) {
            return;
        }
        $data = $this->load($courseid, $live);
        self::hook('snapshot', ['courseid' => $courseid]);

        foreach ($live as $mapkey => $target) {
            $candidates = $this->candidates($target, $data);
            $groupid = $this->groupof($target);
            $known = $target->record ? ($data->members[(int) $target->record->id] ?? []) : [];
            $people = array_unique(array_merge(array_keys($candidates), array_keys($known)));
            sort($people);
            foreach ($people as $userid) {
                if (isset($data->holds[$userid])) {
                    // A privacy deletion stopped the automation for this person in this course.
                    continue;
                }
                $m = $known[$userid] ?? null;
                $plan = $this->decide(
                    $target,
                    $candidates[$userid] ?? [],
                    $m,
                    $m ? ($data->sources[(int) $m->id] ?? []) : [],
                    $data->exists,
                    $groupid ? ($data->gms[$groupid][$userid] ?? null) : null
                );
                if (!$plan) {
                    continue;
                }
                $writes = $plan->status !== null || $plan->sources || $plan->end || $plan->start !== null;
                $mutates = $plan->add || $plan->remove;
                if ($apply && $mutates && $this->changes >= $this->maxchanges) {
                    // Portioned: the rest is done by the next run, queued by the caller (AG-04).
                    $result->more = true;
                    break 2;
                }
                $report = $plan->report;
                if ($apply && $writes) {
                    try {
                        $report = $this->execute($target, $userid, $courseid, $m, $plan, $result);
                    } catch (\Throwable $e) {
                        // Rolled back: no member record, source or group change of this person is
                        // left half done; the next run does it again (AG-03 retry).
                        $result->counts['errors']++;
                        debugging(
                            "tool_adeleautogroup: course {$courseid}, user {$userid}: " . $e->getMessage(),
                            DEBUG_DEVELOPER
                        );
                        continue;
                    }
                }
                if ($report !== null) {
                    $key = $report === 'keep' ? 'skipped' : $report;
                    $result->counts[$key] = ($result->counts[$key] ?? 0) + 1;
                    if ($report !== 'keep') {
                        $result->entries[] = (object) ['mapkey' => $mapkey, 'userid' => $userid, 'action' => $report];
                    }
                }
            }
        }
    }

    /**
     * The group of a target: the linked or created group, or the group of an existing-group rule.
     *
     * @param \stdClass $target The target.
     * @return int The group, 0 for none yet.
     */
    private function groupof(\stdClass $target): int {
        return (int) ($target->record->groupid ?? ($target->spec->kind === 'existing' ? $target->spec->groupid : 0));
    }

    /**
     * Everything the decisions of a course need, read in batches.
     *
     * @param int $courseid The course.
     * @param \stdClass[] $live The targets that can take members.
     * @return \stdClass {byuser, members, sources, independent, participants, exists, gms, holds, adeleusers}
     */
    private function load(int $courseid, array $live): \stdClass {
        global $DB;
        $data = (object) ['byuser' => ['target' => [], 'host' => []], 'members' => [], 'sources' => [],
            'independent' => [], 'participants' => [], 'exists' => [], 'gms' => [], 'holds' => [], 'adeleusers' => []];
        // The ADELE enrolments of the course, per role, for every path any target needs.
        $lps = ['target' => [], 'host' => []];
        $hosts = [];
        foreach ($live as $target) {
            foreach ($target->spec->pairs as [$role, $lpid, $hostid]) {
                $lps[$role][$lpid] = $lpid;
                if ($hostid) {
                    $hosts[$hostid] = $hostid;
                }
            }
        }
        $userids = [];
        foreach (['target' => instance_manager::KIND_TARGET, 'host' => instance_manager::KIND_HOST] as $role => $kind) {
            foreach ($this->adapter->adele_enrolments($courseid, $kind, $lps[$role]) as $ue) {
                $data->byuser[$role][$ue->lpid][$ue->userid][] = $ue;
                $userids[$ue->userid] = $ue->userid;
            }
        }
        $data->adeleusers = $userids;
        // What the tool knows already.
        $targetids = array_values(array_filter(array_map(fn($t) => (int) ($t->record->id ?? 0), $live)));
        $memberids = [];
        foreach (array_chunk($targetids, adele_adapter::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 't');
            foreach ($DB->get_records_select('tool_adeleautogroup_member', "targetid {$insql}", $params) as $m) {
                $data->members[(int) $m->targetid][(int) $m->userid] = $m;
                $userids[(int) $m->userid] = (int) $m->userid;
                $memberids[] = (int) $m->id;
            }
        }
        foreach (array_chunk($memberids, adele_adapter::CHUNK) as $chunk) {
            [$msql, $mparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'm');
            foreach ($DB->get_records_select('tool_adeleautogroup_source', "memberid {$msql}", $mparams) as $s) {
                $data->sources[(int) $s->memberid][] = $s;
            }
        }
        // Independent host enrolments and participation, per host, for all these people.
        foreach ($hosts as $hostid) {
            $data->independent[$hostid] = $this->adapter->independent_enrolments($hostid, $userids);
            $data->participants[$hostid] = $this->adapter->participants($hostid, $userids);
        }
        // Which of the remembered enrolments still exist.
        $remembered = [];
        foreach ($data->sources as $list) {
            foreach ($list as $s) {
                $remembered[] = (int) $s->ueid;
                if ((int) $s->hostueid) {
                    $remembered[] = (int) $s->hostueid;
                }
            }
        }
        $data->exists = $this->adapter->existing_enrolments($remembered);
        // The groups as they are.
        $groupids = array_values(array_unique(array_filter(array_map(fn($t) => $this->groupof($t), $live))));
        foreach (array_chunk($groupids, adele_adapter::CHUNK) as $chunk) {
            [$gsql, $gparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'g');
            $rs = $DB->get_recordset_select(
                'groups_members',
                "groupid {$gsql}",
                $gparams,
                '',
                'id, groupid, userid, component, itemid, timeadded'
            );
            foreach ($rs as $gm) {
                $data->gms[(int) $gm->groupid][(int) $gm->userid] = $gm;
            }
            $rs->close();
        }
        $data->holds = $DB->get_records_menu('tool_adeleautogroup_hold', ['courseid' => $courseid], '', 'userid, id');
        return $data;
    }

    /**
     * The current sources of every person for a target.
     *
     * @param \stdClass $target The target.
     * @param \stdClass $data What load() read.
     * @return array userid => key "ueid:hostueid" => [ueid, hostueid, lpid, hostid, active]
     */
    private function candidates(\stdClass $target, \stdClass $data): array {
        $candidates = [];
        foreach ($target->spec->pairs as [$role, $lpid, $hostid]) {
            foreach ($data->byuser[$role][$lpid] ?? [] as $userid => $ues) {
                foreach ($ues as $ue) {
                    if (!$hostid) {
                        $candidates[$userid][$ue->id . ':0'] = [$ue->id, 0, $lpid, 0, (bool) $ue->effective];
                        continue;
                    }
                    foreach ($data->independent[$hostid][$userid] ?? [] as $hueid => $heffective) {
                        $active = $ue->effective && $heffective && isset($data->participants[$hostid][$userid]);
                        $candidates[$userid][$ue->id . ':' . $hueid] = [$ue->id, $hueid, $lpid, $hostid, (bool) $active];
                    }
                }
            }
        }
        return $candidates;
    }

    /**
     * Whether a group membership is the tool's own for a member record: exactly the row the tool
     * added for this record (its id, remembered as gmid), still with the tool's marker. Neither a
     * time stamp nor a reused id makes a row the tool's (re-audit 01.12.2026, AG-03): a row added
     * by hand, by an earlier installation or before the record has another id.
     *
     * @param \stdClass|null $gm The membership.
     * @param \stdClass|null $m The member record.
     * @return bool
     */
    public static function owns(?\stdClass $gm, ?\stdClass $m): bool {
        return $gm && $m && !empty($m->id) && (int) ($m->gmid ?? 0) > 0 && (int) $gm->id === (int) $m->gmid
            && $gm->component === self::COMPONENT && (int) $gm->itemid === (int) $m->id;
    }

    /**
     * The state machine for one person in one target group: what should happen, without doing it.
     *
     * @param \stdClass $target The target.
     * @param array $current Current sources: key => [ueid, hostueid, lpid, hostid, active].
     * @param \stdClass|null $m The member record.
     * @param \stdClass[] $stored The carrying sources of the current phase.
     * @param array $exists ueid => true for remembered enrolments that still exist.
     * @param \stdClass|null $gm The group membership as read, if any.
     * @return \stdClass|null {status, sources, end, remove, start, add, report} or null for nothing.
     */
    private function decide(
        \stdClass $target,
        array $current,
        ?\stdClass $m,
        array $stored,
        array $exists,
        ?\stdClass $gm
    ): ?\stdClass {
        $plan = (object) ['status' => null, 'sources' => [], 'end' => false, 'remove' => false, 'start' => null,
            'add' => false, 'report' => null];
        $qualifying = array_filter($current, fn($c) => $c[4]);

        if ($m && $m->status !== self::ENDED) {
            $alive = array_filter($stored, fn($s) => isset($exists[(int) $s->ueid])
                && (!(int) $s->hostueid || isset($exists[(int) $s->hostueid])));
            if ($alive || (!$stored && $qualifying)) {
                // The phase goes on: whatever happens to the sources, nothing is added back. Only a
                // source that qualifies now becomes a carrying one.
                $plan->sources = $this->new_sources($qualifying, $stored);
                $status = $m->status;
                if ($status === self::MANAGED) {
                    if (!$gm) {
                        $status = self::EXCLUDED;
                    } else if (!self::owns($gm, $m)) {
                        $status = self::FOREIGN;
                    }
                } else if ($status === self::FOREIGN && !$gm) {
                    $status = self::EXCLUDED;
                } else if ($status === self::EXCLUDED && $gm) {
                    $status = self::FOREIGN;
                }
                if ($status !== $m->status) {
                    $plan->status = $status;
                    $plan->report = $status === self::EXCLUDED ? 'excluded' : 'keep';
                    return $plan;
                }
                $plan->report = 'keep';
                return $plan;
            }
            // Every enrolment that carried the phase is gone: the phase is over (D03, D04).
            $plan->end = true;
            $plan->remove = $m->status === self::MANAGED && (int) $target->spec->removepolicy === 1 && self::owns($gm, $m);
            if ($plan->remove) {
                $plan->report = 'removed';
                $gm = null;
            }
        }

        // No phase (any more): a new one starts with the first qualifying source.
        if (!$qualifying) {
            return ($plan->end || $plan->report) ? $plan : null;
        }
        $plan->sources = array_values($qualifying);
        if ($gm) {
            // Already in the group: the tool's own old membership is taken up again, anything else
            // stays the person's own (T11).
            $plan->start = self::owns($gm, $m) ? self::MANAGED : self::FOREIGN;
            $plan->report = $plan->report ?? 'keep';
            return $plan;
        }
        $plan->start = self::MANAGED;
        $plan->add = true;
        $plan->report = 'added';
        return $plan;
    }

    /**
     * The qualifying sources that do not carry the phase yet.
     *
     * @param array $qualifying Qualifying current sources.
     * @param \stdClass[] $stored The carrying sources.
     * @return array
     */
    private function new_sources(array $qualifying, array $stored): array {
        $known = [];
        foreach ($stored as $s) {
            $known[(int) $s->ueid . ':' . (int) $s->hostueid] = true;
        }
        return array_values(array_diff_key($qualifying, $known));
    }

    /**
     * Carry out a plan for one person: the member record, its sources and the native group change
     * in one transaction. The group row is read again (and locked) right before it is changed; if it
     * is no longer what the plan was made on, the destructive part is not done.
     *
     * @param \stdClass $target The target.
     * @param int $userid The person.
     * @param int $courseid The course.
     * @param \stdClass|null $m The member record.
     * @param \stdClass $plan The plan.
     * @param \stdClass $result The run result (statistics).
     * @return string|null What to report.
     */
    private function execute(
        \stdClass $target,
        int $userid,
        int $courseid,
        ?\stdClass $m,
        \stdClass $plan,
        \stdClass $result
    ): ?string {
        global $DB;
        self::hook('person', ['courseid' => $courseid, 'userid' => $userid, 'groupid' => $this->groupof($target),
            'plan' => $plan]);
        $groupid = (int) ($target->record->groupid ?? 0);
        $report = $plan->report;
        $transaction = $DB->start_delegated_transaction();
        try {
            if (!$this->still_as_planned($target, $userid, $courseid, $m)) {
                // A privacy deletion (hold) or another run changed this person since the snapshot:
                // nothing is done now, the next run decides on what is then the case (AG-05).
                $transaction->allow_commit();
                return null;
            }
            if ($plan->status !== null) {
                $this->set_status($m, $plan->status);
            }
            if ($plan->end) {
                // Ended first: a removal below must not read as a manual one to the observer.
                $this->set_status($m, self::ENDED);
                $DB->delete_records('tool_adeleautogroup_source', ['memberid' => $m->id]);
                if ($plan->remove) {
                    $fresh = $this->locked_membership($groupid, $userid);
                    if (self::owns($fresh, $m)) {
                        $removed = $this->core(fn() => groups_remove_member($groupid, $userid), $result);
                        self::hook('removed', ['userid' => $userid, 'groupid' => $groupid, 'result' => $removed]);
                        if (!$removed || $this->locked_membership($groupid, $userid)) {
                            throw new \moodle_exception('removefailed', 'tool_adeleautogroup', '', $groupid);
                        }
                        $DB->set_field('tool_adeleautogroup_member', 'gmid', 0, ['id' => $m->id]);
                        $m->gmid = 0;
                        $this->changes++;
                    } else {
                        // Changed by someone since it was read: a new membership is not the tool's.
                        $report = $fresh ? 'keep' : null;
                    }
                }
            }
            if ($plan->start !== null) {
                $start = $plan->start;
                $fresh = $plan->add ? $this->locked_membership($groupid, $userid) : null;
                if ($plan->add && $fresh) {
                    // Added by someone since it was read: theirs, not the tool's.
                    $start = self::FOREIGN;
                    $report = 'keep';
                }
                $m = $this->start_phase($target, $userid, $courseid, $m, $start);
                $this->remember_sources((int) $m->id, $plan->sources);
                if ($plan->add && !$fresh) {
                    $added = $this->core(fn() => groups_add_member($groupid, $userid, self::COMPONENT, (int) $m->id), $result);
                    $row = $this->locked_membership($groupid, $userid);
                    if (!$added || !$row || $row->component !== self::COMPONENT || (int) $row->itemid !== (int) $m->id) {
                        throw new \moodle_exception('addfailed', 'tool_adeleautogroup', '', $groupid);
                    }
                    // The identity of the row the tool added: from now on only this row is its own.
                    $DB->set_field('tool_adeleautogroup_member', 'gmid', $row->id, ['id' => $m->id]);
                    $m->gmid = (int) $row->id;
                    $this->changes++;
                }
            } else if ($plan->sources && $m) {
                $this->remember_sources((int) $m->id, $plan->sources);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            try {
                $transaction->rollback($e);
            } catch (\Throwable $rethrown) {
                // The rollback throws the cause again; the caller counts the person as an error.
                unset($rethrown);
            }
            throw $e;
        }
        return $report;
    }

    /**
     * The group membership of a person as it is now, locked until the end of the transaction, so a
     * concurrent manual removal and re-adding cannot slip between the check and the change.
     *
     * @param int $groupid The group.
     * @param int $userid The person.
     * @return \stdClass|null
     */
    private function locked_membership(int $groupid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record_sql(
            'SELECT id, groupid, userid, component, itemid, timeadded FROM {groups_members}
              WHERE groupid = :groupid AND userid = :userid FOR UPDATE',
            ['groupid' => $groupid, 'userid' => $userid]
        ) ?: null;
    }

    /**
     * Call the Groups API and count its database work apart from the tool's own (T18).
     *
     * @param callable $call The call.
     * @param \stdClass $result The run result.
     * @return mixed What the call returned.
     */
    private function core(callable $call, \stdClass $result) {
        global $DB;
        $reads = $DB->perf_get_reads();
        $writes = $DB->perf_get_writes();
        try {
            return $call();
        } finally {
            $result->stats['corereads'] += $DB->perf_get_reads() - $reads;
            $result->stats['corewrites'] += $DB->perf_get_writes() - $writes;
        }
    }

    /**
     * Begin a phase: a new member record, or the ended one taken up again.
     *
     * @param \stdClass $target The target.
     * @param int $userid The person.
     * @param int $courseid The course.
     * @param \stdClass|null $m The ended member record, if any.
     * @param string $status managed or foreign.
     * @return \stdClass The member record.
     */
    private function start_phase(\stdClass $target, int $userid, int $courseid, ?\stdClass $m, string $status): \stdClass {
        global $DB;
        $now = time();
        if ($m && !empty($m->id)) {
            if ($status !== self::MANAGED) {
                // Not the tool's row (any more): no identity is carried into the new phase.
                $m->gmid = 0;
            }
            $m->status = $status;
            $m->phase = (int) $m->phase + 1;
            $m->timemodified = $now;
            $DB->update_record('tool_adeleautogroup_member', $m);
            return $m;
        }
        $m = (object) [
            'targetid' => (int) $target->record->id, 'courseid' => $courseid, 'groupid' => (int) $target->record->groupid,
            'userid' => $userid, 'status' => $status, 'phase' => 1, 'gmid' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ];
        $m->id = $DB->insert_record('tool_adeleautogroup_member', $m);
        return $m;
    }

    /**
     * Change the status of a member record.
     *
     * @param \stdClass $m The record.
     * @param string $status The new status.
     * @return void
     */
    private function set_status(\stdClass $m, string $status): void {
        global $DB;
        $DB->update_record('tool_adeleautogroup_member', (object) ['id' => $m->id, 'status' => $status, 'timemodified' => time()]);
        $m->status = $status;
    }

    /**
     * Remember carrying sources of a phase.
     *
     * @param int $memberid The member record.
     * @param array $sources Sources [ueid, hostueid, lpid, hostid, active], all qualifying.
     * @return void
     */
    private function remember_sources(int $memberid, array $sources): void {
        global $DB;
        $rows = [];
        foreach ($sources as [$ueid, $hostueid, $lpid, $hostid]) {
            $rows[] = ['memberid' => $memberid, 'ueid' => $ueid, 'hostueid' => $hostueid, 'lpid' => $lpid,
                'hostid' => $hostid, 'timecreated' => time()];
        }
        if ($rows) {
            $DB->insert_records('tool_adeleautogroup_source', $rows);
        }
    }

    /**
     * Read again, under a lock, what the plan for a person was made on: no hold has been made for
     * the person since the snapshot, and the member record is still the one planned with (none,
     * or the same record in the same phase and status). Inside the person's transaction.
     *
     * @param \stdClass $target The target.
     * @param int $userid The person.
     * @param int $courseid The course.
     * @param \stdClass|null $m The member record the plan was made on.
     * @return bool
     */
    private function still_as_planned(\stdClass $target, int $userid, int $courseid, ?\stdClass $m): bool {
        global $DB;
        if ($DB->record_exists('tool_adeleautogroup_hold', ['courseid' => $courseid, 'userid' => $userid])) {
            return false;
        }
        if (empty($target->record->id)) {
            return $m === null;
        }
        $now = $DB->get_record_sql(
            'SELECT id, status, phase FROM {tool_adeleautogroup_member}
              WHERE targetid = :targetid AND userid = :userid FOR UPDATE',
            ['targetid' => (int) $target->record->id, 'userid' => $userid]
        );
        if (!$m || empty($m->id)) {
            return !$now;
        }
        return $now && (int) $now->id === (int) $m->id && $now->status === $m->status && (int) $now->phase === (int) $m->phase;
    }

    /**
     * Review the legacy sources of a course (E1): a legacy source that qualifies now becomes an
     * ordinary carrying source; one that does not qualify now is dropped. Phases left without a
     * carrying source end with the next run, the remove policy applies. An explicit action of the
     * course page, under the course lock; never automatic.
     *
     * @param int $courseid The course.
     * @return array{kept: int, dropped: int}
     */
    public function review_legacy(int $courseid): array {
        global $DB;
        $counts = ['kept' => 0, 'dropped' => 0];
        $config = course_config::get_or_default($courseid);
        $structure = structure::discover($courseid, $config, $this->adapter);
        $specs = resolver::resolve(rules::get_rules($courseid, true), $structure);
        $records = targets::get_all($courseid);
        $live = [];
        foreach ($specs as $mapkey => $spec) {
            if (isset($records[$mapkey]) && $records[$mapkey]->status === targets::OK) {
                $live[$mapkey] = (object) ['record' => $records[$mapkey], 'spec' => $spec, 'state' => 'ok'];
            }
        }
        if (!$live) {
            return $counts;
        }
        $data = $this->load($courseid, $live);
        foreach ($live as $target) {
            $candidates = $this->candidates($target, $data);
            foreach ($data->members[(int) $target->record->id] ?? [] as $userid => $m) {
                foreach ($data->sources[(int) $m->id] ?? [] as $source) {
                    if (!(int) $source->legacy) {
                        continue;
                    }
                    $key = (int) $source->ueid . ':' . (int) $source->hostueid;
                    if (!empty($candidates[$userid][$key][4])) {
                        $DB->set_field('tool_adeleautogroup_source', 'legacy', 0, ['id' => $source->id]);
                        $counts['kept']++;
                    } else {
                        $DB->delete_records('tool_adeleautogroup_source', ['id' => $source->id]);
                        $counts['dropped']++;
                    }
                }
            }
        }
        return $counts;
    }

    /**
     * Record the run (counts only) and keep the last ones.
     *
     * @param int $courseid The course.
     * @param string $origin Where the run came from.
     * @param \stdClass $result The result.
     * @param int $timestart When it started.
     * @return void
     */
    private function log(int $courseid, string $origin, \stdClass $result, int $timestart): void {
        global $DB;
        $DB->insert_record('tool_adeleautogroup_run', (object) array_merge($result->counts, [
            'courseid' => $courseid, 'origin' => \core_text::substr($origin, 0, 20), 'status' => $result->status,
            'message' => \core_text::substr((string) $result->message, 0, 250), 'timestart' => $timestart, 'timeend' => time(),
        ]));
        $keep = (int) (get_config('tool_adeleautogroup', 'runretention') ?: 20);
        $old = array_keys($DB->get_records_sql(
            'SELECT id FROM {tool_adeleautogroup_run} WHERE courseid = ? ORDER BY timestart DESC, id DESC',
            [$courseid],
            $keep,
            1000
        ));
        if ($old) {
            [$insql, $params] = $DB->get_in_or_equal($old);
            $DB->delete_records_select('tool_adeleautogroup_run', "id {$insql}", $params);
        }
    }
}
