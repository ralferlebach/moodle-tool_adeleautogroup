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

namespace tool_adeleautogroup;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/autogroup_testcase.php');

/**
 * Query budget and the no-op run (T18): the number of queries does not grow with the number of
 * people (batched reads, chunks of 1000), and a run with nothing to do writes nothing but its log.
 * 2000 people only with ADELEAUTOGROUP_PERF_FULL=1 (it takes minutes to build).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\reconciler
 * @covers     \tool_adeleautogroup\local\adele_adapter
 */
final class performance_test extends autogroup_testcase {
    /** @var int Reads a no-op run may need, whatever the size: the budget. */
    const READ_BUDGET = 60;

    /**
     * Sizes.
     *
     * @return array
     */
    public static function size_provider(): array {
        $sizes = ['25' => [25], '100' => [100], '500' => [500]];
        if (getenv('ADELEAUTOGROUP_PERF_FULL')) {
            $sizes['2000'] = [2000];
        }
        return $sizes;
    }

    /**
     * Two paths, two hosts, overlapping sources; a first run, then a no-op run.
     *
     * @dataProvider size_provider
     * @param int $size People.
     * @return void
     */
    public function test_noop_run_budget(int $size): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $h1 = $gen->create_course();
        $h2 = $gen->create_course();
        $lpa = $this->path([(int) $z->id], 'A');
        $lpb = $this->path([(int) $z->id], 'B');
        $this->embed($lpa, (int) $h1->id);
        $this->embed($lpb, (int) $h2->id);
        for ($i = 0; $i < $size; $i++) {
            $userid = $this->learner($lpa, (int) $h1->id);
            if ($i % 3 === 0) {
                // Overlap: a second path and host for every third person.
                $gen->enrol_user($userid, $h2->id, 'student');
                $this->grant($lpb, $userid);
            }
        }
        $this->activate((int) $z->id);
        $this->rule((int) $z->id, ['mode' => 'per_path']);
        $this->rule((int) $z->id, ['mode' => 'per_host']);

        $first = $this->measure((int) $z->id);
        $this->assertGreaterThanOrEqual($size, $first['result']->counts['added']);
        $noop = $this->measure((int) $z->id);
        $counts = $noop['result']->counts;
        $this->assertEquals(0, $counts['created'] + $counts['added'] + $counts['removed'] + $counts['excluded']);
        // Writes: the run log, and at most the deletion of the oldest log entry.
        $this->assertLessThanOrEqual(2, $noop['writes'], 'The no-op run writes nothing but its log.');
        $this->assertLessThanOrEqual(self::READ_BUDGET, $noop['reads'], 'Reads do not grow with the number of people.');
        fwrite(STDERR, sprintf(
            "T18 size=%d first: reads=%d writes=%d %.2fs | noop: reads=%d writes=%d %.2fs mem=%.1fMB\n",
            $size,
            $first['reads'],
            $first['writes'],
            $first['time'],
            $noop['reads'],
            $noop['writes'],
            $noop['time'],
            $noop['memory'] / 1048576
        ));
        $this->assertGreaterThan(0, $DB->count_records('groups_members'));
    }

    /**
     * Run a course and count.
     *
     * @param int $courseid The course.
     * @return array result, reads, writes, time, memory.
     */
    private function measure(int $courseid): array {
        global $DB;
        $reads = $DB->perf_get_reads();
        $writes = $DB->perf_get_writes();
        $start = microtime(true);
        $result = $this->run_course($courseid);
        return [
            'result' => $result,
            'reads' => $DB->perf_get_reads() - $reads,
            'writes' => $DB->perf_get_writes() - $writes,
            'time' => microtime(true) - $start,
            'memory' => memory_get_peak_usage(),
        ];
    }
}
