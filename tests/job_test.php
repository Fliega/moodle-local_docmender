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

use local_docmender\external\continue_job;
use local_docmender\local\checker;
use local_docmender\local\inventory;
use local_docmender\local\job;
use local_docmender\local\picture_list;
use local_docmender\output\course_files;
use local_docmender\output\job_page;
use local_docmender\output\pictures;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for mass work and for the description of pictures in many files.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\job
 * @covers     \local_docmender\local\picture_list
 * @covers     \local_docmender\external\continue_job
 * @covers     \local_docmender\output\job_page
 * @covers     \local_docmender\output\pictures
 * @covers     \local_docmender\output\course_files
 * @covers     \local_docmender\task\run_job
 * @covers     \local_docmender\task\clean_up
 */
final class job_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass A teacher of the course. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['shortname' => 'R & D']);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Adds files to the course and checks them.
     *
     * @param string[] $files Kind of sample by name of the file.
     * @return \stored_file[] By name.
     */
    private function add(array $files): array {
        $stored = [];
        foreach ($files as $name => $kind) {
            $stored[$name] = samples::resource($this->getDataGenerator(), (int) $this->course->id, $kind, $name);
            checker::check($stored[$name]);
        }
        return $stored;
    }

    /**
     * Present content of files.
     *
     * @param \stored_file[] $files The files.
     * @return string[]
     */
    private function hashes(array $files): array {
        return array_map(
            static fn(\stored_file $file): string => get_file_storage()->get_file_by_id($file->get_id())->get_contenthash(),
            $files
        );
    }

    /**
     * Shows a job as HTML.
     *
     * @param job $job The job.
     * @return string
     */
    private function render(job $job): string {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('local_docmender/job', (new job_page($job))->export_for_template($output));
        $this->assertStringNotContainsString('[[', $html);
        return $html;
    }

    /**
     * Numbers of the planned files of a job.
     *
     * @param job $job The job.
     * @return int[]
     */
    private static function planned(job $job): array {
        $planned = array_filter($job->items(), static fn(\stdClass $item): bool => (int) $item->state === job::PLANNED);
        return array_map('intval', array_column($planned, 'id'));
    }

    /**
     * Plan, trial, all, undo: nothing changes before the decision, and afterwards everything is as it was.
     */
    public function test_whole_job(): void {
        $files = $this->add([
            'a.docx' => 'word', 'b.pptx' => 'slides', 'c.odt' => 'open_text', 'd.pdf' => 'pdf',
            'e & i.docx' => 'word', 'f.docx' => 'word', 'g.docx' => 'word',
        ]);
        $before = $this->hashes($files);
        $ids = array_map(static fn(\stored_file $file): int => (int) $file->get_id(), array_values($files));
        $job = job::create((int) $this->course->id, $ids, [...job::KINDS, 'nonsense']);
        $this->assertStringContainsString('class="dcm-progress"', $this->render($job));
        $this->assertSame([0, 7], $job->progress());

        $this->assertTrue($job->work(60));
        $this->assertSame(job::READY, (int) $job->row->state);
        $this->assertSame($before, $this->hashes($files));
        $planned = self::planned($job);
        // The title of the PDF file is a question only a person can answer.
        $this->assertCount(6, $planned);
        $html = $this->render($job);
        $this->assertStringContainsString('Files with nothing to mend: 1', $html);
        $this->assertStringContainsString('value="trial"', $html);
        $this->assertCount(6, $job->originals());
        $this->assertSame('0001 a.docx', array_key_first($job->originals()));

        $job->start($planned, true);
        $this->assertSame(job::TRIAL, $job->numbers()[job::REPLACED]);
        $this->assertSame(job::READY, (int) $job->row->state);
        $this->assertStringContainsString('This was the trial', $this->render($job));

        // One file is left out by the person, one is changed by a colleague.
        $left = self::planned($job);
        $files['f.docx']->replace_file_with($files['d.pdf']);
        $job->start([$left[0], $left[1]], false);
        $this->assertTrue($job->work(60));
        $this->assertSame(job::FINISHED, (int) $job->row->state);
        $numbers = $job->numbers();
        $this->assertSame(4, $numbers[job::REPLACED]);
        $this->assertSame(2, $numbers[job::SKIPPED]);
        $this->assertSame(1, $numbers[job::REFUSED]);
        $this->assertStringContainsString('Somebody has changed this file', $this->render($job));

        $job->undo();
        $this->assertTrue($job->work(60));
        $this->assertSame(job::UNDONE, (int) $job->row->state);
        $this->assertSame(4, $job->numbers()[job::RETURNED]);
        $now = $this->hashes($files);
        unset($before['f.docx'], $now['f.docx']);
        $this->assertSame($before, $now);
        $this->render($job);
        // Nothing of it can be started again.
        $job->start($planned, false);
        $job->undo();
        $this->assertSame(job::UNDONE, (int) $job->row->state);
    }

    /**
     * A second click while the first one is being worked on changes nothing.
     */
    public function test_second_click(): void {
        $files = $this->add(['a.docx' => 'word', 'b.pptx' => 'slides']);
        $ids = array_map(static fn(\stored_file $file): int => (int) $file->get_id(), array_values($files));
        $first = job::create((int) $this->course->id, $ids, job::SAFE);
        $first->work(60);
        $planned = self::planned($first);
        $second = job::load((int) $first->row->id, (int) $this->course->id);
        $first->start($planned, true);
        $second->start($planned, true);
        $this->assertSame([job::REPLACED => 2], $second->numbers());
    }

    /**
     * A job belongs to one person, and rights are asked for again for each file.
     */
    public function test_rights(): void {
        global $DB;
        $files = $this->add(['a.docx' => 'word', 'b.pptx' => 'slides']);
        $ids = array_map(static fn(\stored_file $file): int => (int) $file->get_id(), array_values($files));
        $other = $this->getDataGenerator()->create_course();
        $this->assertNull(job::create((int) $other->id, $ids, job::SAFE));
        $this->assertNull(job::create((int) $this->course->id, $ids, ['nonsense']));
        $this->assertNull(job::create((int) $this->course->id, [0, 987654321], job::SAFE));

        $job = job::create((int) $this->course->id, $ids, job::SAFE);
        $job->work(60);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, $files['a.docx']->get_contextid(), true);
        $job->start(self::planned($job), false);
        $this->assertCount(0, array_intersect_key($job->originals(), ['a' => 1]));
        $job->work(60);
        $this->assertSame(1, $job->numbers()[job::REPLACED]);
        $this->assertSame(1, $job->numbers()[job::REFUSED]);

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertSame([], job::recent((int) $this->course->id));
        $this->expectException(\dml_missing_record_exception::class);
        job::load((int) $job->row->id, (int) $this->course->id);
    }

    /**
     * The task goes on when the page is closed, with the rights of the person.
     */
    public function test_task(): void {
        $files = $this->add(['a.docx' => 'word']);
        $job = job::create((int) $this->course->id, [(int) $files['a.docx']->get_id()], job::SAFE);
        $this->setAdminUser();
        $this->runAdhocTasks(task\run_job::class);
        $this->setUser($this->teacher);
        $job = job::load((int) $job->row->id, (int) $this->course->id);
        $this->assertSame(job::READY, (int) $job->row->state);
        $this->assertCount(1, job::recent((int) $this->course->id));
    }

    /**
     * The page asks for one portion after the other.
     */
    public function test_service(): void {
        $files = $this->add(['a.docx' => 'word']);
        $job = job::create((int) $this->course->id, [(int) $files['a.docx']->get_id()], job::SAFE);
        $result = continue_job::execute((int) $this->course->id, (int) $job->row->id);
        $result = \core_external\external_api::clean_returnvalue(continue_job::execute_returns(), $result);
        $this->assertSame(['busy' => false, 'done' => 1, 'all' => 1], $result);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\required_capability_exception::class);
        continue_job::execute((int) $this->course->id, (int) $job->row->id);
    }

    /**
     * A file that ended the process is not tried again, and a damaged one does not stop the others.
     */
    public function test_damaged(): void {
        global $DB;
        $files = $this->add(['a.docx' => 'word', 'b.docx' => 'word']);
        $ids = array_map(static fn(\stored_file $file): int => (int) $file->get_id(), array_values($files));
        $check = $DB->get_record('local_docmender_check', ['contenthash' => $files['a.docx']->get_contenthash()]);
        $check->state = checker::UNREADABLE;
        $check->reason = 'crashed';
        $DB->update_record('local_docmender_check', $check);
        $job = job::create((int) $this->course->id, $ids, job::SAFE);
        $this->assertTrue($job->work(60));
        $this->assertStringContainsString('too complex', $this->render($job));
    }

    /**
     * A picture that is used in several files is described once and then goes into all of them.
     */
    public function test_pictures(): void {
        global $PAGE;
        $files = $this->add(['a.docx' => 'word', 'b.pptx' => 'slides', 'c.odt' => 'open_text']);
        $list = new picture_list($this->course, (new inventory($this->course))->files());
        $open = $list->open();
        $this->assertNotEmpty($open);
        $picture = reset($open);
        $this->assertGreaterThan(1, count($picture->files));
        $this->assertStringStartsWith('data:image/', picture_list::thumbnails([$picture])[$picture->hash]);
        $output = $PAGE->get_renderer('core');
        $page = new pictures((int) $this->course->id, $list, false, 99);
        $html = $output->render_from_template('local_docmender/pictures', $page->export_for_template($output));
        $this->assertStringContainsString('name="text[' . $picture->hash . ']"', $html);
        $this->assertStringNotContainsString('[[', $html);

        $this->assertSame(0, $list->save([$picture->hash => '  ', sha1('foreign') => 'Not from here'], []));
        $this->assertSame(1, $list->save([$picture->hash => 'Cells <b>'], []));
        $this->assertSame(0, $list->save([$picture->hash => 'Cells <b>'], []));
        $list = new picture_list($this->course, (new inventory($this->course))->files());
        $this->assertCount(count($open) - 1, $list->open());
        $this->assertEqualsCanonicalizing(array_keys($picture->files), $list->ready_files());

        $job = job::create((int) $this->course->id, $list->ready_files(), ['picture']);
        $job->work(60);
        $this->assertStringContainsString('Cells &lt;b&gt;', $this->render($job));
        $job->start(self::planned($job), false);
        $job->work(60);
        foreach ($picture->files as $fileid => $name) {
            checker::check(get_file_storage()->get_file_by_id($fileid));
        }
        $list = new picture_list($this->course, (new inventory($this->course))->files());
        $this->assertArrayNotHasKey($picture->hash, $list->described());
        $this->assertCount(3, $files);
    }

    /**
     * The list of files offers mass work only when there is something to do, and points to an open job.
     */
    public function test_list(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $render = function () use ($output): string {
            $page = new course_files($this->course, (new inventory($this->course))->files(), 'all', '', 0);
            return $output->render_from_template('local_docmender/course_files', $page->export_for_template($output));
        };
        $this->assertStringNotContainsString('dcm-mass', $render());
        $files = $this->add(['a.docx' => 'word']);
        $html = $render();
        $this->assertStringContainsString('name="files[]" value="' . $files['a.docx']->get_id() . '"', $html);
        $this->assertStringNotContainsString('alert-info', $html);
        job::create((int) $this->course->id, [(int) $files['a.docx']->get_id()], job::SAFE);
        $this->assertStringContainsString('The plan is being made.', $render());
        $this->assertStringNotContainsString('[[', $render());
    }

    /**
     * Old jobs are deleted with their files, new ones stay.
     */
    public function test_clean(): void {
        global $DB;
        $files = $this->add(['a.docx' => 'word']);
        $ids = [(int) $files['a.docx']->get_id()];
        $old = job::create((int) $this->course->id, $ids, job::SAFE);
        job::create((int) $this->course->id, $ids, job::SAFE);
        $DB->set_field('local_docmender_job', 'timemodified', time() - 400 * DAYSECS, ['id' => $old->row->id]);
        $this->assertSame(1, job::clean());
        $this->assertSame(1, $DB->count_records('local_docmender_item'));
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records('local_docmender_item') + $DB->count_records('local_docmender_job'));
    }
}
