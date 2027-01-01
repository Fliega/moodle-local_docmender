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
use local_docmender\local\document\language;
use local_docmender\local\document\reading;
use local_docmender\local\workbench;

/**
 * A document the way a screen reader reads it.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listen implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param workbench $workbench The checked file.
     * @param \moodle_url $back Page with the findings.
     */
    public function __construct(
        /** @var workbench The checked file. */
        private readonly workbench $workbench,
        /** @var \moodle_url Page with the findings. */
        private readonly \moodle_url $back
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $reading = $this->workbench->read();
        $noted = language::tag($this->workbench->report->language);
        $heard = language::suggest(implode("\n", array_column($reading->lines(), 'text')));
        $lines = [];
        foreach ($reading->lines() as $line) {
            $lines[] = [
                'kind' => $line['kind'],
                'announcement' => self::announcement($line),
                'text' => $line['text'],
                'lang' => $noted,
                'rtl' => language::is_rtl($noted),
                'problem' => $line['kind'] === reading::PLAINTABLE
                    || ($line['text'] === '' && in_array($line['kind'], [reading::PICTURE, reading::SLIDE], true)),
            ];
        }
        return [
            'filename' => $this->workbench->file->get_filename(),
            'back' => $this->back->out(false),
            'haslines' => (bool) $lines,
            'lines' => $lines,
            'iscut' => $reading->is_cut(),
            'noted' => $noted,
            'notedtext' => $noted === ''
                ? get_string('listennolanguage', 'local_docmender')
                : get_string('listenlanguage', 'local_docmender', self::name($noted)),
            'iswrong' => $heard !== '' && !language::fits($noted, language::base($heard)),
            'heard' => $heard,
            'heardtext' => $heard === '' ? '' : get_string('listenright', 'local_docmender', self::name($heard)),
            'own' => str_replace('_', '-', current_language()),
        ];
    }

    /**
     * Name of a language.
     *
     * @param string $tag Language tag.
     * @return string
     */
    private static function name(string $tag): string {
        return get_string_manager()->get_list_of_languages()[language::base($tag)] ?? $tag;
    }

    /**
     * What is said before the words of the document.
     *
     * @param array $line Line of the reading.
     * @return string Empty for normal text.
     */
    private static function announcement(array $line): string {
        $isempty = $line['text'] === '';
        return match ($line['kind']) {
            reading::SLIDE => get_string($isempty ? 'say_slideempty' : 'say_slide', 'local_docmender', $line['number']),
            reading::HEADING => get_string('say_heading', 'local_docmender', $line['number']),
            reading::PICTURE => get_string($isempty ? 'say_pictureempty' : 'say_picture', 'local_docmender'),
            reading::TABLE => get_string('say_table', 'local_docmender', $line['number']),
            reading::PLAINTABLE => get_string('say_plaintable', 'local_docmender', $line['number']),
            reading::MEDIA => get_string('say_media', 'local_docmender'),
            default => '',
        };
    }
}
