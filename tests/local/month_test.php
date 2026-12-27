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

#[\PHPUnit\Framework\Attributes\CoversClass(month::class)]
/**
 * Tests of the calendar month in the site's time zone.
 *
 * @covers    \local_aiusageguard\local\month
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class month_test extends \advanced_testcase {
    /**
     * Only a year and a month from 1 to 12 make a month.
     */
    public function test_from_id(): void {
        $this->assertSame(202612, month::from_id(202612)->get_id());
        $this->assertSame(202601, month::from_id(202601)->get_id());

        foreach ([0, -202612, 12, 202600, 202613, 196912, 20261201] as $id) {
            $this->assertNull(month::from_id($id), (string) $id);
        }
    }

    /**
     * A month starts at midnight on its first day in the site's time zone and ends where the next one starts.
     */
    public function test_start_and_end(): void {
        $this->resetAfterTest();

        $this->setTimezone('Asia/Kolkata');
        $november = month::from_id(202611);
        $this->assertSame(gmmktime(18, 30, 0, 10, 31, 2026), $november->get_start());
        $this->assertSame(gmmktime(18, 30, 0, 11, 30, 2026), $november->get_end());

        // December ends where January of the next year starts.
        $december = month::from_id(202612);
        $this->assertSame($november->get_end(), $december->get_start());
        $this->assertSame(gmmktime(18, 30, 0, 12, 31, 2026), $december->get_end());
        $this->assertSame(202701, $december->next()->get_id());

        // A time zone behind UTC, in a month in which the clocks change.
        $this->setTimezone('America/New_York');
        $this->assertSame(gmmktime(4, 0, 0, 11, 1, 2026), $november->get_start());
        $this->assertSame(gmmktime(5, 0, 0, 12, 1, 2026), $november->get_end());

        $this->setTimezone('UTC');
        $this->assertSame(gmmktime(0, 0, 0, 11, 1, 2026), $november->get_start());
    }

    /**
     * A moment belongs to the month it falls in on the site's calendar.
     */
    public function test_from_timestamp(): void {
        $this->resetAfterTest();

        // 31 October 2026 at 20:00 UTC is already 1 November in India.
        $time = gmmktime(20, 0, 0, 10, 31, 2026);
        $this->setTimezone('Asia/Kolkata');
        $this->assertSame(202611, month::from_timestamp($time)->get_id());
        $this->setTimezone('UTC');
        $this->assertSame(202610, month::from_timestamp($time)->get_id());

        // The first and the last second of a month belong to it.
        $november = month::from_id(202611);
        $this->assertSame(202611, month::from_timestamp($november->get_start())->get_id());
        $this->assertSame(202611, month::from_timestamp($november->get_end() - 1)->get_id());
        $this->assertSame(202612, month::from_timestamp($november->get_end())->get_id());
    }

    /**
     * The present month follows the site's clock and time zone.
     */
    public function test_current(): void {
        $this->resetAfterTest();
        $this->setTimezone('Asia/Kolkata');

        $this->mock_clock_with_frozen(gmmktime(18, 29, 59, 12, 31, 2026));
        $this->assertSame(202612, month::current()->get_id());

        $this->mock_clock_with_frozen(gmmktime(18, 30, 0, 12, 31, 2026));
        $this->assertSame(202701, month::current()->get_id());
    }

    /**
     * The months to choose from run from the first to the last, the last one first.
     */
    public function test_list_between(): void {
        $ids = array_map(function (month $month): int {
            return $month->get_id();
        }, month::list_between(month::from_id(202611), month::from_id(202702)));
        $this->assertSame([202702, 202701, 202612, 202611], $ids);

        $this->assertCount(1, month::list_between(month::from_id(202611), month::from_id(202611)));
        $this->assertSame([], month::list_between(month::from_id(202612), month::from_id(202611)));
    }

    /**
     * Going back a number of months crosses years.
     */
    public function test_minus(): void {
        $this->assertSame(202611, month::from_id(202611)->minus(0)->get_id());
        $this->assertSame(202512, month::from_id(202601)->minus(1)->get_id());
        $this->assertSame(202510, month::from_id(202611)->minus(13)->get_id());
        $this->assertSame(202412, month::from_id(202601)->minus(13)->get_id());
    }

    /**
     * The name of a month is the name on the site's calendar.
     */
    public function test_get_name(): void {
        $this->resetAfterTest();
        $this->setTimezone('Asia/Kolkata');

        $this->assertSame('November 2026', month::from_id(202611)->get_name());
        $this->assertSame('January 2027', month::from_id(202701)->get_name());
    }
}
