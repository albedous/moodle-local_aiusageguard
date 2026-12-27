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

#[\PHPUnit\Framework\Attributes\CoversClass(usage::class)]
/**
 * Tests of the class that counts requests.
 *
 * @covers    \local_aiusageguard\local\usage
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage_test extends \advanced_testcase {
    /** @var \local_aiusageguard_generator The generator of made-up requests. */
    private \local_aiusageguard_generator $generator;

    /** @var month November 2026, the month that most tests count. */
    private month $november;

    /**
     * Every test starts with an empty site, as an administrator.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_aiusageguard');
        $this->november = month::from_id(202611);
    }

    /**
     * Writes a number of requests in the middle of November 2026.
     *
     * @param int $count How many.
     * @param array $record What they have in common.
     */
    private function create_requests(int $count, array $record = []): void {
        $record += ['timecreated' => $this->november->get_start() + 10 * DAYSECS];
        for ($i = 0; $i < $count; $i++) {
            $this->generator->create_request($record);
        }
    }

    /**
     * A site where AI was never used has no first month and only zeros.
     */
    public function test_no_data(): void {
        $this->assertNull(usage::get_first_month());
        $this->assertEquals((object) ['successful' => 0, 'failed' => 0], usage::get_site_totals($this->november));
        $this->assertSame([], usage::get_course_totals($this->november));
        $this->assertSame([], usage::get_user_totals($this->november));
        $this->assertSame(0, usage::count_users($this->november));
    }

    /**
     * A month starts and ends at midnight in the site's time zone, not in UTC.
     */
    public function test_month_edges_in_another_time_zone(): void {
        // India is five and a half hours ahead of UTC: November starts on 31 October at 18:30 UTC.
        $this->setTimezone('Asia/Kolkata');
        $start = gmmktime(18, 30, 0, 10, 31, 2026);
        $end = gmmktime(18, 30, 0, 11, 30, 2026);

        foreach ([$start - 1, $start, $end - 1, $end] as $time) {
            $this->generator->create_request(['timecreated' => $time]);
        }

        $this->assertSame(1, usage::get_site_totals(month::from_id(202610))->successful);
        $this->assertSame(2, usage::get_site_totals(month::from_id(202611))->successful);
        $this->assertSame(1, usage::get_site_totals(month::from_id(202612))->successful);
        $this->assertSame(202610, usage::get_first_month()->get_id());

        // The same moments in New York, which is behind UTC: November starts on 1 November at 04:00 UTC,
        // so the two requests around 31 October 18:30 UTC are in October and the other two in November.
        $this->setTimezone('America/New_York');
        $this->assertSame(2, usage::get_site_totals(month::from_id(202610))->successful);
        $this->assertSame(2, usage::get_site_totals(month::from_id(202611))->successful);
        $this->assertSame(0, usage::get_site_totals(month::from_id(202612))->successful);

        // The other totals use the same edges.
        $this->setTimezone('Asia/Kolkata');
        $this->assertSame([usage::NO_COURSE => 2], usage::get_course_totals(month::from_id(202611)));
        $this->assertSame([(int) get_admin()->id => 2], usage::get_user_totals(month::from_id(202611)));
        $this->assertSame(1, usage::count_users(month::from_id(202611)));
        $this->assertSame([], usage::get_course_totals(month::from_id(202609)));
    }

    /**
     * Failed requests, rate-limited ones included, are counted apart and never towards a course or a user.
     */
    public function test_failed_requests(): void {
        $course = $this->getDataGenerator()->create_course();
        $contextid = \context_course::instance($course->id)->id;
        $busy = $this->getDataGenerator()->create_user();
        $unlucky = $this->getDataGenerator()->create_user();

        $this->create_requests(3, ['userid' => $busy->id, 'contextid' => $contextid]);
        $this->create_requests(1, ['userid' => $busy->id, 'contextid' => $contextid, 'success' => 0]);
        $this->create_requests(1, [
            'userid' => $unlucky->id,
            'contextid' => $contextid,
            'success' => 0,
            'errorcode' => 429,
            'errormessage' => 'Made-up rate limit',
        ]);

        $this->assertEquals((object) ['successful' => 3, 'failed' => 2], usage::get_site_totals($this->november));
        $this->assertSame([(int) $course->id => 3], usage::get_course_totals($this->november));
        $this->assertSame([(int) $busy->id => 3], usage::get_user_totals($this->november));
        $this->assertSame(1, usage::count_users($this->november));
    }

    /**
     * A month with only failed requests has no course and no user to list.
     */
    public function test_only_failed_requests(): void {
        $this->create_requests(2, ['success' => 0]);

        $this->assertEquals((object) ['successful' => 0, 'failed' => 2], usage::get_site_totals($this->november));
        $this->assertSame([], usage::get_course_totals($this->november));
        $this->assertSame([], usage::get_user_totals($this->november));
        $this->assertSame(0, usage::count_users($this->november));
    }

    /**
     * A request made in an activity or in a block of a course counts for that course.
     */
    public function test_activity_inside_a_course(): void {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $block = $this->getDataGenerator()->create_block('html', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);

        $this->create_requests(1, ['contextid' => \context_course::instance($course->id)->id]);
        $this->create_requests(2, ['contextid' => \context_module::instance($page->cmid)->id]);
        $this->create_requests(4, ['contextid' => \context_block::instance($block->id)->id]);
        $this->create_requests(5, ['contextid' => \context_course::instance($other->id)->id]);

        $this->assertSame(
            [(int) $course->id => 7, (int) $other->id => 5],
            usage::get_course_totals($this->november)
        );
    }

    /**
     * Requests on the front page and outside courses go in the one line for everything else.
     */
    public function test_front_page_and_outside_courses(): void {
        $course = $this->getDataGenerator()->create_course();
        $category = $this->getDataGenerator()->create_category();
        $user = $this->getDataGenerator()->create_user();
        $frontpage = $this->getDataGenerator()->create_module('page', ['course' => SITEID]);

        $this->create_requests(1, ['contextid' => \context_course::instance(SITEID)->id]);
        $this->create_requests(1, ['contextid' => \context_module::instance($frontpage->cmid)->id]);
        $this->create_requests(1, ['contextid' => \context_system::instance()->id]);
        $this->create_requests(1, ['contextid' => \context_coursecat::instance($category->id)->id]);
        $this->create_requests(1, ['contextid' => \context_user::instance($user->id)->id]);
        $this->create_requests(2, ['contextid' => \context_course::instance($course->id)->id]);

        $this->assertSame(
            [usage::NO_COURSE => 5, (int) $course->id => 2],
            usage::get_course_totals($this->november)
        );
        $this->assertSame(7, usage::get_site_totals($this->november)->successful);
    }

    /**
     * The course of a context is found as core finds it.
     */
    public function test_course_is_found_as_core_finds_it(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $block = $this->getDataGenerator()->create_block('html', [
            'parentcontextid' => \context_module::instance($page->cmid)->id,
        ]);
        $userblock = $this->getDataGenerator()->create_block('html', [
            'parentcontextid' => \context_user::instance(get_admin()->id)->id,
        ]);
        $contexts = [
            \context_system::instance(),
            \context_user::instance(get_admin()->id),
            \context_course::instance($course->id),
            \context_module::instance($page->cmid),
            \context_block::instance($block->id),
            \context_block::instance($userblock->id),
        ];

        foreach ($contexts as $context) {
            $this->create_requests(1, ['contextid' => $context->id]);
            $coursecontext = $context->get_course_context(false);
            $expected = $coursecontext ? (int) $coursecontext->instanceid : usage::NO_COURSE;

            $totals = usage::get_course_totals($this->november);
            $this->assertArrayHasKey($expected, $totals, $context->get_context_name());

            // Start again for the next context.
            $DB->delete_records('ai_action_register');
        }
    }

    /**
     * The requests of a deleted course stay in the site's total and move to the line for everything else.
     */
    public function test_deleted_course(): void {
        $kept = $this->getDataGenerator()->create_course();
        $deleted = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $deleted->id]);

        $this->create_requests(2, ['contextid' => \context_course::instance($kept->id)->id]);
        $this->create_requests(3, ['contextid' => \context_course::instance($deleted->id)->id]);
        $this->create_requests(4, ['contextid' => \context_module::instance($page->cmid)->id]);
        $this->assertSame(
            [(int) $deleted->id => 7, (int) $kept->id => 2],
            usage::get_course_totals($this->november)
        );

        delete_course($deleted->id, false);

        $this->assertSame(
            [usage::NO_COURSE => 7, (int) $kept->id => 2],
            usage::get_course_totals($this->november)
        );
        $this->assertEquals((object) ['successful' => 9, 'failed' => 0], usage::get_site_totals($this->november));
    }

    /**
     * The requests of a deleted activity can no longer be traced to its course.
     */
    public function test_deleted_activity(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);

        $this->create_requests(2, ['contextid' => \context_course::instance($course->id)->id]);
        $this->create_requests(3, ['contextid' => \context_module::instance($page->cmid)->id]);
        $this->assertSame([(int) $course->id => 5], usage::get_course_totals($this->november));

        // The way to delete an activity changed in 5.2.
        $actions = \core_courseformat\formatactions::cm($course->id);
        if (method_exists($actions, 'delete')) {
            $actions->delete($page->cmid);
        } else {
            course_delete_module($page->cmid);
        }

        $this->assertSame(
            [usage::NO_COURSE => 3, (int) $course->id => 2],
            usage::get_course_totals($this->november)
        );
    }

    /**
     * Courses come with the most requests first.
     */
    public function test_courses_are_in_order(): void {
        $few = $this->getDataGenerator()->create_course();
        $many = $this->getDataGenerator()->create_course();
        $same = $this->getDataGenerator()->create_course();

        $this->create_requests(2, ['contextid' => \context_course::instance($few->id)->id]);
        $this->create_requests(6, ['contextid' => \context_course::instance($many->id)->id]);
        $this->create_requests(2, ['contextid' => \context_course::instance($same->id)->id]);
        $this->create_requests(4);

        $this->assertSame(
            [(int) $many->id => 6, usage::NO_COURSE => 4, (int) $few->id => 2, (int) $same->id => 2],
            usage::get_course_totals($this->november)
        );
    }

    /**
     * Users come with the most requests first, in pages.
     */
    public function test_users_are_in_order_and_in_pages(): void {
        $users = [];
        foreach ([1, 5, 3, 3] as $count) {
            $user = $this->getDataGenerator()->create_user();
            $users[] = (int) $user->id;
            $this->create_requests($count, ['userid' => $user->id]);
        }
        // Another month, and a failed request: neither counts.
        $this->generator->create_request(['userid' => $users[0], 'timecreated' => $this->november->get_end()]);
        $this->create_requests(1, ['userid' => $users[0], 'success' => 0]);

        $expected = [$users[1] => 5, $users[2] => 3, $users[3] => 3, $users[0] => 1];
        $this->assertSame($expected, usage::get_user_totals($this->november));
        $this->assertSame(4, usage::count_users($this->november));
        $this->assertSame(array_slice($expected, 0, 2, true), usage::get_user_totals($this->november, 0, 2));
        $this->assertSame(array_slice($expected, 2, 2, true), usage::get_user_totals($this->november, 2, 2));
        $this->assertSame([], usage::get_user_totals($this->november, 4, 2));
    }

    /**
     * The first month is the month of the oldest request, whatever the order of writing.
     */
    public function test_first_month(): void {
        $this->generator->create_request(['timecreated' => month::from_id(202612)->get_start()]);
        $this->generator->create_request(['timecreated' => month::from_id(202608)->get_start() + HOURSECS]);
        $this->generator->create_request(['timecreated' => month::from_id(202610)->get_start()]);

        $this->assertSame(202608, usage::get_first_month()->get_id());
    }
}
