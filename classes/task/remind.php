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

use core\message\message;
use local_docmender\local\figures;

/**
 * Tells teachers once a month how many files of their courses have barriers. Only when the site has switched it on.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remind extends \core\task\scheduled_task {
    /** @var int Courses that are named in one message. */
    private const NAMED = 10;

    #[\Override]
    public function get_name(): string {
        return get_string('taskremind', 'local_docmender');
    }

    #[\Override]
    public function execute(): void {
        if (!get_config('local_docmender', 'remind')) {
            mtrace('Reminders are switched off.');
            return;
        }
        $courses = $this->courses();
        $teachers = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id, IGNORE_MISSING);
            $users = $context ? get_enrolled_users($context, 'local/docmender:mend', 0, 'u.id', 'u.id', 0, 0, true) : [];
            foreach ($users as $user) {
                $teachers[$user->id][] = $course->id;
            }
        }
        $number = 0;
        foreach ($teachers as $userid => $ids) {
            $user = \core_user::get_user($userid);
            if ($user && !$user->deleted && !$user->suspended) {
                $this->send($user, array_intersect_key($courses, array_flip($ids)));
                $number++;
            }
        }
        mtrace($number . ' teachers reminded.');
    }

    /**
     * Visible courses that are going on and have files with barriers, the most barriers first.
     *
     * @return \stdClass[]
     */
    private function courses(): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $sql = 'SELECT co.id, co.fullname, w.checked - w.clean AS files
                  FROM {local_docmender_week} w
                  JOIN {course} co ON co.id = w.courseid
                 WHERE w.week = :week AND w.barriers > 0 AND co.visible = 1 AND co.startdate <= :start
                       AND (co.enddate = 0 OR co.enddate > :end)
              ORDER BY w.barriers DESC, co.id';
        return $DB->get_records_sql($sql, ['week' => figures::latest(), 'start' => $now, 'end' => $now]);
    }

    /**
     * Sends one message for all courses of a teacher.
     *
     * @param \stdClass $user The teacher.
     * @param \stdClass[] $courses The courses.
     */
    private function send(\stdClass $user, array $courses): void {
        $old = force_current_language($user->lang ?: \core_user::get_property_default('lang'));
        $plain = [];
        $links = [];
        $first = null;
        foreach (array_slice($courses, 0, self::NAMED) as $course) {
            $url = new \moodle_url('/local/docmender/index.php', ['id' => $course->id]);
            $first ??= $url;
            $options = ['context' => \context_course::instance($course->id), 'escape' => false];
            $details = ['course' => format_string($course->fullname, true, $options), 'files' => (int) $course->files];
            $text = get_string('remindcourse', 'local_docmender', $details);
            $plain[] = '- ' . $text . "\n  " . $url->out(false);
            $links[] = \html_writer::link($url, s($text));
        }
        $intro = get_string('message_remind', 'local_docmender');
        $message = new message();
        $message->component = 'local_docmender';
        $message->name = 'remind';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = SITEID;
        $message->notification = 1;
        $message->subject = get_string('message_remind_subject', 'local_docmender');
        $message->fullmessage = $intro . "\n\n" . implode("\n", $plain);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = \html_writer::tag('p', s($intro)) . \html_writer::alist($links);
        $message->smallmessage = $message->subject;
        $message->contexturl = $first->out(false);
        $message->contexturlname = get_string('pluginname', 'local_docmender');
        message_send($message);
        force_current_language($old);
    }
}
