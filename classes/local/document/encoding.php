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
 * Finds out how the letters of an old text file are stored, and turns them into UTF-8.
 *
 * Such a file does not say it. Each candidate is tried, and the one whose result looks like a real language wins.
 * When none does, the answer is "not known": a wrong guess would destroy the text.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class encoding {
    /** @var int Bytes that are enough for the guess. */
    private const SAMPLE = 30000;

    /** @var string[][] Languages by encoding, for texts that consist mostly of letters outside of ASCII. */
    private const FOREIGN = [
        'WINDOWS-1253' => ['el'],
        'WINDOWS-1255' => ['he'],
        'WINDOWS-1256' => ['ar', 'fa', 'ur'],
        'WINDOWS-1251' => ['ru', 'uk', 'bg', 'sr', 'be', 'mk'],
        'KOI8-R' => ['ru'],
        'TIS-620' => ['th'],
    ];

    /** @var string[] Words that have to be there, because letters alone fit any bytes. */
    private const PROOF = [
        'WINDOWS-1253' => '/(^|\s)(και|το|είναι|να|του|της|την|με)\s/u',
        'WINDOWS-1255' => '/(^|\s)(של|את|הוא|היא|על|לא|זה|עם)\s/u',
    ];

    /** @var string[][] Languages by encoding, for texts with single letters outside of ASCII. */
    private const LATIN = [
        'WINDOWS-1250' => ['pl', 'cs', 'sk', 'hu', 'sl', 'hr', 'ro'],
        'WINDOWS-1254' => ['tr'],
        'WINDOWS-1257' => ['lt', 'lv', 'et'],
    ];

    /** @var string[] Most frequent signs by encoding. The same bytes give rare signs in the wrong one. */
    private const EASTERN = [
        'GB18030' => '的一是不了在人有我他这中大来上国个到说们为子和你地出道也时年得就那要下以生会自着去之过家学对可里后小么心多天而能好都然'
            . '没日于起还发成事只作当想看文无开手用主行方又如前所本见经面公同三已从动两长知样现分将外但些与高意进把法此实回二理点明其种',
        'BIG5' => '的一是不了在人有我他這中大來上國個到說們為子和你地出道也時年得就那要下以生會自著去之過家學對可裡後小麼心多天而能好都然'
            . '沒日於起還發成事只作當想看文無開手用主行方又如前所本見經面公同三已從動兩長知樣現分將外但些與高意進把法此實回二理點明其種',
        'CP932' => 'のにはをたがでてとしれさいるすなもこかっらりあまくよきうつどおけそえせわんじだ',
        'EUC-JP' => 'のにはをたがでてとしれさいるすなもこかっらりあまくよきうつどおけそえせわんじだ',
        'CP949' => '이다의는을를에가은고하지로한사도기서어자리나시인대해아과수일그정있들것으부장게보제전공상성스',
    ];

    /**
     * Encoding of a text.
     *
     * @param string $bytes The text.
     * @return string|null Null when it is not clear.
     */
    public static function guess(string $bytes): ?string {
        $bom = ['UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF"];
        foreach ($bom as $name => $mark) {
            if (str_starts_with($bytes, $mark)) {
                return $name;
            }
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return 'UTF-8';
        }
        $sample = $bytes;
        if (strlen($bytes) > self::SAMPLE) {
            // Cut behind a blank or a line, never inside of a letter.
            $sample = substr($bytes, 0, self::SAMPLE);
            $sample = substr($sample, 0, max(strrpos($sample, "\n"), strrpos($sample, ' ')) ?: self::SAMPLE);
        }
        $letters = (int) preg_match_all('/[A-Za-z]/', $sample);
        $others = (int) preg_match_all('/[\x80-\xFF]/', $sample);
        if ($others < 0.4 * ($letters + $others)) {
            return self::by_language($sample, self::LATIN) ?? 'WINDOWS-1252';
        }
        return self::by_signs($sample) ?? self::by_language($sample, self::FOREIGN);
    }

    /**
     * The encoding whose result is in a language that uses it.
     *
     * @param string $sample The text.
     * @param string[][] $candidates Languages by encoding.
     * @return string|null
     */
    private static function by_language(string $sample, array $candidates): ?string {
        foreach ($candidates as $name => $languages) {
            $text = self::convert($sample, $name);
            if ($text === null || !preg_match(self::PROOF[$name] ?? '//', $text)) {
                continue;
            }
            if (in_array(language::detect($text, 3), $languages, true)) {
                return $name;
            }
        }
        return null;
    }

    /**
     * The East Asian encoding whose result has the most frequent signs.
     *
     * @param string $sample The text.
     * @return string|null
     */
    private static function by_signs(string $sample): ?string {
        $best = null;
        $most = 0.25;
        foreach (self::EASTERN as $name => $signs) {
            $text = self::convert($sample, $name);
            $number = $text === null ? 0 : (int) preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text);
            if ($number < 4) {
                continue;
            }
            $share = preg_match_all('/[' . $signs . ']/u', $text) / $number;
            if ($share > $most) {
                $best = $name;
                $most = $share;
            }
        }
        return $best;
    }

    /**
     * Turns a text into UTF-8.
     *
     * @param string $bytes The text.
     * @param string $from Its encoding.
     * @return string|null Null when the bytes do not fit the encoding, or it is not known here.
     */
    public static function convert(string $bytes, string $from): ?string {
        if (str_starts_with($from, 'UTF-16')) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', $from);
        }
        if (strtoupper($from) === 'UTF-8') {
            return $bytes;
        }
        $text = @iconv($from, 'UTF-8', $bytes);
        if ($text === false && strtoupper($from) === 'WINDOWS-1252') {
            // Five bytes have no meaning there. This function of PHP puts a control sign for them.
            $text = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        return $text === false ? null : $text;
    }
}
