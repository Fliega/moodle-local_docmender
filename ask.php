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
 * Learners ask for a better version of a file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\form\request_form;
use local_docmender\local\refused_exception;
use local_docmender\local\requests;
use local_docmender\output\my_requests;

$id = required_param('id', PARAM_INT);
$cmid = optional_param('cm', 0, PARAM_INT);
$withdraw = optional_param('withdraw', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:request', $context);

$url = new moodle_url('/local/docmender/ask.php', ['id' => $course->id]);
$PAGE->set_url($url, $cmid ? ['cm' => $cmid] : []);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('ask', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($withdraw) {
    require_sesskey();
    requests::withdraw((int) $course->id, $withdraw);
    redirect($url, get_string('request_' . requests::WITHDRAWN, 'local_docmender'));
}

$choices = requests::choices($course, $cmid) ?: requests::choices($course);
$form = new request_form($PAGE->url, ['courseid' => $course->id, 'cmid' => $cmid, 'choices' => $choices]);
$data = $choices ? $form->get_data() : null;
if ($data) {
    try {
        requests::add($course, (int) $data->file, $data->reason, $data->message, (bool) $data->named);
        redirect($url, get_string('asksent', 'local_docmender'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (refused_exception $e) {
        \core\notification::error($e->getMessage());
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('ask', 'local_docmender'));
if ($choices) {
    echo html_writer::tag('p', get_string('askintro', 'local_docmender'));
    $form->display();
} else {
    echo html_writer::tag('p', get_string('asknofiles', 'local_docmender'));
}
$list = new my_requests((int) $course->id);
echo $OUTPUT->render_from_template('local_docmender/my_requests', $list->export_for_template($OUTPUT));
echo $OUTPUT->footer();
