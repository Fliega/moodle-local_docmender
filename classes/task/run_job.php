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

use local_docmender\local\job;

/**
 * Goes on with mass work when the person has closed the page.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_job extends \core\task\adhoc_task {
    /** @var int Seconds for one run. The rest is left to a new task. */
    private const SECONDS = 300;

    /**
     * Asks for a run. Asking twice makes one task.
     *
     * @param int $jobid The job.
     * @param int $userid The person, whose rights are checked again for each file.
     */
    public static function queue(int $jobid, int $userid): void {
        $task = new self();
        $task->set_component('local_docmender');
        $task->set_custom_data(['jobid' => $jobid]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $row = $DB->get_record('local_docmender_job', ['id' => (int) $this->get_custom_data()->jobid]);
        if (!$row) {
            return;
        }
        $job = new job($row);
        if ($job->is_busy() && !$job->work(self::SECONDS)) {
            $task = new self();
            $task->set_component('local_docmender');
            $task->set_custom_data(['jobid' => (int) $row->id]);
            $task->set_userid((int) $row->userid);
            $task->set_next_run_time(time() + MINSECS);
            \core\task\manager::queue_adhoc_task($task);
        }
    }
}
