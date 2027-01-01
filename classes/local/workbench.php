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
use local_docmender\local\document\language;
use local_docmender\local\document\readable;
use local_docmender\local\document\reading;
use local_docmender\local\document\receipt;
use local_docmender\local\document\repair;
use local_docmender\local\document\report;
use local_docmender\local\document\unreadable_exception;

/**
 * One file of a person on the way from the upload to the mended copy. Everything happens in the draft area of that
 * person, so nobody else can reach it, and Moodle deletes it after some days.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workbench {
    /** @var string Full path of a copy for reading. */
    private readonly string $path;

    /** @var report What was found. */
    public readonly report $report;

    /** @var string[] Marks of pictures by name of the part. */
    private array $hashes = [];

    /** @var document The opened file. */
    private document $document;

    /**
     * Opens and checks a file.
     *
     * @param \stored_file $file The file.
     * @param memory|null $memory Known descriptions of pictures.
     * @throws unreadable_exception
     */
    public function __construct(
        /** @var \stored_file The file. */
        public readonly \stored_file $file,
        /** @var memory|null Known descriptions of pictures. */
        private readonly ?memory $memory = null
    ) {
        \core_php_time_limit::raise(300);
        raise_memory_limit(MEMORY_EXTRA);
        $this->path = make_request_directory() . '/original';
        $this->document = factory::open_stored($file, $this->path);
        $this->report = $this->document->inspect();
    }

    /**
     * A file the current person has uploaded.
     *
     * @param int $itemid Number of the draft area.
     * @return \stored_file|null
     */
    public static function uploaded(int $itemid): ?\stored_file {
        global $USER;
        $context = \context_user::instance($USER->id);
        $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $itemid, 'id', false, 0, 0, 1);
        return $files ? reset($files) : null;
    }

    /**
     * Findings that are answered together: the same picture on twenty slides is described once.
     *
     * @return array[] Lists of findings. The key is the number of the first one in the report.
     */
    public function questions(): array {
        $questions = [];
        $first = [];
        foreach ($this->report->findings() as $number => $finding) {
            // Programs often store the same picture several times under different names.
            $mark = $finding->repair === repair::PICTURE ? $this->document->picture_mark($finding->picture) : '';
            $key = $mark === '' ? 'n' . $number : $finding->code . ':' . $mark;
            $first[$key] ??= $number;
            $questions[$first[$key]][] = $finding;
        }
        return $questions;
    }

    /**
     * Whether the file can be read aloud.
     *
     * @return bool
     */
    public function is_readable(): bool {
        return $this->document instanceof readable && $this->report->format !== 'sheet';
    }

    /**
     * What a screen reader says for the file.
     *
     * @return reading
     * @throws unreadable_exception
     */
    public function read(): reading {
        $reading = new reading();
        if ($this->document instanceof readable) {
            $this->document->read($reading);
        }
        return $reading;
    }

    /**
     * Content of a picture, or nothing when it is too large or damaged.
     *
     * @param string $name Name of the part.
     * @return string
     */
    public function picture(string $name): string {
        try {
            return $name === '' ? '' : $this->document->picture($name);
        } catch (unreadable_exception $e) {
            return '';
        }
    }

    /**
     * Mark of a picture that is the same in all files of the site.
     *
     * @param string $name Name of the part.
     * @return string Empty when there is no readable picture.
     */
    public function picture_hash(string $name): string {
        if (!isset($this->hashes[$name])) {
            $content = $this->picture($name);
            $this->hashes[$name] = $content === '' ? '' : sha1($content);
        }
        return $this->hashes[$name];
    }

    /**
     * Value to start with: what is known about the picture, else what the file itself suggests.
     *
     * @param finding $finding The finding.
     * @return string|null Empty for a picture that is known as decoration, null when nothing is known.
     */
    public function suggestion(finding $finding): ?string {
        if ($finding->repair === repair::PICTURE && $this->memory) {
            $known = $this->memory->get($this->picture_hash($finding->picture));
            if ($known !== null && ($known !== '' || $this->report->decoration)) {
                return $known;
            }
        }
        return $finding->suggestion === '' ? null : $finding->suggestion;
    }

    /**
     * The answers of a person, without those left open.
     *
     * @param array $answers Lists "text", "decorative", "level" and "mark", each by the number of the question.
     * @return string[] Values by number of the question.
     */
    public function values(array $answers): array {
        $values = [];
        foreach ($this->questions() as $number => $findings) {
            $value = $this->answer($findings[0], $number, $answers);
            if ($value !== null) {
                $values[$number] = $value;
            }
        }
        return $values;
    }

    /**
     * Answers that need no person: what is known already, for the chosen kinds of repairs.
     *
     * @param string[] $kinds Kinds of repairs.
     * @return string[] Values by number of the question.
     */
    public function known_values(array $kinds): array {
        $values = [];
        foreach ($this->questions() as $number => $findings) {
            $finding = $findings[0];
            if (!in_array($finding->repair, $kinds, true)) {
                continue;
            }
            $ismark = in_array($finding->repair, [repair::TABLEHEADER, repair::ENCODING], true);
            $value = $ismark ? '1' : $this->suggestion($finding);
            if ($value !== null) {
                $values[$number] = $value;
            }
        }
        return $values;
    }

    /**
     * Turns values into orders.
     *
     * @param string[] $values Values by number of the question.
     * @return repair[]
     */
    public function repairs(array $values): array {
        $repairs = [];
        foreach ($this->questions() as $number => $findings) {
            foreach (isset($values[$number]) ? $findings : [] as $finding) {
                $repairs[] = new repair($finding->repair, $finding->locator, $values[$number]);
            }
        }
        return $repairs;
    }

    /**
     * The changes in words, for the preview and the history.
     *
     * @param string[] $values Values by number of the question.
     * @return array[] Each with what, where and value.
     */
    public function describe(array $values): array {
        $changes = [];
        foreach ($this->questions() as $number => $findings) {
            if (!isset($values[$number])) {
                continue;
            }
            $value = $values[$number];
            $changes[] = [
                'what' => $findings[0]->repair,
                'where' => $findings[0]->context,
                'position' => $findings[0]->position,
                'format' => $this->report->format,
                'times' => count($findings),
                'value' => $findings[0]->repair === repair::LANGUAGE ? language::tag($value) : $value,
            ];
        }
        return $changes;
    }

    /**
     * Remembers the descriptions a person has given, for the other files of the course.
     *
     * @param string[] $values Values by number of the question.
     */
    public function remember(array $values): void {
        foreach ($this->memory ? $this->questions() : [] as $number => $findings) {
            if (isset($values[$number]) && $findings[0]->repair === repair::PICTURE) {
                $this->memory->save($this->picture_hash($findings[0]->picture), $values[$number]);
            }
        }
    }

    /**
     * Value for one question.
     *
     * @param finding $finding The finding.
     * @param int $number Number of the question.
     * @param array $answers All answers.
     * @return string|null Null when nothing should be changed.
     */
    private function answer(finding $finding, int $number, array $answers): ?string {
        $text = trim((string) ($answers['text'][$number] ?? ''));
        switch ($finding->repair) {
            case '':
                return null;
            case repair::PICTURE:
                if ($this->report->decoration && !empty($answers['decorative'][$number])) {
                    return '';
                }
                break;
            case repair::TABLEHEADER:
            case repair::ENCODING:
                return empty($answers['mark'][$number]) ? null : '1';
            case repair::HEADING:
                $level = (int) ($answers['level'][$number] ?? 0);
                return $level >= 1 && $level <= 6 ? (string) $level : null;
        }
        return $text === '' ? null : $text;
    }

    /**
     * Mends a copy and puts it into a new draft area of the current person.
     *
     * @param repair[] $repairs The orders.
     * @return array The new file and the receipt.
     * @throws unreadable_exception
     */
    public function mend(array $repairs): array {
        global $USER;
        $target = make_request_directory() . '/mended';
        /** @var receipt $receipt */
        $receipt = factory::open($this->path)->mend($repairs, $target);
        $name = $this->file->get_filename();
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = $extension === '' ? $name : substr($name, 0, -strlen($extension) - 1);
        $record = [
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => clean_filename(get_string('mendedname', 'local_docmender', $base) . '.' . $extension),
            'userid' => $USER->id,
            'license' => $this->file->get_license(),
            'author' => $this->file->get_author(),
        ];
        return [get_file_storage()->create_file_from_pathname($record, $target), $receipt];
    }
}
