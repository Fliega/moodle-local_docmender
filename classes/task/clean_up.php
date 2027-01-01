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

use local_docmender\local\checker;
use local_docmender\local\job;
use local_docmender\local\replacer;
use local_docmender\local\requests;

/**
 * Deletes originals whose time is over, and what belongs to deleted files.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean_up extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('taskcleanup', 'local_docmender');
    }

    #[\Override]
    public function execute(): void {
        mtrace(replacer::expire() . ' originals deleted.');
        requests::clean();
        mtrace(job::clean() . ' old jobs deleted.');
        mtrace(checker::clean() . ' results of deleted files removed.');
    }
}
