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

namespace local_aiusageguard\output;

use local_aiusageguard\local\month;

#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
/**
 * Tests of the monthly report.
 *
 * @covers    \local_aiusageguard\output\report
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_test extends \advanced_testcase {
    /** @var \local_aiusageguard_generator The generator of made-up requests. */
    private \local_aiusageguard_generator $generator;

    /** @var month November 2026, the month that the tests show. */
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
     * Returns the data that the template gets.
     *
     * @param report $report The report.
     * @return array
     */
    private function export(report $report): array {
        global $PAGE;
        $PAGE->set_url('/local/aiusageguard/index.php');
        return $report->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * The capability is for managers, in the system context, and is marked as showing personal data.
     */
    public function test_capability(): void {
        $info = get_capability_info('local/aiusageguard:viewreport');
        $this->assertEquals(CONTEXT_SYSTEM, $info->contextlevel);
        $this->assertEquals('read', $info->captype);
        $this->assertEquals(RISK_PERSONAL, $info->riskbitmask);

        $manager = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->getDataGenerator()->role_assign('editingteacher', $teacher->id);

        $context = \context_system::instance();
        $this->assertTrue(has_capability('local/aiusageguard:viewreport', $context, $manager));
        $this->assertFalse(has_capability('local/aiusageguard:viewreport', $context, $teacher));
    }

    /**
     * A month without requests says so and shows nothing else.
     */
    public function test_empty_month(): void {
        $data = $this->export(new report($this->november, report::TAB_COURSES));

        $this->assertTrue($data['isempty']);
        $this->assertSame('No AI requests were made in November 2026.', $data['emptytext']);
        $this->assertArrayNotHasKey('rows', $data);
    }

    /**
     * Without limits there is no percentage and no state, at the top or in the rows.
     */
    public function test_without_limits(): void {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Maths & physics']);
        $this->create_requests(3, ['contextid' => \context_course::instance($course->id)->id]);
        $this->create_requests(1, ['success' => 0]);

        $report = new report($this->november, report::TAB_COURSES);
        $data = $this->export($report);

        $this->assertFalse($data['isempty']);
        $this->assertSame(3, $data['successful']);
        $this->assertSame(1, $data['failed']);
        $this->assertFalse($data['haslimit']);
        $this->assertSame('', $data['percentage']);
        $this->assertNull($data['state']);
        $this->assertTrue($data['nocourselimit']);
        $this->assertSame(['name' => 'Course', 'requests' => 'Requests'], $report->get_columns());
        // The name is plain text: the template escapes it.
        $this->assertSame('Maths & physics', $report->get_rows()[0]['name']);
        $this->assertSame('3', $report->get_rows()[0]['requests']);
    }

    /**
     * With limits, the top and each course show the limit, the percentage and the state in words.
     */
    public function test_with_limits(): void {
        set_config('sitelimit', '20', 'local_aiusageguard');
        set_config('courselimit', '10', 'local_aiusageguard');
        $reached = $this->getDataGenerator()->create_course(['fullname' => 'Reached']);
        $close = $this->getDataGenerator()->create_course(['fullname' => 'Close']);
        $within = $this->getDataGenerator()->create_course(['fullname' => 'Within']);
        $this->create_requests(12, ['contextid' => \context_course::instance($reached->id)->id]);
        $this->create_requests(8, ['contextid' => \context_course::instance($close->id)->id]);
        $this->create_requests(1, ['contextid' => \context_course::instance($within->id)->id]);
        $this->create_requests(2);

        $report = new report($this->november, report::TAB_COURSES);
        $data = $this->export($report);

        $this->assertSame(23, $data['successful']);
        $this->assertTrue($data['haslimit']);
        $this->assertSame(20, $data['sitelimit']);
        $this->assertSame('115%', $data['percentage']);
        $this->assertSame('reached', $data['state']);
        $this->assertSame('Limit reached', $data['statetext']);
        $this->assertFalse($data['nocourselimit']);

        $this->assertSame(
            ['Course', 'Requests', 'Limit', 'Percentage used', 'State'],
            array_values($report->get_columns())
        );
        $rows = array_map(function (array $row): array {
            return [$row['name'], $row['requests'], $row['limit'], $row['percentage'], $row['state']];
        }, $report->get_rows());
        $this->assertSame([
            ['Reached', '12', '10', '120%', 'Limit reached'],
            ['Close', '8', '10', '80%', 'Close to the limit'],
            // The limit for courses does not apply to the line for everything else.
            ['Outside a course or deleted', '2', 'No limit', '', ''],
            ['Within', '1', '10', '10%', 'Within the limit'],
        ], $rows);

        // The rows on the screen are the same rows.
        $this->assertCount(4, $data['rows']);
        $this->assertSame('Reached', $data['rows'][0]['cells'][0]['text']);
        $this->assertTrue($data['rows'][0]['cells'][0]['isheader']);
        $this->assertSame('reached', $data['rows'][0]['cells'][4]['state']);
        $this->assertNull($data['rows'][2]['cells'][4]['state']);
    }

    /**
     * The tab of users lists names and requests, in pages; a download gets every row.
     */
    public function test_users_in_pages(): void {
        $total = report::PER_PAGE + 2;
        for ($i = 1; $i <= $total; $i++) {
            $user = $this->getDataGenerator()->create_user(['firstname' => 'Made-up', 'lastname' => 'User ' . $i]);
            // The first user makes the most requests.
            $this->create_requests($i === 1 ? 3 : 1, ['userid' => $user->id]);
        }

        $first = new report($this->november, report::TAB_USERS, 0);
        $second = new report($this->november, report::TAB_USERS, 1);

        $this->assertSame(['name' => 'Name', 'requests' => 'Requests'], $first->get_columns());
        $this->assertSame($total, $first->count_rows());
        $this->assertCount(report::PER_PAGE, $first->get_rows());
        $this->assertCount(2, $second->get_rows());
        $this->assertSame(['name' => 'Made-up User 1', 'requests' => '3'], $first->get_rows()[0]);

        $all = $second->get_all_rows();
        $this->assertCount($total, $all);
        $this->assertSame(array_merge($first->get_rows(), $second->get_rows()), $all);
    }

    /**
     * The tab of courses comes in pages too.
     */
    public function test_courses_in_pages(): void {
        $total = report::PER_PAGE + 1;
        for ($i = 1; $i <= $total; $i++) {
            $course = $this->getDataGenerator()->create_course();
            $this->create_requests(1, ['contextid' => \context_course::instance($course->id)->id]);
        }

        $first = new report($this->november, report::TAB_COURSES, 0);
        $second = new report($this->november, report::TAB_COURSES, 1);

        $this->assertSame($total, $first->count_rows());
        $this->assertCount(report::PER_PAGE, $first->get_rows());
        $this->assertCount(1, $second->get_rows());
        $this->assertCount($total, $first->get_all_rows());
    }

    /**
     * A deleted user is not named, on the screen or in the download, and the count stays.
     */
    public function test_deleted_user_is_not_named(): void {
        $gone = $this->getDataGenerator()->create_user(['firstname' => 'Deleted', 'lastname' => 'Person']);
        $stays = $this->getDataGenerator()->create_user(['firstname' => 'Made-up', 'lastname' => 'Stays']);
        $this->create_requests(3, ['userid' => $gone->id]);
        $this->create_requests(1, ['userid' => $stays->id]);
        delete_user($gone);

        $report = new report($this->november, report::TAB_USERS);
        $expected = [
            ['name' => 'User who no longer exists', 'requests' => '3'],
            ['name' => 'Made-up Stays', 'requests' => '1'],
        ];

        $this->assertSame($expected, $report->get_rows());
        // The download takes every row from the same function.
        $this->assertSame($expected, $report->get_all_rows());
        $this->assertStringNotContainsString('Deleted Person', json_encode($this->export($report)));
    }

    /**
     * A user whose account no longer exists still has a line.
     */
    public function test_user_who_no_longer_exists(): void {
        $this->create_requests(1, ['userid' => 987654321]);

        $report = new report($this->november, report::TAB_USERS);

        $this->assertSame([['name' => 'User who no longer exists', 'requests' => '1']], $report->get_rows());
    }
}
