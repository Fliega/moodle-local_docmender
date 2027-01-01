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
 * Reads a page of HTML in the order a screen reader does.
 *
 * The page is only read here, never written, so a parser may repair its tags.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class markup_reader {
    /** @var int Bytes that are read. A reading has an end long before. */
    private const MAXBYTES = 3000000;

    /** @var int Levels of elements inside of each other. */
    private const MAXDEPTH = 200;

    /** @var string[] Elements that are never read. */
    private const SILENT = ['script', 'style', 'head', 'template', 'noscript', 'iframe', 'object', 'select', 'textarea'];

    /** @var string[] Elements inside of a line. All others begin a new one. */
    private const INLINE = ['a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'code', 'em', 'font', 'i', 'kbd', 'mark', 'q', 's', 'small',
        'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'label', 'ruby', 'rt', 'wbr', 'del', 'ins'];

    /** @var string Text of the current line. */
    private string $line = '';

    /**
     * Constructor.
     *
     * @param reading $reading The list of lines.
     */
    public function __construct(
        /** @var reading The list of lines. */
        private readonly reading $reading
    ) {
    }

    /**
     * Reads a page.
     *
     * @param string $html The page in UTF-8.
     */
    public function read(string $html): void {
        $dom = new \DOMDocument();
        $old = libxml_use_internal_errors(true);
        $html = preg_replace('/^\s*<\?xml[^>]*\?>/', '', mb_strcut($html, 0, self::MAXBYTES, 'UTF-8'));
        $loaded = trim($html) !== '' && $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        if ($loaded && $dom->documentElement) {
            $this->walk($dom->documentElement, 0);
            $this->flush();
        }
    }

    /**
     * Ends the current line.
     *
     * @return bool Whether more lines are wanted.
     */
    private function flush(): bool {
        $line = $this->line;
        $this->line = '';
        return $this->reading->add(reading::TEXT, $line);
    }

    /**
     * Reads an element and everything in it.
     *
     * @param \DOMNode $node The element.
     * @param int $depth How deep it is.
     * @return bool Whether more lines are wanted.
     */
    private function walk(\DOMNode $node, int $depth): bool {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $this->line .= $child->data;
                continue;
            }
            $isread = $child instanceof \DOMElement && !in_array($child->localName, self::SILENT, true)
                && $child->getAttribute('aria-hidden') !== 'true' && !$child->hasAttribute('hidden');
            if ($isread && $depth < self::MAXDEPTH && !$this->element($child, $depth)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Reads one element.
     *
     * @param \DOMElement $element The element.
     * @param int $depth How deep it is.
     * @return bool Whether more lines are wanted.
     */
    private function element(\DOMElement $element, int $depth): bool {
        $name = $element->localName;
        if (in_array($name, self::INLINE, true)) {
            return $this->walk($element, $depth + 1);
        }
        if ($name === 'img' && $element->hasAttribute('alt') && trim($element->getAttribute('alt')) === '') {
            return true;
        }
        $more = $this->flush();
        if (preg_match('/^h([1-6])$/', $name, $match)) {
            return $more && $this->reading->add(reading::HEADING, $element->textContent, (int) $match[1]);
        }
        $islayout = in_array($element->getAttribute('role'), ['presentation', 'none'], true);
        return $more && match (true) {
            $name === 'img' => $this->reading->add(reading::PICTURE, $element->getAttribute('alt')),
            $name === 'svg' => $this->reading->add(reading::PICTURE, $this->name_of_drawing($element)),
            in_array($name, ['video', 'audio'], true) => $this->reading->add(reading::MEDIA, $element->getAttribute('title')),
            $name === 'table' && !$islayout && $element->getElementsByTagName('table')->length === 0 => $this->table($element),
            default => $this->walk($element, $depth + 1) && $this->flush(),
        };
    }

    /**
     * Name of a drawing.
     *
     * @param \DOMElement $drawing The drawing.
     * @return string
     */
    private function name_of_drawing(\DOMElement $drawing): string {
        return $drawing->getAttribute('aria-label') ?: ($drawing->getElementsByTagName('title')->item(0)?->textContent ?? '');
    }

    /**
     * Reads a table row by row.
     *
     * @param \DOMElement $table The table.
     * @return bool Whether more lines are wanted.
     */
    private function table(\DOMElement $table): bool {
        $rows = [];
        $hasheader = false;
        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = [];
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof \DOMElement && in_array($cell->localName, ['td', 'th'], true)) {
                    $hasheader = $hasheader || (!$rows && $cell->localName === 'th');
                    $cells[] = $cell->textContent;
                }
            }
            $rows[] = $cells;
        }
        return $this->reading->add_table($rows, $hasheader);
    }
}
