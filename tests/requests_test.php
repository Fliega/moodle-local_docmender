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
use local_docmender\local\refused_exception;
use local_docmender\local\replacer;
use local_docmender\local\requests;
use local_docmender\local\upload_note;
use local_docmender\privacy\provider;
use local_docmender\task\tell;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for the requests of learners and the note after an upload.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\requests
 * @covers     \local_docmender\local\upload_note
 * @covers     \local_docmender\task\tell
 * @covers     \local_docmender\event\request_created
 * @covers     \local_docmender\observer
 * @covers     \local_docmender\privacy\provider
 */
final class requests_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stored_file A file with barriers. */
    private \stored_file $file;

    /** @var \stdClass A teacher. */
    private \stdClass $teacher;

    /** @var \stdClass A learner. */
    private \stdClass $ann;

    /** @var \stdClass Another learner. */
    private \stdClass $bob;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Law & Order', 'groupmode' => SEPARATEGROUPS]);
        $this->file = samples::resource($generator, $this->course->id, 'word', 'Rules.docx');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->ann = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $this->bob = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Asks as a learner.
     *
     * @param \stdClass $user The learner.
     * @param bool $named Whether the name may be shown.
     * @param int $fileid Another file.
     * @return int Number of the request.
     */
    private function ask(\stdClass $user, bool $named = false, int $fileid = 0): int {
        $this->setUser($user);
        $fileid = $fileid ?: (int) $this->file->get_id();
        return requests::add($this->course, $fileid, 'picture', 'Diagram with p<0.05', $named);
    }

    /**
     * Runs the waiting tasks.
     *
     * @return \stdClass[] Messages that were sent.
     */
    private function messages(): array {
        global $DB;
        $sink = $this->redirectMessages();
        foreach (\core\task\manager::get_adhoc_tasks(tell::class) as $task) {
            $task->execute();
        }
        $DB->delete_records('task_adhoc');
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * Teachers get one message without a name, then the answer goes to all who asked.
     */
    public function test_ask_and_answer(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $this->ask($this->ann);
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\request_created);
        $sink->close();
        $this->assertSame([], $events);
        $this->ask($this->bob, true);

        $messages = $this->messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->teacher->id, $messages[0]->useridto);
        $this->assertStringContainsString('"Law & Order" cannot use the file "Rules.docx"', $messages[0]->fullmessage);
        $this->assertStringContainsString('Law &amp; Order', $messages[0]->fullmessagehtml);
        $this->assertStringNotContainsString('Ann', $messages[0]->fullmessage . $messages[0]->fullmessagehtml);

        $this->setUser($this->teacher);
        $open = requests::open($this->course->id);
        $hash = $this->file->get_pathnamehash();
        $this->assertCount(2, $open[$hash]);
        $this->assertSame('Diagram with p<0.05', $open[$hash][0]->message);
        $this->assertSame([$hash => 2], requests::numbers($this->course->id));
        $this->assertSame(0, requests::answer($this->course->id, $hash, '  '));
        $this->assertSame(2, requests::answer($this->course->id, $hash, 'A new version comes on Monday.'));
        $this->assertSame([], requests::open($this->course->id));
        $messages = $this->messages();
        $this->assertEqualsCanonicalizing([$this->ann->id, $this->bob->id], array_column($messages, 'useridto'));
        $this->assertStringContainsString('Monday', $messages[0]->fullmessage);
        $this->assertSame(2, $DB->count_records('local_docmender_request', ['state' => requests::ANSWERED]));
    }

    /**
     * Moodle writes each message into the log of the site. Without a name, the course is not in there.
     */
    public function test_log_of_messages(): void {
        // Inside of a transaction Moodle would keep the messages back.
        $this->preventResetByRollback();
        $this->ask($this->ann);
        $this->ask($this->bob, true);
        $this->messages();
        $this->setUser($this->teacher);
        requests::answer($this->course->id, $this->file->get_pathnamehash(), 'On Monday.');
        $sink = $this->redirectEvents();
        foreach (\core\task\manager::get_adhoc_tasks(tell::class) as $task) {
            $task->execute();
        }
        $courses = [];
        foreach ($sink->get_events() as $event) {
            if ($event instanceof \core\event\notification_sent) {
                $courses[$event->relateduserid] = (int) $event->other['courseid'];
            }
        }
        $sink->close();
        $this->assertSame((int) $this->course->id, $courses[$this->bob->id]);
        $this->assertSame((int) SITEID, $courses[$this->ann->id]);
    }

    /**
     * A name is shown only when the learner wants it and the teacher sees the group of the learner.
     */
    public function test_names(): void {
        global $DB;
        $hidden = $this->ask($this->ann);
        $shown = $this->ask($this->bob, true);
        $this->setUser($this->teacher);
        $row = static fn(int $id): \stdClass => $DB->get_record('local_docmender_request', ['id' => $id]);
        $this->assertSame('', requests::asker($row($hidden)));
        $this->assertSame(fullname($this->bob), requests::asker($row($shown)));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertSame('', requests::asker($row($shown)));
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $this->bob);
        groups_add_member($group, $this->teacher);
        $this->assertSame(fullname($this->bob), requests::asker($row($shown)));
    }

    /**
     * Learners ask only about files they can open, once for each file, and not without end.
     */
    public function test_limits(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $this->ask($this->ann);
        $this->assert_refused('asked', $this->ann, (int) $this->file->get_id());
        $this->setAdminUser();
        $hidden = samples::resource($generator, $this->course->id, 'pdf', 'Solutions.pdf');
        set_coursemodule_visible(\context::instance_by_id($hidden->get_contextid())->instanceid, 0);
        $this->assert_refused('gone', $this->ann, (int) $hidden->get_id());
        $this->assertCount(1, requests::choices($this->course));
        $elsewhere = samples::resource($generator, $generator->create_course()->id, 'pdf', 'Else.pdf');
        $this->assert_refused('gone', $this->ann, (int) $elsewhere->get_id());

        $row = $DB->get_record('local_docmender_request', []);
        unset($row->id);
        for ($i = 1; $i < requests::MAXOPEN; $i++) {
            $DB->insert_record('local_docmender_request', ['pathnamehash' => sha1($i)] + (array) $row);
        }
        $this->setAdminUser();
        $another = samples::resource($generator, $this->course->id, 'pdf', 'Another.pdf');
        $this->assert_refused('toomany', $this->ann, (int) $another->get_id());
        $this->setUser($this->teacher);
        $this->expectException(\required_capability_exception::class);
        requests::add($this->course, (int) $this->file->get_id(), 'other', '', false);
    }

    /**
     * Expects that a request is refused.
     *
     * @param string $reason The reason.
     * @param \stdClass $user The learner.
     * @param int $fileid The file.
     */
    private function assert_refused(string $reason, \stdClass $user, int $fileid): void {
        try {
            $this->ask($user, false, $fileid);
            $this->fail('Not refused: ' . $reason);
        } catch (refused_exception $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    /**
     * Another learner can neither see nor take back a request, and teachers without the right for the activity see nothing.
     */
    public function test_rights(): void {
        global $DB;
        $id = $this->ask($this->ann);
        $this->setUser($this->bob);
        $this->assertSame([], requests::mine($this->course->id));
        requests::withdraw($this->course->id, $id);
        $this->assertEquals(requests::OPEN, $DB->get_field('local_docmender_request', 'state', ['id' => $id]));
        $this->assertSame(0, requests::answer($this->course->id, $this->file->get_pathnamehash(), 'Hi'));
        $this->setUser($this->ann);
        $this->assertCount(1, requests::mine($this->course->id));
        requests::withdraw($this->course->id, $id);
        $this->assertEquals(requests::WITHDRAWN, $DB->get_field('local_docmender_request', 'state', ['id' => $id]));
        $this->assertSame([], $this->messages());

        $this->ask($this->ann);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, $this->file->get_contextid(), true);
        $this->assertSame([], $this->messages());
        $this->setUser($this->teacher);
        $this->assertSame([], requests::open($this->course->id));
    }

    /**
     * Replacing the file closes the requests, and bringing the original back opens them again.
     */
    public function test_replaced(): void {
        global $DB;
        $id = $this->ask($this->ann);
        $this->messages();
        $this->setUser($this->teacher);
        $record = ['contextid' => \context_user::instance($this->teacher->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => 1, 'filepath' => '/', 'filename' => 'new.docx'];
        $new = get_file_storage()->create_file_from_string($record, 'new');
        $change = replacer::replace($this->file->get_id(), $this->file->get_contenthash(), $new, []);
        $state = static fn(): int => (int) $DB->get_field('local_docmender_request', 'state', ['id' => $id]);
        $this->assertSame(requests::CHANGED, $state());
        replacer::undo($DB->get_record('local_docmender_change', ['id' => $change]));
        $this->assertSame(requests::OPEN, $state());

        // Somebody removes the file instead.
        $this->messages();
        get_file_storage()->get_file_by_id($this->file->get_id())->delete();
        $this->assertSame(1, requests::follow());
        $this->assertSame(0, requests::follow());
        $messages = $this->messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->ann->id, $messages[0]->useridto);
    }

    /**
     * Nobody gets a message after leaving the course.
     */
    public function test_left(): void {
        global $DB;
        $this->ask($this->ann);
        $this->messages();
        $this->setUser($this->teacher);
        requests::answer($this->course->id, $this->file->get_pathnamehash(), 'Done');
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual']);
        enrol_get_plugin('manual')->unenrol_user($instance, $this->ann->id);
        $this->assertSame([], $this->messages());
    }

    /**
     * Requests go with the learner, with the year and with the course.
     */
    public function test_deletion(): void {
        global $DB;
        $this->ask($this->ann);
        $this->ask($this->bob);
        $context = \context_course::instance($this->course->id);
        $list = new \core_privacy\local\request\approved_contextlist($this->ann, 'local_docmender', [$context->id]);
        provider::export_user_data($list);
        $writer = \core_privacy\local\request\writer::with_context($context);
        $name = get_string('privacy:metadata:local_docmender_request', 'local_docmender');
        $path = [get_string('pluginname', 'local_docmender'), $name];
        $this->assertSame('Diagram with p<0.05', $writer->get_data($path)->rows[0]->message);
        provider::delete_data_for_user($list);
        $this->assertEquals([$this->bob->id], $DB->get_fieldset_select('local_docmender_request', 'userid', '1 = 1'));

        $this->setAdminUser();
        $reset = (object) ['id' => $this->course->id, 'courseid' => $this->course->id];
        reset_course_userdata($reset);
        $this->assertSame(1, $DB->count_records('local_docmender_request'));
        $reset->unenrol_users = [$DB->get_field('role', 'id', ['shortname' => 'student'])];
        reset_course_userdata($reset);
        $this->assertSame(0, $DB->count_records('local_docmender_request'));

        $DB->insert_record('local_docmender_request', ['courseid' => 1, 'contextid' => 1, 'pathnamehash' => 'a', 'filename' => 'a',
            'contenthash' => 'a', 'userid' => 5, 'reason' => 'other', 'state' => 1, 'timeclosed' => time() - YEARSECS - 1]);
        requests::clean();
        $this->assertSame(0, $DB->count_records('local_docmender_request'));
    }

    /**
     * The note names new files with barriers, once.
     */
    public function test_upload_note(): void {
        $context = \context::instance_by_id($this->file->get_contextid());
        $this->setUser($this->ann);
        $this->assertSame('', upload_note::text($context));
        $this->setUser($this->teacher);
        $this->assertStringContainsString('>Rules.docx</a>', upload_note::text($context));
        $this->assertNotNull(checker::get($this->file->get_contenthash()));
        $this->assertSame('', upload_note::text($context));
    }

    /**
     * Only a request with a name is in the log, where managers can read who did something.
     */
    public function test_log(): void {
        $sink = $this->redirectEvents();
        $this->ask($this->ann);
        $this->ask($this->bob, true);
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\request_created);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($this->bob->id, reset($events)->userid);
    }

    /**
     * Who leaves the course takes the request along, and old ones go after two years.
     */
    public function test_leaving(): void {
        global $DB;
        $this->ask($this->ann);
        $this->ask($this->bob);
        $instances = enrol_get_instances($this->course->id, true);
        enrol_get_plugin('manual')->unenrol_user(reset($instances), $this->ann->id);
        $this->assertSame([(string) $this->bob->id], array_map('strval', $DB->get_fieldset_select(
            'local_docmender_request',
            'userid',
            'id > 0'
        )));
        requests::clean();
        $this->assertSame(1, $DB->count_records('local_docmender_request'));
        $DB->set_field('local_docmender_request', 'timecreated', time() - 3 * YEARSECS);
        requests::clean();
        $this->assertSame(0, $DB->count_records('local_docmender_request'));
    }

    /**
     * A teacher who only answered is found, gets the answer, and can be forgotten.
     */
    public function test_privacy_of_teacher(): void {
        global $DB;
        $this->ask($this->ann);
        $this->setUser($this->teacher);
        requests::answer((int) $this->course->id, $this->file->get_pathnamehash(), 'On Monday');
        $context = \context_course::instance($this->course->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($this->teacher->id)->get_contextids());
        $users = new \core_privacy\local\request\userlist($context, 'local_docmender');
        provider::get_users_in_context($users);
        $this->assertEqualsCanonicalizing([$this->teacher->id, $this->ann->id], $users->get_userids());
        $list = new \core_privacy\local\request\approved_contextlist($this->teacher, 'local_docmender', [$context->id]);
        provider::export_user_data($list);
        $name = get_string('privacy:metadata:local_docmender_request:userclosed', 'local_docmender');
        $data = \core_privacy\local\request\writer::with_context($context)->get_data(
            [get_string('pluginname', 'local_docmender'), $name]
        );
        $this->assertSame('On Monday', $data->rows[0]->answer);
        $this->assertStringNotContainsString('p<0.05', json_encode($data));
        provider::delete_data_for_user($list);
        $this->assertSame(0, $DB->count_records('local_docmender_request', ['userclosed' => $this->teacher->id]));
        $this->assertSame(1, $DB->count_records('local_docmender_request', ['userid' => $this->ann->id]));
    }
}
