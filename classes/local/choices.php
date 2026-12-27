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

/**
 * The AI choices of activities, kept through a pause.
 *
 * From 5.1 an activity says which AI actions are on in it. Saving an activity writes only the
 * actions of the placements that are on at that moment: a missing action counts as off, and with no
 * placement on the field is emptied, which means everything is on. So before a pause the plugin
 * remembers the activities that have an action off, and when a placement is on again it puts back
 * what is missing. An action that the activity has now is never changed.
 *
 * An activity that had everything on needs no memory: an action missing from it is put back as on.
 * This is the one place where the plugin writes to a core table outside the settings. It holds no
 * data about any user.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class choices {
    /** @var string The table of the remembered choices. */
    public const TABLE = 'local_aiusageguard_choice';

    /** @var int The number of activities read at a time. */
    private const CHUNK = 500;

    /**
     * Returns whether this version has AI choices for activities.
     *
     * @return bool
     */
    public static function is_supported(): bool {
        global $DB;

        return array_key_exists('enabledaiactions', $DB->get_columns('course_modules'));
    }

    /**
     * Remembers the activities that have an AI action off, before these placements are turned off.
     *
     * @param string[] $placements The names of the placements that are about to be turned off.
     */
    public static function remember(array $placements): void {
        global $DB;

        if (!$placements || !self::is_supported()) {
            return;
        }
        \core_php_time_limit::raise();
        $actions = self::get_actions($placements);

        $last = 0;
        do {
            $records = $DB->get_records_sql(
                "SELECT cm.id, cm.enabledaiactions, c.id AS choiceid, c.enabledaiactions AS remembered
                   FROM {course_modules} cm
              LEFT JOIN {local_aiusageguard_choice} c ON c.cmid = cm.id
                  WHERE cm.id > :last AND cm.enabledaiactions IS NOT NULL
               ORDER BY cm.id",
                ['last' => $last],
                0,
                self::CHUNK
            );
            foreach ($records as $record) {
                $last = $record->id;
                $present = self::decode($record->enabledaiactions);
                if ($present === null) {
                    continue;
                }
                if ($record->choiceid) {
                    // Kept from before and not put back yet: what the activity has now comes first.
                    $DB->set_field(
                        self::TABLE,
                        'enabledaiactions',
                        json_encode($present + (self::decode($record->remembered) ?? [])),
                        ['id' => $record->choiceid]
                    );
                } else if (self::has_action_off($present, $actions)) {
                    $DB->insert_record(self::TABLE, [
                        'cmid' => $record->id,
                        'enabledaiactions' => $record->enabledaiactions,
                    ]);
                }
            }
            $more = count($records) === self::CHUNK;
        } while ($more);

        self::set_waiting(array_merge(self::get_waiting(), $placements));
    }

    /**
     * Puts back what is missing for the placements that are on again.
     *
     * The choices for placements that are still off are kept until those are on too.
     */
    public static function put_back(): void {
        $waiting = self::get_installed_waiting();
        self::put_back_for($waiting, array_values(array_intersect($waiting, aiplacement::get_enabled_plugins())));
    }

    /**
     * Puts back the choices of every placement, on or not. For the uninstall, after which nothing
     * is remembered any more.
     */
    public static function put_back_everything(): void {
        $waiting = self::get_installed_waiting();
        self::put_back_for($waiting, $waiting);
    }

    /**
     * Returns the placements that are waited for. One that was uninstalled meanwhile is not.
     *
     * @return string[]
     */
    private static function get_installed_waiting(): array {
        $installed = array_keys(\core_plugin_manager::instance()->get_installed_plugins('aiplacement'));
        return array_values(array_intersect(self::get_waiting(), $installed));
    }

    /**
     * Puts back the choices of some of the placements that are waited for.
     *
     * @param string[] $waiting The placements that are waited for.
     * @param string[] $back The ones of them whose choices are put back now.
     */
    private static function put_back_for(array $waiting, array $back): void {
        // With nothing ever remembered there is nothing to empty either.
        if (!get_config('local_aiusageguard', 'choiceplacements')) {
            return;
        }
        if ($back) {
            self::write_missing(self::get_actions($back));
        }
        self::set_waiting(array_diff($waiting, $back));
    }

    /**
     * Writes the missing actions into the activities that lost some, in chunks.
     *
     * @param string[] $actions The names of the actions to put back, for example summarise_text.
     */
    private static function write_missing(array $actions): void {
        global $DB;

        if (!self::is_supported()) {
            return;
        }
        \core_php_time_limit::raise();

        $last = 0;
        do {
            // An activity that was deleted meanwhile is not found here, so it is skipped.
            $records = $DB->get_records_sql(
                "SELECT cm.id, cm.course, cm.enabledaiactions, c.id AS choiceid, c.enabledaiactions AS remembered
                   FROM {course_modules} cm
              LEFT JOIN {local_aiusageguard_choice} c ON c.cmid = cm.id
                  WHERE cm.id > :last AND (cm.enabledaiactions IS NOT NULL OR c.id IS NOT NULL)
               ORDER BY cm.id",
                ['last' => $last],
                0,
                self::CHUNK
            );
            $courses = [];
            foreach ($records as $record) {
                $last = $record->id;
                $value = self::add_missing(
                    self::decode($record->enabledaiactions),
                    $record->choiceid ? self::decode($record->remembered) : null,
                    $actions
                );
                if ($value !== null) {
                    $DB->set_field('course_modules', 'enabledaiactions', json_encode($value), ['id' => $record->id]);
                    $courses[$record->course] = true;
                }
            }
            foreach (array_keys($courses) as $courseid) {
                rebuild_course_cache($courseid, true);
            }
            $more = count($records) === self::CHUNK;
        } while ($more);
    }

    /**
     * Returns the new value of an activity, or null if the activity has lost nothing.
     *
     * @param array|null $present The value now; null means that every action is on.
     * @param array|null $remembered The value before the pause; null if every action was on.
     * @param string[] $actions The names of the actions to put back.
     * @return array|null
     */
    private static function add_missing(?array $present, ?array $remembered, array $actions): ?array {
        if ($present === null) {
            // The field was emptied by a save while everything was off.
            if ($remembered !== null && self::has_action_off($remembered, $actions)) {
                return $remembered;
            }
            return null;
        }

        $value = $present;
        foreach ($actions as $action) {
            if (array_key_exists($action, $value)) {
                continue;
            }
            if ($remembered === null) {
                $value[$action] = 1;
            } else if (array_key_exists($action, $remembered)) {
                $value[$action] = $remembered[$action];
            }
        }
        return count($value) > count($present) ? $value : null;
    }

    /**
     * Returns whether some action is off, or one of the given actions is missing.
     *
     * @param array $value The choices of an activity.
     * @param string[] $actions The names of actions.
     * @return bool
     */
    private static function has_action_off(array $value, array $actions): bool {
        foreach ($value as $on) {
            if ((int) $on !== 1) {
                return true;
            }
        }
        return (bool) array_diff($actions, array_keys($value));
    }

    /**
     * Reads the choices of an activity.
     *
     * @param string|null $json The field as core writes it.
     * @return array|null Null if the field is empty.
     */
    private static function decode(?string $json): ?array {
        $value = $json === null ? null : json_decode($json, true);
        return is_array($value) ? $value : null;
    }

    /**
     * Returns the names of the actions that some placements offer.
     *
     * @param string[] $placements The names of the placements.
     * @return string[]
     */
    private static function get_actions(array $placements): array {
        $actions = [];
        foreach ($placements as $name) {
            $class = "\\aiplacement_{$name}\\placement";
            if (!class_exists($class)) {
                continue;
            }
            foreach ($class::get_action_list() as $action) {
                $parts = explode('\\', $action);
                $actions[] = end($parts);
            }
        }
        return array_values(array_unique($actions));
    }

    /**
     * Returns the placements whose choices are still to be put back.
     *
     * @return string[]
     */
    private static function get_waiting(): array {
        $names = (string) get_config('local_aiusageguard', 'choiceplacements');
        return $names === '' ? [] : explode(',', $names);
    }

    /**
     * Sets the placements whose choices are still to be put back. With none, the memory is emptied.
     *
     * @param string[] $placements The names of the placements.
     */
    private static function set_waiting(array $placements): void {
        global $DB;

        if ($placements) {
            set_config('choiceplacements', implode(',', array_unique($placements)), 'local_aiusageguard');
        } else {
            $DB->delete_records(self::TABLE);
            unset_config('choiceplacements', 'local_aiusageguard');
        }
    }
}
