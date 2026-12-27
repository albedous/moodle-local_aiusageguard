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
 * Behat data generator for the AI Usage Guard plugin.
 *
 * It makes this step work:
 *
 *   Given the following "local_aiusageguard > requests" exist:
 *     | user     | course | success | timecreated                  | count |
 *     | student1 | C1     | 1       | ##first day of last month##  | 3     |
 *
 * Every column is optional. Without a course, the request is made outside courses.
 *
 * @package   local_aiusageguard
 * @category  test
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_aiusageguard_generator extends behat_generator_base {
    /**
     * Returns what this generator can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'requests' => [
                'singular' => 'request',
                'datagenerator' => 'request',
                'required' => [],
            ],
        ];
    }

    /**
     * Writes the requests of one row of the table.
     *
     * @param array $data The row. An empty cell is the same as a missing column.
     */
    protected function process_request(array $data): void {
        $data = array_filter($data, function ($value): bool {
            return $value !== '';
        });

        $count = (int) ($data['count'] ?? 1);
        unset($data['count']);

        if (isset($data['user'])) {
            $data['userid'] = $this->get_user_id($data['user']);
            unset($data['user']);
        }
        if (isset($data['course'])) {
            $data['contextid'] = context_course::instance($this->get_course_id($data['course']))->id;
            unset($data['course']);
        }

        for ($i = 0; $i < $count; $i++) {
            $this->componentdatagenerator->create_request($data);
        }
    }
}
