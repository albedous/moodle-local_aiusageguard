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

/**
 * Counts the requests that core's AI subsystem has recorded.
 *
 * This is the only place that reads core's AI tables. Nothing is copied: every total
 * is counted from the table ai_action_register when it is asked for.
 *
 * Core writes one row for each attempt by a provider. A successful request is one row
 * with success = 1. A failed attempt, a rate-limited one included, is one row with
 * success = 0, so a request that fails with one provider and succeeds with the next
 * leaves one failed row and one successful row.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage {
    /** @var int The course id that stands for "outside a course or deleted". */
    public const NO_COURSE = 0;

    /** @var int How many ids go into one query at most. */
    private const CHUNK = 1000;

    /**
     * Returns the month of the oldest recorded request.
     *
     * @return month|null Null when no request has been recorded.
     */
    public static function get_first_month(): ?month {
        global $DB;

        $first = $DB->get_field_sql('SELECT MIN(timecreated) FROM {ai_action_register}');
        if ($first === null || $first === false) {
            return null;
        }
        return month::from_timestamp((int) $first);
    }

    /**
     * Returns the totals of a month for the whole site.
     *
     * @param month $month The month.
     * @return \stdClass With the whole numbers "successful" and "failed".
     */
    public static function get_site_totals(month $month): \stdClass {
        global $DB;

        $sql = "SELECT success, COUNT(1) AS requests
                  FROM {ai_action_register}
                 WHERE timecreated >= :monthstart AND timecreated < :monthend
              GROUP BY success";
        $totals = (object) ['successful' => 0, 'failed' => 0];
        foreach ($DB->get_records_sql($sql, self::get_month_params($month)) as $row) {
            if ((int) $row->success === 1) {
                $totals->successful += (int) $row->requests;
            } else {
                $totals->failed += (int) $row->requests;
            }
        }
        return $totals;
    }

    /**
     * Returns the successful requests of a month for each course, most requests first.
     *
     * The requests are grouped by context in the database and the course of each context is
     * found here, the same way in every version. Requests on the front page, outside courses
     * or in deleted courses are added up under the key NO_COURSE.
     *
     * @param month $month The month.
     * @return int[] The number of requests, indexed by course id. Courses without a request are left out.
     */
    public static function get_course_totals(month $month): array {
        global $DB;

        $sql = "SELECT contextid, COUNT(1) AS requests
                  FROM {ai_action_register}
                 WHERE success = 1 AND timecreated >= :monthstart AND timecreated < :monthend
              GROUP BY contextid";
        $bycontext = array_map('intval', $DB->get_records_sql_menu($sql, self::get_month_params($month)));
        if (!$bycontext) {
            return [];
        }

        $courseids = self::get_courses_of_contexts(array_keys($bycontext));
        $totals = [];
        foreach ($bycontext as $contextid => $requests) {
            $courseid = $courseids[$contextid] ?? self::NO_COURSE;
            $totals[$courseid] = ($totals[$courseid] ?? 0) + $requests;
        }

        // Most requests first; courses with the same number keep the order of their ids.
        uksort($totals, function (int $a, int $b) use ($totals): int {
            return [$totals[$b], $a] <=> [$totals[$a], $b];
        });
        return $totals;
    }

    /**
     * Returns the successful requests of a month for each user, most requests first.
     *
     * @param month $month The month.
     * @param int $limitfrom How many users to skip.
     * @param int $limitnum How many users to return; 0 means all of them.
     * @return int[] The number of requests, indexed by user id.
     */
    public static function get_user_totals(month $month, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;

        $sql = "SELECT userid, COUNT(1) AS requests
                  FROM {ai_action_register}
                 WHERE success = 1 AND timecreated >= :monthstart AND timecreated < :monthend
              GROUP BY userid
              ORDER BY requests DESC, userid ASC";
        return array_map('intval', $DB->get_records_sql_menu($sql, self::get_month_params($month), $limitfrom, $limitnum));
    }

    /**
     * Returns how many users made at least one successful request in a month.
     *
     * @param month $month The month.
     * @return int
     */
    public static function count_users(month $month): int {
        global $DB;

        $sql = "SELECT COUNT(DISTINCT userid)
                  FROM {ai_action_register}
                 WHERE success = 1 AND timecreated >= :monthstart AND timecreated < :monthend";
        return (int) $DB->count_records_sql($sql, self::get_month_params($month));
    }

    /**
     * Returns the two moments that a month lies between, as query parameters.
     *
     * @param month $month The month.
     * @return int[]
     */
    private static function get_month_params(month $month): array {
        return ['monthstart' => $month->get_start(), 'monthend' => $month->get_end()];
    }

    /**
     * Returns a context and the contexts it lies inside, the nearest one first.
     *
     * @param \stdClass $context A row of the table context, with id and path.
     * @return int[] Context ids. Only the context itself if its path was not built yet.
     */
    private static function get_path(\stdClass $context): array {
        $path = array_reverse(array_map('intval', explode('/', trim((string) $context->path, '/'))));
        return (int) $path[0] === (int) $context->id ? $path : [(int) $context->id];
    }

    /**
     * Finds the course that each context belongs to.
     *
     * A context belongs to a course when it is a course context or lies inside one, as an
     * activity or a block in a course does. The front page does not count as a course. A context
     * that no longer exists, because its course or activity was deleted, belongs to no course.
     *
     * @param int[] $contextids Context ids.
     * @return int[] Course ids indexed by context id. Contexts that belong to no course are left out.
     */
    private static function get_courses_of_contexts(array $contextids): array {
        global $DB;

        // The contexts that still exist.
        $contexts = [];
        foreach (array_chunk($contextids, self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $contexts += $DB->get_records_select('context', "id $insql", $params, '', 'id, contextlevel, instanceid, path');
        }

        // The contexts that each of them lies inside, the nearest one first, itself included.
        $paths = [];
        $coursecontexts = [];
        $parents = [];
        foreach ($contexts as $context) {
            $path = self::get_path($context);
            $paths[$context->id] = $path;
            if ((int) $context->contextlevel === CONTEXT_COURSE) {
                $coursecontexts[$context->id] = (int) $context->instanceid;
            } else {
                $parents += array_fill_keys(array_slice($path, 1), true);
            }
        }

        // Which of those are course contexts.
        $unknown = array_keys(array_diff_key($parents, $contexts));
        foreach (array_chunk($unknown, self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $params[] = CONTEXT_COURSE;
            $found = $DB->get_records_select_menu('context', "id $insql AND contextlevel = ?", $params, '', 'id, instanceid');
            $coursecontexts += array_map('intval', $found);
        }

        // The nearest course context decides, as it does in core.
        $courseids = [];
        foreach ($paths as $contextid => $path) {
            foreach ($path as $ancestorid) {
                if (isset($coursecontexts[$ancestorid])) {
                    $courseids[$contextid] = $coursecontexts[$ancestorid];
                    break;
                }
            }
        }

        // Leave out the front page, and any course that no longer exists.
        $existing = [];
        foreach (array_chunk(array_values(array_unique($courseids)), self::CHUNK) as $chunk) {
            $existing += $DB->get_records_list('course', 'id', $chunk, '', 'id');
        }
        unset($existing[SITEID]);
        return array_filter($courseids, function (int $courseid) use ($existing): bool {
            return isset($existing[$courseid]);
        });
    }
}
