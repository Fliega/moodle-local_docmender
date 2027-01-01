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

namespace local_docmender\local;

/**
 * Puts a mended file in the place of the old one, and takes it back.
 *
 * The original is stored before anything else happens. The content is compared right before the change, under a lock:
 * when somebody has uploaded another version in the meantime, nothing happens.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replacer {
    /** @var int Mended files up to this size are checked right after they have been replaced. */
    private const CHECKATONCE = 2097152;

    /** @var int The mended file is in use. */
    public const REPLACED = 0;

    /** @var int The original is in use again. */
    public const UNDONE = 1;

    /** @var int The original has been deleted after its time. */
    public const EXPIRED = 2;

    /** @var int Seconds to wait for somebody who changes the same file. */
    private const WAIT = 10;

    /**
     * Replaces a file.
     *
     * @param int $fileid The file in the course.
     * @param string $expected Content that was checked.
     * @param \stored_file $new The mended file.
     * @param array[] $changes Changes in words, each with what, where and value.
     * @param int $jobid Mass job, 0 for a single file.
     * @return int Number of the change.
     * @throws refused_exception
     */
    public static function replace(int $fileid, string $expected, \stored_file $new, array $changes, int $jobid = 0): int {
        global $DB, $USER;
        $file = get_file_storage()->get_file_by_id($fileid);
        $lock = self::lock($file ? $file->get_pathnamehash() : '');
        try {
            // Read again: the lock may have taken some seconds.
            $file = get_file_storage()->get_file_by_id($fileid);
            $place = self::editable($file);
            if ($file->get_contenthash() !== $expected) {
                throw new refused_exception('changed');
            }
            if ($new->get_contenthash() === $expected) {
                throw new refused_exception('same');
            }
            $transaction = $DB->start_delegated_transaction();
            $change = (object) [
                'courseid' => $place->course->id,
                'contextid' => $place->context->id,
                'jobid' => $jobid,
                'pathnamehash' => $file->get_pathnamehash(),
                'filename' => $file->get_filename(),
                'oldhash' => $expected,
                'newhash' => $new->get_contenthash(),
                'changes' => json_encode($changes),
                'userid' => $USER->id,
                'state' => self::REPLACED,
                'timecreated' => time(),
                'timeexpires' => time() + self::keep_days() * DAYSECS,
            ];
            $change->id = $DB->insert_record('local_docmender_change', $change);
            get_file_storage()->create_file_from_storedfile([
                'contextid' => \context_course::instance($place->course->id)->id,
                'component' => 'local_docmender',
                'filearea' => 'original',
                'itemid' => $change->id,
                'filepath' => '/',
            ], $file);
            $file->replace_file_with($new);
            $file->set_timemodified(time());
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        $place->refresh();
        requests::follow((int) $place->course->id);
        self::trigger(\local_docmender\event\file_replaced::class, $change, $place);
        return (int) $change->id;
    }

    /**
     * Checks a file that has just been put in place, so that the list shows at once what is left.
     *
     * Called after the change is noted: a check that fails must not cost the way back. Larger files wait for the task.
     *
     * @param \stored_file $file The mended file.
     */
    public static function look_at(\stored_file $file): void {
        if ($file->get_filesize() > self::CHECKATONCE) {
            return;
        }
        try {
            checker::check($file);
        } catch (\Exception $e) {
            debugging('The mended file could not be checked: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Brings the original back.
     *
     * @param \stdClass $change Row of the change.
     * @throws refused_exception
     */
    public static function undo(\stdClass $change): void {
        global $DB;
        $lock = self::lock($change->pathnamehash);
        try {
            $change = $DB->get_record('local_docmender_change', ['id' => $change->id]);
            $original = $change ? self::original($change) : null;
            if (!$original || (int) $change->state !== self::REPLACED) {
                throw new refused_exception('expired');
            }
            $file = get_file_storage()->get_file_by_hash($change->pathnamehash);
            $place = self::editable($file);
            if ($file->get_contenthash() !== $change->newhash) {
                throw new refused_exception('changed');
            }
            $transaction = $DB->start_delegated_transaction();
            $file->replace_file_with($original);
            $file->set_timemodified(time());
            $DB->update_record('local_docmender_change', (object) [
                'id' => $change->id,
                'state' => self::UNDONE,
                'timeundone' => time(),
            ]);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        $place->refresh();
        requests::reopen($change);
        self::trigger(\local_docmender\event\file_restored::class, $change, $place);
    }

    /**
     * The stored original of a change.
     *
     * @param \stdClass $change Row of the change.
     * @return \stored_file|null
     */
    public static function original(\stdClass $change): ?\stored_file {
        $context = \context_course::instance($change->courseid, IGNORE_MISSING);
        $files = $context ? get_file_storage()->get_area_files(
            $context->id,
            'local_docmender',
            'original',
            $change->id,
            'id',
            false
        ) : [];
        return $files ? reset($files) : null;
    }

    /**
     * Whether the current person may see and take back a change.
     *
     * @param \stdClass $change Row of the change.
     * @return bool
     */
    public static function may_see(\stdClass $change): bool {
        $context = \context::instance_by_id($change->contextid, IGNORE_MISSING);
        $course = \context_course::instance($change->courseid, IGNORE_MISSING);
        if (!$course || !has_capability('local/docmender:mend', $course)) {
            return false;
        }
        // When the activity has been deleted, the original can still be downloaded by those who manage the course.
        return $context && $context->contextlevel == CONTEXT_MODULE
            ? has_capability('moodle/course:manageactivities', $context)
            : has_capability('moodle/course:update', $course);
    }

    /**
     * Deletes originals whose time is over.
     *
     * @return int Number of deleted originals.
     */
    public static function expire(): int {
        global $DB;
        $select = 'state <> :expired AND timeexpires < :now';
        $params = ['expired' => self::EXPIRED, 'now' => time()];
        $changes = $DB->get_records_select('local_docmender_change', $select, $params, 'id', '*', 0, 2000);
        foreach ($changes as $change) {
            self::original($change)?->delete();
            $DB->set_field('local_docmender_change', 'state', self::EXPIRED, ['id' => $change->id]);
        }
        return count($changes);
    }

    /**
     * Days an original is kept.
     *
     * @return int
     */
    public static function keep_days(): int {
        return max(7, (int) (get_config('local_docmender', 'keepdays') ?: 365));
    }

    /**
     * Place of a file that the current person may change.
     *
     * @param \stored_file|bool $file The file.
     * @return place
     * @throws refused_exception
     */
    private static function editable(\stored_file|bool $file): place {
        $place = place::of($file);
        if (!$place) {
            throw new refused_exception('gone');
        }
        if (!$place->may_edit()) {
            throw new refused_exception('forbidden');
        }
        return $place;
    }

    /**
     * Keeps others away from a file.
     *
     * @param string $pathnamehash Place of the file.
     * @return \core\lock\lock
     * @throws refused_exception
     */
    private static function lock(string $pathnamehash): \core\lock\lock {
        if ($pathnamehash === '') {
            throw new refused_exception('gone');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_docmender')->get_lock('file' . $pathnamehash, self::WAIT);
        if (!$lock) {
            throw new refused_exception('busy');
        }
        return $lock;
    }

    /**
     * Writes an event.
     *
     * @param string $class Class of the event.
     * @param \stdClass $change Row of the change.
     * @param place $place The place.
     */
    private static function trigger(string $class, \stdClass $change, place $place): void {
        $class::create([
            'objectid' => $change->id,
            'context' => $place->context,
            'courseid' => $place->course->id,
            'other' => ['filename' => $change->filename],
        ])->trigger();
    }
}
