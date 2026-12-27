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

namespace local_aiusageguard\task;

use local_aiusageguard\local\alerts;
use local_aiusageguard\local\month;
use local_aiusageguard\local\pause;

/**
 * The hourly check of this month against the limits: alerts, pause and resume.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_limits extends \core\task\scheduled_task {
    /**
     * Returns the name of the task, as the administrator sees it.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskchecklimits', 'local_aiusageguard');
    }

    /**
     * Runs the check.
     */
    public function execute() {
        $month = month::current();

        alerts::delete_old($month);
        // A pause of an earlier month ends before this month is looked at.
        pause::update($month);
        alerts::send_due($month);
        pause::pause_if_due($month);
    }
}
