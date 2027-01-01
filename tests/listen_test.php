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

use local_docmender\local\document\reading;
use local_docmender\local\relatives;
use local_docmender\local\workbench;
use local_docmender\output\findings;
use local_docmender\output\listen;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for reading a file aloud and for the files that belong to another one.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\relatives
 * @covers     \local_docmender\local\document\reading
 * @covers     \local_docmender\local\document\markup_reader
 * @covers     \local_docmender\local\document\word_document
 * @covers     \local_docmender\local\document\slides_document
 * @covers     \local_docmender\local\document\open_document
 * @covers     \local_docmender\local\document\web_document
 * @covers     \local_docmender\local\document\book_document
 * @covers     \local_docmender\local\document\text_document
 * @covers     \local_docmender\output\listen
 * @covers     \local_docmender\output\findings
 */
final class listen_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass A teacher of the course. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Adds a file resource.
     *
     * @param \stdClass $course The course.
     * @param string $kind Kind of sample, or the content of a text.
     * @param string $name Name of the file.
     * @param int $time Time of the last change.
     * @return \stored_file
     */
    private function add(\stdClass $course, string $kind, string $name, int $time = 1000): \stored_file {
        global $DB, $USER;
        $path = make_request_directory() . '/sample';
        if (method_exists(samples::class, $kind)) {
            samples::$kind($path);
        } else {
            file_put_contents($path, $kind);
        }
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draft,
            'filepath' => '/',
            'filename' => $name,
        ], $path);
        $module = $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'files' => $draft]);
        $context = \context_module::instance($module->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        $id = reset($files)->get_id();
        $DB->set_field('files', 'timemodified', $time, ['id' => $id]);
        return get_file_storage()->get_file_by_id($id);
    }

    /**
     * Lines of a file as short texts.
     *
     * @param \stored_file $file The file.
     * @return string[] Such as "heading 1 Cells".
     */
    private static function lines(\stored_file $file): array {
        $lines = (new workbench($file))->read()->lines();
        return array_map(static fn(array $line): string => trim("{$line['kind']} {$line['number']} {$line['text']}"), $lines);
    }

    /**
     * A text is read in its order, with the pictures at their place.
     */
    public function test_word(): void {
        $lines = self::lines($this->add($this->course, 'word', 'a.docx'));
        $this->assertSame('heading 1 Praktikum Zellbiologie', $lines[0]);
        $this->assertContains('picture 0', $lines);
        $this->assertContains('picture 0 Mikroskop mit Objektträger', $lines);
        $table = array_search('plaintable 2', $lines, true);
        $this->assertSame(['row 0 Probe; Wert', 'row 0 A; p<0.05'], array_slice($lines, $table + 1, 2));
    }

    /**
     * Slides are announced with their titles, and a title is not read twice.
     */
    public function test_slides(): void {
        $lines = self::lines($this->add($this->course, 'slides', 'a.pptx'));
        $this->assertSame(['slide 1 Harvest & weather', 'slide 2'], array_slice($lines, 0, 2));
        $this->assertCount(1, preg_grep('/Harvest & weather/', $lines));
        $this->assertContains('slide 3', $lines);
        $this->assertContains('row 0 Year; Yield', $lines);
    }

    /**
     * OpenDocument, web pages, books and text.
     */
    public function test_other_kinds(): void {
        $lines = self::lines($this->add($this->course, 'open_text', 'a.odt'));
        $this->assertSame('heading 1 Praktikum', $lines[0]);
        $this->assertContains('picture 0', $lines);
        $this->assertContains('row 0 Probe; Wert', $lines);
        $lines = self::lines($this->add($this->course, 'book', 'a.epub'));
        $this->assertSame('heading 1 Zellen', $lines[0]);
        $this->assertContains('plaintable 2', $lines);
        $lines = self::lines($this->add($this->course, "# Cells\n\nA cell.\n![](a.png)\n![A cell](b.png)\n", 'a.md'));
        $this->assertSame(['heading 1 Cells', 'text 0 A cell.', 'picture 0', 'picture 0 A cell'], $lines);
    }

    /**
     * Web page: what is hidden or decoration stays silent, and cells are read with their headings.
     */
    public function test_web_page(): void {
        $html = '<html lang="en"><head><title>T</title><style>p{}</style></head><body><h2>One <b>two</b></h2>'
            . '<p>A &amp; B, p&lt;0.05<img src="a.png" alt=""> and <i>more</i></p><script>alert(1)</script>'
            . '<p aria-hidden="true">secret</p>'
            . '<svg><title>Curve</title></svg><video src="a.mp4"></video>'
            . '<table><tr><th>Year</th><th>Yield</th></tr><tr><td>2026</td><td>12</td></tr></table></body></html>';
        $expected = ['heading 2 One two', 'text 0 A & B, p<0.05 and more', 'picture 0 Curve', 'media 0', 'table 2',
            'row 0 Year; Yield', 'row 0 Year: 2026; Yield: 12'];
        $this->assertSame($expected, self::lines($this->add($this->course, $html, 'a.html')));
    }

    /**
     * A reading has an end.
     */
    public function test_long_text(): void {
        $file = $this->add($this->course, str_repeat("One line.\n", 1000), 'a.txt');
        $reading = (new workbench($file))->read();
        $this->assertTrue($reading->is_cut());
        $this->assertCount(400, $reading->lines());
        $table = new reading();
        $table->add_table(array_fill(0, 1000, ['a', 'b']), false);
        $this->assertTrue($table->is_cut());
        $this->assertCount(400, $table->lines());
    }

    /**
     * The page offers the language of the words when another one is noted, and marks what is missing.
     */
    public function test_listen_page(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $workbench = new workbench($this->add($this->course, 'word', 'Rules & more.docx'));
        $data = (new listen($workbench, new \moodle_url('/')))->export_for_template($output);
        $this->assertSame('en-US', $data['noted']);
        $this->assertTrue($data['iswrong']);
        $this->assertStringStartsWith('de', $data['heard']);
        $problems = array_values(array_filter($data['lines'], static fn(array $line): bool => $line['problem']));
        $this->assertSame('Picture, no description', $problems[0]['announcement']);
        $html = $output->render_from_template('local_docmender/listen', $data);
        $this->assertStringContainsString('p&lt;0.05', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertFalse((new workbench($this->add($this->course, 'pdf', 'a.pdf')))->is_readable());
        $this->assertFalse((new workbench($this->add($this->course, 'sheet', 'a.xlsx')))->is_readable());
    }

    /**
     * The same file has different names over the years.
     *
     * @dataProvider stem_provider
     * @param string $name Name of a file.
     * @param string $stem Expected result.
     */
    public function test_stem(string $name, string $stem): void {
        $this->assertSame($stem, relatives::stem($name));
    }

    /**
     * Names of files.
     *
     * @return string[][]
     */
    public static function stem_provider(): array {
        return [
            ['Lecture 3_final (2).pdf', 'lecture3'],
            ['Lecture 3 v2.docx', 'lecture3'],
            ['2026-10-12 Skript Biologie.pdf', 'skriptbiologie'],
            ['Skript_Biologie_12.10.2026 neu.docx', 'skriptbiologie'],
            ['Kopie von Übung 4.docx', 'übung4'],
            ['Alternative.docx', 'alternative'],
            ['细胞生物学.pdf', '细胞生物学'],
            ['Kapitel 2.docx', 'kapitel2'],
            ['1.pdf', ''],
        ];
    }

    /**
     * The original of a PDF is found in the own courses, and only where the person may change files.
     */
    public function test_sources(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $second = $this->getDataGenerator()->create_course(['fullname' => 'A & B']);
        $foreign = $this->getDataGenerator()->create_course();
        $visited = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $second->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $visited->id, 'student');
        $this->setAdminUser();
        $this->add($foreign, 'word', 'Lecture 3.docx');
        $this->add($visited, 'word', 'Lecture 3.docx');
        $this->add($this->course, 'word', 'Lecture 4.docx');
        $this->add($this->course, 'sheet', 'Lecture 3.xlsx');
        $near = $this->add($this->course, 'word', 'Lecture 3 v2.docx', 2000);
        $far = $this->add($second, 'slides', 'Lecture_3.pptx', 3000);
        $pdf = $this->add($this->course, 'pdf', 'Lecture 3_final.pdf');
        $this->setUser($this->teacher);
        $sources = (new relatives($pdf, (int) $this->course->id))->sources();
        $found = array_map(static fn(\stdClass $source): int => (int) $source->place->file->get_id(), $sources);
        $this->assertEqualsCanonicalizing([(int) $near->get_id(), (int) $far->get_id()], $found);
        foreach ($sources as $source) {
            $this->assertSame((int) $source->place->file->get_id() === (int) $far->get_id(), $source->elsewhere);
        }
        $page = new findings(new workbench($pdf), (int) $this->course->id, 0, (int) $pdf->get_id());
        $data = $page->export_for_template($output);
        $this->assertCount(2, $data['sources']);
        $this->assertSame('', $data['listen']);
        $this->assertContains('A & B', array_column($data['sources'], 'course'));
    }

    /**
     * Only a newer file with another content in the same course is another version.
     */
    public function test_newer(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $other->id, 'editingteacher');
        $old = $this->add($this->course, 'word', 'Lab rules.docx', 1000);
        $this->add($this->course, 'word', 'Lab rules (1).docx', 2000);
        $this->add($other, 'slides', 'Lab rules v3.docx', 2000);
        $this->add($this->course, 'pdf', 'Lab rules.pdf', 2000);
        $this->assertSame([], (new relatives($old, (int) $this->course->id))->newer());
        $new = $this->add($this->course, 'open_text', 'Lab rules NEW.docx', 3000);
        $newer = (new relatives($old, (int) $this->course->id))->newer();
        $this->assertCount(1, $newer);
        $this->assertSame($new->get_id(), $newer[0]->file->get_id());
        $this->assertSame([], (new relatives($new, (int) $this->course->id))->newer());
    }
}
