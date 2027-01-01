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

namespace local_docmender\local;

use local_docmender\local\document\repair;
use local_docmender\output\findings;
use local_docmender\output\mended;
use local_docmender\samples;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/samples.php');

/**
 * From the upload to the mended copy.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\workbench
 * @covers     \local_docmender\local\thumbnail
 * @covers     \local_docmender\output\findings
 * @covers     \local_docmender\output\mended
 * @covers     \local_docmender\local\document\repair
 */
final class workbench_test extends \advanced_testcase {
    /**
     * Puts a sample into the draft area of the current person.
     *
     * @param string $kind Name of the method of the samples.
     * @param string $name Name of the file.
     * @return \stored_file
     */
    private function upload(string $kind, string $name): \stored_file {
        global $USER;
        $path = make_request_directory() . '/' . $kind;
        samples::{$kind}($path);
        return get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $name,
            'userid' => $USER->id,
        ], $path);
    }

    /**
     * Nobody can open the file of somebody else by its number.
     */
    public function test_only_own_files(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $file = $this->upload('word', 'a.docx');
        $this->assertEquals($file->get_id(), workbench::uploaded($file->get_itemid())->get_id());
        $this->assertNull(workbench::uploaded($file->get_itemid() + 1));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNull(workbench::uploaded($file->get_itemid()));
    }

    /**
     * The same picture on two slides is asked about once, and the answer reaches both.
     */
    public function test_one_answer_for_all_copies(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $workbench = new workbench($this->upload('slides', 'R&D <b>.pptx'));
        $pictures = array_filter(
            $workbench->questions(),
            static fn(array $findings): bool => $findings[0]->repair === repair::PICTURE
        );
        $this->assertCount(1, $pictures);
        $this->assertCount(2, reset($pictures));
        $number = array_key_first($pictures);

        $this->assertSame([], $workbench->repairs([]));
        $this->assertSame([], $workbench->values(['text' => [$number => '  ', 999 => 'x'], 'mark' => [$number => 1]]));
        $repairs = $workbench->repairs($workbench->values(['text' => [$number => 'Field in spring']]));
        $this->assertCount(2, $repairs);
        [$new, $receipt] = $workbench->mend($repairs);
        $this->assertSame(2, $receipt->applied);
        $this->assertStringEndsWith('(mended).pptx', $new->get_filename());
        $this->assertNotEquals($workbench->file->get_itemid(), $new->get_itemid());
        $this->assertArrayNotHasKey('picturenoalt', (new workbench($new))->report->counts());

        $decorative = $workbench->values(['text' => [$number => 'ignored'], 'decorative' => [$number => 1]]);
        $this->assertSame('', $workbench->repairs($decorative)[0]->value);
    }

    /**
     * The pages show every kind of finding, with names and words escaped.
     */
    public function test_pages(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $PAGE->set_url('/local/docmender/file.php');
        $output = $PAGE->get_renderer('core');
        $kinds = ['word' => 'docx', 'slides' => 'pptx', 'sheet' => 'xlsx', 'open_text' => 'odt', 'pdf' => 'pdf'];
        foreach ($kinds as $kind => $extension) {
            $workbench = new workbench($this->upload($kind, 'Lab.' . $extension));
            $page = new findings($workbench, 2, 5);
            $html = $output->render_from_template('local_docmender/findings', $page->export_for_template($output));
            $this->assertStringContainsString('Lab.' . $extension, $html);
            $this->assertSame($kind === 'word', str_contains($html, 'Auswertung &amp; Bericht'));
            preg_match_all('/ id="([^"]*)"/', $html, $ids);
            $this->assertSame(array_unique($ids[1]), $ids[1]);
            $this->assertStringContainsString('name="action" value="mend"', $html);
            $this->assertSame($kind !== 'pdf', str_contains($html, 'src="data:image/png;base64,'), $kind);
            $this->assertStringNotContainsString('[[', $html);

            [$new, $receipt] = $workbench->mend([new repair(repair::TITLE, '', 'New')]);
            $changes = $workbench->describe($workbench->known_values(['title', 'picture']));
            $page = new mended($workbench, new workbench($new), $receipt, $changes, 2);
            $html = $output->render_from_template('local_docmender/mended', $page->export_for_template($output));
            $this->assertStringContainsString('forcedownload=1', $html);
            $this->assertStringNotContainsString('[[', $html);
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * Every kind of finding, repair and refusal in the code has its texts.
     */
    public function test_texts_exist(): void {
        global $CFG;
        $folder = \core_component::get_component_directory('local_docmender') . '/classes/local/document';
        $code = implode('', array_map('file_get_contents', glob($folder . '/*.php')));
        preg_match_all("/new finding\(\s*'(\w+)'/", $code, $found);
        $keys = [];
        foreach (array_unique(array_merge($found[1], ['notitle', 'badtitle', 'picturenoalt', 'picturebadalt'])) as $name) {
            $keys[] = 'finding_' . $name;
            $keys[] = 'finding_' . $name . '_why';
        }
        preg_match_all("/unreadable_exception\((?:[^'()]*\?\s*)?'(\w+)'/", $code, $found);
        foreach (array_unique($found[1]) as $name) {
            $keys[] = 'unreadable_' . $name;
        }
        preg_match_all("/set_fact\('(\w+)'/", $code, $found);
        foreach (array_unique($found[1]) as $name) {
            $keys[] = 'fact_' . $name;
        }
        foreach ((new \ReflectionClass(repair::class))->getConstants() as $value) {
            $keys[] = is_string($value) ? 'ask_' . $value : 'pluginname';
        }
        $this->assertGreaterThan(50, count($keys));
        foreach ($keys as $key) {
            $this->assertTrue(get_string_manager()->string_exists($key, 'local_docmender'), $key);
        }
    }

    /**
     * Only real pictures of a reasonable size are shown.
     */
    public function test_thumbnail(): void {
        $this->assertStringStartsWith('data:image/png;base64,', thumbnail::address(samples::png()));
        $this->assertSame('', thumbnail::address(''));
        $this->assertSame('', thumbnail::address('<svg onload="alert(1)"/>'));
        $this->assertSame('', thumbnail::address(substr(samples::png(), 0, 40)));
        // The size is written in the header: 60000 x 60000 pixels would need more than ten gigabytes.
        $huge = substr_replace(samples::png(), pack('NN', 60000, 60000), 16, 8);
        $this->assertSame('', thumbnail::address($huge));
    }
}
