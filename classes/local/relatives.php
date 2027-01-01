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
 * Finds files that belong together: the document a PDF was made from, and older versions of the same file.
 *
 * Only files the current person may change are named.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class relatives {
    /** @var string[] Endings of documents a PDF is made from. */
    private const SOURCES = ['docx', 'docm', 'pptx', 'pptm', 'ppsx', 'odt', 'odp', 'doc', 'ppt'];

    /** @var int Files that are compared. */
    private const MAXFILES = 5000;

    /** @var int Files that are named. */
    private const SHOWN = 3;

    /** @var int Courses of the person that are searched. */
    private const MAXCOURSES = 200;

    /**
     * Constructor.
     *
     * @param \stored_file $file The file.
     * @param int $courseid The course.
     */
    public function __construct(
        /** @var \stored_file The file. */
        private readonly \stored_file $file,
        /** @var int The course. */
        private readonly int $courseid
    ) {
    }

    /**
     * The part of a name that stays the same from version to version.
     *
     * "Lecture 3_final (2).pdf" and "Lecture 3 v2.docx" both give "lecture3".
     *
     * @param string $name Name of a file.
     * @return string Empty when too little is left to compare.
     */
    public static function stem(string $name): string {
        $name = \core_text::strtolower(pathinfo($name, PATHINFO_FILENAME));
        $name = preg_replace([
            // Marks of copies, such as "(1)", "(mended)" and "copy of".
            '/\(\s*(\d+|mended|copy|kopie|copie|copia)\s*\)/u',
            '/^(copy of|kopie von|copie de|copia de)\b/u',
            // Dates with a year at one end.
            '/(?<!\d)(\d{4}[-_.]\d{1,2}[-_.]\d{1,2}|\d{1,2}[-_.]\d{1,2}[-_.]\d{4})(?!\d)/',
            '/(?<![\p{L}\d])(v|version|rev)[ ._-]?\d+([._]\d+)*(?![\p{L}\d])/u',
            '/(?<!\p{L})(final|draft|entwurf|endfassung|neu|new|old|alt|corrected|korrigiert|copy|kopie)(?!\p{L})/u',
            '/[^\p{L}\p{M}\p{N}]+/u',
        ], '', str_replace('_', ' ', $name));
        // Names such as "1" or "ab" would fit half of a course.
        return mb_strwidth((string) $name) >= 4 ? (string) $name : '';
    }

    /**
     * Documents this PDF was probably made from, the most certain first.
     *
     * @return \stdClass[] Each with place, sure (the title or the number of pages fits as well) and course (another one or not).
     */
    public function sources(): array {
        global $DB;
        $own = $DB->get_record('local_docmender_check', ['contenthash' => $this->file->get_contenthash()], 'doctitle, length');
        $title = trim((string) ($own->doctitle ?? ''));
        $stem = self::stem($this->file->get_filename());
        $found = [];
        foreach ($this->candidates($this->courses(), self::SOURCES) as $row) {
            $sametitle = mb_strlen($title) > 5 && $title === trim((string) $row->doctitle);
            $samename = $stem !== '' && $stem === self::stem($row->filename);
            $samelength = $own && $own->length > 1 && (int) $own->length === (int) $row->length;
            if ($sametitle || $samename) {
                $points = 2 * (int) $samename + 2 * (int) $sametitle + (int) $samelength;
                $found[] = ['id' => (int) $row->id, 'points' => $points, 'time' => (int) $row->timemodified];
            }
        }
        usort($found, static function (array $a, array $b): int {
            return [$b['points'], $b['time'], $b['id']] <=> [$a['points'], $a['time'], $a['id']];
        });
        $sources = [];
        foreach ($found as $one) {
            $place = place::of(get_file_storage()->get_file_by_id($one['id']));
            if ($place && $place->may_edit()) {
                $sources[] = (object) [
                    'place' => $place,
                    'sure' => $one['points'] > 2,
                    'elsewhere' => (int) $place->course->id !== $this->courseid,
                ];
            }
            if (count($sources) >= self::SHOWN) {
                break;
            }
        }
        return $sources;
    }

    /**
     * Newer files in the same course that look like another version of this one.
     *
     * @return place[]
     */
    public function newer(): array {
        $stem = self::stem($this->file->get_filename());
        $ending = strtolower(pathinfo($this->file->get_filename(), PATHINFO_EXTENSION));
        $places = [];
        foreach ($stem === '' ? [] : $this->candidates([$this->courseid], [$ending]) as $row) {
            $isnewer = $row->timemodified > $this->file->get_timemodified() && $row->contenthash !== $this->file->get_contenthash();
            if ($isnewer && self::stem($row->filename) === $stem) {
                $place = place::of(get_file_storage()->get_file_by_id($row->id));
                if ($place && $place->may_edit()) {
                    $places[] = $place;
                }
            }
            if (count($places) >= self::SHOWN) {
                break;
            }
        }
        return $places;
    }

    /**
     * Courses in which the person works, this one first.
     *
     * @return int[]
     */
    private function courses(): array {
        $courses = array_keys(enrol_get_my_courses('id', 'id DESC', self::MAXCOURSES));
        return array_values(array_unique([$this->courseid, ...array_map(intval(...), $courses)]));
    }

    /**
     * Files with one of some endings. The rights are not checked yet.
     *
     * @param int[] $courses Ids of courses.
     * @param string[] $endings The endings.
     * @return \stdClass[]
     */
    private function candidates(array $courses, array $endings): array {
        global $DB;
        [$where, $params] = filearea::sql('f');
        [$incourse, $courseparams] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'dcmcourse');
        [$inmodule, $moduleparams] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'dcmmodule');
        $names = [];
        foreach ($endings as $number => $ending) {
            $names[] = $DB->sql_like('f.filename', ':dcmending' . $number, false);
            $params['dcmending' . $number] = '%.' . $DB->sql_like_escape($ending);
        }
        $sql = "SELECT f.id, f.filename, f.contenthash, f.timemodified, c.doctitle, c.length
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid
             LEFT JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :dcmlevel1
             LEFT JOIN {local_docmender_check} c ON c.contenthash = f.contenthash
                 WHERE ((ctx.contextlevel = :dcmlevel2 AND ctx.instanceid $incourse) OR cm.course $inmodule)
                       AND f.referencefileid IS NULL AND f.id <> :dcmself AND (" . implode(' OR ', $names) . ") AND $where
              ORDER BY f.timemodified DESC, f.id DESC";
        $params += $courseparams + $moduleparams
            + ['dcmlevel1' => CONTEXT_MODULE, 'dcmlevel2' => CONTEXT_COURSE, 'dcmself' => $this->file->get_id()];
        return $DB->get_records_sql($sql, $params, 0, self::MAXFILES);
    }
}
