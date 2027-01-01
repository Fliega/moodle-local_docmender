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
 * An order to change one thing in a file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repair {
    /** @var string Set the title in the properties of the file. */
    public const TITLE = 'title';

    /** @var string Set the language the text is read aloud in. */
    public const LANGUAGE = 'language';

    /** @var string Describe a picture. An empty value marks it as decoration. */
    public const PICTURE = 'picture';

    /** @var string Mark the first row of a table as its header. */
    public const TABLEHEADER = 'tableheader';

    /** @var string Turn a paragraph that only looks like a heading into one. The value is the level. */
    public const HEADING = 'heading';

    /** @var string Replace the visible text of a link. */
    public const LINKTEXT = 'linktext';

    /** @var string Give a slide a title. */
    public const SLIDETITLE = 'slidetitle';

    /** @var string Convert a text to UTF-8. */
    public const ENCODING = 'encoding';

    /** @var int Longest text that is written into a file. */
    public const MAXLENGTH = 1000;

    /** @var string The value, cleaned for XML. */
    public readonly string $value;

    /**
     * Constructor.
     *
     * @param string $code One of the constants of this class.
     * @param string $locator Place in the file, taken from the finding.
     * @param string $value New text, language or level.
     */
    public function __construct(
        /** @var string Code of the repair. */
        public readonly string $code,
        /** @var string Place in the file. */
        public readonly string $locator,
        string $value = ''
    ) {
        // Control characters are not allowed in XML, a single one would make the file unreadable.
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+/u', '', $value);
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        $this->value = mb_substr($value, 0, self::MAXLENGTH);
    }
}
