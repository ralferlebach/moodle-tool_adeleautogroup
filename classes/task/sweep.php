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

namespace tool_adeleautogroup\task;

use tool_adeleautogroup\local\adapter_unavailable;
use tool_adeleautogroup\local\reconciler;

/**
 * The safety net (Pflichtenheft 7.2, step 4): reconcile the active courses, both ways - missed
 * events, expired time windows, final unenrolments, structure changes - within a time budget,
 * continuing where the last run stopped. Only active courses; a course that fails is logged and
 * the sweep moves on.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sweep extends \core\task\scheduled_task {
    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_sweep', 'tool_adeleautogroup');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        $budget = max(10, (int) (get_config('tool_adeleautogroup', 'sweepbudget') ?: 300));
        $deadline = time() + $budget;
        $cursor = (int) get_config('tool_adeleautogroup', 'sweepcursor');
        $courseids = array_map('intval', $DB->get_fieldset_select(
            'tool_adeleautogroup_course',
            'courseid',
            'enabled = 1',
            [],
            'courseid'
        ));
        // Continue after the last course handled, then wrap around.
        $order = array_merge(
            array_filter($courseids, fn($id) => $id > $cursor),
            array_filter($courseids, fn($id) => $id <= $cursor)
        );
        $reconciler = new reconciler();
        $done = 0;
        foreach ($order as $courseid) {
            if (time() >= $deadline) {
                mtrace("tool_adeleautogroup: sweep budget used, continuing after course {$cursor} next time");
                break;
            }
            try {
                $result = $reconciler->run($courseid, 'sweep', true);
                mtrace("tool_adeleautogroup: course {$courseid}: {$result->status} " . json_encode($result->counts));
                if ($result->more) {
                    // A large course is done in portions (setting maxchanges): the rest as a task,
                    // so one course does not hold the sweep (AG-04).
                    $config = \tool_adeleautogroup\local\course_config::get($courseid);
                    \tool_adeleautogroup\task\reconcile_course::queue($courseid, (int) $config->revision, 'continue');
                }
            } catch (adapter_unavailable $e) {
                // The same for every course: stop, retry with the next sweep.
                mtrace('tool_adeleautogroup: ADELE not readable, sweep stopped: ' . $e->a);
                return;
            } catch (\Throwable $e) {
                mtrace("tool_adeleautogroup: course {$courseid} failed: " . $e->getMessage());
            }
            $cursor = $courseid;
            set_config('sweepcursor', $cursor, 'tool_adeleautogroup');
            $done++;
        }
        if ($done === count($order)) {
            set_config('sweepcursor', 0, 'tool_adeleautogroup');
        }
        $expired = \tool_adeleautogroup\local\cleanup::expired_ledger();
        if ($expired) {
            mtrace("tool_adeleautogroup: {$expired} records of ended phases past the retention deleted");
        }
        $holds = \tool_adeleautogroup\local\cleanup::expired_holds();
        if ($holds) {
            mtrace("tool_adeleautogroup: {$holds} privacy holds ended");
        }
        $orphans = \tool_adeleautogroup\local\cleanup::orphans();
        if ($orphans) {
            mtrace("tool_adeleautogroup: records of {$orphans} deleted courses or people removed");
        }
    }
}
