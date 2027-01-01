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

namespace local_docmender\output;

use local_docmender\local\document\repair;

/**
 * Changes in words: what is new, and where in the file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class changes {
    /**
     * Prepares a list for the templates.
     *
     * @param array[] $changes Changes from the workbench.
     * @return array[] Each with text and where.
     */
    public static function export(array $changes): array {
        $list = [];
        foreach ($changes as $change) {
            $value = (string) $change['value'];
            $name = $change['what'] === repair::PICTURE && $value === '' ? 'decorative' : $change['what'];
            $where = [];
            if ($change['position'] > 0 && in_array($change['format'], ['slides', 'sheet'], true)) {
                $where[] = get_string('place_' . $change['format'], 'local_docmender', $change['position']);
            }
            if ((string) $change['where'] !== '') {
                $where[] = $change['where'];
            }
            if ($change['times'] > 1) {
                $where[] = get_string('times', 'local_docmender', $change['times']);
            }
            $list[] = [
                'text' => get_string('did_' . $name, 'local_docmender', $value),
                'where' => implode(', ', $where),
            ];
        }
        return $list;
    }
}
