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
 * Where a file is used in a course, and whether the current person may change it there.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class place {
    /** @var bool[]|null Courses that are refreshed at the end, by id. Nothing when each change counts at once. */
    private static ?array $waiting = null;

    /**
     * Constructor.
     *
     * @param \stored_file $file The file.
     * @param \context $context Context of the course or activity.
     * @param \stdClass $course The course.
     * @param \cm_info|null $cm The activity, or nothing when the file belongs to the course itself.
     */
    private function __construct(
        /** @var \stored_file The file. */
        public readonly \stored_file $file,
        /** @var \context Context of the course or activity. */
        public readonly \context $context,
        /** @var \stdClass The course. */
        public readonly \stdClass $course,
        /** @var \cm_info|null The activity. */
        public readonly ?\cm_info $cm
    ) {
    }

    /**
     * Finds the place of a file.
     *
     * @param \stored_file|bool|null $file The file.
     * @return self|null Nothing for files that are not teaching material of a course.
     */
    public static function of(\stored_file|bool|null $file): ?self {
        global $DB;
        if (!$file || !filearea::covers($file) || $file->is_external_file()) {
            return null;
        }
        $context = \context::instance_by_id($file->get_contextid(), IGNORE_MISSING);
        $coursecontext = $context ? $context->get_course_context(false) : null;
        $course = $coursecontext ? $DB->get_record('course', ['id' => $coursecontext->instanceid]) : null;
        if (!$course) {
            return null;
        }
        $cm = null;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $cm = get_fast_modinfo($course)->cms[$context->instanceid] ?? null;
            if (!$cm || $cm->deletioninprogress) {
                return null;
            }
        } else if ($context->contextlevel != CONTEXT_COURSE) {
            return null;
        }
        return new self($file, $context, $course, $cm);
    }

    /**
     * Whether the current person may change files here. It is the right that Moodle asks for to upload a file here.
     *
     * @return bool
     */
    public function may_edit(): bool {
        $context = \context_course::instance($this->course->id);
        // Somebody whose enrolment is suspended keeps the role, but has no business in the course. An open door for guests
        // does not change that.
        $isactive = is_viewing($context) || is_enrolled($context, null, '', true);
        if (
            !$isactive || !can_access_course($this->course, null, '', true)
            || !has_capability('local/docmender:mend', $context)
        ) {
            return false;
        }
        if ($this->cm) {
            return $this->cm->uservisible && has_capability('moodle/course:manageactivities', $this->context);
        }
        return has_capability('moodle/course:update', $this->context);
    }

    /**
     * Name of the place, not escaped.
     *
     * @return string
     */
    public function name(): string {
        return $this->cm ? $this->cm->get_formatted_name(['escape' => false]) : get_string('courseitself', 'local_docmender');
    }

    /**
     * Other places with exactly the same file that the current person may change as well.
     *
     * @return self[] By id of the file.
     */
    public function copies(): array {
        global $DB;
        [$where, $params] = filearea::sql('f');
        $sql = "SELECT f.id FROM {files} f WHERE f.contenthash = :dcmhash AND f.id <> :dcmself AND $where ORDER BY f.id";
        $params += ['dcmhash' => $this->file->get_contenthash(), 'dcmself' => $this->file->get_id()];
        $copies = [];
        foreach (array_keys($DB->get_records_sql($sql, $params, 0, 200)) as $id) {
            $place = self::of(get_file_storage()->get_file_by_id($id));
            if ($place && $place->may_edit()) {
                $copies[(int) $id] = $place;
            }
        }
        return $copies;
    }

    /**
     * Tells Moodle that the content has changed: a new number in the address makes browsers load the file again.
     */
    public function refresh(): void {
        global $DB;
        if ($this->cm) {
            $columns = $DB->get_columns($this->cm->modname);
            if (isset($columns['revision'])) {
                $table = '{' . $this->cm->modname . '}';
                $DB->execute("UPDATE $table SET revision = revision + 1 WHERE id = ?", [$this->cm->instance]);
            }
            if (isset($columns['timemodified'])) {
                $DB->set_field($this->cm->modname, 'timemodified', time(), ['id' => $this->cm->instance]);
            }
            \course_modinfo::purge_course_module_cache((int) $this->course->id, (int) $this->cm->id);
        }
        if (self::$waiting === null) {
            rebuild_course_cache((int) $this->course->id, true);
        } else {
            self::$waiting[(int) $this->course->id] = true;
        }
    }

    /**
     * Does something with many files and tells Moodle about all of them at the end.
     *
     * Moodle reads the whole course again after each change. For a thousand files in one course that would be a million activities.
     *
     * @param callable $action What to do.
     * @return mixed The result of the action.
     */
    public static function together(callable $action): mixed {
        self::$waiting = [];
        try {
            return $action();
        } finally {
            $courses = array_keys(self::$waiting);
            self::$waiting = null;
            foreach ($courses as $courseid) {
                rebuild_course_cache($courseid, true);
            }
        }
    }
}
