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

namespace local_docmender\task;

use core\cron;
use core\message\message;
use local_docmender\local\replacer;
use local_docmender\local\requests;

/**
 * Tells teachers about a new request, and learners what has become of theirs.
 *
 * Everything is read again when the task runs: a request may be closed by then, and a person may have left the course.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tell extends \core\task\adhoc_task {
    /** @var int Teachers who get a message for one request. */
    private const MAXTEACHERS = 20;

    /**
     * Plans the messages.
     *
     * @param int[] $ids Numbers of requests.
     */
    public static function queue(array $ids): void {
        $task = new self();
        $task->set_component('local_docmender');
        $task->set_custom_data(['ids' => $ids]);
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        try {
            foreach ($DB->get_records_list('local_docmender_request', 'id', $this->get_custom_data()->ids, 'id') as $request) {
                $course = $DB->get_record('course', ['id' => $request->courseid]);
                if (!$course) {
                    continue;
                }
                match ((int) $request->state) {
                    requests::OPEN => $this->tell_teachers($request, $course),
                    requests::CHANGED, requests::ANSWERED => $this->tell_learner($request, $course),
                    default => null,
                };
            }
        } finally {
            cron::setup_user();
        }
    }

    /**
     * Tells the teachers who can change the file. The name of the learner is not in the message.
     *
     * @param \stdClass $request Row of the request.
     * @param \stdClass $course The course.
     */
    private function tell_teachers(\stdClass $request, \stdClass $course): void {
        $context = \context_course::instance($course->id);
        $teachers = get_enrolled_users($context, 'local/docmender:mend', 0, 'u.*', 'u.id', 0, 0, true);
        $number = 0;
        foreach ($teachers as $teacher) {
            cron::setup_user($teacher, $course);
            if ((int) $teacher->id === (int) $request->userid || !replacer::may_see($request)) {
                continue;
            }
            $url = new \moodle_url('/local/docmender/requests.php', ['id' => $course->id]);
            $reason = get_string('reason_' . $request->reason, 'local_docmender');
            $this->send('request', $teacher, $request, $course, $url, 'message_request', $reason);
            if (++$number >= self::MAXTEACHERS) {
                break;
            }
        }
    }

    /**
     * Tells the learner that something has happened.
     *
     * @param \stdClass $request Row of the request.
     * @param \stdClass $course The course.
     */
    private function tell_learner(\stdClass $request, \stdClass $course): void {
        $learner = \core_user::get_user($request->userid);
        if (!$learner || $learner->deleted || $learner->suspended || !can_access_course($course, $learner, '', true)) {
            return;
        }
        cron::setup_user($learner, $course);
        $url = new \moodle_url('/local/docmender/ask.php', ['id' => $course->id]);
        $isanswer = (int) $request->state === requests::ANSWERED;
        $text = $isanswer ? 'message_answered' : 'message_changed';
        $this->send('answer', $learner, $request, $course, $url, $text, (string) $request->answer);
    }

    /**
     * Sends one message.
     *
     * @param string $name Kind of message.
     * @param \stdClass $user Who gets it.
     * @param \stdClass $request Row of the request.
     * @param \stdClass $course The course.
     * @param \moodle_url $url Page to open.
     * @param string $text Key of the text.
     * @param string $words Reason or answer.
     */
    private function send(
        string $name,
        \stdClass $user,
        \stdClass $request,
        \stdClass $course,
        \moodle_url $url,
        string $text,
        string $words
    ): void {
        $options = ['context' => \context_course::instance($course->id), 'escape' => false];
        $details = (object) [
            'file' => $request->filename,
            'course' => format_string($course->fullname, true, $options),
            'words' => $words,
        ];
        $message = new message();
        $message->component = 'local_docmender';
        $message->name = $name;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        // Moodle notes each message in the log of the site. For a request without a name, the course is left out there.
        $message->courseid = $request->named || $name === 'request' ? $course->id : SITEID;
        $message->notification = 1;
        $message->subject = get_string($text . '_subject', 'local_docmender', $details);
        $message->fullmessage = get_string($text, 'local_docmender', $details);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '<p>' . nl2br(s($message->fullmessage)) . '</p>'
            . \html_writer::link($url, get_string('message_open', 'local_docmender'));
        $message->smallmessage = $message->subject;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('message_open', 'local_docmender');
        message_send($message);
    }
}
