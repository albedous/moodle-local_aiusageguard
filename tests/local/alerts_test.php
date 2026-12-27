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

#[\PHPUnit\Framework\Attributes\CoversClass(alerts::class)]
/**
 * Tests of the alerts at 80% and 100%: when they are sent, to whom, and what they say.
 *
 * @covers    \local_aiusageguard\local\alerts
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class alerts_test extends \advanced_testcase {
    /** @var \local_aiusageguard_generator The generator of made-up requests. */
    private \local_aiusageguard_generator $generator;

    /** @var month November 2026, the month in which the tests begin. */
    private month $november;

    /** @var \frozen_clock The clock that the tests move. */
    private \frozen_clock $clock;

    /**
     * Every test starts on an empty site, in the middle of November 2026.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_aiusageguard');
        $this->november = month::from_id(202611);
        $this->clock = $this->mock_clock_with_frozen($this->november->get_start() + 15 * DAYSECS);
    }

    /**
     * Writes a number of requests in a month.
     *
     * @param int $count How many.
     * @param array $record What they have in common.
     * @param month|null $month The month; November 2026 if not given.
     */
    private function create_requests(int $count, array $record = [], ?month $month = null): void {
        $record += ['timecreated' => ($month ?? $this->november)->get_start() + 10 * DAYSECS];
        for ($i = 0; $i < $count; $i++) {
            $this->generator->create_request($record);
        }
    }

    /**
     * Returns the alerts that were sent since the last call.
     *
     * @param \phpunit_message_sink $sink The sink that catches the messages.
     * @return \stdClass[]
     */
    private function take(\phpunit_message_sink $sink): array {
        $messages = $sink->get_messages();
        $sink->clear();
        return array_values($messages);
    }

    /**
     * Returns the levels that are remembered for a month, one string for each row.
     *
     * @return string[]
     */
    private function remembered(): array {
        global $DB;

        $rows = $DB->get_records(alerts::TABLE, null, 'month, scope, courseid, limitvalue, threshold');
        return array_values(array_map(function (\stdClass $row): string {
            return "$row->month $row->scope $row->threshold/$row->limitvalue";
        }, $rows));
    }

    /**
     * Just below 80% nothing is sent; at 80% and at 100% one alert each.
     */
    public function test_levels(): void {
        set_config('sitelimit', '100', 'local_aiusageguard');
        $sink = $this->redirectMessages();

        $this->create_requests(79);
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink));

        $this->create_requests(1);
        alerts::send_due($this->november);
        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $this->assertSame('Close to the AI limit. Whole site', $sent[0]->subject);

        $this->create_requests(20);
        alerts::send_due($this->november);
        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $this->assertSame('AI limit reached. Whole site', $sent[0]->subject);

        $this->assertSame(['202611 site 80/100', '202611 site 100/100'], $this->remembered());
    }

    /**
     * From half the limit to above it in one go, only the alert for the limit is sent.
     */
    public function test_both_levels_at_once(): void {
        set_config('sitelimit', '10', 'local_aiusageguard');
        $sink = $this->redirectMessages();
        $this->create_requests(5);
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink));

        $this->create_requests(7);
        alerts::send_due($this->november);
        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $this->assertSame('AI limit reached. Whole site', $sent[0]->subject);
        $this->assertSame(['202611 site 80/10', '202611 site 100/10'], $this->remembered());
    }

    /**
     * A second run sends nothing again, and failed attempts do not count.
     */
    public function test_no_second_alert(): void {
        set_config('sitelimit', '10', 'local_aiusageguard');
        $sink = $this->redirectMessages();
        $this->create_requests(7);
        $this->create_requests(5, ['success' => 0]);
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink));

        $this->create_requests(1);
        alerts::send_due($this->november);
        alerts::send_due($this->november);
        $this->assertCount(1, $this->take($sink));
    }

    /**
     * A new month starts again from nothing.
     */
    public function test_new_month(): void {
        set_config('sitelimit', '10', 'local_aiusageguard');
        $sink = $this->redirectMessages();
        $this->create_requests(10);
        alerts::send_due($this->november);
        $this->assertCount(1, $this->take($sink));

        $december = $this->november->next();
        alerts::send_due($december);
        $this->assertCount(0, $this->take($sink));

        $this->create_requests(10, [], $december);
        alerts::send_due($december);
        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Month: December 2026', $sent[0]->fullmessage);
    }

    /**
     * A limit that is changed is judged afresh; a level is never reported twice under one limit.
     */
    public function test_limit_changed_during_the_month(): void {
        set_config('sitelimit', '10', 'local_aiusageguard');
        $sink = $this->redirectMessages();
        $this->create_requests(10);
        alerts::send_due($this->november);
        $this->assertCount(1, $this->take($sink));

        // Raised to 20: half of it is used, so nothing is due.
        set_config('sitelimit', '20', 'local_aiusageguard');
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink));

        // A new alert comes later, under the new limit.
        $this->create_requests(6);
        alerts::send_due($this->november);
        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Monthly limit: 20', $sent[0]->fullmessage);

        // Back to 10: that limit's levels were reported already.
        set_config('sitelimit', '10', 'local_aiusageguard');
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink));

        // Lowered to a limit that was never there: judged afresh.
        set_config('sitelimit', '16', 'local_aiusageguard');
        alerts::send_due($this->november);
        $this->assertCount(1, $this->take($sink));
    }

    /**
     * Without limits nothing is sent and nothing is remembered.
     */
    public function test_without_limits(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->create_requests(5, ['contextid' => \context_course::instance($course->id)->id]);
        $sink = $this->redirectMessages();

        alerts::send_due($this->november);

        $this->assertCount(0, $this->take($sink));
        $this->assertSame([], $this->remembered());
    }

    /**
     * The text gives the scope, the number, the limit, the month and the link, and names no user.
     */
    public function test_text(): void {
        set_config('courselimit', '4', 'local_aiusageguard');
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Secretive', 'lastname' => 'Person']);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Maths & physics']);
        $this->create_requests(5, ['contextid' => \context_course::instance($course->id)->id, 'userid' => $user->id]);
        $sink = $this->redirectMessages();

        alerts::send_due($this->november);

        $sent = $this->take($sink);
        $this->assertCount(1, $sent);
        $message = $sent[0];
        $url = (new \moodle_url('/local/aiusageguard/index.php', ['month' => 202611]))->out(false);
        $this->assertSame('local_aiusageguard', $message->component);
        $this->assertSame('alert', $message->eventtype);
        $this->assertSame('AI limit reached. Course: Maths & physics', $message->subject);
        $this->assertSame(
            "Scope: Course: Maths & physics\nMonth: November 2026\nSuccessful requests: 5\nMonthly limit: 4\n\nReport: $url",
            $message->fullmessage
        );
        $this->assertStringContainsString('Maths &amp; physics', $message->fullmessagehtml);
        $this->assertSame($url, $message->contexturl);
        foreach ([$message->subject, $message->fullmessage, $message->fullmessagehtml, $message->smallmessage] as $text) {
            $this->assertStringNotContainsString('Secretive', $text);
            $this->assertStringNotContainsString('Person', $text);
        }
    }

    /**
     * Administrators and people with the capability on the site get the alerts. People with it
     * in a course get that course's alert only while the setting is on.
     */
    public function test_recipients(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $context = \context_course::instance($course->id);
        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id);
        $suspended = $generator->create_user(['suspended' => 1]);
        $generator->role_assign('manager', $suspended->id);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $editingteacher = $generator->create_and_enrol($course, 'editingteacher');
        $coursemanager = $generator->create_and_enrol($course, 'manager');
        $othermanager = $generator->create_and_enrol($other, 'manager');
        $admin = get_admin();

        $ids = function (int $courseid): array {
            $ids = array_keys(alerts::get_recipients($courseid));
            sort($ids);
            return $ids;
        };
        $site = [(int) $admin->id, (int) $manager->id];
        sort($site);

        $this->assertEquals($site, $ids(0));
        // The setting is off after installation.
        $this->assertEquals($site, $ids($course->id));

        set_config('coursealerts', '1', 'local_aiusageguard');
        $withcourse = array_merge($site, [(int) $coursemanager->id, (int) $editingteacher->id]);
        sort($withcourse);
        $this->assertEquals($withcourse, $ids($course->id));
        $this->assertEquals($site, $ids(0));
        $this->assertNotContains((int) $othermanager->id, $ids($course->id));

        // A teacher without editing rights has the capability only when somebody gives it to them.
        assign_capability(
            alerts::CAPABILITY,
            CAP_ALLOW,
            $this->getDataGenerator()->create_role(),
            $context->id
        );
        $this->assertNotContains((int) $teacher->id, $ids($course->id));
        $roleid = $generator->create_role();
        assign_capability(alerts::CAPABILITY, CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $teacher->id, $context->id);
        $this->assertContains((int) $teacher->id, $ids($course->id));
    }

    /**
     * Each recipient gets one message, with email on unless they turn it off.
     */
    public function test_one_message_each_with_email_on(): void {
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        set_config('sitelimit', '1', 'local_aiusageguard');
        $this->create_requests(1);
        $sink = $this->redirectMessages();

        alerts::send_due($this->november);

        $to = array_map(function (\stdClass $message): int {
            return $message->useridto;
        }, $this->take($sink));
        $this->assertEqualsCanonicalizing([get_admin()->id, $manager->id], $to);
        $this->assertContains(
            'email',
            explode(',', get_config('message', 'message_provider_local_aiusageguard_alert_enabled'))
        );
    }

    /**
     * A course total that drops when an activity is deleted, and rises again, is not reported again.
     */
    public function test_total_that_drops_and_rises_again(): void {
        global $CFG;

        set_config('courselimit', '10', 'local_aiusageguard');
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->create_requests(12, ['contextid' => \context_module::instance($page->cmid)->id]);
        $sink = $this->redirectMessages();
        alerts::send_due($this->november);
        $this->assertCount(1, $this->take($sink));

        // Core renamed the way to delete an activity in 5.2.
        $actions = \core_courseformat\formatactions::cm($course->id);
        if (method_exists($actions, 'delete')) {
            $actions->delete($page->cmid);
        } else {
            require_once($CFG->dirroot . '/course/lib.php');
            course_delete_module($page->cmid);
        }
        $this->assertArrayNotHasKey($course->id, usage::get_course_totals($this->november));

        $context = ['contextid' => \context_course::instance($course->id)->id];
        $this->create_requests(9, $context);
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink), '90% after 100% was reported');

        $this->create_requests(3, $context);
        alerts::send_due($this->november);
        $this->assertCount(0, $this->take($sink), '120% was reported already');
    }

    /**
     * Entries of months older than 13 months are deleted.
     */
    public function test_old_entries(): void {
        global $DB;

        foreach ([202509, 202510, 202610, 202611] as $monthid) {
            $DB->insert_record(alerts::TABLE, [
                'month' => $monthid,
                'scope' => alerts::SCOPE_SITE,
                'courseid' => 0,
                'threshold' => 100,
                'limitvalue' => 10,
                'timecreated' => 1,
            ]);
        }

        alerts::delete_old($this->november);

        // 13 months before November 2026 is October 2025.
        $this->assertEquals(
            [202510, 202610, 202611],
            $DB->get_fieldset_select(alerts::TABLE, 'month', '1 = 1 ORDER BY month')
        );
    }

    /**
     * With the setting on, a teacher with editing rights gets the alert about their course, without
     * a link. A manager's alert has the link. A teacher without editing rights gets nothing.
     */
    public function test_teacher_gets_no_link(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $other = $generator->create_and_enrol($course, 'teacher');
        $manager = $generator->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        set_config('courselimit', '2', 'local_aiusageguard');
        $sink = $this->redirectMessages();
        $this->create_requests(2, ['contextid' => \context_course::instance($course->id)->id]);

        alerts::send_due($this->november);
        $to = array_map('intval', array_column($this->take($sink), 'useridto'));
        $this->assertNotContains((int) $teacher->id, $to);

        set_config('coursealerts', '1', 'local_aiusageguard');
        set_config('courselimit', '1', 'local_aiusageguard');
        alerts::send_due($this->november);
        $sent = [];
        foreach ($this->take($sink) as $message) {
            $sent[(int) $message->useridto] = $message;
        }

        $this->assertArrayNotHasKey((int) $other->id, $sent);
        $forteacher = $sent[(int) $teacher->id];
        $this->assertStringNotContainsString('index.php', $forteacher->fullmessage);
        $this->assertStringNotContainsString('Report:', $forteacher->fullmessage);
        $this->assertStringNotContainsString('<a ', $forteacher->fullmessagehtml);
        $this->assertEmpty($forteacher->contexturl);
        $formanager = $sent[(int) $manager->id];
        $this->assertStringContainsString('/local/aiusageguard/index.php', $formanager->fullmessage);
        $this->assertStringContainsString('<a ', $formanager->fullmessagehtml);
        $this->assertStringContainsString('/local/aiusageguard/index.php', $formanager->contexturl);
    }

    /**
     * The site's alert at the limit says that AI will be paused, and no other alert does.
     */
    public function test_pause_sentence(): void {
        $sentence = 'AI Usage Guard is set to pause AI when the site reaches this limit.';
        $course = $this->getDataGenerator()->create_course();
        set_config('pause', '1', 'local_aiusageguard');
        set_config('sitelimit', '10', 'local_aiusageguard');
        set_config('courselimit', '8', 'local_aiusageguard');
        $sink = $this->redirectMessages();

        $this->create_requests(8, ['contextid' => \context_course::instance($course->id)->id]);
        alerts::send_due($this->november);
        // The site is at 80% and the course at its limit.
        foreach ($this->take($sink) as $message) {
            $this->assertStringNotContainsString($sentence, $message->fullmessage);
        }

        $this->create_requests(2);
        alerts::send_due($this->november);
        $sent = $this->take($sink);
        $this->assertStringContainsString($sentence, $sent[0]->fullmessage);
        $this->assertStringContainsString($sentence, $sent[0]->fullmessagehtml);

        // Not after AI was resumed by hand this month.
        set_config('nopausemonth', '202611', 'local_aiusageguard');
        set_config('sitelimit', '9', 'local_aiusageguard');
        alerts::send_due($this->november);
        $this->assertStringNotContainsString($sentence, $this->take($sink)[0]->fullmessage);

        // Not with the pause off.
        unset_config('nopausemonth', 'local_aiusageguard');
        set_config('pause', '0', 'local_aiusageguard');
        set_config('sitelimit', '7', 'local_aiusageguard');
        alerts::send_due($this->november);
        $this->assertStringNotContainsString($sentence, $this->take($sink)[0]->fullmessage);
    }
}
