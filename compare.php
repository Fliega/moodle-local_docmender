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
 * Pages of the original and the mended file side by side.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\decision;
use local_docmender\local\pages;
use local_docmender\local\place;

$id = required_param('id', PARAM_INT);
$item = required_param('item', PARAM_INT);
$show = optional_param('show', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/docmender:mend', $context);

$url = new moodle_url('/local/docmender/compare.php', ['id' => $course->id, 'item' => $item]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('popup');
$PAGE->set_title(get_string('compare', 'local_docmender'));
$PAGE->set_heading(get_string('compare', 'local_docmender'));

$decision = decision::get($item);
$place = $decision ? place::of(get_file_storage()->get_file_by_id($decision['oldid'])) : null;
if (!$place || !$place->may_edit() || $place->file->get_contenthash() !== $decision['oldhash']) {
    throw new moodle_exception('filegone', 'local_docmender', new moodle_url('/local/docmender/index.php', ['id' => $course->id]));
}
$files = pages::possible($decision['file']) ? pages::both($place->file, $decision['file']) : [];
if ($show !== '') {
    if (empty($files[$show])) {
        send_file_not_found();
    }
    // Draft files are always sent as a download, so the page sends them itself. The name decides about the type.
    \core\session\manager::write_close();
    send_stored_file($files[$show], 0, 0, false, ['filename' => $show . '.pdf', 'cacheability' => 'private']);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('compare', 'local_docmender'));
if ($files) {
    echo $OUTPUT->render_from_template('local_docmender/compare', [
        'filename' => $place->file->get_filename(),
        'before' => (new moodle_url($url, ['show' => 'before']))->out(false),
        'after' => (new moodle_url($url, ['show' => 'after']))->out(false),
    ]);
} else {
    echo $OUTPUT->notification(get_string($files === null ? 'pageswait' : 'nopages', 'local_docmender'), 'info', false);
    if ($files === null) {
        // No automatic reload: it would throw people out who use a screen reader.
        echo $OUTPUT->single_button($url, get_string('lookagain', 'local_docmender'), 'get');
    }
}
echo $OUTPUT->footer();
