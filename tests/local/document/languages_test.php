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

use local_docmender\samples;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../fixtures/samples.php');

/**
 * Tests with documents in many languages and writings.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\document\language
 * @covers     \local_docmender\local\document\encoding
 * @covers     \local_docmender\local\document\wording
 * @covers     \local_docmender\local\document\markup_rules
 * @covers     \local_docmender\local\document\word_document
 * @covers     \local_docmender\local\document\open_document
 * @covers     \local_docmender\local\document\slides_document
 */
final class languages_test extends \advanced_testcase {
    /** @var string[] The same message about cells in many languages. */
    private const TEXTS = [
        'en' => 'The cell is the smallest part of life and it is surrounded by a membrane. In this '
            . 'course you will see how to work '
            . 'with the microscope and which results have to be in the report.',
        'de' => 'Die Zelle ist der kleinste Teil des Lebens und wird von einer Membran umgeben. In diesem Kurs werden die '
            . 'Ergebnisse mit dem Mikroskop untersucht und für den Bericht notiert, auch wenn sie nicht neu sind.',
        'fr' => 'La cellule est la plus petite partie de la vie et elle est entourée par une membrane. '
            . 'Dans ce cours, vous verrez '
            . 'les résultats qui sont dans le rapport et que nous avons vus avec le microscope.',
        'es' => 'La célula es la parte más pequeña de la vida y está rodeada por una membrana. En este '
            . 'curso se ven los resultados '
            . 'del microscopio, que son para el informe, como también las preguntas del grupo.',
        'it' => 'La cellula è la parte più piccola della vita ed è circondata da una membrana. In questo corso si vedono i '
            . 'risultati del microscopio che sono per la relazione, come anche le domande del gruppo.',
        'pt' => 'A célula é a menor parte da vida e não é visível sem um microscópio. Os resultados do '
            . 'grupo são para o relatório, '
            . 'como também as perguntas que estão no fim de uma página.',
        'nl' => 'De cel is het kleinste deel van het leven en wordt door een membraan omgeven. In deze cursus zijn de resultaten '
            . 'met de microscoop te zien en ook voor het verslag dat op vrijdag klaar is.',
        'ca' => 'La cèl·lula és la part més petita de la vida i està envoltada per una membrana. Els resultats són per a '
            . "l'informe, però també per als grups que els van veure amb el microscopi quan hi ha temps.",
        'ro' => 'Celula este cea mai mică parte a vieții și este înconjurată de o membrană. În acest curs, rezultatele care sunt '
            . 'pentru raport se văd cu microscopul, sau prin imagini din carte.',
        'pl' => 'Komórka jest najmniejszą częścią życia i jest otoczona przez błonę. Na tym kursie wyniki, które są widoczne pod '
            . 'mikroskopem, nie muszą być długie, ale trzeba się do nich odnieść w raporcie.',
        'cs' => 'Buňka je nejmenší část života a je obklopena membránou. V tomto kurzu se výsledky, které jsou vidět pod '
            . 'mikroskopem, zapisují do zprávy, a to také pro skupiny, které je ještě nemají, nebo se na ně ptají.',
        'sv' => 'Cellen är den minsta delen av livet och den är omgiven av ett membran. I den här kursen '
            . 'ser du resultaten som är '
            . 'till för rapporten, och det är inte svårt att arbeta med mikroskopet.',
        'da' => 'Cellen er den mindste del af livet, og den er omgivet af en membran. På dette kursus er resultaterne til '
            . 'rapporten meget vigtige, og det er ikke svært at arbejde med mikroskopet, når du også har nogle billeder.',
        'fi' => 'Solu on elämän pienin osa ja sen ympärillä on kalvo. Tulokset ovat raportissa, mutta se ei ole pitkä, koska ne '
            . 'ovat myös kuvissa, joita hän voi katsoa kun aikaa on.',
        'hu' => 'A sejt az élet legkisebb része, és egy hártya veszi körül. Ez a kurzus nem hosszú, de az eredmények is benne '
            . 'vannak, mint a jelentésben, ha már megvan a mikroszkóp és az idő.',
        'tr' => 'Hücre, yaşamın en küçük parçasıdır ve bir zar ile çevrilidir. Bu derste sonuçlar rapor için çok önemlidir, ama '
            . 'mikroskop ile çalışmak zor değil ve her grup için zaman var.',
        'vi' => 'Tế bào là phần nhỏ nhất của sự sống và được bao quanh bởi một màng. Trong khóa học này, '
            . 'các kết quả được ghi cho '
            . 'báo cáo và không dài, với những hình ảnh từ kính hiển vi.',
        'id' => 'Sel adalah bagian terkecil dari kehidupan dan dikelilingi oleh membran. Dalam kursus '
            . 'ini hasil yang dapat dilihat '
            . 'dengan mikroskop akan ditulis untuk laporan, atau juga pada gambar.',
        'ru' => 'Клетка — самая маленькая часть жизни, и она окружена мембраной. В этом курсе результаты '
            . 'видны под микроскопом, но '
            . 'их не нужно учить, так как они есть в отчёте и на рисунках для каждой группы.',
        'uk' => 'Клітина — це найменша частина життя, і вона оточена мембраною. У цьому курсі результати видно під мікроскопом, '
            . 'але їх не треба вчити, так як вони є у звіті та на малюнках для кожної групи.',
        'bg' => 'Клетката е най-малката част от живота и е обградена с мембрана. В този курс резултатите се виждат с микроскоп и '
            . 'са за доклада, но не е нужно да се учат, като може да се видят и в книгата.',
        'el' => 'Το κύτταρο είναι το μικρότερο μέρος της ζωής και περιβάλλεται από μια μεμβράνη. Τα '
            . 'αποτελέσματα είναι στην έκθεση.',
        'ar' => 'الخلية هي أصغر جزء من الحياة ويحيط بها غشاء. في هذا المقرر ننظر إلى النتائج التي نراها تحت المجهر، '
            . 'ثم نكتبها في التقرير مع الصور، وهذا ليس صعبا على أي مجموعة.',
        'fa' => 'سلول کوچک‌ترین بخش زندگی است و غشایی آن را در بر می‌گیرد. '
            . 'در این درس نتایج را با میکروسکوپ می‌بینیم و برای گزارش می‌نویسیم که به تصویرهای کتاب نیز نیاز دارد.',
        'ur' => 'خلیہ زندگی کا سب سے چھوٹا حصہ ہے اور اس کے گرد ایک جھلی ہوتی ہے۔ اس کورس میں نتائج کو خوردبین '
            . 'سے دیکھا جاتا ہے اور یہ رپورٹ کے لیے ہیں۔',
        'he' => 'התא הוא החלק הקטן ביותר של החיים והוא מוקף בקרום. בקורס הזה רואים את התוצאות במיקרוסקופ וכותבים אותן בדוח.',
        'hi' => 'कोशिका जीवन का सबसे छोटा भाग है और यह एक झिल्ली से घिरी होती है। '
            . 'इस पाठ में हम परिणाम को सूक्ष्मदर्शी से देखते हैं और उन्हें '
            . 'रिपोर्ट में लिखते हैं।',
        'th' => 'เซลล์เป็นส่วนที่เล็กที่สุดของชีวิตและมีเยื่อหุ้มอยู่รอบ ๆ ในวิชานี้เราจะดูผลด้วยกล้องจุลทรรศน์',
        'zh' => '细胞是生命中最小的部分，它的外面有一层膜。在这个课程里，我们用显微镜看到的结果都要写进报告，这对每个小组来说都不难。',
        'ja' => '細胞は生命の最も小さな部分であり、膜に囲まれています。この授業では、顕微鏡で見た結果を報告書に書きます。',
        'ko' => '세포는 생명의 가장 작은 부분이며 막으로 둘러싸여 있다. 이 수업에서는 현미경으로 본 결과를 보고서에 적는다.',
    ];

