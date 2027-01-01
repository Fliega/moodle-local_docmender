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
 * Reads the tags of an HTML page and changes single attributes of them.
 *
 * The page is never parsed into a tree and written again, because that would rearrange it. Changes are inserted at
 * their place, and every other byte stays as it is. New text is written as ASCII, so the encoding of the page does
 * not matter.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class markup {
    /** @var int Largest page that is read. */
    public const MAXBYTES = 8388608;

    /** @var int Tags without an end. More means that it is no page. */
    private const MAXBROKEN = 200;

    /** @var int Tags between an opening tag and its end. More means that the end is missing. */
    private const MAXDISTANCE = 2000;

    /** @var int Bytes that are enough to recognise the language. */
    private const SAMPLE = 200000;

    /** @var string[] Tags that are looked at. */
    private const TAGS = ['html', 'head', 'title', 'meta', 'img', 'table', 'tr', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'a', 'video', 'audio', 'track', 'svg', 'body'];

    /** @var string[] Elements whose content is no markup. */
    private const RAW = ['script', 'style', 'textarea', 'noscript', 'template'];

    /** @var \stdClass[] Tags with number, name, close, start, length, attributes and their place in the text. */
    private array $tags = [];

    /** @var string The page without markup, still in its own encoding. */
    private string $text = '';

    /** @var array[] Changes, each with start, length and the new bytes. */
    private array $edits = [];

    /** @var string Encoding for reading. */
    private readonly string $encoding;

    /**
     * Reads the tags.
     *
     * @param string $html The page.
     * @throws unreadable_exception
     */
    public function __construct(
        /** @var string The page. */
        private readonly string $html
    ) {
        if (strlen($html) > self::MAXBYTES) {
            throw new unreadable_exception('toolarge', 'page');
        }
        if (str_contains(substr($html, 0, 1000), "\0")) {
            throw new unreadable_exception('unsupported', 'page in UTF-16');
        }
        $this->encoding = self::find_encoding($html);
        $this->scan();
    }

    /**
     * Encoding of the page: what it says itself, if that fits, else what its letters look like.
     *
     * @param string $html The page.
     * @return string
     * @throws unreadable_exception
     */
    private static function find_encoding(string $html): string {
        if (str_contains($html, "\x1B$") || str_contains($html, "\x1B(")) {
            // Japanese mail format: its letters look like tags.
            throw new unreadable_exception('unsupported', 'page in ISO-2022');
        }
        if (mb_check_encoding($html, 'UTF-8')) {
            return 'UTF-8';
        }
        preg_match('/charset\s*=\s*["\']?([\w:-]+)/i', substr($html, 0, 4096), $match);
        $noted = strtoupper($match[1] ?? '');
        // Browsers read both as the larger sets of Windows.
        $noted = ['ISO-8859-1' => 'WINDOWS-1252', 'GB2312' => 'GB18030', 'GBK' => 'GB18030', 'SHIFT_JIS' => 'CP932',
            'EUC-KR' => 'CP949'][$noted] ?? $noted;
        $isfit = !in_array($noted, ['', 'UTF-8'], true) && encoding::convert($html, $noted) !== null;
        return $isfit ? $noted : encoding::guess($html) ?? 'WINDOWS-1252';
    }

    /**
     * Collects the tags and the text between them, in one pass from the beginning to the end.
     *
     * @throws unreadable_exception
     */
    private function scan(): void {
        $tag = '~<(/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~A';
        $length = strlen($this->html);
        $last = (int) strrpos($this->html, '>');
        $done = 0;
        $at = 0;
        $broken = 0;
        while (($at = strpos($this->html, '<', $at)) !== false) {
            patience::check();
            $end = $this->end_of_special($at);
            // A sign without a letter behind it belongs to the text. Looking for its end would take long in large files.
            $istag = $at < $last && preg_match('~/?[a-zA-Z]~A', $this->html, $match, 0, $at + 1);
            if ($end === 0 && (!$istag || !preg_match($tag, $this->html, $match, 0, $at))) {
                $broken += $istag ? 1 : 0;
                if ($broken > self::MAXBROKEN) {
                    throw new unreadable_exception('damaged', 'too many tags without an end');
                }
                $at++;
                continue;
            }
            $this->text .= substr($this->html, $done, $at - $done) . ' ';
            if ($end > 0) {
                $at = $done = $end;
                continue;
            }
            $name = strtolower($match[2]);
            $isclose = $match[1] === '/';
            if (in_array($name, self::TAGS, true)) {
                $this->tags[] = (object) [
                    'number' => count($this->tags),
                    'name' => $name,
                    'close' => $isclose,
                    'start' => $at,
                    'length' => strlen($match[0]),
                    'attributes' => $match[3],
                    'text' => strlen($this->text),
                ];
            }
            $at += strlen($match[0]);
            if (!$isclose && in_array($name, self::RAW, true) && !str_ends_with(rtrim($match[3]), '/')) {
                $close = stripos($this->html, '</' . $name, $at);
                $at = $close === false ? $length : $close;
            }
            $done = $at;
        }
        $this->text .= substr($this->html, $done);
    }

    /**
     * End of a comment or of a part without markup.
     *
     * @param int $at Where it may begin.
     * @return int 0 when there is none at this place.
     */
    private function end_of_special(int $at): int {
        foreach (['<!--' => '-->', '<![CDATA[' => ']]>', '<!' => '>', '<?' => '>'] as $open => $close) {
            if (substr_compare($this->html, $open, $at, strlen($open)) === 0) {
                $end = strpos($this->html, $close, $at + strlen($open));
                return $end === false ? strlen($this->html) : $end + strlen($close);
            }
        }
        return 0;
    }

    /**
     * Opening tags with one of the names, in their order.
     *
     * @param string ...$names The names.
     * @return \stdClass[]
     */
    public function tags(string ...$names): array {
        return array_values(array_filter(
            $this->tags,
            static fn(\stdClass $tag): bool => !$tag->close && in_array($tag->name, $names, true)
        ));
    }

    /**
     * Value of an attribute.
     *
     * @param \stdClass $tag The tag.
     * @param string $name Name of the attribute.
     * @return string|null Null when it is not there.
     */
    public function attribute(\stdClass $tag, string $name): ?string {
        $place = $this->find_attribute($tag, $name);
        return $place === null ? null : $this->decode(trim($place[2], '"\''));
    }

    /**
     * Place of an attribute.
     *
     * @param \stdClass $tag The tag.
     * @param string $name Name of the attribute.
     * @return array|null Start, length and raw value.
     */
    private function find_attribute(\stdClass $tag, string $name): ?array {
        $pattern = '~([^\s=/"\'>]++)(?:\s*+=\s*+("[^"]*+"|\'[^\']*+\'|[^\s"\'>]++))?~';
        preg_match_all($pattern, $tag->attributes, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $base = $tag->start + 1 + strlen($tag->name);
        foreach ($all as $match) {
            if (strtolower($match[1][0]) === $name) {
                return [$base + $match[0][1], strlen($match[0][0]), $match[2][0] ?? ''];
            }
        }
        return null;
    }

    /**
     * Whether an element is the first thing inside of another one, apart from blanks and comments.
     *
     * @param \stdClass $outer The outer tag.
     * @param \stdClass $inner The inner tag.
     * @return bool
     */
    public function is_first_child(\stdClass $outer, \stdClass $inner): bool {
        $from = $outer->start + $outer->length;
        $between = substr($this->html, $from, $inner->start - $from);
        return trim(preg_replace('~<!--.*?-->~s', '', $between) ?? $between) === '';
    }

    /**
     * Visible text from a tag to its end.
     *
     * @param \stdClass $tag The opening tag.
     * @return string
     */
    public function text(\stdClass $tag): string {
        $close = $this->closing($tag);
        return $close ? $this->plain(substr($this->text, $tag->text, $close->text - $tag->text)) : '';
    }

    /**
     * The next closing tag with the same name.
     *
     * @param \stdClass $tag The opening tag.
     * @return \stdClass|null
     */
    private function closing(\stdClass $tag): ?\stdClass {
        patience::check();
        // Only the tags behind this one: a page can have ten thousand links.
        for ($i = $tag->number + 1; $i < count($this->tags); $i++) {
            if ($this->tags[$i]->close && $this->tags[$i]->name === $tag->name) {
                return $this->tags[$i];
            }
            if ($i > $tag->number + self::MAXDISTANCE) {
                break;
            }
        }
        return null;
    }

    /**
     * The whole page in UTF-8.
     *
     * @return string
     */
    public function source(): string {
        return encoding::convert($this->html, $this->encoding) ?? $this->html;
    }

    /**
     * Whether the page says somewhere that its text runs from right to left.
     *
     * @return bool
     */
    public function has_direction(): bool {
        return (bool) preg_match('/\bdir\s*=\s*["\']?(rtl|auto)|direction\s*:\s*rtl/i', $this->html);
    }

    /**
     * Text of the whole page without titles, which are not shown on the page itself.
     *
     * @return string
     */
    public function all_text(): string {
        $text = '';
        $at = 0;
        foreach ($this->tags('title') as $title) {
            $close = $this->closing($title);
            if ($close && $title->text >= $at) {
                $text .= substr($this->text, $at, $title->text - $at) . ' ';
                $at = $close->text;
            }
        }
        return $this->plain($text . substr($this->text, $at));
    }

    /**
     * Beginning of a text, enough for the language.
     *
     * @return string
     */
    public function sample(): string {
        return mb_strcut($this->all_text(), 0, self::SAMPLE, 'UTF-8');
    }

    /**
     * Turns a piece of the text into UTF-8 with single blanks.
     *
     * @param string $raw The piece.
     * @return string
     */
    private function plain(string $raw): string {
        return trim(preg_replace('/\s+/u', ' ', $this->decode($raw)) ?? '');
    }

    /**
     * Turns raw bytes into UTF-8 without entities.
     *
     * @param string $raw The bytes.
     * @return string
     */
    private function decode(string $raw): string {
        $text = encoding::convert($raw, $this->encoding) ?? $raw;
        return html_entity_decode(mb_scrub($text, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Writes text as ASCII that is the same in all encodings.
     *
     * @param string $text Text in UTF-8.
     * @return string
     */
    private static function encode(string $text): string {
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        return mb_encode_numericentity($text, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    }

    /**
     * Sets an attribute.
     *
     * @param \stdClass $tag The tag.
     * @param string $name Name of the attribute.
     * @param string $value New value.
     */
    public function set_attribute(\stdClass $tag, string $name, string $value): void {
        $new = $name . '="' . self::encode($value) . '"';
        $place = $this->find_attribute($tag, $name);
        if ($place) {
            $this->edits[] = [$place[0], $place[1], $new];
        } else {
            $this->edits[] = [$tag->start + 1 + strlen($tag->name), 0, ' ' . $new];
        }
    }

    /**
     * Sets the title of the page.
     *
     * @param string $title The title.
     * @return bool False when the page has no head.
     */
    public function set_title(string $title): bool {
        $old = $this->tags('title')[0] ?? null;
        if ($old) {
            $from = $old->start + $old->length;
            $end = stripos($this->html, '</title', $from);
            if ($end === false) {
                return false;
            }
            $this->edits[] = [$from, $end - $from, self::encode($title)];
            return true;
        }
        $parent = $this->tags('head')[0] ?? null;
        if (!$parent) {
            return false;
        }
        $this->insert_after($parent, 'title', $title);
        return true;
    }

    /**
     * Puts a new element with a text right behind an opening tag.
     *
     * @param \stdClass $tag The tag.
     * @param string $name Name of the new element.
     * @param string $text Its text.
     */
    public function insert_after(\stdClass $tag, string $name, string $text): void {
        $this->edits[] = [$tag->start + $tag->length, 0, "<$name>" . self::encode($text) . "</$name>"];
    }

    /**
     * Tables that hold data but have no column headings. Tables inside of tables only arrange the page.
     *
     * @return array[] For each table the cells of its first row, as pairs of an opening and a closing tag.
     */
    public function tables_without_header(): array {
        $open = [];
        $found = [];
        foreach ($this->tags as $tag) {
            patience::check();
            if ($tag->name === 'table' && !$tag->close) {
                if ($open) {
                    // Those further out are marked already.
                    end($open)->nested = true;
                }
                $open[] = (object) ['start' => $tag->start, 'rows' => 0, 'cells' => [], 'nested' => (bool) $open,
                    'header' => in_array($this->attribute($tag, 'role'), ['presentation', 'none'], true)];
                continue;
            }
            $table = end($open);
            if (!$table) {
                continue;
            }
            if ($tag->name === 'table') {
                array_pop($open);
                if (!$table->header && !$table->nested && $table->rows > 1 && count($table->cells) > 1) {
                    $found[$table->start] = $table->cells;
                }
            } else if ($tag->name === 'tr' && !$tag->close) {
                $table->rows++;
            } else if ($tag->name === 'th') {
                $table->header = true;
            } else if ($tag->name === 'td' && $table->rows === 1) {
                if (!$tag->close) {
                    $table->cells[] = [$tag, null];
                } else if ($table->cells) {
                    $table->cells[count($table->cells) - 1][1] = $tag;
                }
            }
        }
        ksort($found);
        return array_values($found);
    }

    /**
     * Turns cells into column headings.
     *
     * @param array[] $cells Pairs from tables_without_header().
     */
    public function set_header(array $cells): void {
        foreach ($cells as [$open, $close]) {
            $scope = $this->find_attribute($open, 'scope') ? '' : ' scope="col"';
            $this->edits[] = [$open->start + 1, 2, 'th' . $scope];
            if ($close) {
                $this->edits[] = [$close->start + 2, 2, 'th'];
            }
        }
    }

    /**
     * The page with all changes.
     *
     * @return string
     */
    public function result(): string {
        $edits = $this->edits;
        usort($edits, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $result = '';
        $at = 0;
        foreach ($edits as [$start, $length, $new]) {
            if ($start < $at) {
                // Two orders for one place, the first one counts.
                continue;
            }
            $result .= substr($this->html, $at, $start - $at) . $new;
            $at = $start + $length;
        }
        return $result . substr($this->html, $at);
    }
}
