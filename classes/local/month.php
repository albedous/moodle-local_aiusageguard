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
 * A calendar month in the site's time zone.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class month {
    /**
     * Use one of the static functions to get a month.
     *
     * @param int $year The year, four digits.
     * @param int $month The month, 1 to 12.
     */
    private function __construct(
        /** @var int The year, four digits. */
        private readonly int $year,
        /** @var int The month, 1 to 12. */
        private readonly int $month,
    ) {
    }

    /**
     * Returns the month with this identifier, or null if the identifier is not a month.
     *
     * @param int $id The year and the month as one number, for example 202612.
     * @return self|null
     */
    public static function from_id(int $id): ?self {
        $year = intdiv($id, 100);
        $month = $id % 100;
        if ($year < 1970 || $year > 9999 || $month < 1 || $month > 12) {
            return null;
        }
        return new self($year, $month);
    }

    /**
     * Returns the month that a moment falls in, in the site's time zone.
     *
     * @param int $time A Unix timestamp.
     * @return self
     */
    public static function from_timestamp(int $time): self {
        $date = (new \DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object());
        return new self((int) $date->format('Y'), (int) $date->format('n'));
    }

    /**
     * Returns the month of the present moment.
     *
     * @return self
     */
    public static function current(): self {
        return self::from_timestamp(\core\di::get(\core\clock::class)->time());
    }

    /**
     * Returns every month from the first to the last, the last one first.
     *
     * @param self $first The earliest month.
     * @param self $last The latest month.
     * @return self[]
     */
    public static function list_between(self $first, self $last): array {
        $months = [];
        for ($month = $first; $month->get_id() <= $last->get_id(); $month = $month->next()) {
            $months[] = $month;
        }
        return array_reverse($months);
    }

    /**
     * Returns the month that is a number of months before this one.
     *
     * @param int $months How many months, 0 or more.
     * @return self
     */
    public function minus(int $months): self {
        // Months counted from the year 0, so that a change of year needs no special case.
        $count = $this->year * 12 + $this->month - 1 - $months;
        return new self(intdiv($count, 12), $count % 12 + 1);
    }

    /**
     * Returns the year and the month as one number, for example 202612.
     *
     * @return int
     */
    public function get_id(): int {
        return $this->year * 100 + $this->month;
    }

    /**
     * Returns the first second of the month.
     *
     * @return int A Unix timestamp.
     */
    public function get_start(): int {
        return (new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))
            ->setDate($this->year, $this->month, 1)
            ->setTime(0, 0, 0)
            ->getTimestamp();
    }

    /**
     * Returns the first second of the month after this one: the month ends just before it.
     *
     * @return int A Unix timestamp.
     */
    public function get_end(): int {
        return $this->next()->get_start();
    }

    /**
     * Returns the month after this one.
     *
     * @return self
     */
    public function next(): self {
        return $this->month === 12 ? new self($this->year + 1, 1) : new self($this->year, $this->month + 1);
    }

    /**
     * Returns the name of the month with its year, in the language of the page.
     *
     * @return string For example "December 2026".
     */
    public function get_name(): string {
        return userdate(
            $this->get_start(),
            get_string('strftimemonthyear', 'langconfig'),
            \core_date::get_server_timezone()
        );
    }
}
