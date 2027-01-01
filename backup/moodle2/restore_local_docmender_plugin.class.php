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
 * Brings the descriptions of pictures into the restored course.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_docmender_plugin extends restore_local_plugin {
    /**
     * Parts of the backup that are read.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('docmender_description', $this->get_pathfor('/descriptions/description'))];
    }

    /**
     * Stores a description, unless the course has one for this picture already.
     *
     * @param array $data The description.
     */
    public function process_docmender_description($data): void {
        global $DB;
        $data = (object) $data;
        $hash = (string) ($data->picturehash ?? '');
        $conditions = ['courseid' => $this->task->get_courseid(), 'picturehash' => $hash];
        // A backup can be edited by hand, so nothing in it is taken for granted.
        if (!preg_match('/^[0-9a-f]{40}$/', $hash) || $DB->record_exists('local_docmender_text', $conditions)) {
            return;
        }
        $DB->insert_record('local_docmender_text', (object) ($conditions + [
            'description' => \local_docmender\local\memory::clean((string) ($data->words ?? '')),
            'userid' => (int) $this->get_mappingid('user', (int) ($data->userid ?? 0), 0),
            'timemodified' => min(time(), max(0, (int) ($data->timemodified ?? 0))),
        ]));
    }
}
