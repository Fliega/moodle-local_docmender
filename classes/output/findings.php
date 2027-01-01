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
use local_docmender\local\document\finding;
use local_docmender\local\document\language;
use local_docmender\local\document\repair;
use local_docmender\local\place;
use local_docmender\local\relatives;
use local_docmender\local\thumbnail;
use local_docmender\local\workbench;

/**
 * The result of a check, with a question for each finding that can be mended.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class findings implements renderable, templatable {
    /** @var int Pictures that are shown. The rest is named only, so that the page stays light. */
    private const MAXPICTURES = 80;

    /** @var int Pictures shown until now. */
    private int $pictures = 0;

    /**
     * Constructor.
     *
     * @param workbench $workbench The checked file.
     * @param int $courseid The course.
     * @param int $itemid Number of the draft area, 0 for a file of the course.
     * @param int $fileid File of the course, 0 for an uploaded one.
     */
    public function __construct(
        /** @var workbench The checked file. */
        private readonly workbench $workbench,
        /** @var int The course. */
        private readonly int $courseid,
        /** @var int Number of the draft area. */
        private readonly int $itemid,
        /** @var int File of the course. */
        private readonly int $fileid = 0
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $report = $this->workbench->report;
        $questions = [];
        foreach ($this->workbench->questions() as $number => $findings) {
            $questions[$findings[0]->code][$number] = $findings;
        }
        $groups = [];
        $repairable = false;
        foreach ($questions as $code => $list) {
            $groups[] = $this->export_group($code, $list, $report->counts()[$code]);
            $repairable = $repairable || reset($list)[0]->repair !== '';
        }
        return [
            'filename' => $this->workbench->file->get_filename(),
            'listen' => $this->workbench->is_readable() ? $this->address('listen') : '',
            'sources' => $this->sources(),
            'newer' => $this->newer(),
            'facts' => self::export_facts($report->facts()),
            'action' => (new \moodle_url('/local/docmender/file.php'))->out(false),
            'again' => (new \moodle_url('/local/docmender/file.php', ['id' => $this->courseid]))->out(false),
            'sesskey' => sesskey(),
            'courseid' => $this->courseid,
            'itemid' => $this->itemid,
            'fileid' => $this->fileid,
            'hash' => $this->workbench->file->get_contenthash(),
            'clean' => !$groups,
            'signed' => $report->signed && $groups,
            'canmend' => $repairable && !$report->signed,
            'groups' => $groups,
        ];
    }

    /**
     * Figures about the file as short texts, for example "12 pictures".
     *
     * @param array $facts Figures by name.
     * @return string
     */
    private static function export_facts(array $facts): string {
        $texts = [];
        foreach ($facts as $name => $value) {
            $texts[] = get_string('fact_' . $name, 'local_docmender', $value);
        }
        return implode(', ', $texts);
    }

    /**
     * All findings of one kind.
     *
     * @param string $code Kind of finding.
     * @param array[] $list Findings by number of the question.
     * @param int $total Number of all findings of this kind.
     * @return array
     */
    private function export_group(string $code, array $list, int $total): array {
        $first = reset($list)[0];
        $level = [finding::BARRIER => 'barrier', finding::HURDLE => 'hurdle', finding::HINT => 'hint'][$first->severity];
        $items = [];
        $shown = 0;
        foreach ($list as $number => $findings) {
            $shown += count($findings);
            $items[] = $this->export_item($number, $findings);
        }
        $items = array_values(array_filter($items));
        return [
            'code' => $code,
            'title' => get_string('finding_' . $code, 'local_docmender'),
            'why' => get_string('finding_' . $code . '_why', 'local_docmender'),
            'level' => $level,
            'levelname' => get_string('level_' . $level, 'local_docmender'),
            'count' => $total,
            'several' => $total > 1,
            'items' => $items,
            'hasitems' => (bool) $items,
            'more' => $total > $shown ? get_string('morefindings', 'local_docmender', $total - $shown) : '',
        ];
    }

    /**
     * One question, or one place when there is nothing to answer.
     *
     * @param int $number Number of the question.
     * @param finding[] $findings The findings it stands for.
     * @return array|null Nothing when there is neither a place nor a question.
     */
    private function export_item(int $number, array $findings): ?array {
        $finding = $findings[0];
        $place = $this->place($findings);
        if ($finding->repair === '' || $this->workbench->report->signed) {
            $known = ['number' => $number, 'context' => $finding->context, 'place' => $place];
            return $finding->context === '' && $place === '' ? null : $known;
        }
        $suggestion = $this->workbench->suggestion($finding);
        $noted = $finding->repair === repair::LANGUAGE && $finding->context !== '';
        $item = [
            'number' => $number,
            'context' => $noted ? get_string('noted', 'local_docmender', $finding->context) : $finding->context,
            'place' => $place,
            'value' => (string) $suggestion,
            'label' => get_string('ask_' . $finding->repair, 'local_docmender'),
            'maxlength' => repair::MAXLENGTH,
        ];
        switch ($finding->repair) {
            case repair::PICTURE:
                $item += ['istext' => true, 'decoration' => $this->workbench->report->decoration];
                $item += ['thumbnail' => $this->thumbnail($finding->picture), 'isdecorative' => $suggestion === ''];
                break;
            case repair::TABLEHEADER:
            case repair::ENCODING:
                $item += ['ismark' => true];
                break;
            case repair::HEADING:
                $item += ['islevel' => true, 'options' => self::levels((int) $finding->suggestion)];
                break;
            case repair::LANGUAGE:
                $item += ['islanguage' => true, 'options' => self::languages($finding->suggestion)];
                break;
            default:
                $item += ['istext' => true];
        }
        return $item;
    }

    /**
     * Where the findings are: numbers of slides or sheets, and how often a picture occurs.
     *
     * @param finding[] $findings The findings.
     * @return string
     */
    private function place(array $findings): string {
        $positions = array_unique(array_filter(array_map(static fn(finding $finding): int => $finding->position, $findings)));
        $format = $this->workbench->report->format;
        $parts = [];
        if ($positions && in_array($format, ['slides', 'sheet'], true)) {
            sort($positions);
            $parts[] = get_string('place_' . $format, 'local_docmender', implode(', ', $positions));
        }
        if (count($findings) > 1) {
            $parts[] = get_string('copies', 'local_docmender', count($findings));
        }
        return implode(', ', $parts);
    }

    /**
     * Address of another page for the same file.
     *
     * @param string $page Name of the page.
     * @return string
     */
    private function address(string $page): string {
        $parameters = array_filter(['id' => $this->courseid, 'item' => $this->itemid, 'file' => $this->fileid]);
        return (new \moodle_url('/local/docmender/' . $page . '.php', $parameters))->out(false);
    }

    /**
     * Documents from which a PDF without tags was probably made. A new export from there is better than any repair.
     *
     * @return array[]
     */
    private function sources(): array {
        if (!array_intersect_key($this->workbench->report->counts(), ['untagged' => 1, 'scan' => 1])) {
            return [];
        }
        $sources = [];
        foreach ((new relatives($this->workbench->file, $this->courseid))->sources() as $source) {
            $sources[] = self::link($source->place) + ['sure' => $source->sure, 'elsewhere' => $source->elsewhere];
        }
        return $sources;
    }

    /**
     * Newer versions of a file of the course.
     *
     * @return array[]
     */
    private function newer(): array {
        $places = $this->fileid ? (new relatives($this->workbench->file, $this->courseid))->newer() : [];
        return array_map(self::link(...), $places);
    }

    /**
     * Link to the check of another file.
     *
     * @param place $place Where it is.
     * @return string[]
     */
    private static function link(place $place): array {
        $parameters = ['id' => $place->course->id, 'file' => $place->file->get_id()];
        $options = ['context' => \context_course::instance($place->course->id), 'escape' => false];
        return [
            'name' => $place->file->get_filename(),
            'url' => (new \moodle_url('/local/docmender/file.php', $parameters))->out(false),
            'place' => $place->name(),
            'course' => format_string($place->course->fullname, true, $options),
            'date' => userdate($place->file->get_timemodified(), get_string('strftimedate', 'langconfig')),
        ];
    }

    /**
     * Small copy of a picture.
     *
     * @param string $name Name of the part.
     * @return string Address, or empty.
     */
    private function thumbnail(string $name): string {
        if ($name === '' || $this->pictures >= self::MAXPICTURES) {
            return '';
        }
        $this->pictures++;
        return thumbnail::address($this->workbench->picture($name));
    }

    /**
     * Options for the level of a heading.
     *
     * @param int $selected The suggested one.
     * @return array[]
     */
    private static function levels(int $selected): array {
        $options = [['value' => 0, 'name' => get_string('noheading', 'local_docmender'), 'selected' => false]];
        for ($level = 1; $level <= 6; $level++) {
            $name = get_string('headinglevel', 'local_docmender', $level);
            $options[] = ['value' => $level, 'name' => $name, 'selected' => $level === $selected];
        }
        return $options;
    }

    /**
     * Options for the language.
     *
     * @param string $selected The suggested one.
     * @return array[]
     */
    private static function languages(string $selected): array {
        $options = [['value' => '', 'name' => get_string('leave', 'local_docmender'), 'selected' => $selected === '']];
        $base = language::base($selected);
        foreach (get_string_manager()->get_list_of_languages() as $code => $name) {
            if ((string) $code === 'zh') {
                // Two ways of writing, and voices of their own.
                foreach (['zh-CN' => 'chinesenew', 'zh-TW' => 'chineseold'] as $tag => $key) {
                    $text = get_string($key, 'local_docmender', $name);
                    $options[] = ['value' => $tag, 'name' => $text, 'selected' => $tag === $selected];
                }
            } else if (language::tag((string) $code) !== '') {
                $options[] = ['value' => $code, 'name' => $name, 'selected' => (string) $code === $base];
            }
        }
        return $options;
    }
}
