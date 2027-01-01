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

namespace local_docmender\output;

use core\chart_bar;
use core\chart_series;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_docmender\local\figures;

/**
 * How accessible the files of a category or of the whole site are, and where help is needed most.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview implements renderable, templatable {
    /** @var int Courses on one page. */
    private const PERPAGE = 50;

    /** @var int Kinds of findings that are listed. */
    private const KINDS = 8;

    /**
     * Constructor.
     *
     * @param \context $context The site or a category.
     * @param figures $figures Figures of it.
     * @param \moodle_url $url Address of the page.
     * @param string $order Order of the courses.
     * @param string $search Part of the name of a course.
     * @param int $page Number of the page, from 0.
     */
    public function __construct(
        /** @var \context The site or a category. */
        private readonly \context $context,
        /** @var figures Figures of it. */
        private readonly figures $figures,
        /** @var \moodle_url Address of the page. */
        private readonly \moodle_url $url,
        /** @var string Order of the courses. */
        private readonly string $order,
        /** @var string Part of a name. */
        private readonly string $search,
        /** @var int Number of the page. */
        private readonly int $page
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $weeks = $this->figures->weeks();
        $latest = figures::latest();
        $now = $weeks[$latest] ?? null;
        $data = ['hasfigures' => (bool) $now, 'categories' => $this->categories()];
        if (!$now) {
            return $data;
        }
        $number = $this->figures->count_courses($this->search);
        $filtered = new \moodle_url($this->url, ['order' => $this->order, 'search' => $this->search]);
        $rows = $this->rows();
        $orders = [];
        foreach (array_keys(figures::ORDERS) as $name) {
            $text = get_string('order_' . $name, 'local_docmender');
            $orders[] = ['value' => $name, 'name' => $text, 'selected' => $name === $this->order];
        }
        return $data + [
            'summary' => $this->summary($now, $weeks[figures::before($latest)] ?? null),
            'goal' => $this->goal($now),
            'chart' => count($weeks) > 1 ? $output->render_chart($this->chart($weeks), true) : '',
            'kinds' => $this->kinds(),
            'action' => $this->url->out_omit_querystring(),
            'category' => $this->context instanceof \context_coursecat ? $this->context->instanceid : 0,
            'orders' => $orders,
            'search' => $this->search,
            'hasrows' => (bool) $rows,
            'rows' => $rows,
            'paging' => $output->paging_bar($number, $this->page, self::PERPAGE, $filtered),
            'download' => $output->download_dataformat_selector(
                get_string('downloadfigures', 'local_docmender'),
                $this->url->out_omit_querystring(),
                'dataformat',
                $filtered->params()
            ),
            'updated' => get_string('updated', 'local_docmender', userdate($latest, get_string('strftimedate', 'langconfig'))),
        ];
    }

    /**
     * The state in one or two sentences.
     *
     * @param \stdClass $now Sums of this week.
     * @param \stdClass|null $before Sums some weeks ago.
     * @return string
     */
    private function summary(\stdClass $now, ?\stdClass $before): string {
        $share = figures::share($now);
        if ($share === null) {
            return get_string('overviewwaiting', 'local_docmender', self::numbers($now));
        }
        $text = get_string('overviewsummary', 'local_docmender', self::numbers($now) + ['share' => $share]);
        $old = $before ? figures::share($before) : null;
        return $old === null ? $text : $text . ' ' . get_string('overviewbefore', 'local_docmender', $old);
    }

    /**
     * Numbers in the writing of the language.
     *
     * @param \stdClass $row Sums.
     * @return string[]
     */
    private static function numbers(\stdClass $row): array {
        $numbers = [];
        foreach (['courses', 'files', 'checked', 'clean', 'mendable'] as $name) {
            $numbers[$name] = format_float($row->$name, 0);
        }
        return $numbers;
    }

    /**
     * How many courses have reached the goal.
     *
     * @param \stdClass $now Sums of this week.
     * @return string Empty without a goal.
     */
    private function goal(\stdClass $now): string {
        $goal = figures::goal();
        if ($goal === 0) {
            return '';
        }
        $details = ['goal' => $goal, 'reached' => $this->figures->reached($goal), 'courses' => (int) $now->courses];
        return get_string('overviewgoal', 'local_docmender', $details);
    }

    /**
     * Share of files without barriers over time. Bars start at zero, a line of Moodle would not, and would look too steep.
     *
     * @param \stdClass[] $weeks Sums by week.
     * @return chart_bar
     */
    private function chart(array $weeks): chart_bar {
        $shares = array_map(figures::share(...), array_values($weeks));
        $format = get_string('strftimedatefullshort', 'langconfig');
        $chart = new chart_bar();
        $chart->add_series(new chart_series(get_string('chartshare', 'local_docmender'), $shares));
        if (figures::goal() > 0) {
            $goals = array_fill(0, count($shares), figures::goal());
            $line = new chart_series(get_string('goal', 'local_docmender'), $goals);
            $line->set_type(chart_series::TYPE_LINE);
            $chart->add_series($line);
        }
        $chart->set_labels(array_map(static fn(int $week): string => userdate($week, $format), array_keys($weeks)));
        return $chart;
    }

    /**
     * What is missing most often.
     *
     * @return array[]
     */
    private function kinds(): array {
        $kinds = [];
        foreach ($this->figures->kinds(self::KINDS) as $code => $numbers) {
            if (get_string_manager()->string_exists('finding_' . $code, 'local_docmender')) {
                $kinds[] = [
                    'name' => get_string('finding_' . $code, 'local_docmender'),
                    'number' => format_float($numbers['number'], 0),
                    'courses' => format_float($numbers['courses'], 0),
                ];
            }
        }
        return $kinds;
    }

    /**
     * The courses of one page.
     *
     * @return array[]
     */
    private function rows(): array {
        $rows = [];
        $courses = $this->figures->courses($this->order, $this->search, $this->page * self::PERPAGE, self::PERPAGE);
        foreach ($courses as $course) {
            \context_helper::preload_from_record($course);
            $context = \context_course::instance($course->id);
            $share = figures::share($course);
            $change = $course->earlier === null ? 0 : (int) $course->barriers - (int) $course->earlier;
            $url = new \moodle_url('/local/docmender/index.php', ['id' => $course->id]);
            $mayopen = has_capability('local/docmender:mend', $context)
                && (is_enrolled($context) || has_capability('moodle/course:view', $context));
            $rows[] = [
                'name' => format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
                'category' => format_string($course->category, true, ['context' => $context, 'escape' => false]),
                'url' => $mayopen ? $url->out(false) : '',
                'hidden' => !$course->visible,
                'files' => format_float($course->files, 0),
                'share' => $share === null ? '' : get_string('percents', 'core', $share),
                'isreached' => $share !== null && figures::goal() > 0 && $share >= figures::goal(),
                'barriers' => format_float($course->barriers, 0),
                'change' => $change === 0 ? '' : ($change < 0 ? '−' : '+') . abs($change),
                'changetext' => $change === 0 ? '' : get_string($change < 0 ? 'fewer' : 'more', 'local_docmender', abs($change)),
            ];
        }
        $courses->close();
        return $rows;
    }

    /**
     * Links to the categories below this one.
     *
     * @return array[]
     */
    private function categories(): array {
        $parent = $this->context instanceof \context_coursecat ? $this->context->instanceid : 0;
        $links = [];
        foreach (\core_course_category::get($parent, IGNORE_MISSING)?->get_children() ?? [] as $category) {
            if (has_capability('local/docmender:viewoverview', $category->get_context())) {
                $url = new \moodle_url('/local/docmender/overview.php', ['category' => $category->id]);
                $links[] = ['name' => $category->get_formatted_name(['escape' => false]), 'url' => $url->out(false)];
            }
        }
        return $links;
    }

    /**
     * Offers the figures of all courses as a file.
     *
     * @param figures $figures The figures.
     * @param string $format Name of the data format.
     * @param string $order Order of the courses.
     * @param string $search Part of a name.
     */
    public static function download(figures $figures, string $format, string $order, string $search): void {
        $columns = [];
        foreach (['course', 'shortname', 'category', 'files', 'checkedfiles', 'cleanfiles', 'share', 'barriers'] as $name) {
            $columns[$name] = get_string('column_' . $name, 'local_docmender');
        }
        $name = clean_filename('docmender-' . userdate(figures::latest(), '%Y-%m-%d'));
        $callback = static function (\stdClass $course) use ($format): array {
            \context_helper::preload_from_record($course);
            $options = ['context' => \context_course::instance($course->id), 'escape' => false];
            $texts = [
                format_string($course->fullname, true, $options),
                format_string($course->shortname, true, $options),
                format_string($course->category, true, $options),
            ];
            if (in_array($format, ['csv', 'excel', 'ods'], true)) {
                // Older versions of Moodle do not do this themselves.
                // A name such as "=1+1" would be calculated by a spreadsheet program.
                $texts = preg_replace('/^(?=[=+\-@\t\r])/', "'", $texts);
            }
            return [...$texts, (int) $course->files, (int) $course->checked, (int) $course->clean, figures::share($course),
                (int) $course->barriers];
        };
        \core\dataformat::download_data($name, $format, $columns, $figures->courses($order, $search), $callback);
    }
}
