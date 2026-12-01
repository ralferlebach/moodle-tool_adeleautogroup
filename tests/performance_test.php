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

use tool_adeleautogroup\local\course_config;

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
    /** @var int Reads a no-op run may need, whatever the number of people: the budget. */
    const READ_BUDGET = 80;

    /** @var string Where the measurements are written for the CI artefact (env, optional). */
    const REPORT_ENV = 'ADELEAUTOGROUP_PERF_REPORT';

    /**
     * Sizes: people.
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
     * Sizes: learning paths, hosts and rules.
     *
     * @return array
     */
    public static function structure_provider(): array {
        return ['1' => [1], '10' => [10], '100' => [100]];
    }

    /**
     * Three paths, three hosts, overlapping sources, three automatic rules; the first run in
     * portions, then a cold and a warm no-op run (T18; audit 01.12.2026, AG-04).
     *
     * @dataProvider size_provider
     * @param int $size People.
     * @return void
     */
    public function test_noop_run_budget(int $size): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        $hosts = [];
        $paths = [];
        foreach (['A', 'B', 'C'] as $i => $name) {
            $hosts[$i] = (int) $gen->create_course()->id;
            $paths[$i] = $this->path([(int) $z->id], $name);
            $this->embed($paths[$i], $hosts[$i]);
        }
        for ($n = 0; $n < $size; $n++) {
            $userid = $this->learner($paths[0], $hosts[0]);
            // Overlap: every second person on path B too, every third on path C too.
            foreach ([1 => 2, 2 => 3] as $i => $every) {
                if ($n % $every === 0) {
                    $gen->enrol_user($userid, $hosts[$i], 'student');
                    $this->grant($paths[$i], $userid);
                }
            }
        }
        $this->activate((int) $z->id);
        foreach (['per_path', 'per_host', 'per_path_host'] as $mode) {
            $this->rule((int) $z->id, ['mode' => $mode]);
        }

        // The first run, in portions of at most maxchanges changes.
        $first = ['reads' => 0, 'writes' => 0, 'corereads' => 0, 'corewrites' => 0, 'time' => 0.0, 'runs' => 0, 'added' => 0];
        do {
            $m = $this->measure((int) $z->id);
            foreach (['reads', 'writes', 'time'] as $k) {
                $first[$k] += $m[$k];
            }
            $first['corereads'] += $m['result']->stats['corereads'];
            $first['corewrites'] += $m['result']->stats['corewrites'];
            $first['added'] += $m['result']->counts['added'];
            $first['runs']++;
            $this->assertEquals(0, $m['result']->counts['errors']);
            $this->assertLessThanOrEqual(1000, $m['result']->counts['added'] + $m['result']->counts['removed']);
        } while ($m['result']->more && $first['runs'] < 20);
        $this->assertFalse($m['result']->more);
        $expected = $size + intdiv($size + 1, 2) + intdiv($size + 2, 3);
        // One membership per person and path, per host and per pair.
        $this->assertEquals(3 * $expected, $first['added']);
        $this->assertEquals((int) ceil(3 * $expected / 1000), $first['runs'], 'Portions of 1000 changes.');

        \cache_helper::purge_all();
        $cold = $this->measure((int) $z->id);
        $warm = $this->measure((int) $z->id);
        foreach (['cold' => $cold, 'warm' => $warm] as $label => $noop) {
            $counts = $noop['result']->counts;
            $this->assertEquals(
                0,
                $counts['created'] + $counts['added'] + $counts['removed'] + $counts['excluded'],
                "{$label}: a no-op run changes nothing."
            );
            $this->assertEquals(
                0,
                $noop['result']->stats['corereads'] + $noop['result']->stats['corewrites'],
                "{$label}: a no-op run does not call the Groups API."
            );
            // Writes: the run log, and at most the deletion of the oldest log entry.
            $this->assertLessThanOrEqual(2, $noop['writes'], "{$label}: the no-op run writes nothing but its log.");
            $this->assertLessThanOrEqual(self::READ_BUDGET, $noop['reads'], "{$label}: reads do not grow with the people.");
        }
        $this->report(sprintf(
            "T18 people=%d lp=3 hosts=3 rules=3 db=%s | first: runs=%d reads=%d (core %d) writes=%d (core %d) %.2fs"
                . " | noop cold: reads=%d writes=%d %.2fs | noop warm: reads=%d writes=%d %.2fs mem=%.1fMB",
            $size,
            $DB->get_dbfamily(),
            $first['runs'],
            $first['reads'],
            $first['corereads'],
            $first['writes'],
            $first['corewrites'],
            $first['time'],
            $cold['reads'],
            $cold['writes'],
            $cold['time'],
            $warm['reads'],
            $warm['writes'],
            $warm['time'],
            memory_get_peak_usage() / 1048576
        ));
    }

    /**
     * 1, 10, 100 learning paths with a host each and as many rules: the reads of a no-op run grow
     * with the targets at most linearly, and the discovery of the structure does not grow with
     * them at all (one batch, no N+1; local_adele #20).
     *
     * @dataProvider structure_provider
     * @param int $n Paths, hosts and rules.
     * @return void
     */
    public function test_structure_scale(int $n): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $z = $gen->create_course();
        course_config::set_roles((int) $z->id, true, false);
        for ($i = 0; $i < $n; $i++) {
            $host = (int) $gen->create_course()->id;
            $lp = $this->path([(int) $z->id], 'P' . $i);
            $this->embed($lp, $host);
            $this->learner($lp, $host);
            $group = $gen->create_group(['courseid' => $z->id]);
            $this->rule((int) $z->id, ['groupid' => $group->id, 'lpid' => $lp, 'hostid' => $host]);
        }
        $this->activate((int) $z->id);
        $first = $this->measure((int) $z->id);
        $this->assertEquals($n, $first['result']->counts['added']);

        $adapter = new \tool_adeleautogroup\local\adele_adapter();
        $reads = $DB->perf_get_reads();
        $structure = \tool_adeleautogroup\local\structure::discover((int) $z->id, course_config::get((int) $z->id), $adapter);
        $discovery = $DB->perf_get_reads() - $reads;
        $this->assertCount($n, $structure->hosts());
        $this->assertLessThanOrEqual(12, $discovery, 'The discovery reads in batches, whatever the number of paths.');

        $noop = $this->measure((int) $z->id);
        $this->assertEquals(0, $noop['result']->counts['added'] + $noop['result']->counts['removed']);
        $this->assertLessThanOrEqual(self::READ_BUDGET + 3 * $n, $noop['reads'], 'At most linear in the targets.');
        $this->report(sprintf(
            "T18 structure lp=hosts=rules=%d db=%s | discovery reads=%d | first: reads=%d (core %d) writes=%d %.2fs"
                . " | noop: reads=%d writes=%d %.2fs",
            $n,
            $DB->get_dbfamily(),
            $discovery,
            $first['reads'],
            $first['result']->stats['corereads'],
            $first['writes'],
            $first['time'],
            $noop['reads'],
            $noop['writes'],
            $noop['time']
        ));
    }

    /**
     * Write a measurement to STDERR and, when asked for, to the report file of the CI.
     *
     * @param string $line The line.
     * @return void
     */
    private function report(string $line): void {
        fwrite(STDERR, $line . "\n");
        $file = getenv(self::REPORT_ENV);
        if ($file) {
            file_put_contents($file, $line . "\n", FILE_APPEND);
        }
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
