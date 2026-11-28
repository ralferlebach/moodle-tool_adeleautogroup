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
 * The explicit per-course opt-in (D07, D10) and the course's operating roles (D01).
 *
 * A course without a row is not configured and inactive. Nothing - an enrolment, another course,
 * installation, upgrade, restore - activates a course; only {@see activate()}, called on a user's
 * explicit confirmation. Every activation and deactivation raises the revision: a task queued
 * under an older revision ends without touching a group (T22).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_config {
    /** @var string Table. */
    const TABLE = 'tool_adeleautogroup_course';

    /**
     * The configuration of a course, or null when it was never configured.
     *
     * @param int $courseid The course.
     * @return \stdClass|null
     */
    public static function get(int $courseid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['courseid' => $courseid]) ?: null;
    }

    /**
     * The configuration, or the defaults of an unconfigured course (inactive, target role only).
     *
     * @param int $courseid The course.
     * @return \stdClass
     */
    public static function get_or_default(int $courseid): \stdClass {
        return self::get($courseid) ?? (object) [
            'id' => 0, 'courseid' => $courseid, 'enabled' => 0, 'targetrole' => 1, 'hostrole' => 0, 'revision' => 0,
            'timeenabled' => 0,
        ];
    }

    /**
     * Whether automatic changes may happen in a course at all.
     *
     * @param int $courseid The course.
     * @return bool
     */
    public static function is_active(int $courseid): bool {
        $config = self::get($courseid);
        return $config && (int) $config->enabled === 1;
    }

    /**
     * Store the operating roles of a course (target course, host course); creates the row
     * inactive if there is none. Changes no group.
     *
     * @param int $courseid The course.
     * @param bool $targetrole Acts as target course Z.
     * @param bool $hostrole Acts as host course H.
     * @return \stdClass The configuration.
     */
    public static function set_roles(int $courseid, bool $targetrole, bool $hostrole): \stdClass {
        global $DB, $USER;
        $now = time();
        $config = self::get($courseid);
        if (!$config) {
            $config = (object) [
                'courseid' => $courseid, 'enabled' => 0, 'revision' => 0, 'timeenabled' => 0,
                'timecreated' => $now,
            ];
        }
        $config->targetrole = $targetrole ? 1 : 0;
        $config->hostrole = $hostrole ? 1 : 0;
        $config->usermodified = (int) $USER->id;
        $config->timemodified = $now;
        if (empty($config->id)) {
            $config->id = $DB->insert_record(self::TABLE, $config);
        } else {
            $DB->update_record(self::TABLE, $config);
        }
        return self::get($courseid);
    }

    /**
     * Activate the automation of a course, on a user's explicit confirmation.
     *
     * @param int $courseid The course.
     * @return \stdClass The configuration with the new revision.
     */
    public static function activate(int $courseid): \stdClass {
        return self::switch($courseid, true);
    }

    /**
     * Deactivate: stops every automatic change from now on, keeps groups, rules and exceptions.
     * Serialised with running work by the course lock, so no task mutates after this returns.
     *
     * @param int $courseid The course.
     * @return \stdClass The configuration with the new revision.
     */
    public static function deactivate(int $courseid): \stdClass {
        return self::switch($courseid, false);
    }

    /**
     * Switch a course on or off under the course lock and record it.
     *
     * @param int $courseid The course.
     * @param bool $on On or off.
     * @return \stdClass
     */
    private static function switch(int $courseid, bool $on): \stdClass {
        global $DB, $USER;
        $lock = lock::course($courseid);
        try {
            $config = self::get($courseid) ?? self::set_roles($courseid, true, false);
            $config->enabled = $on ? 1 : 0;
            $config->revision = (int) $config->revision + 1;
            if ($on) {
                $config->timeenabled = time();
            }
            $config->usermodified = (int) $USER->id;
            $config->timemodified = time();
            $DB->update_record(self::TABLE, $config);
        } finally {
            $lock->release();
        }
        $event = $on ? \tool_adeleautogroup\event\course_activated::class : \tool_adeleautogroup\event\course_deactivated::class;
        $event::create([
            'context' => \context_course::instance($courseid),
            'objectid' => $config->id,
            'other' => ['revision' => (int) $config->revision],
        ])->trigger();
        return $config;
    }
}
