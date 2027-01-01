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
use local_docmender\local\document\receipt;
use local_docmender\local\pages;
use local_docmender\local\place;
use local_docmender\local\replacer;
use local_docmender\local\workbench;

/**
 * The mended copy with its receipt and with what is left to do.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mended implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param workbench $before The original.
     * @param workbench $after The mended copy.
     * @param receipt $receipt The receipt.
     * @param array[] $changes Changes in words.
     * @param int $courseid The course.
     * @param place|null $place Place of the original in the course, nothing for an uploaded file.
     */
    public function __construct(
        /** @var workbench The original. */
        private readonly workbench $before,
        /** @var workbench The mended copy. */
        private readonly workbench $after,
        /** @var receipt The receipt. */
        private readonly receipt $receipt,
        /** @var array[] Changes in words. */
        private readonly array $changes,
        /** @var int The course. */
        private readonly int $courseid,
        /** @var place|null Place of the original in the course. */
        private readonly ?place $place = null
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $file = $this->after->file;
        $left = [];
        foreach ($this->after->report->counts() as $code => $count) {
            $left[] = ['title' => get_string('finding_' . $code, 'local_docmender'), 'count' => $count, 'several' => $count > 1];
        }
        $pdf = $this->after->report->format === 'pdf';
        $download = \moodle_url::make_draftfile_url($file->get_itemid(), '/', $file->get_filename(), true);
        return [
            'filename' => $file->get_filename(),
            'download' => $download->out(false),
            'listen' => $this->after->is_readable() ? (new \moodle_url('/local/docmender/listen.php', [
                'id' => $this->courseid,
                'item' => $file->get_itemid(),
            ]))->out(false) : '',
            'size' => display_size($file->get_filesize()),
            'before' => $this->before->report->total(),
            'after' => $this->after->report->total(),
            'applied' => $this->receipt->applied,
            'skipped' => $this->receipt->skipped,
            'proof' => get_string($pdf ? 'proof_pdf' : 'proof', 'local_docmender', $this->receipt->untouched),
            'left' => $left,
            'hasleft' => (bool) $left,
            'changes' => changes::export($this->changes),
            'replace' => $this->place ? $this->export_replace($this->place) : false,
            'back' => (new \moodle_url('/local/docmender/file.php', [
                'id' => $this->courseid,
                'item' => $file->get_itemid(),
            ]))->out(false),
            'again' => (new \moodle_url('/local/docmender/file.php', ['id' => $this->courseid]))->out(false),
        ];
    }

    /**
     * What a person has to know before the file in the course is replaced.
     *
     * @param place $place Place of the original.
     * @return array
     */
    private function export_replace(place $place): array {
        global $USER;
        $item = $this->after->file->get_itemid();
        // A copy for the download: the address of the file itself depends on the kind of activity.
        $original = get_file_storage()->create_file_from_storedfile([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'userid' => $USER->id,
        ], $place->file);
        $download = \moodle_url::make_draftfile_url($original->get_itemid(), '/', $original->get_filename(), true);
        $copies = [];
        foreach ($place->copies() as $fileid => $copy) {
            $samecourse = $copy->course->id === $place->course->id;
            $course = format_string($copy->course->shortname, true, ['context' => $copy->context, 'escape' => false]);
            $name = $samecourse ? $copy->name() : $course . ': ' . $copy->name();
            $copies[] = ['id' => $fileid, 'name' => $name, 'checked' => $samecourse];
        }
        $links = get_file_storage()->get_references_count_by_storedfile($place->file);
        $until = userdate(time() + replacer::keep_days() * DAYSECS, get_string('strftimedate', 'langconfig'));
        $compare = new \moodle_url('/local/docmender/compare.php', ['id' => $this->courseid, 'item' => $item]);
        return [
            'action' => (new \moodle_url('/local/docmender/replace.php'))->out(false),
            'courseid' => $this->courseid,
            'itemid' => $item,
            'sesskey' => sesskey(),
            'place' => $place->name(),
            'original' => $download->out(false),
            'until' => $until,
            'compare' => pages::possible($this->after->file) ? $compare->out(false) : '',
            'copies' => $copies,
            'hascopies' => (bool) $copies,
            'links' => $links,
        ];
    }
}
