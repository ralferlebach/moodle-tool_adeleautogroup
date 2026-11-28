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

use tool_adeleautogroup\local\adele_adapter;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\resolver;
use tool_adeleautogroup\local\rules;
use tool_adeleautogroup\local\structure;

/**
 * Structure discovery, rule logic and rule validation (T01, T02).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_adeleautogroup\local\structure
 * @covers     \tool_adeleautogroup\local\resolver
 * @covers     \tool_adeleautogroup\local\rules
 */
final class structure_test extends autogroup_testcase {
    /** @var \stdClass[] Courses z, h1, h2, h3. */
    private $c = [];
    /** @var int LP1 (in H1, H2). */
    private $lp1;
    /** @var int LP2 (in H3). */
    private $lp2;

    /**
     * Z in LP1 and LP2; LP1 in H1 and H2, LP2 in H3; Z without any enrolment.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        foreach (['z', 'h1', 'h2', 'h3'] as $key) {
            $this->c[$key] = $this->getDataGenerator()->create_course(['fullname' => strtoupper($key)]);
        }
        $other = $this->getDataGenerator()->create_course();
        // Z twice in LP1 (two nodes), LP1 embedded twice in H1: deduplicated.
        $this->lp1 = $this->path([(int) $this->c['z']->id, (int) $other->id, (int) $this->c['z']->id], 'LP1');
        $this->lp2 = $this->path([(int) $this->c['z']->id], 'LP2');
        $this->embed($this->lp1, (int) $this->c['h1']->id);
        $this->embed($this->lp1, (int) $this->c['h1']->id, '2');
        $this->embed($this->lp1, (int) $this->c['h2']->id);
        $this->embed($this->lp2, (int) $this->c['h3']->id);
    }

    /**
     * The whole structure, deduplicated, before anyone is enrolled (T01).
     *
     * @return void
     */
    public function test_discovery(): void {
        course_config::set_roles((int) $this->c['z']->id, true, false);
        $structure = $this->discover('z');
        $this->assertEquals([
            $this->lp1 => [(int) $this->c['h1']->id, (int) $this->c['h2']->id],
            $this->lp2 => [(int) $this->c['h3']->id],
        ], $structure->targetpaths);
        $this->assertEquals([], $structure->hostpaths, 'Host role off.');
        $this->assertEquals(['LP1', 'LP2'], array_values($structure->pathnames));
        $this->assertEquals(
            [(int) $this->c['h1']->id, (int) $this->c['h2']->id, (int) $this->c['h3']->id],
            $structure->hosts()
        );

        course_config::set_roles((int) $this->c['h1']->id, false, true);
        $this->assertEquals([$this->lp1], $this->discover('h1')->hostpaths);
        $this->assertEquals([], $this->discover('h1')->targetpaths, 'Target role off.');
    }

    /**
     * LP only, H only, LP and H; several rules for one group are OR; no wrong pairs (T02).
     *
     * @return void
     */
    public function test_rule_logic(): void {
        course_config::set_roles((int) $this->c['z']->id, true, false);
        $structure = $this->discover('z');
        $h1 = (int) $this->c['h1']->id;
        $h2 = (int) $this->c['h2']->id;
        $h3 = (int) $this->c['h3']->id;
        $rule = fn(array $f) => (object) array_merge(['id' => 1, 'role' => 'target', 'mode' => 'existing', 'groupid' => 7,
            'lpid' => 0, 'hostid' => 0, 'removepolicy' => 0, 'groupingid' => 0, 'enabled' => 1, 'lpfilter' => [],
            'hostfilter' => []], $f);
        $pairs = fn(array $specs, string $key) => array_values($specs[$key]->pairs);

        $specs = resolver::resolve([$rule(['lpid' => $this->lp1])], $structure);
        $this->assertEquals([['target', $this->lp1, 0]], $pairs($specs, 'g:7'));

        $specs = resolver::resolve([$rule(['hostid' => $h1])], $structure);
        $this->assertEquals([['target', $this->lp1, $h1]], $pairs($specs, 'g:7'), 'H1 hosts only LP1.');

        $specs = resolver::resolve([$rule(['lpid' => $this->lp2, 'hostid' => $h1])], $structure);
        $this->assertEquals([], $specs, 'LP2 is not in H1: no cross join.');

        $specs = resolver::resolve(
            [$rule(['lpid' => $this->lp1, 'hostid' => $h2]), $rule(['id' => 2, 'hostid' => $h3])],
            $structure
        );
        $this->assertEquals([['target', $this->lp1, $h2], ['target', $this->lp2, $h3]], $pairs($specs, 'g:7'), 'OR.');
        $this->assertEquals([1, 2], $specs['g:7']->ruleids);

        // Automatic modes with filters.
        $specs = resolver::resolve([$rule(['mode' => 'per_path', 'lpfilter' => [$this->lp2]])], $structure);
        $this->assertEquals(['p:' . $this->lp2], array_keys($specs));
        $specs = resolver::resolve([$rule(['mode' => 'per_host', 'hostfilter' => [$h1, $h3]])], $structure);
        $this->assertEquals(['h:' . $h1, 'h:' . $h3], array_keys($specs));
        $specs = resolver::resolve([$rule(['mode' => 'per_path_host'])], $structure);
        $this->assertEquals(["ph:{$this->lp1}:{$h1}", "ph:{$this->lp1}:{$h2}", "ph:{$this->lp2}:{$h3}"], array_keys($specs));

        // Disagreeing policies for one group block it.
        $specs = resolver::resolve(
            [$rule(['lpid' => $this->lp1]), $rule(['id' => 2, 'lpid' => $this->lp2, 'removepolicy' => 1])],
            $structure
        );
        $this->assertEquals('policy', $specs['g:7']->conflict);

        // A disabled rule counts for nothing.
        $this->assertEquals([], resolver::resolve([$rule(['lpid' => $this->lp1, 'enabled' => 0])], $structure));
    }

