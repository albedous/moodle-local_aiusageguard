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

namespace local_aiusageguard\event;

use local_aiusageguard\local\month;

/**
 * The plugin turned AI placements off because the site limit was reached.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_paused extends \core\event\base {
    /**
     * Returns the event for a pause.
     *
     * @param month $month The month whose limit was reached.
     * @param string[] $placements The placements that were turned off.
     * @return self
     */
    public static function create_from_placements(month $month, array $placements): self {
        return self::create([
            'context' => \context_system::instance(),
            'other' => ['month' => $month->get_id(), 'placements' => implode(', ', $placements)],
        ]);
    }

    /**
     * Sets what never changes.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Returns the name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventaipaused', 'local_aiusageguard');
    }

    /**
     * Returns what happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return get_string('eventaipaused_desc', 'local_aiusageguard', (object) $this->other);
    }

    /**
     * Returns the page that shows the pause.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/aiusageguard/index.php');
    }

    /**
     * The event holds no identifier that a restore would have to translate.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }

    /**
     * Checks the data of the event.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['month']) || !isset($this->other['placements'])) {
            throw new \coding_exception('The month and the placements must be set.');
        }
    }
}
