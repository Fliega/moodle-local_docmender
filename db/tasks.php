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

/**
 * Scheduled tasks.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => \local_docmender\task\check_files::class,
        'minute' => 'R',
        'hour' => '*',
    ],
    [
        'classname' => \local_docmender\task\count_files::class,
        'minute' => 'R',
        'hour' => '4',
    ],
    [
        'classname' => \local_docmender\task\remind::class,
        'minute' => 'R',
        'hour' => '7',
        'day' => '2',
    ],
    [
        'classname' => \local_docmender\task\clean_up::class,
        'minute' => 'R',
        'hour' => '3',
    ],
];
