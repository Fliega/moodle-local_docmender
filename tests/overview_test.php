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

use local_docmender\local\checker;
use local_docmender\local\figures;
use local_docmender\output\overview;
use local_docmender\task\count_files;
use local_docmender\task\remind;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/samples.php');

/**
 * Tests for the figures of a category and the monthly reminder.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\figures
 * @covers     \local_docmender\output\overview
 * @covers     \local_docmender\task\count_files
 * @covers     \local_docmender\task\remind
 * @covers     \local_docmender\observer
 */
final class overview_test extends \advanced_testcase {
    /** @var int A Wednesday. */
    private const WEDNESDAY = 1799236800;

    /** @var \stdClass[] Courses by short name. */
    private array $courses = [];

    /** @var \core_course_category[] Categories by name. */
    private array $categories = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock_clock_with_frozen(self::WEDNESDAY);
        $generator = $this->getDataGenerator();
        $science = $generator->create_category(['name' => 'Science & more']);
        $biology = $generator->create_category(['name' => 'Biology', 'parent' => $science->id]);
        $arts = $generator->create_category(['name' => 'Arts']);
        $this->categories = ['science' => $science, 'biology' => $biology, 'arts' => $arts];
        foreach (['CELL' => $biology, 'PHYS' => $science, 'ART' => $arts] as $name => $category) {
            $values = ['shortname' => $name, 'fullname' => '=Course & ' . $name, 'category' => $category->id];
            $this->courses[$name] = $generator->create_course($values + ['startdate' => self::WEDNESDAY - WEEKSECS]);
        }
        $files = [
            samples::resource($generator, $this->courses['CELL']->id, 'word', 'Rules.docx'),
            samples::resource($generator, $this->courses['CELL']->id, 'slides', 'Cells.pptx'),
            samples::resource($generator, $this->courses['PHYS']->id, 'word', 'Rules.docx'),
        ];
        array_map(checker::check(...), $files);
        // A file that is not checked yet, and a learner's work, which is never counted.
        samples::resource($generator, $this->courses['ART']->id, 'pdf', 'Poem.pdf');
        $assign = $generator->create_module('assign', ['course' => $this->courses['ART']->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($assign->cmid)->id,
            'component' => 'assignsubmission_file',
            'filearea' => 'submission_files',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'Essay.docx',
        ], 'x');
    }

    /**
     * Figures of a category as the current person sees them.
     *
     * @param string $name Name of the category, empty for the site.
     * @return figures
     */
    private function figures(string $name = ''): figures {
        return new figures($name === '' ? \context_system::instance() : $this->categories[$name]->get_context());
    }

    /**
     * Files are counted once for each course, and again each day without new rows.
     */
    public function test_collect(): void {
        global $DB;
        $this->expectOutputRegex('/3 courses counted/');
        (new count_files())->execute();
        $this->assertSame(3, figures::collect());
        $this->assertSame(3, $DB->count_records('local_docmender_week'));
        $row = $DB->get_record('local_docmender_week', ['courseid' => $this->courses['CELL']->id]);
        $this->assertEquals([2, 2, 0, 2], [$row->files, $row->checked, $row->clean, $row->mendable]);
        $this->assertGreaterThan(2, $row->barriers);
        $this->assertGreaterThan(1, json_decode($row->kinds, true)['picturenoalt']);
        $row = $DB->get_record('local_docmender_week', ['courseid' => $this->courses['ART']->id]);
        $this->assertEquals([1, 0, 0], [$row->files, $row->checked, $row->barriers]);
        $this->assertNull(figures::share($row));
        $monday = (new \DateTimeImmutable('@' . $row->week))->setTimezone(\core_date::get_server_timezone_object());
        $this->assertSame('Monday 00:00', $monday->format('l H:i'));
        // The last file of a course is deleted, and another course as well.
        get_file_storage()->delete_area_files(
            \context_module::instance(array_key_first(get_fast_modinfo($this->courses['PHYS'])->get_cms()))->id
        );
        delete_course($this->courses['ART'], false);
        $this->assertSame(1, figures::collect());
        $this->assertSame(1, $DB->count_records('local_docmender_week'));
    }

    /**
     * Sums for the site and for a category with all categories below it.
     */
    public function test_sums(): void {
        global $DB;
        figures::collect();
        $sum = static fn(figures $figures): \stdClass => $figures->weeks()[figures::latest()];
        $site = $sum($this->figures());
        $this->assertEquals([3, 4, 3], [$site->courses, $site->files, $site->checked]);
        $this->assertEquals(2, $sum($this->figures('science'))->courses);
        $this->assertEquals(1, $sum($this->figures('biology'))->courses);
        $this->assertSame(0, $this->figures()->reached(80));
        $DB->set_field('local_docmender_week', 'clean', 2, ['courseid' => $this->courses['CELL']->id]);
        $this->assertSame(1, $this->figures()->reached(100));
        $this->assertSame(1, $this->figures('science')->reached(80));
        $this->assertSame(0, $this->figures('arts')->reached(0));
        $kinds = $this->figures('science')->kinds(2);
        $this->assertCount(2, $kinds);
        $this->assertGreaterThanOrEqual(end($kinds)['number'], reset($kinds)['number']);
        $names = function (string $order, string $search): array {
            $rows = self::closing($this->figures()->courses($order, $search));
            return array_column(iterator_to_array($rows), 'shortname');
        };
        $this->assertSame(['ART', 'CELL', 'PHYS'], $names('name', ''));
        $this->assertSame('CELL', $names('barriers', '')[0]);
        $this->assertSame('CELL', $names('share', '')[2]);
        $this->assertSame(['PHYS'], $names('wrong', 'phys'));
        $this->assertSame([], $names('name', '%'));
        $this->assertSame(1, $this->figures()->count_courses('& PHYS'));
    }

    /**
     * Rows of a recordset that is closed afterwards.
     *
     * @param \moodle_recordset $rows The rows.
     * @return \Generator
     */
    private static function closing(\moodle_recordset $rows): \Generator {
        foreach ($rows as $row) {
            yield $row;
        }
        $rows->close();
    }

    /**
     * Somebody who may not see hidden courses does not see their figures.
     */
    public function test_hidden_courses(): void {
        global $DB;
        figures::collect();
        $DB->set_field('course', 'visible', 0, ['id' => $this->courses['CELL']->id]);
        $this->assertSame(3, $this->figures()->count_courses(''));
        $user = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/docmender:viewoverview', CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $user->id, \context_system::instance());
        $this->setUser($user);
        $this->assertSame(2, $this->figures()->count_courses(''));
        $this->assertSame(0, $this->figures('biology')->count_courses(''));
        $this->assertSame([], $this->figures('biology')->weeks());
        $this->assertSame([], $this->figures('biology')->kinds(5));
    }

    /**
     * Only a manager of the category has the right, not a teacher.
     */
    public function test_rights(): void {
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->courses['CELL'], 'editingteacher');
        $manager = $generator->create_user();
        $context = $this->categories['science']->get_context();
        role_assign($GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, $context);
        $right = 'local/docmender:viewoverview';
        $this->assertFalse(has_capability($right, \context_course::instance($this->courses['CELL']->id), $teacher));
        $this->assertTrue(has_capability($right, $this->categories['biology']->get_context(), $manager));
        $this->assertFalse(has_capability($right, $this->categories['arts']->get_context(), $manager));
        $this->assertFalse(has_capability($right, \context_system::instance(), $manager));
    }

    /**
     * What the page shows, with a comparison to four weeks ago.
     */
    public function test_page(): void {
        global $DB, $PAGE;
        $url = new \moodle_url('/local/docmender/overview.php');
        $PAGE->set_url($url);
        $output = $PAGE->get_renderer('core');
        $page = fn(): overview => new overview(\context_system::instance(), $this->figures(), $url, 'barriers', '', 0);
        $this->assertFalse($page()->export_for_template($output)['hasfigures']);
        figures::collect();
        $data = $page()->export_for_template($output);
        $this->assertSame('', $data['chart']);
        $this->assertStringContainsString('0% of the files', $data['summary']);
        $this->assertCount(3, $data['rows']);
        $this->assertSame('=Course & CELL', $data['rows'][0]['name']);
        $this->assertSame('', $data['rows'][0]['change']);
        // Four weeks ago there were more barriers, and half of the files had none.
        $row = $DB->get_record('local_docmender_week', ['courseid' => $this->courses['CELL']->id]);
        $row->week = figures::before((int) $row->week);
        $row->barriers += 7;
        $row->clean = 1;
        $DB->insert_record('local_docmender_week', $row);
        $data = $page()->export_for_template($output);
        $this->assertStringContainsString('Four weeks ago it was 50%', $data['summary']);
        $this->assertSame('7 fewer than four weeks ago', $data['rows'][0]['changetext']);
        $this->assertSame('−7', $data['rows'][0]['change']);
        $this->assertNotSame('', $data['chart']);
        $this->assertStringContainsString('goal of 80%: 0 of 3', $data['goal']);
        set_config('goal', 0, 'local_docmender');
        $this->assertSame('', $page()->export_for_template($output)['goal']);
        $html = $output->render_from_template('local_docmender/overview', $data);
        $this->assertStringContainsString('=Course &amp; CELL', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Weeks start on Monday, also when the clock has changed in between.
     */
    public function test_weeks_and_summer_time(): void {
        $this->setTimezone('Europe/Zurich');
        $this->mock_clock_with_frozen((new \DateTimeImmutable('2027-04-05 10:00 Europe/Zurich'))->getTimestamp());
        $zone = new \DateTimeZone('Europe/Zurich');
        $text = static fn(int $time): string => (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d H:i');
        $this->assertSame('2027-04-05 00:00', $text(figures::week()));
        $this->assertSame('2027-03-08 00:00', $text(figures::before(figures::week())));
        $this->assertSame(figures::week(4), figures::before(figures::week()));
    }

    /**
     * Old weeks are deleted.
     */
    public function test_old_weeks(): void {
        global $DB;
        $old = ['courseid' => $this->courses['CELL']->id, 'week' => figures::week(200), 'kinds' => '{}'];
        $DB->insert_record('local_docmender_week', $old);
        figures::collect();
        $this->assertFalse($DB->record_exists('local_docmender_week', ['week' => $old['week']]));
    }

    /**
     * One message for each teacher, only when it is switched on, and only about courses that are going on.
     */
    public function test_reminder(): void {
        global $DB;
        figures::collect();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->courses['CELL'], 'editingteacher');
        $generator->enrol_user($teacher->id, $this->courses['PHYS']->id, 'editingteacher');
        $generator->enrol_user($teacher->id, $this->courses['ART']->id, 'editingteacher');
        $generator->create_and_enrol($this->courses['CELL'], 'student');
        $generator->create_and_enrol($this->courses['CELL'], 'editingteacher', ['suspended' => 1]);
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/switched off.*1 teachers reminded/s');
        (new remind())->execute();
        $this->assertSame(0, $sink->count());
        set_config('remind', 1, 'local_docmender');
        (new remind())->execute();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridto);
        $this->assertStringContainsString('=Course & CELL: 2 files', $messages[0]->fullmessage);
        $this->assertStringContainsString('=Course & PHYS: 1 files', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('ART', $messages[0]->fullmessage);
        $this->assertStringContainsString('=Course &amp; CELL', $messages[0]->fullmessagehtml);
        // A course that is over, and a hidden one.
        $sink->clear();
        $DB->set_field('course', 'enddate', self::WEDNESDAY - DAYSECS, ['id' => $this->courses['CELL']->id]);
        $DB->set_field('course', 'visible', 0, ['id' => $this->courses['PHYS']->id]);
        (new remind())->execute();
        $this->assertSame(0, $sink->count());
    }
}
