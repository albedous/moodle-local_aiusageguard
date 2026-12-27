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
 * Test data for the AI Usage Guard plugin: made-up AI requests.
 *
 * Each request is written as core writes it: one row in the table of its action, then one
 * row in ai_action_register that points to it. The columns differ between versions, so only
 * the columns that the running version has are filled.
 *
 * @package   local_aiusageguard
 * @category  test
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_aiusageguard_generator extends component_generator_base {
    /** @var string[] The actions that core may know, by the name core stores. */
    private const ACTIONS = ['generate_text', 'summarise_text', 'explain_text', 'generate_image'];

    /** @var int How many rows are written in one go by create_requests(). */
    private const BATCH = 2000;

    /** @var array[] The names of the columns of each table that was looked at, indexed by table. */
    private array $columns = [];

    /** @var string[]|null The actions that the running version stores, once looked up. */
    private ?array $actionnames = null;

    /**
     * Forgets what was learnt about the tables.
     */
    public function reset() {
        $this->columns = [];
        $this->actionnames = null;
        parent::reset();
    }

    /**
     * Returns the actions that the running version stores.
     *
     * @return string[] For example generate_text.
     */
    public function get_action_names(): array {
        global $DB;

        if ($this->actionnames === null) {
            $manager = $DB->get_manager();
            $this->actionnames = array_values(array_filter(self::ACTIONS, function (string $name) use ($manager): bool {
                return $manager->table_exists('ai_action_' . $name);
            }));
        }
        return $this->actionnames;
    }

    /**
     * Writes one made-up request.
     *
     * @param array|stdClass|null $record Any of: actionname, success, userid, contextid, provider,
     *      errorcode, errormessage, timecreated, timecompleted, model.
     * @return stdClass The row of ai_action_register.
     */
    public function create_request($record = null): stdClass {
        global $DB;

        $record = $this->prepare_request((array) $record);
        $record->actionid = $DB->insert_record(
            'ai_action_' . $record->actionname,
            $this->prepare_detail($record)
        );
        $record->id = $DB->insert_record('ai_action_register', $this->keep_columns('ai_action_register', $record));
        return $record;
    }

    /**
     * Writes many made-up requests quickly.
     *
     * Nothing else may write AI requests while this runs: the rows of the action tables are
     * written first, and their ids are read back in the order they were written.
     *
     * @param iterable $records Each one as for create_request().
     * @return int How many requests were written.
     */
    public function create_requests(iterable $records): int {
        $written = 0;
        $batch = [];
        foreach ($records as $record) {
            $batch[] = $this->prepare_request((array) $record);
            if (count($batch) >= self::BATCH) {
                $written += $this->write_batch($batch);
                $batch = [];
            }
        }
        return $written + $this->write_batch($batch);
    }

    /**
     * Writes one batch of prepared requests.
     *
     * @param stdClass[] $batch Prepared requests.
     * @return int How many requests were written.
     */
    private function write_batch(array $batch): int {
        global $DB;

        $byaction = [];
        foreach ($batch as $record) {
            $byaction[$record->actionname][] = $record;
        }

        foreach ($byaction as $actionname => $records) {
            $table = 'ai_action_' . $actionname;
            $last = (int) $DB->get_field_sql("SELECT MAX(id) FROM {" . $table . "}");
            $DB->insert_records($table, array_map([$this, 'prepare_detail'], $records));
            $ids = $DB->get_fieldset_sql("SELECT id FROM {" . $table . "} WHERE id > ? ORDER BY id", [$last]);
            if (count($ids) !== count($records)) {
                throw new coding_exception('Something else wrote to ' . $table . ' while made-up requests were written.');
            }
            foreach ($records as $index => $record) {
                $record->actionid = (int) $ids[$index];
            }
        }

        $DB->insert_records('ai_action_register', array_map(function (stdClass $record): stdClass {
            return $this->keep_columns('ai_action_register', $record);
        }, $batch));
        return count($batch);
    }

    /**
     * Fills in what a request needs, as core would.
     *
     * @param array $record What the caller gave.
     * @return stdClass
     */
    private function prepare_request(array $record): stdClass {
        global $USER;

        $actions = $this->get_action_names();
        $record += [
            'actionname' => $actions[0],
            'success' => 1,
            'userid' => empty($USER->id) ? get_admin()->id : $USER->id,
            'contextid' => context_system::instance()->id,
            'provider' => 'aiprovider_openai',
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ];
        if (!in_array($record['actionname'], $actions, true)) {
            throw new coding_exception('This version does not store the action ' . $record['actionname'] . '.');
        }

        $record['success'] = empty($record['success']) ? 0 : 1;
        $record['timecreated'] = (int) $record['timecreated'];
        $record += ['timecompleted' => $record['timecreated'] + 2] + $this->get_outcome((bool) $record['success']);
        if ($this->has_column('ai_action_register', 'courseid') && !isset($record['courseid'])) {
            // From 5.3: the course that core finds for the context, or -1.
            $record['courseid'] = \core_ai\manager::resolve_courseid((int) $record['contextid']);
        }
        return (object) $record;
    }

    /**
     * Returns what core stores with a request that succeeded, or with one that failed.
     *
     * @param bool $success Whether it succeeded.
     * @return array
     */
    private function get_outcome(bool $success): array {
        // From 5.1 there is a model, and from 5.3 the token counts are in ai_action_register.
        if ($success) {
            return [
                'errorcode' => null,
                'errormessage' => null,
                'model' => 'made-up-model',
                'prompttokens' => 11,
                'completiontokens' => 22,
            ];
        }
        return [
            // Core stores code 429 for a rate-limited request.
            'errorcode' => 500,
            'errormessage' => 'Made-up error',
            'model' => null,
            'prompttokens' => null,
            'completiontokens' => null,
        ];
    }

    /**
     * Returns the row for the table of the action of a request.
     *
     * @param stdClass $record A prepared request.
     * @return stdClass
     */
    private function prepare_detail(stdClass $record): stdClass {
        $detail = $record->actionname === 'generate_image'
            ? $this->get_image_detail((bool) $record->success)
            : $this->get_text_detail((bool) $record->success);
        return $this->keep_columns('ai_action_' . $record->actionname, (object) $detail);
    }

    /**
     * Returns the details of a made-up image request.
     *
     * @param bool $success Whether it succeeded.
     * @return array
     */
    private function get_image_detail(bool $success): array {
        return [
            'prompt' => 'Made-up prompt',
            'numberimages' => 1,
            'quality' => 'standard',
            'aspectratio' => 'square',
            'style' => 'vivid',
            'sourceurl' => $success ? 'https://example.com/made-up.png' : null,
            'revisedprompt' => $success ? 'Made-up revised prompt' : null,
        ];
    }

    /**
     * Returns the details of a made-up request that answers with text.
     *
     * @param bool $success Whether it succeeded.
     * @return array
     */
    private function get_text_detail(bool $success): array {
        // Until 5.2 the token counts are here.
        $answer = [
            'responseid' => 'made-up-response',
            'fingerprint' => 'made-up-fingerprint',
            'generatedcontent' => 'Made-up answer',
            'finishreason' => 'stop',
            'prompttokens' => 11,
            'completiontoken' => 22,
        ];
        return ['prompt' => 'Made-up prompt'] + ($success ? $answer : array_fill_keys(array_keys($answer), null));
    }

    /**
     * Returns a copy of a row with only the columns that the table has in the running version.
     *
     * @param string $table The table, without prefix.
     * @param stdClass $row The row.
     * @return stdClass
     */
    private function keep_columns(string $table, stdClass $row): stdClass {
        $this->has_column($table, 'id');
        $row = (array) $row;
        $kept = [];
        // Always in the order of the table, so that many rows can be written in one go.
        foreach (array_keys($this->columns[$table]) as $column) {
            if (array_key_exists($column, $row)) {
                $kept[$column] = $row[$column];
            }
        }
        return (object) $kept;
    }

    /**
     * Says whether a table has a column in the running version.
     *
     * @param string $table The table, without prefix.
     * @param string $column The column.
     * @return bool
     */
    private function has_column(string $table, string $column): bool {
        global $DB;

        if (!isset($this->columns[$table])) {
            $this->columns[$table] = array_fill_keys(array_keys($DB->get_columns($table)), true);
            unset($this->columns[$table]['id']);
        }
        return $column === 'id' || isset($this->columns[$table][$column]);
    }
}
