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

namespace local_docmender\task;

use local_docmender\local\checker;
use local_docmender\local\filearea;
use local_docmender\local\requests;

/**
 * Checks new and changed files of all courses, some minutes each hour.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_files extends \core\task\scheduled_task {
    /** @var int Contents that are looked up at once. */
    private const PORTION = 200;

    #[\Override]
    public function get_name(): string {
        return get_string('taskcheck', 'local_docmender');
    }

    #[\Override]
    public function execute(): void {
        $minutes = max(1, (int) (get_config('local_docmender', 'minutes') ?: 10));
        $end = time() + $minutes * MINSECS;
        raise_memory_limit(MEMORY_HUGE);
        $number = 0;
        $last = 0;
        while (time() < $end) {
            $ids = $this->waiting($last);
            if (!$ids) {
                mtrace(checker::clean() . ' old results removed.');
                break;
            }
            foreach ($ids as $id) {
                $last = $id;
                $number += $this->check((int) $id) ? 1 : 0;
                if (time() >= $end) {
                    break;
                }
            }
        }
        mtrace($number . ' files checked.');
        mtrace(requests::follow() . ' requests closed, because the file is another one now.');
    }

    /**
     * Files without an up to date result.
     *
     * @param int $after Only files with a higher number, so that one that fails does not hold up the others.
     * @return int[]
     */
    private function waiting(int $after): array {
        global $DB;
        [$where, $params] = filearea::sql('f');
        $sql = "SELECT MIN(f.id) AS id
                  FROM {files} f
             LEFT JOIN {local_docmender_check} c ON c.contenthash = f.contenthash
                 WHERE $where AND f.referencefileid IS NULL AND (c.id IS NULL OR c.engine <> :dcmengine OR c.state = :dcmstarted)
              GROUP BY f.contenthash
                HAVING MIN(f.id) > :dcmafter
              ORDER BY MIN(f.id)";
        $params += ['dcmengine' => checker::ENGINE, 'dcmstarted' => checker::STARTED, 'dcmafter' => $after];
        return array_keys($DB->get_records_sql($sql, $params, 0, self::PORTION));
    }

    /**
     * Checks one file.
     *
     * @param int $id Number of the file.
     * @return bool Whether there is a result.
     */
    private function check(int $id): bool {
        $file = get_file_storage()->get_file_by_id($id);
        if (!$file || $file->is_external_file()) {
            return false;
        }
        try {
            checker::check($file);
            return true;
        } catch (\file_exception $e) {
            mtrace('File ' . $id . ' is missing on the disk.');
            return false;
        }
    }
}
