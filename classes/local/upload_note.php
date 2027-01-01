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

namespace local_docmender\local;

/**
 * A note right after a file was uploaded: that is the moment when mending costs least.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_note {
    /** @var int Larger files wait for the task, so that saving an activity stays fast. */
    private const MAXBYTES = 2097152;

    /** @var int Files that are checked at once. */
    private const MAXFILES = 3;

    /**
     * Checks the new files of an activity.
     *
     * @param \context_module $context The activity.
     * @return string The note as HTML, empty when there is nothing to say.
     */
    public static function text(\context_module $context): string {
        global $DB;
        [$where, $params] = filearea::sql('f');
        $sql = "SELECT f.id
                  FROM {files} f
             LEFT JOIN {local_docmender_check} c ON c.contenthash = f.contenthash
                 WHERE f.contextid = :dcmcontext AND c.id IS NULL AND f.filesize <= :dcmsize AND $where
              ORDER BY f.id DESC";
        $params += ['dcmcontext' => $context->id, 'dcmsize' => self::MAXBYTES];
        $links = [];
        $courseid = 0;
        foreach (array_keys($DB->get_records_sql($sql, $params, 0, self::MAXFILES)) as $id) {
            $place = place::of(get_file_storage()->get_file_by_id($id));
            if (!$place || !$place->may_edit()) {
                continue;
            }
            $row = checker::check($place->file);
            if ((int) $row->barriers > 0) {
                $courseid = (int) $place->course->id;
                $url = new \moodle_url('/local/docmender/file.php', ['id' => $courseid, 'file' => $id]);
                $links[] = \html_writer::link($url, s($place->file->get_filename()));
            }
        }
        return $links ? get_string('uploadnote', 'local_docmender', implode(', ', $links)) : '';
    }
}
