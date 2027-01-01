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

use core_files\conversion;
use core_files\converter;

/**
 * Pages of the original and the mended file for a look at both. PDF files are shown as they are. Others need one of the
 * document converters of Moodle; without one nothing is shown.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pages {
    /**
     * Whether the pages can be shown on this site.
     *
     * @param \stored_file $file One of the files.
     * @return bool
     */
    public static function possible(\stored_file $file): bool {
        return self::is_pdf($file) || (new converter())->can_convert_storedfile_to($file, 'pdf');
    }

    /**
     * Both files as PDF.
     *
     * @param \stored_file $old The original.
     * @param \stored_file $new The mended file.
     * @return \stored_file[]|null With before and after. Nothing while the converter is still working.
     * @throws \moodle_exception When the conversion failed.
     */
    public static function both(\stored_file $old, \stored_file $new): ?array {
        $ready = array_map(self::as_pdf(...), ['before' => $old, 'after' => $new]);
        return in_array(null, $ready, true) ? null : $ready;
    }

    /**
     * The file as PDF.
     *
     * @param \stored_file $file The file.
     * @return \stored_file|null Nothing while the converter is still working.
     * @throws \moodle_exception
     */
    private static function as_pdf(\stored_file $file): ?\stored_file {
        if (self::is_pdf($file)) {
            return $file;
        }
        $converter = new converter();
        $conversion = $converter->start_conversion($file, 'pdf');
        if ((int) $conversion->get('status') === conversion::STATUS_IN_PROGRESS) {
            $converter->poll_conversion($conversion);
        }
        $status = (int) $conversion->get('status');
        if ($status === conversion::STATUS_COMPLETE && $conversion->get_destfile()) {
            return $conversion->get_destfile();
        }
        if ($status === conversion::STATUS_FAILED) {
            throw new \moodle_exception('pagesfailed', 'local_docmender');
        }
        return null;
    }

    /**
     * Whether a file is a PDF by its name.
     *
     * @param \stored_file $file The file.
     * @return bool
     */
    private static function is_pdf(\stored_file $file): bool {
        return strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) === 'pdf';
    }
}
