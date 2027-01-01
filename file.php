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
 * Checks one file and mends a copy of it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\form\upload_form;
use local_docmender\local\decision;
use local_docmender\local\document\unreadable_exception;
use local_docmender\local\memory;
use local_docmender\local\place;
use local_docmender\local\workbench;
use local_docmender\output\findings;
use local_docmender\output\mended;

$id = required_param('id', PARAM_INT);
$item = optional_param('item', 0, PARAM_INT);
$fileid = optional_param('file', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/file.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$form = new upload_form($url, [
    'courseid' => $course->id,
    'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes),
]);
if ($data = $form->get_data()) {
    redirect(new moodle_url($url, ['item' => $data->document]));
}

$page = null;
$place = null;
$problem = '';
$file = $item ? workbench::uploaded($item) : null;
if ($fileid) {
    $place = place::of(get_file_storage()->get_file_by_id($fileid));
    $file = $place && (int) $place->course->id === (int) $course->id && $place->may_edit() ? $place->file : null;
}
if (($item || $fileid) && !$file) {
    $problem = get_string('filegone', 'local_docmender');
}
if ($file) {
    try {
        $workbench = new workbench($file, new memory((int) $course->id));
        $page = new findings($workbench, (int) $course->id, $item, $fileid);
        if ($action === 'mend') {
            require_sesskey();
            // The answers belong to the findings of exactly this file.
            if (required_param('hash', PARAM_ALPHANUM) !== $file->get_contenthash()) {
                throw new moodle_exception('filegone', 'local_docmender', $url);
            }
            $values = $workbench->values([
                'text' => optional_param_array('text', [], PARAM_RAW),
                'decorative' => optional_param_array('decorative', [], PARAM_BOOL),
                'level' => optional_param_array('level', [], PARAM_INT),
                'mark' => optional_param_array('mark', [], PARAM_BOOL),
            ]);
            if ($values) {
                [$new, $receipt] = $workbench->mend($workbench->repairs($values));
                $workbench->remember($values);
                $changes = $workbench->describe($values);
                decision::remember($new, $file, $changes);
                $page = new mended($workbench, new workbench($new), $receipt, $changes, (int) $course->id, $place);
            } else {
                $problem = get_string('nothingchosen', 'local_docmender');
            }
        }
    } catch (unreadable_exception $e) {
        $problem = get_string('unreadable_' . $e->reason, 'local_docmender', s($file->get_filename()));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_docmender'));
$back = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
echo html_writer::tag('p', html_writer::link($back, get_string('allfiles', 'local_docmender')));
if ($problem !== '') {
    echo $OUTPUT->notification($problem, \core\output\notification::NOTIFY_WARNING, false);
}
if ($page) {
    $template = $page instanceof mended ? 'mended' : 'findings';
    echo $OUTPUT->render_from_template('local_docmender/' . $template, $page->export_for_template($OUTPUT));
} else {
    echo html_writer::tag('p', get_string('intro', 'local_docmender'));
    $form->display();
}
echo $OUTPUT->footer();
