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
 * Upgrade steps.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Brings the tables of an older version up to date.
 *
 * @param int $oldversion Installed version.
 * @return bool
 */
function xmldb_local_docmender_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();
    $file = __DIR__ . '/install.xml';

    if ($oldversion < 2027010101) {
        // Version 0.1.0 had no tables.
        foreach (['local_docmender_check', 'local_docmender_picture'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $table);
            }
        }
        upgrade_plugin_savepoint(true, 2027010101, 'local', 'docmender');
    }

    if ($oldversion < 2027010102) {
        foreach (['local_docmender_text', 'local_docmender_change'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $table);
            }
        }
        upgrade_plugin_savepoint(true, 2027010102, 'local', 'docmender');
    }

    if ($oldversion < 2027010103) {
        foreach (['local_docmender_job', 'local_docmender_item'] as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $table);
            }
        }
        upgrade_plugin_savepoint(true, 2027010103, 'local', 'docmender');
    }

    if ($oldversion < 2027010105) {
        if (!$dbman->table_exists('local_docmender_request')) {
            $dbman->install_one_table_from_xmldb_file($file, 'local_docmender_request');
        }
        upgrade_plugin_savepoint(true, 2027010105, 'local', 'docmender');
    }

    if ($oldversion < 2027010107) {
        if (!$dbman->table_exists('local_docmender_week')) {
            $dbman->install_one_table_from_xmldb_file($file, 'local_docmender_week');
        }
        upgrade_plugin_savepoint(true, 2027010107, 'local', 'docmender');
    }

    return true;
}
