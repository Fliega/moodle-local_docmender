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
 * What a screen reader says for a document, line by line in the order of the file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reading {
    /** @var string A slide with its number and title. */
    public const SLIDE = 'slide';

    /** @var string A heading with its level. */
    public const HEADING = 'heading';

    /** @var string Text. */
    public const TEXT = 'text';

    /** @var string A picture with its description. */
    public const PICTURE = 'picture';

    /** @var string The beginning of a table, with the number of rows. */
    public const TABLE = 'table';

    /** @var string The beginning of a table without column headings. */
    public const PLAINTABLE = 'plaintable';

    /** @var string One row of a table. */
    public const ROW = 'row';

    /** @var string A film or a recording. */
    public const MEDIA = 'media';

    /** @var int Most lines. Nobody listens to more, and the page stays light. */
    private const MAXLINES = 400;

    /** @var int Letters of one line. */
    private const MAXLENGTH = 2000;

    /** @var array[] Lines with kind, text and number. */
    private array $lines = [];

    /** @var bool Whether the document goes on behind the last line. */
    private bool $iscut = false;

    /**
     * Adds a line.
     *
     * @param string $kind One of the kinds.
     * @param string $text Words from the document.
     * @param int $number Number of the slide, level of the heading or number of rows.
     * @return bool Whether more lines are wanted.
     */
    public function add(string $kind, string $text = '', int $number = 0): bool {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '' && in_array($kind, [self::TEXT, self::ROW, self::HEADING], true)) {
            return !$this->iscut;
        }
        if (count($this->lines) >= self::MAXLINES) {
            $this->iscut = true;
            return false;
        }
        $this->lines[] = ['kind' => $kind, 'text' => mb_substr($text, 0, self::MAXLENGTH), 'number' => $number];
        return true;
    }

    /**
     * Adds a table. With column headings, each cell is read together with its heading.
     *
     * @param string[][] $rows Texts of the cells by row.
     * @param bool $hasheader Whether the first row is marked as the header.
     * @return bool Whether more lines are wanted.
     */
    public function add_table(array $rows, bool $hasheader): bool {
        $rows = array_values($rows);
        $more = $this->add($hasheader ? self::TABLE : self::PLAINTABLE, '', count($rows));
        $header = $hasheader ? array_map(trim(...), $rows[0] ?? []) : [];
        foreach ($rows as $number => $cells) {
            $words = [];
            foreach (array_values($cells) as $column => $cell) {
                $name = $number > 0 ? ($header[$column] ?? '') : '';
                $words[] = ($name === '' ? '' : $name . ': ') . trim($cell);
            }
            $words = array_filter($words, static fn(string $word): bool => $word !== '');
            $more = $more && $this->add(self::ROW, implode('; ', $words));
        }
        return $more;
    }

    /**
     * All lines.
     *
     * @return array[]
     */
    public function lines(): array {
        return $this->lines;
    }

    /**
     * Whether the document goes on behind the last line.
     *
     * @return bool
     */
    public function is_cut(): bool {
        return $this->iscut;
    }
}
