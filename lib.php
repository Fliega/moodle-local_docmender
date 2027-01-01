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
 * Callbacks of Moodle.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the page to the menu of a course.
 *
 * @param navigation_node $navigation Menu of the course.
 * @param stdClass $course The course.
 * @param context $context Context of the course.
 */
function local_docmender_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (has_capability('local/docmender:mend', $context)) {
        $navigation->add(
            get_string('pluginname', 'local_docmender'),
            new moodle_url('/local/docmender/index.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_docmender',
            new pix_icon('i/edit', '')
        );
    }
}
