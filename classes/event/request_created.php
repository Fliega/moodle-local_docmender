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

namespace local_docmender\event;

/**
 * A learner has asked for a better version of a file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_created extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['objecttable'] = 'local_docmender_request';
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event_request', 'local_docmender');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' has asked for a better version of a file. "
            . "The request has the id '$this->objectid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/local/docmender/requests.php', ['id' => $this->courseid]);
    }
}
