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
 * Descriptions of pictures in the backup of a course.
 *
 * Results of checks and figures are made again by the tasks. The list of replaced files and the requests of learners belong to the
 * course where they happened and are left out.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_docmender_plugin extends backup_local_plugin {
    /**
     * Adds the descriptions to the course.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $texts = new backup_nested_element('descriptions');
        $text = new backup_nested_element('description', ['id'], ['picturehash', 'words', 'userid', 'timemodified']);
        $plugin->add_child($wrapper);
        $wrapper->add_child($texts);
        $texts->add_child($text);
        $sql = 'SELECT id, picturehash, description AS words, userid, timemodified
                  FROM {local_docmender_text}
                 WHERE courseid = ?
              ORDER BY id';
        $text->set_source_sql($sql, [backup::VAR_COURSEID]);
        $text->annotate_ids('user', 'userid');
        return $plugin;
    }
}