    /**
     * The texts, one for each test.
     *
     * @return array[]
     */
    public static function texts_provider(): array {
        $cases = [];
        foreach (self::TEXTS as $code => $text) {
            $cases[$code] = [$code, $text];
        }
        return $cases;
    }

    /**
     * Each language is recognised, and never taken for another one.
     *
     * @dataProvider texts_provider
     * @param string $code The language.
     * @param string $text The text.
     */
    public function test_detect(string $code, string $text): void {
        $this->assertSame($code, language::detect($text, 5));
        $this->assertSame($code, language::base(language::suggest($text . ' ' . $text . ' ' . $text)));
        // A few words of English do not matter.
        $this->assertSame($code, language::detect($text . ' PowerPoint, Word and PDF.', 5));
    }

    /**
     * Similar languages and the two ways to write Chinese.
     */
    public function test_similar(): void {
        $this->assertSame('zh-TW', language::suggest('細胞是生命中最小的部分，這個課程裡，我們對每個小組來說明顯微鏡的結果，還會寫進報告。'));
        $this->assertTrue(language::fits('sr-Latn-RS', 'hr'));
        $this->assertTrue(language::fits('zh-Hant', 'zh'));
        $this->assertFalse(language::fits('en-US', 'zh'));
        $this->assertFalse(language::fits('', 'zh'));
        $this->assertSame('TW', language::country('zh-Hant-TW'));
        $this->assertSame('', language::country('zh-Hant'));
        $this->assertSame('', language::detect('α β γ δ', 3));
    }

