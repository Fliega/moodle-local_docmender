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
 * Recognises texts that are there but say nothing, such as "image1.png" as the description of a picture.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wording {
    /** @var string Titles that programs fill in by themselves. */
    private const TITLES = '/^(power ?point[ -]?(presentation|präsentation)|présentation powerpoint|'
        . 'presentaci[oó]n de powerpoint|'
        . 'presentazione (standard di )?powerpoint|untitled( document)?|document ?\d*|dokument ?\d*|(microsoft )?word( -.*)?|'
        . 'title|titel|folie ?\d*|slide ?\d*|sans titre|unbenannt|presentation ?\d*|präsentation ?\d*|'
        . 'diapositiva ?\d*|sin t[ií]tulo|senza titolo|sem t[ií]tulo|documento ?\d*|präsentasjon ?\d*|naamloos|bez tytułu|'
        . 'عرض تقديمي( في powerpoint)?|مستند ?\d*|بدون عنوان|שקופית ?\d*|презентация( powerpoint)?|документ ?\d*|без названия|'
        . 'powerpoint ?(演示文稿|簡報|プレゼンテーション|프레젠테이션)|演示文稿 ?\d*|'
        . '文档 ?\d*|文件 ?\d*|無題|无标题|幻灯片 ?\d*|投影片 ?\d*|제목 없음|문서 ?\d*|'
        . '.*\.(docx?|pptx?|xlsx?|odt|odp|ods|indd|pdf|rtf))$/iu';

    /** @var string Descriptions that do not describe. */
    private const ALTS = '/^(.*\.(png|jpe?g|gif|bmp|tiff?|svg|wmf|emf|webp)|(image|picture|bild|grafik|graphic|photo|foto|img|'
        . 'screenshot|bildschirmfoto|diagram|diagramm|chart|inhaltsplatzhalter|content placeholder|imagen|immagine|'
        . 'imagem|afbeelding|obraz|resim|рисунок|изображение|картинка|εικόνα|صورة|رسم|תמונה|图片|'
        . '圖片|图像|圖像|图|圖|画像|図|写真|그림|이미지|사진)[ _-]?\d*|'
        . '(dsc|img|p|dscn|screenshot|bildschirmfoto)[ _-]?\d{2,}.*|https?:\/\/\S+|\W*)$/iu';

    /** @var string Texts of links that only make sense together with their surroundings. */
    private const LINKS = '/^(click( here)?|here|link|this|this link|more|read more|hier( klicken)?|klick(en sie)? hier|mehr|'
        . 'weiterlesen|weitere informationen|ici|cliquez ici|en savoir plus|aqu[ií]|haga clic aqu[ií]|'
        . 'leer más|qui|clicca qui|aqui|clique aqui|saiba mais|klik hier|lees meer|'
        . 'tutaj|kliknij tutaj|więcej|buraya tıklayın|burada|здесь|тут|нажмите здесь|подробнее|εδώ|هنا|اضغط هنا|انقر هنا|المزيد|'
        . 'اقرأ المزيد|اینجا|כאן|לחץ כאן|点击这里|點擊這裡|点击此处|這裡|这里|此处|更多|了解更多|こちら|ここ|ここをクリック|詳細|여기|여기를 클릭|더 보기)[ '
        . '.:!。！]*$/iu';

    /**
     * Number of words. Chinese, Japanese and Thai have no blanks between them, so their signs are counted instead.
     *
     * @param string $text Any text.
     * @return int
     */
    public static function count_words(string $text): int {
        $signs = (int) preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text);
        $letters = (int) preg_match_all('/[\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $text);
        if ($signs + $letters > 0) {
            $text = preg_replace('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]+/u', ' ', $text) ?? '';
        }
        return (int) preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $text) + intdiv($signs, 2) + intdiv($letters, 5);
    }

    /**
     * Length of a text, where a Chinese, Japanese or Korean sign counts as two letters.
     *
     * @param string $text Any text.
     * @return int
     */
    public static function width(string $text): int {
        return mb_strwidth($text);
    }

    /**
     * Whether there is a word in a text, and not only numbers and signs.
     *
     * @param string $text Any text.
     * @return bool
     */
    public static function has_word(string $text): bool {
        return (bool) preg_match('/[\p{L}\p{M}]{3}|[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]{2}/u', $text);
    }

    /**
     * Whether a title says nothing about the content.
     *
     * @param string $title The title.
     * @return bool
     */
    public static function empty_title(string $title): bool {
        $title = trim($title);
        return self::width($title) < 3 || (mb_strlen($title) < 300 && preg_match(self::TITLES, $title));
    }

    /**
     * Whether the description of a picture says nothing about the picture.
     *
     * @param string $alt The description.
     * @return bool
     */
    public static function empty_alt(string $alt): bool {
        return mb_strlen($alt) < 300 && (bool) preg_match(self::ALTS, trim($alt));
    }

    /**
     * Whether the text of a link does not say where it leads. A bare address counts when it is long.
     *
     * @param string $text Visible text.
     * @return bool
     */
    public static function empty_link(string $text): bool {
        $text = trim($text);
        if (mb_strlen($text) > 40 && preg_match('/^(https?:\/\/|www\.)\S+$/i', $text)) {
            return true;
        }
        return mb_strlen($text) < 60 && (bool) preg_match(self::LINKS, $text);
    }

    /**
     * Shortens words from a file for a list.
     *
     * @param string $text Any text.
     * @param int $length Most letters.
     * @return string
     */
    public static function excerpt(string $text, int $length = 90): string {
        $text = trim(preg_replace('/\s+/u', ' ', mb_scrub($text, 'UTF-8')) ?? '');
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }
}
