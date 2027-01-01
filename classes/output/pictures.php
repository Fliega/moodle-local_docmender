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
use local_docmender\local\document\repair;
use local_docmender\local\picture_list;

/**
 * Describes pictures once for all files of a course.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pictures implements renderable, templatable {
    /** @var int Pictures on one page. More are tiring, and each file has to be opened for its preview. */
    private const PERPAGE = 12;

    /** @var int Names of files that are shown for a picture. */
    private const NAMED = 3;

    /**
     * Constructor.
     *
     * @param int $courseid The course.
     * @param picture_list $list The pictures.
     * @param bool $described Show those with a description.
     * @param int $page Number of the page, from 0.
     */
    public function __construct(
        /** @var int The course. */
        private readonly int $courseid,
        /** @var picture_list The pictures. */
        private readonly picture_list $list,
        /** @var bool Show those with a description. */
        private readonly bool $described,
        /** @var int Number of the page. */
        private readonly int $page
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $all = $this->described ? $this->list->described() : $this->list->open();
        // After the last picture of a page was saved, the next ones move up.
        $page = min($this->page, max(0, (int) ceil(count($all) / self::PERPAGE) - 1));
        $shown = array_slice($all, $page * self::PERPAGE, self::PERPAGE);
        $thumbnails = picture_list::thumbnails($shown);
        $base = new \moodle_url('/local/docmender/pictures.php', ['id' => $this->courseid]);
        $url = new \moodle_url($base, ['described' => (int) $this->described]);
        $rows = [];
        foreach (array_values($shown) as $index => $picture) {
            $names = array_slice(array_unique($picture->files), 0, self::NAMED);
            $more = count(array_unique($picture->files)) - count($names);
            $text = implode(', ', $names);
            $rows[] = [
                'number' => $index + 1,
                'hash' => $picture->hash,
                'thumbnail' => $thumbnails[$picture->hash] ?? '',
                'files' => $more > 0 ? get_string('andmore', 'local_docmender', ['text' => $text, 'number' => $more]) : $text,
                'context' => $picture->context,
                'value' => (string) $picture->description,
                'isdecorative' => $picture->description === '',
                'maxlength' => repair::MAXLENGTH,
            ];
        }
        $ready = $this->list->ready_files();
        return [
            'action' => (new \moodle_url($url, ['page' => $page]))->out(false),
            'courseid' => $this->courseid,
            'sesskey' => sesskey(),
            'open' => count($this->list->open()),
            'known' => count($this->list->described()),
            'openurl' => $base->out(false),
            'knownurl' => (new \moodle_url($base, ['described' => 1]))->out(false),
            'isdescribed' => $this->described,
            'hasrows' => (bool) $rows,
            'rows' => $rows,
            'paging' => $output->paging_bar(count($all), $page, self::PERPAGE, $url),
            'ready' => count($ready),
            'job' => (new \moodle_url('/local/docmender/job.php', ['id' => $this->courseid]))->out(false),
        ];
    }
}
