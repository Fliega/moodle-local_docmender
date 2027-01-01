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

namespace local_docmender\task;

use local_docmender\local\figures;

/**
 * Counts the files of all courses once a day, for the overview.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class count_files extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('taskcount', 'local_docmender');
    }

    #[\Override]
    public function execute(): void {
        raise_memory_limit(MEMORY_HUGE);
        mtrace(figures::collect() . ' courses counted.');
    }
}
