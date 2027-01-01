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
 * Figures of all courses, once for each week, and sums of them for a category or the whole site.
 *
 * Only numbers of files are stored, nothing about people.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class figures {
    /** @var int Weeks that are kept. */
    private const KEPT = 160;

    /** @var int Weeks in the chart. */
    private const SHOWN = 26;

    /** @var int Weeks between the two figures that are compared. */
    public const BACK = 4;

    /** @var string[] Orders of the list of courses. */
    public const ORDERS = [
        'barriers' => 'w.barriers DESC, co.fullname, co.id',
        'share' => '1.0 * w.clean / CASE WHEN w.checked = 0 THEN 1 ELSE w.checked END, w.barriers DESC, co.id',
        'name' => 'co.fullname, co.id',
    ];

    /** @var string Courses of the part of the site. */
    private string $where = 'co.id <> :dcmsite';

    /** @var array Parameters of the condition. */
    private array $params = ['dcmsite' => SITEID];

    /**
     * Figures of a part of the site, as far as a person may see its courses.
     *
     * @param \context $context The site or a category.
     */
    public function __construct(\context $context) {
        global $DB;
        if ($context instanceof \context_coursecat) {
            $path = $DB->get_field('course_categories', 'path', ['id' => $context->instanceid], MUST_EXIST);
            $this->where .= ' AND (cc.id = :dcmcategory OR ' . $DB->sql_like('cc.path', ':dcmpath') . ')';
            $this->params += ['dcmcategory' => $context->instanceid, 'dcmpath' => $DB->sql_like_escape($path) . '/%'];
        }
        if (!has_capability('moodle/course:viewhiddencourses', $context)) {
            $this->where .= ' AND co.visible = 1';
        }
    }

    /**
     * Monday of a week.
     *
     * @param int $back Weeks before the current one.
     * @return int Time stamp.
     */
    public static function week(int $back = 0): int {
        $now = (new \DateTimeImmutable('@' . \core\di::get(\core\clock::class)->time()))
            ->setTimezone(\core_date::get_server_timezone_object());
        return $now->modify('monday this week')->setTime(0, 0)->modify("-$back weeks")->getTimestamp();
    }

    /**
     * Counts the files of all courses and stores the figures of this week.
     *
     * @return int Number of courses.
     */
    public static function collect(): int {
        global $DB;
        $week = self::week();
        $known = $DB->get_records('local_docmender_week', ['week' => $week], '', 'courseid, id');
        $new = [];
        $courses = self::count();
        foreach ($courses as $courseid => $row) {
            $row->kinds = json_encode($row->kinds);
            if (isset($known[$courseid])) {
                $row->id = $known[$courseid]->id;
                $DB->update_record('local_docmender_week', $row, true);
                unset($known[$courseid]);
            } else {
                $new[] = ['courseid' => $courseid, 'week' => $week] + (array) $row;
            }
        }
        $DB->insert_records('local_docmender_week', $new);
        // Courses that have lost their last file since yesterday.
        foreach (array_chunk(array_column($known, 'id'), 1000) as $ids) {
            $DB->delete_records_list('local_docmender_week', 'id', $ids);
        }
        $DB->delete_records_select('local_docmender_week', 'week < ?', [self::week(self::KEPT)]);
        return count($courses);
    }

    /**
     * Counts the files of all courses. The rows are read one by one, a large site has a million of them.
     *
     * @return \stdClass[] Figures by id of the course.
     */
    private static function count(): array {
        global $DB;
        [$where, $params] = filearea::sql('f');
        $sql = "SELECT f.id, CASE WHEN ctx.contextlevel = :dcmlevel1 THEN ctx.instanceid ELSE cm.course END AS courseid,
                       c.state, c.barriers, c.mendable, c.counts
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel IN (:dcmlevel2, :dcmlevel3)
             LEFT JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :dcmlevel4
             LEFT JOIN {local_docmender_check} c ON c.contenthash = f.contenthash AND c.state <> :dcmstarted
                 WHERE $where AND f.referencefileid IS NULL AND (cm.id IS NULL OR cm.deletioninprogress = 0)";
        $params += [
            'dcmlevel1' => CONTEXT_COURSE,
            'dcmlevel2' => CONTEXT_COURSE,
            'dcmlevel3' => CONTEXT_MODULE,
            'dcmlevel4' => CONTEXT_MODULE,
            'dcmstarted' => checker::STARTED,
        ];
        $courses = [];
        $files = $DB->get_recordset_sql($sql, $params);
        foreach ($files as $file) {
            if (!$file->courseid || (int) $file->courseid === (int) SITEID) {
                continue;
            }
            $row = $courses[$file->courseid]
                ??= (object) ['files' => 0, 'checked' => 0, 'clean' => 0, 'barriers' => 0, 'mendable' => 0, 'kinds' => []];
            $row->files++;
            if ($file->state === null) {
                continue;
            }
            $row->checked++;
            $row->clean += (int) $file->state === checker::CHECKED && (int) $file->barriers === 0 ? 1 : 0;
            $row->barriers += (int) $file->barriers;
            $row->mendable += (int) $file->mendable > 0 ? 1 : 0;
            foreach (json_decode((string) $file->counts, true) ?: [] as $code => $number) {
                $row->kinds[$code] = ($row->kinds[$code] ?? 0) + (int) $number;
            }
        }
        $files->close();
        return $courses;
    }

    /**
     * The newest week with figures.
     *
     * @return int 0 when nothing was counted yet.
     */
    public static function latest(): int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(week) FROM {local_docmender_week}');
    }

    /**
     * Part of a query that joins figures with their courses.
     *
     * @return string
     */
    private function tables(): string {
        return 'FROM {local_docmender_week} w JOIN {course} co ON co.id = w.courseid
                JOIN {course_categories} cc ON cc.id = co.category WHERE ' . $this->where;
    }

    /**
     * Sums for each of the last weeks.
     *
     * @return \stdClass[] Rows with courses, files, checked, clean, barriers and mendable by week, the oldest first.
     */
    public function weeks(): array {
        global $DB;
        $sql = 'SELECT w.week, COUNT(w.id) AS courses, SUM(w.files) AS files, SUM(w.checked) AS checked, SUM(w.clean) AS clean,
                       SUM(w.barriers) AS barriers, SUM(w.mendable) AS mendable '
            . $this->tables() . ' AND w.week > :dcmsince GROUP BY w.week ORDER BY w.week';
        return $DB->get_records_sql($sql, $this->params + ['dcmsince' => self::latest() - self::SHOWN * WEEKSECS]);
    }

    /**
     * Number of courses that have reached a share of files without barriers.
     *
     * @param int $goal Percent.
     * @return int
     */
    public function reached(int $goal): int {
        global $DB;
        $sql = 'SELECT COUNT(w.id) ' . $this->tables()
            . ' AND w.week = :dcmweek AND w.checked > 0 AND 100 * w.clean >= :dcmgoal * w.checked';
        return $DB->count_records_sql($sql, $this->params + ['dcmweek' => self::latest(), 'dcmgoal' => $goal]);
    }

    /**
     * What is found most often.
     *
     * @param int $most Number of kinds.
     * @return array[] Number of findings and of courses by kind.
     */
    public function kinds(int $most): array {
        global $DB;
        $kinds = [];
        $sql = 'SELECT w.id, w.kinds ' . $this->tables() . ' AND w.week = :dcmweek';
        $rows = $DB->get_recordset_sql($sql, $this->params + ['dcmweek' => self::latest()]);
        foreach ($rows as $row) {
            foreach (json_decode((string) $row->kinds, true) ?: [] as $code => $number) {
                $kinds[$code]['number'] = ($kinds[$code]['number'] ?? 0) + $number;
                $kinds[$code]['courses'] = ($kinds[$code]['courses'] ?? 0) + 1;
            }
        }
        $rows->close();
        uasort($kinds, static fn(array $a, array $b): int => $b['number'] <=> $a['number']);
        return array_slice($kinds, 0, $most, true);
    }

    /**
     * Condition for a part of the name of a course.
     *
     * @param string $search The words.
     * @return array SQL and its parameters.
     */
    private static function search_sql(string $search): array {
        global $DB;
        if ($search === '') {
            return ['', []];
        }
        $value = '%' . $DB->sql_like_escape($search) . '%';
        return [
            ' AND (' . $DB->sql_like('co.fullname', ':dcmname1', false, false) . ' OR '
                . $DB->sql_like('co.shortname', ':dcmname2', false, false) . ')',
            ['dcmname1' => $value, 'dcmname2' => $value],
        ];
    }

    /**
     * Number of courses in the newest week.
     *
     * @param string $search Part of a name.
     * @return int
     */
    public function count_courses(string $search): int {
        global $DB;
        [$named, $params] = self::search_sql($search);
        $sql = 'SELECT COUNT(w.id) ' . $this->tables() . ' AND w.week = :dcmweek' . $named;
        return $DB->count_records_sql($sql, $params + $this->params + ['dcmweek' => self::latest()]);
    }

    /**
     * Courses with their newest figures.
     *
     * @param string $order One of the orders.
     * @param string $search Part of a name.
     * @param int $from First row.
     * @param int $number Number of rows, 0 for all.
     * @return \moodle_recordset Rows also have "earlier", the barriers some weeks ago, or null. The caller closes it.
     */
    public function courses(string $order, string $search, int $from = 0, int $number = 0): \moodle_recordset {
        global $DB;
        [$named, $params] = self::search_sql($search);
        $preload = \context_helper::get_preload_record_columns_sql('ctx');
        $sql = "SELECT co.id, co.fullname, co.shortname, co.visible, cc.name AS category, w.files, w.checked, w.clean, w.barriers,
                       w.mendable, old.barriers AS earlier, $preload
                  FROM {local_docmender_week} w
                  JOIN {course} co ON co.id = w.courseid
                  JOIN {course_categories} cc ON cc.id = co.category
                  JOIN {context} ctx ON ctx.instanceid = co.id AND ctx.contextlevel = :dcmlevel
             LEFT JOIN {local_docmender_week} old ON old.courseid = co.id AND old.week = :dcmold
                 WHERE {$this->where} AND w.week = :dcmweek $named
              ORDER BY " . (self::ORDERS[$order] ?? self::ORDERS['barriers']);
        $week = self::latest();
        $params += $this->params + [
            'dcmlevel' => CONTEXT_COURSE,
            'dcmweek' => $week,
            'dcmold' => self::before($week),
        ];
        return $DB->get_recordset_sql($sql, $params, $from, $number);
    }

    /**
     * The Monday some weeks before another one. Days are counted, because a week with a change of the clock is not 168 hours long.
     *
     * @param int $week A Monday.
     * @return int
     */
    public static function before(int $week): int {
        return (new \DateTimeImmutable('@' . $week))->setTimezone(\core_date::get_server_timezone_object())
            ->modify('-' . self::BACK . ' weeks')->getTimestamp();
    }

    /**
     * Share of files without barriers.
     *
     * @param \stdClass $row Row with checked and clean.
     * @return int|null Percent, rounded down so that 100 means all of them. Null when nothing was checked.
     */
    public static function share(\stdClass $row): ?int {
        return (int) $row->checked > 0 ? intdiv(100 * (int) $row->clean, (int) $row->checked) : null;
    }

    /**
     * The share each course should reach.
     *
     * @return int Percent, 0 for no goal.
     */
    public static function goal(): int {
        $goal = get_config('local_docmender', 'goal');
        return $goal === false ? 80 : max(0, min(100, (int) $goal));
    }
}
