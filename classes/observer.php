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

namespace local_aiusageguard;

use local_aiusageguard\local\pause;

/**
 * Notices at once when somebody turns an AI placement on or off by hand.
 *
 * The hourly task notices it too, but would miss a placement that is turned on and off again
 * between two runs.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A setting of the site was changed and logged.
     *
     * @param \core\event\config_log_created $event The event.
     */
    public static function config_changed(\core\event\config_log_created $event): void {
        $plugin = (string) ($event->other['plugin'] ?? '');
        if (($event->other['name'] ?? '') === 'enabled' && str_starts_with($plugin, 'aiplacement_')) {
            pause::placement_changed();
        }
    }
}
