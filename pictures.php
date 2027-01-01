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
 * Describes pictures once for all files of a course.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\inventory;
use local_docmender\local\picture_list;
use local_docmender\output\pictures;

$id = required_param('id', PARAM_INT);
$described = optional_param('described', false, PARAM_BOOL);
$page = max(0, optional_param('page', 0, PARAM_INT));
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/pictures.php', ['id' => $course->id, 'described' => (int) $described, 'page' => $page]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pictures', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$list = new picture_list($course, (new inventory($course))->files());
if ($action === 'save') {
    require_sesskey();
    $number = $list->save(
        optional_param_array('text', [], PARAM_RAW_TRIMMED),
        optional_param_array('decorative', [], PARAM_BOOL)
    );
    redirect($url, get_string('picturessaved', 'local_docmender', $number), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pictures', 'local_docmender'));
$back = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
echo html_writer::tag('p', html_writer::link($back, get_string('allfiles', 'local_docmender')));
$view = new pictures((int) $course->id, $list, $described, $page);
echo $OUTPUT->render_from_template('local_docmender/pictures', $view->export_for_template($OUTPUT));
echo $OUTPUT->footer();
