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

namespace local_docmender\local\document;

/**
 * Chooses the class for a file by its content. The ending of a name can be wrong.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class factory {
    /**
     * Opens a file.
     *
     * @param string $path Full path of the file.
     * @return document
     * @throws unreadable_exception
     */
    public static function open(string $path): document {
        $start = (string) file_get_contents($path, false, null, 0, 1024);
        if (str_contains($start, '%PDF-')) {
            return new pdf_document($path);
        }
        if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
            // The container of Office 97, which also wraps new files with a password.
            $locked = str_contains((string) file_get_contents($path, false, null, 0, 65536), "E\0n\0c\0r\0y\0p\0t");
            throw new unreadable_exception($locked ? 'locked' : 'oldformat');
        }
        if (str_starts_with($start, '{\rtf')) {
            throw new unreadable_exception('oldformat', 'RTF');
        }
        if (!str_starts_with($start, "PK\x03\x04")) {
            throw new unreadable_exception('unsupported', 'unknown content');
        }
        return self::open_archive($path);
    }

    /**
     * Opens an Office or OpenDocument file.
     *
     * @param string $path Full path of the file.
     * @return document
     * @throws unreadable_exception
     */
    private static function open_archive(string $path): document {
        $package = new package($path);
        if ($package->has('mimetype') && $package->has('content.xml')) {
            if (str_starts_with($package->content('mimetype', 1024), 'application/vnd.oasis.opendocument.')) {
                return new open_document($path);
            }
        }
        if ($package->has('[Content_Types].xml')) {
            $types = $package->content('[Content_Types].xml');
            return match (true) {
                str_contains($types, 'wordprocessingml.') => new word_document($path),
                str_contains($types, 'presentationml.') => new slides_document($path),
                str_contains($types, 'spreadsheetml.') => new sheet_document($path),
                default => throw new unreadable_exception('unsupported', 'kind of Office file'),
            };
        }
        throw new unreadable_exception('unsupported', 'kind of archive');
    }
}
