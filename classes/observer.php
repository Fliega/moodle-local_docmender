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

use local_docmender\local\upload_note;

/**
 * Keeps the data of the plugin in step with the courses.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /** @var string[] Tables with the number of a course. */
    private const TABLES = ['local_docmender_text', 'local_docmender_change', 'local_docmender_job',
        'local_docmender_request', 'local_docmender_week'];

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

    /**
     * Deletes the requests of the learners who leave a course for the next year.
     *
     * @param \core\event\course_reset_ended $event The event.
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        if (!empty($event->other['reset_options']['unenrol_users'])) {
            $DB->delete_records('local_docmender_request', ['courseid' => $event->courseid]);
        }
    }

    /**
     * Deletes the requests of somebody who has left a course.
     *
     * @param \core\event\user_enrolment_deleted $event The event.
     */
    public static function person_left(\core\event\user_enrolment_deleted $event): void {
        global $DB;
        // A person can be enrolled in two ways and lose only one of them.
        if (!empty($event->other['userenrolment']['lastenrol'])) {
            $conditions = ['courseid' => $event->courseid, 'userid' => $event->relateduserid];
            $DB->delete_records('local_docmender_request', $conditions);
        }
    }

    /**
     * Shows a note when somebody has just uploaded a file with barriers.
     *
     * @param \core\event\base $event The event of an activity.
     */
    public static function files_saved(\core\event\base $event): void {
        $off = get_config('local_docmender', 'uploadnote') === '0';
        if ($off || CLI_SCRIPT || AJAX_SCRIPT || WS_SERVER || !$event->get_context() instanceof \context_module) {
            return;
        }
        try {
            $text = upload_note::text($event->get_context());
            if ($text !== '') {
                \core\notification::info($text);
            }
        } catch (\Throwable $e) {
            // The activity is saved already. A fault in here must not look like a fault of it.
            debugging('The new file could not be checked: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
