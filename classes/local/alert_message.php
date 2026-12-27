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
 * The message of one alert: what it says to each person who gets it.
 *
 * It names no user. The link to the report is only for people who can open the report.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class alert_message {
    /** @var \stdClass|null The course the alert is about; null for the site. */
    private readonly ?\stdClass $course;

    /**
     * Constructor.
     *
     * @param month $month The present month.
     * @param int $courseid The course, or 0 for the site.
     * @param int $threshold The level that was passed.
     * @param int $requests The successful requests of the month.
     * @param int $limit The limit.
     */
    public function __construct(
        /** @var month The present month. */
        private readonly month $month,
        int $courseid,
        /** @var int The level that was passed. */
        private readonly int $threshold,
        /** @var int The successful requests of the month. */
        private readonly int $requests,
        /** @var int The limit. */
        private readonly int $limit,
    ) {
        global $DB;

        $this->course = $courseid ? $DB->get_record('course', ['id' => $courseid], 'id, fullname', MUST_EXIST) : null;
    }

    /**
     * Returns the message for one person, in that person's language.
     *
     * @param \stdClass $user Who gets it.
     * @return \core\message\message
     */
    public function build_for(\stdClass $user): \core\message\message {
        $previouslanguage = force_current_language($user->lang);

        $scope = $this->get_scope();
        $lines = $this->get_lines($scope);
        $subject = $this->threshold === limit::REACHED ? 'alertsubject:reached' : 'alertsubject:close';

        $message = new \core\message\message();
        $message->component = 'local_aiusageguard';
        $message->name = 'alert';
        $message->courseid = $this->course->id ?? SITEID;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->notification = 1;
        $message->subject = get_string($subject, 'local_aiusageguard', $scope);
        $message->smallmessage = $message->subject;
        $message->fullmessage = implode("\n", $lines);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = \html_writer::tag('p', implode('<br>', array_map('s', $lines)));
        if (has_capability('local/aiusageguard:viewreport', \context_system::instance(), $user)) {
            $this->add_link($message);
        }

        force_current_language($previouslanguage);
        return $message;
    }

    /**
     * Returns the name of the site or of the course.
     *
     * @return string
     */
    private function get_scope(): string {
        if (!$this->course) {
            return get_string('scope:site', 'local_aiusageguard');
        }
        return get_string('scope:course', 'local_aiusageguard', format_string(
            $this->course->fullname,
            true,
            ['context' => \context_course::instance($this->course->id), 'escape' => false]
        ));
    }

    /**
     * Returns the lines of the text.
     *
     * @param string $scope The name of the site or of the course.
     * @return string[]
     */
    private function get_lines(string $scope): array {
        $lines = [
            get_string('alertscope', 'local_aiusageguard', $scope),
            get_string('alertmonth', 'local_aiusageguard', $this->month->get_name()),
            get_string('alertrequests', 'local_aiusageguard', $this->requests),
            get_string('alertlimit', 'local_aiusageguard', $this->limit),
        ];
        // The site's alert at the limit says that AI will be paused, unless this month is spared.
        if (
            !$this->course && $this->threshold === limit::REACHED && pause::is_wanted()
            && (int) get_config('local_aiusageguard', 'nopausemonth') !== $this->month->get_id()
        ) {
            $lines[] = get_string('alertpause', 'local_aiusageguard');
        }
        return $lines;
    }

    /**
     * Adds the link to the report, to the text and to the message itself.
     *
     * @param \core\message\message $message The message.
     */
    private function add_link(\core\message\message $message): void {
        $url = new \moodle_url('/local/aiusageguard/index.php', ['month' => $this->month->get_id()]);
        $name = get_string('reportname', 'local_aiusageguard');

        $message->fullmessage .= "\n\n" . get_string('alertreport', 'local_aiusageguard', $url->out(false));
        $message->fullmessagehtml .= \html_writer::tag('p', \html_writer::link($url, $name));
        $message->contexturl = $url->out(false);
        $message->contexturlname = $name;
    }
}
