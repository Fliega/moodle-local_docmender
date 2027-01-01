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
 * Reads a file the way a screen reader does, so that everybody can hear what is missing.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\document\unreadable_exception;
use local_docmender\local\place;
use local_docmender\local\workbench;
use local_docmender\output\listen;

$id = required_param('id', PARAM_INT);
$item = optional_param('item', 0, PARAM_INT);
$fileid = optional_param('file', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$parameters = array_filter(['id' => $course->id, 'item' => $item, 'file' => $fileid]);
$back = new moodle_url('/local/docmender/file.php', $parameters);
$PAGE->set_url('/local/docmender/listen.php', $parameters);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('listen', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$file = $item ? workbench::uploaded($item) : null;
if ($fileid) {
    $place = place::of(get_file_storage()->get_file_by_id($fileid));
    $file = $place && (int) $place->course->id === (int) $course->id && $place->may_edit() ? $place->file : null;
}
$data = null;
$problem = get_string('filegone', 'local_docmender');
if ($file) {
    try {
        $data = (new listen(new workbench($file), $back))->export_for_template($PAGE->get_renderer('core'));
    } catch (unreadable_exception $e) {
        $problem = get_string('unreadable_' . $e->reason, 'local_docmender', s($file->get_filename()));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('listen', 'local_docmender'));
if ($data) {
    echo $OUTPUT->render_from_template('local_docmender/listen', $data);
} else {
    echo $OUTPUT->notification($problem, \core\output\notification::NOTIFY_WARNING, false);
}
echo $OUTPUT->footer();
