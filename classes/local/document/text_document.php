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
class text_document extends plain_document implements readable {
    /** @var string A picture in Markdown: its description and its address. */
    private const PICTURE = '~!\[([^\]\r\n]*+)\]\(([^)\r\n]*+)\)~';

    /** @var int Words from which a text needs headings. */
    private const LONG = 600;

    #[\Override]
    public function inspect(): report {
        $text = self::decode($this->content);
        $report = new report('text');
        self::check_encoding($report, $this->content, $text);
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
        $words = wording::count_words($text);
        $headings = (int) preg_match_all('/^#{1,6}\s+\S|^(=|-){3,}\s*$/m', $text);
        // Only for Markdown: plain text has no way to mark a heading.
        if (($pictures || preg_match('/\]\(\S+\)|^\s*\x60{3}/m', $text)) && $headings === 0 && $words > self::LONG) {
            $report->add(new finding('noheadings', finding::HURDLE));
        }
        $report->set_fact('words', $words);
        return $report;
    }

    #[\Override]
    public function read(reading $reading): void {
        foreach (preg_split('/\R/', self::decode($this->content)) as $line) {
            $isheading = preg_match('/^(#{1,6})\s+(.+)$/u', $line, $match);
            $more = $isheading
                ? $reading->add(reading::HEADING, $match[2], strlen($match[1]))
                : $reading->add(reading::TEXT, preg_replace(self::PICTURE, '', $line) ?? '');
            preg_match_all(self::PICTURE, $line, $pictures);
            foreach ($pictures[1] as $alt) {
                $more = $more && $reading->add(reading::PICTURE, $alt);
            }
            if (!$more) {
                return;
            }
        }
    }

    #[\Override]
    protected function change(array $repairs): array {
        $values = [];
        $convert = false;
        foreach ($repairs as $repair) {
            if ($repair->code === repair::ENCODING) {
                $convert = !in_array(encoding::guess($this->content), ['UTF-8', null], true);
            } else if ($repair->code === repair::PICTURE && $repair->value !== '') {
                // Brackets would end the description.
                $values[zip_document::locate($repair->locator)[1]] = strtr($repair->value, ['[' => '(', ']' => ')']);
            }
        }
        if ($values && !$convert && encoding::guess($this->content) !== 'UTF-8') {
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
