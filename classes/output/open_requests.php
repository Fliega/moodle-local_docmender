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
use local_docmender\local\place;
use local_docmender\local\requests;

/**
 * Files for which learners need a better version.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class open_requests implements renderable, templatable {
    /** @var int Requests that are shown in full for one file. */
    private const SHOWN = 20;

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
        $files = [];
        foreach (requests::open($this->courseid) as $hash => $rows) {
            $file = get_file_storage()->get_file_by_hash($hash);
            $place = place::of($file);
            $address = ['id' => $this->courseid, 'file' => $file ? $file->get_id() : 0];
            $files[] = [
                'hash' => $hash,
                'filename' => $rows[0]->filename,
                'url' => $place ? (new \moodle_url('/local/docmender/file.php', $address))->out(false) : '',
                'place' => $place ? $place->name() : '',
                'number' => count($rows),
                'requests' => array_map($this->export_request(...), array_slice($rows, 0, self::SHOWN)),
                'more' => max(0, count($rows) - self::SHOWN),
                'maxlength' => requests::MAXTEXT,
            ];
        }
        return [
            'action' => (new \moodle_url('/local/docmender/requests.php', ['id' => $this->courseid]))->out(false),
            'sesskey' => sesskey(),
            'hasfiles' => (bool) $files,
            'files' => $files,
        ];
    }

    /**
     * One request.
     *
     * @param \stdClass $request Row of the request.
     * @return array
     */
    private function export_request(\stdClass $request): array {
        return [
            'asker' => requests::asker($request) ?: get_string('somebody', 'local_docmender'),
            'date' => userdate($request->timecreated, get_string('strftimedate', 'langconfig')),
            'reason' => get_string('reason_' . $request->reason, 'local_docmender'),
            'message' => (string) $request->message,
        ];
    }
}
