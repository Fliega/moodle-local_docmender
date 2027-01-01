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

use local_docmender\local\document\repair;
use local_docmender\local\document\unreadable_exception;

/**
 * Mass work on the files of a course in three steps: plan, show, replace. Nothing is replaced before a person has seen
 * the plan, and the whole job can be taken back.
 *
 * The work is done in portions, in the request of the person and by a task, whoever comes first.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job {
    /** @var int The files are being read. */
    public const PLANNING = 0;

    /** @var int The plan is ready, a person has to decide. */
    public const READY = 1;

    /** @var int The files are being replaced. */
    public const WORKING = 2;

    /** @var int All is done. */
    public const FINISHED = 3;

    /** @var int The originals are being brought back. */
    public const UNDOING = 4;

    /** @var int The originals are back. */
    public const UNDONE = 5;

    /** @var int File not looked at yet. */
    public const WAITING = 0;

    /** @var int There is a plan for the file. */
    public const PLANNED = 1;

    /** @var int Nothing to do, or left out by the person. */
    public const SKIPPED = 2;

    /** @var int The file is replaced. */
    public const REPLACED = 3;

    /** @var int It was not possible. */
    public const REFUSED = 4;

    /** @var int The original is back. */
    public const RETURNED = 5;

    /** @var string[] Kinds that are safe enough to be chosen from the start. */
    public const SAFE = [repair::TITLE, repair::LANGUAGE, repair::SLIDETITLE, repair::PICTURE];

    /** @var string[] All kinds that need no answer for each single place. */
    public const KINDS = [...self::SAFE, repair::TABLEHEADER, repair::HEADING, repair::ENCODING];

    /** @var int Most files of one job. */
    public const MAXFILES = 1000;

    /** @var int Files of a trial. */
    public const TRIAL = 3;

    /** @var int Seconds to wait when somebody else works on the job. */
    private const WAIT = 5;

    /**
     * Constructor.
     *
     * @param \stdClass $row Row of the job.
     */
    public function __construct(
        /** @var \stdClass Row of the job. */
        public readonly \stdClass $row
    ) {
    }

    /**
     * Creates a job.
     *
     * @param int $courseid The course.
     * @param int[] $fileids The files. Files of other courses or without the right to change them are left out.
     * @param string[] $kinds Kinds of repairs.
     * @return self|null Nothing when no file is left.
     */
    public static function create(int $courseid, array $fileids, array $kinds): ?self {
        global $DB, $USER;
        $kinds = array_values(array_intersect(self::KINDS, $kinds));
        $items = [];
        foreach (array_slice(array_unique($fileids), 0, self::MAXFILES) as $fileid) {
            $file = get_file_storage()->get_file_by_id((int) $fileid);
            $place = place::of($file);
            if ($place && (int) $place->course->id === $courseid && $place->may_edit()) {
                $items[] = (object) [
                    'fileid' => $file->get_id(),
                    'filename' => $file->get_filename(),
                    'contenthash' => $file->get_contenthash(),
                    'state' => self::WAITING,
                ];
            }
        }
        if (!$items || !$kinds) {
            return null;
        }
        $row = (object) [
            'courseid' => $courseid,
            'userid' => $USER->id,
            'state' => self::PLANNING,
            'kinds' => implode(',', $kinds),
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $row->id = $DB->insert_record('local_docmender_job', $row);
        foreach ($items as $item) {
            $item->jobid = $row->id;
        }
        $DB->insert_records('local_docmender_item', $items);
        $transaction->allow_commit();
        \local_docmender\task\run_job::queue((int) $row->id, (int) $USER->id);
        return new self($row);
    }

    /**
     * Loads a job of a course. Each teacher sees only their own jobs.
     *
     * @param int $id The job.
     * @param int $courseid The course.
     * @return self
     */
    public static function load(int $id, int $courseid): self {
        global $DB, $USER;
        $conditions = ['id' => $id, 'courseid' => $courseid, 'userid' => $USER->id];
        return new self($DB->get_record('local_docmender_job', $conditions, '*', MUST_EXIST));
    }

    /**
     * Files of the job.
     *
     * @return \stdClass[]
     */
    public function items(): array {
        global $DB;
        return $DB->get_records('local_docmender_item', ['jobid' => $this->row->id], 'id');
    }

    /**
     * Number of files by state.
     *
     * @return int[]
     */
    public function numbers(): array {
        global $DB;
        $sql = 'SELECT state, COUNT(*) AS number FROM {local_docmender_item} WHERE jobid = ? GROUP BY state';
        return array_map('intval', $DB->get_records_sql_menu($sql, [$this->row->id]));
    }

    /**
     * Whether somebody still has to do or decide something.
     *
     * @return bool
     */
    public function is_open(): bool {
        return $this->is_busy() || (int) $this->row->state === self::READY;
    }

    /**
     * How far the present step is.
     *
     * @return int[] Files that are done and all files of the step.
     */
    public function progress(): array {
        $numbers = $this->numbers();
        $left = [self::PLANNING => self::WAITING, self::WORKING => self::PLANNED, self::UNDOING => self::REPLACED];
        $all = array_sum($numbers);
        return [$all - ($numbers[$left[(int) $this->row->state] ?? -1] ?? 0), $all];
    }

    /**
     * The originals of all planned files, for an own copy of the person.
     *
     * @return \stored_file[] By name in the archive.
     */
    public function originals(): array {
        $files = [];
        foreach ($this->items() as $item) {
            if ((int) $item->state !== self::PLANNED) {
                continue;
            }
            try {
                // The number keeps files with the same name apart.
                $files[sprintf('%04d ', count($files) + 1) . $item->filename] = $this->file($item);
            } catch (refused_exception $e) {
                continue;
            }
        }
        return $files;
    }

    /**
     * The last jobs of the current person in a course.
     *
     * @param int $courseid The course.
     * @return self[]
     */
    public static function recent(int $courseid): array {
        global $DB, $USER;
        $conditions = ['courseid' => $courseid, 'userid' => $USER->id];
        $rows = $DB->get_records('local_docmender_job', $conditions, 'id DESC', '*', 0, 10);
        return array_map(static fn(\stdClass $row): self => new self($row), $rows);
    }

    /**
     * Deletes jobs that nobody can take back any more.
     *
     * @return int Number of deleted jobs.
     */
    public static function clean(): int {
        global $DB;
        $select = 'timemodified < ?';
        $jobs = $DB->get_records_select_menu(
            'local_docmender_job',
            $select,
            [time() - replacer::keep_days() * DAYSECS],
            'id',
            'id, courseid',
            0,
            1000
        );
        $DB->delete_records_list('local_docmender_item', 'jobid', array_keys($jobs));
        $DB->delete_records_list('local_docmender_job', 'id', array_keys($jobs));
        return count($jobs);
    }

    /**
     * Whether there is work that needs no decision.
     *
     * @return bool
     */
    public function is_busy(): bool {
        return in_array((int) $this->row->state, [self::PLANNING, self::WORKING, self::UNDOING], true);
    }

    /**
     * Starts replacing.
     *
     * @param int[] $chosen Items the person has left switched on.
     * @param bool $trial Only the first files, then ask again.
     * @throws refused_exception When the job is being worked on, for example after a double click.
     */
    public function start(array $chosen, bool $trial): void {
        $lock = $this->lock(self::WAIT);
        if (!$lock) {
            throw new refused_exception('busy');
        }
        try {
            if ($this->read_state() !== self::READY) {
                return;
            }
            $number = 0;
            // Read under the lock: a second click must not see files as planned that are replaced already.
            foreach ($this->items() as $item) {
                if ((int) $item->state !== self::PLANNED) {
                    continue;
                }
                $ischosen = in_array((int) $item->id, $chosen, true);
                if ($trial && $ischosen && $number++ < self::TRIAL) {
                    $this->handle($item, fn() => $this->replace($item));
                } else if (!$trial && !$ischosen) {
                    $this->settle($item, self::SKIPPED, 'leftout');
                }
            }
            if (!$trial && $this->move(self::READY, self::WORKING)) {
                \local_docmender\task\run_job::queue((int) $this->row->id, (int) $this->row->userid);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Keeps others away from the job.
     *
     * @param int $seconds Time to wait.
     * @return \core\lock\lock|null
     */
    private function lock(int $seconds): ?\core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('local_docmender');
        return $factory->get_lock('job' . $this->row->id, $seconds) ?: null;
    }

    /**
     * Reads the state again, somebody else may have changed it.
     *
     * @return int
     */
    private function read_state(): int {
        global $DB;
        $this->row->state = (int) $DB->get_field('local_docmender_job', 'state', ['id' => $this->row->id], MUST_EXIST);
        return $this->row->state;
    }

    /**
     * Starts to bring all originals back.
     */
    public function undo(): void {
        if ($this->move(self::FINISHED, self::UNDOING) || $this->move(self::READY, self::UNDOING)) {
            \local_docmender\task\run_job::queue((int) $this->row->id, (int) $this->row->userid);
        }
    }

    /**
     * Works for some seconds.
     *
     * @param int $seconds Time to work.
     * @return bool Whether the step is complete. False also when somebody else is working on it at the moment.
     */
    public function work(int $seconds): bool {
        global $DB;
        $lock = $this->lock(0);
        if (!$lock) {
            return false;
        }
        try {
            $state = $this->read_state();
            $steps = [
                self::PLANNING => [self::WAITING, self::READY, fn(\stdClass $item) => $this->plan($item)],
                self::WORKING => [self::PLANNED, self::FINISHED, fn(\stdClass $item) => $this->replace($item)],
                self::UNDOING => [self::REPLACED, self::UNDONE, fn(\stdClass $item) => $this->bring_back($item)],
            ];
            if (!isset($steps[$state])) {
                return true;
            }
            [$from, $next, $action] = $steps[$state];
            \core_php_time_limit::raise($seconds + 300);
            raise_memory_limit(MEMORY_EXTRA);
            $end = time() + $seconds;
            $conditions = ['jobid' => $this->row->id, 'state' => $from];
            $items = $DB->get_records('local_docmender_item', $conditions, 'id');
            $isready = place::together(function () use ($items, $end, $action): bool {
                foreach ($items as $item) {
                    if (time() >= $end) {
                        return false;
                    }
                    $this->handle($item, fn() => $action($item));
                }
                return true;
            });
            return $isready && $this->move($state, $next);
        } finally {
            $lock->release();
        }
    }

    /**
     * Does one thing with one file and notes how it ended.
     *
     * @param \stdClass $item The file.
     * @param callable $action What to do.
     */
    private function handle(\stdClass $item, callable $action): void {
        // Noted first: a file that ends the process must not stop the job for ever.
        $this->settle($item, self::REFUSED, 'crashed');
        try {
            $action();
        } catch (unreadable_exception $e) {
            $this->settle($item, self::REFUSED, $e->reason);
        } catch (refused_exception $e) {
            $this->settle($item, self::REFUSED, $e->reason);
        } catch (\file_exception $e) {
            $this->settle($item, self::REFUSED, 'missing');
        }
    }

    /**
     * Works out what to change in a file.
     *
     * @param \stdClass $item The file.
     */
    private function plan(\stdClass $item): void {
        $file = $this->file($item);
        $check = checker::check($file);
        if ((int) $check->state === checker::UNREADABLE) {
            $this->settle($item, self::REFUSED, $check->reason);
            return;
        }
        $workbench = new workbench($file, new memory((int) $this->row->courseid));
        if ($workbench->report->signed) {
            $this->settle($item, self::REFUSED, 'signed');
            return;
        }
        $values = $workbench->known_values(explode(',', $this->row->kinds));
        $item->plan = json_encode($values);
        $item->preview = json_encode($workbench->describe($values));
        $this->settle($item, $values ? self::PLANNED : self::SKIPPED, $values ? '' : 'nothing');
    }

    /**
     * Mends a file and puts it in place.
     *
     * @param \stdClass $item The file.
     */
    private function replace(\stdClass $item): void {
        $file = $this->file($item);
        $workbench = new workbench($file);
        $values = json_decode($item->plan, true);
        [$new, $receipt] = $workbench->mend($workbench->repairs($values));
        try {
            if (!$receipt->applied) {
                $this->settle($item, self::SKIPPED, 'nothing');
                return;
            }
            $changes = json_decode($item->preview, true);
            $item->changeid = replacer::replace((int) $item->fileid, $item->contenthash, $new, $changes, (int) $this->row->id);
            $this->settle($item, self::REPLACED, '');
            replacer::look_at($new);
        } finally {
            $new->delete();
        }
    }

    /**
     * Brings one original back.
     *
     * @param \stdClass $item The file.
     */
    private function bring_back(\stdClass $item): void {
        global $DB;
        replacer::undo($DB->get_record('local_docmender_change', ['id' => $item->changeid], '*', MUST_EXIST));
        $this->settle($item, self::RETURNED, '');
    }

    /**
     * The file, as long as it is the one that was planned for and may be changed.
     *
     * @param \stdClass $item The file.
     * @return \stored_file
     * @throws refused_exception
     */
    private function file(\stdClass $item): \stored_file {
        $file = get_file_storage()->get_file_by_id($item->fileid);
        $place = place::of($file);
        if (!$place || (int) $place->course->id !== (int) $this->row->courseid) {
            throw new refused_exception('gone');
        }
        if (!$place->may_edit()) {
            throw new refused_exception('forbidden');
        }
        if ($file->get_contenthash() !== $item->contenthash) {
            throw new refused_exception('changed');
        }
        return $file;
    }

    /**
     * Notes the state of a file.
     *
     * @param \stdClass $item The file.
     * @param int $state New state.
     * @param string $reason Why, or empty.
     */
    private function settle(\stdClass $item, int $state, string $reason): void {
        global $DB;
        $item->state = $state;
        $item->reason = $reason === '' ? null : $reason;
        $DB->update_record('local_docmender_item', $item);
    }

    /**
     * Moves the job to the next state, unless somebody else has done it.
     *
     * @param int $from Present state.
     * @param int $to Next state.
     * @return bool
     */
    private function move(int $from, int $to): bool {
        global $DB;
        if ($this->read_state() !== $from) {
            return false;
        }
        $this->row->state = $to;
        $DB->update_record('local_docmender_job', (object) [
            'id' => $this->row->id,
            'state' => $to,
            'timemodified' => time(),
        ]);
        return true;
    }
}
