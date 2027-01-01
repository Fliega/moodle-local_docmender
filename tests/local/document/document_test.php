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

global $CFG;
require_once(__DIR__ . '/../../fixtures/samples.php');

/**
 * Checking and mending of whole files.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\document\factory
 * @covers     \local_docmender\local\document\finding
 * @covers     \local_docmender\local\document\ooxml_document
 * @covers     \local_docmender\local\document\open_document
 * @covers     \local_docmender\local\document\package
 * @covers     \local_docmender\local\document\pdf_document
 * @covers     \local_docmender\local\document\pdf_reader
 * @covers     \local_docmender\local\document\receipt
 * @covers     \local_docmender\local\document\repair
 * @covers     \local_docmender\local\document\report
 * @covers     \local_docmender\local\document\sheet_document
 * @covers     \local_docmender\local\document\slides_document
 * @covers     \local_docmender\local\document\unreadable_exception
 * @covers     \local_docmender\local\document\word_document
 * @covers     \local_docmender\local\document\zip_document
 */
final class document_test extends \basic_testcase {
    /**
     * Path of a sample.
     *
     * @param string $kind Name of the method of the samples.
     * @return string
     */
    private function sample(string $kind): string {
        $path = make_request_directory() . '/' . $kind;
        samples::{$kind}($path);
        return $path;
    }

    /**
     * Orders for all findings that can be mended.
     *
     * @param report $report The report.
     * @return repair[]
     */
    private function orders(report $report): array {
        $values = [repair::LANGUAGE => 'de', repair::HEADING => '2', repair::TABLEHEADER => '1', repair::PICTURE => 'Ärmel & '
            . '<b> "p<0.05"',
            repair::TITLE => 'Praktikum & Übung', repair::LINKTEXT => 'Anleitung <neu>', repair::SLIDETITLE => 'Yield & weather'];
        $orders = [];
        foreach ($report->findings() as $finding) {
            if ($finding->repair !== '') {
                $orders[] = new repair($finding->repair, $finding->locator, $values[$finding->repair]);
            }
        }
        return $orders;
    }

    /**
     * Samples with what has to be found before and after the repair.
     *
     * @return array[]
     */
    public static function files_provider(): array {
        return [
            'Word' => ['word', ['wronglanguage' => 1, 'fakeheading' => 1, 'headingjump' => 1, 'notitle' => 1, 'picturenoalt' => 2,
                'picturebadalt' => 1, 'tablenoheader' => 1, 'linktext' => 1], []],
            'PowerPoint' => ['slides', ['slidenotitle' => 2, 'picturenoalt' => 2, 'tablenoheader' => 1, 'notitle' => 1],
                ['slidesametitle' => 1]],
            'Excel' => ['sheet', ['sheetname' => 1, 'picturenoalt' => 1, 'notitle' => 1], ['sheetname' => 1]],
            'OpenDocument' => ['open_text', ['tablenoheader' => 1, 'badtitle' => 1, 'wronglanguage' => 1, 'picturenoalt' => 1], []],
            'PDF' => ['pdf', ['untagged' => 1, 'nolanguage' => 1, 'notitle' => 1], ['untagged' => 1]],
        ];
    }

    /**
     * Each barrier is found, mended and gone afterwards, and the original stays as it was.
     *
     * @dataProvider files_provider
     * @param string $kind Name of the sample.
     * @param int[] $before Findings in the original.
     * @param int[] $after Findings in the copy.
     */
    public function test_find_and_mend(string $kind, array $before, array $after): void {
        $path = $this->sample($kind);
        $checksum = sha1_file($path);
        $report = factory::open($path)->inspect();
        $this->assertEqualsCanonicalizing($before, $report->counts());
        $this->assertSame(array_sum($before), $report->total());

        $orders = $this->orders($report);
        $receipt = factory::open($path)->mend($orders, $path . '-new');
        $this->assertSame(count($orders), $receipt->applied);
        $this->assertSame(0, $receipt->skipped);
        $this->assertGreaterThan(0, $receipt->untouched);
        $this->assertNotEmpty($receipt->changed);
        $this->assertEquals($after, factory::open($path . '-new')->inspect()->counts());
        $this->assertSame($checksum, sha1_file($path));
    }

    /**
     * Content of a part of a mended file.
     *
     * @param string $path Full path of the file.
     * @param string $part Name of the part.
     * @return string
     */
    private function part(string $path, string $part): string {
        $zip = new \ZipArchive();
        $zip->open($path);
        return (string) $zip->getFromName($part);
    }

