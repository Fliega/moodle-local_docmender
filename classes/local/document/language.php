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
 * Recognises the language of a text by its most common short words.
 *
 * A screen reader picks its voice by the language noted in the file. A German text marked as English is read with
 * an English voice and cannot be understood. The method is simple on purpose: when it is not sure, it says nothing.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class language {
    /** @var string[] Common words that are rare in the other languages of this list. */
    private const WORDS = [
        'en' => 'the of and to is that it for with as was on are be this by have from or which not you were their has been will',
        'de' => 'der die das und ist nicht ein eine zu den mit von auf für im dem sich auch werden wird oder sind bei als nach '
            . 'wie aus',
        'fr' => 'le les et des est une dans que pour pas sur qui au avec ce sont aux du par plus cette être nous vous ou',
        'es' => 'el los las y que una es por con para del se lo como más pero sus al son este esta entre también cuando ser',
        'it' => 'il di che è la per una sono con non del della si gli dei nel alla le anche più come questo questa delle ed',
        'pt' => 'o os as e que um uma não para com por dos das mais como são ao também pela pelo seu sua foi ser está',
        'nl' => 'de het een van en is dat niet op te zijn voor met die aan er ook als bij maar om wordt door naar worden',
    ];

    /** @var int Words that are looked at. */
    private const SAMPLE = 6000;

    /**
     * The language of a text.
     *
     * @param string $text Plain text.
     * @param int $least Common words that have to be found before an answer is given.
     * @return string Two letters, or empty when it is not clear.
     */
    public static function detect(string $text, int $least = 12): string {
        static $lists = null;
        if ($lists === null) {
            $lists = array_map(static fn(string $words): array => array_flip(explode(' ', $words)), self::WORDS);
        }
        $words = preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower(mb_substr($text, 0, 60000)), self::SAMPLE, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return '';
        }
        $hits = array_fill_keys(array_keys($lists), 0);
        foreach ($words as $word) {
            foreach ($lists as $code => $list) {
                $hits[$code] += isset($list[$word]) ? 1 : 0;
            }
        }
        arsort($hits);
        [$first, $second] = array_slice(array_values($hits), 0, 2);
        $clear = $first >= $least && $first >= 1.5 * $second && $first >= 0.12 * count($words);
        return $clear ? (string) array_key_first($hits) : '';
    }

    /**
     * Full language tag for a short one. Office programs want a country as well.
     *
     * @param string $code Two letters, or a full tag.
     * @return string For example "de-DE", or empty when it is not a language tag.
     */
    public static function tag(string $code): string {
        $known = ['en' => 'en-GB', 'de' => 'de-DE', 'fr' => 'fr-FR', 'es' => 'es-ES', 'it' => 'it-IT', 'pt' => 'pt-PT',
            'nl' => 'nl-NL'];
        $code = str_replace('_', '-', trim($code));
        if (isset($known[strtolower($code)])) {
            return $known[strtolower($code)];
        }
        return preg_match('/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|\d{3}))?$/', $code) ? $code : '';
    }

    /**
     * The first part of a tag, "de" for "de-CH".
     *
     * @param string $tag Language tag.
     * @return string
     */
    public static function base(string $tag): string {
        return strtolower(strtok($tag . '-', '-_') ?: '');
    }
}