    /**
     * Word counts, titles, descriptions and links in other writings.
     */
    public function test_wording(): void {
        $this->assertSame(4, wording::count_words('The cell (Zelle) 2'));
        $this->assertSame(3, wording::count_words('कोशिका जीवन का'));
        $this->assertSame(3, wording::count_words('细胞生物学 DNA'));
        foreach (['生物', 'الخلية', '세포', '細胞分裂'] as $text) {
            $this->assertFalse(wording::empty_title($text), $text);
            $this->assertFalse(wording::empty_alt($text), $text);
            $this->assertFalse(wording::empty_link($text), $text);
        }
        foreach (['PowerPoint 演示文稿', 'عرض تقديمي في PowerPoint', '无标题', 'Презентация PowerPoint', 'Documento1'] as $text) {
            $this->assertTrue(wording::empty_title($text), $text);
        }
        foreach (['图片 1', 'صورة 3', '画像', 'Рисунок 12', '그림 2'] as $text) {
            $this->assertTrue(wording::empty_alt($text), $text);
        }
        foreach (['点击这里', 'اضغط هنا', 'こちら', 'здесь', 'Aquí.', '여기'] as $text) {
            $this->assertTrue(wording::empty_link($text), $text);
        }
    }

    /**
     * Old encodings with the language of the text.
     *
     * @return array[]
     */
    public static function encodings_provider(): array {
        return [
            ['WINDOWS-1252', 'de'], ['WINDOWS-1252', 'fr'], ['WINDOWS-1250', 'pl'], ['WINDOWS-1250', 'cs'], ['WINDOWS-1254', 'tr'],
            ['WINDOWS-1251', 'ru'], ['WINDOWS-1251', 'bg'], ['WINDOWS-1251', 'uk'], ['KOI8-R', 'ru'], ['WINDOWS-1253', 'el'],
            ['WINDOWS-1255', 'he'], ['WINDOWS-1256', 'ar'], ['TIS-620', 'th'],
            ['GB18030', 'zh'], ['CP932', 'ja'], ['EUC-JP', 'ja'], ['CP949', 'ko'],
        ];
    }

    /**
     * A text in an old encoding is converted without losing a letter.
     *
     * @dataProvider encodings_provider
     * @param string $encoding The encoding.
     * @param string $code The language.
     */
    public function test_encoding(string $encoding, string $code): void {
        $text = strtr(self::TEXTS[$code], ['ё' => 'е', '—' => '-', 'ˇ' => '']) . "\n";
        $old = iconv('UTF-8', $encoding, $text);
        $path = make_request_directory() . '/a';
        file_put_contents($path, $old);
        $found = factory::open($path)->inspect()->findings();
        $this->assertSame('badencoding', $found[0]->code);
        $target = make_request_directory() . '/b';
        factory::open($path)->mend([new repair(repair::ENCODING, '#0', '1')], $target);
        $this->assertSame($text, file_get_contents($target));
        // A web page names its encoding.
        $page = '<html><head><meta charset="' . $encoding . '"></head><body><p>' . $old . '</p></body></html>';
        $this->assertSame(trim($text), (new markup($page))->all_text());
    }

    /**
     * Bytes that are no text in any language are not converted.
     */
    public function test_unknown_encoding(): void {
        mt_srand(5);
        $bytes = '';
        for ($i = 0; $i < 400; $i++) {
            $bytes .= chr(mt_rand(0xA1, 0xFE)) . ($i % 9 ? '' : ' ');
        }
        $this->assertNull(encoding::guess($bytes));
        $path = make_request_directory() . '/a';
        file_put_contents($path, $bytes);
        $this->assertSame(['unknownencoding' => 1], factory::open($path)->inspect()->counts());
    }

