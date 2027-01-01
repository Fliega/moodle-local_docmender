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

/**
 * The files of one course, with the results of their checks and the number of people who use them.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inventory {
    /** @var int Most files that are read for a course. */
    public const MAXFILES = 5000;

    /** @var int Weight of a request, more than any file has without one. */
    private const ASKED = 10000000;

    /** @var int Days of the log that count as use. */
    private const DAYS = 180;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * All files the current person may see and change, the most useful repair first.
     *
     * Barriers count most, and a file opened by three hundred people comes before one that nobody has opened.
     *
     * @return \stdClass[] Rows with id, filename, cmid, place, editable, learners, state, barriers, hurdles and so on.
     */
    public function files(): array {
        $modinfo = get_fast_modinfo($this->course);
        $contexts = $this->contexts($modinfo);
        $use = $this->learners();
        $asked = requests::numbers((int) $this->course->id);
        $files = [];
        $records = $this->records(array_keys($contexts));
        self::find_captions($records);
        foreach ($records as $record) {
            $cm = $contexts[$record->contextid];
            $record->cmid = $cm ? (int) $cm->id : 0;
            $record->place = $cm ? $cm->get_formatted_name(['escape' => false]) : '';
            $record->visible = !$cm || $cm->visible;
            $record->learners = $cm ? ($use[$cm->id] ?? 0) : 0;
            $record->checked = $record->state !== null && (int) $record->engine === checker::ENGINE
                && (int) $record->state !== checker::STARTED;
            $record->weight = $record->checked
                ? (3 * min(10, $record->barriers) + min(10, $record->hurdles)) * (1 + $record->learners) : -1;
            $record->asked = $asked[$record->pathnamehash] ?? 0;
            // Somebody who waits for a file comes before all others.
            $record->weight += $record->asked * self::ASKED;
            $files[] = $record;
        }
        usort($files, static fn(\stdClass $a, \stdClass $b): int =>
            [$b->weight, $a->filename, $a->id] <=> [$a->weight, $b->filename, $b->id]);
        return $files;
    }

    /**
     * Takes back "no captions" for a film when a file with captions and the same name lies beside it.
     *
     * @param \stdClass[] $records Rows of files.
     */
    private static function find_captions(array $records): void {
        $known = [];
        foreach ($records as $record) {
            if (preg_match('/\.(vtt|srt)$/i', $record->filename)) {
                // Languages are often added to the name, such as film.en.vtt.
                $name = preg_replace('/(\.[a-z]{2,3}(-\w+)?)?\.\w+$/i', '', $record->filename);
                $known[$record->contextid . $record->filearea . \core_text::strtolower($name)] = true;
            }
        }
        foreach ($known ? $records : [] as $record) {
            $counts = json_decode((string) $record->counts, true) ?: [];
            $name = \core_text::strtolower(pathinfo($record->filename, PATHINFO_FILENAME));
            if ($record->format === 'media' && isset($known[$record->contextid . $record->filearea . $name])) {
                $record->hurdles -= $counts['medianocaptions'] ?? 0;
                unset($counts['medianocaptions'], $counts['audionotext']);
                $record->counts = json_encode($counts);
            }
        }
    }

    /**
     * Checks files without a result for some seconds.
     *
     * @param int $seconds Time to work.
     * @return bool Whether all files are checked now.
     */
    public function check(int $seconds): bool {
        \core_php_time_limit::raise($seconds + 300);
        raise_memory_limit(MEMORY_EXTRA);
        $end = time() + $seconds;
        foreach ($this->files() as $record) {
            $file = $record->checked ? false : get_file_storage()->get_file_by_id($record->id);
            if (!$file || $file->is_external_file()) {
                continue;
            }
            if (time() >= $end) {
                return false;
            }
            try {
                checker::check($file);
            } catch (\file_exception $e) {
                debugging('File ' . $record->id . ' is missing on the disk.', DEBUG_DEVELOPER);
            }
        }
        return true;
    }

    /**
     * Contexts whose files the current person may change, with the activity of each.
     *
     * @param \course_modinfo $modinfo Activities of the course.
     * @return array Activity by id of the context, null for the course itself.
     */
    private function contexts(\course_modinfo $modinfo): array {
        $contexts = [];
        $coursecontext = \context_course::instance($this->course->id);
        if (has_capability('moodle/course:update', $coursecontext)) {
            $contexts[$coursecontext->id] = null;
        }
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress && has_capability('moodle/course:manageactivities', $cm->context)) {
                $contexts[$cm->context->id] = $cm;
            }
        }
        return $contexts;
    }

    /**
     * Files with their results.
     *
     * @param int[] $contextids Contexts to look at.
     * @return \stdClass[]
     */
    private function records(array $contextids): array {
        global $DB;
        [$where, $params] = filearea::sql('f');
        $records = [];
        // Some databases take only some thousand values in one query.
        foreach (array_chunk($contextids, 1000) as $chunk) {
            [$in, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'dcmctx');
            $sql = "SELECT f.id, f.contextid, f.contenthash, f.pathnamehash, f.component, f.filearea,
                           f.filename, f.filesize, f.timemodified,
                           c.id AS checkid, c.engine, c.state, c.reason, c.format,
                           c.barriers, c.hurdles, c.hints, c.mendable, c.counts
                      FROM {files} f
                 LEFT JOIN {local_docmender_check} c ON c.contenthash = f.contenthash
                     WHERE f.contextid $in AND f.referencefileid IS NULL AND $where
                  ORDER BY f.id";
            $left = self::MAXFILES - count($records);
            if ($left > 0) {
                $records += $DB->get_records_sql($sql, $params + $inparams, 0, $left);
            }
        }
        return $records;
    }

    /**
     * Number of different learners who opened each activity. Only a number leaves this function, never a name.
     *
     * @return int[] Number by id of the activity. Empty when the site keeps no log in its database.
     */
    private function learners(): array {
        global $DB;
        $groups = $this->groups();
        $cache = \cache::make('local_docmender', 'use');
        $key = $this->course->id . ($groups === null ? '' : '_g' . sha1(implode('_', $groups)));
        $known = $cache->get($key);
        if ($known !== false) {
            return $known;
        }
        $numbers = [];
        if (in_array('logstore_standard', explode(',', (string) get_config('tool_log', 'enabled_stores')), true)) {
            [$enrolled, $params] = get_enrolled_sql(
                \context_course::instance($this->course->id),
                '',
                0,
                true
            );
            $teachers = array_keys(get_users_by_capability(
                \context_course::instance($this->course->id),
                'moodle/course:manageactivities',
                'u.id'
            ));
            [$notin, $notparams] = $DB->get_in_or_equal($teachers ?: [0], SQL_PARAMS_NAMED, 'dcmteacher', false);
            $ingroup = '';
            if ($groups !== null) {
                // Somebody without a group sees nobody, not everybody.
                [$in, $groupparams] = $DB->get_in_or_equal($groups ?: [0], SQL_PARAMS_NAMED, 'dcmgroup');
                $ingroup = "AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = l.userid AND gm.groupid $in)";
                $params += $groupparams;
            }
            $sql = "SELECT l.contextinstanceid, COUNT(DISTINCT l.userid) AS learners
                      FROM {logstore_standard_log} l
                      JOIN ($enrolled) e ON e.id = l.userid
                     WHERE l.courseid = :dcmcourse AND l.timecreated > :dcmsince AND l.contextlevel = :dcmlevel
                           AND l.crud = 'r' AND l.anonymous = 0 AND l.userid $notin $ingroup
                  GROUP BY l.contextinstanceid";
            $params += $notparams + [
                'dcmcourse' => $this->course->id,
                'dcmsince' => time() - self::DAYS * DAYSECS,
                'dcmlevel' => CONTEXT_MODULE,
            ];
            $numbers = array_map('intval', $DB->get_records_sql_menu($sql, $params));
        }
        $cache->set($key, $numbers);
        return $numbers;
    }

    /**
     * Groups of the current person, when only their learners may be counted.
     *
     * @return int[]|null Nothing when everybody counts.
     */
    private function groups(): ?array {
        global $USER;
        $isopen = has_capability('moodle/site:accessallgroups', \context_course::instance($this->course->id));
        if ($isopen || (CLI_SCRIPT && !PHPUNIT_TEST)) {
            return null;
        }
        $modes = [(int) groups_get_course_groupmode($this->course)];
        foreach (get_fast_modinfo($this->course)->cms as $cm) {
            $modes[] = (int) $cm->effectivegroupmode;
        }
        if (!in_array(SEPARATEGROUPS, $modes, true)) {
            return null;
        }
        $groups = array_map(intval(...), array_keys(groups_get_all_groups($this->course->id, $USER->id, 0, 'g.*', false, true)));
        sort($groups);
        return $groups;
    }
}
