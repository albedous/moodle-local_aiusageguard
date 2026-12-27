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

/**
 * AI placements that the plugin had turned off are on again.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_resumed extends \core\event\base {
    /** @var string A new month began. */
    public const REASON_NEW_MONTH = 'newmonth';

    /** @var string The administrator pressed "Resume now". */
    public const REASON_RESUME_NOW = 'resumenow';

    /** @var string The setting that allows the pause was turned off. */
    public const REASON_SETTING_OFF = 'settingoff';

    /** @var string The placements were turned on by hand. */
    public const REASON_BY_HAND = 'byhand';

    /** @var string The site limit was removed or raised above the month's requests. */
    public const REASON_LIMIT = 'limit';

    /** @var string The plugin is being uninstalled. */
    public const REASON_UNINSTALL = 'uninstall';

    /**
     * Returns the event for the end of a pause.
     *
     * @param string[] $placements The placements that are on again.
     * @param string $reason One of the REASON_ constants.
     * @return self
     */
    public static function create_from_placements(array $placements, string $reason): self {
        return self::create([
            'context' => \context_system::instance(),
            'other' => ['placements' => implode(', ', $placements), 'reason' => $reason],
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
        return get_string('eventairesumed', 'local_aiusageguard');
    }

    /**
     * Returns what happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return get_string('eventairesumed_desc', 'local_aiusageguard', (object) [
            'placements' => $this->other['placements'],
            'reason' => get_string('resumereason:' . $this->other['reason'], 'local_aiusageguard'),
        ]);
    }

    /**
     * Returns the report.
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
        if (!isset($this->other['placements']) || !isset($this->other['reason'])) {
            throw new \coding_exception('The placements and the reason must be set.');
        }
    }
}
