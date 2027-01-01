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
 * PowerPoint files.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class slides_document extends ooxml_document implements readable {
    /** @var string Pictures, charts and diagrams that are not part of a described group. */
    private const DRAWINGS = '/descendant::p:pic/p:nvPicPr/p:cNvPr'
        . ' | /descendant::p:graphicFrame[.//c:chart or .//dgm:relIds]/p:nvGraphicFramePr/p:cNvPr';

    /** @var string The box for the title. */
    private const TITLES = '/p:sld/p:cSld/p:spTree//p:sp[p:nvSpPr/p:nvPr/p:ph[@type="title" or @type="ctrTitle"]]';

    /** @var string Tables with more than one row and column. */
    private const TABLES = '/descendant::a:tbl[count(a:tr) > 1][count(a:tblGrid/a:gridCol) > 1]';

    /** @var int Place of a title outside of the slide, in the unit of the format (914400 is an inch). */
    private const OUTSIDE = -900000;

    #[\Override]
    public function inspect(): report {
        $report = new report('slides', true, $this->is_signed());
        $slides = $this->slides();
        $titles = [];
        $text = '';
        $languages = [];
        $figures = ['pictures' => 0, 'tables' => 0];
        foreach ($slides as $index => $part) {
            $xpath = $this->query($part);
            $position = $index + 1;
            $titles[$position] = $this->check_title_of_slide($report, $xpath, $part, $position);
            $this->check_pictures($report, $xpath, $part, $position);
            self::check_tables($report, $xpath, $part, $position);
            $this->check_media($report, $part, $position);
            $text .= self::words($xpath, '/descendant::a:t', null, ' ') . "\n";
            foreach ($xpath->query('/descendant::a:r/a:rPr[@lang]') as $run) {
                $lang = $run->getAttribute('lang');
                $languages[$lang] = ($languages[$lang] ?? 0) + strlen($run->parentNode->textContent);
            }
            $figures['pictures'] += $xpath->query(self::DRAWINGS)->length;
            $figures['tables'] += $xpath->query(self::TABLES)->length;
            $this->package->release($part);
        }
        self::check_double_titles($report, $titles);
        self::check_title($report, $this->title(), (string) ($titles[1] ?? ''));
        arsort($languages);
        if ($languages) {
            self::check_language($report, (string) array_key_first($languages), $text);
        }
        $report->set_fact('slides', count($slides));
        foreach ($figures as $name => $value) {
            $report->set_fact($name, $value);
        }
        return $report;
    }

    #[\Override]
    public function read(reading $reading): void {
        $shapes = '/p:sld/p:cSld/p:spTree/descendant::*[self::p:sp or self::p:pic or self::p:graphicFrame]'
            . '[not(ancestor::mc:Fallback)]'
            . '[not(p:nvSpPr/p:nvPr/p:ph[@type="title" or @type="ctrTitle" or @type="dt" or @type="ftr" or @type="sldNum"])]';
        foreach ($this->slides() as $index => $part) {
            $xpath = $this->query($part);
            $title = self::words($xpath, self::TITLES . '/descendant::a:t', null, ' ');
            if (!$reading->add(reading::SLIDE, $title, $index + 1)) {
                return;
            }
            foreach ($xpath->query($shapes) as $shape) {
                if (!self::read_shape($reading, $xpath, $shape)) {
                    return;
                }
            }
            $this->package->release($part);
        }
    }

    /**
     * Reads a text, a picture or a table of a slide.
     *
     * @param reading $reading The list of lines.
     * @param \DOMXPath $xpath XPath of the slide.
     * @param \DOMElement $shape The shape.
     * @return bool Whether more lines are wanted.
     */
    private static function read_shape(reading $reading, \DOMXPath $xpath, \DOMElement $shape): bool {
        $more = true;
        $table = self::first($xpath, './/a:tbl', $shape);
        if ($table) {
            $rows = [];
            foreach ($xpath->query('a:tr', $table) as $row) {
                $cells = [];
                foreach ($xpath->query('a:tc', $row) as $cell) {
                    $cells[] = self::words($xpath, './/a:t', $cell, ' ');
                }
                $rows[] = $cells;
            }
            $mark = self::first($xpath, 'a:tblPr', $table)?->getAttribute('firstRow') ?? '';
            return $reading->add_table($rows, in_array($mark, ['1', 'true'], true));
        }
        if ($shape->localName !== 'sp') {
            $properties = self::first($xpath, '*/p:cNvPr', $shape);
            $issilent = !$properties || self::is_decorative($xpath, $properties) || self::in_described_group($xpath, $properties);
            return $issilent || $reading->add(reading::PICTURE, $properties->getAttribute('descr'));
        }
        foreach ($xpath->query('p:txBody/a:p', $shape) as $paragraph) {
            $more = $more && $reading->add(reading::TEXT, self::words($xpath, './/a:t', $paragraph));
        }
        return $more;
    }

    #[\Override]
    protected function apply(repair $repair): bool {
        return match ($repair->code) {
            repair::TITLE => $this->set_title($repair->value),
            repair::LANGUAGE => $this->set_language(language::tag($repair->value)),
            repair::PICTURE => $this->set_alt($repair),
            repair::TABLEHEADER => $this->set_table_header($repair->locator),
            repair::SLIDETITLE => $this->set_slide_title($repair->locator, $repair->value),
            default => false,
        };
    }

    /**
     * Names of the slides in the order they are shown. The numbers in the names do not follow that order.
     *
     * @return string[]
     * @throws unreadable_exception
     */
    private function slides(): array {
        $main = $this->main();
        $slides = [];
        foreach ($this->query($main)->query('/p:presentation/p:sldIdLst/p:sldId') as $node) {
            $target = $this->relations($main)[$node->getAttributeNS(self::NS['r'], 'id')]['target'] ?? '';
            if ($target !== '' && $this->package->has($target)) {
                // Each slide is shown once. Without this, a file could name the same one a thousand times.
                $slides[$target] = $target;
            }
        }
        return array_values($slides);
    }

    /**
     * Looks whether a slide has a title. People who cannot see it choose slides by their titles.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the slide.
     * @param string $part Name of the part.
     * @param int $position Number of the slide.
     * @return string The title.
     */
    private function check_title_of_slide(report $report, \DOMXPath $xpath, string $part, int $position): string {
        $title = trim(self::words($xpath, self::TITLES . '/descendant::a:t', null, ' '));
        if ($title === '') {
            $guess = self::guess_title($xpath);
            $report->add(new finding('slidenotitle', finding::BARRIER, repair::SLIDETITLE, $part . '#0', '', $guess, $position));
        }
        return $title;
    }

    /**
     * The highest short text on the slide, which is what most people would call its title.
     *
     * @param \DOMXPath $xpath XPath of the slide.
     * @return string
     */
    private static function guess_title(\DOMXPath $xpath): string {
        $best = '';
        $top = PHP_INT_MAX;
        foreach ($xpath->query('/p:sld/p:cSld/p:spTree/p:sp[p:txBody]') as $shape) {
            $text = trim(self::words($xpath, 'p:txBody/a:p[a:r][1]//a:t', $shape));
            $place = self::first($xpath, 'p:spPr/a:xfrm/a:off', $shape);
            $y = $place ? (int) $place->getAttribute('y') : PHP_INT_MAX - 1;
            if ($y < $top && wording::width($text) <= 120 && preg_match('/\p{L}{2}/u', $text)) {
                $best = $text;
                $top = $y;
            }
        }
        return wording::excerpt($best, 120);
    }

    /**
     * Reports slides that have the same title as an earlier one.
     *
     * @param report $report The report.
     * @param string[] $titles Title by number of the slide.
     */
    private static function check_double_titles(report $report, array $titles): void {
        $seen = [];
        foreach ($titles as $position => $title) {
            $key = mb_strtolower($title);
            if ($title !== '' && isset($seen[$key])) {
                $report->add(new finding('slidesametitle', finding::HINT, '', '', wording::excerpt($title), '', $position));
            }
            $seen[$key] = true;
        }
    }

    /**
     * Looks at the descriptions of pictures, charts and diagrams.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the slide.
     * @param string $part Name of the part.
     * @param int $position Number of the slide.
     * @throws unreadable_exception
     */
    private function check_pictures(report $report, \DOMXPath $xpath, string $part, int $position): void {
        foreach ($xpath->query(self::DRAWINGS) as $index => $properties) {
            if (self::is_decorative($xpath, $properties) || self::in_described_group($xpath, $properties)) {
                continue;
            }
            $image = $this->image_of($xpath, $part, $properties->parentNode->parentNode);
            $name = wording::excerpt($properties->getAttribute('name'));
            self::check_alt($report, $properties->getAttribute('descr'), $part . '#' . $index, $name, $position, $image);
        }
    }

    /**
     * Whether a picture belongs to a group that is described as a whole.
     *
     * @param \DOMXPath $xpath XPath of the slide.
     * @param \DOMElement $properties Properties of the picture.
     * @return bool
     */
    private static function in_described_group(\DOMXPath $xpath, \DOMElement $properties): bool {
        foreach ($xpath->query('ancestor::p:grpSp/p:nvGrpSpPr/p:cNvPr', $properties) as $group) {
            if (trim($group->getAttribute('descr')) !== '' || self::is_decorative($xpath, $group)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Looks for tables without a header row.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the slide.
     * @param string $part Name of the part.
     * @param int $position Number of the slide.
     */
    private static function check_tables(report $report, \DOMXPath $xpath, string $part, int $position): void {
        foreach ($xpath->query(self::TABLES) as $index => $table) {
            $mark = self::first($xpath, 'a:tblPr', $table)?->getAttribute('firstRow') ?? '';
            if (!in_array($mark, ['1', 'true'], true)) {
                $context = wording::excerpt(self::words($xpath, 'a:tr[1]//a:t', $table, ' '));
                $report->add(new finding(
                    'tablenoheader',
                    finding::HURDLE,
                    repair::TABLEHEADER,
                    $part . '#' . $index,
                    $context,
                    '',
                    $position
                ));
            }
        }
    }

    /**
     * Reminds of captions where a slide has a film or a recording.
     *
     * @param report $report The report.
     * @param string $part Name of the part.
     * @param int $position Number of the slide.
     * @throws unreadable_exception
     */
    private function check_media(report $report, string $part, int $position): void {
        $types = array_column($this->relations($part), 'type');
        if (preg_grep('~/(video|audio)$~', $types) && !preg_grep('~/(closedcaptions|track)$~i', $types)) {
            $report->add(new finding('medianocaptions', finding::HURDLE, '', '', '', '', $position));
        }
    }

    /**
     * Sets the language of texts whose words fit it.
     *
     * @param string $tag Language tag.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_language(string $tag): bool {
        $changed = false;
        foreach ($tag === '' ? [] : $this->slides() as $part) {
            if (self::set_drawing_language($this->query($part), $tag)) {
                $this->package->touch($part);
                $changed = true;
            }
        }
        return $changed;
    }

    /**
     * XPath of a slide named in a locator.
     *
     * @param string $part Name of the part.
     * @return \DOMXPath|null
     * @throws unreadable_exception
     */
    private function slide(string $part): ?\DOMXPath {
        return in_array($part, $this->slides(), true) ? $this->query($part) : null;
    }

    /**
     * Describes a picture.
     *
     * @param repair $repair The order.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_alt(repair $repair): bool {
        [$part, $number] = self::locate($repair->locator);
        $xpath = $this->slide($part);
        $properties = $xpath?->query(self::DRAWINGS)->item($number);
        if (!$properties) {
            return false;
        }
        self::describe($xpath, $properties, $repair->value);
        $this->package->touch($part);
        return true;
    }

    /**
     * Marks the first row of a table as its header.
     *
     * @param string $locator Place of the table.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_table_header(string $locator): bool {
        [$part, $number] = self::locate($locator);
        $xpath = $this->slide($part);
        $table = $xpath?->query(self::TABLES)->item($number);
        if (!$table) {
            return false;
        }
        $properties = self::first($xpath, 'a:tblPr', $table)
            ?? $table->insertBefore($table->ownerDocument->createElementNS(self::NS['a'], 'a:tblPr'), $table->firstChild);
        $properties->setAttribute('firstRow', '1');
        $this->package->touch($part);
        return true;
    }

    /**
     * Gives a slide a title. An empty title box is filled. Without one, the title is put just above the slide: screen
     * readers and the list of slides know it, and nothing moves on the slide.
     *
     * @param string $locator The slide.
     * @param string $title The title.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_slide_title(string $locator, string $title): bool {
        [$part] = self::locate($locator);
        $xpath = $this->slide($part);
        $tree = $xpath ? self::first($xpath, '/p:sld/p:cSld/p:spTree') : null;
        if (!$tree || $title === '') {
            return false;
        }
        $box = self::first($xpath, self::TITLES);
        if ($box) {
            // The box is empty and may show a prompt in the editor only. Move it out as well, so that the slide
            // looks the same as before.
            $this->allow_text($part, $xpath->query('.//text()', $box)->length);
            $box->parentNode->removeChild($box);
        }
        $highest = 0;
        foreach ($xpath->query('/descendant::p:cNvPr/@id') as $id) {
            $highest = max($highest, (int) $id->nodeValue);
        }
        $a = 'xmlns:a="' . self::NS['a'] . '" xmlns:p="' . self::NS['p'] . '"';
        $new = package::parse('<p:sp ' . $a . '><p:nvSpPr><p:cNvPr id="' . ($highest + 1) . '" name="Title ' . ($highest + 1)
            . '"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="title"/></p:nvPr></p:nvSpPr><p:spPr><a:xfrm>'
            . '<a:off x="0" y="' . self::OUTSIDE . '"/><a:ext cx="6096000" cy="720000"/></a:xfrm></p:spPr><p:txBody><a:bodyPr>'
            . '<a:normAutofit/></a:bodyPr><a:lstStyle/><a:p><a:r><a:t/></a:r></a:p></p:txBody></p:sp>', 'title');
        $node = $tree->ownerDocument->importNode($new->documentElement, true);
        // Screen readers follow the order in the file, so the title comes first.
        self::insert($tree, $node, ['sp', 'grpSp', 'graphicFrame', 'cxnSp', 'pic', 'contentPart', 'AlternateContent', 'extLst']);
        self::first($xpath, './/a:t', $node)->textContent = $title;
        $this->allow_text($part, 1);
        $this->package->touch($part);
        return true;
    }
}
