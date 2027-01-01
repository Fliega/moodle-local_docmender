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
 * Reads the objects of a PDF file (ISO 32000) as raw text, just enough to answer questions about its structure.
 *
 * Nothing is drawn and no program of the system is called. Values stay in their written form, so that a changed
 * object can be written again without losing entries that this class does not know.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_reader {
    /** @var int Largest file. It is kept in memory. */
    public const MAXSIZE = 52428800;

    /** @var int Largest stream after unpacking. */
    private const MAXSTREAM = 33554432;

    /** @var int Most objects. */
    private const MAXOBJECTS = 500000;

    /** @var string The whole file. */
    public readonly string $data;

    /** @var bool[] Objects whose length is being looked up, by offset. */
    private array $open = [];

    /** @var array Place of each object: [offset] or [number of the stream, index]. */
    private array $places = [];

    /** @var string[] Entries of the newest trailer. */
    private array $trailer = [];

    /** @var array[] Unpacked object streams. */
    private array $streams = [];

    /** @var int Offset of the newest table of objects. */
    public readonly int $start;

    /** @var bool Whether the newest table of objects is a stream. */
    public readonly bool $modern;

    /**
     * Opens the file.
     *
     * @param string $path Full path of the file.
     * @throws unreadable_exception
     */
    public function __construct(string $path) {
        if (filesize($path) > self::MAXSIZE) {
            throw new unreadable_exception('toolarge', 'PDF');
        }
        $this->data = (string) file_get_contents($path);
        $cut = strpos(substr($this->data, 0, 1024), '%PDF-');
        if ($cut !== 0) {
            // With bytes in front of the header all offsets are shifted.
            throw new unreadable_exception('damaged', 'no PDF header');
        }
        if (!preg_match_all('/startxref\s+(\d+)/', substr($this->data, -2048), $match)) {
            throw new unreadable_exception('damaged', 'no startxref');
        }
        $this->start = (int) end($match[1]);
        $this->modern = !preg_match('/\Gxref/', $this->data, $unused, 0, min($this->start, strlen($this->data)));
        $this->read_tables();
        if (!isset($this->trailer['Root'])) {
            throw new unreadable_exception('damaged', 'no root');
        }
    }

    /**
     * Follows the chain of tables from the newest to the oldest.
     *
     * @throws unreadable_exception
     */
    private function read_tables(): void {
        $queue = [$this->start];
        $seen = [];
        while ($queue) {
            $at = array_shift($queue);
            if (isset($seen[$at]) || $at < 0 || $at >= strlen($this->data)) {
                continue;
            }
            $seen[$at] = true;
            $trailer = preg_match('/\Gxref\s+/', $this->data, $match, 0, $at)
                ? $this->read_table($at + strlen($match[0]))
                : $this->read_table_stream($at);
            // The newest value of each entry counts.
            $this->trailer += $trailer;
            foreach (['XRefStm', 'Prev'] as $key) {
                if (isset($trailer[$key]) && ctype_digit($trailer[$key])) {
                    $queue[] = (int) $trailer[$key];
                }
            }
        }
    }

    /**
     * Reads a table in the old form.
     *
     * @param int $at Offset after the word "xref".
     * @return string[] Entries of its trailer.
     * @throws unreadable_exception
     */
    private function read_table(int $at): array {
        while (preg_match('/\G\s*(\d+)\s+(\d+)\s+/', $this->data, $match, 0, $at)) {
            $at += strlen($match[0]);
            [$first, $number] = [(int) $match[1], (int) $match[2]];
            if ($number > self::MAXOBJECTS) {
                throw new unreadable_exception('toolarge', 'objects');
            }
            for ($i = 0; $i < $number; $i++) {
                if (!preg_match('/\G\s*(\d{1,10})\s+(\d{1,5})\s+([nf])/', $this->data, $row, 0, $at)) {
                    throw new unreadable_exception('damaged', 'xref row');
                }
                $at += strlen($row[0]);
                if ($row[3] === 'n') {
                    $this->places[$first + $i] ??= [(int) $row[1]];
                } else {
                    $this->places[$first + $i] ??= [];
                }
            }
        }
        if (!preg_match('/\G\s*trailer\s*/', $this->data, $match, 0, $at)) {
            throw new unreadable_exception('damaged', 'no trailer');
        }
        $at += strlen($match[0]);
        return $this->entries(substr($this->data, $at, $this->end($this->data, $at) - $at));
    }

    /**
     * Reads a table in the form of a stream (PDF 1.5 and later).
     *
     * @param int $at Offset of the object.
     * @return string[] Entries of the stream, which are those of a trailer.
     * @throws unreadable_exception
     */
    private function read_table_stream(int $at): array {
        $object = $this->object_at($at);
        $entries = $this->entries($object);
        if (($entries['Type'] ?? '') !== '/XRef') {
            throw new unreadable_exception('damaged', 'no xref stream');
        }
        $content = $this->unpack($object, $entries);
        $widths = array_map('intval', preg_split('/\s+/', trim($entries['W'] ?? '', '[] '), -1, PREG_SPLIT_NO_EMPTY));
        $length = array_sum($widths);
        if (count($widths) !== 3 || $length < 1 || $length > 24) {
            throw new unreadable_exception('damaged', 'xref widths');
        }
        $ranges = preg_split(
            '/\s+/',
            trim($entries['Index'] ?? '[0 ' . ($entries['Size'] ?? 0) . ']', '[] '),
            -1,
            PREG_SPLIT_NO_EMPTY
        );
        $place = 0;
        foreach (array_chunk(array_map('intval', $ranges), 2) as [$first, $number]) {
            for ($i = 0; $i < $number && $place + $length <= strlen($content); $i++, $place += $length) {
                patience::check();
                $type = $widths[0] === 0 ? 1 : self::number(substr($content, $place, $widths[0]));
                $two = self::number(substr($content, $place + $widths[0], $widths[1]));
                $three = self::number(substr($content, $place + $widths[0] + $widths[1], $widths[2]));
                $this->places[$first + $i] ??= match ($type) {
                    1 => [$two],
                    2 => [$two, $three],
                    default => [],
                };
            }
            if (count($this->places) > self::MAXOBJECTS) {
                throw new unreadable_exception('toolarge', 'objects');
            }
        }
        return $entries;
    }

    /**
     * Big-endian number.
     *
     * @param string $bytes The bytes.
     * @return int
     */
    private static function number(string $bytes): int {
        $number = 0;
        foreach (str_split($bytes === '' ? "\0" : $bytes) as $byte) {
            $number = ($number << 8) | ord($byte);
        }
        return $number;
    }

    /**
     * Entries of the trailer.
     *
     * @return string[]
     */
    public function trailer(): array {
        return $this->trailer;
    }

    /**
     * Follows a reference. Other values are returned as they are.
     *
     * @param string $value Written value.
     * @return string Written value of the object.
     * @throws unreadable_exception
     */
    public function resolve(string $value): string {
        for ($i = 0; $i < 10 && preg_match('/^(\d+)\s+\d+\s+R$/', $value, $match); $i++) {
            $value = $this->object((int) $match[1]);
        }
        return $value;
    }

    /**
     * Number of the object a reference points to.
     *
     * @param string $value Written value.
     * @return int 0 when it is not a reference.
     */
    public static function reference(string $value): int {
        return preg_match('/^(\d+)\s+\d+\s+R$/', $value, $match) ? (int) $match[1] : 0;
    }

    /**
     * Generation of the object a reference points to.
     *
     * @param string $value Written value.
     * @return int
     */
    public static function generation(string $value): int {
        return preg_match('/^\d+\s+(\d+)\s+R$/', $value, $match) ? (int) $match[1] : 0;
    }

    /**
     * An object by its number, with its stream.
     *
     * @param int $number The number.
     * @return string "null" when it does not exist.
     * @throws unreadable_exception
     */
    public function object(int $number): string {
        $place = $this->places[$number] ?? [];
        if (count($place) === 1) {
            return $this->object_at($place[0], $number);
        }
        return count($place) === 2 ? ($this->object_stream($place[0])[$number] ?? 'null') : 'null';
    }

    /**
     * An object at an offset.
     *
     * @param int $at The offset.
     * @param int|null $expected The number it should have.
     * @return string
     * @throws unreadable_exception
     */
    private function object_at(int $at, ?int $expected = null): string {
        patience::check();
        if ($at >= strlen($this->data) || !preg_match('/\G\s*(\d+)\s+\d+\s+obj\s*/', $this->data, $match, 0, $at)) {
            throw new unreadable_exception('damaged', 'object offset');
        }
        if ($expected !== null && (int) $match[1] !== $expected) {
            throw new unreadable_exception('damaged', 'object number');
        }
        $from = $at + strlen($match[0]);
        $to = $this->end($this->data, $from);
        if (preg_match('/\G\s*stream\r?\n/', $this->data, $match, 0, $to)) {
            // The stream stays attached to its dictionary until somebody asks for it.
            if (isset($this->open[$at])) {
                throw new unreadable_exception('damaged', 'length that depends on itself');
            }
            $this->open[$at] = true;
            try {
                $length = $this->resolve($this->entries(substr($this->data, $from, $to - $from))['Length'] ?? '0');
            } finally {
                unset($this->open[$at]);
            }
            $to += strlen($match[0]) + (int) $length;
        }
        return substr($this->data, $from, $to - $from);
    }

    /**
     * Objects that are packed together in one stream.
     *
     * @param int $number Number of the stream.
     * @return string[] Objects by number.
     * @throws unreadable_exception
     */
    private function object_stream(int $number): array {
        if (isset($this->streams[$number])) {
            return $this->streams[$number];
        }
        // An object stream inside of another one is not allowed and would lead to a circle.
        if (count($this->places[$number] ?? []) !== 1) {
            throw new unreadable_exception('damaged', 'object stream');
        }
        $object = $this->object($number);
        $entries = $this->entries($object);
        $content = $this->unpack($object, $entries);
        $first = (int) $this->resolve($entries['First'] ?? '0');
        $list = preg_split('/\s+/', trim(substr($content, 0, $first)), -1, PREG_SPLIT_NO_EMPTY);
        $objects = [];
        foreach (array_chunk($list, 2) as $pair) {
            patience::check();
            $from = $first + (int) ($pair[1] ?? PHP_INT_MAX >> 1);
            if ($from < strlen($content)) {
                $objects[(int) $pair[0]] = substr($content, $from, $this->end($content, $from) - $from);
            }
        }
        return $this->streams[$number] = $objects;
    }

    /**
     * Content of a stream.
     *
     * @param string $object Written object.
     * @param string[]|null $entries Its entries, if they are known.
     * @return string
     * @throws unreadable_exception
     */
    public function unpack(string $object, ?array $entries = null): string {
        $entries ??= $this->entries($object);
        $to = $this->end($object, 0);
        if (!preg_match('/\G\s*stream\r?\n/', $object, $match, 0, $to)) {
            return '';
        }
        $content = substr($object, $to + strlen($match[0]));
        $filter = trim($this->resolve($entries['Filter'] ?? ''), "[] \r\n\t");
        if ($filter === '') {
            return $content;
        }
        if ($filter !== '/FlateDecode' && $filter !== '/Fl') {
            throw new unreadable_exception('unsupported', 'filter ' . $filter);
        }
        $plain = $this->inflate($content);
        $settings = $this->resolve(trim($entries['DecodeParms'] ?? '', '[] '));
        $settings = str_starts_with($settings, '<<') ? $this->entries($settings) : [];
        $predictor = (int) ($settings['Predictor'] ?? 1);
        return $predictor >= 10 ? self::unpredict($plain, (int) ($settings['Columns'] ?? 1)) : $plain;
    }

    /**
     * Unpacks without trusting the size: a few kilobytes can become gigabytes.
     *
     * @param string $content Packed bytes.
     * @return string
     * @throws unreadable_exception
     */
    private function inflate(string $content): string {
        $context = inflate_init(ZLIB_ENCODING_DEFLATE);
        $plain = '';
        foreach (str_split($content, 16384) as $chunk) {
            $piece = inflate_get_status($context) === ZLIB_STREAM_END ? '' : @inflate_add($context, $chunk);
            if ($piece === false) {
                throw new unreadable_exception('damaged', 'packed stream');
            }
            $plain .= $piece;
            if (strlen($plain) > self::MAXSTREAM) {
                throw new unreadable_exception('toolarge', 'stream');
            }
        }
        return $plain;
    }

    /**
     * Takes back the prediction of PNG, which the tables of objects are stored with.
     *
     * @param string $content Rows with a leading byte for the kind of prediction.
     * @param int $columns Bytes of a row.
     * @return string
     * @throws unreadable_exception
     */
    private static function unpredict(string $content, int $columns): string {
        if ($columns < 1 || $columns > 4096) {
            throw new unreadable_exception('damaged', 'columns');
        }
        $above = array_fill(0, $columns, 0);
        $plain = '';
        foreach (str_split($content, $columns + 1) as $row) {
            patience::check();
            if (strlen($row) !== $columns + 1) {
                break;
            }
            $kind = ord($row[0]);
            $left = 0;
            $corner = 0;
            for ($i = 0; $i < $columns; $i++) {
                $up = $above[$i];
                $value = ord($row[$i + 1]) + match ($kind) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => self::paeth($left, $up, $corner),
                    default => throw new unreadable_exception('damaged', 'prediction'),
                };
                $left = $value & 255;
                $corner = $up;
                $above[$i] = $left;
                $plain .= chr($left);
            }
        }
        return $plain;
    }

    /**
     * The predictor of Paeth from the PNG standard.
     *
     * @param int $left Byte on the left.
     * @param int $up Byte above.
     * @param int $corner Byte above on the left.
     * @return int
     */
    private static function paeth(int $left, int $up, int $corner): int {
        $guess = $left + $up - $corner;
        [$a, $b, $c] = [abs($guess - $left), abs($guess - $up), abs($guess - $corner)];
        if ($a <= $b && $a <= $c) {
            return $left;
        }
        return $b <= $c ? $up : $corner;
    }

    /**
     * Entries of a dictionary in their written form.
     *
     * @param string $object Written dictionary.
     * @return string[] Values by key without the slash.
     * @throws unreadable_exception
     */
    public function entries(string $object): array {
        $entries = [];
        $at = strspn($object, " \r\n\t\f\0");
        if (substr($object, $at, 2) !== '<<') {
            return [];
        }
        $at += 2;
        while (true) {
            $at = self::skip($object, $at);
            if (substr($object, $at, 2) === '>>') {
                return $entries;
            }
            $to = $this->end($object, $at);
            $key = substr($object, $at, $to - $at);
            if (!str_starts_with($key, '/')) {
                throw new unreadable_exception('damaged', 'dictionary');
            }
            $at = self::skip($object, $to);
            $to = $this->end($object, $at);
            $entries[substr($key, 1)] ??= substr($object, $at, $to - $at);
            $at = $to;
        }
    }

    /**
     * Skips blanks and comments.
     *
     * @param string $text The text.
     * @param int $at Offset.
     * @return int
     */
    private static function skip(string $text, int $at): int {
        while (true) {
            $at += strspn($text, " \r\n\t\f\0", $at);
            if (($text[$at] ?? '') !== '%') {
                return $at;
            }
            $at += strcspn($text, "\r\n", $at);
        }
    }

    /**
     * End of the value that starts at an offset.
     *
     * @param string $text The text.
     * @param int $at Offset of the first sign.
     * @param int $depth How deep values are nested.
     * @return int Offset after the last sign.
     * @throws unreadable_exception
     */
    private function end(string $text, int $at, int $depth = 0): int {
        $at = self::skip($text, $at);
        $sign = $text[$at] ?? '';
        if ($sign === '' || $depth > 60) {
            throw new unreadable_exception('damaged', 'value');
        }
        $double = substr($text, $at, 2);
        if ($double === '<<' || $sign === '[') {
            $close = $sign === '[' ? ']' : '>>';
            $at += $sign === '[' ? 1 : 2;
            while (true) {
                $at = self::skip($text, $at);
                if (substr($text, $at, strlen($close)) === $close) {
                    return $at + strlen($close);
                }
                $at = $this->end($text, $at, $depth + 1);
            }
        }
        if ($sign === '(') {
            return self::end_of_text($text, $at);
        }
        if ($sign === '<') {
            $to = strpos($text, '>', $at);
            return $to === false ? throw new unreadable_exception('damaged', 'hex text') : $to + 1;
        }
        if ($sign === '/') {
            return $at + 1 + strcspn($text, " \r\n\t\f\0()<>[]{}/%", $at + 1);
        }
        if (preg_match('/\G\d+\s+\d+\s+R(?![A-Za-z])/', $text, $match, 0, $at)) {
            return $at + strlen($match[0]);
        }
        $length = strcspn($text, " \r\n\t\f\0()<>[]{}/%", $at);
        return $length > 0 ? $at + $length : throw new unreadable_exception('damaged', 'sign');
    }

    /**
     * End of a text in brackets, which can hold further brackets.
     *
     * @param string $text The text.
     * @param int $at Offset of the first bracket.
     * @return int Offset after the last bracket.
     * @throws unreadable_exception
     */
    private static function end_of_text(string $text, int $at): int {
        $open = 0;
        for ($end = strlen($text); $at < $end; $at++) {
            $at += strcspn($text, '()\\', $at);
            switch ($text[$at] ?? '') {
                case '(':
                    $open++;
                    break;
                case ')':
                    if (--$open === 0) {
                        return $at + 1;
                    }
                    break;
                case '\\':
                    $at++;
                    break;
            }
        }
        throw new unreadable_exception('damaged', 'text');
    }

    /**
     * Readable form of a written text.
     *
     * @param string $value Written value, for example "(Report)" or "<FEFF0041>".
     * @return string
     */
    public static function text(string $value): string {
        if (str_starts_with($value, '<') && !str_starts_with($value, '<<')) {
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', $value);
            $bytes = (string) hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
        } else if (str_starts_with($value, '(')) {
            $bytes = preg_replace_callback('/\\\\([0-7]{1,3}|\r\n|.)/s', static function (array $match): string {
                $plain = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", "\n" => '', "\r" => '', "\r\n" => ''];
                if (ctype_digit($match[1])) {
                    return chr(octdec($match[1]) & 255);
                }
                return $plain[$match[1]] ?? $match[1];
            }, substr($value, 1, -1));
        } else {
            return '';
        }
        if (str_starts_with($bytes, "\xFE\xFF")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return mb_scrub(substr($bytes, 3), 'UTF-8');
        }
        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }

    /**
     * Written form of a text.
     *
     * @param string $text The text.
     * @return string
     */
    public static function written(string $text): string {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
