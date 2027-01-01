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
 * an English voice and cannot be understood. Languages with letters of their own are known by these letters, the others
 * by words. The method is simple on purpose: when it is not sure, it says nothing.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class language {
    /** @var string[] Common words of languages with Latin letters. Words of several similar languages are left out. */
    private const LATIN = [
        'en' => 'the of and to is that it for with as was on are be this by have from or which not you were their has been will',
        'de' => 'der die das und ist nicht ein eine zu den mit von auf für im dem sich auch werden wird oder sind bei als nach '
            . 'wie aus',
        'fr' => 'le les et des est une dans que pour pas sur qui au avec ce sont aux du par plus cette être nous vous ou',
        'es' => 'el los las y que una es por con para del se lo como más pero sus al son este esta entre también cuando ser',
        'it' => 'il di che è la per una sono con non del della si gli dei nel alla le anche più come questo questa delle ed',
        'pt' => 'o os as e que um uma não para com por dos das mais como são ao também pela pelo seu sua foi ser está',
        'nl' => 'de het een van en is dat niet op te zijn voor met die aan er ook als bij maar om wordt door naar worden',
        'ca' => 'els les i és per amb dels als més són aquest aquesta també però seva seu va van hi ho entre què quan una que el',
        'gl' => 'o os as e que unha non para do da das máis é son tamén pola polo súa seu no nos está dunha nunha cando',
        'ro' => 'și de la în este care cu pe nu un sunt mai pentru că se al ale fi fost prin lui sau această acest din',
        'pl' => 'i w na nie się z do to że jest od jak po przez dla są oraz za lub być tym który które ich',
        'cs' => 'a v na je se z že to do s pro jsou které jako od nebo při podle který ve byl také být jeho k',
        'sk' => 'a v na je sa z že to do s pre sú ktoré ako od alebo pri podľa ktorý vo bol tiež byť jeho k',
        'sl' => 'in v je na za da so od ki s z kot ali pri tudi ne po iz lahko biti to ter bi',
        'hr' => 'i u na je se za da su od s koji koje kao ili iz po ne nije biti te koja bi kako pri',
        'sv' => 'och att det som en är på för med av den till inte ett om har de vid från eller kan när också',
        'da' => 'og at det som en er på for med af den til ikke et om har de ved fra eller kan når også blev meget nogle',
        'nb' => 'og at det som en er på for med av den til ikke et om har de ved fra eller kan når også ble mye noen',
        'is' => 'og að í er á sem til við um en það var ekki með fyrir af eru eða hann þess',
        'fi' => 'ja on ei että se oli ovat joka kun mutta myös tai niin kuin hän voi sen ole mukaan sekä jotka tämä',
        'et' => 'ja on ei et see oli kui ka või mis ta kes aga nii kuid oma selle need saab ning',
        'lv' => 'un ir ka no ar tas uz par kas kā bet vai nav pie arī šis tika gan lai pēc',
        'lt' => 'ir yra kad į su iš tai kaip ne bet ar buvo nuo per apie jo po dėl taip gali',
        'hu' => 'a az és hogy nem egy is van azt ez meg de csak mint vagy volt ha már még el',
        'tr' => 've bir bu için ile de da olarak olan daha çok gibi en kadar sonra ne ama veya değil var ise her',
        'az' => 'və bir bu üçün ilə də da olan daha çox kimi ki ən qədər sonra deyil var hər olaraq',
        'vi' => 'và của là có không được trong cho một các với này những người khi từ đã để đến như về',
        'id' => 'yang dan di dengan untuk pada ini dari dalam adalah tidak akan itu atau oleh sebagai juga dapat ke',
        'sw' => 'ya na wa kwa ni katika za la kama cha hii hiyo kuwa pia au lakini vya',
        'af' => 'die en van is nie het dit wat vir hy sy word deur wees kan jy hulle',
    ];

    /** @var string[] The same for Cyrillic letters. */
    private const CYRILLIC = [
        'ru' => 'и в не на что с по это как его но из у от за для так же или был бы при может также',
        'uk' => 'і в не на що з та це як до його але із у від за для так або був при може також є',
        'bg' => 'и в не на да за се от са с е по като но при или че който до във може още',
        'sr' => 'и у на је да се за су од са не који као или из по би али што те',
        'be' => 'і ў не на што з гэта як яго але у ад за для або быў пры можа таксама',
        'mk' => 'и во на да се од за со е не кој како или што ги но при може',
    ];

    /** @var string[] Letters that the other languages with Cyrillic letters do not have. They decide between two of them. */
    private const OWNLETTERS = ['ru' => 'ыэё', 'uk' => 'їєґ', 'bg' => 'ъ', 'sr' => 'јљњћђџ', 'be' => 'ўыэё', 'mk' => 'ѓќѕј'];

    /** @var string[] The same for Arabic letters. */
    private const ARABIC = [
        'ar' => 'في من على إلى أن هذا هذه التي الذي ما لا مع عن كان هو هي أو ذلك كل بين',
        'fa' => 'و در به از که این است را با آن برای یک می شود های خود تا بر',
        'ur' => 'کے میں کی ہے اور سے کا کو یہ نے پر ہیں کہ اس جو ایک بھی',
    ];

    /** @var string[] The same for Devanagari. */
    private const DEVANAGARI = [
        'hi' => 'है के में की और का से को यह हैं पर एक ने भी जो कि नहीं',
        'mr' => 'आहे आणि या व ते हे आहेत मध्ये ही तो असे किंवा',
        'ne' => 'छ र को मा छन् हो पनि यो गर्न भएको छैन',
    ];

    /** @var string[] Letters that belong to one language, or to a small one and a large one. */
    private const LETTERS = [
        'el' => 'Greek', 'he' => 'Hebrew', 'th' => 'Thai', 'ko' => 'Hangul', 'hy' => 'Armenian', 'ka' => 'Georgian',
        'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'gu' => 'Gujarati',
        'pa' => 'Gurmukhi', 'si' => 'Sinhala', 'km' => 'Khmer', 'lo' => 'Lao', 'my' => 'Myanmar', 'am' => 'Ethiopic',
    ];

    /** @var string[][] Languages that words or letters cannot tell apart for sure. */
    private const FAMILIES = [
        ['hr', 'bs', 'sr', 'sh', 'cnr'],
        ['da', 'nb', 'nn', 'no'],
        ['id', 'ms'],
        ['pt', 'gl'],
        ['he', 'iw', 'yi'],
        ['bn', 'as'],
        ['am', 'ti'],
        ['el', 'grc'],
        ['zh', 'yue', 'wuu', 'lzh'],
        ['fa', 'prs'],
        ['bg', 'mk'],
    ];

    /** @var string[] Full tags. Office programs want a country as well. */
    private const TAGS = ['en' => 'en-GB', 'de' => 'de-DE', 'fr' => 'fr-FR', 'es' => 'es-ES', 'it' => 'it-IT', 'pt' => 'pt-PT',
        'nl' => 'nl-NL', 'ca' => 'ca-ES', 'gl' => 'gl-ES', 'ro' => 'ro-RO', 'pl' => 'pl-PL', 'cs' => 'cs-CZ', 'sk' => 'sk-SK',
        'sl' => 'sl-SI', 'hr' => 'hr-HR', 'sv' => 'sv-SE', 'da' => 'da-DK', 'nb' => 'nb-NO', 'no' => 'nb-NO', 'nn' => 'nn-NO',
        'is' => 'is-IS', 'fi' => 'fi-FI', 'et' => 'et-EE', 'lv' => 'lv-LV', 'lt' => 'lt-LT', 'hu' => 'hu-HU', 'tr' => 'tr-TR',
        'vi' => 'vi-VN', 'id' => 'id-ID', 'af' => 'af-ZA', 'ru' => 'ru-RU', 'uk' => 'uk-UA', 'bg' => 'bg-BG', 'be' => 'be-BY',
        'mk' => 'mk-MK', 'ar' => 'ar-SA', 'fa' => 'fa-IR', 'ur' => 'ur-PK', 'he' => 'he-IL', 'el' => 'el-GR', 'th' => 'th-TH',
        'hi' => 'hi-IN', 'mr' => 'mr-IN', 'ne' => 'ne-NP', 'zh' => 'zh-CN', 'ja' => 'ja-JP', 'ko' => 'ko-KR', 'bn' => 'bn-BD',
        'ta' => 'ta-IN', 'te' => 'te-IN', 'ka' => 'ka-GE', 'hy' => 'hy-AM', 'sw' => 'sw-KE'];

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
        $text = mb_substr($text, 0, 60000);
        if (!preg_match('/[^\x{0000}-\x{036F}\x{1E00}-\x{1EFF}\x{2000}-\x{2BFF}]/u', $text)) {
            return self::by_words($text, self::LATIN, $least);
        }
        $letters = (int) preg_match_all('/\p{L}/u', $text);
        $has = static fn(string $script): int => (int) preg_match_all('/\p{' . $script . '}/u', $text);
        // Half of the letters have to be foreign. One Chinese sign is about as much as three Latin letters.
        $least *= 2;
        $kana = $has('Hiragana') + $has('Katakana');
        $han = $has('Han');
        if ($kana + $han >= $least && 3 * ($kana + $han) > $letters - $kana - $han) {
            return $kana > 0.1 * ($kana + $han) ? 'ja' : 'zh';
        }
        $lists = ['Arabic' => self::ARABIC, 'Cyrillic' => self::CYRILLIC, 'Devanagari' => self::DEVANAGARI];
        foreach ($lists as $script => $words) {
            if ($has($script) > 0.5 * $letters) {
                return self::by_words($text, $words, max(2, intdiv($least, 4)));
            }
        }
        foreach (self::LETTERS as $code => $script) {
            $number = $has($script);
            if ($number >= $least && $number > 0.5 * $letters) {
                return $code;
            }
        }
        return self::by_words($text, self::LATIN, intdiv($least, 2));
    }

    /**
     * The language whose common words are in a text.
     *
     * @param string $text Plain text.
     * @param string[] $candidates Common words by language.
     * @param int $least Words that have to be found.
     * @return string Empty when it is not clear.
     */
    private static function by_words(string $text, array $candidates, int $least): string {
        static $known = [];
        $lists = $known[array_key_first($candidates)]
            ??= array_map(static fn(string $words): array => array_flip(explode(' ', $words)), $candidates);
        $words = preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower($text), self::SAMPLE, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return '';
        }
        $hits = array_fill_keys(array_keys($lists), 0);
        foreach ($words as $word) {
            foreach ($lists as $code => $list) {
                $hits[$code] += isset($list[$word]) ? 1 : 0;
            }
        }
        $found = $hits;
        foreach (array_intersect_key(self::OWNLETTERS, $hits) as $code => $letters) {
            $hits[$code] += (int) preg_match_all('/[' . $letters . ']/iu', $text);
        }
        arsort($hits);
        $best = (string) array_key_first($hits);
        $first = array_shift($hits);
        foreach ($hits as $code => $number) {
            $iskin = self::fits($best, (string) $code);
            if ($iskin ? $number === $first : $first < 1.5 * $number) {
                return '';
            }
        }
        return $found[$best] >= $least && $found[$best] >= 0.12 * count($words) ? $best : '';
    }

    /**
     * Whether a noted language can be right for a recognised one.
     *
     * @param string $noted Language tag from a file.
     * @param string $heard Language from detect().
     * @return bool
     */
    public static function fits(string $noted, string $heard): bool {
        $noted = self::base($noted);
        foreach (self::FAMILIES as $family) {
            if (in_array($noted, $family, true) && in_array($heard, $family, true)) {
                return true;
            }
        }
        return $noted === $heard;
    }

    /**
     * The tag to suggest for a text. Chinese is written in two ways.
     *
     * @param string $text Plain text.
     * @return string Empty when the language is not clear.
     */
    public static function suggest(string $text): string {
        $heard = self::detect($text);
        if ($heard === 'zh') {
            $text = mb_substr($text, 0, 60000);
            $old = preg_match_all('/[這們國學為對發經會時個來說過後還與實點種]/u', $text);
            $new = preg_match_all('/[这们国学为对发经会时个来说过后还与实点种]/u', $text);
            return $old > $new ? 'zh-TW' : 'zh-CN';
        }
        return self::tag($heard);
    }

    /**
     * Kind of writing. Office programs note one language for each of the three kinds.
     *
     * @param string $code Language tag.
     * @return string latin, asian or complex.
     */
    public static function kind(string $code): string {
        $complex = ['ar', 'fa', 'prs', 'ur', 'he', 'iw', 'yi', 'ug', 'ps', 'sd', 'ckb', 'th', 'lo', 'km', 'my', 'hi', 'mr', 'ne',
            'sa', 'bn', 'as', 'pa', 'gu', 'or', 'ta', 'te', 'kn', 'ml', 'si', 'bo', 'dv', 'syr'];
        return match (true) {
            in_array(self::base($code), ['zh', 'ja', 'ko', 'yue'], true) => 'asian',
            in_array(self::base($code), $complex, true) => 'complex',
            default => 'latin',
        };
    }

    /**
     * Whether a language is written from right to left.
     *
     * @param string $code Language tag.
     * @return bool
     */
    public static function is_rtl(string $code): bool {
        $codes = ['ar', 'fa', 'prs', 'ur', 'he', 'iw', 'yi', 'ug', 'ps', 'sd', 'ckb', 'dv', 'syr'];
        return in_array(self::base($code), $codes, true);
    }

    /**
     * Full language tag for a short one.
     *
     * @param string $code Two letters, or a full tag.
     * @return string For example "de-DE", or empty when it is not a language tag.
     */
    public static function tag(string $code): string {
        $code = str_replace('_', '-', trim($code));
        if (isset(self::TAGS[strtolower($code)])) {
            return self::TAGS[strtolower($code)];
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

    /**
     * The country of a tag, "CH" for "de-CH".
     *
     * @param string $tag Language tag.
     * @return string Empty when there is none.
     */
    public static function country(string $tag): string {
        return preg_match('/-([A-Z]{2}|\d{3})$/', $tag, $match) ? $match[1] : '';
    }
}
