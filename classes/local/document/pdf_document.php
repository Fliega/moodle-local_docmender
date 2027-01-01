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
 * PDF files.
 *
 * Tags, headings and descriptions belong to the original document, adding them afterwards needs a person who sees
 * the page. What can be mended safely is the title and the language. Both are appended to the end of the file, the
 * way the standard foresees it, so every byte of the original stays where it was.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_document implements document {
    /** @var int Pages that are looked at for text. */
    private const SAMPLE = 12;

    /** @var int Pages from which bookmarks are needed. */
    private const LONGDOCUMENT = 20;

    /** @var int Groups of form fields that are looked through. */
    private const MAXFIELDS = 2000;

    /** @var pdf_reader The opened file. */
    private pdf_reader $pdf;

    /** @var string[] Entries of the catalogue. */
    private array $catalog;

    /**
     * Constructor.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(string $path) {
        $this->pdf = new pdf_reader($path);
        if (isset($this->pdf->trailer()['Encrypt'])) {
            throw new unreadable_exception('locked', 'encrypted PDF');
        }
        $this->catalog = $this->pdf->entries($this->pdf->resolve($this->pdf->trailer()['Root']));
        if (($this->catalog['Type'] ?? '') !== '/Catalog') {
            throw new unreadable_exception('damaged', 'no catalogue');
        }
    }

    #[\Override]
    public function inspect(): report {
        $report = new report('pdf', false, $this->is_signed());
        $pages = $this->pages();
        $number = (int) $this->pdf->resolve($this->entry($this->catalog, 'Pages')['Count'] ?? '0');
        $scanned = $pages && !array_filter($pages, fn(array $page): bool => $this->has_text($page));
        if ($scanned) {
            $report->add(new finding('scanned', finding::BARRIER));
        } else if (!$this->is_tagged()) {
            $report->add(new finding('untagged', finding::BARRIER));
        }
        if (trim($this->language()) === '') {
            $report->add(new finding('nolanguage', finding::BARRIER, repair::LANGUAGE));
        }
        $title = $this->title();
        $report->title = $title;
        if (wording::empty_title($title)) {
            $code = $title === '' ? 'notitle' : 'badtitle';
            $report->add(new finding($code, finding::HURDLE, repair::TITLE, '', wording::excerpt($title)));
        } else if (!$this->shows_title()) {
            $excerpt = wording::excerpt($title);
            $report->add(new finding('titlehidden', finding::HINT, repair::TITLE, '', $excerpt, mb_substr($title, 0, 300)));
        }
        if ($number > self::LONGDOCUMENT && !$this->has_bookmarks()) {
            $report->add(new finding('nobookmarks', finding::HURDLE));
        }
        $report->set_fact('pages', $number);
        return $report;
    }

    #[\Override]
    public function picture(string $name): string {
        return '';
    }

    #[\Override]
    public function picture_mark(string $name): string {
        return '';
    }

    #[\Override]
    public function mend(array $repairs, string $target): receipt {
        if ($this->is_signed()) {
            throw new unreadable_exception('signed');
        }
        $values = [];
        foreach ($repairs as $repair) {
            if ($repair->code === repair::LANGUAGE && language::tag($repair->value) !== '') {
                $values[$repair->code] = language::tag($repair->value);
            } else if ($repair->code === repair::TITLE && $repair->value !== '') {
                $values[$repair->code] = $repair->value;
            }
        }
        $objects = $values ? $this->new_objects($values) : [];
        $written = file_put_contents($target, $this->pdf->data . ($objects ? $this->append($objects) : ''));
        try {
            if ($written === false) {
                throw new unreadable_exception('notwritten');
            }
            $this->prove($target, $values);
        } catch (\Throwable $e) {
            if (is_file($target)) {
                unlink($target);
            }
            throw $e;
        }
        $changed = array_map(static fn(int $number): string => 'object ' . $number, array_keys($objects));
        return new receipt(count($values), count($repairs) - count($values), $this->count_untouched($objects), $changed);
    }

    /**
     * Number of pages that were not changed. None ever is, which is the point of appending.
     *
     * @param string[] $objects New objects.
     * @return int
     */
    private function count_untouched(array $objects): int {
        unset($objects);
        return (int) $this->pdf->resolve($this->entry($this->catalog, 'Pages')['Count'] ?? '0');
    }

    /**
     * Entries of a dictionary inside of another one.
     *
     * @param string[] $entries Entries of the outer one.
     * @param string $key Key.
     * @return string[]
     * @throws unreadable_exception
     */
    private function entry(array $entries, string $key): array {
        return $this->pdf->entries($this->pdf->resolve($entries[$key] ?? 'null'));
    }

    /**
     * The first pages.
     *
     * @return array[] Entries of each page, with the inherited resources.
     * @throws unreadable_exception
     */
    private function pages(): array {
        $pages = [];
        $queue = [[$this->catalog['Pages'] ?? 'null', 'null']];
        $seen = [];
        while ($queue && count($pages) < self::SAMPLE) {
            [$value, $resources] = array_shift($queue);
            if (isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $node = $this->pdf->entries($this->pdf->resolve($value));
            $resources = $node['Resources'] ?? $resources;
            if (isset($node['Kids'])) {
                preg_match_all('/\d+\s+\d+\s+R/', $this->pdf->resolve($node['Kids']), $kids);
                $kids = array_map(static fn(string $kid): array => [$kid, $resources], array_slice($kids[0], 0, self::SAMPLE));
                array_unshift($queue, ...$kids);
            } else if ($node) {
                $pages[] = ['Resources' => $resources] + $node;
            }
        }
        return $pages;
    }

    /**
     * Whether a page has text. A scanned page is one large picture and has no fonts.
     *
     * @param string[] $page Entries of the page.
     * @return bool
     * @throws unreadable_exception
     */
    private function has_text(array $page): bool {
        $resources = $this->entry($page, 'Resources');
        if ($this->entry($resources, 'Font')) {
            return true;
        }
        $objects = $this->entry($resources, 'XObject');
        foreach (array_slice($objects, 0, 20) as $object) {
            $form = $this->pdf->entries($this->pdf->resolve($object));
            if (($form['Subtype'] ?? '') === '/Form' && $this->entry($this->entry($form, 'Resources'), 'Font')) {
                return true;
            }
        }
        // A page without anything on it is not a scan.
        return !$objects;
    }

    /**
     * Whether the file has tags.
     *
     * @return bool
     * @throws unreadable_exception
     */
    private function is_tagged(): bool {
        $marked = ($this->entry($this->catalog, 'MarkInfo')['Marked'] ?? '') === 'true';
        return $marked && isset($this->entry($this->catalog, 'StructTreeRoot')['K']);
    }

    /**
     * Whether somebody has signed the file. Each change would break the signature.
     *
     * @return bool
     * @throws unreadable_exception
     */
    private function is_signed(): bool {
        if (isset($this->catalog['Perms'])) {
            return true;
        }
        // Forms often have an empty field for a signature. Only a field with a value has been signed.
        $queue = [$this->entry($this->catalog, 'AcroForm')['Fields'] ?? '[]'];
        $seen = [];
        while ($queue && count($seen) < self::MAXFIELDS) {
            preg_match_all('/\d+\s+\d+\s+R/', $this->pdf->resolve(array_pop($queue)), $fields);
            foreach ($fields[0] as $reference) {
                if (isset($seen[$reference])) {
                    // A form that contains itself is broken. It is safer not to touch the file.
                    return true;
                }
                $seen[$reference] = true;
                $field = $this->pdf->entries($this->pdf->resolve($reference));
                if (isset($this->entry($field, 'V')['ByteRange'])) {
                    return true;
                }
                if (isset($field['Kids'])) {
                    $queue[] = $field['Kids'];
                }
            }
        }
        // With more fields than anybody builds, it is safer not to touch the file.
        return (bool) $queue;
    }

    /**
     * Whether there are bookmarks.
     *
     * @return bool
     * @throws unreadable_exception
     */
    private function has_bookmarks(): bool {
        return isset($this->entry($this->catalog, 'Outlines')['First']);
    }

    /**
     * Language of the document.
     *
     * @return string
     * @throws unreadable_exception
     */
    private function language(): string {
        return pdf_reader::text($this->pdf->resolve($this->catalog['Lang'] ?? 'null'));
    }

    /**
     * Title of the document.
     *
     * @return string
     * @throws unreadable_exception
     */
    private function title(): string {
        $title = pdf_reader::text($this->pdf->resolve($this->entry($this->pdf->trailer(), 'Info')['Title'] ?? 'null'));
        if (trim($title) !== '') {
            return trim($title);
        }
        $node = $this->metadata_title($this->metadata());
        return $node ? trim($node->textContent) : '';
    }

    /**
     * Whether programs show the title and not the name of the file.
     *
     * @return bool
     * @throws unreadable_exception
     */
    private function shows_title(): bool {
        return ($this->entry($this->catalog, 'ViewerPreferences')['DisplayDocTitle'] ?? '') === 'true';
    }

    /**
     * The properties in XML, which newer files have beside the old ones.
     *
     * @return \DOMDocument|null
     * @throws unreadable_exception
     */
    private function metadata(): ?\DOMDocument {
        try {
            $xml = trim($this->pdf->unpack($this->pdf->resolve($this->catalog['Metadata'] ?? 'null')), " \r\n\t\0");
            return $xml === '' ? null : package::parse($xml, 'metadata');
        } catch (unreadable_exception $e) {
            // Broken properties are common and do not matter for reading the document.
            return null;
        }
    }

    /**
     * The node with the title in the XML properties.
     *
     * @param \DOMDocument|null $dom The properties.
     * @return \DOMElement|null
     */
    private function metadata_title(?\DOMDocument $dom): ?\DOMElement {
        if (!$dom) {
            return null;
        }
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $xpath->registerNamespace('rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#');
        $node = $xpath->query('/descendant::dc:title/rdf:Alt/rdf:li')->item(0);
        return $node instanceof \DOMElement ? $node : null;
    }

    /**
     * The objects that have to be written again.
     *
     * @param string[] $values Title and language by code of the repair.
     * @return string[] Written objects by number.
     * @throws unreadable_exception
     */
    private function new_objects(array $values): array {
        $trailer = $this->pdf->trailer();
        $catalog = $this->catalog;
        $objects = [];
        if (isset($values[repair::LANGUAGE])) {
            $catalog['Lang'] = '(' . $values[repair::LANGUAGE] . ')';
        }
        if (isset($values[repair::TITLE])) {
            $preferences = $this->entry($catalog, 'ViewerPreferences');
            $preferences['DisplayDocTitle'] = 'true';
            $catalog['ViewerPreferences'] = self::dictionary($preferences);
            $info = $this->entry($trailer, 'Info');
            $info['Title'] = pdf_reader::written($values[repair::TITLE]);
            $number = pdf_reader::reference($trailer['Info'] ?? '') ?: (int) ($trailer['Size'] ?? 0);
            $objects[$number] = self::dictionary($info);
            $metadata = $this->metadata();
            $node = $this->metadata_title($metadata);
            $number = pdf_reader::reference($catalog['Metadata'] ?? '');
            if ($node && $number) {
                // Some programs prefer this title, so both have to say the same.
                $node->textContent = $values[repair::TITLE];
                $xml = $metadata->saveXML();
                $objects[$number] = "<</Type/Metadata/Subtype/XML/Length " . strlen($xml) . ">>\nstream\n" . $xml . "\nendstream";
            }
        }
        $objects[pdf_reader::reference($trailer['Root'])] = self::dictionary($catalog);
        ksort($objects);
        return $objects;
    }

    /**
     * Written form of a dictionary.
     *
     * @param string[] $entries Written values by key.
     * @return string
     */
    private static function dictionary(array $entries): string {
        $text = '<<';
        foreach ($entries as $key => $value) {
            $text .= '/' . $key . ' ' . $value . "\n";
        }
        return $text . '>>';
    }

    /**
     * The new end of the file: changed objects, a table with their places, and a pointer to the old table.
     *
     * @param string[] $objects Written objects by number.
     * @return string
     */
    private function append(array $objects): string {
        $trailer = $this->pdf->trailer();
        $length = strlen($this->pdf->data);
        $text = "\n";
        $places = [];
        foreach ($objects as $number => $object) {
            $generation = $this->generation($number);
            $places[$number] = [$length + strlen($text), $generation];
            $text .= $number . ' ' . $generation . " obj\n" . $object . "\nendobj\n";
        }
        $size = max((int) ($trailer['Size'] ?? 0), max(array_keys($objects)) + 1);
        $info = $trailer['Info'] ?? '';
        if ($info === '' && isset($objects[(int) ($trailer['Size'] ?? 0)])) {
            $info = (int) $trailer['Size'] . ' 0 R';
        }
        $entries = ['Size' => (string) $size, 'Prev' => (string) $this->pdf->start, 'Root' => $trailer['Root']];
        $entries += $info === '' ? [] : ['Info' => $info];
        $entries += isset($trailer['ID']) ? ['ID' => $trailer['ID']] : [];
        $start = $length + strlen($text);
        $text .= $this->pdf->modern ? self::table_stream($places, $entries, $start) : self::table($places, $entries);
        return $text . "startxref\n" . $start . "\n%%EOF\n";
    }

    /**
     * Generation number of a changed object. It has to stay the same, else references no longer fit.
     *
     * @param int $number Number of the object.
     * @return int
     */
    private function generation(int $number): int {
        $trailer = $this->pdf->trailer();
        foreach ([$trailer['Root'], $trailer['Info'] ?? '', $this->catalog['Metadata'] ?? ''] as $reference) {
            if (pdf_reader::reference($reference) === $number) {
                return pdf_reader::generation($reference);
            }
        }
        return 0;
    }

    /**
     * Table of places in the old form.
     *
     * @param array $places Offset and generation by number.
     * @param string[] $entries Entries of the trailer.
     * @return string
     */
    private static function table(array $places, array $entries): string {
        $text = "xref\n";
        foreach ($places as $number => [$offset, $generation]) {
            $text .= $number . " 1\n" . sprintf("%010d %05d n \n", $offset, $generation);
        }
        return $text . "trailer\n" . self::dictionary($entries) . "\n";
    }

    /**
     * Table of places as a stream. A file that has used this form once must not go back to the old one.
     *
     * @param array $places Offset and generation by number.
     * @param string[] $entries Entries of the trailer.
     * @param int $start Offset of the table itself.
     * @return string
     */
    private static function table_stream(array $places, array $entries, int $start): string {
        $own = (int) $entries['Size'];
        $entries['Size'] = (string) ($own + 1);
        $places[$own] = [$start, 0];
        ksort($places);
        $rows = '';
        $index = [];
        foreach ($places as $number => [$offset, $generation]) {
            $rows .= pack('CNn', 1, $offset, $generation);
            $index[] = $number . ' 1';
        }
        $entries = ['Type' => '/XRef', 'W' => '[1 4 2]', 'Index' => '[' . implode(' ', $index) . ']',
            'Length' => (string) strlen($rows)] + $entries;
        return $own . " 0 obj\n" . self::dictionary($entries) . "\nstream\n" . $rows . "\nendstream\nendobj\n";
    }

    /**
     * Opens the new file and looks whether it says what it should, with the same pages and the same bytes in front.
     *
     * @param string $target Full path of the new file.
     * @param string[] $values Title and language by code of the repair.
     * @throws unreadable_exception
     */
    private function prove(string $target, array $values): void {
        $new = new self($target);
        if (!str_starts_with($new->pdf->data, $this->pdf->data)) {
            throw new unreadable_exception('proof', 'original bytes');
        }
        $count = fn(self $file): string => $file->pdf->resolve($file->entry($file->catalog, 'Pages')['Count'] ?? '0');
        if ($count($new) !== $count($this) || array_diff_key($this->catalog, $new->catalog)) {
            throw new unreadable_exception('proof', 'pages or catalogue');
        }
        $title = $values[repair::TITLE] ?? null;
        $language = $values[repair::LANGUAGE] ?? null;
        if (($title !== null && $new->title() !== $title) || ($language !== null && $new->language() !== $language)) {
            throw new unreadable_exception('proof', 'new values');
        }
    }
}
