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

use local_docmender\event\request_created;
use local_docmender\task\tell;

/**
 * Learners who ask for a better version of a file.
 *
 * Nobody has to say why they need it. Teachers see the file and the trouble, and a name only when the learner wants it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class requests {
    /** @var int Waiting for a teacher. */
    public const OPEN = 0;

    /** @var int The file was changed or removed since. */
    public const CHANGED = 1;

    /** @var int A teacher has answered. */
    public const ANSWERED = 2;

    /** @var int The learner has taken it back. */
    public const WITHDRAWN = 3;

    /** @var string[] What can be wrong with a file. */
    public const REASONS = ['reader', 'picture', 'scan', 'phone', 'format', 'captions', 'other'];

    /** @var int Letters of a message or an answer. */
    public const MAXTEXT = 1000;

    /** @var int Open requests of one person in a course. */
    public const MAXOPEN = 10;

    /** @var int Requests of one person in a course within a day, also those taken back. */
    private const MAXDAY = 20;

    /** @var string[] Places with files that learners see as soon as they see the activity: file area by component. */
    private const PLACES = [
        'mod_resource' => 'content',
        'mod_folder' => 'content',
        'mod_page' => 'content',
        'mod_label' => 'intro',
    ];

    /** @var int Rows that are read at once. */
    private const PORTION = 500;

    /**
     * Files the current person can open, by activity.
     *
     * @param \stdClass $course The course.
     * @param int $cmid Only this activity, 0 for all.
     * @return array[] Names of files by id, grouped by the number of the activity.
     */
    public static function files(\stdClass $course, int $cmid = 0): array {
        global $DB;
        $contexts = [];
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            if (isset(self::PLACES['mod_' . $cm->modname]) && self::can_see($cm) && (!$cmid || (int) $cm->id === $cmid)) {
                $contexts[$cm->context->id] = (int) $cm->id;
            }
        }
        [$where, $params] = filearea::sql('f');
        $files = [];
        foreach (array_chunk(array_keys($contexts), 1000) as $chunk) {
            [$in, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'dcmctx');
            $sql = "SELECT f.id, f.contextid, f.component, f.filearea, f.filename
                      FROM {files} f
                     WHERE f.contextid $in AND f.referencefileid IS NULL AND $where
                  ORDER BY f.filename, f.id";
            foreach ($DB->get_records_sql($sql, $params + $inparams, 0, inventory::MAXFILES) as $file) {
                if ((self::PLACES[$file->component] ?? '') === $file->filearea) {
                    $files[$contexts[$file->contextid]][(int) $file->id] = $file->filename;
                }
            }
        }
        return $files;
    }

    /**
     * Whether the current person can open an activity.
     *
     * @param \cm_info $cm The activity.
     * @return bool
     */
    private static function can_see(\cm_info $cm): bool {
        return $cm->uservisible && !$cm->deletioninprogress && has_capability('mod/' . $cm->modname . ':view', $cm->context);
    }

    /**
     * Files behind a name, in the order of the course.
     *
     * @param \stdClass $course The course.
     * @param int $cmid Only this activity, 0 for all.
     * @return array[] Names of files by id, grouped by the name of the activity. Nothing is escaped.
     */
    public static function choices(\stdClass $course, int $cmid = 0): array {
        $modinfo = get_fast_modinfo($course);
        $choices = [];
        foreach (self::files($course, $cmid) as $id => $files) {
            $name = $modinfo->get_cm($id)->get_formatted_name(['escape' => false]);
            $choices[$name] = ($choices[$name] ?? []) + $files;
        }
        return $choices;
    }

    /**
     * Writes down a request of the current person.
     *
     * @param \stdClass $course The course.
     * @param int $fileid The file.
     * @param string $reason One of the reasons.
     * @param string $message Own words.
     * @param bool $named Whether teachers may see the name.
     * @return int Number of the request.
     * @throws refused_exception
     */
    public static function add(\stdClass $course, int $fileid, string $reason, string $message, bool $named): int {
        global $DB, $USER;
        $context = \context_course::instance($course->id);
        require_capability('local/docmender:request', $context);
        if (!in_array($reason, self::REASONS, true)) {
            throw new \invalid_parameter_exception('Unknown reason');
        }
        $known = array_replace([], ...array_values(self::files($course)));
        $file = isset($known[$fileid]) ? get_file_storage()->get_file_by_id($fileid) : false;
        if (!$file) {
            throw new refused_exception('gone');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_docmender')->get_lock('request' . $USER->id, 10);
        if (!$lock) {
            throw new refused_exception('busy');
        }
        try {
            $mine = ['courseid' => $course->id, 'userid' => $USER->id];
            $open = $mine + ['state' => self::OPEN];
            if ($DB->record_exists('local_docmender_request', $open + ['pathnamehash' => $file->get_pathnamehash()])) {
                throw new refused_exception('asked');
            }
            $today = 'courseid = :courseid AND userid = :userid AND timecreated > :since';
            $number = $DB->count_records_select('local_docmender_request', $today, $mine + ['since' => time() - DAYSECS]);
            if ($number >= self::MAXDAY || $DB->count_records('local_docmender_request', $open) >= self::MAXOPEN) {
                throw new refused_exception('toomany');
            }
            $conditions = ['pathnamehash' => $file->get_pathnamehash(), 'state' => self::OPEN];
            $isfirst = !$DB->record_exists('local_docmender_request', $conditions);
            $request = (object) ($mine + $conditions + [
                'contextid' => $file->get_contextid(),
                'filename' => $file->get_filename(),
                'contenthash' => $file->get_contenthash(),
                'reason' => $reason,
                'message' => \core_text::substr(trim($message), 0, self::MAXTEXT),
                'named' => $named ? 1 : 0,
                'timecreated' => time(),
            ]);
            $request->id = $DB->insert_record('local_docmender_request', $request);
        } finally {
            $lock->release();
        }
        // A request without a name leaves no trace in the log: managers can read names and addresses there.
        if ($named) {
            request_created::create([
                'objectid' => $request->id,
                'context' => \context::instance_by_id($request->contextid),
                'courseid' => $course->id,
            ])->trigger();
        }
        if ($isfirst) {
            // Thirty learners who ask for the same file are one message.
            tell::queue([(int) $request->id]);
        }
        return (int) $request->id;
    }

    /**
     * Requests of the current person in a course, the newest first.
     *
     * @param int $courseid The course.
     * @return \stdClass[]
     */
    public static function mine(int $courseid): array {
        global $DB, $USER;
        $conditions = ['courseid' => $courseid, 'userid' => $USER->id];
        return $DB->get_records('local_docmender_request', $conditions, 'id DESC', '*', 0, 50);
    }

    /**
     * Takes a request of the current person back.
     *
     * @param int $courseid The course.
     * @param int $id Number of the request.
     */
    public static function withdraw(int $courseid, int $id): void {
        global $DB, $USER;
        $conditions = ['id' => $id, 'courseid' => $courseid, 'userid' => $USER->id, 'state' => self::OPEN];
        $request = $DB->get_record('local_docmender_request', $conditions);
        if ($request) {
            self::close([$request], self::WITHDRAWN);
        }
    }

    /**
     * Open requests the current person can do something about, by place of the file.
     *
     * @param int $courseid The course.
     * @return array[] Rows by pathnamehash, the file with most requests first.
     */
    public static function open(int $courseid): array {
        global $DB;
        $conditions = ['courseid' => $courseid, 'state' => self::OPEN];
        $groups = [];
        $allowed = [];
        foreach ($DB->get_records('local_docmender_request', $conditions, 'id', '*', 0, self::PORTION) as $request) {
            if ($allowed[$request->contextid] ??= replacer::may_see($request)) {
                $groups[$request->pathnamehash][] = $request;
            }
        }
        uasort($groups, static fn(array $a, array $b): int => count($b) <=> count($a));
        return $groups;
    }

    /**
     * Number of open requests for each file of a course.
     *
     * @param int $courseid The course.
     * @return int[] By pathnamehash.
     */
    public static function numbers(int $courseid): array {
        global $DB;
        $sql = "SELECT pathnamehash, COUNT(1) AS number
                  FROM {local_docmender_request}
                 WHERE courseid = :courseid AND state = :state
              GROUP BY pathnamehash";
        $numbers = $DB->get_records_sql_menu($sql, ['courseid' => $courseid, 'state' => self::OPEN]);
        return array_map('intval', $numbers);
    }

    /**
     * Name of the person who asked, if the current person may know it.
     *
     * @param \stdClass $request Row of the request.
     * @return string Empty when the learner did not want it, or is in a group the current person does not see.
     */
    public static function asker(\stdClass $request): string {
        $context = \context::instance_by_id($request->contextid, IGNORE_MISSING);
        $user = $request->named && $context ? \core_user::get_user($request->userid) : false;
        if (!$user || $user->deleted) {
            return '';
        }
        $modinfo = get_fast_modinfo($request->courseid);
        $cm = $context->contextlevel == CONTEXT_MODULE ? $modinfo->cms[$context->instanceid] ?? null : null;
        $course = $modinfo->get_course();
        // Files have no groups of their own in Moodle, so the setting of the course counts as well.
        $isvisible = $cm && groups_user_groups_visible($course, $user->id, $cm) && groups_user_groups_visible($course, $user->id);
        return $isvisible ? fullname($user) : '';
    }

    /**
     * Answers all open requests for a file.
     *
     * @param int $courseid The course.
     * @param string $pathnamehash Place of the file.
     * @param string $answer Words for the learners.
     * @return int Number of learners who get the answer.
     */
    public static function answer(int $courseid, string $pathnamehash, string $answer): int {
        $requests = self::open($courseid)[$pathnamehash] ?? [];
        $answer = \core_text::substr(trim($answer), 0, self::MAXTEXT);
        if (!$requests || $answer === '') {
            return 0;
        }
        self::close($requests, self::ANSWERED, $answer);
        return count($requests);
    }

    /**
     * Closes requests whose file is not the same any more, whatever the way it was changed.
     *
     * @param int $courseid The course, 0 for all.
     * @return int Number of closed requests.
     */
    public static function follow(int $courseid = 0): int {
        global $DB;
        $sql = "SELECT r.*
                  FROM {local_docmender_request} r
             LEFT JOIN {files} f ON f.pathnamehash = r.pathnamehash
                 WHERE r.state = :state AND (f.id IS NULL OR f.contenthash <> r.contenthash)";
        $params = ['state' => self::OPEN];
        if ($courseid) {
            $sql .= ' AND r.courseid = :courseid';
            $params['courseid'] = $courseid;
        }
        $requests = $DB->get_records_sql($sql . ' ORDER BY r.id', $params, 0, 10 * self::PORTION);
        self::close($requests, self::CHANGED);
        return count($requests);
    }

    /**
     * Opens requests again when the original of a file is back.
     *
     * @param \stdClass $change Row of the change that was taken back.
     */
    public static function reopen(\stdClass $change): void {
        global $DB;
        $select = 'pathnamehash = :place AND contenthash = :content AND state = :state AND timeclosed >= :since';
        $params = ['place' => $change->pathnamehash, 'content' => $change->oldhash, 'state' => self::CHANGED,
            'since' => $change->timecreated];
        $DB->set_field_select('local_docmender_request', 'state', self::OPEN, $select, $params);
    }

    /**
     * Closes requests and tells the learners.
     *
     * @param \stdClass[] $requests Rows.
     * @param int $state The new state.
     * @param string|null $answer Words for the learners.
     */
    private static function close(array $requests, int $state, ?string $answer = null): void {
        global $DB, $USER;
        foreach (array_chunk(array_map('intval', array_column($requests, 'id')), 100) as $ids) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $sql = "UPDATE {local_docmender_request}
                       SET state = :newstate, answer = :answer, timeclosed = :now, userclosed = :person
                     WHERE state = :oldstate AND id $in";
            $params += ['newstate' => $state, 'answer' => $answer, 'now' => time(), 'oldstate' => self::OPEN,
                'person' => $state === self::ANSWERED ? $USER->id : 0];
            $DB->execute($sql, $params);
            if ($state !== self::WITHDRAWN) {
                tell::queue($ids);
            }
        }
    }

    /**
     * Deletes requests that were closed a year ago, and those nobody has answered for two years.
     */
    public static function clean(): void {
        global $DB;
        $select = '(state <> :open AND timeclosed < :before) OR timecreated < :created';
        $params = ['open' => self::OPEN, 'before' => time() - YEARSECS, 'created' => time() - 2 * YEARSECS];
        $DB->delete_records_select('local_docmender_request', $select, $params);
    }
}
