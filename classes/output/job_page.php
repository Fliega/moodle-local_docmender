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

namespace local_docmender\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_docmender\local\job;

/**
 * A mass job: the plan for a decision, the progress, or the result.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job_page implements renderable, templatable {
    /** @var int Changes that are shown for a file. The rest is counted. */
    private const NAMED = 6;

    /**
     * Constructor.
     *
     * @param job $job The job.
     */
    public function __construct(
        /** @var job The job. */
        private readonly job $job
    ) {
    }

    /**
     * Link to a job.
     *
     * @param job $job The job.
     * @return array With url, name and state.
     */
    public static function link(job $job): array {
        $url = new \moodle_url('/local/docmender/job.php', ['id' => $job->row->courseid, 'job' => $job->row->id]);
        return [
            'url' => $url->out(false),
            'name' => get_string('jobname', 'local_docmender', userdate($job->row->timecreated)),
            'state' => get_string('jobstate_' . (int) $job->row->state, 'local_docmender'),
        ];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $state = (int) $this->job->row->state;
        [$done, $all] = $this->job->progress();
        $url = new \moodle_url('/local/docmender/job.php', ['id' => $this->job->row->courseid]);
        $data = [
            'action' => $url->out(false),
            'jobid' => $this->job->row->id,
            'courseid' => $this->job->row->courseid,
            'sesskey' => sesskey(),
            'statename' => get_string('jobstate_' . $state, 'local_docmender'),
            'isbusy' => $this->job->is_busy(),
            'done' => $done,
            'all' => $all,
            'self' => self::link($this->job)['url'],
        ];
        return $this->job->is_busy() ? $data : $data + $this->export_lists($state);
    }

    /**
     * The files by what happened or will happen to them.
     *
     * @param int $state State of the job.
     * @return array
     */
    private function export_lists(int $state): array {
        $lists = [job::PLANNED => [], job::SKIPPED => [], job::REPLACED => [], job::REFUSED => [], job::RETURNED => []];
        foreach ($this->job->items() as $item) {
            $lists[(int) $item->state][] = $this->export_item($item);
        }
        // Files without anything to do are only counted, a long list of them helps nobody.
        $nothing = array_filter($lists[job::SKIPPED], static fn(array $item): bool => $item['reasoncode'] === 'nothing');
        $download = new \moodle_url('/local/docmender/job.php', [
            'id' => $this->job->row->courseid,
            'job' => $this->job->row->id,
            'download' => 1,
        ]);
        return [
            'isready' => $state === job::READY,
            'hasplanned' => $state === job::READY && $lists[job::PLANNED],
            'planned' => $lists[job::PLANNED],
            'plannednumber' => count($lists[job::PLANNED]),
            'istrial' => count($lists[job::PLANNED]) > job::TRIAL && !$lists[job::REPLACED],
            'trial' => job::TRIAL,
            'hasreplaced' => (bool) $lists[job::REPLACED],
            'replaced' => $lists[job::REPLACED],
            'replacednumber' => count($lists[job::REPLACED]),
            'hasrefused' => (bool) $lists[job::REFUSED],
            'refused' => $lists[job::REFUSED],
            'refusednumber' => count($lists[job::REFUSED]),
            'returnednumber' => count($lists[job::RETURNED]),
            'nothingnumber' => count($nothing),
            'download' => $download->out(false),
            'canundo' => in_array($state, [job::READY, job::FINISHED], true) && $lists[job::REPLACED],
        ];
    }

    /**
     * One file.
     *
     * @param \stdClass $item The file.
     * @return array
     */
    private function export_item(\stdClass $item): array {
        $changes = json_decode((string) $item->preview, true) ?: [];
        $url = new \moodle_url('/local/docmender/file.php', ['id' => $this->job->row->courseid, 'file' => $item->fileid]);
        return [
            'id' => $item->id,
            'filename' => $item->filename,
            'url' => $url->out(false),
            'changes' => changes::export(array_slice($changes, 0, self::NAMED)),
            'more' => max(0, count($changes) - self::NAMED),
            'reasoncode' => (string) $item->reason,
            'reason' => self::reason((string) $item->reason),
        ];
    }

    /**
     * Why nothing was done with a file.
     *
     * @param string $reason Short name.
     * @return string
     */
    private static function reason(string $reason): string {
        if ($reason === '') {
            return '';
        }
        $known = get_string_manager()->string_exists('refused_' . $reason, 'local_docmender');
        return get_string(($known ? 'refused_' : 'short_') . $reason, 'local_docmender');
    }
}
