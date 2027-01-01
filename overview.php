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
 * The state of all files in a category or on the whole site.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_docmender\local\figures;
use local_docmender\output\overview;

$category = optional_param('category', 0, PARAM_INT);
$order = optional_param('order', 'barriers', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_TEXT));
$page = optional_param('page', 0, PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);

require_login(null, false);
$context = $category ? context_coursecat::instance($category) : context_system::instance();
require_capability('local/docmender:viewoverview', $context);

$url = new moodle_url('/local/docmender/overview.php', $category ? ['category' => $category] : []);
$order = isset(figures::ORDERS[$order]) ? $order : 'barriers';
$figures = new figures($context);
$title = get_string('overview', 'local_docmender');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
if ($category) {
    $PAGE->set_heading(core_course_category::get($category)->get_formatted_name());
} else {
    $PAGE->set_heading(format_string($SITE->fullname, true, ['context' => $context]));
}

if ($dataformat !== '') {
    core\session\manager::write_close();
    overview::download($figures, $dataformat, $order, $search);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$overview = new overview($context, $figures, $url, $order, $search, max(0, $page));
echo $OUTPUT->render_from_template('local_docmender/overview', $overview->export_for_template($OUTPUT));
echo $OUTPUT->footer();
