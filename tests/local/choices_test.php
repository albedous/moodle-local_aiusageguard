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
use local_aiusageguard\task\check_limits;

#[\PHPUnit\Framework\Attributes\CoversClass(choices::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pause::class)]
/**
 * Tests of the AI choices of activities: a pause leaves every one of them as it was.
 *
 * Activities are saved with core's own update_moduleinfo(), with the values that the activity form
 * would send.
 *
 * @covers    \local_aiusageguard\local\choices
 * @covers    \local_aiusageguard\local\pause
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class choices_test extends \advanced_testcase {
    /** @var string[] The actions of core's two placements. */
    private const ACTIONS = ['explain_text', 'generate_image', 'generate_text', 'summarise_text'];

    /** @var \stdClass The course of the activities. */
    private \stdClass $course;

    /** @var month November 2026, the month in which the tests begin. */
    private month $november;

    /** @var \frozen_clock The clock that the tests move. */
    private \frozen_clock $clock;

    /**
     * A site with a made-up AI provider, both placements on, the pause on and a limit of 5.
     */
    protected function setUp(): void {
        global $CFG, $DB, $PAGE;

        parent::setUp();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        $this->resetAfterTest();
        if (!choices::is_supported()) {
            $this->markTestSkipped('This version has no AI choices for activities.');
        }
        $this->setAdminUser();
        $this->november = month::from_id(202611);
        $this->clock = $this->mock_clock_with_frozen($this->november->get_start() + 15 * DAYSECS);

        $actionconfig = [];
        foreach (self::ACTIONS as $action) {
            $actionconfig['core_ai\\aiactions\\' . $action] = [
                'enabled' => true,
                'settings' => ['model' => 'test', 'endpoint' => 'test', 'systeminstruction' => 'test'],
            ];
        }
        $DB->insert_record('ai_providers', (object) [
            'name' => 'Made-up provider',
            'provider' => \aiprovider_openai\provider::class,
            'enabled' => 1,
            'config' => json_encode(['apikey' => 'made-up-not-a-real-key']),
            'actionconfig' => json_encode($actionconfig),
        ]);
        aiplacement::enable_plugin('editor', 1);
        aiplacement::enable_plugin('courseassist', 1);
        set_config('pause', '1', 'local_aiusageguard');
        set_config('sitelimit', '5', 'local_aiusageguard');

        $this->course = $this->getDataGenerator()->create_course();
        $PAGE->set_context(\context_course::instance($this->course->id));
        // On 5.1, asking a provider about its actions builds a form. The generator of activities refuses
        // to be the first to start the page output, so it is started here.
        $PAGE->initialise_theme_and_output();
    }

    /**
     * Saves an activity as the form does, with what the activity has as the values shown.
     *
     * @param int $cmid The activity.
     * @param array $changes What the teacher changes, for example summarise_text to 0.
     */
    private function save(int $cmid, array $changes = []): void {
        global $DB;

        $json = $DB->get_field('course_modules', 'enabledaiactions', ['id' => $cmid], MUST_EXIST);
        $this->send_form($cmid, $json === null ? null : json_decode($json, true), $changes);
    }

    /**
     * Sends the form of an activity: each action of a placement that is on is sent with the value
     * shown, which is on where nothing says otherwise.
     *
     * @param int $cmid The activity.
     * @param array|null $current The choices the form shows; null for all on.
     * @param array $changes What the teacher changes.
     */
    private function send_form(int $cmid, ?array $current, array $changes): void {
        $cm = get_coursemodule_from_id('page', $cmid, 0, false, MUST_EXIST);
        [$cm, , , $data] = get_moduleinfo_data($cm, $this->course);
        foreach (self::ACTIONS as $action) {
            $shown = $current === null ? 1 : (int) !empty($current[$action]);
            $data->{'action-' . $action} = $changes[$action] ?? $shown;
        }
        // The fields that the page's own form sends.
        $data->page = ['text' => '<p>Made-up text</p>', 'format' => FORMAT_HTML, 'itemid' => 0];
        $data->display = RESOURCELIB_DISPLAY_AUTO;
        $data->printintro = 0;
        $data->printlastmodified = 1;
        update_moduleinfo($cm, $data, $this->course);
    }

    /**
     * Makes an activity and saves it with some actions switched off.
     *
     * @param array $changes The actions to switch off, each with the value 0.
     * @return int The course module.
     */
    private function activity(array $changes = []): int {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        // A new activity starts with everything on.
        $this->send_form($page->cmid, null, $changes);
        return $page->cmid;
    }

    /**
     * Returns the choices of an activity, in a fixed order.
     *
     * @param int $cmid The activity.
     * @return array|null Null if everything is on because the field is empty.
     */
    private function choices_of(int $cmid): ?array {
        global $DB;

        $json = $DB->get_field('course_modules', 'enabledaiactions', ['id' => $cmid], MUST_EXIST);
        if ($json === null) {
            return null;
        }
        $value = array_map('intval', json_decode($json, true));
        ksort($value);
        return $value;
    }

    /**
     * Returns the value with every action on, except those given.
     *
     * @param array $off The actions that are off, each with the value 0.
     * @return array
     */
    private function all_on_but(array $off = []): array {
        $value = array_merge(array_fill_keys(self::ACTIONS, 1), $off);
        ksort($value);
        return $value;
    }

    /**
     * Returns the activities whose choices are remembered.
     *
     * @return int[]
     */
    private function remembered(): array {
        global $DB;

        return array_map('intval', array_values($DB->get_fieldset_select(choices::TABLE, 'cmid', '1 = 1 ORDER BY cmid')));
    }

    /**
     * Runs the hourly task, without the emails.
     */
    private function run_task(): void {
        $sink = $this->redirectMessages();
        (new check_limits())->execute();
        $sink->close();
    }

    /**
     * Reaches the limit and lets the task pause AI.
     */
    private function pause_ai(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_aiusageguard');
        for ($i = 0; $i < 5; $i++) {
            $generator->create_request(['timecreated' => $this->november->get_start() + 10 * DAYSECS]);
        }
        $this->run_task();
        $this->assertTrue(pause::is_paused());
    }

    /**
     * An action that was off is still off after a save during the pause. Activities with everything
     * on are not remembered and stay as they are.
     */
    public function test_saved_during_a_pause(): void {
        global $DB;

        $off = $this->activity(['summarise_text' => 0]);
        $on = $this->activity();

        $this->pause_ai();
        $this->assertSame([$off], $this->remembered());
        $this->save($off);
        $this->save($on);
        // This is what core does: the choices are gone.
        $this->assertNull($this->choices_of($off));
        $revision = $DB->get_field('course', 'cacherev', ['id' => $this->course->id]);

        pause::resume_now();

        $this->assertSame($this->all_on_but(['summarise_text' => 0]), $this->choices_of($off));
        $this->assertNull($this->choices_of($on));
        $this->assertGreaterThan($revision, $DB->get_field('course', 'cacherev', ['id' => $this->course->id]));
        $this->assertSame([], $this->remembered());
        $this->assertFalse(get_config('local_aiusageguard', 'choiceplacements'));
    }

    /**
     * With one placement turned on by hand, a save drops the other's actions. They come back when
     * that placement does: off stays off, and an activity that had everything on has it again.
     */
    public function test_one_placement_on_by_hand(): void {
        $assistoff = $this->activity(['summarise_text' => 0]);
        $editoroff = $this->activity(['generate_text' => 0]);
        $on = $this->activity();
        $this->pause_ai();

        aiplacement::enable_plugin('editor', 1);
        $this->save($assistoff);
        $this->save($editoroff);
        $this->save($on);
        $this->assertSame(['generate_image' => 1, 'generate_text' => 1], $this->choices_of($on));
        $this->run_task();
        $this->assertSame(['generate_image' => 1, 'generate_text' => 1], $this->choices_of($on));
        $this->assertSame([$assistoff, $editoroff], $this->remembered());

        pause::resume_now();

        $this->assertSame($this->all_on_but(['summarise_text' => 0]), $this->choices_of($assistoff));
        $this->assertSame($this->all_on_but(['generate_text' => 0]), $this->choices_of($editoroff));
        $this->assertSame($this->all_on_but(), $this->choices_of($on));
        $this->assertSame([], $this->remembered());
    }

    /**
     * Saved while everything was off, then one placement turned on by hand.
     */
    public function test_saved_before_one_placement_is_on_by_hand(): void {
        $assistoff = $this->activity(['summarise_text' => 0]);
        $editoroff = $this->activity(['generate_text' => 0]);
        $this->pause_ai();
        $this->save($assistoff);
        $this->save($editoroff);

        aiplacement::enable_plugin('editor', 1);
        $this->assertSame($this->all_on_but(['generate_text' => 0]), $this->choices_of($editoroff));

        pause::resume_now();
        $this->assertSame($this->all_on_but(['summarise_text' => 0]), $this->choices_of($assistoff));
        $this->assertSame($this->all_on_but(['generate_text' => 0]), $this->choices_of($editoroff));
    }

    /**
     * An action that the activity has now is never changed.
     */
    public function test_a_later_choice_is_kept(): void {
        $cmid = $this->activity(['generate_image' => 0]);
        $this->pause_ai();
        aiplacement::enable_plugin('editor', 1);
        $this->save($cmid, ['generate_text' => 0, 'generate_image' => 1]);

        pause::resume_now();

        $this->assertSame($this->all_on_but(['generate_text' => 0]), $this->choices_of($cmid));
    }

    /**
     * An activity that nobody saved during the pause is not written to.
     */
    public function test_not_saved(): void {
        global $DB;

        $cmid = $this->activity(['summarise_text' => 0]);
        $before = $DB->get_field('course_modules', 'enabledaiactions', ['id' => $cmid]);
        $this->pause_ai();

        pause::resume_now();

        $this->assertSame($before, $DB->get_field('course_modules', 'enabledaiactions', ['id' => $cmid]));
    }

    /**
     * An activity that was deleted during the pause is skipped.
     */
    public function test_deleted_during_a_pause(): void {
        $gone = $this->activity(['summarise_text' => 0]);
        $kept = $this->activity(['explain_text' => 0]);
        $this->pause_ai();
        $this->save($kept);
        // From 5.2 the old function is deprecated.
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($gone);
        } else {
            course_delete_module($gone);
        }

        pause::resume_now();

        $this->assertSame($this->all_on_but(['explain_text' => 0]), $this->choices_of($kept));
        $this->assertSame([], $this->remembered());
    }

    /**
     * An activity made while everything is off keeps the empty field. One made while one placement
     * is on gets the other's actions on, which is what a new activity has by default.
     */
    public function test_made_during_a_pause(): void {
        $this->pause_ai();
        $alloff = $this->activity();
        aiplacement::enable_plugin('editor', 1);
        $onlyeditor = $this->activity(['generate_text' => 0]);

        pause::resume_now();

        $this->assertNull($this->choices_of($alloff));
        $this->assertSame($this->all_on_but(['generate_text' => 0]), $this->choices_of($onlyeditor));
    }

    /**
     * Uninstalling puts the choices back first.
     */
    public function test_uninstall(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/aiusageguard/db/uninstall.php');

        $cmid = $this->activity(['summarise_text' => 0]);
        $this->pause_ai();
        $this->save($cmid);

        $this->assertTrue(xmldb_local_aiusageguard_uninstall());

        $this->assertSame($this->all_on_but(['summarise_text' => 0]), $this->choices_of($cmid));
        $this->assertSame([], $this->remembered());
    }

    /**
     * The new month, the setting and the limit put the choices back too.
     */
    public function test_every_end_of_a_pause(): void {
        $cmid = $this->activity(['summarise_text' => 0]);
        $expected = $this->all_on_but(['summarise_text' => 0]);

        $this->pause_ai();
        $this->save($cmid);
        set_config('sitelimit', '100', 'local_aiusageguard');
        $this->run_task();
        $this->assertSame($expected, $this->choices_of($cmid));

        set_config('sitelimit', '5', 'local_aiusageguard');
        $this->run_task();
        $this->assertSame([$cmid], $this->remembered());
        $this->save($cmid);
        set_config('pause', '0', 'local_aiusageguard');
        $this->run_task();
        $this->assertSame($expected, $this->choices_of($cmid));

        set_config('pause', '1', 'local_aiusageguard');
        $this->run_task();
        $this->save($cmid);
        $this->clock->set_to($this->november->next()->get_start() + HOURSECS);
        $this->run_task();
        $this->assertSame($expected, $this->choices_of($cmid));
    }

    /**
     * A placement turned on without a log entry is noticed by the task.
     */
    public function test_turned_on_without_a_log_entry(): void {
        $cmid = $this->activity(['summarise_text' => 0]);
        $this->pause_ai();
        $this->save($cmid);

        set_config('enabled', 1, 'aiplacement_courseassist');
        $this->run_task();

        $this->assertSame($this->all_on_but(['summarise_text' => 0]), $this->choices_of($cmid));
    }

    /**
     * Once everything is back, the plugin no longer writes: turning a placement off by hand without
     * a pause is not looked after.
     */
    public function test_nothing_more_after_the_pause(): void {
        $cmid = $this->activity(['summarise_text' => 0]);
        $this->pause_ai();
        pause::resume_now();

        aiplacement::enable_plugin('courseassist', 0);
        $this->save($cmid);
        aiplacement::enable_plugin('courseassist', 1);
        $this->run_task();

        $this->assertSame(['generate_image' => 1, 'generate_text' => 1], $this->choices_of($cmid));
    }
}
