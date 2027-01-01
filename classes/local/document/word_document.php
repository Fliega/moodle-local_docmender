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
 * Word files.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class word_document extends ooxml_document implements readable {
    /** @var int Words from which a text needs headings. */
    private const LONGTEXT = 600;

    /** @var string Drawings that show something, without text boxes and without the copy for old programs. */
    private const DRAWINGS = '/descendant::wp:docPr[not(ancestor::mc:Fallback)]';

    /** @var string What makes a drawing a picture, looked for inside of it. */
    private const SHOWN = 'boolean(.//pic:pic or .//c:chart or .//dgm:relIds)';

    /** @var string Pictures in the format of Word 2003 and older. */
    private const OLDPICTURES = '/descendant::v:shape[v:imagedata][not(ancestor::mc:Fallback)]';

    /** @var string Tables with more than one row and column that do not hold another table. */
    private const TABLES = '/descendant::w:tbl[count(w:tr) > 1][w:tr[1][count(w:tc) > 1]][not(.//w:tbl)]';

    /** @var string Links with text. */
    private const LINKS = '/descendant::w:hyperlink[w:r/w:t]';

    /** @var string Paragraphs, without the copy of text boxes for old programs. */
    private const PARAGRAPHS = '/descendant::w:p[not(ancestor::mc:Fallback)]';

    /** @var string[] Elements that have to come after the outline level in the properties of a paragraph. */
    private const AFTEROUTLINE = ['divId', 'cnfStyle', 'rPr', 'sectPr', 'pPrChange'];

    /** @var string[] Attribute with the language, by kind of writing. */
    private const SLOTS = ['latin' => 'val', 'asian' => 'eastAsia', 'complex' => 'bidi'];

    /** @var string[] Elements that have to come after the language in the properties of a run. */
    private const AFTERLANG = ['eastAsianLayout', 'specVanish', 'oMath', 'rPrChange'];

    /** @var int[]|null Heading level by id of the style. */
    private ?array $levels = null;

    #[\Override]
    public function inspect(): report {
        $report = new report('word', true, $this->is_signed());
        $main = $this->main();
        $xpath = $this->query($main);
        if (!self::first($xpath, '/w:document/w:body')) {
            throw new unreadable_exception('damaged', 'no text body');
        }
        $text = '';
        foreach ($xpath->query(self::PARAGRAPHS) as $paragraph) {
            $text .= self::words($xpath, './/w:t', $paragraph) . "\n";
        }
        self::check_language($report, $this->noted_language($xpath, language::detect($text)), $text);
        $firstheading = $this->check_headings($report, $xpath, $main, $text);
        self::check_title($report, $this->title(), $firstheading);
        foreach ($this->text_parts() as $part) {
            $this->check_pictures($report, $part);
        }
        $this->check_tables($report, $xpath, $main);
        $this->check_links($report, $xpath, $main);
        $report->set_fact('words', wording::count_words($text));
        $pictures = count(self::drawings($xpath)) + $xpath->query(self::OLDPICTURES)->length;
        $report->set_fact('pictures', $pictures);
        $report->set_fact('tables', $xpath->query(self::TABLES)->length);
        return $report;
    }

    #[\Override]
    public function read(reading $reading): void {
        $xpath = $this->query($this->main());
        $blocks = '/w:document/w:body/descendant::*[self::w:p or self::w:tbl]'
            . '[not(ancestor::w:tbl or ancestor::w:p or ancestor::mc:Fallback)]';
        foreach ($xpath->query($blocks) as $block) {
            if ($block->localName === 'tbl') {
                $rows = [];
                foreach ($xpath->query('w:tr', $block) as $row) {
                    $cells = [];
                    foreach ($xpath->query('w:tc', $row) as $cell) {
                        $cells[] = self::words($xpath, './/w:t', $cell, ' ');
                    }
                    $rows[] = $cells;
                }
                $more = $reading->add_table($rows, self::has_header($xpath, $block));
            } else {
                $level = $this->level_of($xpath, $block);
                $words = self::words($xpath, './/w:t[not(ancestor::mc:Fallback)]', $block);
                $more = $reading->add($level > 0 ? reading::HEADING : reading::TEXT, $words, $level);
            }
            foreach (self::drawings($xpath, $block) as $properties) {
                if ($more && !self::is_decorative($xpath, $properties)) {
                    $more = $reading->add(reading::PICTURE, $properties->getAttribute('descr'));
                }
            }
            foreach ($xpath->query('.' . self::OLDPICTURES, $block) as $shape) {
                $more = $more && $reading->add(reading::PICTURE, $shape->getAttribute('alt'));
            }
            if (!$more) {
                return;
            }
        }
    }

    /**
     * Properties of all drawings that show something, in the order of the document.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param \DOMElement|null $block Only inside of this element.
     * @return \DOMElement[]
     * @throws unreadable_exception
     */
    private static function drawings(\DOMXPath $xpath, ?\DOMElement $block = null): array {
        $found = [];
        // A drawing has its properties once. A file can claim that there are ten thousand.
        $known = new \SplObjectStorage();
        foreach ($xpath->query(($block ? '.' : '') . self::DRAWINGS, $block) as $properties) {
            patience::check();
            $drawing = $properties->parentNode;
            if (isset($known[$drawing])) {
                continue;
            }
            $known[$drawing] = true;
            if ($xpath->evaluate(self::SHOWN, $drawing)) {
                $found[] = $properties;
            }
        }
        return $found;
    }

    /**
     * Whether the first row of a table is marked as its header.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param \DOMElement $table The table.
     * @return bool
     */
    private static function has_header(\DOMXPath $xpath, \DOMElement $table): bool {
        $mark = self::first($xpath, 'w:tr[1]/w:trPr/w:tblHeader', $table);
        return $mark && !in_array($mark->getAttributeNS(self::NS['w'], 'val'), ['0', 'false', 'off'], true);
    }

    #[\Override]
    protected function apply(repair $repair): bool {
        return match ($repair->code) {
            repair::TITLE => $this->set_title($repair->value),
            repair::LANGUAGE => $this->set_language(language::tag($repair->value)),
            repair::PICTURE => $this->set_alt($repair),
            repair::TABLEHEADER => $this->set_table_header($repair->locator),
            repair::HEADING => $this->set_heading($repair->locator, (int) $repair->value),
            repair::LINKTEXT => $this->set_link_text($repair->locator, $repair->value),
            default => false,
        };
    }

    /**
     * The parts with text: the document itself, headers, footers and notes.
     *
     * @return string[]
     * @throws unreadable_exception
     */
    private function text_parts(): array {
        $parts = [$this->main()];
        foreach ($this->relations($this->main()) as $relation) {
            $withtext = preg_match('~/(header|footer|footnotes|endnotes)$~', $relation['type']);
            if ($withtext && $this->package->has($relation['target'])) {
                $parts[] = $relation['target'];
            }
        }
        return array_values(array_unique($parts));
    }

    /**
     * The language most of the text is marked with.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param string $heard Language of the words. Word looks it up in one of three places, depending on the writing.
     * @return string
     * @throws unreadable_exception
     */
    private function noted_language(\DOMXPath $xpath, string $heard): string {
        $name = self::SLOTS[language::kind($heard)];
        $default = $this->default_language($name);
        $letters = [];
        foreach ($xpath->query('/descendant::w:r[w:t][not(ancestor::mc:Fallback)]') as $run) {
            $lang = self::first($xpath, "w:rPr/w:lang[@w:$name]", $run)?->getAttributeNS(self::NS['w'], $name) ?: $default;
            $letters[$lang] = ($letters[$lang] ?? 0) + strlen(self::words($xpath, 'w:t', $run));
        }
        arsort($letters);
        return (string) (array_key_first($letters) ?? $default);
    }

    /**
     * The language in the default settings of the styles.
     *
     * @param string $name Attribute for the kind of writing.
     * @return string
     * @throws unreadable_exception
     */
    private function default_language(string $name): string {
        $styles = $this->related($this->main(), '/styles');
        if ($styles === '') {
            return '';
        }
        $lang = self::first($this->query($styles), '/w:styles/w:docDefaults/w:rPrDefault/w:rPr/w:lang');
        return $lang ? $lang->getAttributeNS(self::NS['w'], $name) : '';
    }

    /**
     * Heading level of each style, also of own styles that are based on a heading.
     *
     * @return int[]
     * @throws unreadable_exception
     */
    private function heading_levels(): array {
        if ($this->levels !== null) {
            return $this->levels;
        }
        $this->levels = [];
        $part = $this->related($this->main(), '/styles');
        if ($part === '') {
            return $this->levels;
        }
        $xpath = $this->query($part);
        $styles = [];
        foreach ($xpath->query('/w:styles/w:style[@w:type="paragraph"]') as $style) {
            $value = static fn(string $query): string =>
                self::first($xpath, $query, $style)?->getAttributeNS(self::NS['w'], 'val') ?? '';
            $styles[$style->getAttributeNS(self::NS['w'], 'styleId')] = [
                'name' => $value('w:name'), 'base' => $value('w:basedOn'), 'outline' => $value('w:pPr/w:outlineLvl'),
            ];
        }
        foreach (array_keys($styles) as $id) {
            $level = 0;
            // The number of steps is limited, because a broken file can have styles based on each other in a circle.
            for ($at = $id, $i = 0; isset($styles[$at]) && $level === 0 && $i < 12; $at = $styles[$at]['base'], $i++) {
                if (preg_match('/^heading ([1-9])$/i', $styles[$at]['name'], $match)) {
                    $level = (int) $match[1];
                } else if ($styles[$at]['outline'] !== '') {
                    $level = (int) $styles[$at]['outline'] + 1;
                    break;
                }
            }
            $this->levels[$id] = $level >= 1 && $level <= 9 ? $level : 0;
        }
        return $this->levels;
    }

    /**
     * Heading level of a paragraph.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param \DOMElement $paragraph The paragraph.
     * @return int 0 for normal text.
     * @throws unreadable_exception
     */
    private function level_of(\DOMXPath $xpath, \DOMElement $paragraph): int {
        $own = self::first($xpath, 'w:pPr/w:outlineLvl', $paragraph);
        if ($own) {
            $level = (int) $own->getAttributeNS(self::NS['w'], 'val') + 1;
            return $level <= 9 ? $level : 0;
        }
        $style = self::first($xpath, 'w:pPr/w:pStyle', $paragraph);
        return $style ? ($this->heading_levels()[$style->getAttributeNS(self::NS['w'], 'val')] ?? 0) : 0;
    }

    /**
     * Looks at the headings: none at all, left out levels, and bold lines that only look like one.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the document.
     * @param string $part Name of the part.
     * @param string $text Text of the document.
     * @return string The first heading or the title on the page, as a suggestion for the title.
     * @throws unreadable_exception
     */
    private function check_headings(report $report, \DOMXPath $xpath, string $part, string $text): string {
        $last = 0;
        $number = 0;
        $suggestion = '';
        foreach ($xpath->query(self::PARAGRAPHS) as $index => $paragraph) {
            $level = $this->level_of($xpath, $paragraph);
            $words = trim(self::words($xpath, './/w:t', $paragraph));
            if ($words === '') {
                continue;
            }
            $looks = $level === 0 && $this->looks_like_heading($xpath, $paragraph, $words);
            if ($suggestion === '' && ($level > 0 || $looks || $this->is_page_title($xpath, $paragraph))) {
                $suggestion = $words;
            }
            if ($level > 0) {
                $number++;
                if ($last > 0 && $level > $last + 1) {
                    $context = wording::excerpt($words);
                    $report->add(new finding('headingjump', finding::HINT, '', '', $context, '', $number));
                }
                $last = $level;
            } else if ($looks) {
                $guess = (string) max(1, min(6, $last + ($last === 0 ? 1 : 0)));
                $report->add(new finding(
                    'fakeheading',
                    finding::HURDLE,
                    repair::HEADING,
                    $part . '#' . $index,
                    wording::excerpt($words),
                    $guess
                ));
            }
        }
        if ($number === 0 && wording::count_words($text) > self::LONGTEXT) {
            $report->add(new finding('noheadings', finding::BARRIER));
        }
        $report->set_fact('headings', $number);
        return $suggestion;
    }

    /**
     * Whether a paragraph has the style for the title on the first page.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param \DOMElement $paragraph The paragraph.
     * @return bool
     */
    private function is_page_title(\DOMXPath $xpath, \DOMElement $paragraph): bool {
        $style = self::first($xpath, 'w:pPr/w:pStyle', $paragraph)?->getAttributeNS(self::NS['w'], 'val') ?? '';
        return in_array(strtolower($style), ['title', 'titel', 'titre', 'ttulo', 'titolo'], true);
    }

    /**
     * Whether a paragraph is a short bold line above normal text.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param \DOMElement $paragraph The paragraph.
     * @param string $words Its text.
     * @return bool
     */
    private function looks_like_heading(\DOMXPath $xpath, \DOMElement $paragraph, string $words): bool {
        $body = $paragraph->parentNode->localName === 'body';
        $isline = wording::width($words) <= 80 && wording::has_word($words) && !preg_match('/[.,;:!。，；：！،؛۔।]$/u', $words);
        if (!$body || !$isline) {
            return false;
        }
        if (!self::all_bold($xpath, $paragraph) || self::first($xpath, 'w:pPr/w:numPr', $paragraph)) {
            return false;
        }
        for ($next = $paragraph->nextSibling; $next; $next = $next->nextSibling) {
            $text = $next instanceof \DOMElement && $next->localName === 'p' ? trim(self::words($xpath, './/w:t', $next)) : '';
            if ($text !== '') {
                // Two bold lines in a row are rather an address or a cover page.
                return !self::all_bold($xpath, $next) && wording::width($text) > 40;
            }
            if ($next instanceof \DOMElement && $next->localName === 'tbl') {
                return false;
            }
        }
        return false;
    }

    /**
     * Whether every run with text is bold.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param \DOMElement $paragraph The paragraph.
     * @return bool
     */
    private static function all_bold(\DOMXPath $xpath, \DOMElement $paragraph): bool {
        // Arabic and Hebrew runs have a switch of their own for bold.
        $isbold = '[not(@w:val) or @w:val="1" or @w:val="true" or @w:val="on"]';
        $plain = "w:r[w:t[normalize-space()]][not(w:rPr/w:b$isbold) and not(w:rPr[w:rtl]/w:bCs$isbold)]";
        return $xpath->query('w:r/w:t[normalize-space()]', $paragraph)->length > 0
            && $xpath->query($plain, $paragraph)->length === 0;
    }

    /**
     * Looks at the descriptions of pictures, charts and diagrams.
     *
     * @param report $report The report.
     * @param string $part Name of the part.
     * @throws unreadable_exception
     */
    private function check_pictures(report $report, string $part): void {
        $xpath = $this->query($part);
        foreach (self::drawings($xpath) as $index => $properties) {
            if (!self::is_decorative($xpath, $properties)) {
                $image = $this->image_of($xpath, $part, $properties->parentNode);
                $alt = $properties->getAttribute('descr');
                self::check_alt($report, $alt, $part . '#' . $index, $this->around($xpath, $properties), 0, $image);
            }
        }
        foreach ($xpath->query(self::OLDPICTURES) as $index => $shape) {
            $id = self::first($xpath, 'v:imagedata', $shape)->getAttributeNS(self::NS['r'], 'id');
            $image = $this->relations($part)[$id]['target'] ?? '';
            $context = $this->around($xpath, $shape);
            self::check_alt($report, $shape->getAttribute('alt'), $part . '!vml#' . $index, $context, 0, $image);
        }
    }

    /**
     * Text next to a picture, so that a person knows which one is meant.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param \DOMElement $node Node inside of the picture.
     * @return string
     */
    private function around(\DOMXPath $xpath, \DOMElement $node): string {
        $paragraph = self::first($xpath, 'ancestor::w:p[1]', $node);
        // The caption is mostly below, the sentence about the picture above.
        foreach (['nextSibling', 'previousSibling'] as $direction) {
            for ($at = $paragraph, $i = 0; $at && $i < 5; $at = $at->{$direction}, $i++) {
                if ($at instanceof \DOMElement && $at->localName !== 'p') {
                    break;
                }
                $text = $at instanceof \DOMElement ? trim(self::words($xpath, './/w:t', $at)) : '';
                if ($text !== '') {
                    return wording::excerpt($text);
                }
            }
        }
        return '';
    }

    /**
     * Looks for tables without a header row.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the document.
     * @param string $part Name of the part.
     */
    private function check_tables(report $report, \DOMXPath $xpath, string $part): void {
        foreach ($xpath->query(self::TABLES) as $index => $table) {
            if (!self::has_header($xpath, $table)) {
                $context = wording::excerpt(self::words($xpath, 'w:tr[1]//w:t', $table, ' '));
                $report->add(new finding('tablenoheader', finding::HURDLE, repair::TABLEHEADER, $part . '#' . $index, $context));
            }
        }
    }

    /**
     * Looks for links that do not say where they lead.
     *
     * @param report $report The report.
     * @param \DOMXPath $xpath XPath of the document.
     * @param string $part Name of the part.
     */
    private function check_links(report $report, \DOMXPath $xpath, string $part): void {
        foreach ($xpath->query(self::LINKS) as $index => $link) {
            $text = self::words($xpath, 'w:r/w:t', $link);
            if (wording::empty_link($text)) {
                $context = wording::excerpt($text);
                $report->add(new finding('linktext', finding::HURDLE, repair::LINKTEXT, $part . '#' . $index, $context));
            }
        }
    }

    /**
     * Sets the language of the document, and of paragraphs whose words fit it. Quotations in other languages stay.
     *
     * @param string $tag Language tag.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_language(string $tag): bool {
        $styles = $this->related($this->main(), '/styles');
        if ($tag === '' || $styles === '') {
            return false;
        }
        $name = self::SLOTS[language::kind($tag)];
        $old = $this->default_language($name);
        $this->set_default_language($styles, $tag);
        $part = $this->main();
        $xpath = $this->query($part);
        foreach ($xpath->query(self::PARAGRAPHS) as $paragraph) {
            $heard = language::detect(self::words($xpath, './/w:t', $paragraph), 3);
            $foreign = $heard !== '' && !language::fits($tag, $heard);
            foreach ($xpath->query('w:r[w:t] | w:hyperlink/w:r[w:t]', $paragraph) as $run) {
                $lang = self::first($xpath, "w:rPr/w:lang[@w:$name]", $run);
                if ($foreign && !$lang && $old !== '' && language::fits($old, $heard)) {
                    // This text was right by the old default and has to say so itself from now on.
                    $this->mark_run($xpath, $run, $old);
                } else if (!$foreign && $lang) {
                    if (language::base($lang->getAttributeNS(self::NS['w'], $name)) !== language::base($tag)) {
                        $lang->setAttributeNS(self::NS['w'], 'w:' . $name, $tag);
                        $this->package->touch($part);
                    }
                }
            }
        }
        return true;
    }

    /**
     * Notes the language of one run.
     *
     * @param \DOMXPath $xpath XPath of the document.
     * @param \DOMElement $run The run.
     * @param string $tag Language tag.
     * @throws unreadable_exception
     */
    private function mark_run(\DOMXPath $xpath, \DOMElement $run, string $tag): void {
        $dom = $run->ownerDocument;
        $properties = self::first($xpath, 'w:rPr', $run);
        if (!$properties) {
            $properties = $run->insertBefore($dom->createElementNS(self::NS['w'], 'w:rPr'), $run->firstChild);
        }
        $lang = self::first($xpath, 'w:lang', $properties);
        if (!$lang) {
            $lang = $dom->createElementNS(self::NS['w'], 'w:lang');
            self::insert($properties, $lang, self::AFTERLANG);
        }
        $lang->setAttributeNS(self::NS['w'], 'w:' . self::SLOTS[language::kind($tag)], $tag);
        $this->package->touch($this->main());
    }

    /**
     * Writes the language into the default settings of the styles.
     *
     * @param string $part Name of the part with the styles.
     * @param string $tag Language tag.
     * @throws unreadable_exception
     */
    private function set_default_language(string $part, string $tag): void {
        $xpath = $this->query($part);
        $dom = $this->package->dom($part);
        $node = $dom->documentElement;
        foreach (['w:docDefaults', 'w:rPrDefault', 'w:rPr'] as $name) {
            $child = self::first($xpath, $name, $node);
            $node = $child ?? $node->insertBefore($dom->createElementNS(self::NS['w'], $name), $node->firstChild);
        }
        $lang = self::first($xpath, 'w:lang', $node);
        if (!$lang) {
            $lang = $dom->createElementNS(self::NS['w'], 'w:lang');
            self::insert($node, $lang, self::AFTERLANG);
        }
        $lang->setAttributeNS(self::NS['w'], 'w:' . self::SLOTS[language::kind($tag)], $tag);
        $this->package->touch($part);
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
        $old = str_ends_with($part, '!vml');
        $part = $old ? substr($part, 0, -4) : $part;
        if (!in_array($part, $this->text_parts(), true)) {
            return false;
        }
        $xpath = $this->query($part);
        $node = $old ? $xpath->query(self::OLDPICTURES)->item($number) : (self::drawings($xpath)[$number] ?? null);
        if (!$node) {
            return false;
        }
        if ($old) {
            $node->setAttribute('alt', $repair->value);
        } else {
            self::describe($xpath, $node, $repair->value);
        }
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
        if ($part !== $this->main()) {
            return false;
        }
        $xpath = $this->query($part);
        $row = self::first($xpath, 'w:tr[1]', $xpath->query(self::TABLES)->item($number) ?? $this->package->dom($part));
        if (!$row) {
            return false;
        }
        $dom = $row->ownerDocument;
        $properties = self::first($xpath, 'w:trPr', $row);
        if (!$properties) {
            $properties = $dom->createElementNS(self::NS['w'], 'w:trPr');
            self::insert($row, $properties, ['tc', 'customXml', 'sdt', 'bookmarkStart']);
        }
        $mark = self::first($xpath, 'w:tblHeader', $properties);
        if (!$mark) {
            $mark = $properties->insertBefore($dom->createElementNS(self::NS['w'], 'w:tblHeader'), $properties->firstChild);
        }
        $mark->removeAttributeNS(self::NS['w'], 'val');
        $this->package->touch($part);
        return true;
    }

    /**
     * Gives a paragraph an outline level. It becomes a heading for the navigation and keeps its look.
     *
     * @param string $locator Place of the paragraph.
     * @param int $level 1 to 6.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_heading(string $locator, int $level): bool {
        [$part, $number] = self::locate($locator);
        if ($part !== $this->main() || $level < 1 || $level > 6) {
            return false;
        }
        $xpath = $this->query($part);
        $paragraph = $xpath->query(self::PARAGRAPHS)->item($number);
        if (!$paragraph) {
            return false;
        }
        $dom = $paragraph->ownerDocument;
        $properties = self::first($xpath, 'w:pPr', $paragraph);
        if (!$properties) {
            $properties = $paragraph->insertBefore($dom->createElementNS(self::NS['w'], 'w:pPr'), $paragraph->firstChild);
        }
        $outline = self::first($xpath, 'w:outlineLvl', $properties);
        if (!$outline) {
            $outline = $dom->createElementNS(self::NS['w'], 'w:outlineLvl');
            self::insert($properties, $outline, self::AFTEROUTLINE);
        }
        $outline->setAttributeNS(self::NS['w'], 'w:val', (string) ($level - 1));
        $this->package->touch($part);
        return true;
    }

    /**
     * Replaces the visible text of a link. The address stays.
     *
     * @param string $locator Place of the link.
     * @param string $text New text.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_link_text(string $locator, string $text): bool {
        [$part, $number] = self::locate($locator);
        if ($part !== $this->main() || $text === '') {
            return false;
        }
        $xpath = $this->query($part);
        $link = $xpath->query(self::LINKS)->item($number);
        if (!$link) {
            return false;
        }
        $nodes = $xpath->query('w:r/w:t', $link);
        foreach ($nodes as $index => $node) {
            $node->textContent = $index === 0 ? $text : '';
        }
        $this->allow_text($part, $nodes->length);
        $this->package->touch($part);
        return true;
    }
}
