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

namespace local_docmender\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Who replaced a file, described a picture or asked for a better version. Work for the course stays when a person is
 * deleted, only the name is taken out. Requests are deleted.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string Table with the requests. It also names the teacher who answered. */
    private const REQUESTS = 'local_docmender_request';

    /** @var string[][] Columns that are exported, by table. Each table has the columns courseid and userid. */
    private const TABLES = [
        'local_docmender_change' => ['filename', 'changes', 'timecreated', 'timeundone'],
        'local_docmender_text' => ['description', 'timemodified'],
        'local_docmender_job' => ['kinds', 'timecreated'],
        'local_docmender_request' => ['filename', 'reason', 'message', 'named', 'state', 'answer', 'timecreated', 'timeclosed'],
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        foreach (self::TABLES as $table => $columns) {
            $fields = [];
            foreach (['userid', ...$columns] as $column) {
                $fields[$column] = "privacy:metadata:$table:$column";
            }
            if ($table === self::REQUESTS) {
                $fields['userclosed'] = "privacy:metadata:$table:userclosed";
            }
            $collection->add_database_table($table, $fields, "privacy:metadata:$table");
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (array_keys(self::TABLES) as $table) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {{$table}} t ON t.courseid = ctx.instanceid AND ctx.contextlevel = :level
                     WHERE t.userid = :userid";
            $list->add_from_sql($sql, ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_docmender_request} r ON r.courseid = ctx.instanceid AND ctx.contextlevel = :level
                 WHERE r.userclosed = :userid";
        $list->add_from_sql($sql, ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        $sql = "SELECT contextid FROM {files} WHERE component = :component AND filearea = :area AND userid = :userid";
        $list->add_from_sql($sql, ['component' => 'local_docmender', 'area' => 'original', 'userid' => $userid]);
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (array_keys(self::TABLES) as $table) {
            $sql = "SELECT userid FROM {{$table}} WHERE courseid = :courseid AND userid > 0";
            $userlist->add_from_sql('userid', $sql, ['courseid' => $context->instanceid]);
        }
        $sql = "SELECT userclosed FROM {local_docmender_request} WHERE courseid = :courseid AND userclosed > 0";
        $userlist->add_from_sql('userclosed', $sql, ['courseid' => $context->instanceid]);
        $sql = "SELECT userid
                  FROM {files}
                 WHERE contextid = :contextid AND component = :component AND filearea = :area AND userid > 0";
        $params = ['contextid' => $context->id, 'component' => 'local_docmender', 'area' => 'original'];
        $userlist->add_from_sql('userid', $sql, $params);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            foreach (self::TABLES as $table => $columns) {
                $conditions = ['courseid' => $context->instanceid, 'userid' => $userid];
                $rows = $DB->get_records($table, $conditions, 'id', 'id, ' . implode(', ', $columns));
                foreach ($rows as $row) {
                    unset($row->id);
                    foreach (['timecreated', 'timemodified', 'timeundone', 'timeclosed'] as $time) {
                        if (isset($row->$time)) {
                            $row->$time = $row->$time ? transform::datetime($row->$time) : null;
                        }
                    }
                }
                if ($rows) {
                    $path = [get_string('pluginname', 'local_docmender'), get_string("privacy:metadata:$table", 'local_docmender')];
                    writer::with_context($context)->export_data($path, (object) ['rows' => array_values($rows)]);
                }
            }
            self::export_answers($context, $userid);
            self::export_originals($context, $userid);
        }
    }

    /**
     * Exports what a teacher has answered. The words and the name of the learner are not theirs.
     *
     * @param \context_course $context The course.
     * @param int $userid The teacher.
     */
    private static function export_answers(\context_course $context, int $userid): void {
        global $DB;
        $conditions = ['courseid' => $context->instanceid, 'userclosed' => $userid];
        $rows = [];
        foreach ($DB->get_records(self::REQUESTS, $conditions, 'id', 'id, filename, answer, timeclosed') as $row) {
            $row->timeclosed = transform::datetime($row->timeclosed);
            unset($row->id);
            $rows[] = $row;
        }
        if ($rows) {
            $name = get_string('privacy:metadata:local_docmender_request:userclosed', 'local_docmender');
            $path = [get_string('pluginname', 'local_docmender'), $name];
            writer::with_context($context)->export_data($path, (object) ['rows' => $rows]);
        }
    }

    /**
     * Exports the originals of files a person has uploaded.
     *
     * @param \context_course $context The course.
     * @param int $userid The person.
     */
    private static function export_originals(\context_course $context, int $userid): void {
        $path = [get_string('pluginname', 'local_docmender'), get_string('privacy:metadata:core_files', 'local_docmender')];
        $files = get_file_storage()->get_area_files($context->id, 'local_docmender', 'original', false, 'id', false);
        foreach ($files as $file) {
            if ((int) $file->get_userid() === $userid) {
                writer::with_context($context)->export_file([...$path, $file->get_itemid()], $file);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \context_course) {
            self::forget($context, null);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::forget($context, [$contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course && $userlist->get_userids()) {
            self::forget($context, $userlist->get_userids());
        }
    }

    /**
     * Takes people out of the rows of a course.
     *
     * @param \context_course $context The course.
     * @param int[]|null $userids The people, or nothing for all.
     */
    private static function forget(\context_course $context, ?array $userids): void {
        global $DB;
        [$in, $params] = $userids === null ? ['> 0', []] : $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $conditions = ['courseid' => $context->instanceid] + $params;
        // A request is the personal matter of a learner, so nothing of it stays.
        $DB->delete_records_select('local_docmender_request', "courseid = :courseid AND userid $in", $conditions);
        $DB->set_field_select('local_docmender_request', 'userclosed', 0, "courseid = :courseid AND userclosed $in", $conditions);
        foreach (array_keys(self::TABLES) as $table) {
            $DB->set_field_select($table, 'userid', 0, "courseid = :courseid AND userid $in", $conditions);
        }
        $select = "contextid = :contextid AND component = :component AND filearea = :area AND userid $in";
        $conditions = ['contextid' => $context->id, 'component' => 'local_docmender', 'area' => 'original'] + $params;
        // The name of the author goes first: afterwards nobody knows whose file it was.
        $DB->set_field_select('files', 'author', null, $select, $conditions);
        $DB->set_field_select('files', 'userid', null, $select, $conditions);
    }
}
