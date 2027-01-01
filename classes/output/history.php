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
use local_docmender\local\replacer;

/**
 * Files that were replaced in a course, with a way back.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history implements renderable, templatable {
    /** @var int Changes on one page. */
    private const PERPAGE = 30;

    /**
     * Constructor.
     *
     * @param int $courseid The course.
     * @param int $page Number of the page, from 0.
     */
    public function __construct(
        /** @var int The course. */
        private readonly int $courseid,
        /** @var int Number of the page. */
        private readonly int $page
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $DB;
        // Rights can differ between activities, so they are asked for each row before the pages are counted.
        $all = $DB->get_records('local_docmender_change', ['courseid' => $this->courseid], 'id DESC', '*', 0, 5000);
        $all = array_filter($all, replacer::may_see(...));
        $url = new \moodle_url('/local/docmender/history.php', ['id' => $this->courseid]);
        $rows = array_slice($all, $this->page * self::PERPAGE, self::PERPAGE);
        $users = $rows ? $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid'))) : [];
        return [
            'courseid' => $this->courseid,
            'sesskey' => sesskey(),
            'action' => $url->out(false),
            'hasrows' => (bool) $rows,
            'rows' => array_map(fn(\stdClass $row): array => $this->export_row($row, $users[$row->userid] ?? null), $rows),
            'paging' => $output->paging_bar(count($all), $this->page, self::PERPAGE, $url),
        ];
    }

    /**
     * One change.
     *
     * @param \stdClass $row The change.
     * @param \stdClass|null $user Who made it.
     * @return array
     */
    private function export_row(\stdClass $row, ?\stdClass $user): array {
        $context = \context::instance_by_id($row->contextid, IGNORE_MISSING);
        $file = $context ? get_file_storage()->get_file_by_hash($row->pathnamehash) : false;
        $original = (int) $row->state === replacer::EXPIRED ? null : replacer::original($row);
        $inuse = $file && $file->get_contenthash() === $row->newhash;
        $state = match (true) {
            (int) $row->state === replacer::UNDONE => 'undone',
            !$file => 'gone',
            !$inuse => 'changed',
            default => 'inuse',
        };
        $download = $original ? \moodle_url::make_pluginfile_url(
            $original->get_contextid(),
            'local_docmender',
            'original',
            $row->id,
            '/',
            $original->get_filename(),
            true
        )->out(false) : '';
        return [
            'id' => $row->id,
            'filename' => $row->filename,
            'place' => $context ? $context->get_context_name(false, false, false) : '',
            'time' => userdate($row->timecreated),
            'person' => $user ? fullname($user) : '',
            'changes' => changes::export(json_decode((string) $row->changes, true) ?: []),
            'state' => get_string('history_' . $state, 'local_docmender'),
            'canundo' => $state === 'inuse' && (int) $row->state === replacer::REPLACED && $original,
            'download' => $download,
            'expires' => $original ? userdate($row->timeexpires, get_string('strftimedate', 'langconfig')) : '',
        ];
    }
}