    /**
     * The repaired elements of a Word file stand where the schema wants them, and foreign text keeps its language.
     */
    public function test_word_structure(): void {
        $path = $this->sample('word');
        $document = factory::open($path);
        $report = $document->inspect();
        $contexts = array_column(array_map('get_object_vars', $report->findings()), 'context', 'locator');
        $this->assertStringStartsWith('The results', $contexts['word/document.xml#1']);
        $document->mend($this->orders($report), $path . '-new');
        $xml = $this->part($path . '-new', 'word/document.xml');
        $this->assertStringContainsString('<w:pPr><w:outlineLvl w:val="1"/></w:pPr>', $xml);
        $this->assertStringContainsString('<w:tr><w:trPr><w:tblHeader/></w:trPr><w:tc>', $xml);
        $this->assertMatchesRegularExpression('~<w:lang w:val="en-US"/></w:rPr><w:t>The results~', $xml);
        $this->assertSame(1, substr_count($xml, 'w:lang '));
        $this->assertStringContainsString('<w:lang w:val="de-DE"/>', $this->part($path . '-new', 'word/styles.xml'));
        $this->assertStringContainsString('core-properties', $this->part($path . '-new', '[Content_Types].xml'));
        $this->assertSame(samples::png(), $this->part($path . '-new', 'word/media/image1.png'));
    }

    /**
     * A picture that is only decoration is marked as such, and can be described later.
     */
    public function test_decoration(): void {
        $path = $this->sample('slides');
        $pictures = array_filter(
            factory::open($path)->inspect()->findings(),
            static fn(finding $finding): bool => $finding->code === 'picturenoalt'
        );
        $locator = reset($pictures)->locator;
        factory::open($path)->mend([new repair(repair::PICTURE, $locator, ' ')], $path . '-2');
        $this->assertSame(1, factory::open($path . '-2')->inspect()->counts()['picturenoalt']);
        factory::open($path . '-2')->mend([new repair(repair::PICTURE, $locator, 'A field')], $path . '-3');
        $xml = $this->part($path . '-3', explode('#', $locator)[0]);
        $this->assertStringContainsString('descr="A field"', $xml);
        $this->assertStringNotContainsString('decorative', $xml);
    }

    /**
     * Slides are counted in the order they are shown, and the highest text is suggested as the title.
     */
    public function test_slide_order_and_title(): void {
        $path = $this->sample('slides');
        $document = factory::open($path);
        $findings = array_values(array_filter(
            $document->inspect()->findings(),
            static fn(finding $finding): bool => $finding->code === 'slidenotitle'
        ));
        $this->assertSame([2, 3], [$findings[0]->position, $findings[1]->position]);
        $this->assertSame('Yield per year', $findings[0]->suggestion);
        $document->mend([new repair(repair::SLIDETITLE, $findings[0]->locator, 'Yield per year')], $path . '-new');
        $xml = $this->part($path . '-new', 'ppt/slides/slide1.xml');
        $this->assertStringContainsString('<p:grpSpPr/><p:sp><p:nvSpPr><p:cNvPr id="10"', $xml);
        $this->assertStringContainsString('y="-900000"', $xml);
    }

    /**
     * Places that do not exist, and orders a format does not know, are left out.
     */
    public function test_wrong_orders_are_skipped(): void {
        $orders = [];
        $main = 'word/document.xml#';
        $codes = [repair::PICTURE, repair::TABLEHEADER, repair::HEADING, repair::LINKTEXT, repair::SLIDETITLE, 'nonsense'];
        foreach (['', '#', 'x#1', '../../config.php#0', $main . '999', 'word/styles.xml#0', $main . '-1'] as $place) {
            foreach ($codes as $code) {
                $orders[] = new repair($code, $place, '9');
            }
        }
        $orders[] = new repair(repair::LANGUAGE, '', 'x"><script>');
        $orders[] = new repair(repair::TITLE, '', "\x00\x08 ");
        foreach (['word', 'slides', 'sheet', 'open_text', 'pdf'] as $kind) {
            $path = $this->sample($kind);
            $receipt = factory::open($path)->mend($orders, $path . '-new');
            $this->assertSame([0, count($orders), []], [$receipt->applied, $receipt->skipped, $receipt->changed], $kind);
            $this->assertEquals(factory::open($path)->inspect()->counts(), factory::open($path . '-new')->inspect()->counts());
        }
    }

