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
 * OpenDocument files of LibreOffice and OpenOffice: texts, slides and sheets.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class open_document extends zip_document implements readable {
    /** @var string[] Namespaces, the same prefixes as in the standard. */
    private const NS = [
        'office' => 'urn:oasis:names:tc:opendocument:xmlns:office:1.0',
        'text' => 'urn:oasis:names:tc:opendocument:xmlns:text:1.0',
        'table' => 'urn:oasis:names:tc:opendocument:xmlns:table:1.0',
        'draw' => 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0',
        'style' => 'urn:oasis:names:tc:opendocument:xmlns:style:1.0',
        'fo' => 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0',
        'svg' => 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0',
        'presentation' => 'urn:oasis:names:tc:opendocument:xmlns:presentation:1.0',
        'manifest' => 'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0',
        'meta' => 'urn:oasis:names:tc:opendocument:xmlns:meta:1.0',
        'dc' => 'http://purl.org/dc/elements/1.1/',
        'xlink' => 'http://www.w3.org/1999/xlink',
        'loext' => 'urn:org:documentfoundation:names:experimental:office:xmlns:loext:1.0',
    ];

    /** @var string Part with the content. */
    private const CONTENT = 'content.xml';

    /** @var string Frames with a picture or an embedded object such as a chart. */
    private const DRAWINGS = '/descendant::draw:frame[draw:image or draw:object][not(ancestor::presentation:notes)]';

    /** @var string The same pictures, together with the slides they are on. */
    private const SLIDES_AND_DRAWINGS = '/descendant::*[self::draw:page or self::draw:frame[draw:image or draw:object]]'
        . '[not(ancestor::presentation:notes)]';

    /** @var string[][] Attributes with the language and the country, by kind of writing. */
    private const SLOTS = [
        'latin' => ['fo:language', 'fo:country'],
        'asian' => ['style:language-asian', 'style:country-asian'],
        'complex' => ['style:language-complex', 'style:country-complex'],
    ];

    /** @var string Tables in texts with more than one row and column. */
    private const TABLES = '/office:document-content/office:body/office:text/descendant::table:table'
        . '[count(.//table:table-row) > 1][count(.//table:table-row[1]/table:table-cell) > 1][not(.//table:table)]';

    /** @var bool[]|null Names of the styles that mark decoration. */
    private ?array $decorative = null;

    #[\Override]
    public function inspect(): report {
        $this->refuse_encrypted();
        $xpath = $this->query(self::CONTENT);
        $body = self::first($xpath, '/office:document-content/office:body/*');
        $format = ['text' => 'word', 'presentation' => 'slides', 'spreadsheet' => 'sheet', 'drawing' => 'slides'];
        if (!$body || !isset($format[$body->localName])) {
            throw new unreadable_exception('unsupported', 'kind of OpenDocument');
        }
        $report = new report($format[$body->localName], false, $this->is_signed());
        $suggestion = '';
        $text = $report->format === 'sheet' ? '' : self::plain_text($xpath);
        if ($report->format === 'word') {
            $suggestion = $this->check_headings($report, $xpath, $text);
            $this->check_tables($report, $xpath);
        } else if ($report->format === 'slides') {
            $suggestion = $this->check_slides($report, $xpath);
        }
        self::check_title($report, $this->title(), $suggestion);
        if ($report->format !== 'sheet') {
            self::check_language($report, $this->noted_language(language::detect($text)), $text);
        }
        $pictures = 0;
        $slides = 0;
        foreach ($xpath->query(self::SLIDES_AND_DRAWINGS) as $node) {
            if ($node->localName === 'page') {
                $slides++;
            } else {
                $this->check_frame($report, $xpath, $node, $pictures++, $slides);
            }
        }
        $report->set_fact('pictures', $pictures);
        return $report;
    }

    #[\Override]
    public function read(reading $reading): void {
        $this->refuse_encrypted();
        $xpath = $this->query(self::CONTENT);
        $slides = 0;
        // A table is read as a whole, and a text inside of a frame belongs to the paragraph with the frame.
        $blocks = '/office:document-content/office:body/*[self::office:text or self::office:presentation or self::office:drawing]'
            . '/descendant::*[self::text:h or self::text:p or self::table:table or self::draw:page'
            . ' or self::draw:frame[draw:image or draw:object]]'
            . '[not(ancestor::office:annotation or ancestor::presentation:notes or ancestor::table:table)]';
        foreach ($xpath->query($blocks) as $block) {
            $istitle = $xpath->evaluate('boolean(ancestor::draw:frame[@presentation:class="title"] or ancestor::text:p)', $block);
            $more = match ($block->localName) {
                'page' => $reading->add(
                    reading::SLIDE,
                    self::first($xpath, './/draw:frame[@presentation:class="title"]', $block)?->textContent ?? '',
                    ++$slides
                ),
                'table' => $this->read_table($reading, $xpath, $block),
                'frame' => $this->is_decoration($xpath, $block) || $reading->add(
                    reading::PICTURE,
                    self::text_of($xpath, 'svg:title | svg:desc', $block, ' ')
                ),
                'h' => $reading->add(
                    reading::HEADING,
                    $block->textContent,
                    (int) ($block->getAttributeNS(self::NS['text'], 'outline-level') ?: 1)
                ),
                default => $istitle || $reading->add(reading::TEXT, self::text_of($xpath, './/text()'
                    . '[not(ancestor::svg:title or ancestor::svg:desc or ancestor::office:annotation)]', $block)),
            };
            if (!$more) {
                return;
            }
        }
    }

    /**
     * Joins the text of some nodes.
     *
     * @param \DOMXPath $xpath XPath of the content.
     * @param string $query The nodes.
     * @param \DOMElement $context Where to start.
     * @param string $glue Text between two nodes.
     * @return string
     */
    private static function text_of(\DOMXPath $xpath, string $query, \DOMElement $context, string $glue = ''): string {
        $texts = [];
        foreach ($xpath->query($query, $context) as $node) {
            $texts[] = $node->textContent;
        }
        return implode($glue, $texts);
    }

    /**
     * Reads a table row by row.
     *
     * @param reading $reading The list of lines.
     * @param \DOMXPath $xpath XPath of the content.
     * @param \DOMElement $table The table.
     * @return bool Whether more lines are wanted.
     */
    private function read_table(reading $reading, \DOMXPath $xpath, \DOMElement $table): bool {
        $rows = [];
        foreach ($xpath->query('.//table:table-row', $table) as $row) {
            $cells = [];
            foreach ($xpath->query('table:table-cell', $row) as $cell) {
                $cells[] = $cell->textContent;
            }
            $rows[] = $cells;
        }
        return $reading->add_table($rows, (bool) self::first($xpath, 'table:table-header-rows', $table));
    }

    #[\Override]
    protected function apply(repair $repair): bool {
        $this->refuse_encrypted();
        return match ($repair->code) {
            repair::TITLE => $this->set_title($repair->value),
            repair::LANGUAGE => $this->set_language(language::tag($repair->value)),
            repair::PICTURE => $this->set_alt($repair),
            repair::TABLEHEADER => $this->set_table_header($repair->locator),
            default => false,
        };
    }

    /**
     * XPath of a part with all namespaces.
     *
     * @param string $part Name of the part.
     * @return \DOMXPath
     * @throws unreadable_exception
     */
    private function query(string $part): \DOMXPath {
        return $this->package->xpath($part, self::NS);
    }

    /**
     * Stops for files with a password. Their parts are there but cannot be read.
     *
     * @throws unreadable_exception
     */
    private function refuse_encrypted(): void {
        $manifest = 'META-INF/manifest.xml';
        if ($this->package->has($manifest) && self::first($this->query($manifest), '/descendant::manifest:encryption-data')) {
            throw new unreadable_exception('locked', 'password');
        }
    }

    /**
     * Text of the document without notes and comments.
     *
     * @param \DOMXPath $xpath XPath of the content.
     * @return string
     */
    private static function plain_text(\DOMXPath $xpath): string {
        // One query for both: joining two long lists with "|" compares each node with all others.
        $query = '/descendant::office:body/descendant::*[self::text:p or self::text:h][not(ancestor::office:annotation)]';
        $text = '';
        foreach ($xpath->query($query) as $paragraph) {
            $text .= $paragraph->textContent . "\n";
        }
        return $text;
    }

    /**
     * Title in the properties of the file.
     *
     * @return string
     * @throws unreadable_exception
     */
    private function title(): string {
        if (!$this->package->has('meta.xml')) {
            return '';
        }
        return self::first($this->query('meta.xml'), '/office:document-meta/office:meta/dc:title')?->textContent ?? '';
    }

    /**
     * Language of the default style.
     *
     * @param string $heard Language of the words. There is one place for each of three kinds of writing.
     * @return string
     * @throws unreadable_exception
     */
    private function noted_language(string $heard): string {
        [$language, $country] = self::SLOTS[language::kind($heard)];
        $query = "/descendant::office:styles/style:default-style/style:text-properties[@$language != 'none']";
        $style = $this->package->has('styles.xml') ? self::first($this->query('styles.xml'), $query) : null;
        if (!$style) {
            return '';
        }
        $country = $style->getAttribute($country);
        return $style->getAttribute($language) . ($country === '' || $country === 'none' ? '' : '-' . $country);
    }

    /**
     * Looks at the headings of a text.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the content.
     * @param string $text Text of the document.
     * @return string The first heading.
     */
    private function check_headings(report $report, \DOMXPath $xpath, string $text): string {
        $last = 0;
        $first = '';
        $headings = $xpath->query('/descendant::office:text/descendant::text:h');
        foreach ($headings as $index => $heading) {
            $level = (int) ($heading->getAttributeNS(self::NS['text'], 'outline-level') ?: 1);
            $first = $first === '' ? trim($heading->textContent) : $first;
            if ($last > 0 && $level > $last + 1) {
                $context = wording::excerpt($heading->textContent);
                $report->add(new finding('headingjump', finding::HINT, '', '', $context, '', $index + 1));
            }
            $last = $level;
        }
        $words = wording::count_words($text);
        if ($headings->length === 0 && $words > 600) {
            $report->add(new finding('noheadings', finding::BARRIER));
        }
        $report->set_fact('words', $words);
        $report->set_fact('headings', $headings->length);
        return $first;
    }

    /**
     * Looks for tables without a header row.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the content.
     */
    private function check_tables(report $report, \DOMXPath $xpath): void {
        $tables = $xpath->query(self::TABLES);
        foreach ($tables as $index => $table) {
            if (!self::first($xpath, 'table:table-header-rows', $table)) {
                $row = self::first($xpath, './/table:table-row', $table);
                $words = [];
                foreach ($xpath->query('table:table-cell', $row) as $cell) {
                    $words[] = $cell->textContent;
                }
                $report->add(new finding(
                    'tablenoheader',
                    finding::HURDLE,
                    repair::TABLEHEADER,
                    self::CONTENT . '#' . $index,
                    wording::excerpt(implode(' ', $words))
                ));
            }
        }
        $report->set_fact('tables', $tables->length);
    }

    /**
     * Looks at the titles of slides.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the content.
     * @return string Title of the first slide.
     */
    private function check_slides(report $report, \DOMXPath $xpath): string {
        $first = '';
        $slides = $xpath->query('/descendant::office:body/*/draw:page');
        foreach ($slides as $index => $slide) {
            $box = self::first($xpath, './/draw:frame[@presentation:class="title"]', $slide);
            $title = $box ? trim($box->textContent) : '';
            $first = $index === 0 ? $title : $first;
            if ($title === '') {
                $report->add(new finding('slidenotitle', finding::BARRIER, '', '', '', '', $index + 1));
            }
        }
        $report->set_fact('slides', $slides->length);
        return $first;
    }

    /**
     * Whether a picture is marked as decoration.
     *
     * @param \DOMXPath $xpath XPath of the content.
     * @param \DOMElement $frame The frame of the picture.
     * @return bool
     */
    private function is_decoration(\DOMXPath $xpath, \DOMElement $frame): bool {
        if ($this->decorative === null) {
            $this->decorative = [];
            $styles = '/descendant::office:automatic-styles/style:style[style:graphic-properties/@loext:decorative="true"]';
            foreach ($xpath->query($styles) as $style) {
                $this->decorative[$style->getAttributeNS(self::NS['style'], 'name')] = true;
            }
        }
        return isset($this->decorative[$frame->getAttributeNS(self::NS['draw'], 'style-name')]);
    }

    /**
     * Looks at the description of a picture or object.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the content.
     * @param \DOMElement $frame The frame.
     * @param int $index Number of the frame.
     * @param int $position Number of the slide, 0 in a text.
     */
    private function check_frame(report $report, \DOMXPath $xpath, \DOMElement $frame, int $index, int $position): void {
        if ($this->is_decoration($xpath, $frame)) {
            return;
        }
        $alt = self::first($xpath, 'svg:title', $frame)?->textContent ?? '';
        $description = self::first($xpath, 'svg:desc', $frame)?->textContent ?? '';
        $image = self::first($xpath, 'draw:image[@xlink:href]', $frame)?->getAttributeNS(self::NS['xlink'], 'href') ?? '';
        $image = preg_replace('~^\./~', '', $image);
        self::check_alt(
            $report,
            trim($alt . ' ' . $description),
            self::CONTENT . '#' . $index,
            wording::excerpt($frame->getAttributeNS(self::NS['draw'], 'name')),
            $position,
            $this->package->has($image) ? $image : ''
        );
    }

    /**
     * Writes the title into the properties.
     *
     * @param string $title The title.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_title(string $title): bool {
        $meta = $this->package->has('meta.xml') ? self::first($this->query('meta.xml'), '/office:document-meta/office:meta') : null;
        if ($title === '' || !$meta) {
            return false;
        }
        $node = self::first($this->query('meta.xml'), 'dc:title', $meta);
        $this->allow_text('meta.xml', 1);
        if (!$node) {
            $node = $meta->appendChild($meta->ownerDocument->createElementNS(self::NS['dc'], 'dc:title'));
        }
        $node->textContent = $title;
        $this->package->touch('meta.xml');
        return true;
    }

    /**
     * Sets the language of all default styles. Text with a language of its own keeps it.
     *
     * @param string $tag Language tag.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_language(string $tag): bool {
        if ($tag === '' || !$this->package->has('styles.xml')) {
            return false;
        }
        $xpath = $this->query('styles.xml');
        $styles = $xpath->query('/descendant::office:styles/style:default-style[style:text-properties]');
        foreach ($styles as $style) {
            $properties = self::first($xpath, 'style:text-properties', $style);
            foreach ([language::base($tag), language::country($tag) ?: 'none'] as $number => $value) {
                $name = self::SLOTS[language::kind($tag)][$number];
                $properties->setAttributeNS(self::NS[strtok($name, ':')], $name, $value);
            }
        }
        if ($styles->length > 0) {
            $this->package->touch('styles.xml');
        }
        return $styles->length > 0;
    }

    /**
     * Describes a picture. Marking one as decoration is not possible in the standard, so an empty text is refused.
     *
     * @param repair $repair The order.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_alt(repair $repair): bool {
        [$part, $number] = self::locate($repair->locator);
        $xpath = $this->query(self::CONTENT);
        $frame = $part === self::CONTENT ? $xpath->query(self::DRAWINGS)->item($number) : null;
        if (!$frame || $repair->value === '') {
            return false;
        }
        foreach (iterator_to_array($xpath->query('svg:title | svg:desc', $frame)) as $old) {
            $this->allow_text(self::CONTENT, $xpath->query('.//text()', $old)->length);
            $frame->removeChild($old);
        }
        $title = $frame->ownerDocument->createElementNS(self::NS['svg'], 'svg:title');
        $title->textContent = $repair->value;
        $this->allow_text(self::CONTENT, 1);
        self::insert($frame, $title, ['contour-polygon', 'contour-path']);
        $this->package->touch(self::CONTENT);
        return true;
    }

    /**
     * Turns the first row of a table into a header row.
     *
     * @param string $locator Place of the table.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_table_header(string $locator): bool {
        [$part, $number] = self::locate($locator);
        $xpath = $this->query(self::CONTENT);
        $table = $part === self::CONTENT ? $xpath->query(self::TABLES)->item($number) : null;
        $row = $table ? self::first($xpath, 'table:table-row[1]', $table) : null;
        if (!$row || (int) $row->getAttributeNS(self::NS['table'], 'number-rows-repeated') > 1) {
            return false;
        }
        $header = $table->insertBefore($table->ownerDocument->createElementNS(self::NS['table'], 'table:table-header-rows'), $row);
        $header->appendChild($row);
        $this->package->touch(self::CONTENT);
        return true;
    }
}
