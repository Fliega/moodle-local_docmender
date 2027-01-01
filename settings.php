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
 * Settings of the plugin and the link to the overview.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('reports', new admin_externalpage(
    'local_docmender_overview',
    new lang_string('overview', 'local_docmender'),
    new moodle_url('/local/docmender/overview.php'),
    'local/docmender:viewoverview'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_docmender', new lang_string('pluginname', 'local_docmender'));
    $ADMIN->add('localplugins', $settings);
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configselect(
            'local_docmender/goal',
            new lang_string('goal', 'local_docmender'),
            new lang_string('goal_desc', 'local_docmender'),
            80,
            [0 => new lang_string('nogoal', 'local_docmender')]
                + array_combine(range(50, 100, 5), array_map(static fn(int $share): string => $share . '%', range(50, 100, 5)))
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_docmender/uploadnote',
            new lang_string('setuploadnote', 'local_docmender'),
            new lang_string('setuploadnote_desc', 'local_docmender'),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_docmender/remind',
            new lang_string('setremind', 'local_docmender'),
            new lang_string('setremind_desc', 'local_docmender'),
            0
        ));
        $days = [30, 90, 180, 365, 730, 1095];
        $settings->add(new admin_setting_configselect(
            'local_docmender/keepdays',
            new lang_string('setkeepdays', 'local_docmender'),
            new lang_string('setkeepdays_desc', 'local_docmender'),
            365,
            array_combine($days, array_map(static fn(int $number): string => get_string('numdays', 'core', $number), $days))
        ));
        $minutes = [2, 5, 10, 20, 40];
        $names = array_map(static fn(int $number): string => get_string('numminutes', 'core', $number), $minutes);
        $settings->add(new admin_setting_configselect(
            'local_docmender/minutes',
            new lang_string('setminutes', 'local_docmender'),
            new lang_string('setminutes_desc', 'local_docmender'),
            10,
            array_combine($minutes, $names)
        ));
    }
}
