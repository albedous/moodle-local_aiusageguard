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
use local_aiusageguard\event\ai_paused;
use local_aiusageguard\event\ai_resumed;
use local_aiusageguard\task\check_limits;

#[\PHPUnit\Framework\Attributes\CoversClass(pause::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiusageguard\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(check_limits::class)]
/**
 * Tests of the pause: what the hourly task turns off and on again, and what ends a pause.
 *
 * @covers    \local_aiusageguard\local\pause
 * @covers    \local_aiusageguard\observer
 * @covers    \local_aiusageguard\task\check_limits
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pause_test extends \advanced_testcase {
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
     * Turns placements on as an administrator would, sets a site limit of 5 and reaches it.
     *
     * @param string[] $placements The placements that are on.
     */
    private function reach_limit(array $placements = ['editor', 'courseassist']): void {
        foreach ($placements as $name) {
            aiplacement::enable_plugin($name, 1);
        }
        set_config('sitelimit', '5', 'local_aiusageguard');
        $this->create_requests(5);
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
     * Returns the placements that are on.
     *
     * @return string[]
     */
    private function enabled(): array {
        $names = array_values(aiplacement::get_enabled_plugins());
        sort($names);
        return $names;
    }

    /**
     * Moves the clock into December 2026.
     */
    private function go_to_december(): void {
        $this->clock->set_to($this->november->next()->get_start() + HOURSECS);
    }

    /**
     * The task runs every hour, at a minute that was chosen when the plugin was installed.
     */
    public function test_task(): void {
        $task = \core\task\manager::get_scheduled_task(check_limits::class);

        $this->assertInstanceOf(check_limits::class, $task);
        $this->assertSame('*', $task->get_hour());
        $this->assertMatchesRegularExpression('/^[0-9]{1,2}$/', $task->get_minute());
        $this->assertSame('Check AI usage against the monthly limits', $task->get_name());
    }

    /**
     * Nothing is paused after installation, however many requests there are.
     */
    public function test_off_after_installation(): void {
        $this->reach_limit();

        $this->run_task();

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * At the limit the placements go off and each change is logged; in the new month they return.
     */
    public function test_pause_and_restore(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $events = $this->redirectEvents();

        $this->run_task();

        $this->assertSame([], $this->enabled());
        $this->assertTrue(pause::is_paused());
        $this->assertEqualsCanonicalizing(['editor', 'courseassist'], pause::get_paused_placements());
        $paused = array_values(array_filter($events->get_events(), function ($event): bool {
            return $event instanceof ai_paused;
        }));
        $this->assertCount(1, $paused);
        $this->assertSame(202611, $paused[0]->other['month']);
        $this->assertStringContainsString('editor', $paused[0]->get_description());

        // Another run changes nothing.
        $events->clear();
        $this->run_task();
        $this->assertSame([], $this->enabled());
        $this->assertSame([], array_filter($events->get_events(), function ($event): bool {
            return $event instanceof ai_paused;
        }));

        $this->go_to_december();
        $events->clear();
        $this->run_task();

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
        $resumed = array_values(array_filter($events->get_events(), function ($event): bool {
            return $event instanceof ai_resumed;
        }));
        $this->assertCount(1, $resumed);
        $this->assertSame(ai_resumed::REASON_NEW_MONTH, $resumed[0]->other['reason']);
        $this->assertStringContainsString('a new month began', $resumed[0]->get_description());
    }

    /**
     * A new month whose limit is reached already pauses again in the same run.
     */
    public function test_new_month_over_the_limit(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        $this->go_to_december();
        $this->create_requests(5, [], $this->november->next());
        $this->run_task();

        $this->assertSame([], $this->enabled());
        $this->assertEqualsCanonicalizing(['editor', 'courseassist'], pause::get_paused_placements());
    }

    /**
     * A placement that the administrator had turned off stays off.
     */
    public function test_placement_off_beforehand_stays_off(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit(['editor']);

        $this->run_task();
        $this->assertSame(['editor'], pause::get_paused_placements());

        $this->go_to_december();
        $this->run_task();
        $this->assertSame(['editor'], $this->enabled());
    }

    /**
     * With no placement on there is nothing to pause.
     */
    public function test_nothing_to_pause(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit([]);

        $this->run_task();

        $this->assertFalse(pause::is_paused());
    }

    /**
     * After "Resume now" everything is on, and the plugin does not pause again that month.
     */
    public function test_resume_now(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        pause::resume_now();

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
        $this->run_task();
        $this->assertSame(['courseassist', 'editor'], $this->enabled());

        // The next month can be paused again.
        $this->go_to_december();
        $this->create_requests(5, [], $this->november->next());
        $this->run_task();
        $this->assertSame([], $this->enabled());
    }

    /**
     * A placement turned on by hand stays on, and the plugin does not pause again that month.
     * What it turned off and nobody touched comes back in the new month.
     */
    public function test_turned_on_by_hand(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        aiplacement::enable_plugin('editor', 1);

        // Noticed at once, without the task.
        $this->assertSame(['courseassist'], pause::get_paused_placements());
        $this->run_task();
        $this->assertSame(['editor'], $this->enabled());

        $this->go_to_december();
        $this->run_task();
        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * Turning every placement on by hand ends the pause, which is logged.
     */
    public function test_all_turned_on_by_hand(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit(['editor']);
        $this->run_task();

        aiplacement::enable_plugin('editor', 1);

        $this->assertFalse(pause::is_paused());
        $this->run_task();
        $this->assertSame(['editor'], $this->enabled());
    }

    /**
     * A placement turned on and off again by hand between two runs stays off.
     */
    public function test_turned_on_and_off_again_by_hand(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        aiplacement::enable_plugin('editor', 1);
        aiplacement::enable_plugin('editor', 0);

        $this->go_to_december();
        $this->run_task();
        $this->assertSame(['courseassist'], $this->enabled());
    }

    /**
     * A change that core did not log is noticed by the next run of the task.
     */
    public function test_turned_on_without_a_log_entry(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        set_config('enabled', 1, 'aiplacement_editor');
        $this->run_task();

        $this->assertSame(['editor'], $this->enabled());
        $this->assertSame(['courseassist'], pause::get_paused_placements());
    }

    /**
     * Turning the setting off in site administration restores at once what the plugin turned off.
     */
    public function test_setting_turned_off(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit(['editor']);
        $this->run_task();
        $this->assertSame([], $this->enabled());

        // The same path as the settings page.
        admin_get_root(true, true);
        admin_write_settings((object) ['s_local_aiusageguard_pause' => '0']);

        $this->assertSame(['editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * A setting turned off some other way is noticed by the task.
     */
    public function test_setting_turned_off_without_the_settings_page(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        set_config('pause', '0', 'local_aiusageguard');
        $this->run_task();

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * Uninstalling restores what the plugin turned off, and nothing else.
     */
    public function test_uninstall(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/aiusageguard/db/uninstall.php');

        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit(['courseassist']);
        $this->run_task();
        $this->assertSame([], $this->enabled());

        $this->assertTrue(xmldb_local_aiusageguard_uninstall());

        $this->assertSame(['courseassist'], $this->enabled());
    }

    /**
     * Failed attempts and requests of another month do not fill the limit.
     */
    public function test_what_counts(): void {
        set_config('pause', '1', 'local_aiusageguard');
        aiplacement::enable_plugin('editor', 1);
        set_config('sitelimit', '5', 'local_aiusageguard');
        $this->create_requests(4);
        $this->create_requests(3, ['success' => 0]);
        $this->create_requests(9, [], month::from_id(202610));

        $this->run_task();

        $this->assertSame(['editor'], $this->enabled());
    }

    /**
     * Saves a setting the way the settings page does, without the emails.
     *
     * @param string $name The name of the setting.
     * @param string $value The new value.
     */
    private function save_setting(string $name, string $value): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        admin_get_root(true, true);
        admin_write_settings((object) ['s_local_aiusageguard_' . $name => $value]);
    }

    /**
     * Raising the limit above the month's requests ends the pause when the setting is saved.
     * Reaching the new limit pauses again.
     */
    public function test_limit_raised(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();
        $events = $this->redirectEvents();

        $this->save_setting('sitelimit', '6');

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
        $resumed = array_values(array_filter($events->get_events(), function ($event): bool {
            return $event instanceof ai_resumed;
        }));
        $this->assertSame(ai_resumed::REASON_LIMIT, $resumed[0]->other['reason']);
        $this->assertStringContainsString('removed or raised', $resumed[0]->get_description());
        $events->close();

        $this->run_task();
        $this->assertSame(['courseassist', 'editor'], $this->enabled());

        $this->create_requests(1);
        $this->run_task();
        $this->assertSame([], $this->enabled());
    }

    /**
     * A limit that is not above the month's requests keeps the pause.
     */
    public function test_limit_raised_too_little(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->create_requests(3);
        $this->run_task();

        $this->save_setting('sitelimit', '7');
        $this->save_setting('sitelimit', '8');
        $this->run_task();

        $this->assertSame([], $this->enabled());
        $this->assertTrue(pause::is_paused());
    }

    /**
     * Removing the limit ends the pause.
     */
    public function test_limit_removed(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        $this->save_setting('sitelimit', '0');

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * A limit changed some other way is noticed by the task.
     */
    public function test_limit_changed_without_the_settings_page(): void {
        set_config('pause', '1', 'local_aiusageguard');
        $this->reach_limit();
        $this->run_task();

        set_config('sitelimit', '100', 'local_aiusageguard');
        $this->run_task();

        $this->assertSame(['courseassist', 'editor'], $this->enabled());
        $this->assertFalse(pause::is_paused());
    }

    /**
     * A placement that was uninstalled during a pause is not named in the report's notice.
     */
    public function test_uninstalled_placement(): void {
        set_config('pausedmonth', '202611', 'local_aiusageguard');
        set_config('pausedplacements', 'editor,madeup', 'local_aiusageguard');

        $this->assertSame(['editor'], pause::get_paused_placements());
    }
}
