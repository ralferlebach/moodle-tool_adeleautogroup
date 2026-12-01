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

use tool_adeleautogroup\local\reconciler;

/**
 * Reconcile one course, after the change that queued it was committed (Pflichtenheft 7.2, step 2).
 *
 * Carries the revision of the course at queueing time: if the course was deactivated (or
 * deactivated and activated again) since, the task ends without touching a group (T22). When
 * the ADELE state cannot be read, the task fails and Moodle retries it later - nothing changed.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_course extends \core\task\adhoc_task {
    /**
     * Queue a run for a course; an identical one already waiting is not queued twice.
     *
     * @param int $courseid The course.
     * @param int $revision Its revision now.
     * @param string $origin event, manual, activation.
     * @return void
     */
    public static function queue(int $courseid, int $revision, string $origin): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid, 'revision' => $revision, 'origin' => $origin]);
        $task->set_component('tool_adeleautogroup');
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_reconcile_course', 'tool_adeleautogroup');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        $data = $this->get_custom_data();
        $result = (new reconciler())->run((int) $data->courseid, (string) $data->origin, true, (int) $data->revision);
        mtrace("tool_adeleautogroup: course {$data->courseid}: {$result->status} " . json_encode($result->counts));
        if ($result->more || $result->counts['errors']) {
            // A portioned run (setting maxchanges) or people whose change was rolled back: the rest
            // follows as a new task under the same revision (AG-03 retry, AG-04 portioned backfill).
            // Not deduplicated against this very task (still queued while it runs); errors wait a
            // minute so a lasting failure does not spin.
            $task = new self();
            $task->set_custom_data(['courseid' => (int) $data->courseid, 'revision' => (int) $data->revision,
                'origin' => 'continue']);
            $task->set_component('tool_adeleautogroup');
            $task->set_next_run_time(time() + ($result->more ? 0 : 60));
            \core\task\manager::queue_adhoc_task($task);
        }
    }
}
