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

/**
 * The places where teachers put files for learners.
 *
 * It is a list of what is looked at, not of what is left out: a place nobody has thought of could hold work of
 * learners, and that must neither be read nor changed.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filearea {
    /** @var string[][] File areas by component. The introduction of every activity belongs to it as well. */
    private const AREAS = [
        'course' => ['section', 'summary', 'overviewfiles'],
        'mod_assign' => ['intro', 'introattachment', 'activityattachment'],
        'mod_book' => ['intro', 'chapter'],
        'mod_folder' => ['intro', 'content'],
        'mod_label' => ['intro'],
        'mod_lesson' => ['intro', 'page_contents', 'mediafile'],
        'mod_page' => ['intro', 'content'],
        'mod_resource' => ['intro', 'content'],
    ];

    /** @var string[] Other activities, of which only the introduction is looked at. */
    private const INTRO = ['mod_choice', 'mod_data', 'mod_feedback', 'mod_forum', 'mod_glossary', 'mod_h5pactivity', 'mod_lti',
        'mod_quiz', 'mod_scorm', 'mod_url', 'mod_wiki', 'mod_workshop'];

    /** @var string[] Endings of files that are looked at. */
    public const EXTENSIONS = ['docx', 'docm', 'dotx', 'dotm', 'pptx', 'pptm', 'ppsx', 'ppsm', 'potx', 'potm', 'xlsx', 'xlsm',
        'xltx', 'xltm', 'odt', 'ott', 'odp', 'otp', 'ods', 'ots', 'pdf', 'doc', 'dot', 'ppt', 'pps', 'xls', 'rtf'];

    /**
     * Condition for the table of files.
     *
     * @param string $alias Alias of the table.
     * @return array SQL and its parameters.
     */
    public static function sql(string $alias): array {
        global $DB;
        $conditions = [];
        $params = [];
        $number = 0;
        foreach (self::AREAS + array_fill_keys(self::INTRO, ['intro']) as $component => $areas) {
            [$in, $inparams] = $DB->get_in_or_equal($areas, SQL_PARAMS_NAMED, 'dcmarea' . $number . 'x');
            $conditions[] = "($alias.component = :dcmcomponent$number AND $alias.filearea $in)";
            $params += $inparams + ['dcmcomponent' . $number => $component];
            $number++;
        }
        $types = [];
        foreach (self::EXTENSIONS as $extension) {
            $types[] = $DB->sql_like($alias . '.filename', ':dcmtype' . $number, false);
            $params['dcmtype' . $number++] = '%.' . $extension;
        }
        $sql = "($alias.filesize > 0 AND (" . implode(' OR ', $conditions) . ') AND (' . implode(' OR ', $types) . '))';
        return [$sql, $params];
    }

    /**
     * Whether a file lies in one of the places.
     *
     * @param \stored_file $file The file.
     * @return bool
     */
    public static function covers(\stored_file $file): bool {
        $areas = self::AREAS[$file->get_component()] ?? (in_array($file->get_component(), self::INTRO, true) ? ['intro'] : []);
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        return in_array($file->get_filearea(), $areas, true) && in_array($extension, self::EXTENSIONS, true);
    }
}
