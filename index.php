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
 * All files of a course with their barriers, the most useful repair first.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\inventory;
use local_docmender\output\course_files;
use local_docmender\task\check_course;

$id = required_param('id', PARAM_INT);
$show = optional_param('show', 'all', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_TEXT));
$page = optional_param('page', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$inventory = new inventory($course);
if ($action === 'check') {
    require_sesskey();
    $inventory->check(15);
    redirect($url);
}

$files = $inventory->files();
if (array_filter($files, static fn(stdClass $file): bool => !$file->checked)) {
    check_course::queue((int) $course->id, (int) $USER->id);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_docmender'));
$list = new course_files($course, $files, $show, $search, max(0, $page));
echo $OUTPUT->render_from_template('local_docmender/course_files', $list->export_for_template($OUTPUT));
echo $OUTPUT->footer();
