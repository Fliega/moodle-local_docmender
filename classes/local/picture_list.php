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

use local_docmender\local\document\factory;
use local_docmender\local\document\repair;
use local_docmender\local\document\unreadable_exception;

/**
 * Pictures without a description in all files of a course. Each picture is described once, however often it is used.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class picture_list {
    /** @var \stdClass[] Pictures by their hash, the most used first. */
    private array $pictures = [];

    /**
     * Collects the pictures.
     *
     * @param \stdClass $course The course.
     * @param \stdClass[] $files Files from the inventory: only those the person may change.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course,
        array $files
    ) {
        global $DB;
        $bycheck = [];
        foreach ($files as $file) {
            if ($file->checked && $file->mendable > 0) {
                $bycheck[$file->checkid][] = $file;
            }
        }
        foreach (array_chunk(array_keys($bycheck), 1000) as $chunk) {
            $rows = $DB->get_recordset_list('local_docmender_picture', 'checkid', $chunk, 'id');
            foreach ($rows as $row) {
                $this->add($row, $bycheck[$row->checkid]);
            }
            $rows->close();
        }
        foreach (array_chunk(array_keys($this->pictures), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $select = "courseid = :courseid AND picturehash $in";
            $known = $DB->get_records_select_menu(
                'local_docmender_text',
                $select,
                $params + ['courseid' => $this->course->id],
                '',
                'picturehash, description'
            );
            foreach ($known as $hash => $description) {
                $this->pictures[$hash]->description = (string) $description;
            }
        }
        uasort($this->pictures, static fn(\stdClass $a, \stdClass $b): int =>
            [$b->learners, count($b->files), $a->hash] <=> [$a->learners, count($a->files), $b->hash]);
    }

    /**
     * Notes a picture.
     *
     * @param \stdClass $row Row of the table.
     * @param \stdClass[] $files Files with this content.
     */
    private function add(\stdClass $row, array $files): void {
        $picture = $this->pictures[$row->picturehash] ??= (object) [
            'hash' => $row->picturehash,
            'name' => $row->name,
            'context' => (string) $row->context,
            'sample' => $files[0],
            'files' => [],
            'number' => 0,
            'learners' => 0,
            'description' => null,
        ];
        foreach ($files as $file) {
            $picture->files[$file->id] = $file->filename;
            $picture->learners = max($picture->learners, $file->learners);
        }
        $picture->number += $row->number * count($files);
    }

    /**
     * Pictures nobody has described yet.
     *
     * @return \stdClass[] By hash.
     */
    public function open(): array {
        return array_filter($this->pictures, static fn(\stdClass $picture): bool => $picture->description === null);
    }

    /**
     * Pictures with a description that is not in all files yet.
     *
     * @return \stdClass[] By hash.
     */
    public function described(): array {
        return array_filter($this->pictures, static fn(\stdClass $picture): bool => $picture->description !== null);
    }

    /**
     * Files that can take a description that is known now.
     *
     * @return int[]
     */
    public function ready_files(): array {
        $files = [];
        foreach ($this->described() as $picture) {
            $files += $picture->files;
        }
        return array_map('intval', array_keys($files));
    }

    /**
     * Saves descriptions. Pictures of other courses are ignored.
     *
     * @param string[] $texts Descriptions by hash.
     * @param bool[] $decorative Pictures that are only decoration, by hash.
     * @return int Number of saved descriptions.
     */
    public function save(array $texts, array $decorative): int {
        $memory = new memory((int) $this->course->id);
        $number = 0;
        foreach ($this->pictures as $hash => $picture) {
            $text = \core_text::substr(trim((string) ($texts[$hash] ?? '')), 0, repair::MAXLENGTH);
            $isdecoration = !empty($decorative[$hash]);
            $value = $isdecoration ? '' : $text;
            // An empty field without the tick means "not now" and not "decoration".
            if ((!$isdecoration && $text === '') || $value === $picture->description) {
                continue;
            }
            $memory->save($hash, $value);
            $picture->description = $value;
            $number++;
        }
        return $number;
    }

    /**
     * Small copies of some pictures. Each file is opened once.
     *
     * @param \stdClass[] $pictures The pictures.
     * @return string[] Addresses by hash, empty when there is no preview.
     */
    public static function thumbnails(array $pictures): array {
        $byfile = [];
        foreach ($pictures as $picture) {
            $byfile[$picture->sample->id][] = $picture;
        }
        raise_memory_limit(MEMORY_EXTRA);
        $addresses = [];
        foreach ($byfile as $fileid => $group) {
            $file = get_file_storage()->get_file_by_id($fileid);
            $document = null;
            try {
                $path = make_request_directory() . '/file';
                $file->copy_content_to($path);
                $document = factory::open($path);
            } catch (unreadable_exception | \file_exception $e) {
                debugging('No preview of file ' . $fileid, DEBUG_DEVELOPER);
            }
            foreach ($group as $picture) {
                try {
                    $content = $document ? $document->picture($picture->name) : '';
                } catch (unreadable_exception $e) {
                    $content = '';
                }
                $addresses[$picture->hash] = thumbnail::address($content);
            }
        }
        return $addresses;
    }
}
