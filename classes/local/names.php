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
 * Initial names of automatically created groups and groupings (L02, L03).
 *
 * Only the initial name: once created, a group is identified by its id, and a new name given in
 * Moodle stays (L04). The patterns are site settings with the placeholders {lpname}, {lpid},
 * {coursename} and {courseid}; no personal data ever goes into a name.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class names {
    /** @var int Moodle's limit for group and grouping names. */
    const MAXLENGTH = 254;

    /**
     * The initial name of an automatic group.
     *
     * @param string $mapkey p:LP, h:HOST or ph:LP:HOST.
     * @param string[] $pathnames lpid => name.
     * @return string
     */
    public static function group(string $mapkey, array $pathnames): string {
        $parts = explode(':', $mapkey);
        $lpid = 0;
        $hostid = 0;
        switch ($parts[0]) {
            case 'p':
                $lpid = (int) $parts[1];
                $pattern = 'pattern_path';
                break;
            case 'h':
                $hostid = (int) $parts[1];
                $pattern = 'pattern_host';
                break;
            case 'ph':
                $lpid = (int) $parts[1];
                $hostid = (int) $parts[2];
                $pattern = 'pattern_pathhost';
                break;
            default:
                throw new \coding_exception('No automatic group: ' . $mapkey);
        }
        $template = (string) get_config('tool_adeleautogroup', $pattern);
        if (trim($template) === '') {
            $template = get_string($pattern . '_default', 'tool_adeleautogroup');
        }
        $coursename = '';
        if ($hostid) {
            $course = get_course($hostid);
            $coursename = format_string($course->fullname, true, ['context' => \context_course::instance($hostid)]);
        }
        $name = strtr($template, [
            '{lpname}' => format_string($pathnames[$lpid] ?? ''),
            '{lpid}' => (string) $lpid,
            '{coursename}' => $coursename,
            '{courseid}' => (string) $hostid,
        ]);
        return \core_text::substr(trim(strip_tags($name)), 0, self::MAXLENGTH);
    }

    /**
     * The proposed name of a new grouping for a dimension.
     *
     * @param string $mode per_path, per_host or per_path_host.
     * @return string
     */
    public static function grouping(string $mode): string {
        return get_string('groupingname_' . $mode, 'tool_adeleautogroup');
    }

    /**
     * A name not used by another group of the course, from a base name: "base (2)", "base (3)", ...
     *
     * @param int $courseid The course.
     * @param string $base The name wanted.
     * @return string
     */
    public static function unique(int $courseid, string $base): string {
        $name = $base;
        for ($n = 2; groups_get_group_by_name($courseid, $name); $n++) {
            $suffix = " ({$n})";
            $name = \core_text::substr($base, 0, self::MAXLENGTH - \core_text::strlen($suffix)) . $suffix;
        }
        return $name;
    }
}
