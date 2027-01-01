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

namespace local_docmender\task;

use local_docmender\local\inventory;

/**
 * Checks the files of one course soon, because somebody has opened its page.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_course extends \core\task\adhoc_task {
    /** @var int Seconds for one run. The rest is left to a new task. */
    private const SECONDS = 300;

    /**
     * Asks for the check of a course. Asking twice makes one task.
     *
     * @param int $courseid The course.
     * @param int $userid The person, whose rights decide about the files.
     */
    public static function queue(int $courseid, int $userid): void {
        $task = new self();
        $task->set_component('local_docmender');
        $task->set_custom_data(['courseid' => $courseid]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $course = $DB->get_record('course', ['id' => (int) $this->get_custom_data()->courseid]);
        if (!$course || !has_capability('local/docmender:mend', \context_course::instance($course->id))) {
            return;
        }
        if (!(new inventory($course))->check(self::SECONDS)) {
            self::queue((int) $course->id, (int) $this->get_userid());
        }
    }
}
