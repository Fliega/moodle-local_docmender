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
     * @param int $courseid The course.
     */
    public function __construct(
        /** @var workbench The original. */
        private readonly workbench $before,
        /** @var workbench The mended copy. */
        private readonly workbench $after,
        /** @var receipt The receipt. */
        private readonly receipt $receipt,
        /** @var int The course. */
        private readonly int $courseid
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
            'size' => display_size($file->get_filesize()),
            'before' => $this->before->report->total(),
            'after' => $this->after->report->total(),
            'applied' => $this->receipt->applied,
            'skipped' => $this->receipt->skipped,
            'proof' => get_string($pdf ? 'proof_pdf' : 'proof', 'local_docmender', $this->receipt->untouched),
            'left' => $left,
            'hasleft' => (bool) $left,
            'back' => (new \moodle_url('/local/docmender/index.php', [
                'id' => $this->courseid,
                'item' => $file->get_itemid(),
            ]))->out(false),
            'again' => (new \moodle_url('/local/docmender/index.php', ['id' => $this->courseid]))->out(false),
        ];
    }
}
