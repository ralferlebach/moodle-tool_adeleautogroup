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
 * explicit confirmation of the preview of the current revision.
 *
 * Every change that bears on what a run would do - activation, deactivation, roles, rules, repair,
 * resetting an exception - is made under the course lock and raises the revision ({@see change()}):
 * a task queued under an older revision ends without touching a group (T22), a run in progress
 * finishes before the change, and a preview made before the change cannot activate the course any
 * more (audit 01.12.2026, AG-02/AG-04).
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
        global $DB;
        return self::change($courseid, function (\stdClass $config) use ($DB, $targetrole, $hostrole) {
            $DB->update_record(self::TABLE, (object) ['id' => $config->id, 'targetrole' => $targetrole ? 1 : 0,
                'hostrole' => $hostrole ? 1 : 0]);
            return null;
        }) ?? self::get($courseid);
    }

    /**
     * Make a change that bears on what a run would do: under the course lock, then raise the
     * revision. Creates the configuration row (inactive) if there is none.
     *
     * @param int $courseid The course.
     * @param callable $change Called with the configuration row; its return value is returned.
     * @return mixed What the change returned.
     */
    public static function change(int $courseid, callable $change) {
        global $DB, $USER;
        $lock = lock::course($courseid);
        try {
            $config = self::ensure_row($courseid);
            $result = $change($config);
            $DB->update_record(self::TABLE, (object) ['id' => $config->id,
                'revision' => (int) $DB->get_field(self::TABLE, 'revision', ['id' => $config->id]) + 1,
                'usermodified' => (int) $USER->id, 'timemodified' => time()]);
        } finally {
            $lock->release();
        }
        return $result;
    }

    /**
     * The configuration row, created inactive with the defaults if there is none.
     *
     * @param int $courseid The course.
     * @return \stdClass
     */
    private static function ensure_row(int $courseid): \stdClass {
        global $DB, $USER;
        $config = self::get($courseid);
        if ($config) {
            return $config;
        }
        $now = time();
        $config = (object) ['courseid' => $courseid, 'enabled' => 0, 'targetrole' => 1, 'hostrole' => 0, 'revision' => 0,
            'timeenabled' => 0, 'usermodified' => (int) $USER->id, 'timecreated' => $now, 'timemodified' => $now];
        $config->id = $DB->insert_record(self::TABLE, $config);
        return $config;
    }

    /**
     * Activate the automation of a course, on a user's explicit confirmation of the preview made
     * for the given revision. A change since that preview raised the revision: refused (D07, D10).
     *
     * @param int $courseid The course.
     * @param int|null $previewrevision The revision the confirmed preview was made for; null only
     *     for callers that check it themselves (tests, CLI).
     * @return \stdClass The configuration with the new revision.
     */
    public static function activate(int $courseid, ?int $previewrevision = null): \stdClass {
        return self::switch($courseid, true, $previewrevision);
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
     * @param int|null $previewrevision See {@see activate()}.
     * @return \stdClass
     */
    private static function switch(int $courseid, bool $on, ?int $previewrevision = null): \stdClass {
        global $DB, $USER;
        $lock = lock::course($courseid);
        try {
            $config = self::ensure_row($courseid);
            if ($on && $previewrevision !== null && $previewrevision !== (int) $config->revision) {
                throw new \moodle_exception('previewstale', 'tool_adeleautogroup');
            }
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
