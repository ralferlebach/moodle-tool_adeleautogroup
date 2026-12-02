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

/**
 * The course lock: activation, deactivation and every mutating run of one course take it, so they
 * never interleave (Pflichtenheft 7.2, step 3).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lock {
    /** @var int Seconds to wait for the lock, unless the setting locktimeout says otherwise. */
    const TIMEOUT = 60;

    /**
     * Take the lock of a course.
     *
     * @param int $courseid The course.
     * @return \core\lock\lock
     * @throws \moodle_exception When the lock cannot be had in time (the caller retries).
     */
    public static function course(int $courseid): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('tool_adeleautogroup');
        $timeout = (int) get_config('tool_adeleautogroup', 'locktimeout') ?: self::TIMEOUT;
        $lock = $factory->get_lock('course' . $courseid, $timeout);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'tool_adeleautogroup', '', $courseid);
        }
        return $lock;
    }

    /**
     * Do something under the lock of a course if the lock can be had within $timeout seconds.
     * Housekeeping (cleanup) uses this: a course that is busy is left for the next sweep instead
     * of holding the sweep up.
     *
     * @param int $courseid The course.
     * @param callable $work What to do; its return value is returned.
     * @param int $timeout Seconds to wait.
     * @return mixed The return value of $work, or null when the lock was not had.
     */
    public static function try_course(int $courseid, callable $work, int $timeout = 5) {
        $factory = \core\lock\lock_config::get_lock_factory('tool_adeleautogroup');
        $lock = $factory->get_lock('course' . $courseid, $timeout);
        if (!$lock) {
            return null;
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
