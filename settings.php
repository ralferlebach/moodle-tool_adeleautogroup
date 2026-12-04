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
 * Site settings of tool_adeleautogroup and the overview of configured courses.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Moodle builds the 'tools' category only for site administrators (admin/settings/plugins.php,
// $hassiteconfig), but loads this file for everybody whose admin tree is built - a manager without
// site configuration, for one. Without that parent, $ADMIN->add() reported "parent does not exist!" (#7):
// the category and the settings exist only where 'tools' does.
if ($ADMIN->locate('tools')) {
    $ADMIN->add('tools', new admin_category('tool_adeleautogroup_category', get_string('pluginname', 'tool_adeleautogroup')));
}

if ($hassiteconfig && $ADMIN->locate('tool_adeleautogroup_category')) {
    $settings = new admin_settingpage('tool_adeleautogroup', get_string('settings', 'tool_adeleautogroup'));
    $settings->add(new admin_setting_heading(
        'tool_adeleautogroup/names',
        get_string('settings_names', 'tool_adeleautogroup'),
        get_string('settings_names_desc', 'tool_adeleautogroup')
    ));
    foreach (['pattern_path', 'pattern_host', 'pattern_pathhost'] as $pattern) {
        $settings->add(new admin_setting_configtext(
            'tool_adeleautogroup/' . $pattern,
            get_string($pattern, 'tool_adeleautogroup'),
            get_string('pattern_desc', 'tool_adeleautogroup'),
            get_string($pattern . '_default', 'tool_adeleautogroup'),
            PARAM_TEXT,
            80
        ));
    }
    $settings->add(new admin_setting_heading(
        'tool_adeleautogroup/operation',
        get_string('settings_operation', 'tool_adeleautogroup'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'tool_adeleautogroup/sweepbudget',
        get_string('sweepbudget', 'tool_adeleautogroup'),
        get_string('sweepbudget_desc', 'tool_adeleautogroup'),
        300,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'tool_adeleautogroup/runretention',
        get_string('runretention', 'tool_adeleautogroup'),
        get_string('runretention_desc', 'tool_adeleautogroup'),
        20,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'tool_adeleautogroup/maxchanges',
        get_string('maxchanges', 'tool_adeleautogroup'),
        get_string('maxchanges_desc', 'tool_adeleautogroup'),
        1000,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'tool_adeleautogroup/ledgerretention',
        get_string('ledgerretention', 'tool_adeleautogroup'),
        get_string('ledgerretention_desc', 'tool_adeleautogroup'),
        365,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'tool_adeleautogroup/holdmaxdays',
        get_string('holdmaxdays', 'tool_adeleautogroup'),
        get_string('holdmaxdays_desc', 'tool_adeleautogroup'),
        365,
        PARAM_INT
    ));
    $ADMIN->add('tool_adeleautogroup_category', $settings);
}

// The overview of configured courses, guarded by tool/adeleautogroup:overview (system context,
// manager). Site administrators find it in the tool's category; a manager without site
// configuration has no 'tools' category, so it is registered under 'reports' (always part of the
// admin tree, admin/settings/top.php). Same page, same capability - nobody gains access.
$overview = new admin_externalpage(
    'tool_adeleautogroup_overview',
    get_string('overview', 'tool_adeleautogroup'),
    new moodle_url('/admin/tool/adeleautogroup/overview.php'),
    'tool/adeleautogroup:overview'
);
$ADMIN->add($ADMIN->locate('tool_adeleautogroup_category') ? 'tool_adeleautogroup_category' : 'reports', $overview);
