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

/**
 * The alerts at 80% and 100% of a limit: which are due, who gets them, and which were sent.
 *
 * The table remembers the month, the scope, the course, the level and the limit of each alert,
 * and nothing about any person. The limit is part of it because a limit that is changed during
 * a month is judged afresh, and the same limit never reports a level twice.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class alerts {
    /** @var string The table of the alerts already sent. */
    public const TABLE = 'local_aiusageguard_alert';

    /** @var string The capability of the people who get alerts. */
    public const CAPABILITY = 'local/aiusageguard:receivealerts';

    /** @var string An alert about the whole site. */
    public const SCOPE_SITE = 'site';

    /** @var string An alert about one course. */
    public const SCOPE_COURSE = 'course';

    /** @var int Entries of months older than this many months are deleted. */
    public const KEEP_MONTHS = 13;

    /**
     * Sends every alert of the month that is due and was not sent yet.
     *
     * @param month $month The present month.
     */
    public static function send_due(month $month): void {
        $sitelimit = limit::get_site_limit();
        if ($sitelimit > 0) {
            self::check($month, self::SCOPE_SITE, 0, usage::get_site_totals($month)->successful, $sitelimit);
        }

        $courselimit = limit::get_course_limit();
        if ($courselimit > 0) {
            foreach (usage::get_course_totals($month) as $courseid => $requests) {
                if ($courseid !== usage::NO_COURSE) {
                    self::check($month, self::SCOPE_COURSE, $courseid, $requests, $courselimit);
                }
            }
        }
    }

    /**
     * Forgets the alerts of months that are older than the months that are kept.
     *
     * @param month $month The present month.
     */
    public static function delete_old(month $month): void {
        global $DB;

        $DB->delete_records_select(
            self::TABLE,
            'month < :oldest',
            ['oldest' => $month->minus(self::KEEP_MONTHS)->get_id()]
        );
    }

    /**
     * Returns the people who get an alert.
     *
     * Those are the site's administrators and the people with the capability on the site. For a
     * course, and only if the setting is on, also the people with the capability in that course.
     *
     * @param int $courseid The course, or 0 for an alert about the site.
     * @return \stdClass[] The users, indexed by id.
     */
    public static function get_recipients(int $courseid = 0): array {
        $contexts = [\context_system::instance()];
        if ($courseid && get_config('local_aiusageguard', 'coursealerts')) {
            $contexts[] = \context_course::instance($courseid);
        }

        $users = [];
        foreach ($contexts as $context) {
            foreach (get_users_by_capability($context, self::CAPABILITY, 'u.*') as $user) {
                $users[$user->id] = $user;
            }
        }
        foreach (get_admins() as $admin) {
            $users[$admin->id] = $admin;
        }

        return array_filter($users, function (\stdClass $user): bool {
            return !$user->deleted && !$user->suspended;
        });
    }

    /**
     * Compares one total with its limit, and sends the alert if a new level was passed.
     *
     * When both levels are passed at once, only the alert for the limit is sent. The lower level
     * is then remembered too, so that it is not reported later if the total drops.
     *
     * @param month $month The present month.
     * @param string $scope One of the SCOPE_ constants.
     * @param int $courseid The course, or 0 for the site.
     * @param int $requests The successful requests of the month.
     * @param int $limit The limit, more than 0.
     */
    private static function check(month $month, string $scope, int $courseid, int $requests, int $limit): void {
        global $DB;

        $state = limit::get_state($requests, $limit);
        if ($state === limit::STATE_WITHIN) {
            return;
        }
        $threshold = $state === limit::STATE_REACHED ? limit::REACHED : limit::CLOSE;

        $key = ['month' => $month->get_id(), 'scope' => $scope, 'courseid' => $courseid, 'limitvalue' => $limit];
        if ($DB->record_exists(self::TABLE, $key + ['threshold' => $threshold])) {
            return;
        }

        // Remember first and send afterwards: a run that fails half way never sends a second time.
        foreach ([limit::CLOSE, limit::REACHED] as $level) {
            if ($level <= $threshold && !$DB->record_exists(self::TABLE, $key + ['threshold' => $level])) {
                $DB->insert_record(self::TABLE, $key + [
                    'threshold' => $level,
                    'timecreated' => \core\di::get(\core\clock::class)->time(),
                ]);
            }
        }

        self::send($month, $courseid, $threshold, $requests, $limit);
    }

    /**
     * Sends one alert to everybody who gets it, each in their own language.
     *
     * No user is named in it.
     *
     * @param month $month The present month.
     * @param int $courseid The course, or 0 for the site.
     * @param int $threshold The level that was passed.
     * @param int $requests The successful requests of the month.
     * @param int $limit The limit.
     */
    private static function send(month $month, int $courseid, int $threshold, int $requests, int $limit): void {
        $message = new alert_message($month, $courseid, $threshold, $requests, $limit);
        foreach (self::get_recipients($courseid) as $user) {
            message_send($message->build_for($user));
        }
    }
}
