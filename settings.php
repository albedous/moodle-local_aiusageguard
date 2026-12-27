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
 * Settings and the link to the report of the AI Usage Guard plugin.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // The limits, with the site's other AI settings. Every supported version has this category.
    $settings = new admin_settingpage('local_aiusageguard', new lang_string('pluginname', 'local_aiusageguard'));

    // A whole number without a sign: 0, or 1 to 999999999.
    $wholenumber = '/^(0|[1-9][0-9]{0,8})$/';

    $sitelimit = new admin_setting_configtext(
        'local_aiusageguard/sitelimit',
        new lang_string('sitelimit', 'local_aiusageguard'),
        new lang_string('sitelimit_desc', 'local_aiusageguard'),
        '0',
        $wholenumber,
        10
    );
    // Removing the limit, or raising it above the month's requests, ends a pause at once.
    $sitelimit->set_updatedcallback('\local_aiusageguard\local\pause::limit_changed');
    $settings->add($sitelimit);

    $settings->add(new admin_setting_configtext(
        'local_aiusageguard/courselimit',
        new lang_string('courselimit', 'local_aiusageguard'),
        new lang_string('courselimit_desc', 'local_aiusageguard'),
        '0',
        $wholenumber,
        10
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiusageguard/coursealerts',
        new lang_string('coursealerts', 'local_aiusageguard'),
        new lang_string('coursealerts_desc', 'local_aiusageguard'),
        0
    ));

    $pause = new admin_setting_configcheckbox(
        'local_aiusageguard/pause',
        new lang_string('pause', 'local_aiusageguard'),
        new lang_string('pause_desc', 'local_aiusageguard'),
        0
    );
    // Turning the setting off ends a pause at once.
    $pause->set_updatedcallback('\local_aiusageguard\local\pause::setting_changed');
    $settings->add($pause);

    $ADMIN->add('ai', $settings);
}

// The report, beside core's AI reports where the version has them (from 5.1), otherwise with the other reports.
$ADMIN->add(
    $ADMIN->locate('aireports') ? 'aireports' : 'reports',
    new admin_externalpage(
        'local_aiusageguard_report',
        new lang_string('reportname', 'local_aiusageguard'),
        new moodle_url('/local/aiusageguard/index.php'),
        'local/aiusageguard:viewreport'
    )
);
