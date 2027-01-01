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
 * Teachers see for which files learners need a better version.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\requests;
use local_docmender\output\open_requests;

$id = required_param('id', PARAM_INT);
$file = optional_param('file', '', PARAM_ALPHANUM);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/requests.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('requests', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($file !== '') {
    require_sesskey();
    $number = requests::answer((int) $course->id, $file, required_param('answer', PARAM_RAW_TRIMMED));
    $message = $number ? get_string('answersent', 'local_docmender', $number) : get_string('answerempty', 'local_docmender');
    $type = $number ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR;
    redirect($url, $message, null, $type);
}

requests::follow((int) $course->id);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('requests', 'local_docmender'));
$back = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
echo html_writer::tag('p', html_writer::link($back, get_string('allfiles', 'local_docmender')));
$list = new open_requests((int) $course->id);
echo $OUTPUT->render_from_template('local_docmender/open_requests', $list->export_for_template($OUTPUT));
echo $OUTPUT->footer();