    /**
     * Kinds of documents with a language that is written with other letters.
     *
     * @return array[]
     */
    public static function documents_provider(): array {
        $cases = [];
        foreach (['word' => 'lang', 'slides' => 'lang', 'open_text' => 'language'] as $kind => $attribute) {
            foreach (['ar', 'zh', 'ru', 'hi'] as $code) {
                $cases["$kind $code"] = [$kind, $code];
            }
        }
        return $cases;
    }

    /**
     * The language is noted where the program looks for it, and the title and the descriptions stay readable.
     *
     * @dataProvider documents_provider
     * @param string $kind Kind of sample.
     * @param string $code The language.
     */
    public function test_documents(string $kind, string $code): void {
        $path = make_request_directory() . '/a';
        samples::translated($path, $kind, self::TEXTS[$code]);
        $report = factory::open($path)->inspect();
        $language = array_values(array_filter(
            $report->findings(),
            static fn(finding $finding): bool => $finding->repair === repair::LANGUAGE
        ));
        $this->assertCount(1, $language);
        $this->assertSame(language::tag($code), $language[0]->suggestion);
        $words = mb_substr(self::TEXTS[$code], 0, 30);
        $repairs = [
            new repair(repair::LANGUAGE, $language[0]->locator, $language[0]->suggestion),
            new repair(repair::TITLE, '', $words),
        ];
        foreach ($report->findings() as $finding) {
            if ($finding->repair === repair::PICTURE) {
                $repairs[] = new repair(repair::PICTURE, $finding->locator, $words);
            }
        }
        $target = make_request_directory() . '/b';
        $receipt = factory::open($path)->mend($repairs, $target);
        $this->assertSame(count($repairs), $receipt->applied);
        $left = factory::open($target)->inspect();
        $this->assertSame($words, $left->title);
        foreach (['nolanguage', 'wronglanguage', 'picturenoalt', 'picturebadalt', 'notitle', 'badtitle'] as $gone) {
            $this->assertArrayNotHasKey($gone, $left->counts());
        }
        $zip = new \ZipArchive();
        $zip->open($target);
        $place = ['ar' => 'bidi="ar-SA"', 'hi' => 'bidi="hi-IN"', 'zh' => 'eastAsia="zh-CN"', 'ru' => 'val="ru-RU"'];
        $open = ['ar' => 'language-complex="ar"', 'hi' => 'language-complex="hi"', 'zh' => 'language-asian="zh"',
            'ru' => 'fo:language="ru"'];
        if ($kind === 'word') {
            $this->assertStringContainsString('w:' . $place[$code], $zip->getFromName('word/styles.xml'));
        } else if ($kind === 'open_text') {
            $this->assertStringContainsString($open[$code], $zip->getFromName('styles.xml'));
        }
    }

    /**
     * A PDF file keeps an Arabic and a Chinese title.
     */
    public function test_pdf(): void {
        $path = make_request_directory() . '/a';
        samples::pdf($path);
        foreach (['ar', 'zh'] as $code) {
            $target = make_request_directory() . '/b';
            $title = mb_substr(self::TEXTS[$code], 0, 20);
            factory::open($path)->mend([new repair(repair::TITLE, '', $title), new repair(repair::LANGUAGE, '', $code)], $target);
            $report = factory::open($target)->inspect();
            $this->assertSame($title, $report->title);
            $this->assertArrayNotHasKey('nolanguage', $report->counts());
        }
    }

    /**
     * A page in Arabic needs its direction, one that has it does not.
     */
    public function test_direction(): void {
        $page = '<html lang="ar"><head><title>الخلية الحية</title></head>'
            . '<body><p>' . str_repeat(self::TEXTS['ar'], 2) . '</p></body>';
        $path = make_request_directory() . '/a';
        file_put_contents($path, $page);
        $this->assertSame(['nodirection' => 1], factory::open($path)->inspect()->counts());
        file_put_contents($path, str_replace('<body>', '<body dir="rtl">', $page));
        $this->assertSame([], factory::open($path)->inspect()->counts());
    }
}
