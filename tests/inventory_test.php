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

use local_docmender\local\checker;
use local_docmender\local\inventory;
use local_docmender\local\place;
use local_docmender\output\course_files;
use local_docmender\task\check_files;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for the files of a course: which ones are listed, for whom, in which order, and how they are checked.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\inventory
 * @covers     \local_docmender\local\checker
 * @covers     \local_docmender\local\filearea
 * @covers     \local_docmender\local\place
 * @covers     \local_docmender\task\check_files
 * @covers     \local_docmender\output\course_files
 */
final class inventory_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'R & D']);
    }

    /**
     * Adds a file resource with a sample.
     *
     * @param string $kind Kind of sample, or "text" for other content.
     * @param string $name Name of the file.
     * @param array $options Options of the activity.
     * @return \stored_file
     */
    private function add(string $kind, string $name, array $options = []): \stored_file {
        $this->setAdminUser();
        $path = make_request_directory() . '/sample';
        $kind === 'text' ? file_put_contents($path, 'Only text') : samples::$kind($path);
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draft,
            'filepath' => '/',
            'filename' => $name,
        ], $path);
        $module = $this->getDataGenerator()->create_module('resource', $options + [
            'course' => $this->course->id,
            'name' => $name . ' <b>A & B</b>',
            'files' => $draft,
        ]);
        $files = get_file_storage()->get_area_files(
            \context_module::instance($module->cmid)->id,
            'mod_resource',
            'content',
            0,
            'id',
            false
        );
        return reset($files);
    }

    /**
     * Teaching material is listed, and work of learners never is.
     */
    public function test_only_teaching_material(): void {
        $word = $this->add('word', 'Rules.docx');
        $this->add('text', 'notes.xyz');
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $record = [
            'contextid' => \context_module::instance($assign->cmid)->id,
            'component' => 'assignsubmission_file',
            'filearea' => 'submission_files',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'thesis.docx',
        ];
        $submission = get_file_storage()->create_file_from_storedfile($record, $word);
        $template = ['component' => 'mod_assign', 'filearea' => 'introattachment', 'itemid' => 0, 'filename' => 'Task.DOCX'];
        get_file_storage()->create_file_from_storedfile($template + $record, $word);

        $names = array_column((new inventory($this->course))->files(), 'filename');
        sort($names);
        $this->assertSame(['Rules.docx', 'Task.DOCX'], $names);
        $this->assertNull(place::of($submission));
        $this->assertTrue(place::of($word)->may_edit());
    }

    /**
     * Each person sees only files they may change, and learners none.
     */
    public function test_rights(): void {
        global $DB;
        $word = $this->add('word', 'Rules.docx');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($teacher);
        $this->assertCount(1, (new inventory($this->course))->files());
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context::instance_by_id($word->get_contextid());
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertCount(0, (new inventory($this->course))->files());
        $this->assertFalse(place::of($word)->may_edit());
        $this->setUser($student);
        $this->assertCount(0, (new inventory($this->course))->files());
        $this->assertFalse(place::of($word)->may_edit());
        // Somebody who teaches elsewhere.
        $elsewhere = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($elsewhere, 'editingteacher'));
        $this->assertFalse(place::of($word)->may_edit());
    }

    /**
     * The same content is checked once, a changed file again, and results nobody needs are removed.
     */
    public function test_check_once(): void {
        global $DB;
        $word = $this->add('word', 'One.docx');
        $this->add('word', 'Two.docx');
        $pdf = $this->add('pdf', 'Three.pdf');
        $this->add('text', 'Broken.docx');
        ob_start();
        (new check_files())->execute();
        $this->assertStringContainsString('files checked', ob_get_clean());
        $rows = $DB->get_records('local_docmender_check');
        $select = "component = 'mod_resource' AND filesize > 0";
        $contents = $DB->count_records_select('files', $select, [], 'COUNT(DISTINCT contenthash)');
        $this->assertCount($contents, $rows);
        $states = array_column((new inventory($this->course))->files(), 'state', 'filename');
        $this->assertEquals(checker::UNREADABLE, $states['Broken.docx']);
        $this->assertEquals(checker::CHECKED, $states['One.docx']);
        $row = checker::get($word->get_contenthash());
        $this->assertGreaterThan(0, $row->barriers);
        $this->assertGreaterThan(0, $DB->count_records('local_docmender_picture', ['checkid' => $row->id]));
        $this->assertSame(array_sum(json_decode($row->counts, true)), $row->barriers + $row->hurdles + $row->hints);

        $this->assertSame(0, checker::clean());
        $DB->delete_records('files', ['contenthash' => $pdf->get_contenthash()]);
        $this->assertSame(1, checker::clean());
    }

    /**
     * A file that ends the process is tried twice and then left alone.
     */
    public function test_crash(): void {
        global $DB;
        $word = $this->add('word', 'Rules.docx');
        $DB->insert_record('local_docmender_check', (object) [
            'contenthash' => $word->get_contenthash(),
            'engine' => checker::ENGINE,
            'state' => checker::STARTED,
            'attempts' => 2,
        ]);
        $this->assertNull(checker::get($word->get_contenthash()));
        $this->assertSame('crashed', checker::check($word)->reason);
        // With new rules there is a new chance.
        $DB->set_field('local_docmender_check', 'engine', checker::ENGINE - 1, []);
        $this->assertEquals(checker::CHECKED, checker::check($word)->state);
    }

    /**
     * Files that many learners open come first, and small numbers are not shown.
     */
    public function test_order_and_page(): void {
        global $DB, $PAGE;
        $quiet = $this->add('word', 'A quiet.docx');
        $busy = $this->add('pdf', 'Busy.pdf');
        $waiting = $this->add('slides', 'Waiting.pptx', ['visible' => 0]);
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $people = [$teacher->id, $teacher->id];
        for ($i = 0; $i < 7; $i++) {
            $people[] = $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        }
        foreach ($people as $number => $userid) {
            foreach ($number === 2 ? [$busy, $quiet] : [$busy] as $file) {
                $cm = \context::instance_by_id($file->get_contextid())->instanceid;
                $DB->insert_record('logstore_standard_log', (object) [
                    'eventname' => '\mod_resource\event\course_module_viewed', 'component' => 'mod_resource', 'action' => 'viewed',
                    'target' => 'course_module', 'crud' => 'r', 'edulevel' => 2, 'contextid' => $file->get_contextid(),
                    'contextlevel' => CONTEXT_MODULE, 'contextinstanceid' => $cm, 'userid' => $userid,
                    'courseid' => $this->course->id, 'anonymous' => 0, 'timecreated' => time() - DAYSECS,
                ]);
            }
        }
        checker::check($quiet);
        checker::check($busy);
        $files = (new inventory($this->course))->files();
        $this->assertSame(['Busy.pdf', 'A quiet.docx', 'Waiting.pptx'], array_column($files, 'filename'));
        $this->assertSame([7, 1, 0], array_column($files, 'learners'));

        // Somebody who sees only the own group gets only its numbers, and without a group none at all.
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $context->id, true);
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id);
        $course = get_course($this->course->id);
        $this->setUser($assistant);
        $this->assertSame([0, 0], array_slice(array_column((new inventory($course))->files(), 'learners'), 0, 2));
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        foreach ([$assistant->id, $people[2], $people[3]] as $member) {
            groups_add_member($group->id, $member);
        }
        // A group that is only there for messages does not open the numbers of its members.
        $chat = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'participation' => 0]);
        groups_add_member($chat->id, $assistant->id);
        groups_add_member($chat->id, $people[4]);
        $learners = array_column((new inventory($course))->files(), 'learners', 'filename');
        $this->assertSame([2, 1], [$learners['Busy.pdf'], $learners['A quiet.docx']]);
        $this->setAdminUser();

        $output = $PAGE->get_renderer('core');
        $data = (new course_files($this->course, $files, 'all', '', 0))->export_for_template($output);
        $this->assertSame('Learners: 7', $data['rows'][0]['learners']);
        $this->assertSame('Learners: fewer than 5', $data['rows'][1]['learners']);
        $this->assertTrue($data['rows'][2]['hidden']);
        $html = $output->render_from_template('local_docmender/course_files', $data);
        $this->assertStringNotContainsString('<b>A', $html);
        $data = (new course_files($this->course, $files, 'waiting', '', 0))->export_for_template($output);
        $this->assertSame([(string) $waiting->get_id()], array_map('strval', array_column($data['rows'], 'id')));
        $data = (new course_files($this->course, $files, 'all', 'QUIET', 0))->export_for_template($output);
        $this->assertCount(1, $data['rows']);
        // Checking the rest takes a moment here.
        $this->assertTrue((new inventory($this->course))->check(30));
        $this->assertNotContains(false, array_column((new inventory($this->course))->files(), 'checked'));
    }

    /**
     * Every text that is put together from a code exists.
     */
    public function test_texts(): void {
        $manager = get_string_manager();
        $reasons = ['damaged', 'locked', 'oldformat', 'toolarge', 'unsupported', 'crashed', 'notwritten', 'proof', 'signed'];
        foreach ($reasons as $reason) {
            $this->assertTrue($manager->string_exists('short_' . $reason, 'local_docmender'), $reason);
            $this->assertTrue($manager->string_exists('unreadable_' . $reason, 'local_docmender'), $reason);
        }
    }

    /**
     * Captions beside a film count, and pictures count only when they are material of their own.
     */
    public function test_media(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $context = \context_module::instance($generator->create_module('folder', ['course' => $this->course->id])->cmid);
        $page = \context_module::instance($generator->create_module('page', ['course' => $this->course->id])->cmid);
        $path = make_request_directory() . '/a';
        samples::film($path);
        $film = file_get_contents($path);
        $files = ['Cells.mp4' => $film, 'cells.en.vtt' => 'WEBVTT', 'Leaves.mp4' => $film, 'map.png' => samples::png()];
        foreach ($files as $name => $content) {
            $record = ['contextid' => $context->id, 'component' => 'mod_folder', 'filearea' => 'content', 'itemid' => 0,
                'filepath' => '/', 'filename' => $name];
            get_file_storage()->create_file_from_string($record, $content);
        }
        $record = ['contextid' => $page->id, 'component' => 'mod_page'] + $record;
        get_file_storage()->create_file_from_string($record, samples::png());
        $inventory = new inventory($this->course);
        $this->assertTrue($inventory->check(60));
        $hurdles = array_column($inventory->files(), 'hurdles', 'filename');
        ksort($hurdles);
        $this->assertEquals(['Cells.mp4' => 0, 'Leaves.mp4' => 1, 'cells.en.vtt' => 0, 'map.png' => 0], $hurdles);
    }
}
