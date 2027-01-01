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
 * What is checked and mended in a page of HTML, alone or as a chapter of an electronic book.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class markup_rules {
    /** @var int Words from which a text needs headings. */
    private const LONG = 600;

    /** @var int Words of the page. */
    public readonly int $words;

    /** @var int Number of headings. */
    public readonly int $headings;

    /**
     * Constructor.
     *
     * @param markup $markup The page.
     * @param string $part Name of the page for the locators, empty when there is only one.
     */
    public function __construct(
        /** @var markup The page. */
        private readonly markup $markup,
        /** @var string Name of the page. */
        private readonly string $part
    ) {
        $this->words = wording::count_words($markup->all_text());
        $this->headings = count($markup->tags('h1', 'h2', 'h3', 'h4', 'h5', 'h6'));
    }

    /**
     * Looks for barriers inside of the page. Title and language are checked by the caller.
     *
     * @param report $report The report.
     * @param callable|null $picture Name of the picture for the address in an image, if it is in the same file.
     */
    public function check(report $report, ?callable $picture = null): void {
        foreach ($this->markup->tags('img') as $index => $image) {
            $this->check_image($report, $image, $index, $picture);
        }
        foreach ($this->markup->tables_without_header() as $index => $cells) {
            $words = implode(' ', array_map(fn(array $cell): string => $this->markup->text($cell[0]), $cells));
            $report->add(new finding(
                'tablenoheader',
                finding::HURDLE,
                repair::TABLEHEADER,
                $this->part . '#' . $index,
                wording::excerpt($words)
            ));
        }
        $this->check_headings($report);
        if (language::is_rtl(language::detect($this->markup->sample())) && !$this->markup->has_direction()) {
            $report->add(new finding('nodirection', finding::HURDLE));
        }
        foreach ($this->markup->tags('a') as $link) {
            $text = $this->markup->attribute($link, 'href') === null ? '' : $this->markup->text($link);
            $named = trim((string) $this->markup->attribute($link, 'aria-label')) !== '';
            if ($text !== '' && !$named && wording::empty_link($text)) {
                $target = wording::excerpt($text . ' (' . $this->markup->attribute($link, 'href') . ')');
                $report->add(new finding('linktext', finding::HURDLE, '', '', $target));
            }
        }
        $tracks = array_filter($this->markup->tags('track'), fn(\stdClass $track): bool =>
            in_array($this->markup->attribute($track, 'kind') ?? 'subtitles', ['captions', 'subtitles'], true));
        foreach (array_slice($this->markup->tags('video'), count($tracks)) as $video) {
            $report->add(new finding('medianocaptions', finding::HURDLE));
        }
        foreach ($this->markup->tags('meta') as $meta) {
            $content = (string) $this->markup->attribute($meta, 'content');
            $fixed = '/user-scalable\s*=\s*(no|0)\b|maximum-scale\s*=\s*(1(\.[0-9]*)?|0[.\d]*)\s*(,|;|$)/i';
            if (strtolower((string) $this->markup->attribute($meta, 'name')) === 'viewport' && preg_match($fixed, $content)) {
                $report->add(new finding('zoomblocked', finding::HURDLE));
            }
        }
    }

    /**
     * Looks at one image.
     *
     * @param report $report The report.
     * @param \stdClass $image The tag.
     * @param int $index Its number.
     * @param callable|null $picture Name of the picture for an address.
     */
    private function check_image(report $report, \stdClass $image, int $index, ?callable $picture): void {
        $alt = $this->markup->attribute($image, 'alt');
        $hidden = $this->markup->attribute($image, 'aria-hidden') === 'true'
            || in_array($this->markup->attribute($image, 'role'), ['presentation', 'none'], true)
            || trim((string) $this->markup->attribute($image, 'aria-label')) !== '';
        // An empty description is the standard way to mark a decoration, only a missing one is a barrier.
        if ($hidden || ($alt !== null && (trim($alt) === '' || !wording::empty_alt($alt)))) {
            return;
        }
        $address = (string) $this->markup->attribute($image, 'src');
        $report->add(new finding(
            $alt === null ? 'picturenoalt' : 'picturebadalt',
            $alt === null ? finding::BARRIER : finding::HURDLE,
            repair::PICTURE,
            $this->part . '#' . $index,
            wording::excerpt($alt ?? (str_starts_with($address, 'data:') ? '' : basename(strtok($address, '?#') ?: ''))),
            '',
            0,
            $picture ? $picture($address) : ''
        ));
    }

    /**
     * Looks at the levels of the headings.
     *
     * @param report $report The report.
     */
    private function check_headings(report $report): void {
        $last = 0;
        foreach ($this->markup->tags('h1', 'h2', 'h3', 'h4', 'h5', 'h6') as $index => $heading) {
            $level = (int) $heading->name[1];
            if ($last > 0 && $level > $last + 1) {
                $context = wording::excerpt($this->markup->text($heading));
                $report->add(new finding('headingjump', finding::HINT, '', '', $context, '', $index + 1));
            }
            $last = $level;
        }
        if ($this->part === '' && $this->headings === 0 && $this->words > self::LONG) {
            $report->add(new finding('noheadings', finding::BARRIER));
        }
    }

    /**
     * Describes an image or marks a header row.
     *
     * @param repair $repair The order.
     * @param int $number Number of the image or table.
     * @return bool
     */
    public function apply(repair $repair, int $number): bool {
        if ($repair->code === repair::PICTURE) {
            $image = $this->markup->tags('img')[$number] ?? null;
            if ($image) {
                $this->markup->set_attribute($image, 'alt', $repair->value);
            }
            return (bool) $image;
        }
        $cells = $repair->code === repair::TABLEHEADER ? $this->markup->tables_without_header()[$number] ?? null : null;
        if ($cells) {
            $this->markup->set_header($cells);
        }
        return (bool) $cells;
    }
}
