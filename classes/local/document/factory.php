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
    /** @var string Endings of files that never consist of text. */
    private const NOTEXT = '/^(doc|dot|ppt|pps|pot|xls|xlt)[xm]$|^(od[tpsg]|ot[tps]|pdf|epub|zip|pages|numbers|key)$/';

    /** @var string[] Endings of films, sounds and photos. Of them only the beginning is read. */
    private const MEDIA = ['mp4', 'm4v', 'mov', 'webm', 'ogv', 'mkv', 'mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'flac',
        'png', 'jpg', 'jpeg', 'gif', 'webp'];

    /**
     * Opens a file of Moodle. Films are read where they are, all others are copied first.
     *
     * @param \stored_file $file The file.
     * @param string $path Full path for the copy.
     * @return document
     * @throws unreadable_exception
     */
    public static function open_stored(\stored_file $file, string $path): document {
        patience::start();
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!in_array($extension, self::MEDIA, true)) {
            $file->copy_content_to($path);
            $document = self::open($path);
            if ($document instanceof plain_document && preg_match(self::NOTEXT, $extension)) {
                // Often a page with an error message that was saved instead of the document.
                throw new unreadable_exception('wrongtype', $extension);
            }
            return $document;
        }
        $handle = $file->get_content_file_handle();
        if (!$handle) {
            throw new \file_exception('storedfilecannotread');
        }
        try {
            return new media_document($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Opens a file.
     *
     * @param string $path Full path of the file.
     * @param bool $archives Whether an archive of documents is looked into.
     * @return document
     * @throws unreadable_exception
     */
    public static function open(string $path, bool $archives = true): document {
        if ($archives) {
            // A file inside of an archive shares the time of the archive.
            patience::start();
        }
        $start = (string) file_get_contents($path, false, null, 0, 4096);
        if (str_contains(substr($start, 0, 1024), '%PDF-')) {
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
        if (str_starts_with($start, "PK\x03\x04")) {
            return self::open_archive($path, $archives);
        }
        return self::open_text($path, $start);
    }

    /**
     * Opens a file that consists of text.
     *
     * @param string $path Full path of the file.
     * @param string $start Its beginning.
     * @return document
     * @throws unreadable_exception
     */
    private static function open_text(string $path, string $start): document {
        $isutf16 = str_starts_with($start, "\xFF\xFE") || str_starts_with($start, "\xFE\xFF");
        // Control characters are a sign of a program or of damage, apart from tab, line and page breaks.
        if ($start === '' || (!$isutf16 && preg_match('/[\x00-\x08\x0E-\x1A\x1C-\x1F]/', $start))) {
            throw new unreadable_exception('unsupported', 'unknown content');
        }
        $first = strtolower(ltrim(preg_replace('~^\xEF\xBB\xBF|<\?xml.*?\?>|<!--.*?-->~s', '', $start) ?? $start));
        return match (true) {
            str_starts_with($first, '<svg'), str_starts_with($first, '<!doctype svg') => new vector_document($path),
            (bool) preg_match('~^<(!doctype html|html|head|body)\b~', $first) => new web_document($path),
            str_starts_with($first, 'webvtt'),
            (bool) preg_match('/^\d+\s*\R\d+:\d\d:\d\d,\d{3} +-->/', $first) => new captions_document($path),
            default => new text_document($path),
        };
    }

    /**
     * Opens an Office, OpenDocument or EPUB file, or any other archive.
     *
     * @param string $path Full path of the file.
     * @param bool $archives Whether an archive of documents is looked into.
     * @return document
     * @throws unreadable_exception
     */
    private static function open_archive(string $path, bool $archives): document {
        $package = new package($path);
        if ($package->has('META-INF/container.xml') && !$package->has('content.xml')) {
            return new book_document($path);
        }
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
        if ($package->names('~^Index/.+\.iwa$~') || $package->has('Index.zip')) {
            throw new unreadable_exception('appleformat');
        }
        if (!$archives) {
            throw new unreadable_exception('unsupported', 'archive inside of an archive');
        }
        return new archive_document($package);
    }
}
