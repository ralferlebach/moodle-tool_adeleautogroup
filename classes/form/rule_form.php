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

namespace tool_adeleautogroup\form;

use tool_adeleautogroup\local\labels;
use tool_adeleautogroup\local\rules;
use tool_adeleautogroup\local\structure;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit a rule. Every choice comes from the course itself - its groups, groupings and
 * the structure discovered for it; nothing is searched across the site (no autocomplete endpoint).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_form extends \moodleform {
    /**
     * Definition.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        /** @var structure $structure */
        $structure = $this->_customdata['structure'];
        $config = $this->_customdata['config'];
        $courseid = (int) $structure->courseid;

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $roles = [];
        if ((int) $config->targetrole === 1) {
            $roles['target'] = get_string('role_target', 'tool_adeleautogroup');
        }
        if ((int) $config->hostrole === 1) {
            $roles['host'] = get_string('role_host', 'tool_adeleautogroup');
        }
        $mform->addElement('select', 'role', get_string('rule_role', 'tool_adeleautogroup'), $roles);
        $mform->addHelpButton('role', 'rule_role', 'tool_adeleautogroup');

        $modes = [];
        foreach (rules::MODES as $mode) {
            $modes[$mode] = get_string('mode_' . $mode, 'tool_adeleautogroup');
        }
        $mform->addElement('select', 'mode', get_string('rule_mode', 'tool_adeleautogroup'), $modes);
        $mform->addHelpButton('mode', 'rule_mode', 'tool_adeleautogroup');

        // Mode "existing": the group and the predicate.
        $groups = [0 => get_string('choosedots')];
        foreach (groups_get_all_groups($courseid) as $group) {
            $groups[$group->id] = format_string($group->name);
        }
        $mform->addElement('select', 'groupid', get_string('rule_group', 'tool_adeleautogroup'), $groups);
        $mform->hideIf('groupid', 'mode', 'neq', 'existing');

        $paths = array_values(array_unique(array_merge(array_keys($structure->targetpaths), $structure->hostpaths)));
        $pathoptions = [0 => get_string('none')] + labels::path_options($paths, $structure->pathnames);
        $hostoptions = [0 => get_string('none')] + labels::host_options($structure->hosts());
        $mform->addElement('select', 'lpid', get_string('rule_lpid', 'tool_adeleautogroup'), $pathoptions);
        $mform->hideIf('lpid', 'mode', 'neq', 'existing');
        $mform->addElement('select', 'hostid', get_string('rule_hostid', 'tool_adeleautogroup'), $hostoptions);
        $mform->hideIf('hostid', 'mode', 'neq', 'existing');
        $mform->hideIf('hostid', 'role', 'eq', 'host');

        // Automatic modes: filters and grouping.
        $mform->addElement(
            'autocomplete',
            'lpfilter',
            get_string('rule_lpfilter', 'tool_adeleautogroup'),
            labels::path_options($paths, $structure->pathnames),
            ['multiple' => true]
        );
        $mform->addHelpButton('lpfilter', 'rule_lpfilter', 'tool_adeleautogroup');
        $mform->hideIf('lpfilter', 'mode', 'eq', 'existing');
        $mform->addElement(
            'autocomplete',
            'hostfilter',
            get_string('rule_hostfilter', 'tool_adeleautogroup'),
            labels::host_options($structure->hosts()),
            ['multiple' => true]
        );
        $mform->hideIf('hostfilter', 'mode', 'eq', 'existing');
        $mform->hideIf('hostfilter', 'role', 'eq', 'host');

        $mform->addElement('select', 'groupingmode', get_string('rule_groupingmode', 'tool_adeleautogroup'), [
            'none' => get_string('groupingmode_none', 'tool_adeleautogroup'),
            'existing' => get_string('groupingmode_existing', 'tool_adeleautogroup'),
            'new' => get_string('groupingmode_new', 'tool_adeleautogroup'),
        ]);
        $mform->addHelpButton('groupingmode', 'rule_groupingmode', 'tool_adeleautogroup');
        $mform->hideIf('groupingmode', 'mode', 'eq', 'existing');
        $groupings = [0 => get_string('choosedots')];
        foreach (groups_get_all_groupings($courseid) as $grouping) {
            $groupings[$grouping->id] = format_string($grouping->name);
        }
        $mform->addElement('select', 'groupingid', get_string('rule_grouping', 'tool_adeleautogroup'), $groupings);
        $mform->hideIf('groupingid', 'groupingmode', 'neq', 'existing');
        $mform->hideIf('groupingid', 'mode', 'eq', 'existing');
        $mform->addElement('text', 'groupingname', get_string('rule_groupingname', 'tool_adeleautogroup'), ['size' => 60]);
        $mform->setType('groupingname', PARAM_TEXT);
        $mform->hideIf('groupingname', 'groupingmode', 'neq', 'new');
        $mform->hideIf('groupingname', 'mode', 'eq', 'existing');

        $mform->addElement(
            'advcheckbox',
            'removepolicy',
            get_string('rule_removepolicy', 'tool_adeleautogroup'),
            get_string('rule_removepolicy_label', 'tool_adeleautogroup')
        );
        $mform->addHelpButton('removepolicy', 'rule_removepolicy', 'tool_adeleautogroup');
        $mform->setDefault('removepolicy', 0);
        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('rule_enabled', 'tool_adeleautogroup'),
            get_string('rule_enabled_label', 'tool_adeleautogroup')
        );
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons();
    }

    /**
     * Validation: the rule must make sense in this course and agree with the other rules.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $rule = (object) $data;
        $rule->lpfilter = $data['lpfilter'] ?? [];
        $rule->hostfilter = $data['hostfilter'] ?? [];
        $rule->groupingid = ($data['groupingmode'] ?? 'none') === 'existing' ? (int) ($data['groupingid'] ?? 0) : 0;
        if (
            ($data['mode'] ?? '') !== 'existing' && ($data['groupingmode'] ?? 'none') === 'new'
                && trim((string) ($data['groupingname'] ?? '')) === ''
        ) {
            $errors['groupingname'] = get_string('required');
        }
        return $errors + rules::validate($rule, $this->_customdata['structure']);
    }
}