    /**
     * Files that have to be refused, with the reason.
     *
     * @return array[]
     */
    public static function refused_provider(): array {
        $types = ['[Content_Types].xml' => '<Types><Override ContentType="x.wordprocessingml.document"/></Types>'];
        $rels = ['_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="a" Type="x/officeDocument" Target="/d.xml"/></Relationships>'];
        $bomb = '<!DOCTYPE d [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;">]><d>&b;</d>';
        $file = '<!DOCTYPE d [<!ENTITY a SYSTEM "file:///etc/passwd">]><d>&a;</d>';
        $odt = ['mimetype' => 'application/vnd.oasis.opendocument.text', 'content.xml' => '<a/>'];
        $manifest = '<m:manifest xmlns:m="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"><m:encryption-data/></m:manifest>';
        return [
            'empty' => ['', 'unsupported'],
            'text' => ['Hello', 'unsupported'],
            'no archive' => ["PK\x03\x04 and nothing else", 'damaged'],
            'other archive' => [['a.txt' => 'a'], 'unsupported'],
            'no main part' => [$types, 'damaged'],
            'growing entities' => [$types + $rels + ['d.xml' => $bomb], 'damaged'],
            'reading entity' => [$types + $rels + ['d.xml' => $file], 'damaged'],
            'entity in UTF-16' => [$types + $rels + ['d.xml' => "\xFF\xFE" . mb_convert_encoding($bomb, 'UTF-16LE')], 'damaged'],
            'broken XML' => [$types + $rels + ['d.xml' => '<a><b></a>'], 'damaged'],
            'huge part' => [$types + $rels + ['d.xml' => '<a>' . str_repeat(' ', package::MAXXML) . '</a>'], 'toolarge'],
            'OpenDocument with password' => [$odt + ['META-INF/manifest.xml' => $manifest], 'locked'],
            'Office with password' => ["\xD0\xCF\x11\xE0" . str_repeat("\0", 600) . "E\0n\0c\0r\0y\0p\0t\0e\0d", 'locked'],
            'Word 97' => ["\xD0\xCF\x11\xE0" . str_repeat("\0", 600), 'oldformat'],
            'RTF' => ['{\rtf1 Hello}', 'oldformat'],
            'PDF without table' => ["%PDF-1.4\nHello", 'damaged'],
            'PDF with wrong table' => ["%PDF-1.4\nxref\n0 1\nstartxref\n9\n%%EOF", 'damaged'],
            'PDF with circle' => ["%PDF-1.4\nxref\n0 0\ntrailer<</Prev 9/Root 1 0 R>>\nstartxref\n9\n%%EOF", 'damaged'],
            'PDF with deep '
                . 'nesting' => ["%PDF-1.4\nxref\n0 0\ntrailer" . str_repeat('[', 5000) . "\nstartxref\n9\n%%EOF", 'damaged'],
        ];
    }

    /**
     * Damaged, protected and hostile files end with a reason, never with a PHP error.
     *
     * @dataProvider refused_provider
     * @param string|array $content The file, or the parts of an archive.
     * @param string $reason Expected reason.
     */
    public function test_refused(string|array $content, string $reason): void {
        $path = make_request_directory() . '/file';
        is_array($content) ? samples::archive($path, $content) : file_put_contents($path, $content);
        try {
            factory::open($path)->inspect();
            $this->fail('Not refused');
        } catch (unreadable_exception $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
        }
    }

    /**
     * A file that was cut off or changed at any place is read or refused, but never crashes.
     */
    public function test_random_damage(): void {
        mt_srand(7);
        $results = ['read' => 0, 'refused' => 0];
        foreach (['word', 'slides', 'sheet', 'open_text', 'pdf'] as $kind) {
            $good = file_get_contents($this->sample($kind));
            $path = make_request_directory() . '/file';
            for ($i = 0; $i < 60; $i++) {
                $bad = $good;
                for ($j = 0; $j < 1 + $i % 5; $j++) {
                    $bad[mt_rand(0, strlen($bad) - 1)] = chr(mt_rand(0, 255));
                }
                file_put_contents($path, $i % 7 === 0 ? substr($bad, 0, mt_rand(1, strlen($bad))) : $bad);
                try {
                    factory::open($path)->inspect();
                    $results['read']++;
                } catch (unreadable_exception $e) {
                    $results['refused']++;
                }
            }
        }
        $this->assertSame(300, array_sum($results));
        $this->assertGreaterThan(0, $results['refused']);
    }

