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

/**
 * The integration scenarios M01-M08 of the audit of 01.12.2026: fixtures built the way ADELE builds
 * them, regular runs through Moodle's own task CLI in separate processes, snapshots with the
 * auditor's read-only tool, assertions on the snapshots, and every snapshot, diff and process log
 * kept as evidence.
 *
 * Writes test data. Runs only on a disposable CI site: the environment variable
 * ADELEAUTOGROUP_INTEGRATION must be "writes-test-data".
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_adeleautogroup\integration;

use tool_adeleautogroup\local\actions;
use tool_adeleautogroup\local\course_config;
use tool_adeleautogroup\local\rules;

/**
 * Fixture, runs, snapshots and assertions of one scenario.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scenario {
    /** @var string The scenario, M01 ... M08. */
    public $name;
    /** @var string Directory for the evidence. */
    private $out;
    /** @var \testing_data_generator */
    public $gen;
    /** @var int Snapshot counter. */
    private $step = 0;
    /** @var array Results: [ok, message]. */
    private $results = [];
    /** @var resource The log of the scenario. */
    private $log;

    /**
     * Start a scenario.
     *
     * @param string $name M01 ... M08.
     * @param string $out Evidence directory.
     */
    public function __construct(string $name, string $out) {
        global $CFG;
        if (getenv('ADELEAUTOGROUP_INTEGRATION') !== 'writes-test-data') {
            throw new \coding_exception('Integration scenarios write test data: set ADELEAUTOGROUP_INTEGRATION=writes-test-data '
                . 'on a disposable site only.');
        }
        require_once($CFG->dirroot . '/lib/phpunit/classes/util.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->dirroot . '/user/lib.php');
        require_once(__DIR__ . '/../fixtures/adele_world.php');
        $this->name = $name;
        $this->out = rtrim($out, '/');
        @mkdir($this->out, 0700, true);
        $this->log = fopen("{$this->out}/{$name}-log.txt", 'a');
        $this->gen = \phpunit_util::get_data_generator();
        \core\session\manager::set_user(get_admin());
        $this->note("scenario {$name} start " . gmdate('c'));
    }

    /**
     * Write a line to the scenario log.
     *
     * @param string $line The line.
     * @return void
     */
    public function note(string $line): void {
        fwrite($this->log, $line . "\n");
        fwrite(STDERR, "[{$this->name}] {$line}\n");
    }

    /**
     * A course with a short name that no earlier run used (the generator counts from 1 in every
     * process).
     *
     * @param string $fullname Full name.
     * @param array $extra More fields.
     * @return int
     */
    public function course(string $fullname, array $extra = []): int {
        $short = $this->name . '-' . substr(md5(uniqid('', true)), 0, 10);
        return (int) $this->gen->create_course(array_merge(['fullname' => $fullname, 'shortname' => $short], $extra))->id;
    }

    /**
     * A user with a user name no earlier run used.
     *
     * @return \stdClass
     */
    public function user(): \stdClass {
        $name = strtolower($this->name) . '-' . substr(md5(uniqid('', true)), 0, 10);
        return $this->gen->create_user(['username' => $name, 'email' => $name . '@example.invalid']);
    }

    /**
     * Keep values for a later phase of a scenario (another process, after an upgrade).
     *
     * @param string $key Scenario family, e.g. U01.
     * @param array $values Values.
     * @return void
     */
    public function put_state(string $key, array $values): void {
        file_put_contents("{$this->out}/{$key}-state.json", json_encode($values, JSON_PRETTY_PRINT));
    }

    /**
     * Values an earlier phase kept.
     *
     * @param string $key Scenario family.
     * @return array
     */
    public function get_state(string $key): array {
        $file = "{$this->out}/{$key}-state.json";
        if (!is_readable($file)) {
            throw new \coding_exception("No state of {$key}: run its first phase first.");
        }
        return json_decode(file_get_contents($file), true);
    }

    /**
     * The core inventory of a course's group memberships, read directly (for when the tool's tables
     * are gone: uninstall). Written as a TSV file in the evidence.
     *
     * @param int $courseid Course.
     * @param string $label Label.
     * @return array gm id => [groupid, userid, component, itemid, timeadded]
     */
    public function core_inventory(int $courseid, string $label): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT gm.id, gm.groupid, gm.userid, gm.component, gm.itemid, gm.timeadded
               FROM {groups_members} gm JOIN {groups} g ON g.id = gm.groupid
              WHERE g.courseid = ? ORDER BY gm.id',
            [$courseid]
        );
        $result = [];
        $lines = [];
        foreach ($rows as $r) {
            $result[(int) $r->id] = [(int) $r->groupid, (int) $r->userid, (string) $r->component, (int) $r->itemid,
                (int) $r->timeadded];
            $lines[] = implode("\t", array_merge(['CORE_INVENTORY', $r->id], $result[(int) $r->id]));
        }
        $tables = $DB->get_tables(false);
        $lines[] = "TOOL_TABLES\t" . count(array_filter($tables, fn($t) => strpos($t, 'tool_adeleautogroup_') === 0));
        file_put_contents(
            sprintf('%s/%s-inv-%02d-%s-c%d.tsv', $this->out, $this->name, ++$this->step, $label, $courseid),
            implode("\n", $lines) . "\n"
        );
        return $result;
    }

    /**
     * A file in the evidence directory of this scenario.
     *
     * @param string $name File name.
     * @return string Path.
     */
    public function file(string $name): string {
        return "{$this->out}/{$this->name}-{$name}";
    }

    /**
     * A learning path with one node per course (local_adele's JSON).
     *
     * @param int[] $nodecourseids Node courses.
     * @param string $name Name.
     * @return int
     */
    public function path(array $nodecourseids, string $name): int {
        return \tool_adeleautogroup_adele_world::path($nodecourseids, $name);
    }

    /**
     * Embed a path in a host course (a mod_adele activity record).
     *
     * @param int $lpid Path.
     * @param int $hostid Host.
     * @return void
     */
    public function embed(int $lpid, int $hostid): void {
        \tool_adeleautogroup_adele_world::embed($lpid, $hostid);
    }

    /**
     * Every node of the path accessible for the user, then enrol_adele's own reconciliation.
     *
     * @param int $lpid Path.
     * @param int $userid User.
     * @return void
     */
    public function grant(int $lpid, int $userid): void {
        \tool_adeleautogroup_adele_world::grant($lpid, $userid);
    }

    /**
     * A learner: own enrolment in the host, then the ADELE enrolment in the node course(s).
     *
     * @param int $lpid Path.
     * @param int $hostid Host.
     * @return int
     */
    public function learner(int $lpid, int $hostid): int {
        $user = $this->user();
        $this->gen->enrol_user($user->id, $hostid, 'student');
        $this->grant($lpid, (int) $user->id);
        return (int) $user->id;
    }

    /**
     * The ADELE target enrolment of a user in a course.
     *
     * @param int $lpid Path.
     * @param int $courseid Course.
     * @param int $userid User.
     * @return \stdClass|null
     */
    public function adele_ue(int $lpid, int $courseid, int $userid): ?\stdClass {
        global $DB;
        $instance = \enrol_adele\local\instance_manager::get_instances(
            $lpid,
            \enrol_adele\local\instance_manager::KIND_TARGET
        )[$courseid] ?? null;
        return $instance ? ($DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]) ?: null) : null;
    }

    /**
     * Change or end an enrolment through its plugin.
     *
     * @param \stdClass $ue The user enrolment.
     * @param int|null $status New status; null: unenrol for good.
     * @return void
     */
    public function enrolment(\stdClass $ue, ?int $status): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $ue->enrolid], '*', MUST_EXIST);
        $plugin = enrol_get_plugin($instance->enrol);
        if ($status === null) {
            $plugin->unenrol_user($instance, (int) $ue->userid);
        } else {
            $plugin->update_user_enrol($instance, (int) $ue->userid, $status);
        }
    }

    /**
     * Save a rule the way the form does.
     *
     * @param int $courseid Course.
     * @param array $fields Fields.
     * @return int
     */
    public function rule(int $courseid, array $fields): int {
        $rule = (object) array_merge(['id' => 0, 'courseid' => $courseid, 'role' => 'target', 'mode' => 'existing',
            'groupid' => 0, 'lpid' => 0, 'hostid' => 0, 'groupingmode' => 'none', 'groupingid' => 0, 'groupingname' => '',
            'removepolicy' => 0, 'enabled' => 1, 'lpfilter' => [], 'hostfilter' => []], $fields);
        return rules::save($rule);
    }

    /**
     * The preview the course page shows: computed, nothing written.
     *
     * @param int $courseid Course.
     * @return \stdClass
     */
    public function preview(int $courseid): \stdClass {
        return (new \tool_adeleautogroup\local\reconciler())->run($courseid, 'preview', false);
    }

    /**
     * Activate as the course page does it: under the preview of the current revision, confirmed.
     *
     * @param int $courseid Course.
     * @return void
     */
    public function activate(int $courseid): void {
        $revision = (int) course_config::get_or_default($courseid)->revision;
        $this->preview($courseid);
        actions::perform($courseid, 'activate', ['confirm' => 1, 'revision' => $revision]);
        $this->note("activated course {$courseid} under preview revision {$revision}");
    }

    /**
     * Deactivate as the course page does it.
     *
     * @param int $courseid Course.
     * @return void
     */
    public function deactivate(int $courseid): void {
        actions::perform($courseid, 'deactivate', ['confirm' => 1]);
        $this->note("deactivated course {$courseid}");
    }

    /**
     * A regular run: Moodle's adhoc task CLI in its own process, as cron would.
     *
     * @param string $label For the log.
     * @return string The output.
     */
    public function cron(string $label = 'cron'): string {
        global $CFG;
        $output = $this->exec([PHP_BINARY, $CFG->dirroot . '/admin/cli/adhoc_task.php', '--execute'], $label);
        \cache_helper::purge_all();
        return $output;
    }

    /**
     * The sweep in its own process.
     *
     * @return string The output.
     */
    public function sweep(): string {
        global $CFG;
        $output = $this->exec([PHP_BINARY, $CFG->dirroot . '/admin/cli/scheduled_task.php',
            '--execute=\\tool_adeleautogroup\\task\\sweep'], 'sweep');
        \cache_helper::purge_all();
        return $output;
    }

    /**
     * Run a command, log its output.
     *
     * @param string[] $command The command.
     * @param string $label Label.
     * @return string Output.
     */
    public function exec(array $command, string $label): string {
        $line = implode(' ', array_map('escapeshellarg', $command));
        $output = [];
        $rc = 0;
        exec($line . ' 2>&1', $output, $rc);
        $text = implode("\n", $output);
        file_put_contents(
            "{$this->out}/{$this->name}-proc-" . sprintf('%02d', ++$this->step) . "-{$label}.log",
            '$ ' . $line . "\n" . $text . "\nexit {$rc}\n"
        );
        $this->note("{$label}: exit {$rc}");
        if ($rc !== 0) {
            $this->check(false, "{$label} exited with {$rc}");
        }
        return $text;
    }

    /**
     * A snapshot with the auditor's tool (read-only account, consistent read-only transaction).
     *
     * @param int $courseid Course.
     * @param string $label Label.
     * @return array tag => list of rows (arrays of columns).
     */
    public function snapshot(int $courseid, string $label): array {
        global $CFG;
        $driver = getenv('AG_DRIVER');
        $tooldir = getenv('AG_TOOLDIR') ?: __DIR__ . '/audit';
        $command = ['bash', $tooldir . '/AG_snapshot.sh', $driver, getenv('AG_DATABASE'), $CFG->prefix, (string) $courseid];
        foreach (array_filter(explode(' ', (string) getenv('AG_CONNECTION'))) as $arg) {
            $command[] = $arg;
        }
        $file = sprintf('%s/%s-snap-%02d-%s-c%d.tsv', $this->out, $this->name, ++$this->step, $label, $courseid);
        $rc = 0;
        $output = [];
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>' . escapeshellarg($file . '.err'), $output, $rc);
        file_put_contents($file, implode("\n", $output) . "\n");
        $this->note("snapshot {$label} course {$courseid}: " . count($output) . " rows, exit {$rc}");
        if ($rc !== 0) {
            throw new \moodle_exception('snapshot failed: ' . file_get_contents($file . '.err'));
        }
        $rows = [];
        foreach ($output as $line) {
            $cols = explode("\t", $line);
            $rows[$cols[0]][] = array_slice($cols, 1);
        }
        $rows['_file'] = $file;
        return $rows;
    }

    /**
     * Write the diff of two snapshots, optionally without the RUN lines.
     *
     * @param array $a Snapshot.
     * @param array $b Snapshot.
     * @param bool $withoutruns Leave RUN out.
     * @param string[] $alsoskip Further tags to leave out (VERSION across an upgrade).
     * @return string The diff, '' for none.
     */
    public function diff(array $a, array $b, bool $withoutruns = false, array $alsoskip = []): string {
        $skip = array_merge($withoutruns ? ['RUN'] : [], $alsoskip);
        $read = function (array $s) use ($skip) {
            $lines = file($s['_file'], FILE_IGNORE_NEW_LINES);
            return array_values(array_filter($lines, fn($l) => !in_array(explode("\t", $l)[0], $skip, true)));
        };
        $fa = tempnam(sys_get_temp_dir(), 'ag');
        $fb = tempnam(sys_get_temp_dir(), 'ag');
        file_put_contents($fa, implode("\n", $read($a)) . "\n");
        file_put_contents($fb, implode("\n", $read($b)) . "\n");
        $output = [];
        exec('diff -u ' . escapeshellarg($fa) . ' ' . escapeshellarg($fb), $output);
        unlink($fa);
        unlink($fb);
        $diff = implode("\n", $output);
        $name = basename($a['_file'], '.tsv') . '__' . basename($b['_file'], '.tsv')
            . ($skip ? '-ohne-' . implode('-', $skip) : '') . '.diff';
        file_put_contents("{$this->out}/{$name}", $diff . "\n");
        return $diff;
    }

    /**
     * Rows of a tag whose column $col equals $value.
     *
     * @param array $snap Snapshot.
     * @param string $tag Tag.
     * @param int $col Column (0 = first after the tag).
     * @param string $value Value.
     * @return array
     */
    public function rows(array $snap, string $tag, int $col = -1, string $value = ''): array {
        $rows = $snap[$tag] ?? [];
        return $col < 0 ? $rows : array_values(array_filter($rows, fn($r) => ($r[$col] ?? null) === $value));
    }

    /**
     * The CORE_MEMBER row of a user in a group, if any: [id, groupid, userid, component, itemid].
     *
     * @param array $snap Snapshot.
     * @param int $groupid Group.
     * @param int $userid User.
     * @return array|null
     */
    public function core_member(array $snap, int $groupid, int $userid): ?array {
        foreach ($snap['CORE_MEMBER'] ?? [] as $r) {
            if ((int) $r[1] === $groupid && (int) $r[2] === $userid) {
                return $r;
            }
        }
        return null;
    }

    /**
     * The LEDGER row of a user in a group, if any: [id, targetid, groupid, userid, status, phase].
     *
     * @param array $snap Snapshot.
     * @param int $groupid Group.
     * @param int $userid User.
     * @return array|null
     */
    public function ledger(array $snap, int $groupid, int $userid): ?array {
        foreach ($snap['LEDGER'] ?? [] as $r) {
            if ((int) $r[2] === $groupid && (int) $r[3] === $userid) {
                return $r;
            }
        }
        return null;
    }

    /**
     * Record an assertion.
     *
     * @param bool $ok Passed.
     * @param string $message What was checked.
     * @return void
     */
    public function check(bool $ok, string $message): void {
        $this->results[] = [$ok, $message];
        $this->note(($ok ? 'PASS ' : 'FAIL ') . $message);
    }

    /**
     * Finish: write the result file; the exit code of the scenario.
     *
     * @return int 0 when every check passed.
     */
    public function finish(): int {
        $failed = array_filter($this->results, fn($r) => !$r[0]);
        $lines = array_map(fn($r) => ($r[0] ? 'PASS ' : 'FAIL ') . $r[1], $this->results);
        $summary = sprintf('%s: %d checks, %d failed', $this->name, count($this->results), count($failed));
        file_put_contents("{$this->out}/{$this->name}-result.txt", implode("\n", $lines) . "\n" . $summary . "\n");
        $this->note($summary);
        fclose($this->log);
        return ($failed || !$this->results) ? 1 : 0;
    }
}
