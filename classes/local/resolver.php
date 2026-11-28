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
 * Rules to target groups: what each group stands for, without side effects (Pflichtenheft 3).
 *
 * Every target has a stable key - the group course plus its dimension, never a name, a node or a
 * course module: "g:GROUPID" for a chosen group, "p:LP", "h:HOST", "ph:LP:HOST" for automatic
 * ones. And it has its predicate: the pairs (role, learning path, host course or 0) of which a
 * person needs one to qualify. Several rules for one group are OR; LP and host within one rule
 * are checked for the same pair, never across paths (T02). A learning path group serves the
 * course as target and as host alike: one native group, the union of both sources.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resolver {
    /**
     * Resolve the enabled rules of a course against its structure.
     *
     * @param \stdClass[] $rules Rules with filters (rules::get_rules()).
     * @param structure $structure The structure.
     * @return \stdClass[] mapkey => spec {mapkey, kind, mode, groupid, lpid, hostid, pairs, ruleids,
     *     removepolicy, groupingid, conflict}
     */
    public static function resolve(array $rules, structure $structure): array {
        $specs = [];
        foreach ($rules as $rule) {
            if (empty($rule->enabled)) {
                continue;
            }
            foreach (self::expand($rule, $structure) as $mapkey => $target) {
                if (!isset($specs[$mapkey])) {
                    $specs[$mapkey] = (object) [
                        'mapkey' => $mapkey,
                        'kind' => $rule->mode === 'existing' ? 'existing' : 'auto',
                        'mode' => $rule->mode,
                        'groupid' => $rule->mode === 'existing' ? (int) $rule->groupid : 0,
                        'lpid' => $target['lpid'],
                        'hostid' => $target['hostid'],
                        'pairs' => [],
                        'ruleids' => [],
                        'removepolicy' => (int) $rule->removepolicy,
                        'groupingid' => (int) $rule->groupingid,
                        'conflict' => null,
                    ];
                }
                $spec = $specs[$mapkey];
                if ((int) $rule->removepolicy !== $spec->removepolicy || (int) $rule->groupingid !== $spec->groupingid) {
                    // One group, one policy (D05): rules that disagree are refused when saved and,
                    // should they exist anyway, block the group instead of guessing.
                    $spec->conflict = 'policy';
                }
                $spec->ruleids[] = (int) $rule->id;
                foreach ($target['pairs'] as $pair) {
                    $spec->pairs[implode('|', $pair)] = $pair;
                }
            }
        }
        ksort($specs);
        return $specs;
    }

    /**
     * The targets of one rule: mapkey => ['lpid', 'hostid', 'pairs' => [[role, lpid, hostid], ...]].
     *
     * @param \stdClass $rule The rule.
     * @param structure $structure The structure.
     * @return array
     */
    private static function expand(\stdClass $rule, structure $structure): array {
        $targets = [];
        $lpfilter = array_map('intval', $rule->lpfilter ?? []);
        $hostfilter = array_map('intval', $rule->hostfilter ?? []);
        $lpok = fn(int $lpid) => !$lpfilter || in_array($lpid, $lpfilter, true);
        $hostok = fn(int $hostid) => !$hostfilter || in_array($hostid, $hostfilter, true);
        $lpid = (int) $rule->lpid;
        $hostid = (int) $rule->hostid;

        if ($rule->role === 'host') {
            $paths = $structure->hostpaths;
            if ($rule->mode === 'existing') {
                if ($lpid && in_array($lpid, $paths, true)) {
                    $targets['g:' . (int) $rule->groupid] = ['lpid' => $lpid, 'hostid' => 0, 'pairs' => [['host', $lpid, 0]]];
                }
            } else if ($rule->mode === 'per_path') {
                foreach ($paths as $id) {
                    if ($lpok($id)) {
                        $targets['p:' . $id] = ['lpid' => $id, 'hostid' => 0, 'pairs' => [['host', $id, 0]]];
                    }
                }
            }
            return $targets;
        }

        switch ($rule->mode) {
            case 'existing':
                $pairs = [];
                if ($lpid && $hostid) {
                    if ($structure->has_pair($lpid, $hostid)) {
                        $pairs[] = ['target', $lpid, $hostid];
                    }
                } else if ($lpid) {
                    if (isset($structure->targetpaths[$lpid])) {
                        $pairs[] = ['target', $lpid, 0];
                    }
                } else if ($hostid) {
                    foreach ($structure->targetpaths as $id => $hostids) {
                        if (in_array($hostid, $hostids, true)) {
                            $pairs[] = ['target', $id, $hostid];
                        }
                    }
                }
                if ($pairs) {
                    $targets['g:' . (int) $rule->groupid] = ['lpid' => $lpid, 'hostid' => $hostid, 'pairs' => $pairs];
                }
                break;
            case 'per_path':
                foreach (array_keys($structure->targetpaths) as $id) {
                    if ($lpok($id)) {
                        $targets['p:' . $id] = ['lpid' => $id, 'hostid' => 0, 'pairs' => [['target', $id, 0]]];
                    }
                }
                break;
            case 'per_host':
                foreach ($structure->targetpaths as $id => $hostids) {
                    if (!$lpok($id)) {
                        continue;
                    }
                    foreach ($hostids as $host) {
                        if ($hostok($host)) {
                            $targets['h:' . $host] ??= ['lpid' => 0, 'hostid' => $host, 'pairs' => []];
                            $targets['h:' . $host]['pairs'][] = ['target', $id, $host];
                        }
                    }
                }
                break;
            case 'per_path_host':
                foreach ($structure->targetpaths as $id => $hostids) {
                    if (!$lpok($id)) {
                        continue;
                    }
                    foreach ($hostids as $host) {
                        if ($hostok($host)) {
                            $targets["ph:{$id}:{$host}"] = ['lpid' => $id, 'hostid' => $host, 'pairs' => [['target', $id, $host]]];
                        }
                    }
                }
                break;
        }
        return $targets;
    }
}
