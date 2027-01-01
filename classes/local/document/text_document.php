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
 * Plain text, also with the marks of Markdown.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_document extends plain_document {
    /** @var string A picture in Markdown: its description and its address. */
    private const PICTURE = '~!\[([^\]\r\n]*+)\]\(([^)\r\n]*+)\)~';

    /** @var int Words from which a text needs headings. */
    private const LONG = 600;

    /**
     * The text in UTF-8.
     *
     * @param string $content Bytes of the file.
     * @return string
     */
    private static function decode(string $content): string {
        $from = self::encoding($content);
        return $from === '' ? $content : mb_convert_encoding(self::without_mark($content, $from), 'UTF-8', $from);
    }

    /**
     * Encoding of the text.
     *
     * @param string $content Bytes of the file.
     * @return string Empty for UTF-8.
     */
    private static function encoding(string $content): string {
        return match (true) {
            str_starts_with($content, "\xFF\xFE") => 'UTF-16LE',
            str_starts_with($content, "\xFE\xFF") => 'UTF-16BE',
            mb_check_encoding($content, 'UTF-8') => '',
            default => 'Windows-1252',
        };
    }

    /**
     * Removes the mark at the beginning of a text in UTF-16.
     *
     * @param string $content Bytes of the file.
     * @param string $encoding The encoding.
     * @return string
     */
    private static function without_mark(string $content, string $encoding): string {
        return str_starts_with($encoding, 'UTF-16') ? substr($content, 2) : $content;
    }

    #[\Override]
    public function inspect(): report {
        $text = self::decode($this->content);
        $report = new report('text');
        if (self::encoding($this->content) !== '') {
            // A line with special letters shows whether they would be read correctly.
            preg_match('/^.*[^\x00-\x7F].*$/mu', $text, $line);
            $report->add(new finding(
                'badencoding',
                finding::HURDLE,
                repair::ENCODING,
                '#0',
                wording::excerpt($line[0] ?? $text)
            ));
        }
        preg_match_all(self::PICTURE, $text, $pictures, PREG_SET_ORDER);
        foreach ($pictures as $index => $picture) {
            $missing = trim($picture[1]) === '';
            if ($missing || wording::empty_alt($picture[1])) {
                $report->add(new finding(
                    $missing ? 'picturenoalt' : 'picturebadalt',
                    $missing ? finding::BARRIER : finding::HURDLE,
                    repair::PICTURE,
                    '#' . $index,
                    wording::excerpt($missing ? basename($picture[2]) : $picture[1])
                ));
            }
        }
        $words = (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
        $headings = (int) preg_match_all('/^#{1,6}\s+\S|^(=|-){3,}\s*$/m', $text);
        // Only for Markdown: plain text has no way to mark a heading.
        if (($pictures || preg_match('/\]\(\S+\)|^\s*\x60{3}/m', $text)) && $headings === 0 && $words > self::LONG) {
            $report->add(new finding('noheadings', finding::HURDLE));
        }
        $report->set_fact('words', $words);
        return $report;
    }

    #[\Override]
    protected function change(array $repairs): array {
        $values = [];
        $convert = false;
        foreach ($repairs as $repair) {
            if ($repair->code === repair::ENCODING) {
                $convert = self::encoding($this->content) !== '';
            } else if ($repair->code === repair::PICTURE && $repair->value !== '') {
                // Brackets would end the description.
                $values[zip_document::locate($repair->locator)[1]] = strtr($repair->value, ['[' => '(', ']' => ')']);
            }
        }
        if ($values && !$convert && self::encoding($this->content) !== '') {
            throw new unreadable_exception('proof', 'encoding has to be mended first');
        }
        $text = $convert ? self::decode($this->content) : $this->content;
        $number = 0;
        $applied = $convert ? 1 : 0;
        $new = preg_replace_callback(self::PICTURE, static function (array $match) use ($values, &$number, &$applied): string {
            $value = $values[$number++] ?? null;
            $applied += $value === null ? 0 : 1;
            return $value === null ? $match[0] : '![' . $value . '](' . $match[2] . ')';
        }, $text);
        return [$new ?? $text, $applied];
    }

    #[\Override]
    protected function essence(string $content): string {
        return (string) preg_replace(self::PICTURE, '($2)', self::decode($content));
    }
}
