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
 * What files without an archive around them have in common: one content that is changed at some places.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class plain_document implements document {
    /** @var string Content of the file. */
    protected readonly string $content;

    /**
     * Reads the file.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(string $path) {
        if (filesize($path) > markup::MAXBYTES) {
            throw new unreadable_exception('toolarge', 'text');
        }
        $this->content = (string) file_get_contents($path);
    }

    /**
     * Carries out the repairs.
     *
     * @param repair[] $repairs The orders.
     * @return array The new content and the number of repairs that were carried out.
     * @throws unreadable_exception
     */
    abstract protected function change(array $repairs): array;

    /**
     * Text that must be the same before and after.
     *
     * @param string $content Content of a file.
     * @return string
     * @throws unreadable_exception
     */
    abstract protected function essence(string $content): string;

    /**
     * The text in UTF-8.
     *
     * @param string $content Bytes of the file.
     * @return string
     */
    protected static function decode(string $content): string {
        return encoding::convert($content, encoding::guess($content) ?? '')
            ?? mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    /**
     * Reports letters that are not stored as UTF-8.
     *
     * @param report $report The report.
     * @param string $content Bytes of the file.
     * @param string $text The text in UTF-8.
     */
    protected static function check_encoding(report $report, string $content, string $text): void {
        $encoding = encoding::guess($content);
        if ($encoding === null) {
            $report->add(new finding('unknownencoding', finding::HURDLE));
        } else if ($encoding !== 'UTF-8') {
            // A line with special letters shows whether they would be read correctly.
            preg_match('/^.*[^\x00-\x7F].*$/mu', $text, $line);
            $context = wording::excerpt($line[0] ?? $text);
            $report->add(new finding('badencoding', finding::HURDLE, repair::ENCODING, '#0', $context));
        }
    }

    #[\Override]
    public function mend(array $repairs, string $target): receipt {
        [$new, $applied] = $this->change($repairs);
        if ($this->essence($new) !== $this->essence($this->content)) {
            throw new unreadable_exception('proof', 'text');
        }
        if (file_put_contents($target, $new) !== strlen($new)) {
            throw new unreadable_exception('notwritten', 'text');
        }
        return new receipt($applied, count($repairs) - $applied, 0, $applied ? ['text'] : []);
    }

    #[\Override]
    public function picture(string $name): string {
        return '';
    }

    #[\Override]
    public function picture_mark(string $name): string {
        return '';
    }
}
