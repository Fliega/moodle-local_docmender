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
 * Tests for web pages, books, drawings, texts, captions, films and archives.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\document\markup
 * @covers     \local_docmender\local\document\markup_rules
 * @covers     \local_docmender\local\document\plain_document
 * @covers     \local_docmender\local\document\web_document
 * @covers     \local_docmender\local\document\book_document
 * @covers     \local_docmender\local\document\vector_document
 * @covers     \local_docmender\local\document\text_document
 * @covers     \local_docmender\local\document\captions_document
 * @covers     \local_docmender\local\document\media_document
 * @covers     \local_docmender\local\document\archive_document
 * @covers     \local_docmender\local\document\factory
 */
final class types_test extends \advanced_testcase {
    /**
     * Writes a file.
     *
     * @param string $content Its content.
     * @return string Full path.
     */
    private function write(string $content): string {
        $path = make_request_directory() . '/file';
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * Mends a file with all suggestions, or one value for each kind of repair.
     *
     * @param string $path Full path of the file.
     * @param string[] $values Values by kind of repair.
     * @return array Path of the new file and the receipt.
     */
    private function mend(string $path, array $values): array {
        $repairs = [];
        foreach (factory::open($path)->inspect()->findings() as $finding) {
            if (isset($values[$finding->repair])) {
                $repairs[] = new repair($finding->repair, $finding->locator, $values[$finding->repair]);
            }
        }
        $target = make_request_directory() . '/new';
        return [$target, factory::open($path)->mend($repairs, $target)];
    }

    /**
     * A web page: tags inside of scripts and comments do not count, and the mended page differs only where it has to.
     */
    public function test_web(): void {
        $path = make_request_directory() . '/a';
        samples::web($path);
        $report = factory::open($path)->inspect();
        $this->assertEqualsCanonicalizing([
            'notitle' => 1, 'nolanguage' => 1, 'picturenoalt' => 1, 'picturebadalt' => 1, 'tablenoheader' => 1,
            'headingjump' => 1, 'linktext' => 1, 'medianocaptions' => 1, 'zoomblocked' => 1,
        ], $report->counts());
        $this->assertSame(3, $report->facts()['pictures']);
        $titles = array_filter($report->findings(), static fn(finding $finding): bool => $finding->code === 'notitle');
        $this->assertSame('Zellen & Gewebe', reset($titles)->suggestion);

        $values = ['title' => 'Zellen & "Gewebe"', 'language' => 'de', 'picture' => 'Größe > 2 µm', 'tableheader' => '1'];
        [$new, $receipt] = $this->mend($path, $values);
        $this->assertSame(5, $receipt->applied);
        $html = file_get_contents($new);
        $this->assertStringContainsString('<title>Zellen &amp; &quot;Gewebe&quot;</title>', $html);
        $this->assertStringContainsString("<HTML lang=\"de-DE\">", $html);
        $this->assertStringContainsString("<img alt=\"Gr&#246;&#223;e &gt; 2 &#181;m\" src='zelle.png?v=2'>", $html);
        $this->assertStringContainsString('<th scope="col">Jahr<th scope="col" class="x">Ertrag</th>', $html);
        $this->assertStringContainsString("<!DOCTYPE html>\r\n", $html);
        $left = factory::open($new)->inspect();
        $this->assertSame('Zellen & "Gewebe"', $left->title);
        $this->assertEqualsCanonicalizing(
            ['headingjump' => 1, 'linktext' => 1, 'medianocaptions' => 1, 'zoomblocked' => 1],
            $left->counts()
        );
    }

    /**
     * Pages in other encodings keep them.
     */
    public function test_web_encoding(): void {
        $html = '<html lang="de"><head><meta charset="iso-8859-1"><title>Übung</title></head>'
            . '<body><img src="a.png">Größe</body></html>';
        $old = mb_convert_encoding($html, 'ISO-8859-1', 'UTF-8');
        $path = $this->write($old);
        $this->assertSame('Übung', factory::open($path)->inspect()->title);
        [$new] = $this->mend($path, ['picture' => 'Zellwände']);
        $this->assertSame(str_replace('<img ', '<img alt="Zellw&#228;nde" ', $old), file_get_contents($new));
    }

    /**
     * Broken pages neither stop the check nor take long.
     *
     * @dataProvider broken_provider
     * @param string $html The page.
     */
    public function test_web_broken(string $html): void {
        $path = $this->write('<html><title>a b c</title>' . $html);
        $start = microtime(true);
        try {
            $this->assertInstanceOf(report::class, factory::open($path)->inspect());
        } catch (unreadable_exception $e) {
            $this->assertSame('damaged', $e->reason);
        }
        $this->assertLessThan(8, microtime(true) - $start);
    }

    /**
     * Broken pages.
     *
     * @return array[]
     */
    public static function broken_provider(): array {
        return [
            'open tag' => ['<img src="a' . str_repeat(' b', 100000)],
            'open comment' => [str_repeat('<!-- <img>', 50000)],
            'open script' => [str_repeat('<script>', 50000)],
            'many signs' => [str_repeat('<', 300000)],
            'open quotes' => [str_repeat('<a "', 200001) . '>'],
            'many links' => [str_repeat('<a href="#">hier</a>', 40000)],
            'deep tables' => [str_repeat('<table><tr><td>', 3000)],
            'closing only' => [str_repeat('</table></td></tr>', 20000)],
        ];
    }

    /**
     * A book: both chapters are mended, the picture is known by its content, and the first entry stays the first.
     */
    public function test_book(): void {
        $path = make_request_directory() . '/a';
        samples::book($path);
        $document = factory::open($path);
        $report = $document->inspect();
        $this->assertEqualsCanonicalizing(
            ['badtitle' => 1, 'nolanguage' => 1, 'picturenoalt' => 2, 'tablenoheader' => 1],
            $report->counts()
        );
        $this->assertSame(2, $report->facts()['chapters']);
        foreach ($report->findings() as $finding) {
            if ($finding->repair === repair::PICTURE) {
                $this->assertSame(samples::png(), $document->picture($finding->picture));
            }
        }
        [$new, $receipt] = $this->mend($path, ['title' => 'Zellen', 'language' => 'de', 'picture' => 'Rot', 'tableheader' => '1']);
        $this->assertSame(5, $receipt->applied);
        $this->assertSame([], factory::open($new)->inspect()->counts());
        $zip = new \ZipArchive();
        $zip->open($new);
        $this->assertSame('mimetype', $zip->getNameIndex(0));
        $this->assertStringContainsString('<html xml:lang="de-DE" lang="de-DE"', strtr(
            $zip->getFromName('OEBPS/text/one.xhtml'),
            ['<html lang="de-DE" xml:lang="de-DE"' => '<html xml:lang="de-DE" lang="de-DE"']
        ));
        $this->assertStringContainsString('A&nbsp;B', $zip->getFromName('OEBPS/text/one.xhtml'));
    }

    /**
     * Protected, signed and damaged books.
     */
    public function test_book_refused(): void {
        $path = make_request_directory() . '/a';
        samples::book($path, ['META-INF/signatures.xml' => '<a/>']);
        $this->assertTrue(factory::open($path)->inspect()->signed);
        // Disguised fonts are no protection.
        samples::book($path, ['META-INF/encryption.xml' => '<a><b URI="OEBPS/f.otf"/></a>']);
        $this->assertFalse(factory::open($path)->inspect()->signed);
        samples::book($path, ['META-INF/encryption.xml' => '<a><b URI="OEBPS/text/one.xhtml"/></a>']);
        $this->assert_refused('locked', $path);
        samples::archive($path, ['META-INF/container.xml' => '<container/>']);
        $this->assert_refused('damaged', $path);
    }

    /**
     * Expects that a file is refused.
     *
     * @param string $reason The reason.
     * @param string $path Full path.
     */
    private function assert_refused(string $reason, string $path): void {
        try {
            factory::open($path)->inspect();
            $this->fail('Not refused: ' . $reason);
        } catch (unreadable_exception $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    /**
     * A drawing gets a title of its own, titles of single shapes do not count.
     */
    public function test_vector(): void {
        $svg = '<?xml version="1.0"?><!-- made by hand --><svg xmlns="http://www.w3.org/2000/svg"><g><title>Dot</title>'
            . '<circle r="4"/></g></svg>';
        $path = $this->write($svg);
        $this->assertSame(['picturenoalt' => 1], factory::open($path)->inspect()->counts());
        [$new] = $this->mend($path, ['picture' => 'A & B']);
        $expected = str_replace(
            '<svg xmlns="http://www.w3.org/2000/svg">',
            '<svg role="img" xmlns="http://www.w3.org/2000/svg"><title>A &amp; B</title>',
            $svg
        );
        $this->assertSame($expected, file_get_contents($new));
        $this->assertSame([], factory::open($new)->inspect()->counts());
        [$again] = $this->mend($this->write('<svg><title>Bild 1</title></svg>'), ['picture' => 'Leaf']);
        $this->assertSame('<svg role="img"><title>Leaf</title></svg>', file_get_contents($again));
    }

    /**
     * Texts in old encodings are converted, pictures in Markdown are described.
     */
    public function test_text(): void {
        $text = "Übung 1\r\n![](a.png) und ![Zelle](b.png)\r\n";
        $path = $this->write(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'));
        $report = factory::open($path)->inspect();
        $this->assertSame(['picturenoalt' => 1, 'badencoding' => 1], $report->counts());
        [$new, $receipt] = $this->mend($path, ['encoding' => '1', 'picture' => 'Blatt [1]']);
        $this->assertSame(2, $receipt->applied);
        $this->assertSame(str_replace('![]', '![Blatt (1)]', $text), file_get_contents($new));
        [$new] = $this->mend($this->write("\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), ['encoding' => '1']);
        $this->assertSame($text, file_get_contents($new));
        $this->assertSame([], factory::open($this->write('Just a note.'))->inspect()->counts());
        $long = str_repeat('The leaf has a [stalk](https://example.org/) and a blade. ', 100);
        $this->assertSame(['noheadings' => 1], factory::open($this->write($long))->inspect()->counts());
        $this->assertSame([], factory::open($this->write("# Leaves\n" . $long))->inspect()->counts());
    }

    /**
     * Captions: format, times and speed.
     */
    public function test_captions(): void {
        $vtt = "WEBVTT\n\nNOTE made by hand\n\n1\n00:01.000 --> 00:04.000 line:0\nThe cell divides.\n\n";
        $this->assertSame([], factory::open($this->write($vtt))->inspect()->counts());
        $this->assertSame(['captionsempty' => 1], factory::open($this->write("WEBVTT\n"))->inspect()->counts());
        $vtt .= "00:05.000 --> 00:04.500\nBackwards\n\n00:06.000 --> 00:07.000\n" . str_repeat('much text ', 20) . "\n";
        $report = factory::open($this->write($vtt))->inspect();
        $this->assertSame(['captionstime' => 1, 'captionsfast' => 1], $report->counts());
        $this->assertSame(3, $report->facts()['captions']);
        $srt = "1\r\n00:00:01,000 --> 00:00:04,000\r\nDie Zelle wächst.\r\n\r\n";
        $path = $this->write(mb_convert_encoding($srt, 'Windows-1252', 'UTF-8'));
        $this->assertSame(['badencoding' => 1, 'captionsformat' => 1], factory::open($path)->inspect()->counts());
        [$new] = $this->mend($path, ['encoding' => '1']);
        $this->assertSame($srt, file_get_contents($new));
    }

    /**
     * Films, sounds and photos.
     */
    public function test_media(): void {
        $path = make_request_directory() . '/a';
        $counts = static function () use ($path): array {
            $handle = fopen($path, 'rb');
            return (new media_document($handle))->inspect()->counts();
        };
        samples::film($path);
        $this->assertSame(['medianocaptions' => 1], $counts());
        samples::film($path, ['soun']);
        $this->assertSame(['audionotext' => 1], $counts());
        samples::film($path, ['vide', 'soun', 'sbtl']);
        $this->assertSame([], $counts());
        file_put_contents($path, samples::png());
        $this->assertSame(['pictureasfile' => 1], $counts());
        file_put_contents($path, "ID3\4\0");
        $this->assertSame(['audionotext' => 1], $counts());
        file_put_contents($path, pack('N', 0) . 'mdat' . 'rest');
        $this->expectException(unreadable_exception::class);
        $counts();
    }

    /**
     * An archive is looked into once, archives inside of it are not.
     */
    public function test_archive(): void {
        $folder = make_request_directory();
        samples::word($folder . '/a');
        samples::archive($folder . '/inner', ['x.docx' => file_get_contents($folder . '/a')]);
        samples::archive($folder . '/b', [
            'docs/rules & more.docx' => file_get_contents($folder . '/a'),
            'docs/broken.pdf' => '%PDF-1.4 nothing',
            '__MACOSX/docs/._rules.docx' => 'x',
            'program.exe' => 'MZ',
            'inner.docx' => file_get_contents($folder . '/inner'),
        ]);
        $report = factory::open($folder . '/b')->inspect();
        $this->assertSame(['archivebarrier' => 1, 'archiveunread' => 2], $report->counts());
        $this->assertSame(3, $report->facts()['documents']);
        $this->assertSame(0, $report->mendable());
    }

    /**
     * Formats that only one maker can read, programs and empty files.
     */
    public function test_refused(): void {
        $path = make_request_directory() . '/a';
        samples::archive($path, ['Index/Document.iwa' => 'x', 'preview.jpg' => 'x']);
        $this->assert_refused('appleformat', $path);
        $this->assert_refused('unsupported', $this->write("\x7FELF\x02\x01\x01\0\0\0"));
        $this->assert_refused('unsupported', $this->write(''));
    }
}