    /**
     * Validation refuses what the course's structure does not have (T02, T16).
     *
     * @return void
     */
    public function test_validation(): void {
        $zid = (int) $this->c['z']->id;
        course_config::set_roles($zid, true, false);
        $structure = $this->discover('z');
        $group = $this->getDataGenerator()->create_group(['courseid' => $zid]);
        $foreigngroup = $this->getDataGenerator()->create_group(['courseid' => $this->c['h1']->id]);
        $base = ['id' => 0, 'courseid' => $zid, 'role' => 'target', 'mode' => 'existing', 'groupid' => $group->id, 'lpid' => 0,
            'hostid' => 0, 'groupingmode' => 'none', 'groupingid' => 0, 'removepolicy' => 0, 'enabled' => 1, 'lpfilter' => [],
            'hostfilter' => []];
        $errors = fn(array $f) => array_keys(rules::validate((object) array_merge($base, $f), $structure));

        $this->assertEquals(['lpid'], $errors([]), 'A predicate is needed.');
        $this->assertEquals([], $errors(['lpid' => $this->lp1]));
        $this->assertEquals(
            ['groupid'],
            $errors(['groupid' => $foreigngroup->id, 'lpid' => $this->lp1]),
            'Group of another course.'
        );
        $this->assertEquals(['hostid'], $errors(['lpid' => $this->lp2, 'hostid' => $this->c['h1']->id]), 'No such pair.');
        $other = $this->path([(int) $this->c['h2']->id], 'Fremd');
        $this->assertEquals(['lpid'], $errors(['lpid' => $other]), 'A path that does not concern Z.');
        $this->assertEquals(['role'], $errors(['role' => 'host', 'lpid' => $this->lp1]), 'Host role is off.');
        $this->assertEquals(['lpfilter'], $errors(['mode' => 'per_path', 'lpfilter' => [$other]]));

        // Policy conflict with a saved rule for the same group.
        $this->rule($zid, ['groupid' => $group->id, 'lpid' => $this->lp1, 'removepolicy' => 0]);
        $this->assertEquals(['removepolicy'], $errors(['lpid' => $this->lp2, 'removepolicy' => 1]));
    }

    /**
     * A rule of another course cannot be read through this course (T16).
     *
     * @return void
     */
    public function test_rule_belongs_to_its_course(): void {
        $zid = (int) $this->c['z']->id;
        course_config::set_roles($zid, true, false);
        $group = $this->getDataGenerator()->create_group(['courseid' => $zid]);
        $ruleid = $this->rule($zid, ['groupid' => $group->id, 'lpid' => $this->lp1]);
        $this->assertNotNull(rules::get_rule($zid, $ruleid));
        $this->assertNull(rules::get_rule((int) $this->c['h1']->id, $ruleid));
    }

    /**
     * Discover a course.
     *
     * @param string $key The course key.
     * @return structure
     */
    private function discover(string $key): structure {
        $courseid = (int) $this->c[$key]->id;
        return structure::discover($courseid, course_config::get_or_default($courseid), new adele_adapter());
    }
}
