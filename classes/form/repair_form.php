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

use tool_adeleautogroup\local\targets;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Repair a target: link a group of the course or create a new one.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repair_form extends \moodleform {
    /**
     * Definition.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $target = $this->_customdata['target'];
        $mform->addElement('select', 'repairmode', get_string('repairmode', 'tool_adeleautogroup'), [
            'link' => get_string('repairmode_link', 'tool_adeleautogroup'),
            'create' => get_string('repairmode_create', 'tool_adeleautogroup'),
        ]);
        $groups = [0 => get_string('choosedots')];
        foreach (groups_get_all_groups((int) $target->courseid) as $group) {
            if (!targets::group_taken_by_other_target((int) $target->courseid, (int) $group->id, $target->mapkey)) {
                $groups[$group->id] = format_string($group->name);
            }
        }
        $mform->addElement('select', 'groupid', get_string('rule_group', 'tool_adeleautogroup'), $groups);
        $mform->hideIf('groupid', 'repairmode', 'neq', 'link');
        $mform->addElement('text', 'name', get_string('groupname', 'group'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->setDefault('name', $this->_customdata['name']);
        $mform->hideIf('name', 'repairmode', 'neq', 'create');
        $mform->addElement(
            'advcheckbox',
            'confirmrepair',
            get_string('repair_confirm', 'tool_adeleautogroup'),
            get_string('repair_confirm_label', 'tool_adeleautogroup')
        );
        $mform->addRule('confirmrepair', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(true, get_string('repair', 'tool_adeleautogroup'));
    }

    /**
     * Validation.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $target = $this->_customdata['target'];
        if (empty($data['confirmrepair'])) {
            $errors['confirmrepair'] = get_string('required');
        }
        if ($data['repairmode'] === 'link') {
            $group = groups_get_group((int) $data['groupid']);
            if (
                !$group || (int) $group->courseid !== (int) $target->courseid
                    || targets::group_taken_by_other_target((int) $target->courseid, (int) $group->id, $target->mapkey)
                    || (targets::is_existing($target) && $GLOBALS['DB']->record_exists(
                        'tool_adeleautogroup_target',
                        ['courseid' => $target->courseid, 'mapkey' => 'g:' . (int) $group->id]
                    ))
            ) {
                $errors['groupid'] = get_string('error_group', 'tool_adeleautogroup');
            }
        } else if (trim((string) $data['name']) === '') {
            $errors['name'] = get_string('required');
        }
        return $errors;
    }
}
