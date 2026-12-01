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
 * How learning paths, host courses and targets are named on the pages - without disclosing a
 * course the viewer may not see (Pflichtenheft 8: no disclosure of other courses' names).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class labels {
    /**
     * A learning path: "Name (id: 42)".
     *
     * @param int $lpid The path.
     * @param string[] $names lpid => name.
     * @return string
     */
    public static function path(int $lpid, array $names): string {
        return get_string('label_path', 'tool_adeleautogroup', [
            'name' => format_string($names[$lpid] ?? get_string('unknownpath', 'tool_adeleautogroup')),
            'id' => $lpid,
        ]);
    }

    /**
     * A host course: its name when the viewer may see the course, otherwise only its id. A course
     * in a hidden category counts as hidden.
     *
     * @param int $courseid The course.
     * @return string
     */
    public static function host(int $courseid): string {
        global $DB;
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        // A course in a hidden category is hidden as well (audit 01.12.2026, AG-05).
        $visible = $course->visible && (int) $DB->get_field('course_categories', 'visible', ['id' => $course->category]);
        if ($visible || has_capability('moodle/course:viewhiddencourses', $context)) {
            return get_string('label_host', 'tool_adeleautogroup', [
                'name' => format_string($course->fullname, true, ['context' => $context]),
                'id' => $courseid,
            ]);
        }
        return get_string('label_hiddenhost', 'tool_adeleautogroup', $courseid);
    }

    /**
     * What a target stands for.
     *
     * @param string $mapkey The key.
     * @param string[] $names lpid => name.
     * @return string
     */
    public static function target(string $mapkey, array $names): string {
        $parts = explode(':', $mapkey);
        switch ($parts[0]) {
            case 'g':
                return get_string('label_target_group', 'tool_adeleautogroup');
            case 'p':
                return self::path((int) $parts[1], $names);
            case 'h':
                return self::host((int) $parts[1]);
            case 'ph':
                return self::path((int) $parts[1], $names) . ' × ' . self::host((int) $parts[2]);
        }
        return s($mapkey);
    }

    /**
     * Options for a select of learning paths.
     *
     * @param int[] $lpids The paths.
     * @param string[] $names lpid => name.
     * @return string[] lpid => label
     */
    public static function path_options(array $lpids, array $names): array {
        $options = [];
        foreach ($lpids as $lpid) {
            $options[$lpid] = self::path($lpid, $names);
        }
        return $options;
    }

    /**
     * Options for a select of host courses.
     *
     * @param int[] $hostids The courses.
     * @return string[] courseid => label
     */
    public static function host_options(array $hostids): array {
        $options = [];
        foreach ($hostids as $hostid) {
            $options[$hostid] = self::host($hostid);
        }
        return $options;
    }
}
