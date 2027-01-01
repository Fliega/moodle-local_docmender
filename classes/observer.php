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

namespace local_docmender;

/**
 * Keeps the data of the plugin in step with the courses.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /** @var string[] Tables with the number of a course. */
    private const TABLES = ['local_docmender_text', 'local_docmender_change', 'local_docmender_job'];

    /**
     * Deletes what belongs to a deleted course. Moodle deletes its files.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $jobs = 'jobid IN (SELECT id FROM {local_docmender_job} WHERE courseid = ?)';
        $DB->delete_records_select('local_docmender_item', $jobs, [$event->objectid]);
        foreach (self::TABLES as $table) {
            $DB->delete_records($table, ['courseid' => $event->objectid]);
        }
    }
}
