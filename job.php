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
 * Mass work on the files of a course: plan, decide, replace, take back.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core_files\archive_writer;
use local_docmender\local\inventory;
use local_docmender\local\job;
use local_docmender\local\refused_exception;
use local_docmender\output\job_page;

$id = required_param('id', PARAM_INT);
$jobid = optional_param('job', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$files = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
$url = new moodle_url('/local/docmender/job.php', ['id' => $course->id, 'job' => $jobid]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('mass', 'local_docmender') . moodle_page::TITLE_SEPARATOR
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($action === 'create') {
    require_sesskey();
    $chosen = optional_param_array('files', [], PARAM_INT);
    if (optional_param('all', false, PARAM_BOOL)) {
        $mendable = array_filter((new inventory($course))->files(), static fn(stdClass $file): bool => $file->mendable > 0);
        $chosen = array_column($mendable, 'id');
    }
    $job = job::create((int) $course->id, $chosen, optional_param_array('kinds', [], PARAM_ALPHA));
    if (!$job) {
        redirect($files, get_string('nothingchosen', 'local_docmender'), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect(new moodle_url($url, ['job' => $job->row->id]));
}

$job = job::load($jobid, (int) $course->id);
if (optional_param('download', false, PARAM_BOOL)) {
    \core\session\manager::write_close();
    core_php_time_limit::raise();
    $name = clean_filename(format_string($course->shortname, true, ['context' => $context, 'escape' => false]));
    $name .= '-' . userdate(time(), '%Y%m%d', 99, false) . '.zip';
    $archive = archive_writer::get_stream_writer($name, archive_writer::ZIP_WRITER);
    foreach ($job->originals() as $path => $file) {
        $archive->add_file_from_stored_file($path, $file);
    }
    $archive->finish();
    exit;
}

if ($action === 'trial' || $action === 'all') {
    require_sesskey();
    if (!optional_param('confirmed', false, PARAM_BOOL)) {
        redirect($url, get_string('notconfirmed', 'local_docmender'), null, \core\output\notification::NOTIFY_ERROR);
    }
    try {
        $job->start(optional_param_array('items', [], PARAM_INT), $action === 'trial');
    } catch (refused_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url);
}
if ($action === 'undo') {
    require_sesskey();
    $job->undo();
    redirect($url);
}

$PAGE->navbar->add(get_string('pluginname', 'local_docmender'), $files);
$PAGE->navbar->add(get_string('mass', 'local_docmender'));
if ($job->is_busy()) {
    $PAGE->requires->js_call_amd('local_docmender/job', 'init', [(int) $course->id, $jobid]);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mass', 'local_docmender'));
echo html_writer::tag('p', html_writer::link($files, get_string('allfiles', 'local_docmender')));
$view = new job_page($job);
echo $OUTPUT->render_from_template('local_docmender/job', $view->export_for_template($OUTPUT));
echo $OUTPUT->footer();
