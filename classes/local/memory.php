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

namespace local_docmender\local;

use local_docmender\local\document\repair;

/**
 * Descriptions of pictures in one course. A picture is known by its content, so the campus map is described once and
 * not again in each file that shows it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class memory {
    /** @var int Letters of a description. */
    public const MAXLENGTH = repair::MAXLENGTH;

    /** @var array Descriptions by hash of the picture, false when there is none. */
    private array $known = [];

    /**
     * Constructor.
     *
     * @param int $courseid The course.
     */
    public function __construct(
        /** @var int The course. */
        private readonly int $courseid
    ) {
    }

    /**
     * Description of a picture.
     *
     * @param string $hash SHA1 of the picture.
     * @return string|null Empty for decoration, null when nobody has described it.
     */
    public function get(string $hash): ?string {
        global $DB;
        if ($hash === '') {
            return null;
        }
        if (!isset($this->known[$hash])) {
            $conditions = ['courseid' => $this->courseid, 'picturehash' => $hash];
            $row = $DB->get_record('local_docmender_text', $conditions, 'id, description');
            $this->known[$hash] = $row ? (string) $row->description : false;
        }
        return $this->known[$hash] === false ? null : $this->known[$hash];
    }

    /**
     * Brings a text from outside into the form that is stored: one line, limited, and allowed in XML.
     *
     * @param string $text The text.
     * @return string
     */
    public static function clean(string $text): string {
        return (new repair(repair::PICTURE, '', $text))->value;
    }

    /**
     * Remembers a description.
     *
     * @param string $hash SHA1 of the picture.
     * @param string $description The description, empty for decoration.
     */
    public function save(string $hash, string $description): void {
        global $DB, $USER;
        if ($hash === '') {
            return;
        }
        $conditions = ['courseid' => $this->courseid, 'picturehash' => $hash];
        $row = ['description' => $description, 'userid' => $USER->id, 'timemodified' => time()];
        $id = $DB->get_field('local_docmender_text', 'id', $conditions);
        if (!$id) {
            try {
                $DB->insert_record('local_docmender_text', (object) ($conditions + $row));
                $this->known[$hash] = $description;
                return;
            } catch (\dml_write_exception $e) {
                // A colleague described it at the same moment.
                $id = $DB->get_field('local_docmender_text', 'id', $conditions, MUST_EXIST);
            }
        }
        $DB->update_record('local_docmender_text', (object) ($row + ['id' => $id]));
        $this->known[$hash] = $description;
    }
}
