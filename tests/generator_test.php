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

namespace local_aiusageguard;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiusageguard_generator::class)]
/**
 * Tests of the generator of made-up requests.
 *
 * @covers    \local_aiusageguard_generator
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class generator_test extends \advanced_testcase {
    /**
     * Returns the generator of made-up requests.
     *
     * @return \local_aiusageguard_generator
     */
    private function get_generator(): \local_aiusageguard_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_aiusageguard');
    }

    /**
     * A request is written as core writes it: a row for the action and a row that points to it.
     */
    public function test_create_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->get_generator();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        foreach ($generator->get_action_names() as $actionname) {
            $request = $generator->create_request([
                'actionname' => $actionname,
                'userid' => $user->id,
                'contextid' => \context_course::instance($course->id)->id,
                'timecreated' => 1790000000,
            ]);

            $row = $DB->get_record('ai_action_register', ['id' => $request->id], '*', MUST_EXIST);
            $this->assertSame($actionname, $row->actionname);
            $this->assertEquals(1, $row->success);
            $this->assertEquals($user->id, $row->userid);
            $this->assertEquals(\context_course::instance($course->id)->id, $row->contextid);
            $this->assertSame('aiprovider_openai', $row->provider);
            $this->assertNull($row->errorcode);
            $this->assertEquals(1790000000, $row->timecreated);
            $this->assertEquals(1790000002, $row->timecompleted);
            $this->assertTrue($DB->record_exists('ai_action_' . $actionname, ['id' => $row->actionid]));
            if (property_exists($row, 'courseid')) {
                // From 5.3 core also stores the course.
                $this->assertEquals($course->id, $row->courseid);
            }
        }

        // Every supported version stores at least these three actions.
        $this->assertEmpty(array_diff(
            ['generate_text', 'summarise_text', 'generate_image'],
            $generator->get_action_names()
        ));
    }

    /**
     * Without any detail, a request is a successful one made now by the current user, outside courses.
     */
    public function test_create_request_defaults(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $clock = $this->mock_clock_with_frozen(1790000000);

        $request = $this->get_generator()->create_request();

        $row = $DB->get_record('ai_action_register', ['id' => $request->id], '*', MUST_EXIST);
        $this->assertEquals(1, $row->success);
        $this->assertEquals($USER->id, $row->userid);
        $this->assertEquals(\context_system::instance()->id, $row->contextid);
        $this->assertEquals($clock->time(), $row->timecreated);
    }

    /**
     * A failed request carries an error, and a rate-limited one the code 429, as in core.
     */
    public function test_create_failed_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->get_generator();

        $failed = $generator->create_request(['success' => 0]);
        $limited = $generator->create_request(['success' => 0, 'errorcode' => 429, 'errormessage' => 'Made-up rate limit']);

        $row = $DB->get_record('ai_action_register', ['id' => $failed->id], '*', MUST_EXIST);
        $this->assertEquals(0, $row->success);
        $this->assertEquals(500, $row->errorcode);
        $this->assertNotEmpty($row->errormessage);

        $row = $DB->get_record('ai_action_register', ['id' => $limited->id], '*', MUST_EXIST);
        $this->assertEquals(0, $row->success);
        $this->assertEquals(429, $row->errorcode);
        $this->assertSame('Made-up rate limit', $row->errormessage);
    }

    /**
     * Many requests written in one go are the same as requests written one by one.
     */
    public function test_create_requests(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->get_generator();
        $actions = $generator->get_action_names();

        // Something is there already, so that the new rows do not start at the first id.
        $generator->create_request(['actionname' => $actions[0]]);

        $records = [];
        for ($i = 0; $i < 25; $i++) {
            $records[] = [
                'actionname' => $actions[$i % count($actions)],
                'success' => $i % 5 === 0 ? 0 : 1,
                'timecreated' => 1790000000 + $i,
            ];
        }
        $this->assertSame(25, $generator->create_requests($records));

        $this->assertSame(26, $DB->count_records('ai_action_register'));
        $this->assertSame(5, $DB->count_records('ai_action_register', ['success' => 0]));
        foreach ($DB->get_records('ai_action_register') as $row) {
            // Each row points to its own row in the table of its action.
            $this->assertTrue($DB->record_exists('ai_action_' . $row->actionname, ['id' => $row->actionid]));
        }
        $pointers = $DB->get_records_sql(
            'SELECT actionname, COUNT(DISTINCT actionid) AS pointers, COUNT(1) AS requests
               FROM {ai_action_register}
           GROUP BY actionname'
        );
        foreach ($pointers as $pointer) {
            $this->assertEquals($pointer->requests, $pointer->pointers);
        }
    }

    /**
     * An action that the running version does not store is refused.
     */
    public function test_unknown_action(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\coding_exception::class);
        $this->get_generator()->create_request(['actionname' => 'made_up_action']);
    }
}
