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

namespace local_docmender\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_docmender\local\requests;

/**
 * What a learner has asked for, and what has become of it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class my_requests implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param int $courseid The course.
     */
    public function __construct(
        /** @var int The course. */
        private readonly int $courseid
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $rows = [];
        foreach (requests::mine($this->courseid) as $request) {
            $state = (int) $request->state;
            $rows[] = [
                'id' => $request->id,
                'filename' => $request->filename,
                'reason' => get_string('reason_' . $request->reason, 'local_docmender'),
                'message' => (string) $request->message,
                'date' => userdate($request->timecreated, get_string('strftimedate', 'langconfig')),
                'state' => get_string('request_' . $state, 'local_docmender'),
                'answer' => (string) $request->answer,
                'open' => $state === requests::OPEN,
            ];
        }
        return [
            'action' => (new \moodle_url('/local/docmender/ask.php', ['id' => $this->courseid]))->out(false),
            'sesskey' => sesskey(),
            'hasrows' => (bool) $rows,
            'rows' => $rows,
        ];
    }
}
