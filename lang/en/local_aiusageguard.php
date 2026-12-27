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
 * English strings for the AI Usage Guard plugin.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aiusageguard:receivealerts'] = 'Receive AI usage limit alerts';
$string['aiusageguard:viewreport'] = 'View the monthly AI usage report';
$string['alertlimit'] = 'Monthly limit: {$a}';
$string['alertmonth'] = 'Month: {$a}';
$string['alertpause'] = 'AI Usage Guard is set to pause AI when the site reaches this limit.';
$string['alertreport'] = 'Report: {$a}';
$string['alertrequests'] = 'Successful requests: {$a}';
$string['alertscope'] = 'Scope: {$a}';
$string['alertsubject:close'] = 'Close to the AI limit. {$a}';
$string['alertsubject:reached'] = 'AI limit reached. {$a}';
$string['course'] = 'Course';
$string['coursealerts'] = 'Send course alerts to people in the course';
$string['coursealerts_desc'] = 'Also send the alert about a course to people who have the capability to receive AI usage limit alerts in that course. Site administrators, and people who have the capability for the whole site, get it either way.';
$string['courselimit'] = 'Monthly limit for each course';
$string['courselimit_desc'] = 'A whole number of successful AI requests in a calendar month. The same limit applies to every course. 0 means no limit. A level that is passed after the month\'s last hourly check gets no alert.';
$string['courses'] = 'Courses';
$string['emptymonth'] = 'No AI requests were made in {$a}.';
$string['eventaipaused'] = 'AI paused';
$string['eventaipaused_desc'] = 'AI Usage Guard turned off these AI placements because the limit for the month {$a->month} was reached: {$a->placements}.';
$string['eventairesumed'] = 'AI resumed';
$string['eventairesumed_desc'] = 'These AI placements, which AI Usage Guard had turned off, are on again: {$a->placements}. Reason: {$a->reason}';
$string['failedattempts'] = 'Failed attempts';
$string['limit'] = 'Limit';
$string['messageprovider:alert'] = 'AI usage limit alerts';
$string['month'] = 'Month';
$string['name'] = 'Name';
$string['nocourselimit'] = 'No limit is set for courses.';
$string['nolimit'] = 'No limit';
$string['nosuccessfulrequests'] = 'No successful AI requests were made in {$a}.';
$string['outsidecourse'] = 'Outside a course or deleted';
$string['pause'] = 'Pause AI when the site limit is reached';
$string['pause_desc'] = 'When the site reaches its monthly limit, turn off the AI placements that are on. They are turned on again at the start of the next month, or as soon as the limit for the site is removed or raised above the month\'s requests; after that, reaching the limit pauses again. A placement that you turn on by hand during a pause leaves the others off. From Moodle™ 5.1, the AI choices of activities are kept: what an activity loses while placements are off is put back. The check runs once an hour, so use can go past the limit before the pause. Plugins that call AI directly, without a placement, are not stopped.';
$string['pausednotice'] = 'AI is paused. The monthly limit for the site was reached, and AI Usage Guard turned off these AI placements: {$a}. It turns them on again at the start of the next month, or when the limit for the site is removed or raised above the requests of this month.';
$string['percentage'] = '{$a}%';
$string['percentageused'] = 'Percentage used';
$string['pluginname'] = 'AI Usage Guard';
$string['privacy:metadata'] = 'The AI Usage Guard plugin does not store any personal data.';
$string['reportname'] = 'Monthly AI usage';
$string['requests'] = 'Requests';
$string['resumed'] = 'The AI placements are on again. AI Usage Guard will not pause again this month.';
$string['resumenow'] = 'Resume now';
$string['resumereason:byhand'] = 'they were turned on by hand.';
$string['resumereason:limit'] = 'the limit for the site was removed or raised above the requests of the month.';
$string['resumereason:newmonth'] = 'a new month began.';
$string['resumereason:resumenow'] = '"Resume now" was pressed.';
$string['resumereason:settingoff'] = 'the setting to pause was turned off.';
$string['resumereason:uninstall'] = 'the plugin is being uninstalled.';
$string['scope:course'] = 'Course: {$a}';
$string['scope:site'] = 'Whole site';
$string['sitelimit'] = 'Monthly limit for the site';
$string['sitelimit_desc'] = 'A whole number of successful AI requests in a calendar month, for the whole site. 0 means no limit. A level that is passed after the month\'s last hourly check gets no alert.';
$string['state'] = 'State';
$string['state:close'] = 'Close to the limit';
$string['state:reached'] = 'Limit reached';
$string['state:within'] = 'Within the limit';
$string['successfulrequests'] = 'Successful requests';
$string['tablelabel'] = '{$a->tab}, {$a->month}';
$string['taskchecklimits'] = 'Check AI usage against the monthly limits';
$string['unknownuser'] = 'User who no longer exists';
$string['users'] = 'Users';
