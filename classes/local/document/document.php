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

namespace local_docmender\local\document;

/**
 * A file that can be checked, and mended into a second file. The first one is never written to.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface document {
    /**
     * Looks for barriers.
     *
     * @return report
     * @throws unreadable_exception
     */
    public function inspect(): report;

    /**
     * Writes a mended copy and proves that nothing else has changed.
     *
     * @param repair[] $repairs What to change.
     * @param string $target Full path of the new file. It is removed again when the proof fails.
     * @return receipt
     * @throws unreadable_exception
     */
    public function mend(array $repairs, string $target): receipt;

    /**
     * Content of a picture inside of the file.
     *
     * @param string $name The value of finding::$picture.
     * @return string Empty when there is none.
     */
    public function picture(string $name): string;

    /**
     * Mark that is the same for equal pictures inside of one file.
     *
     * @param string $name The value of finding::$picture.
     * @return string Empty when there is none.
     */
    public function picture_mark(string $name): string;
}
