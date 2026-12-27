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

#[\PHPUnit\Framework\Attributes\CoversClass(limit::class)]
/**
 * Tests of the limits and of how a number of requests compares with one.
 *
 * @covers    \local_aiusageguard\local\limit
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class limit_test extends \advanced_testcase {
    /**
     * A new installation has no limit, and a saved limit is read back as a whole number.
     */
    public function test_limits_start_at_zero(): void {
        $this->resetAfterTest();

        $this->assertSame('0', get_config('local_aiusageguard', 'sitelimit'));
        $this->assertSame('0', get_config('local_aiusageguard', 'courselimit'));
        $this->assertSame(0, limit::get_site_limit());
        $this->assertSame(0, limit::get_course_limit());

        set_config('sitelimit', '5000', 'local_aiusageguard');
        set_config('courselimit', '200', 'local_aiusageguard');
        $this->assertSame(5000, limit::get_site_limit());
        $this->assertSame(200, limit::get_course_limit());

        // A value that is not a whole number above zero means no limit.
        set_config('sitelimit', '-3', 'local_aiusageguard');
        set_config('courselimit', 'many', 'local_aiusageguard');
        $this->assertSame(0, limit::get_site_limit());
        $this->assertSame(0, limit::get_course_limit());
    }

    /**
     * The percentage is rounded down, and the state changes at 80% and at 100%.
     */
    public function test_percentage_and_state(): void {
        $cases = [
            // Requests, limit, percentage, state.
            [0, 1000, 0, limit::STATE_WITHIN],
            [790, 1000, 79, limit::STATE_WITHIN],
            [799, 1000, 79, limit::STATE_WITHIN],
            [800, 1000, 80, limit::STATE_CLOSE],
            [999, 1000, 99, limit::STATE_CLOSE],
            [1000, 1000, 100, limit::STATE_REACHED],
            [1200, 1000, 120, limit::STATE_REACHED],
            [2, 3, 66, limit::STATE_WITHIN],
            [1, 1, 100, limit::STATE_REACHED],
            // No limit.
            [0, 0, null, null],
            [500, 0, null, null],
        ];

        foreach ($cases as [$requests, $limit, $percentage, $state]) {
            $this->assertSame($percentage, limit::get_percentage($requests, $limit), "$requests of $limit");
            $this->assertSame($state, limit::get_state($requests, $limit), "$requests of $limit");
        }
    }
}
