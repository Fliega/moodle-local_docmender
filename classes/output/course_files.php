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

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_docmender\local\checker;
use local_docmender\local\job;
use local_docmender\local\picture_list;

/**
 * The files of a course: what to do first, then the whole list.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_files implements renderable, templatable {
    /** @var int Files on one page. */
    private const PERPAGE = 50;

    /** @var int Files in the short plan at the top. */
    private const FIRST = 3;

    /** @var int Kinds of findings that are named for a file. */
    private const NAMED = 3;

    /** @var int Smaller numbers of learners are not shown, they could point to a person. */
    private const FEW = 5;

    /** @var string[] Choices of the filter. */
    private const FILTERS = ['all', 'barriers', 'mendable', 'unreadable', 'waiting'];

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param \stdClass[] $files Files from the inventory.
     * @param string $show Filter.
     * @param string $search Part of the name of a file or activity.
     * @param int $page Number of the page, from 0.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course,
        /** @var \stdClass[] Files from the inventory. */
        private readonly array $files,
        /** @var string Filter. */
        private readonly string $show,
        /** @var string Part of a name. */
        private readonly string $search,
        /** @var int Number of the page. */
        private readonly int $page
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $chosen = array_values(array_filter($this->files, $this->matches(...)));
        $checked = array_filter($this->files, static fn(\stdClass $file): bool => $file->checked);
        $barriers = array_filter($checked, static fn(\stdClass $file): bool => $file->barriers > 0);
        $clean = array_filter($checked, static fn(\stdClass $file): bool => self::is_clean($file));
        $first = array_filter(array_slice($this->files, 0, self::FIRST), static fn(\stdClass $file): bool => $file->weight > 0);
        $url = new \moodle_url('/local/docmender/index.php', ['id' => $this->course->id]);
        $filtered = new \moodle_url($url, ['show' => $this->show, 'search' => $this->search]);
        $filters = [];
        foreach (self::FILTERS as $name) {
            $text = get_string('show_' . $name, 'local_docmender');
            $filters[] = ['value' => $name, 'name' => $text, 'selected' => $name === $this->show];
        }
        $mendable = array_filter($checked, static fn(\stdClass $file): bool => $file->mendable > 0);
        $unfinished = array_filter(job::recent((int) $this->course->id), static fn(job $job): bool => $job->is_open());
        $pictures = new picture_list($this->course, $this->files);
        return [
            'job' => (new \moodle_url('/local/docmender/job.php', ['id' => $this->course->id]))->out(false),
            'mendable' => count($mendable),
            'kinds' => self::kinds(),
            'unfinished' => array_map(static fn(job $job): array => job_page::link($job), array_values($unfinished)),
            'pictures' => (new \moodle_url('/local/docmender/pictures.php', ['id' => $this->course->id]))->out(false),
            'picturenumber' => count($pictures->open()),
            'courseid' => $this->course->id,
            'sesskey' => sesskey(),
            'action' => $url->out(false),
            'upload' => (new \moodle_url('/local/docmender/file.php', ['id' => $this->course->id]))->out(false),
            'requests' => (new \moodle_url('/local/docmender/requests.php', ['id' => $this->course->id]))->out(false),
            'requestnumber' => array_sum(array_column($this->files, 'asked')),
            'history' => (new \moodle_url('/local/docmender/history.php', ['id' => $this->course->id]))->out(false),
            'hasfiles' => (bool) $this->files,
            'total' => count($this->files),
            'withbarriers' => count($barriers),
            'clean' => count($clean),
            'waiting' => count($this->files) - count($checked),
            'hasfirst' => (bool) $first,
            'first' => array_map($this->export_file(...), array_values($first)),
            'filters' => $filters,
            'search' => $this->search,
            'hasrows' => (bool) $chosen,
            'rows' => array_map($this->export_file(...), array_slice($chosen, $this->page * self::PERPAGE, self::PERPAGE)),
            'paging' => $output->paging_bar(count($chosen), $this->page, self::PERPAGE, $filtered),
        ];
    }

    /**
     * Kinds of repairs for mass work.
     *
     * @return array[]
     */
    private static function kinds(): array {
        return array_map(static fn(string $kind): array => [
            'value' => $kind,
            'name' => get_string('kind_' . $kind, 'local_docmender'),
            'checked' => in_array($kind, job::SAFE, true),
        ], job::KINDS);
    }

    /**
     * Whether a file has neither barriers nor hurdles.
     *
     * @param \stdClass $file The file.
     * @return bool
     */
    public static function is_clean(\stdClass $file): bool {
        return (int) $file->state === checker::CHECKED && !$file->barriers && !$file->hurdles;
    }

    /**
     * Whether a file fits the filter and the search.
     *
     * @param \stdClass $file The file.
     * @return bool
     */
    private function matches(\stdClass $file): bool {
        if ($this->search !== '') {
            $text = \core_text::strtolower($file->filename . ' ' . $file->place);
            if (!str_contains($text, \core_text::strtolower($this->search))) {
                return false;
            }
        }
        return match ($this->show) {
            'barriers' => $file->checked && $file->barriers > 0,
            'mendable' => $file->checked && $file->mendable > 0,
            'unreadable' => $file->checked && (int) $file->state === checker::UNREADABLE,
            'waiting' => !$file->checked,
            default => true,
        };
    }

    /**
     * One file.
     *
     * @param \stdClass $file The file.
     * @return array
     */
    private function export_file(\stdClass $file): array {
        $level = 'waiting';
        if ($file->checked) {
            $level = match (true) {
                (int) $file->state === checker::UNREADABLE => 'unreadable',
                $file->barriers > 0 => 'barrier',
                $file->hurdles > 0 => 'hurdle',
                default => 'clean',
            };
        }
        $place = $file->cmid ? $file->place : get_string('courseitself', 'local_docmender');
        return [
            'id' => $file->id,
            'filename' => $file->filename,
            'url' => (new \moodle_url('/local/docmender/file.php', ['id' => $this->course->id, 'file' => $file->id]))->out(false),
            // An activity often has the name of its file, once is enough.
            'place' => $place === pathinfo($file->filename, PATHINFO_FILENAME) ? '' : $place,
            'hidden' => !$file->visible,
            'level' => $level,
            'levelname' => get_string('state_' . $level, 'local_docmender'),
            'details' => $this->details($file),
            'mendable' => $file->checked && $file->mendable > 0,
            'learners' => self::learners($file),
            'asked' => $file->asked,
        ];
    }

    /**
     * Number of learners in words.
     *
     * @param \stdClass $file The file.
     * @return string Empty when nobody opened it or nothing is known.
     */
    private static function learners(\stdClass $file): string {
        return match (true) {
            $file->learners === 0 => '',
            $file->learners < self::FEW => get_string('fewlearners', 'local_docmender', self::FEW),
            default => get_string('learners', 'local_docmender', $file->learners),
        };
    }

    /**
     * What was found, in a few words.
     *
     * @param \stdClass $file The file.
     * @return string
     */
    private function details(\stdClass $file): string {
        if (!$file->checked) {
            return '';
        }
        if ((int) $file->state === checker::UNREADABLE) {
            return get_string('short_' . $file->reason, 'local_docmender');
        }
        $texts = [];
        $counts = json_decode((string) $file->counts, true) ?: [];
        foreach (array_slice($counts, 0, self::NAMED, true) as $code => $number) {
            $title = get_string('finding_' . $code, 'local_docmender');
            $texts[] = $number > 1 ? $title . ' (' . $number . ')' : $title;
        }
        $text = implode('; ', $texts);
        $more = count($counts) - self::NAMED;
        return $more > 0 ? get_string('andmore', 'local_docmender', ['text' => $text, 'number' => $more]) : $text;
    }
}
