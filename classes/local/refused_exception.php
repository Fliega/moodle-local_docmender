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

/**
 * A file was not replaced, and nothing has changed. The reason names the language string "refused_<reason>".
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refused_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $reason One of gone, changed, forbidden, expired, busy, same, asked, toomany.
     */
    public function __construct(
        /** @var string Why. */
        public readonly string $reason
    ) {
        parent::__construct('refused_' . $reason, 'local_docmender');
    }
}
