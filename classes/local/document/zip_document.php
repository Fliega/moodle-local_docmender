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
 * What Office and OpenDocument files have in common: change parts of the archive, then prove that the rest is the same.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class zip_document implements document {
    /** @var package The archive. */
    protected package $package;

    /** @var int[] Text nodes that may differ after the repair, by name of the part. */
    private array $allowed = [];

    /**
     * Constructor.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(
        /** @var string Full path of the file. */
        protected readonly string $path
    ) {
        $this->package = new package($path);
    }

    /**
     * Carries out one repair on the parsed parts.
     *
     * @param repair $repair The order.
     * @return bool False when its place does not exist or the repair is not possible here.
     * @throws unreadable_exception
     */
    abstract protected function apply(repair $repair): bool;

    #[\Override]
    public function mend(array $repairs, string $target): receipt {
        if ($this->is_signed()) {
            throw new unreadable_exception('signed');
        }
        $applied = 0;
        foreach ($repairs as $repair) {
            $applied += $this->apply($repair) ? 1 : 0;
        }
        try {
            $untouched = $this->package->write($target);
            $this->prove($target);
        } catch (\Throwable $e) {
            // Nobody may ever get a file that failed the comparison.
            if (is_file($target)) {
                unlink($target);
            }
            throw $e;
        }
        return new receipt($applied, count($repairs) - $applied, $untouched, $this->package->changed());
    }

    #[\Override]
    public function picture(string $name): string {
        return $this->package->has($name) ? $this->package->content($name, package::MAXPICTURE) : '';
    }

    #[\Override]
    public function picture_mark(string $name): string {
        return $this->package->mark($name);
    }

    /**
     * Whether somebody has signed the file.
     *
     * @return bool
     */
    protected function is_signed(): bool {
        return (bool) $this->package->names('~^(_xmlsignatures/.+|META-INF/documentsignatures\.xml)$~');
    }

    /**
     * Notes that a repair changes visible text on purpose.
     *
     * @param string $part Name of the part.
     * @param int $nodes Number of text nodes.
     */
    protected function allow_text(string $part, int $nodes): void {
        $this->allowed[$part] = ($this->allowed[$part] ?? 0) + $nodes;
    }

    /**
     * Reads the new file again and compares the text of each changed part with the original, word by word.
     *
     * @param string $target Full path of the new file.
     * @throws unreadable_exception
     */
    private function prove(string $target): void {
        $new = new package($target);
        $old = new package($this->path);
        foreach ($this->package->changed() as $part) {
            if (!$old->has($part)) {
                continue;
            }
            $this->prove_part($part, $old, $new);
        }
    }

    /**
     * Compares the text of one changed part.
     *
     * @param string $part Name of the part.
     * @param package $old The original.
     * @param package $new The new file.
     * @throws unreadable_exception
     */
    protected function prove_part(string $part, package $old, package $new): void {
        $before = self::texts($old->dom($part));
        $after = self::texts($new->dom($part));
        $allowed = $this->allowed[$part] ?? 0;
        if (self::surplus($before, $after) > $allowed || self::surplus($after, $before) > $allowed) {
            throw new unreadable_exception('proof', 'text of ' . $part);
        }
    }

    /**
     * All texts of a part in their order.
     *
     * @param \DOMDocument $dom The part.
     * @return string[]
     */
    private static function texts(\DOMDocument $dom): array {
        $texts = [];
        foreach ((new \DOMXPath($dom))->query('/descendant::text()') as $node) {
            $texts[] = $node->nodeValue;
        }
        return $texts;
    }

    /**
     * Number of texts that the first list has and the second has not.
     *
     * @param string[] $one First list.
     * @param string[] $two Second list.
     * @return int
     */
    private static function surplus(array $one, array $two): int {
        $left = [];
        foreach ($two as $text) {
            $left[$text] = ($left[$text] ?? 0) + 1;
        }
        $surplus = 0;
        foreach ($one as $text) {
            if (empty($left[$text])) {
                $surplus++;
            } else {
                $left[$text]--;
            }
        }
        return $surplus;
    }

    /**
     * First node of a query.
     *
     * @param \DOMXPath $xpath XPath of the part.
     * @param string $query The query.
     * @param \DOMNode|null $context Node to start from.
     * @return \DOMElement|null
     */
    protected static function first(\DOMXPath $xpath, string $query, ?\DOMNode $context = null): ?\DOMElement {
        patience::check();
        $node = $xpath->query($query, $context)->item(0);
        return $node instanceof \DOMElement ? $node : null;
    }

    /**
     * Splits a locator of the form "part#number".
     *
     * @param string $locator The locator.
     * @return array Name of the part and number, the number is -1 when the locator is wrong.
     */
    public static function locate(string $locator): array {
        $cut = strrpos($locator, '#');
        $number = $cut === false ? '' : substr($locator, $cut + 1);
        return ctype_digit($number) ? [substr($locator, 0, $cut), (int) $number] : ['', -1];
    }

    /**
     * Puts a new element in front of the first of the named siblings, or at the end. Office refuses a file whose
     * elements are in the wrong order.
     *
     * @param \DOMElement $parent The parent.
     * @param \DOMElement $new The new element.
     * @param string[] $later Local names of elements that have to come after it.
     */
    protected static function insert(\DOMElement $parent, \DOMElement $new, array $later): void {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array($child->localName, $later, true)) {
                $parent->insertBefore($new, $child);
                return;
            }
        }
        $parent->appendChild($new);
    }

    /**
     * Reports the description of a picture when it is missing or empty of meaning.
     *
     * @param report $report The report.
     * @param string $alt The description.
     * @param string $locator Place of the picture.
     * @param string $context Name or surroundings of the picture.
     * @param int $position Number of the slide or sheet.
     * @param string $picture Name of the part with the picture.
     */
    protected static function check_alt(
        report $report,
        string $alt,
        string $locator,
        string $context,
        int $position,
        string $picture
    ): void {
        $missing = trim($alt) === '';
        if ($missing || wording::empty_alt($alt)) {
            $report->add(new finding(
                $missing ? 'picturenoalt' : 'picturebadalt',
                $missing ? finding::BARRIER : finding::HURDLE,
                repair::PICTURE,
                $locator,
                $missing ? $context : wording::excerpt($alt),
                '',
                $position,
                $picture
            ));
        }
    }

    /**
     * Reports a title that is missing or was filled in by the program.
     *
     * @param report $report The report.
     * @param string $title Title in the properties.
     * @param string $suggestion Title taken from the content.
     */
    public static function check_title(report $report, string $title, string $suggestion): void {
        $report->title = trim($title);
        $suggestion = wording::empty_title($suggestion) ? '' : wording::excerpt($suggestion, 200);
        if (trim($title) === '') {
            $report->add(new finding('notitle', finding::HURDLE, repair::TITLE, '', '', $suggestion));
        } else if (wording::empty_title($title)) {
            $report->add(new finding('badtitle', finding::HURDLE, repair::TITLE, '', wording::excerpt($title), $suggestion));
        }
    }

    /**
     * Reports a language that is missing or does not fit the text.
     *
     * @param report $report The report.
     * @param string $noted Language noted in the file.
     * @param string $text Text of the file.
     */
    public static function check_language(report $report, string $noted, string $text): void {
        $report->language = $noted;
        $heard = language::detect($text);
        $tag = $heard === '' ? '' : language::suggest($text);
        if (trim($noted) === '') {
            $report->add(new finding('nolanguage', finding::BARRIER, repair::LANGUAGE, '', '', $tag));
        } else if ($heard !== '' && !language::fits($noted, $heard)) {
            $report->add(new finding('wronglanguage', finding::BARRIER, repair::LANGUAGE, '', $noted, $tag));
        }
    }
}
