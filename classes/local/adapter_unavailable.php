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
 * The state of the ADELE plugins cannot be read: a plugin is missing, too old or switched off.
 *
 * "Unknown" is never "nobody": whoever catches this blocks and retries, and changes no group
 * (Pflichtenheft 2.2, L10).
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class adapter_unavailable extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $reason Why the state cannot be read (not translated, for logs and the status line).
     */
    public function __construct(string $reason) {
        parent::__construct('adapterunavailable', 'tool_adeleautogroup', '', $reason, $reason);
    }
}
