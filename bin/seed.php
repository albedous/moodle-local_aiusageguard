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

/**
 * Fills the local test site with made-up AI requests. Run it with "bin/dev seed".
 *
 * It is a tool for development: it is not part of the released plugin, and it refuses
 * to run on a site that is not the local test site.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

use local_aiusageguard\local\month;
use local_aiusageguard\local\usage;

[$options, $unrecognised] = cli_get_params(['rows' => 3000, 'help' => false], ['h' => 'help']);

if ($options['help'] || $unrecognised) {
    cli_writeln('Fills the local test site with made-up AI requests.

Options:
  --rows=N    How many requests to write. 3000 if not given.
  -h, --help  Show this help.');
    exit($unrecognised ? 1 : 0);
}

// Made-up rows in core's tables are for the local test site only.
if (parse_url($CFG->wwwroot, PHP_URL_HOST) !== 'localhost') {
    cli_error('This site is not the local test site, so nothing was written.');
}
$rows = (int) $options['rows'];
if ($rows < 1 || $rows > 5000000) {
    cli_error('Give a number of rows from 1 to 5000000, for example: --rows=3000');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
/** @var local_aiusageguard_generator $requests */
$requests = $generator->get_plugin_generator('local_aiusageguard');

// The same made-up requests on every run and on every site.
mt_srand(20261226);

// Six courses with one page each, and twelve users. They are made once and used again.
$contexts = [];
for ($i = 1; $i <= 6; $i++) {
    $shortname = 'aiug-course-' . $i;
    $course = $DB->get_record('course', ['shortname' => $shortname]);
    if (!$course) {
        $course = $generator->create_course(['shortname' => $shortname, 'fullname' => 'Made-up course ' . $i]);
        $generator->create_module('page', ['course' => $course->id, 'name' => 'Made-up page ' . $i]);
    }
    $contexts[] = ['id' => context_course::instance($course->id)->id, 'courseid' => $course->id, 'weight' => 14 - 2 * $i];
    foreach (get_fast_modinfo($course)->get_cms() as $cm) {
        $contexts[] = ['id' => context_module::instance($cm->id)->id, 'courseid' => $course->id, 'weight' => 7 - $i];
    }
}
$userids = [];
for ($i = 1; $i <= 12; $i++) {
    $username = sprintf('aiuguser%02d', $i);
    $user = $DB->get_record('user', ['username' => $username]);
    if (!$user) {
        $user = $generator->create_user([
            'username' => $username,
            'firstname' => 'Made-up',
            'lastname' => sprintf('User %02d', $i),
            'email' => $username . '@example.com',
        ]);
    }
    $userids[] = $user->id;
}

// Places that are not a course: the front page, the site, a user's own space.
$contexts[] = ['id' => context_course::instance(SITEID)->id, 'courseid' => SITEID, 'weight' => 3];
$contexts[] = ['id' => context_system::instance()->id, 'courseid' => -1, 'weight' => 3];
$contexts[] = ['id' => context_user::instance($userids[0])->id, 'courseid' => -1, 'weight' => 2];

// A course that is deleted once its requests are written.
$doomed = $generator->create_course(['shortname' => 'aiug-deleted-' . time(), 'fullname' => 'Made-up deleted course']);
$contexts[] = ['id' => context_course::instance($doomed->id)->id, 'courseid' => $doomed->id, 'weight' => 4];

$pool = [];
foreach ($contexts as $context) {
    $pool = array_merge($pool, array_fill(0, $context['weight'], $context));
}

// The present month up to now, and the two months before it.
$now = \core\di::get(\core\clock::class)->time();
$current = month::current();
$previous = month::from_timestamp($current->get_start() - 1);
$beforethat = month::from_timestamp($previous->get_start() - 1);
$periods = [
    ['from' => $current->get_start(), 'to' => $now, 'weight' => 5],
    ['from' => $previous->get_start(), 'to' => $previous->get_end() - 1, 'weight' => 3],
    ['from' => $beforethat->get_start(), 'to' => $beforethat->get_end() - 1, 'weight' => 2],
];
$periodpool = [];
foreach ($periods as $period) {
    $periodpool = array_merge($periodpool, array_fill(0, $period['weight'], $period));
}

$actions = $requests->get_action_names();

// Makes the requests one by one, so that a million of them need little memory.
$makerequests = function () use ($rows, $pool, $periodpool, $userids, $actions, $current, $previous): Generator {
    // Two requests on each side of the change of month, to show where a month ends.
    $edges = [$previous->get_end() - 1, $current->get_start()];

    for ($i = 0; $i < $rows; $i++) {
        $context = $pool[mt_rand(0, count($pool) - 1)];
        $period = $periodpool[mt_rand(0, count($periodpool) - 1)];
        $outcome = mt_rand(1, 100);
        $record = [
            'actionname' => $actions[mt_rand(0, count($actions) - 1)],
            // The users are not equally busy.
            'userid' => $userids[min(mt_rand(0, count($userids) - 1), mt_rand(0, count($userids) - 1))],
            'contextid' => $context['id'],
            'courseid' => $context['courseid'],
            'timecreated' => $edges[$i] ?? mt_rand($period['from'], $period['to']),
            // Nine in ten succeed; of the others, some are rate-limited.
            'success' => $outcome <= 90 ? 1 : 0,
            'errorcode' => $outcome <= 90 ? null : ($outcome <= 93 ? 429 : 500),
            'errormessage' => $outcome <= 90 ? null : ($outcome <= 93 ? 'Made-up rate limit' : 'Made-up error'),
        ];
        yield $record;
    }
};

cli_writeln("Writing $rows made-up requests...");
$started = microtime(true);
$written = $requests->create_requests($makerequests());
cli_writeln(sprintf('%d requests written in %.1f seconds.', $written, microtime(true) - $started));

// For this run only, and without saving it, the recycle bin is off: the made-up course needs no backup.
$CFG->forced_plugin_settings['tool_recyclebin']['categorybinenable'] = 0;
if (!delete_course($doomed, false)) {
    cli_error('The made-up course that was to be deleted is still there.');
}
cli_writeln('The made-up deleted course is deleted.');

// What the plugin now counts, and how long counting takes.
cli_writeln('');
cli_writeln(sprintf('%d requests are recorded on this site in all.', $DB->count_records('ai_action_register')));
foreach ([$current, $previous, $beforethat] as $month) {
    $started = microtime(true);
    $totals = usage::get_site_totals($month);
    $sitetime = microtime(true) - $started;

    $started = microtime(true);
    $courses = usage::get_course_totals($month);
    $coursetime = microtime(true) - $started;

    $started = microtime(true);
    $users = usage::count_users($month);
    usage::get_user_totals($month, 0, 30);
    $usertime = microtime(true) - $started;

    cli_writeln(sprintf(
        '%s (%d to %d): %d successful, %d failed, %d lines of courses, %d users.',
        $month->get_name(),
        $month->get_start(),
        $month->get_end(),
        $totals->successful,
        $totals->failed,
        count($courses),
        $users
    ));
    cli_writeln(sprintf(
        '    Counting took %.3f s for the site, %.3f s for the courses, %.3f s for the users.',
        $sitetime,
        $coursetime,
        $usertime
    ));
}
$started = microtime(true);
usage::get_first_month();
cli_writeln(sprintf('Finding the first month took %.3f s.', microtime(true) - $started));
