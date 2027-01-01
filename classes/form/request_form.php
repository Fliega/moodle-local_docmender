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

namespace local_docmender\form;

use local_docmender\local\requests;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form for learners who need a better version of a file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('selectgroups', 'file', get_string('askfile', 'local_docmender'), $this->_customdata['choices']);
        $reasons = [];
        foreach (requests::REASONS as $reason) {
            $reasons[$reason] = get_string('reason_' . $reason, 'local_docmender');
        }
        $mform->addElement('select', 'reason', get_string('askreason', 'local_docmender'), $reasons);
        $mform->addElement('textarea', 'message', get_string('askmessage', 'local_docmender'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('message', PARAM_RAW_TRIMMED);
        $long = get_string('maximumchars', '', requests::MAXTEXT);
        $mform->addRule('message', $long, 'maxlength', requests::MAXTEXT, 'client');
        $mform->addElement('advcheckbox', 'named', '', get_string('asknamed', 'local_docmender'));
        $mform->addElement('static', 'note', '', get_string('asknote', 'local_docmender'));
        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'cm', $this->_customdata['cmid']);
        $mform->setType('cm', PARAM_INT);
        $this->add_action_buttons(false, get_string('asksend', 'local_docmender'));
    }
}
