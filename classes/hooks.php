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

namespace local_docmender;

use core\hook\output\before_footer_html_generation;

/**
 * Link for learners below a file, a folder or a page.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hooks {
    /**
     * Adds the link.
     *
     * @param before_footer_html_generation $hook The hook.
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE;
        if (!preg_match('/^mod-(resource|folder|page)-view$/', $PAGE->pagetype) || !$PAGE->cm) {
            return;
        }
        if (!has_capability('local/docmender:request', \context_course::instance($PAGE->course->id))) {
            return;
        }
        $url = new \moodle_url('/local/docmender/ask.php', ['id' => $PAGE->course->id, 'cm' => $PAGE->cm->id]);
        $link = \html_writer::link($url, get_string('asklink', 'local_docmender'));
        $hook->add_html(\html_writer::div($link, 'dcm-ask'));
    }
}
