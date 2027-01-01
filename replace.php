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
 * Puts a mended file in the place of the old one, after the person has confirmed it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\decision;
use local_docmender\local\refused_exception;

$id = required_param('id', PARAM_INT);
$item = required_param('item', PARAM_INT);
$confirmed = optional_param('confirmed', false, PARAM_BOOL);
$copies = optional_param_array('copies', [], PARAM_INT);

$course = get_course($id);
require_login($course);
require_capability('local/docmender:mend', context_course::instance($course->id));
require_sesskey();
$PAGE->set_url(new moodle_url('/local/docmender/replace.php', ['id' => $course->id, 'item' => $item]));

$files = new moodle_url('/local/docmender/index.php', ['id' => $course->id]);
$decision = decision::get($item);
if (!$decision) {
    redirect($files, get_string('filegone', 'local_docmender'), null, \core\output\notification::NOTIFY_ERROR);
}
if (!$confirmed) {
    $file = new moodle_url('/local/docmender/file.php', ['id' => $course->id, 'file' => $decision['oldid']]);
    redirect($file, get_string('notconfirmed', 'local_docmender'), null, \core\output\notification::NOTIFY_ERROR);
}
try {
    [$done, $failed] = decision::carry_out($decision, (int) $course->id, $copies);
} catch (refused_exception $e) {
    redirect($files, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
}
$history = new moodle_url('/local/docmender/history.php', ['id' => $course->id]);
if ($failed) {
    \core\notification::warning(get_string('notreplaced', 'local_docmender', s(implode(' ', $failed))));
}
redirect($history, get_string('replaced', 'local_docmender', count($done)), null, \core\output\notification::NOTIFY_SUCCESS);
