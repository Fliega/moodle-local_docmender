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

use local_docmender\local\document\document;
use local_docmender\local\document\factory;
use local_docmender\local\document\finding;
use local_docmender\local\document\repair;
use local_docmender\local\document\report;
use local_docmender\local\document\unreadable_exception;

/**
 * Keeps the result of a check for each content. The same file in twelve courses is checked once.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checker {
    /** @var int Raise it when rules change, then all files are checked again. */
    public const ENGINE = 1;

    /** @var int The check was started. When it stays like this, the process has ended in the middle. */
    public const STARTED = 0;

    /** @var int There is a result. */
    public const CHECKED = 1;

    /** @var int The file cannot be read. */
    public const UNREADABLE = 2;

    /** @var int Checks that may end the process before a file is left alone. */
    private const MAXATTEMPTS = 2;

    /**
     * Result for a content, if it is up to date.
     *
     * @param string $contenthash The content.
     * @return \stdClass|null
     */
    public static function get(string $contenthash): ?\stdClass {
        global $DB;
        $row = $DB->get_record('local_docmender_check', ['contenthash' => $contenthash]);
        return $row && (int) $row->engine === self::ENGINE && (int) $row->state !== self::STARTED ? $row : null;
    }

    /**
     * Checks a file unless there is a result already.
     *
     * @param \stored_file $file The file.
     * @return \stdClass Row of the table with the results.
     */
    public static function check(\stored_file $file): \stdClass {
        global $DB;
        $hash = $file->get_contenthash();
        $row = self::get($hash);
        if ($row) {
            return $row;
        }
        $row = self::start($hash);
        if ((int) $row->attempts > self::MAXATTEMPTS) {
            return self::finish($row, null, 'crashed');
        }
        try {
            $path = make_request_directory() . '/file';
            $file->copy_content_to($path);
            $document = factory::open($path);
            $report = $document->inspect();
            self::note_pictures($row, $document, $report);
            return self::finish($row, $report, '');
        } catch (unreadable_exception $e) {
            return self::finish($row, null, $e->reason);
        } catch (\file_exception $e) {
            // The content is missing on the disk. That is for the administrator and can be repaired, so try again later.
            $DB->delete_records('local_docmender_check', ['id' => $row->id]);
            throw $e;
        }
    }

    /**
     * Notes that a check begins, before anything can go wrong.
     *
     * @param string $hash The content.
     * @return \stdClass
     */
    private static function start(string $hash): \stdClass {
        global $DB;
        $row = $DB->get_record('local_docmender_check', ['contenthash' => $hash]);
        if (!$row) {
            $row = (object) ['contenthash' => $hash, 'engine' => self::ENGINE, 'state' => self::STARTED, 'attempts' => 1];
            try {
                $row->id = $DB->insert_record('local_docmender_check', $row);
                return $row;
            } catch (\dml_write_exception $e) {
                // Somebody else has begun with the same content at the same moment.
                $row = $DB->get_record('local_docmender_check', ['contenthash' => $hash], '*', MUST_EXIST);
            }
        }
        $row->attempts = (int) $row->engine === self::ENGINE ? $row->attempts + 1 : 1;
        $row->engine = self::ENGINE;
        $row->state = self::STARTED;
        $DB->update_record('local_docmender_check', $row);
        return $row;
    }

    /**
     * Stores the result.
     *
     * @param \stdClass $row The row.
     * @param report|null $report The report, or nothing when the file cannot be read.
     * @param string $reason Why it cannot be read.
     * @return \stdClass
     */
    private static function finish(\stdClass $row, ?report $report, string $reason): \stdClass {
        global $DB;
        $severities = $report ? $report->severities() : [];
        $row->state = $report ? self::CHECKED : self::UNREADABLE;
        $row->attempts = 0;
        $row->reason = $reason === '' ? null : $reason;
        $row->format = $report?->format;
        $row->doctitle = $report ? \core_text::substr($report->title, 0, 255) : null;
        $row->length = (int) ($report?->facts()['pages'] ?? $report?->facts()['slides'] ?? 0);
        $row->barriers = $severities[finding::BARRIER] ?? 0;
        $row->hurdles = $severities[finding::HURDLE] ?? 0;
        $row->hints = $severities[finding::HINT] ?? 0;
        $row->mendable = $report && !$report->signed ? $report->mendable() : 0;
        $row->counts = $report ? json_encode($report->counts()) : null;
        $row->timechecked = time();
        $DB->update_record('local_docmender_check', $row);
        return $row;
    }

    /**
     * Notes the pictures without a description, so that they can be described for all files at once.
     *
     * @param \stdClass $row Row of the check.
     * @param document $document The opened file.
     * @param report $report What was found.
     */
    private static function note_pictures(\stdClass $row, document $document, report $report): void {
        global $DB;
        $pictures = [];
        $hashes = [];
        foreach ($report->signed ? [] : $report->findings() as $finding) {
            if ($finding->repair !== repair::PICTURE || $finding->picture === '') {
                continue;
            }
            try {
                $hashes[$finding->picture] ??= sha1($document->picture($finding->picture));
            } catch (unreadable_exception $e) {
                continue;
            }
            $hash = $hashes[$finding->picture];
            $pictures[$hash] ??= (object) [
                'checkid' => $row->id,
                'picturehash' => $hash,
                'number' => 0,
                'name' => \core_text::substr($finding->picture, 0, 255),
                'context' => \core_text::substr($finding->context, 0, 255),
            ];
            $pictures[$hash]->number++;
        }
        unset($pictures[sha1('')]);
        $DB->delete_records('local_docmender_picture', ['checkid' => $row->id]);
        $DB->insert_records('local_docmender_picture', array_values($pictures));
    }

    /**
     * Removes results of contents that are no longer on the site.
     *
     * @return int Number of removed results.
     */
    public static function clean(): int {
        global $DB;
        $sql = 'SELECT c.id
                  FROM {local_docmender_check} c
             LEFT JOIN {files} f ON f.contenthash = c.contenthash
                 WHERE f.id IS NULL';
        $ids = array_keys($DB->get_records_sql($sql, [], 0, 5000));
        foreach (array_chunk($ids, 500) as $chunk) {
            $DB->delete_records_list('local_docmender_picture', 'checkid', $chunk);
            $DB->delete_records_list('local_docmender_check', 'id', $chunk);
        }
        return count($ids);
    }
}
