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
 * Word, PowerPoint and Excel files since 2007 (ECMA-376).
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class ooxml_document extends zip_document {
    /** @var string[] Namespaces, the same prefixes as in the standard. */
    protected const NS = [
        'w' => 'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
        'p' => 'http://schemas.openxmlformats.org/presentationml/2006/main',
        's' => 'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'wp' => 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing',
        'xdr' => 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing',
        'pic' => 'http://schemas.openxmlformats.org/drawingml/2006/picture',
        'c' => 'http://schemas.openxmlformats.org/drawingml/2006/chart',
        'dgm' => 'http://schemas.openxmlformats.org/drawingml/2006/diagram',
        'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
        'mc' => 'http://schemas.openxmlformats.org/markup-compatibility/2006',
        'v' => 'urn:schemas-microsoft-com:vml',
        'rel' => 'http://schemas.openxmlformats.org/package/2006/relationships',
        'cp' => 'http://schemas.openxmlformats.org/package/2006/metadata/core-properties',
        'dc' => 'http://purl.org/dc/elements/1.1/',
        'ct' => 'http://schemas.openxmlformats.org/package/2006/content-types',
        'adec' => 'http://schemas.microsoft.com/office/drawing/2017/decorative',
    ];

    /** @var string Identifier of the extension that marks a picture as decoration. */
    private const DECORATIVE = '{C183D7F6-B498-43B3-948B-1728B52AA6E4}';

    /** @var string End of the type of the relation to the main part. */
    private const OFFICEDOCUMENT = '/officeDocument';

    /** @var string End of the type of the relation to the properties. */
    private const COREPROPERTIES = '/core-properties';

    /** @var array Relations by name of the part. */
    private array $relations = [];

    /**
     * XPath of a part with all namespaces.
     *
     * @param string $part Name of the part.
     * @return \DOMXPath
     * @throws unreadable_exception
     */
    protected function query(string $part): \DOMXPath {
        return $this->package->xpath($part, self::NS);
    }

    /**
     * Relations of a part: target and type by id. Targets outside of the file are left out.
     *
     * @param string $part Name of the part, empty for the file itself.
     * @return array
     * @throws unreadable_exception
     */
    protected function relations(string $part): array {
        if (isset($this->relations[$part])) {
            return $this->relations[$part];
        }
        $folder = str_contains($part, '/') ? dirname($part) . '/' : '';
        $name = $folder . '_rels/' . basename($part) . '.rels';
        $found = [];
        if ($this->package->has($name)) {
            foreach ($this->query($name)->query('/rel:Relationships/rel:Relationship') as $node) {
                if ($node->getAttribute('TargetMode') !== 'External') {
                    $found[$node->getAttribute('Id')] = [
                        'target' => self::resolve($folder, $node->getAttribute('Target')),
                        'type' => $node->getAttribute('Type'),
                    ];
                }
            }
        }
        return $this->relations[$part] = $found;
    }

    /**
     * Full name of a part from a relative address.
     *
     * @param string $folder Folder of the part with the relation.
     * @param string $target The address.
     * @return string
     */
    private static function resolve(string $folder, string $target): string {
        $path = str_starts_with($target, '/') ? $target : $folder . $target;
        $clean = [];
        foreach (explode('/', rawurldecode($path)) as $step) {
            if ($step === '..') {
                array_pop($clean);
            } else if ($step !== '' && $step !== '.') {
                $clean[] = $step;
            }
        }
        return implode('/', $clean);
    }

    /**
     * Name of the first part a relation of this type points to.
     *
     * @param string $part Name of the part, empty for the file itself.
     * @param string $type End of the type.
     * @return string Empty when there is none.
     * @throws unreadable_exception
     */
    protected function related(string $part, string $type): string {
        foreach ($this->relations($part) as $relation) {
            patience::check();
            if (str_ends_with($relation['type'], $type) && $this->package->has($relation['target'])) {
                return $relation['target'];
            }
        }
        return '';
    }

    /**
     * Name of the main part, for example word/document.xml.
     *
     * @return string
     * @throws unreadable_exception
     */
    protected function main(): string {
        $main = $this->related('', self::OFFICEDOCUMENT);
        if ($main === '') {
            throw new unreadable_exception('damaged', 'no main part');
        }
        return $main;
    }

    /**
     * Title in the properties of the file.
     *
     * @return string
     * @throws unreadable_exception
     */
    protected function title(): string {
        $part = $this->related('', self::COREPROPERTIES);
        return $part === '' ? '' : (self::first($this->query($part), '/cp:coreProperties/dc:title')?->textContent ?? '');
    }

    /**
     * Writes the title into the properties. Files of some programs have no properties at all.
     *
     * @param string $title The title.
     * @return bool
     * @throws unreadable_exception
     */
    protected function set_title(string $title): bool {
        if ($title === '') {
            return false;
        }
        $part = $this->related('', self::COREPROPERTIES);
        if ($part === '') {
            $part = $this->add_properties();
        }
        $xpath = $this->query($part);
        $node = self::first($xpath, '/cp:coreProperties/dc:title');
        if (!$node) {
            $node = $this->package->dom($part)->createElementNS(self::NS['dc'], 'dc:title');
            $this->package->dom($part)->documentElement->appendChild($node);
        }
        $this->allow_text($part, 1);
        $node->textContent = $title;
        $this->package->touch($part);
        return true;
    }

    /**
     * Adds the part for the properties, with its relation and its type.
     *
     * @return string Name of the part.
     * @throws unreadable_exception
     */
    private function add_properties(): string {
        $part = 'docProps/core.xml';
        for ($i = 2; $this->package->has($part); $i++) {
            $part = 'docProps/core' . $i . '.xml';
        }
        $types = $this->package->dom('[Content_Types].xml');
        $override = $types->createElementNS(self::NS['ct'], 'Override');
        $override->setAttribute('PartName', '/' . $part);
        $override->setAttribute('ContentType', 'application/vnd.openxmlformats-package.core-properties+xml');
        $types->documentElement->appendChild($override);
        $this->package->touch('[Content_Types].xml');

        $dom = $this->package->dom('_rels/.rels');
        $used = [];
        foreach ($dom->documentElement->childNodes as $node) {
            $used[] = $node instanceof \DOMElement ? $node->getAttribute('Id') : '';
        }
        for ($i = 1; in_array('rIdProperties' . $i, $used, true); $i++) {
            continue;
        }
        $relation = $dom->createElementNS(self::NS['rel'], 'Relationship');
        $relation->setAttribute('Id', 'rIdProperties' . $i);
        $relation->setAttribute('Type', self::NS['rel'] . '/metadata' . self::COREPROPERTIES);
        $relation->setAttribute('Target', $part);
        $dom->documentElement->appendChild($relation);
        $this->package->touch('_rels/.rels');

        $this->package->add($part, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<cp:coreProperties xmlns:cp="' . self::NS['cp'] . '" xmlns:dc="' . self::NS['dc'] . '"/>');
        $this->relations = [];
        return $part;
    }

    /**
     * Whether a picture is marked as decoration.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param \DOMElement $properties The element with the description (docPr or cNvPr).
     * @return bool
     */
    protected static function is_decorative(\DOMXPath $xpath, \DOMElement $properties): bool {
        $mark = self::first($xpath, 'a:extLst/a:ext/adec:decorative', $properties);
        return $mark !== null && in_array($mark->getAttribute('val'), ['1', 'true', ''], true);
    }

    /**
     * Describes a picture or marks it as decoration.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param \DOMElement $properties The element with the description (docPr or cNvPr).
     * @param string $alt The description, empty for decoration.
     */
    protected static function describe(\DOMXPath $xpath, \DOMElement $properties, string $alt): void {
        $old = self::first($xpath, 'a:extLst/a:ext[adec:decorative]', $properties);
        if ($old) {
            $old->parentNode->removeChild($old);
        }
        $list = self::first($xpath, 'a:extLst', $properties);
        if ($alt !== '') {
            $properties->setAttribute('descr', $alt);
            if ($list && !self::first($xpath, '*', $list)) {
                $properties->removeChild($list);
            }
            return;
        }
        // Programs that do not know the mark still see an empty description, not an old one.
        $properties->setAttribute('descr', '');
        $dom = $properties->ownerDocument;
        if (!$list) {
            $list = $properties->appendChild($dom->createElementNS(self::NS['a'], 'a:extLst'));
        }
        $extension = $list->appendChild($dom->createElementNS(self::NS['a'], 'a:ext'));
        $extension->setAttribute('uri', self::DECORATIVE);
        $mark = $extension->appendChild($dom->createElementNS(self::NS['adec'], 'adec:decorative'));
        $mark->setAttribute('val', '1');
    }

    /**
     * Name of the part with the image a drawing shows.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param string $part Name of the part with the drawing.
     * @param \DOMElement $drawing The drawing.
     * @return string Empty for charts and diagrams.
     * @throws unreadable_exception
     */
    protected function image_of(\DOMXPath $xpath, string $part, \DOMElement $drawing): string {
        $blip = self::first($xpath, './/a:blip[@r:embed]', $drawing);
        $id = $blip ? $blip->getAttributeNS(self::NS['r'], 'embed') : '';
        $target = $this->relations($part)[$id]['target'] ?? '';
        return $this->package->has($target) ? $target : '';
    }

    /**
     * Changes the language of DrawingML text where the words say that the noted one is wrong.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param string $tag The language.
     * @return bool Whether something has changed.
     */
    protected static function set_drawing_language(\DOMXPath $xpath, string $tag): bool {
        $changed = false;
        foreach ($xpath->query('/descendant::a:p[a:r]') as $paragraph) {
            $heard = language::detect(self::words($xpath, 'a:r/a:t', $paragraph), 3);
            if ($heard !== '' && !language::fits($tag, $heard)) {
                continue;
            }
            foreach ($xpath->query('a:r/a:rPr[@lang]', $paragraph) as $run) {
                if (language::base($run->getAttribute('lang')) !== language::base($tag)) {
                    $run->setAttribute('lang', $tag);
                    $changed = true;
                }
            }
        }
        return $changed;
    }

    /**
     * The text of all nodes of a query.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param string $query The query.
     * @param \DOMNode|null $context Node to start from.
     * @param string $glue Text between two nodes.
     * @return string
     */
    protected static function words(\DOMXPath $xpath, string $query, ?\DOMNode $context = null, string $glue = ''): string {
        $words = [];
        foreach ($xpath->query($query, $context) as $node) {
            patience::check();
            $words[] = $node->textContent;
        }
        return implode($glue, $words);
    }
}
