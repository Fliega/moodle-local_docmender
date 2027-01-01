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
 * One barrier in a file, and the repair that removes it if there is one.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding {
    /** @var int People who depend on it are shut out. */
    public const BARRIER = 3;

    /** @var int The file is hard to use. */
    public const HURDLE = 2;

    /** @var int Worth a look, a person has to decide. */
    public const HINT = 1;

    /**
     * Constructor.
     *
     * @param string $code Kind of barrier, names the language strings "finding_<code>".
     * @param int $severity One of the constants of this class.
     * @param string $repair Code of the repair, empty when it has to be done in the original program.
     * @param string $locator Place in the file, only understood by the class that made it.
     * @param string $context Words from the file that help a person to find the place.
     * @param string $suggestion Value to start with.
     * @param int $position Number of the slide, sheet or heading, 0 when there is none.
     * @param string $picture Name of the part with the picture, for a preview.
     */
    public function __construct(
        /** @var string Kind of barrier. */
        public readonly string $code,
        /** @var int Severity. */
        public readonly int $severity,
        /** @var string Code of the repair. */
        public readonly string $repair = '',
        /** @var string Place in the file. */
        public readonly string $locator = '',
        /** @var string Words from the file. */
        public readonly string $context = '',
        /** @var string Value to start with. */
        public readonly string $suggestion = '',
        /** @var int Number of the slide, sheet or heading. */
        public readonly int $position = 0,
        /** @var string Name of the part with the picture. */
        public readonly string $picture = ''
    ) {
    }
}
