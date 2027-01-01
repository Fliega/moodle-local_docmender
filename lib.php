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
    if (has_capability('local/docmender:request', $context)) {
        $navigation->add(
            get_string('ask', 'local_docmender'),
            new moodle_url('/local/docmender/ask.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_docmender_ask',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Adds the overview to the menu of a category.
 *
 * @param navigation_node $navigation Menu of the category.
 * @param context_coursecat $context Context of the category.
 */
function local_docmender_extend_navigation_category_settings(navigation_node $navigation, context_coursecat $context): void {
    if (has_capability('local/docmender:viewoverview', $context)) {
        $navigation->add(
            get_string('overview', 'local_docmender'),
            new moodle_url('/local/docmender/overview.php', ['category' => $context->instanceid]),
            navigation_node::TYPE_SETTING,
            null,
            'local_docmender_overview',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Serves the originals of replaced files.
 *
 * @param stdClass $course The course.
 * @param stdClass|null $cm Not used.
 * @param context $context Context of the course.
 * @param string $filearea Only "original".
 * @param array $args Number of the change, then the name of the file.
 * @param bool $forcedownload Not used, an original is always a download.
 * @param array $options More options for the download.
 * @return bool False when there is no such file or the person may not see it.
 */
function local_docmender_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $DB;
    if ($context->contextlevel != CONTEXT_COURSE || $filearea !== 'original') {
        return false;
    }
    require_login($course);
    $conditions = ['id' => (int) array_shift($args), 'courseid' => $context->instanceid];
    $change = $DB->get_record('local_docmender_change', $conditions);
    if (!$change || !\local_docmender\local\replacer::may_see($change)) {
        return false;
    }
    $file = \local_docmender\local\replacer::original($change);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}
