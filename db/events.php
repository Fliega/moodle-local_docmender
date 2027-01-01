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

/**
 * Events the plugin listens to.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => \core\event\course_deleted::class,
        'callback' => \local_docmender\observer::class . '::course_deleted',
    ],
    [
        'eventname' => \core\event\course_reset_ended::class,
        'callback' => \local_docmender\observer::class . '::course_reset',
    ],
    [
        'eventname' => \core\event\user_enrolment_deleted::class,
        'callback' => \local_docmender\observer::class . '::person_left',
    ],
    [
        'eventname' => \core\event\course_module_created::class,
        'callback' => \local_docmender\observer::class . '::files_saved',
    ],
    [
        'eventname' => \core\event\course_module_updated::class,
        'callback' => \local_docmender\observer::class . '::files_saved',
    ],
    [
        'eventname' => \mod_folder\event\folder_updated::class,
        'callback' => \local_docmender\observer::class . '::files_saved',
    ],
];
