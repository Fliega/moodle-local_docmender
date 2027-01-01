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
 * An electronic book in the format EPUB: an archive with one page of HTML for each chapter.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book_document extends zip_document implements readable {
    /** @var string[] Namespaces by prefix. */
    private const NS = [
        'c' => 'urn:oasis:names:tc:opendocument:xmlns:container',
        'opf' => 'http://www.idpf.org/2007/opf',
        'dc' => 'http://purl.org/dc/elements/1.1/',
    ];

    /** @var int Chapters that are read. */
    private const MAXCHAPTERS = 500;

    /** @var markup[] Chapters by the name of their part. */
    private array $chapters = [];

    /** @var markup_rules[] Rules by the name of the part. */
    private array $rules = [];

    /** @var string Name of the part that describes the book. */
    private readonly string $main;

    /**
     * Opens the book.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(string $path) {
        parent::__construct($path);
        $container = 'META-INF/container.xml';
        $xpath = $this->package->xpath($container, self::NS);
        $root = self::first($xpath, '/c:container/c:rootfiles/c:rootfile[@full-path]');
        $this->main = $root ? $root->getAttribute('full-path') : '';
        if (!$this->package->has($this->main)) {
            throw new unreadable_exception('damaged', 'no description of the book');
        }
        $protection = 'META-INF/encryption.xml';
        // Fonts are often disguised, which does not matter. Chapters that are encrypted cannot be read.
        if ($this->package->has($protection) && preg_match('~URI="[^"]+\.x?html?"~i', $this->package->content($protection))) {
            throw new unreadable_exception('locked', 'protected book');
        }
    }

    /**
     * The chapters in the order of reading.
     *
     * @return markup[] By the name of the part.
     * @throws unreadable_exception
     */
    private function chapters(): array {
        if ($this->chapters) {
            return $this->chapters;
        }
        $xpath = $this->package->xpath($this->main, self::NS);
        $files = [];
        foreach ($xpath->query('/opf:package/opf:manifest/opf:item[@id][@href]') as $item) {
            $files[$item->getAttribute('id')] = self::resolve($this->main, $item->getAttribute('href'));
        }
        foreach ($xpath->query('/opf:package/opf:spine/opf:itemref') as $item) {
            $part = $files[$item->getAttribute('idref')] ?? '';
            $ispage = preg_match('/\.(x?html?|xml)$/i', $part) && $this->package->has($part);
            if ($ispage && count($this->chapters) < self::MAXCHAPTERS) {
                $this->chapters[$part] ??= new markup($this->package->content($part, markup::MAXBYTES));
            }
        }
        if (!$this->chapters) {
            throw new unreadable_exception('damaged', 'book without chapters');
        }
        return $this->chapters;
    }

    /**
     * Rules for a chapter.
     *
     * @param string $part Name of the part.
     * @return markup_rules|null
     * @throws unreadable_exception
     */
    private function rules(string $part): ?markup_rules {
        $chapter = $this->chapters()[$part] ?? null;
        return $chapter ? $this->rules[$part] ??= new markup_rules($chapter, $part) : null;
    }

    /**
     * Name of a part for an address in another part.
     *
     * @param string $from Name of the part with the address.
     * @param string $address The address.
     * @return string
     */
    private static function resolve(string $from, string $address): string {
        $parts = str_contains($from, '/') ? explode('/', dirname($from)) : [];
        foreach (explode('/', rawurldecode(strtok($address, '?#') ?: '')) as $step) {
            if ($step === '..') {
                array_pop($parts);
            } else if ($step !== '.' && $step !== '') {
                $parts[] = $step;
            }
        }
        return implode('/', $parts);
    }

    #[\Override]
    public function inspect(): report {
        $report = new report('book', true, $this->is_signed());
        $xpath = $this->package->xpath($this->main, self::NS);
        $report->title = self::first($xpath, '/opf:package/opf:metadata/dc:title')?->textContent ?? '';
        $sample = '';
        $words = 0;
        $headings = 0;
        $pictures = 0;
        foreach ($this->chapters() as $part => $chapter) {
            $rules = $this->rules($part);
            $words += $rules->words;
            $headings += $rules->headings;
            $pictures += count($chapter->tags('img'));
            $sample .= strlen($sample) < 200000 ? ' ' . $chapter->sample() : '';
        }
        self::check_title($report, $report->title, '');
        $language = self::first($xpath, '/opf:package/opf:metadata/dc:language')?->textContent ?? '';
        self::check_language($report, $language === 'und' ? '' : $language, $sample);
        foreach (array_keys($this->chapters()) as $part) {
            $this->rules($part)->check($report, function (string $address) use ($part): string {
                $name = self::resolve($part, $address);
                return $this->package->has($name) ? $name : '';
            });
        }
        if ($headings === 0 && $words > 600) {
            $report->add(new finding('noheadings', finding::BARRIER));
        }
        $report->set_fact('chapters', count($this->chapters()));
        $report->set_fact('words', $words);
        $report->set_fact('headings', $headings);
        $report->set_fact('pictures', $pictures);
        return $report;
    }

    #[\Override]
    protected function is_signed(): bool {
        return $this->package->has('META-INF/signatures.xml');
    }

    #[\Override]
    public function read(reading $reading): void {
        foreach ($this->chapters() as $chapter) {
            (new markup_reader($reading))->read($chapter->source());
            if ($reading->is_cut()) {
                return;
            }
        }
    }

    #[\Override]
    protected function apply(repair $repair): bool {
        if ($repair->code === repair::TITLE) {
            return $repair->value !== '' && $this->set_property('title', $repair->value);
        }
        if ($repair->code === repair::LANGUAGE) {
            return $this->set_language(language::tag($repair->value));
        }
        [$part, $number] = self::locate($repair->locator);
        $done = (bool) $this->rules($part)?->apply($repair, $number);
        if ($done) {
            $this->package->put($part, $this->chapters()[$part]->result());
        }
        return $done;
    }

    /**
     * Sets the language of the book, and of each chapter that has none.
     *
     * @param string $tag Language tag.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_language(string $tag): bool {
        if ($tag === '' || !$this->set_property('language', $tag)) {
            return false;
        }
        foreach ($this->chapters() as $part => $chapter) {
            $html = $chapter->tags('html')[0] ?? null;
            if ($html && $chapter->attribute($html, 'lang') === null && $chapter->attribute($html, 'xml:lang') === null) {
                $chapter->set_attribute($html, 'lang', $tag);
                $chapter->set_attribute($html, 'xml:lang', $tag);
                $this->package->put($part, $chapter->result());
            }
        }
        return true;
    }

    /**
     * Writes into the description of the book.
     *
     * @param string $name Name of the element.
     * @param string $value Its text.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_property(string $name, string $value): bool {
        $xpath = $this->package->xpath($this->main, self::NS);
        $metadata = self::first($xpath, '/opf:package/opf:metadata');
        if (!$metadata) {
            return false;
        }
        $node = self::first($xpath, 'dc:' . $name, $metadata)
            ?? $metadata->appendChild($metadata->ownerDocument->createElementNS(self::NS['dc'], 'dc:' . $name));
        $node->textContent = $value;
        $this->allow_text($this->main, 1);
        $this->package->touch($this->main);
        return true;
    }

    #[\Override]
    protected function prove_part(string $part, package $old, package $new): void {
        if (!isset($this->chapters[$part])) {
            parent::prove_part($part, $old, $new);
            return;
        }
        $before = (new markup($old->content($part, markup::MAXBYTES)))->all_text();
        if ($before !== (new markup($new->content($part, 2 * markup::MAXBYTES)))->all_text()) {
            throw new unreadable_exception('proof', 'text of ' . $part);
        }
    }
}
