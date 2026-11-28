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
 * - Phase. A phase starts with the first qualifying source and carries every source seen during
 *   it. It ends only when every one of those enrolments is gone - deleted, not suspended, not
 *   expired, not switched off (D03, D04). Within a phase nothing is added back; a manual change is
 *   final for the phase.
 * - Ownership. The tool owns exactly the memberships it created itself: groups_add_member() with
 *   component tool_adeleautogroup and the member record id as itemid. A membership that was there
 *   before, or was added again by hand, is "foreign" and never claimed (L05, L06).
 * - Removal. Only with the group's removal policy on, only at the end of the phase, and only the
 *   tool's own, unchanged membership (D05). Off: nothing is ever removed by the tool.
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

    /** @var adele_adapter */
    private $adapter;

    /**
     * Constructor.
     *
     * @param adele_adapter|null $adapter The read facade (a test may pass its own).
     */
    public function __construct(?adele_adapter $adapter = null) {
        $this->adapter = $adapter ?? new adele_adapter();
    }

    /**
     * Reconcile a course, or compute its plan without writing anything.
     *
     * @param int $courseid The course.
     * @param string $origin event, sweep, manual, activation, cli, preview.
     * @param bool $apply False: preview, no write of any kind.
     * @param int|null $revision The revision the work was queued under; null: the current one.
     * @return \stdClass {status, counts, targets, entries, message, pathnames}
     */
    public function run(int $courseid, string $origin, bool $apply, ?int $revision = null): \stdClass {
        $result = (object) [
            'status' => 'ok',
            'counts' => ['created' => 0, 'added' => 0, 'removed' => 0, 'excluded' => 0, 'skipped' => 0, 'blocked' => 0],
            'targets' => [],
            'entries' => [],
            'message' => '',
            'pathnames' => [],
        ];
        $timestart = time();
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
                // Read again under the lock: a deactivation that won the race ends this run here.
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
     * Compare and act, target by target.
     *
     * @param int $courseid The course.
     * @param \stdClass $result The result being built.
     * @param bool $apply Write or only plan.
     * @return void
     */
    private function memberships(int $courseid, \stdClass $result, bool $apply): void {
        global $DB;
        $live = array_filter($result->targets, fn($t) => $t->state === 'ok' || $t->state === 'new');
        if (!$live) {
            return;
        }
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
        $aues = [
            'target' => $this->adapter->adele_enrolments($courseid, instance_manager::KIND_TARGET, $lps['target']),
            'host' => $this->adapter->adele_enrolments($courseid, instance_manager::KIND_HOST, $lps['host']),
        ];
        $byuser = ['target' => [], 'host' => []];
        $userids = [];
        foreach ($aues as $role => $list) {
            foreach ($list as $ue) {
                $byuser[$role][$ue->lpid][$ue->userid][] = $ue;
                $userids[$ue->userid] = $ue->userid;
            }
        }
        // What the tool knows already.
        $targetids = array_filter(array_map(fn($t) => $t->record->id ?? 0, $live));
        $members = [];
        $sources = [];
        if ($targetids) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($targetids), SQL_PARAMS_NAMED, 't');
            foreach ($DB->get_records_select('tool_adeleautogroup_member', "targetid {$insql}", $params) as $m) {
                $members[(int) $m->targetid][(int) $m->userid] = $m;
                $userids[(int) $m->userid] = (int) $m->userid;
            }
            $memberids = [];
            foreach ($members as $list) {
                foreach ($list as $m) {
                    $memberids[] = (int) $m->id;
                }
            }
            foreach (array_chunk($memberids, adele_adapter::CHUNK) as $chunk) {
                [$msql, $mparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'm');
                foreach ($DB->get_records_select('tool_adeleautogroup_source', "memberid {$msql}", $mparams) as $s) {
                    $sources[(int) $s->memberid][] = $s;
                }
            }
        }
        // Independent host enrolments and participation, per host, for all these people.
        $independent = [];
        $participants = [];
        foreach ($hosts as $hostid) {
            $independent[$hostid] = $this->adapter->independent_enrolments($hostid, $userids);
            $participants[$hostid] = $this->adapter->participants($hostid, $userids);
        }
        // Which of the remembered enrolments still exist.
        $remembered = [];
        foreach ($sources as $list) {
            foreach ($list as $s) {
                $remembered[] = (int) $s->ueid;
                if ((int) $s->hostueid) {
                    $remembered[] = (int) $s->hostueid;
                }
            }
        }
        $exists = $this->adapter->existing_enrolments($remembered);
        // The groups as they are.
        $groupof = fn($t) => (int) ($t->record->groupid ?? ($t->spec->kind === 'existing' ? $t->spec->groupid : 0));
        $groupids = array_filter(array_map($groupof, $live));
        $gms = [];
        if ($groupids) {
            [$gsql, $gparams] = $DB->get_in_or_equal(array_values(array_unique($groupids)), SQL_PARAMS_NAMED, 'g');
            $rs = $DB->get_recordset_select(
                'groups_members',
                "groupid {$gsql}",
                $gparams,
                '',
                'id, groupid, userid, component, itemid'
            );
            foreach ($rs as $gm) {
                $gms[(int) $gm->groupid][(int) $gm->userid] = $gm;
            }
            $rs->close();
        }

        foreach ($live as $mapkey => $target) {
            $candidates = [];
            foreach ($target->spec->pairs as [$role, $lpid, $hostid]) {
                foreach ($byuser[$role][$lpid] ?? [] as $userid => $ues) {
                    foreach ($ues as $ue) {
                        if (!$hostid) {
                            $candidates[$userid][$ue->id . ':0'] = [$ue->id, 0, $lpid, 0, $ue->effective];
                            continue;
                        }
                        foreach ($independent[$hostid][$userid] ?? [] as $hueid => $heffective) {
                            $active = $ue->effective && $heffective && isset($participants[$hostid][$userid]);
                            $candidates[$userid][$ue->id . ':' . $hueid] = [$ue->id, $hueid, $lpid, $hostid, $active];
                        }
                    }
                }
            }
            $record = $target->record;
            $groupid = $groupof($target);
            $known = $record ? ($members[(int) $record->id] ?? []) : [];
            $people = array_unique(array_merge(array_keys($candidates), array_keys($known)));
            sort($people);
            foreach ($people as $userid) {
                $m = $known[$userid] ?? null;
                $action = $this->decide(
                    $target,
                    $userid,
                    $candidates[$userid] ?? [],
                    $m,
                    $m ? ($sources[(int) $m->id] ?? []) : [],
                    $exists,
                    $groupid ? ($gms[$groupid][$userid] ?? null) : null,
                    $apply,
                    $courseid
                );
                if ($action !== null) {
                    $result->counts[$action === 'keep' ? 'skipped' : $action] =
                        ($result->counts[$action === 'keep' ? 'skipped' : $action] ?? 0) + 1;
                    if ($action !== 'keep') {
                        $result->entries[] = (object) ['mapkey' => $mapkey, 'userid' => $userid, 'action' => $action];
                    }
                }
            }
        }
    }

    /**
     * The state machine for one person in one target group.
     *
     * @param \stdClass $target The target.
     * @param int $userid The person.
     * @param array $current Current sources: key => [ueid, hostueid, lpid, hostid, active].
     * @param \stdClass|null $m The member record.
     * @param \stdClass[] $stored The sources of the current phase.
     * @param array $exists ueid => true for remembered enrolments that still exist.
     * @param \stdClass|null $gm The group membership, if any.
     * @param bool $apply Write or only plan.
     * @param int $courseid The course.
     * @return string|null added, removed, excluded, keep - or null for nothing to report.
     */
    private function decide(
        \stdClass $target,
        int $userid,
        array $current,
        ?\stdClass $m,
        array $stored,
        array $exists,
        ?\stdClass $gm,
        bool $apply,
        int $courseid
    ): ?string {
        global $DB;
        $ours = fn() => $gm && $m && $gm->component === self::COMPONENT && (int) $gm->itemid === (int) $m->id;
        $report = null;

        if ($m && $m->status !== self::ENDED) {
            $alive = array_filter($stored, fn($s) => isset($exists[(int) $s->ueid])
                && (!(int) $s->hostueid || isset($exists[(int) $s->hostueid])));
            if ($alive || (!$stored && $current)) {
                // The phase goes on: whatever happens to the sources, nothing is added back.
                if ($apply) {
                    $this->remember_sources((int) $m->id, $current, $stored);
                }
                $status = $m->status;
                if ($status === self::MANAGED) {
                    if (!$gm) {
                        $status = self::EXCLUDED;
                    } else if (!$ours()) {
                        $status = self::FOREIGN;
                    }
                } else if ($status === self::FOREIGN && !$gm) {
                    $status = self::EXCLUDED;
                } else if ($status === self::EXCLUDED && $gm) {
                    $status = self::FOREIGN;
                }
                if ($status !== $m->status) {
                    if ($apply) {
                        $this->set_status($m, $status);
                    }
                    return $status === self::EXCLUDED ? 'excluded' : 'keep';
                }
                return 'keep';
            }
            // Every enrolment that carried the phase is gone: the phase is over (D03, D04).
            $removeown = $m->status === self::MANAGED && (int) $target->spec->removepolicy === 1 && $ours();
            if ($apply) {
                // Ended first: the removal below must not read as a manual one to the observer.
                $this->set_status($m, self::ENDED);
                $DB->delete_records('tool_adeleautogroup_source', ['memberid' => $m->id]);
                if ($removeown) {
                    groups_remove_member((int) $target->record->groupid, $userid);
                }
            }
            if ($removeown) {
                $report = 'removed';
                $gm = null;
            }
            $m->status = self::ENDED;
        }

        // No phase (any more): a new one starts with the first qualifying source.
        $qualifies = (bool) array_filter($current, fn($c) => $c[4]);
        if (!$qualifies) {
            return $report;
        }
        if ($gm) {
            // Already in the group: the tool's own old membership is taken up again, anything else
            // stays the person's own (T11).
            $status = $ours() ? self::MANAGED : self::FOREIGN;
            if ($apply) {
                $m = $this->start_phase($target, $userid, $courseid, $m, $status);
                $this->remember_sources((int) $m->id, $current, []);
            }
            return $report ?? 'keep';
        }
        if ($apply) {
            $m = $this->start_phase($target, $userid, $courseid, $m, self::MANAGED);
            $this->remember_sources((int) $m->id, $current, []);
            groups_add_member((int) $target->record->groupid, $userid, self::COMPONENT, (int) $m->id);
        }
        return 'added';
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
            $m->status = $status;
            $m->phase = (int) $m->phase + 1;
            $m->timemodified = $now;
            $DB->update_record('tool_adeleautogroup_member', $m);
            return $m;
        }
        $m = (object) [
            'targetid' => (int) $target->record->id, 'courseid' => $courseid, 'groupid' => (int) $target->record->groupid,
            'userid' => $userid, 'status' => $status, 'phase' => 1, 'timecreated' => $now, 'timemodified' => $now,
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
     * Add the current sources of a phase to the ones remembered.
     *
     * @param int $memberid The member record.
     * @param array $current Current sources.
     * @param \stdClass[] $stored Remembered sources.
     * @return void
     */
    private function remember_sources(int $memberid, array $current, array $stored): void {
        global $DB;
        $known = [];
        foreach ($stored as $s) {
            $known[(int) $s->ueid . ':' . (int) $s->hostueid] = true;
        }
        $rows = [];
        foreach ($current as $key => [$ueid, $hostueid, $lpid, $hostid]) {
            if (!isset($known[$key])) {
                $rows[] = [
                    'memberid' => $memberid, 'ueid' => $ueid, 'hostueid' => $hostueid, 'lpid' => $lpid, 'hostid' => $hostid,
                    'timecreated' => time(),
                ];
            }
        }
        if ($rows) {
            $DB->insert_records('tool_adeleautogroup_source', $rows);
        }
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
