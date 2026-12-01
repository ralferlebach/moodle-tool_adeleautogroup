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
 * Plugin version and metadata.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'tool_adeleautogroup';
$plugin->version   = 2026120100;
$plugin->requires  = 2024100700; // Moodle 4.5.
// Moodle 4.5 only (D08): 5.x follows once all three ADELE plugins are released for it, each
// concrete version with its own CI matrix - no supported flag for an untested version.
$plugin->supported = [405, 405];
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0-dev';

// The minimum version of each ADELE plugin that provides the read API this tool uses (the adapter,
// classes/local/adele_adapter.php): ADELE 0.8.0, build 2026120100 (inverse read API, local_adele #20). The ADELE
// plugins do not depend on this tool - it is optional, there is no dependency back.
$plugin->dependencies = [
    'enrol_adele' => 2026120100,
    'local_adele' => 2026120100,
    'mod_adele' => 2026120100,
];
