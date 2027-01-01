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
 * Proof of a repair: what was changed, and how much stayed exactly as it was.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receipt {
    /**
     * Constructor.
     *
     * @param int $applied Number of repairs that were carried out.
     * @param int $skipped Repairs whose place was not there any more or that are not possible.
     * @param int $untouched Parts of the file that are the same byte by byte.
     * @param string[] $changed Names of the parts that were changed or added.
     */
    public function __construct(
        /** @var int Repairs that were carried out. */
        public readonly int $applied,
        /** @var int Repairs that were left out. */
        public readonly int $skipped,
        /** @var int Parts that are the same. */
        public readonly int $untouched,
        /** @var string[] Parts that were changed. */
        public readonly array $changed
    ) {
    }
}
