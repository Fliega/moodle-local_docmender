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

namespace local_docmender;

use local_docmender\local\memory;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the backup of a course.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_local_docmender_plugin
 * @covers     \restore_local_docmender_plugin
 * @covers     \local_docmender\local\memory
 */
final class backup_test extends \advanced_testcase {
    /** @var string SHA1 of a picture. */
    private const CELL = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var string SHA1 of another picture. */
    private const LOGO = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    /**
     * Makes a backup of a course and unpacks it.
     *
     * @param \stdClass $course The course.
     * @return string Name of the folder.
     */
    private function save(\stdClass $course): string {
        global $USER;
        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $controller->execute_plan();
        $file = $controller->get_results()['backup_destination'];
        $controller->destroy();
        $folder = 'docmender' . random_string(8);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($folder));
        return $folder;
    }

    /**
     * Restores a backup.
     *
     * @param string $folder Name of the folder.
     * @param int $courseid An existing course, or 0 for a new one.
     * @return int The course.
     */
    private function load(string $folder, int $courseid = 0): int {
        global $USER;
        $target = $courseid ? \backup::TARGET_EXISTING_ADDING : \backup::TARGET_NEW_COURSE;
        $courseid = $courseid ?: \restore_dbops::create_new_course('Copy', 'copy' . random_string(5), 1);
        $controller = new \restore_controller(
            $folder,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            $target
        );
        if ($target === \backup::TARGET_EXISTING_ADDING) {
            // Moodle reads data of the course itself only when its settings are restored too.
            $controller->get_plan()->get_setting('overwrite_conf')->set_value(true);
        }
        $this->assertTrue($controller->execute_precheck());
        $controller->execute_plan();
        $controller->destroy();
        return $courseid;
    }

    /**
     * The descriptions are in the copy, and what the course knows already stays.
     */
    public function test_copy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $memory = new memory((int) $course->id);
        $memory->save(self::CELL, 'A & B, p<0.05, الخلية');
        $memory->save(self::LOGO, '');
        $this->setAdminUser();
        $folder = $this->save($course);
        $copy = $this->load($folder);
        $this->assertSame('A & B, p<0.05, الخلية', (new memory($copy))->get(self::CELL));
        $this->assertSame('', (new memory($copy))->get(self::LOGO));
        $this->assertEquals($teacher->id, $DB->get_field('local_docmender_text', 'userid', [
            'courseid' => $copy,
            'picturehash' => self::CELL,
        ]));
        $other = $this->getDataGenerator()->create_course();
        (new memory((int) $other->id))->save(self::CELL, 'Own words');
        $this->load($this->save($course), (int) $other->id);
        $this->assertSame('Own words', (new memory((int) $other->id))->get(self::CELL));
        $this->assertSame('', (new memory((int) $other->id))->get(self::LOGO));
    }

    /**
     * A backup somebody has changed by hand brings nothing that the pages would not accept.
     */
    public function test_edited_backup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $memory = new memory((int) $course->id);
        $memory->save(self::CELL, 'First');
        $memory->save(self::LOGO, 'Second');
        $folder = $this->save($course);
        $path = make_backup_temp_directory($folder) . '/course/course.xml';
        $xml = file_get_contents($path);
        $this->assertStringContainsString(self::CELL, $xml);
        $xml = str_replace([self::CELL, 'Second'], ['../../config', str_repeat('x', 9000) . "\n\nend"], $xml);
        file_put_contents($path, $xml);
        $copy = $this->load($folder);
        $rows = $DB->get_records('local_docmender_text', ['courseid' => $copy]);
        $this->assertCount(1, $rows);
        $this->assertLessThanOrEqual(memory::MAXLENGTH, \core_text::strlen(reset($rows)->description));
    }
}
