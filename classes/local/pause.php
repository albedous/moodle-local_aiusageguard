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

namespace local_aiusageguard\local;

use core\plugininfo\aiplacement;
use local_aiusageguard\event\ai_paused;
use local_aiusageguard\event\ai_resumed;

/**
 * The pause: turning the AI placements off when the site limit is reached, and on again.
 *
 * The plugin remembers which placements it turned off, and only ever turns those on again.
 * The memory is three settings of the plugin: pausedplacements, pausedmonth and nopausemonth.
 * What activities lose while placements are off is looked after by the class choices.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pause {
    /** @var bool True while the plugin itself turns placements on or off. */
    private static bool $changing = false;

    /**
     * Returns whether the administrator wants AI to be paused at the site limit.
     *
     * @return bool
     */
    public static function is_wanted(): bool {
        return (bool) get_config('local_aiusageguard', 'pause');
    }

    /**
     * Returns whether placements that the plugin turned off are still off.
     *
     * @return bool
     */
    public static function is_paused(): bool {
        return (bool) get_config('local_aiusageguard', 'pausedmonth');
    }

    /**
     * Returns the placements that the plugin turned off and will turn on again.
     *
     * One that was uninstalled meanwhile is left out.
     *
     * @return string[] The names of the plugins, for example editor.
     */
    public static function get_paused_placements(): array {
        $names = (string) get_config('local_aiusageguard', 'pausedplacements');
        if ($names === '') {
            return [];
        }
        $installed = array_keys(\core_plugin_manager::instance()->get_installed_plugins('aiplacement'));
        return array_values(array_intersect(explode(',', $names), $installed));
    }

    /**
     * Brings a pause up to date: ends it in a new month, when the setting is off or when the limit
     * no longer applies, and takes note of placements that were turned on by hand. It also puts back
     * the choices of activities for placements that are on again.
     *
     * @param month $month The present month.
     */
    public static function update(month $month): void {
        if (self::is_paused()) {
            if (!self::is_wanted()) {
                self::restore(ai_resumed::REASON_SETTING_OFF);
            } else if ((int) get_config('local_aiusageguard', 'pausedmonth') !== $month->get_id()) {
                self::restore(ai_resumed::REASON_NEW_MONTH);
            } else {
                self::note_manual_changes();
                self::end_if_limit_open($month);
            }
        }
        // Also for a change that core did not log.
        choices::put_back();
    }

    /**
     * Ends the pause if the site limit was removed or is above the month's requests.
     *
     * This is no "not again this month": AI is paused again when the new limit is reached.
     *
     * @param month $month The present month.
     */
    private static function end_if_limit_open(month $month): void {
        if (!self::is_paused() || (int) get_config('local_aiusageguard', 'pausedmonth') !== $month->get_id()) {
            return;
        }
        $limit = limit::get_site_limit();
        if ($limit === 0 || usage::get_site_totals($month)->successful < $limit) {
            self::restore(ai_resumed::REASON_LIMIT);
        }
    }

    /**
     * Pauses AI if that is wanted and the site limit is reached.
     *
     * @param month $month The present month.
     */
    public static function pause_if_due(month $month): void {
        if (!self::is_wanted() || self::is_paused()) {
            return;
        }
        // After "Resume now", or after a placement was turned on by hand, not again this month.
        if ((int) get_config('local_aiusageguard', 'nopausemonth') === $month->get_id()) {
            return;
        }
        $state = limit::get_state(usage::get_site_totals($month)->successful, limit::get_site_limit());
        if ($state !== limit::STATE_REACHED) {
            return;
        }
        $enabled = array_values(aiplacement::get_enabled_plugins());
        if (!$enabled) {
            return;
        }

        // Remember first, so that a run that fails half way can still be undone.
        choices::remember($enabled);
        set_config('pausedplacements', implode(',', $enabled), 'local_aiusageguard');
        set_config('pausedmonth', $month->get_id(), 'local_aiusageguard');
        self::set_placements($enabled, false);
        ai_paused::create_from_placements($month, $enabled)->trigger();
    }

    /**
     * Ends the pause because the administrator asks for it, for the rest of the month.
     */
    public static function resume_now(): void {
        if (!self::is_paused()) {
            return;
        }
        set_config('nopausemonth', month::current()->get_id(), 'local_aiusageguard');
        self::restore(ai_resumed::REASON_RESUME_NOW);
    }

    /**
     * Turns on again what the plugin turned off.
     *
     * @param string $reason One of the REASON_ constants of the event ai_resumed.
     */
    public static function restore(string $reason): void {
        if (!self::is_paused()) {
            return;
        }
        $names = self::get_paused_placements();
        self::set_placements($names, true);
        self::forget();
        ai_resumed::create_from_placements($names, $reason)->trigger();
        choices::put_back();
    }

    /**
     * Somebody turned a placement on or off. The plugin's own changes are not looked at here.
     */
    public static function placement_changed(): void {
        if (self::$changing) {
            return;
        }
        self::note_manual_changes();
        choices::put_back();
    }

    /**
     * Takes note of a placement that somebody else turned on during a pause.
     *
     * That placement is the administrator's again, and the plugin does not pause again this month.
     * The others stay off until the new month or "Resume now".
     */
    public static function note_manual_changes(): void {
        if (self::$changing || !self::is_paused()) {
            return;
        }
        $enabled = array_values(aiplacement::get_enabled_plugins());
        if (!$enabled) {
            return;
        }

        set_config('nopausemonth', month::current()->get_id(), 'local_aiusageguard');
        $left = array_values(array_diff(self::get_paused_placements(), $enabled));
        if ($left) {
            set_config('pausedplacements', implode(',', $left), 'local_aiusageguard');
        } else {
            self::forget();
            ai_resumed::create_from_placements($enabled, ai_resumed::REASON_BY_HAND)->trigger();
        }
    }

    /**
     * Ends the pause when the setting is turned off. Core calls this when the setting changes.
     */
    public static function setting_changed(): void {
        if (!self::is_wanted()) {
            self::restore(ai_resumed::REASON_SETTING_OFF);
        }
    }

    /**
     * Ends the pause when the site limit is removed or raised above the month's requests. Core calls
     * this when the setting changes.
     */
    public static function limit_changed(): void {
        self::end_if_limit_open(month::current());
    }

    /**
     * Turns placements on or off the way core's own settings do, which also logs the change.
     *
     * @param string[] $names The names of the plugins.
     * @param bool $enabled True to turn them on.
     */
    private static function set_placements(array $names, bool $enabled): void {
        self::$changing = true;
        try {
            foreach ($names as $name) {
                aiplacement::enable_plugin($name, (int) $enabled);
            }
        } finally {
            self::$changing = false;
        }
    }

    /**
     * Forgets the pause.
     */
    private static function forget(): void {
        unset_config('pausedplacements', 'local_aiusageguard');
        unset_config('pausedmonth', 'local_aiusageguard');
    }
}
