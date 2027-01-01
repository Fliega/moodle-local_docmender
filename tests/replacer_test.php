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
use local_docmender\local\decision;
use local_docmender\local\memory;
use local_docmender\local\place;
use local_docmender\local\refused_exception;
use local_docmender\local\replacer;
use local_docmender\local\workbench;
use local_docmender\output\history;
use local_docmender\output\mended;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for replacing a file in the course and for the way back.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\replacer
 * @covers     \local_docmender\local\decision
 * @covers     \local_docmender\local\memory
 * @covers     \local_docmender\local\pages
 * @covers     \local_docmender\local\place
 * @covers     \local_docmender\observer
 * @covers     \local_docmender\output\history
 * @covers     \local_docmender\output\mended
 * @covers     \local_docmender\output\changes
 * @covers     \local_docmender\privacy\provider
 * @covers     \local_docmender\task\clean_up
 */
final class replacer_test extends \advanced_testcase {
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
     * Adds a file resource with the Word or PDF sample.
     *
     * @param \stdClass $course The course.
     * @param string $kind Kind of sample.
     * @return \stored_file
     */
    private function add(\stdClass $course, string $kind = 'word'): \stored_file {
        global $USER;
        $path = make_request_directory() . '/sample';
        samples::$kind($path);
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draft,
            'filepath' => '/',
            'filename' => $kind === 'pdf' ? 'Rules & more.pdf' : 'Rules & more.docx',
        ], $path);
        $module = $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'files' => $draft]);
        $context = \context_module::instance($module->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        return reset($files);
    }

    /**
     * Mends a file and notes the result for a decision.
     *
     * @param \stored_file $file The file.
     * @param string $title New title.
     * @return \stored_file The mended file.
     */
    private function mend(\stored_file $file, string $title = 'Lab <b>rules</b>'): \stored_file {
        $workbench = new workbench($file, new memory((int) $this->course->id));
        $text = [];
        foreach ($workbench->questions() as $number => $findings) {
            if (in_array($findings[0]->repair, ['title', 'picture'], true)) {
                $text[$number] = $title;
            }
        }
        $values = $workbench->values(['text' => $text]);
        [$new] = $workbench->mend($workbench->repairs($values));
        $workbench->remember($values);
        decision::remember($new, $file, $workbench->describe($values));
        return $new;
    }

    /**
     * The course serves the mended file at the same address, and the original comes back exactly as it was.
     */
    public function test_replace_and_undo(): void {
        global $DB;
        $file = $this->add($this->course);
        $old = $file->get_contenthash();
        $revision = $DB->get_field('resource', 'revision', ['course' => $this->course->id]);
        $new = $this->mend($file);
        $sink = $this->redirectEvents();
        [$done, $failed] = decision::carry_out(decision::get((int) $new->get_itemid()), (int) $this->course->id, []);
        $this->assertSame([], $failed);

        $now = get_file_storage()->get_file_by_id($file->get_id());
        $this->assertSame($new->get_contenthash(), $now->get_contenthash());
        $this->assertSame($file->get_pathnamehash(), $now->get_pathnamehash());
        $this->assertSame($file->get_filename(), $now->get_filename());
        $this->assertGreaterThan($revision, $DB->get_field('resource', 'revision', ['course' => $this->course->id]));
        $change = $DB->get_record('local_docmender_change', ['id' => $done[0]]);
        $this->assertSame($old, replacer::original($change)->get_contenthash());
        $this->assertTrue(replacer::may_see($change));
        // The mended copy has gone from the draft area, as it does after some days. The file in the course has to stay.
        $new->delete();
        $this->assertNotEmpty($now->get_content());

        replacer::undo($change);
        $this->assertSame($old, get_file_storage()->get_file_by_id($file->get_id())->get_contenthash());
        $classes = array_map(get_class(...), $sink->get_events());
        $this->assertContains(event\file_replaced::class, $classes);
        $this->assertContains(event\file_restored::class, $classes);
        foreach ($sink->get_events() as $event) {
            $this->assertNotEmpty($event->get_description() . $event->get_url());
        }
        $this->assert_refused('expired', fn() => replacer::undo($change));
    }

    /**
     * Expects that something is refused.
     *
     * @param string $reason The reason.
     * @param callable $action What to do.
     */
    private function assert_refused(string $reason, callable $action): void {
        try {
            $action();
            $this->fail('Not refused: ' . $reason);
        } catch (refused_exception $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('[[', $e->getMessage());
        }
    }

    /**
     * Another version that somebody has uploaded in the meantime is never overwritten, in neither direction.
     */
    public function test_changed_meanwhile(): void {
        global $DB;
        $file = $this->add($this->course);
        $new = $this->mend($file);
        $other = $this->mend($file, 'Version of a colleague');
        $file->replace_file_with($other);
        $decision = decision::get((int) $new->get_itemid());
        $this->assert_refused('changed', fn() => decision::carry_out($decision, (int) $this->course->id, []));
        $this->assertSame(0, $DB->count_records('local_docmender_change'));

        $file = $this->add($this->course);
        $new = $this->mend($file);
        $decision = decision::get((int) $new->get_itemid());
        [$done] = decision::carry_out($decision, (int) $this->course->id, []);
        $now = get_file_storage()->get_file_by_id($file->get_id());
        $now->replace_file_with($other);
        $change = $DB->get_record('local_docmender_change', ['id' => $done[0]]);
        $this->assert_refused('changed', fn() => replacer::undo($change));
        $this->assertSame($other->get_contenthash(), get_file_storage()->get_file_by_id($file->get_id())->get_contenthash());
        $now->delete();
        $this->assert_refused('gone', fn() => replacer::undo($change));
    }

    /**
     * Rights are asked for at the moment of the change, for the activity itself.
     */
    public function test_rights(): void {
        global $DB;
        $file = $this->add($this->course);
        $new = $this->mend($file);
        $decision = decision::get((int) $new->get_itemid());
        // Another course in the address.
        $this->assert_refused('gone', fn() => decision::carry_out($decision, SITEID, []));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, $file->get_contextid(), true);
        $this->assert_refused('forbidden', fn() => decision::carry_out($decision, (int) $this->course->id, []));
        $this->assertSame(0, $DB->count_records('local_docmender_change'));
        // Somebody else cannot use the decision of the teacher.
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertNull(decision::get((int) $new->get_itemid()));
        $this->setAdminUser();
        $id = replacer::replace((int) $file->get_id(), $file->get_contenthash(), $new, $decision['changes']);
        // The mended file is checked at once, so the list does not call it unknown.
        replacer::look_at($new);
        $this->assertSame(checker::CHECKED, (int) checker::get($new->get_contenthash())->state);
        $change = $DB->get_record('local_docmender_change', ['id' => $id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertFalse(replacer::may_see($change));
        $this->assert_refused('forbidden', fn() => replacer::undo($change));
    }

    /**
     * A teacher whose enrolment is suspended keeps the role, but changes nothing any more.
     */
    public function test_suspended(): void {
        global $DB;
        $second = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $second->id, 'editingteacher');
        $file = $this->add($this->course);
        $copy = $this->add($second);
        $this->assertCount(1, place::of($file)->copies());
        $this->assertTrue(place::of($copy)->may_edit());
        $instances = enrol_get_instances($second->id, true);
        enrol_get_plugin('manual')->update_user_enrol(reset($instances), $this->teacher->id, ENROL_USER_SUSPENDED);
        get_fast_modinfo(0, 0, true);
        $this->assertFalse(place::of($copy)->may_edit());
        $this->assertSame([], place::of($file)->copies());
        // A course that is open for guests lets the person in, but not to work there.
        $guest = $DB->get_record('enrol', ['courseid' => $second->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $this->assertTrue(can_access_course($second, null, '', true));
        $this->assertFalse(place::of($copy)->may_edit());
        $this->setAdminUser();
        $this->assertTrue(place::of($copy)->may_edit());
    }

    /**
     * The same file in other places is offered only where the person may change it.
     */
    public function test_copies(): void {
        global $DB, $PAGE;
        $second = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $second->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $foreign->id, 'student');
        $file = $this->add($this->course);
        $places = ['same' => $this->course, 'second' => $second, 'foreign' => $foreign];
        $copies = [];
        foreach ($places as $name => $course) {
            $copies[$name] = $this->add($course);
            $copies[$name]->replace_file_with($file);
        }
        $known = array_keys(place::of($file)->copies());
        $this->assertSame([(int) $copies['same']->get_id(), (int) $copies['second']->get_id()], $known);

        $new = $this->mend($file);
        $workbench = new workbench($file);
        [, $receipt] = $workbench->mend($workbench->repairs([]));
        $decision = decision::get((int) $new->get_itemid());
        $page = new mended(
            $workbench,
            new workbench($new),
            $receipt,
            $decision['changes'],
            (int) $this->course->id,
            place::of($file)
        );
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('local_docmender/mended', $page->export_for_template($output));
        $this->assertStringContainsString('Keep your own copy of the original', $html);
        $this->assertStringContainsString('name="copies[]" value="' . $copies['second']->get_id() . '"', $html);
        $this->assertStringNotContainsString('value="' . $copies['foreign']->get_id() . '"', $html);
        $this->assertStringNotContainsString('<b>rules</b>', $html);

        $ids = array_map(static fn(\stored_file $copy): int => (int) $copy->get_id(), array_values($copies));
        [$done, $failed] = decision::carry_out($decision, (int) $this->course->id, $ids);
        $this->assertCount(3, $done);
        $this->assertSame([], $failed);
        $hashes = $DB->get_records_list('files', 'id', $ids, 'id', 'id, contenthash');
        $this->assertSame($new->get_contenthash(), $hashes[$copies['second']->get_id()]->contenthash);
        $this->assertSame($file->get_contenthash() === $new->get_contenthash(), false);
        $this->assertNotSame($new->get_contenthash(), $hashes[$copies['foreign']->get_id()]->contenthash);
        // The history of this course shows its own two files.
        $data = (new history((int) $this->course->id, 0))->export_for_template($output);
        $this->assertCount(2, $data['rows']);
        $html = $output->render_from_template('local_docmender/history', $data);
        $this->assertStringContainsString('Bring the original back', $html);
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * Descriptions are known for the next file with the same picture.
     */
    public function test_memory(): void {
        $file = $this->add($this->course);
        $this->mend($file, 'Map of the campus');
        $workbench = new workbench($file, new memory((int) $this->course->id));
        $known = $workbench->known_values(['picture']);
        $this->assertNotEmpty($known);
        $this->assertSame(['Map of the campus'], array_values(array_unique($known)));
        // Another course starts from nothing.
        $other = new workbench($file, new memory(SITEID));
        $this->assertNotContains('Map of the campus', $other->known_values(['picture']));
    }

    /**
     * Originals are deleted after their time, not earlier, also when somebody shortens the time later.
     */
    public function test_expire(): void {
        global $DB;
        $file = $this->add($this->course);
        $new = $this->mend($file);
        $id = replacer::replace((int) $file->get_id(), $file->get_contenthash(), $new, []);
        set_config('keepdays', 7, 'local_docmender');
        $this->assertSame(0, replacer::expire());
        $DB->set_field('local_docmender_change', 'timeexpires', time() - 1, ['id' => $id]);
        ob_start();
        (new task\clean_up())->execute();
        $this->assertStringContainsString('1 originals', ob_get_clean());
        $change = $DB->get_record('local_docmender_change', ['id' => $id]);
        $this->assertNull(replacer::original($change));
        $this->assert_refused('expired', fn() => replacer::undo($change));
        $this->assertSame($new->get_contenthash(), get_file_storage()->get_file_by_id($file->get_id())->get_contenthash());
    }

    /**
     * PDF files can be looked at side by side without a converter.
     */
    public function test_pages(): void {
        $file = $this->add($this->course, 'pdf');
        $new = $this->mend($file);
        $this->assertTrue(local\pages::possible($file));
        $both = local\pages::both($file, $new);
        $this->assertSame($file->get_contenthash(), $both['before']->get_contenthash());
        $this->assertSame($new->get_contenthash(), $both['after']->get_contenthash());
    }

    /**
     * Data of a person is found, exported and taken out, and the work stays for the course.
     */
    public function test_privacy(): void {
        global $DB;
        $metadata = privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('local_docmender'));
        foreach ($metadata->get_collection() as $item) {
            foreach ([$item->get_summary(), ...array_values($item->get_privacy_fields() ?: [])] as $key) {
                $this->assertTrue(get_string_manager()->string_exists($key, 'local_docmender'), $key);
            }
        }
        $file = $this->add($this->course);
        $new = $this->mend($file);
        $id = replacer::replace((int) $file->get_id(), $file->get_contenthash(), $new, []);
        $context = \context_course::instance($this->course->id);
        $this->assertEquals([$context->id], privacy\provider::get_contexts_for_userid($this->teacher->id)->get_contextids());
        $users = new \core_privacy\local\request\userlist($context, 'local_docmender');
        privacy\provider::get_users_in_context($users);
        $this->assertEquals([$this->teacher->id], array_values(array_unique($users->get_userids())));
        $list = new \core_privacy\local\request\approved_contextlist($this->teacher, 'local_docmender', [$context->id]);
        privacy\provider::export_user_data($list);
        $this->assertTrue(\core_privacy\local\request\writer::with_context($context)->has_any_data());
        privacy\provider::delete_data_for_user($list);
        $this->assertEquals(0, $DB->get_field('local_docmender_change', 'userid', ['id' => $id]));
        $this->assertCount(0, privacy\provider::get_contexts_for_userid($this->teacher->id));
        $this->setAdminUser();
        replacer::undo($DB->get_record('local_docmender_change', ['id' => $id]));

        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records('local_docmender_change'));
        $this->assertSame(0, $DB->count_records('local_docmender_text'));
    }
}
