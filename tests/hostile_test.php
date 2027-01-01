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

namespace local_docmender;

use local_docmender\local\document\factory;
use local_docmender\local\document\package;
use local_docmender\local\document\patience;
use local_docmender\local\document\unreadable_exception;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests with files that were built to keep the server busy.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\document\patience
 * @covers     \local_docmender\local\document\package
 * @covers     \local_docmender\local\document\pdf_reader
 * @covers     \local_docmender\local\document\pdf_document
 * @covers     \local_docmender\local\document\open_document
 * @covers     \local_docmender\local\document\sheet_document
 */
final class hostile_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        patience::start();
        parent::tearDown();
    }

    /**
     * Reason why a text is refused as XML.
     *
     * @param string $xml The text.
     * @return string Empty when it is accepted.
     */
    private static function refusal(string $xml): string {
        try {
            package::parse($xml, 'part');
            return '';
        } catch (unreadable_exception $e) {
            return $e->reason;
        }
    }

    /**
     * A file that takes too long is refused and does not block the others.
     */
    public function test_patience(): void {
        $path = make_request_directory() . '/file';
        samples::word($path);
        $document = factory::open($path);
        patience::start(-1);
        $this->expectException(unreadable_exception::class);
        $this->expectExceptionMessage('takes too long');
        for ($i = 0; $i < 100; $i++) {
            $document->inspect();
        }
    }

    /**
     * The length of a stream that is the stream itself, and fields that contain each other.
     */
    public function test_circles_in_pdf(): void {
        $path = make_request_directory() . '/file';
        samples::pdf($path, '/Metadata 6 0 R', '', "<</Length 6 0 R>>\nstream\nx\nendstream");
        $this->assertSame('pdf', factory::open($path)->inspect()->format);
        $fields = '/AcroForm<</Fields[' . str_repeat('6 0 R ', 20000) . ']>>';
        samples::pdf($path, $fields, '', '<</Kids[' . str_repeat('6 0 R ', 20000) . ']>>');
        $start = microtime(true);
        $this->assertSame('pdf', factory::open($path)->inspect()->format);
        $this->assertLessThan(5, microtime(true) - $start);
    }

    /**
     * Many slides in a small file are read once each.
     */
    public function test_many_slides(): void {
        $path = make_request_directory() . '/file';
        $content = '<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
            . ' xmlns:d="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0"><o:automatic-styles/><o:body><o:presentation>'
            . str_repeat('<d:page><d:frame d:style-name="a"><d:image/></d:frame></d:page>', 8000)
            . '</o:presentation></o:body></o:document-content>';
        samples::archive($path, ['mimetype' => 'application/vnd.oasis.opendocument.presentation', 'content.xml' => $content]);
        $start = microtime(true);
        $report = factory::open($path)->inspect();
        $this->assertLessThan(5, microtime(true) - $start);
        $this->assertSame(8000, $report->facts()['slides']);
        $positions = [];
        foreach ($report->findings() as $finding) {
            if ($finding->code === 'picturenoalt') {
                $positions[] = $finding->position;
            }
        }
        $this->assertSame([1, 2, 3], array_slice($positions, 0, 3));
    }

    /**
     * XML with too many elements, and document types that hide behind unusual letters.
     */
    public function test_xml(): void {
        $this->assertSame('', self::refusal('<?xml version="1.0" encoding="UTF-8" standalone="yes"?><a/>'));
        $this->assertSame('', self::refusal("\xEF\xBB\xBF<?xml version='1.0' encoding='utf-8'?>\n<a/>"));
        $wide = mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><a/>', 'UTF-16LE');
        $this->assertSame('', self::refusal("\xFF\xFE" . $wide));
        $this->assertSame('', self::refusal('<a/>'));
        $this->assertSame('damaged', self::refusal('<?xml version="1.0" encoding="UTF-7"?>+ADwAIQ-DOCTYPE a><a/>'));
        $this->assertSame('damaged', self::refusal("\x4C\x6F\xA7\x94\x93\x6E"));
        $this->assertSame('damaged', self::refusal('<!DOCTYPE a [<!ENTITY b "c">]><a>&b;</a>'));
        $padded = '<?xml version="1.0"' . str_repeat(' ', 300) . 'encoding="UTF-7"?>';
        $this->assertSame('damaged', self::refusal($padded . '+ADwAIQ-DOCTYPE a [+ADwAIQ-ENTITY b "c">]><a>&b;</a>'));
        $this->assertSame('damaged', self::refusal('<?xml version="encoding=\'UTF-8\'" encoding="UTF-7"?><a/>'));
        $this->assertSame('damaged', self::refusal('<?xml version="1.0" encoding="UTF-8"'));
        $many = static fn(int $number): string => '<a ' . implode(' ', array_map(fn($i) => "b$i = '>'", range(1, $number))) . '/>';
        $this->assertSame('', self::refusal($many(200)));
        $this->assertSame('toolarge', self::refusal($many(400)));
        $this->assertSame('toolarge', self::refusal('<a>' . str_repeat('<b/>', 2000001) . '</a>'));
    }

    /**
     * Ten thousand properties of one drawing, tables in tables, and ten thousand sheets that are the same one.
     */
    public function test_repeated(): void {
        $path = make_request_directory() . '/file';
        samples::word($path);
        $zip = new \ZipArchive();
        $zip->open($path);
        $body = '<w:body><w:p>' . str_repeat('<wp:docPr/>', 20000) . '<pic:pic/></w:p>';
        $content = str_replace('<w:body>', $body, $zip->getFromName('word/document.xml'));
        $zip->addFromString('word/document.xml', $content);
        $zip->close();
        $start = microtime(true);
        $pictures = factory::open($path)->inspect()->facts()['pictures'];
        $this->assertSame(5, $pictures);
        file_put_contents($path, '<html><body>' . str_repeat('<table>', 60000));
        $this->assertSame('web', factory::open($path)->inspect()->format);
        $this->assertLessThan(5, microtime(true) - $start);
    }

    /**
     * Files in an archive share one time, and a picture does not inherit the time of the file before it.
     */
    public function test_shared_time(): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/file';
        samples::word($path);
        $content = file_get_contents($path);
        $archive = make_request_directory() . '/archive';
        samples::archive($archive, ['a.docx' => $content, 'b.docx' => $content]);
        $document = factory::open($archive);
        patience::start(-1);
        $picture = get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'local_docmender',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.png',
        ], samples::png());
        $this->assertNotEmpty(factory::open_stored($picture, $path)->inspect()->format);
        patience::start(-1);
        $this->expectExceptionMessage('takes too long');
        $document->inspect();
    }
}
