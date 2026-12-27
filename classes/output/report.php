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

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_aiusageguard\local\limit;
use local_aiusageguard\local\month;
use local_aiusageguard\local\usage;

/**
 * The monthly report: the site's totals against its limit, and one tab for courses and one for users.
 *
 * The same rows feed the screen and the download, so that the two always match.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report implements renderable, templatable {
    /** @var string The tab that lists courses. */
    public const TAB_COURSES = 'courses';

    /** @var string The tab that lists users. */
    public const TAB_USERS = 'users';

    /** @var int Rows on one page, as in core's own tables. */
    public const PER_PAGE = 30;

    /** @var int[]|null The successful requests of the month by course id, once counted. */
    private ?array $coursetotals = null;

    /**
     * Constructor.
     *
     * @param month $month The month to show.
     * @param string $tab One of the TAB_ constants.
     * @param int $page The page of the tab, starting at 0.
     */
    public function __construct(
        /** @var month The month to show. */
        private readonly month $month,
        /** @var string One of the TAB_ constants. */
        private readonly string $tab,
        /** @var int The page of the tab, starting at 0. */
        private readonly int $page = 0,
    ) {
    }

    /**
     * Returns the address of the report with the month and the tab that are shown.
     *
     * @param array $params Parameters to add or to replace.
     * @return \moodle_url
     */
    public function get_url(array $params = []): \moodle_url {
        return new \moodle_url(
            '/local/aiusageguard/index.php',
            $params + ['month' => $this->month->get_id(), 'tab' => $this->tab]
        );
    }

    /**
     * Returns the headings of the columns of the tab.
     *
     * @return string[] Indexed by the name of the column.
     */
    public function get_columns(): array {
        if ($this->tab === self::TAB_USERS) {
            return [
                'name' => get_string('name', 'local_aiusageguard'),
                'requests' => get_string('requests', 'local_aiusageguard'),
            ];
        }

        $columns = [
            'name' => get_string('course', 'local_aiusageguard'),
            'requests' => get_string('requests', 'local_aiusageguard'),
        ];
        if (limit::get_course_limit() > 0) {
            $columns['limit'] = get_string('limit', 'local_aiusageguard');
            $columns['percentage'] = get_string('percentageused', 'local_aiusageguard');
            $columns['state'] = get_string('state', 'local_aiusageguard');
        }
        return $columns;
    }

    /**
     * Returns how many rows the tab has in all.
     *
     * @return int
     */
    public function count_rows(): int {
        if ($this->tab === self::TAB_USERS) {
            return usage::count_users($this->month);
        }
        return count($this->get_course_totals());
    }

    /**
     * Returns the rows of the page as plain text, most requests first.
     *
     * @return string[][] Each row is indexed like the columns.
     */
    public function get_rows(): array {
        return $this->get_slice($this->page * self::PER_PAGE, self::PER_PAGE);
    }

    /**
     * Returns every row of the tab, as a download needs, most requests first.
     *
     * @return string[][] Each row is indexed like the columns.
     */
    public function get_all_rows(): array {
        return $this->get_slice(0, 0);
    }

    /**
     * Returns some rows of the tab.
     *
     * @param int $limitfrom The first row.
     * @param int $limitnum The number of rows; 0 means all of them.
     * @return string[][]
     */
    private function get_slice(int $limitfrom, int $limitnum): array {
        if ($this->tab === self::TAB_USERS) {
            return $this->get_user_rows(usage::get_user_totals($this->month, $limitfrom, $limitnum));
        }
        return $this->get_course_rows(
            array_slice($this->get_course_totals(), $limitfrom, $limitnum ?: null, true)
        );
    }

    /**
     * Returns the data for the template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $monthname = $this->month->get_name();
        $totals = usage::get_site_totals($this->month);
        $sitelimit = limit::get_site_limit();
        $sitestate = limit::get_state($totals->successful, $sitelimit);

        $data = [
            'monthname' => $monthname,
            'successful' => $totals->successful,
            'failed' => $totals->failed,
            'haslimit' => $sitelimit > 0,
            'sitelimit' => $sitelimit,
            'percentage' => $this->format_percentage($totals->successful, $sitelimit),
            'state' => $sitestate,
            'statetext' => $sitestate === null ? '' : get_string('state:' . $sitestate, 'local_aiusageguard'),
            'isempty' => $totals->successful + $totals->failed === 0,
            'emptytext' => get_string('emptymonth', 'local_aiusageguard', $monthname),
        ];
        if ($data['isempty']) {
            return $data;
        }

        $columns = $this->get_columns();
        $rows = $this->get_cells($columns);

        return $data + [
            'tabs' => $output->tabtree($this->get_tabs(), $this->tab),
            'tablelabel' => get_string('tablelabel', 'local_aiusageguard', [
                'tab' => get_string($this->tab, 'local_aiusageguard'),
                'month' => $monthname,
            ]),
            'nocourselimit' => $this->tab === self::TAB_COURSES && limit::get_course_limit() === 0,
            'headers' => $this->get_headers($columns),
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'norowstext' => get_string('nosuccessfulrequests', 'local_aiusageguard', $monthname),
            'pagingbar' => $output->paging_bar($this->count_rows(), $this->page, self::PER_PAGE, $this->get_url()),
            'download' => $output->download_dataformat_selector(
                get_string('downloadas', 'table'),
                (new \moodle_url('/local/aiusageguard/index.php'))->out(false),
                'dataformat',
                ['month' => $this->month->get_id(), 'tab' => $this->tab]
            ),
        ];
    }

    /**
     * Returns the two tabs.
     *
     * @return \core\output\tabobject[]
     */
    private function get_tabs(): array {
        return array_map(function (string $tab): \core\output\tabobject {
            return new \core\output\tabobject($tab, $this->get_url(['tab' => $tab]), get_string($tab, 'local_aiusageguard'));
        }, [self::TAB_COURSES, self::TAB_USERS]);
    }

    /**
     * Returns the column headings as the template wants them.
     *
     * @param string[] $columns The headings, indexed by the name of the column.
     * @return array[]
     */
    private function get_headers(array $columns): array {
        return array_map(function (string $column, string $heading): array {
            return ['text' => $heading, 'isnumber' => $column !== 'name' && $column !== 'state'];
        }, array_keys($columns), array_values($columns));
    }

    /**
     * Returns the rows of the page as the template wants them.
     *
     * @param string[] $columns The headings, indexed by the name of the column.
     * @return array[]
     */
    private function get_cells(array $columns): array {
        $rows = [];
        foreach ($this->get_rows() as $row) {
            $cells = [];
            foreach (array_keys($columns) as $column) {
                $cells[] = [
                    'text' => $row[$column],
                    'isheader' => $column === 'name',
                    'isnumber' => $column === 'requests' || $column === 'limit' || $column === 'percentage',
                    'state' => $column === 'state' && $row[$column] !== '' ? $row['statecode'] : null,
                ];
            }
            $rows[] = ['cells' => $cells];
        }
        return $rows;
    }

    /**
     * Returns the successful requests of the month by course id, counted once.
     *
     * @return int[]
     */
    private function get_course_totals(): array {
        if ($this->coursetotals === null) {
            $this->coursetotals = usage::get_course_totals($this->month);
        }
        return $this->coursetotals;
    }

    /**
     * Turns totals by course into rows of plain text.
     *
     * @param int[] $totals The number of requests, indexed by course id.
     * @return string[][]
     */
    private function get_course_rows(array $totals): array {
        global $DB;

        $courseids = array_diff(array_keys($totals), [usage::NO_COURSE]);
        $courses = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname') : [];
        $courselimit = limit::get_course_limit();

        $rows = [];
        foreach ($totals as $courseid => $requests) {
            if (isset($courses[$courseid])) {
                $name = format_string(
                    $courses[$courseid]->fullname,
                    true,
                    ['context' => \context_course::instance($courseid), 'escape' => false]
                );
                // The limit for courses applies to a course, not to the line for everything else.
                $limit = $courselimit;
            } else {
                $name = get_string('outsidecourse', 'local_aiusageguard');
                $limit = 0;
            }
            $state = limit::get_state($requests, $limit);
            $rows[] = [
                'name' => $name,
                'requests' => (string) $requests,
                'limit' => $limit > 0 ? (string) $limit : get_string('nolimit', 'local_aiusageguard'),
                'percentage' => $this->format_percentage($requests, $limit),
                'state' => $state === null ? '' : get_string('state:' . $state, 'local_aiusageguard'),
                'statecode' => $state,
            ];
        }
        return $rows;
    }

    /**
     * Turns totals by user into rows of plain text.
     *
     * @param int[] $totals The number of requests, indexed by user id.
     * @return string[][]
     */
    private function get_user_rows(array $totals): array {
        global $DB;

        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $users = $totals ? $DB->get_records_list('user', 'id', array_keys($totals), '', 'id, deleted, ' . $fields) : [];

        $rows = [];
        foreach ($totals as $userid => $requests) {
            // A deleted user is not named. Their requests still count, on a line of their own.
            $known = isset($users[$userid]) && !$users[$userid]->deleted;
            $rows[] = [
                'name' => $known ? fullname($users[$userid]) : get_string('unknownuser', 'local_aiusageguard'),
                'requests' => (string) $requests,
            ];
        }
        return $rows;
    }

    /**
     * Returns the percentage of a limit that is used, as text.
     *
     * @param int $requests The number of successful requests.
     * @param int $limit The limit; 0 means no limit.
     * @return string Empty when there is no limit.
     */
    private function format_percentage(int $requests, int $limit): string {
        $percentage = limit::get_percentage($requests, $limit);
        return $percentage === null ? '' : get_string('percentage', 'local_aiusageguard', $percentage);
    }
}
