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
 * The ZIP archive behind an Office or OpenDocument file.
 *
 * Every file comes from a stranger, so names, sizes and XML are checked before anything is unpacked. Parts that
 * nobody asked to change are never written again: the new file starts as a copy of the old one.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class package {
    /** @var int Most entries of an archive. */
    public const MAXENTRIES = 20000;

    /** @var int Largest XML part that is read, about 500000 words. In memory it takes about twenty times as much. */
    public const MAXXML = 16777216;

    /** @var int Largest picture that is unpacked. */
    public const MAXPICTURE = 33554432;

    /** @var int All parts read from one file together. */
    public const MAXTOTAL = 167772160;

    /** @var int All XML of one file together. */
    private const MAXTREES = 50331648;

    /** @var int Elements and attributes of one file. Each takes about 130 bytes that the memory limit of PHP does not see. */
    private const MAXNODES = 2000000;

    /** @var string First line of an XML file, with the encoding as third group. */
    private const DECLARATION = '/^(\xEF\xBB\xBF|\xFE\xFF|\xFF\xFE)?<\?xml\s+version\s*=\s*(?:"1\.\d"|\'1\.\d\')'
        . '(?:\s+encoding\s*=\s*(["\'])([\w.:-]+)\2)?(?:\s+standalone\s*=\s*(?:"\w+"|\'\w+\'))?\s*\?>/';

    /** @var string Element with at least 300 attributes. Real ones have less than a hundred. */
    private const CROWDED = '/<(?![!?])(?:[^<>"\']*+(?:"[^"<]*+"|\'[^\'<]*+\')){300}/';

    /** @var string Ways to write letters in which a document type cannot hide. */
    private const ENCODINGS = '/^(utf-?8|utf-?16([lb]e)?|us-ascii|ascii|iso-8859-\d+|windows-125\d)$/i';

    /** @var int Bytes of XML parsed until now. */
    private int $parsed = 0;

    /** @var int Elements and attributes parsed until now. */
    private int $nodes = 0;

    /** @var \ZipArchive The opened archive. */
    private \ZipArchive $zip;

    /** @var int[] Unpacked size by name of the part. */
    private array $sizes = [];

    /** @var \DOMDocument[] Parsed parts by name. */
    private array $doms = [];

    /** @var int[][] Bytes and nodes of the parsed parts by name. */
    private array $weights = [];

    /** @var bool[] Names of the changed parts. */
    private array $changed = [];

    /** @var string[] New parts by name. */
    private array $added = [];

    /** @var string[] New content of parts that are not written from their tree, by name. */
    private array $raw = [];

    /** @var int Bytes unpacked until now. */
    private int $read = 0;

    /**
     * Opens the archive.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(
        /** @var string Full path of the file. */
        private readonly string $path
    ) {
        $this->zip = new \ZipArchive();
        if ($this->zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new unreadable_exception('damaged', 'not a ZIP archive');
        }
        if ($this->zip->numFiles > self::MAXENTRIES) {
            throw new unreadable_exception('toolarge', 'too many entries');
        }
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $stat = $this->zip->statIndex($i);
            if ($stat === false || isset($this->sizes[$stat['name']])) {
                // Two entries with one name are read differently by different programs.
                throw new unreadable_exception('damaged', 'broken or double entry');
            }
            if (!empty($stat['encryption_method'])) {
                throw new unreadable_exception('locked', 'encrypted entry');
            }
            $this->sizes[$stat['name']] = (int) $stat['size'];
        }
    }

    /**
     * Whether the archive has a part.
     *
     * @param string $name Name of the part.
     * @return bool
     */
    public function has(string $name): bool {
        return isset($this->sizes[$name]) || isset($this->added[$name]);
    }

    /**
     * Names of all parts, sorted the way people count (slide2 before slide10).
     *
     * @param string $pattern Regular expression for the name.
     * @return string[]
     */
    public function names(string $pattern = '/./'): array {
        $names = preg_grep($pattern, array_map('strval', array_keys($this->sizes)));
        natsort($names);
        return array_values($names);
    }

    /**
     * Size and checksum of a part from the list of contents. Nothing has to be unpacked for it.
     *
     * @param string $name Name of the part.
     * @return string Empty when there is no such part.
     */
    public function mark(string $name): string {
        $stat = $name === '' ? false : $this->zip->statName($name);
        return $stat === false ? '' : $stat['size'] . '-' . $stat['crc'];
    }

    /**
     * Content of a part.
     *
     * @param string $name Name of the part.
     * @param int $limit Most bytes.
     * @return string
     * @throws unreadable_exception
     */
    public function content(string $name, int $limit = self::MAXXML): string {
        patience::check();
        if (!isset($this->sizes[$name])) {
            throw new unreadable_exception('damaged', 'missing part ' . $name);
        }
        if ($this->sizes[$name] > $limit) {
            throw new unreadable_exception('toolarge', $name);
        }
        if ($this->sizes[$name] === 0) {
            return '';
        }
        // The size in the list of contents can be a lie, so one byte more than allowed is asked for.
        // From PHP 8.4 a damaged part also gives a warning. The result says the same.
        $content = @$this->zip->getFromName($name, $limit + 1);
        if ($content === false) {
            throw new unreadable_exception('damaged', 'part cannot be unpacked: ' . $name);
        }
        $this->read += strlen($content);
        if (strlen($content) > $limit || $this->read > self::MAXTOTAL) {
            throw new unreadable_exception('toolarge', $name);
        }
        return $content;
    }

    /**
     * A part as XML. The same object is returned each time, so that changes add up.
     *
     * @param string $name Name of the part.
     * @return \DOMDocument
     * @throws unreadable_exception
     */
    public function dom(string $name): \DOMDocument {
        if (!isset($this->doms[$name])) {
            $xml = $this->content($name);
            $this->weights[$name] = [strlen($xml), self::count_nodes($xml)];
            $this->parsed += $this->weights[$name][0];
            $this->nodes += $this->weights[$name][1];
            if ($this->parsed > self::MAXTREES || $this->nodes > self::MAXNODES) {
                throw new unreadable_exception('toolarge', $name);
            }
            $this->doms[$name] = self::parse($xml, $name);
        }
        return $this->doms[$name];
    }

    /**
     * Lets go of a part that is not needed for now, so that a presentation with many full slides fits into the memory.
     *
     * A part that was changed stays.
     *
     * @param string $name Name of the part.
     */
    public function release(string $name): void {
        if (isset($this->doms[$name]) && !isset($this->changed[$name])) {
            $this->parsed -= $this->weights[$name][0];
            $this->nodes -= $this->weights[$name][1];
            unset($this->doms[$name]);
        }
    }

    /**
     * Number of elements and attributes, a little too high.
     *
     * @param string $xml The text.
     * @return int
     */
    private static function count_nodes(string $xml): int {
        // In UTF-16 each letter is followed by a zero.
        $xml = str_replace("\0", '', $xml);
        return substr_count($xml, '<') + (int) preg_match_all('/=\s*+["\']/', $xml);
    }

    /**
     * XPath for a part with the given namespaces.
     *
     * @param string $name Name of the part.
     * @param string[] $namespaces Address by prefix.
     * @return \DOMXPath
     * @throws unreadable_exception
     */
    public function xpath(string $name, array $namespaces): \DOMXPath {
        $xpath = new \DOMXPath($this->dom($name));
        foreach ($namespaces as $prefix => $address) {
            $xpath->registerNamespace($prefix, $address);
        }
        return $xpath;
    }

    /**
     * Parses XML without network, entities or document types.
     *
     * @param string $xml The text.
     * @param string $name Name for the error.
     * @return \DOMDocument
     * @throws unreadable_exception
     */
    public static function parse(string $xml, string $name): \DOMDocument {
        // A document type is the door for entities that grow or read files. Old OpenOffice files have one that only
        // names a standard, which is never loaded; anything with a part of its own is refused. The search also covers
        // UTF-16, where each letter is followed by a zero.
        $plain = str_replace("\0", '', $xml);
        $at = stripos($plain, '<!DOCTYPE');
        $harmless = '/\G<!DOCTYPE\s+[\w:.-]+(\s+(PUBLIC|SYSTEM)(\s+("[^"\[<>]*"|\'[^\'\[<>]*\')){1,2})?\s*>/i';
        if (stripos($plain, '<!ENTITY') !== false || ($at !== false && !preg_match($harmless, $plain, $match, 0, $at))) {
            throw new unreadable_exception('damaged', 'document type in ' . $name);
        }
        // Letters can also be written so that the search above finds nothing, for example in UTF-7 or in the code of mainframes.
        // The first line therefore has to look exactly as programs write it, with nothing else in it.
        $isknown = preg_match('/^(\xEF\xBB\xBF|\xFE\xFF|\xFF\xFE)?\s*<(?!\?xml\s)/', $plain)
            || (preg_match(self::DECLARATION, $plain, $match) && preg_match(self::ENCODINGS, $match[3] ?? 'utf-8'));
        if (!$isknown) {
            throw new unreadable_exception('damaged', 'encoding of ' . $name);
        }
        // Every attribute is compared with all others of its element, which takes minutes for a hundred thousand.
        if (self::count_nodes($plain) > self::MAXNODES || preg_match(self::CROWDED, $plain) !== 0) {
            throw new unreadable_exception('toolarge', $name);
        }
        unset($plain);
        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = true;
        $before = libxml_use_internal_errors(true);
        try {
            $loaded = $xml !== '' && $dom->loadXML($xml, LIBXML_NONET);
            $error = libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        if (!$loaded) {
            throw new unreadable_exception('damaged', $name . ': ' . ($error ? trim($error->message) : 'no XML'));
        }
        if ($dom->doctype && $dom->doctype->entities->length > 0) {
            // The second lock, if a document type was written in a way that the search above does not know.
            throw new unreadable_exception('damaged', 'entities in ' . $name);
        }
        return $dom;
    }

    /**
     * Notes that a parsed part has to be written.
     *
     * @param string $name Name of the part.
     */
    public function touch(string $name): void {
        $this->changed[$name] = true;
    }

    /**
     * Replaces the bytes of a part.
     *
     * @param string $name Name of the part.
     * @param string $content New content.
     */
    public function put(string $name, string $content): void {
        $this->raw[$name] = $content;
        $this->changed[$name] = true;
    }

    /**
     * Adds a part that did not exist.
     *
     * @param string $name Name of the part.
     * @param string $xml Its content.
     */
    public function add(string $name, string $xml): void {
        $this->added[$name] = $xml;
        $this->doms[$name] = self::parse($xml, $name);
    }

    /**
     * Names of the parts that differ from the original.
     *
     * @return string[]
     */
    public function changed(): array {
        return array_values(array_unique(array_merge(array_keys($this->changed), array_keys($this->added))));
    }

    /**
     * Writes the new file and compares every other part with the original.
     *
     * @param string $target Full path of the new file.
     * @return int Number of parts that are the same.
     * @throws unreadable_exception
     */
    public function write(string $target): int {
        if (!copy($this->path, $target)) {
            throw new unreadable_exception('notwritten', 'copy failed');
        }
        $zip = new \ZipArchive();
        if ($zip->open($target) !== true) {
            throw new unreadable_exception('notwritten', 'copy cannot be opened');
        }
        foreach ($this->changed() as $name) {
            if (!$zip->addFromString($name, $this->raw[$name] ?? $this->doms[$name]->saveXML())) {
                $zip->close();
                throw new unreadable_exception('notwritten', $name);
            }
        }
        if (!$zip->close()) {
            throw new unreadable_exception('notwritten', 'archive not closed');
        }
        return $this->compare($target);
    }

    /**
     * Compares the list of contents of two archives: same parts, same order, same checksums.
     *
     * @param string $target Full path of the new file.
     * @return int Number of parts that are the same.
     * @throws unreadable_exception
     */
    private function compare(string $target): int {
        $new = new \ZipArchive();
        if ($new->open($target, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) !== true) {
            throw new unreadable_exception('proof', 'new archive is not consistent');
        }
        $same = 0;
        if ($new->numFiles !== $this->zip->numFiles + count($this->added)) {
            throw new unreadable_exception('proof', 'number of parts');
        }
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $old = $this->zip->statIndex($i);
            $now = $new->statIndex($i);
            if ($old['name'] !== $now['name']) {
                throw new unreadable_exception('proof', 'order of parts');
            }
            if (isset($this->changed[$old['name']])) {
                continue;
            }
            if ($old['crc'] !== $now['crc'] || $old['size'] !== $now['size']) {
                throw new unreadable_exception('proof', $old['name']);
            }
            $same++;
        }
        $new->close();
        return $same;
    }
}
