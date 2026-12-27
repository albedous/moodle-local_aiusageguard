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
 * The limits that the administrator sets, and how a number of requests compares with one.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class limit {
    /** @var int From this percentage of a limit, use is close to the limit. */
    public const CLOSE = 80;

    /** @var int From this percentage of a limit, the limit is reached. */
    public const REACHED = 100;

    /** @var string Use is below the "close" level. */
    public const STATE_WITHIN = 'within';

    /** @var string Use is at the "close" level or above it, and below the limit. */
    public const STATE_CLOSE = 'close';

    /** @var string Use is at the limit or above it. */
    public const STATE_REACHED = 'reached';

    /**
     * Returns the monthly limit for the whole site.
     *
     * @return int 0 means no limit.
     */
    public static function get_site_limit(): int {
        return max(0, (int) get_config('local_aiusageguard', 'sitelimit'));
    }

    /**
     * Returns the monthly limit that applies to every course.
     *
     * @return int 0 means no limit.
     */
    public static function get_course_limit(): int {
        return max(0, (int) get_config('local_aiusageguard', 'courselimit'));
    }

    /**
     * Returns the percentage of a limit that is used, rounded down.
     *
     * @param int $requests The number of successful requests.
     * @param int $limit The limit; 0 means no limit.
     * @return int|null Null when there is no limit.
     */
    public static function get_percentage(int $requests, int $limit): ?int {
        if ($limit <= 0) {
            return null;
        }
        return intdiv($requests * 100, $limit);
    }

    /**
     * Returns the state of a limit: within it, close to it, or reached.
     *
     * @param int $requests The number of successful requests.
     * @param int $limit The limit; 0 means no limit.
     * @return string|null One of the STATE_ constants, or null when there is no limit.
     */
    public static function get_state(int $requests, int $limit): ?string {
        $percentage = self::get_percentage($requests, $limit);
        if ($percentage === null) {
            return null;
        }
        if ($percentage >= self::REACHED) {
            return self::STATE_REACHED;
        }
        if ($percentage >= self::CLOSE) {
            return self::STATE_CLOSE;
        }
        return self::STATE_WITHIN;
    }
}
