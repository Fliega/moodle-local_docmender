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

namespace local_docmender\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_docmender\local\job;

/**
 * Does a portion of a mass job that its owner has started, and says how far it is.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class continue_job extends external_api {
    /** @var int Seconds of work in one request. */
    private const SECONDS = 8;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'jobid' => new external_value(PARAM_INT, 'The job'),
        ]);
    }

    /**
     * Works for some seconds.
     *
     * @param int $courseid The course.
     * @param int $jobid The job.
     * @return array
     */
    public static function execute(int $courseid, int $jobid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'jobid' => $jobid]);
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('local/docmender:mend', $context);
        $job = job::load($params['jobid'], $params['courseid']);
        // Other pages of the same person must not wait for this one.
        \core\session\manager::write_close();
        $job->work(self::SECONDS);
        [$done, $all] = $job->progress();
        return ['busy' => $job->is_busy(), 'done' => $done, 'all' => $all];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'busy' => new external_value(PARAM_BOOL, 'Whether there is more to do'),
            'done' => new external_value(PARAM_INT, 'Files that are done'),
            'all' => new external_value(PARAM_INT, 'All files of the job'),
        ]);
    }
}
