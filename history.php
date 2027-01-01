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
 * Files that were replaced in a course, and the way back.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\refused_exception;
use local_docmender\local\replacer;
use local_docmender\output\history;

$id = required_param('id', PARAM_INT);
$undo = optional_param('undo', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/history.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('history', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($undo) {
    require_sesskey();
    $change = $DB->get_record('local_docmender_change', ['id' => $undo, 'courseid' => $course->id], '*', MUST_EXIST);
    try {
        replacer::undo($change);
        $message = get_string('undone', 'local_docmender', s($change->filename));
        redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (refused_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('history', 'local_docmender'));
$back = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
echo html_writer::tag('p', html_writer::link($back, get_string('allfiles', 'local_docmender')));
$list = new history((int) $course->id, max(0, $page));
echo $OUTPUT->render_from_template('local_docmender/history', $list->export_for_template($OUTPUT));
echo $OUTPUT->footer();