    /**
     * The time grows with the length and not with its square. Before, this text of 300 pages took most of a minute.
     *
     * @dataProvider long_provider
     * @param string $kind Name of the sample.
     * @param string $part Part with the text.
     * @param string $paragraph One paragraph.
     * @param string $end The text is put in front of this.
     */
    public function test_long_text(string $kind, string $part, string $paragraph, string $end): void {
        $path = $this->sample($kind);
        $xml = str_replace($end, str_repeat($paragraph, 30000) . $end, $this->part($path, $part));
        $zip = new \ZipArchive();
        $zip->open($path);
        $zip->addFromString($part, $xml);
        $zip->close();
        $start = microtime(true);
        $this->assertGreaterThan(60000, factory::open($path)->inspect()->facts()['words']);
        $this->assertLessThan(15, microtime(true) - $start);
    }

    /**
     * Long texts.
     *
     * @return array[]
     */
    public static function long_provider(): array {
        $word = '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Die Zelle</w:t></w:r></w:p>';
        return [
            'Word' => ['word', 'word/document.xml', $word, '<w:sectPr>'],
            'OpenDocument' => ['open_text', 'content.xml', '<text:p>Die Zelle</text:p>', '</office:text>'],
        ];
    }

    /**
     * Signed files are checked but not changed, protected PDF files are refused.
     */
    public function test_signed_and_protected(): void {
        $path = $this->sample('word');
        $zip = new \ZipArchive();
        $zip->open($path);
        $zip->addFromString('_xmlsignatures/sig1.xml', '<a/>');
        $zip->close();
        $pdf = make_request_directory() . '/a.pdf';
        samples::pdf($pdf, '/AcroForm<</SigFlags 3/Fields[6 0 R]>>', '', '<</FT/Sig/T(a)>>');
        $this->assertFalse(factory::open($pdf)->inspect()->signed);
        samples::pdf($pdf, '/AcroForm<</SigFlags 3/Fields[6 0 R]>>', '', '<</T(a)/Kids[6 0 R]>>');
        $this->assertTrue(factory::open($pdf)->inspect()->signed);
        samples::pdf($pdf, '/AcroForm<</SigFlags 3/Fields[6 0 R]>>', '', '<</FT/Sig/V<</ByteRange[0 1 2 3]>>>>');
        foreach ([$path, $pdf] as $signed) {
            $this->assertTrue(factory::open($signed)->inspect()->signed);
            try {
                factory::open($signed)->mend([new repair(repair::TITLE, '', 'New')], $signed . '-new');
                $this->fail('Signed file was changed');
            } catch (unreadable_exception $e) {
                $this->assertSame('signed', $e->reason);
                $this->assertFileDoesNotExist($signed . '-new');
            }
        }
        samples::pdf($pdf, '', '/Encrypt 5 0 R');
        $this->expectExceptionMessage('locked');
        factory::open($pdf);
    }

    /**
     * A mended PDF begins with all bytes of the original, and can be mended again.
     */
    public function test_pdf_is_only_extended(): void {
        $path = $this->sample('pdf');
        $first = [new repair(repair::TITLE, '', 'Übung (1) \\ 漢字'), new repair(repair::LANGUAGE, '', 'de')];
        factory::open($path)->mend($first, $path . '-1');
        factory::open($path . '-1')->mend([new repair(repair::TITLE, '', 'Second')], $path . '-2');
        $this->assertStringStartsWith(file_get_contents($path), file_get_contents($path . '-1'));
        $this->assertStringStartsWith(file_get_contents($path . '-1'), file_get_contents($path . '-2'));
        $reader = new pdf_reader($path . '-1');
        $title = $reader->entries($reader->resolve($reader->trailer()['Info']))['Title'];
        $this->assertSame('Übung (1) \\ 漢字', pdf_reader::text($title));
        $this->assertSame(['untagged' => 1], factory::open($path . '-2')->inspect()->counts());
    }

    /**
     * Texts of a PDF in their different forms.
     */
    public function test_pdf_text(): void {
        $this->assertSame('a(b)c', pdf_reader::text('(a\\(b\\)c)'));
        $this->assertSame('aüb', pdf_reader::text('(a\\374b)'));
        $this->assertSame('Aä', pdf_reader::text('<FEFF004100E4>'));
        $this->assertSame('', pdf_reader::text('null'));
    }

    /**
     * A very long list is counted in full, but not kept in full.
     */
    public function test_report_is_limited(): void {
        $report = new report('word');
        for ($i = 0; $i < report::MAXPERCODE + 50; $i++) {
            $report->add(new finding('headingjump', finding::HINT));
        }
        $report->add(new finding('noheadings', finding::BARRIER));
        $this->assertCount(report::MAXPERCODE + 1, $report->findings());
        $this->assertSame(report::MAXPERCODE + 51, $report->total());
        $this->assertSame('noheadings', $report->findings()[0]->code);
    }
}
