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
 * The monthly report of the AI Usage Guard plugin.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiusageguard\local\month;
use local_aiusageguard\local\pause;
use local_aiusageguard\local\usage;
use local_aiusageguard\output\report;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$PAGE->set_url(new moodle_url('/local/aiusageguard/index.php'));
require_login(null, false);
$context = context_system::instance();
$PAGE->set_context($context);
require_capability('local/aiusageguard:viewreport', $context);

$monthid = optional_param('month', 0, PARAM_INT);
$tab = optional_param('tab', report::TAB_COURSES, PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

// The button "Resume now" ends a pause. It changes the site's settings, so it needs the right to do that.
if ($action === 'resume') {
    require_sesskey();
    require_capability('moodle/site:config', $context);
    pause::resume_now();
    redirect(
        new moodle_url('/local/aiusageguard/index.php'),
        get_string('resumed', 'local_aiusageguard'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The months to choose from: the first one that has data up to the present one.
$current = month::current();
$first = usage::get_first_month();
if ($first === null || $first->get_id() > $current->get_id()) {
    $first = $current;
}
$months = [];
foreach (month::list_between($first, $current) as $choice) {
    $months[$choice->get_id()] = $choice;
}
$month = $months[$monthid] ?? $current;

if ($tab !== report::TAB_USERS) {
    $tab = report::TAB_COURSES;
}
$report = new report($month, $tab, max(0, $page));

admin_externalpage_setup('local_aiusageguard_report', '', null, $report->get_url());

// The download of the tab that is shown, with every row.
if ($dataformat !== '') {
    $columns = $report->get_columns();
    \core\dataformat::download_data(
        'ai-usage-' . $tab . '-' . $month->get_id(),
        $dataformat,
        $columns,
        $report->get_all_rows(),
        function (array $row) use ($columns): array {
            return array_values(array_intersect_key($row, $columns));
        }
    );
    die();
}

// The select itself carries the month, so the address it submits to must not.
$selecturl = $report->get_url();
$selecturl->remove_params('month');
$select = new \core\output\single_select(
    $selecturl,
    'month',
    array_map(function (month $choice): string {
        return $choice->get_name();
    }, $months),
    $month->get_id(),
    null
);
$select->set_label(get_string('month', 'local_aiusageguard'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reportname', 'local_aiusageguard'));

// The notice stays for as long as placements are off because of the plugin, whatever month is shown.
$placements = pause::is_paused() ? pause::get_paused_placements() : [];
if ($placements) {
    $placements = array_map(function (string $name): string {
        return get_string('pluginname', 'aiplacement_' . $name);
    }, $placements);
    $notice = $OUTPUT->notification(
        get_string('pausednotice', 'local_aiusageguard', implode(', ', $placements)),
        \core\output\notification::NOTIFY_WARNING,
        false
    );
    if (has_capability('moodle/site:config', $context)) {
        $notice .= $OUTPUT->single_button(
            new moodle_url('/local/aiusageguard/index.php', ['action' => 'resume']),
            get_string('resumenow', 'local_aiusageguard'),
            'post'
        );
    }
    // A block of its own, so that the button does not sit on the line of the choice of month.
    echo html_writer::div($notice, 'local_aiusageguard-paused');
}

echo $OUTPUT->render($select);
echo $OUTPUT->render_from_template('local_aiusageguard/report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();
