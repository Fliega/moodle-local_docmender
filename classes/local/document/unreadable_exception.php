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
 * A file that cannot be read or must not be changed. The code names a language string "unreadable_<code>".
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unreadable_exception extends \Exception {
    /**
     * Constructor.
     *
     * @param string $reason Short code, for example "damaged" or "toolarge".
     * @param string $detail Technical detail for developers, never shown to people.
     */
    public function __construct(
        /** @var string Short code of the reason. */
        public readonly string $reason,
        string $detail = ''
    ) {
        parent::__construct($reason . ($detail === '' ? '' : ': ' . $detail));
    }
}
