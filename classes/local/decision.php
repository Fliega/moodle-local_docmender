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
 * A mended file that waits for the decision of a person: replace the file in the course or not.
 *
 * What was checked stays in the session. The request that replaces the file only names the number of the draft, so it
 * cannot bring another file or another list of changes.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decision {
    /**
     * Notes what was mended.
     *
     * @param \stored_file $new The mended file in the draft area.
     * @param \stored_file $old The checked file.
     * @param array[] $changes Changes in words.
     */
    public static function remember(\stored_file $new, \stored_file $old, array $changes): void {
        \cache::make('local_docmender', 'mended')->set((int) $new->get_itemid(), [
            'oldid' => (int) $old->get_id(),
            'oldhash' => $old->get_contenthash(),
            'newhash' => $new->get_contenthash(),
            'changes' => $changes,
        ]);
    }

    /**
     * What was noted, as long as the mended file is still there.
     *
     * @param int $itemid Number of the draft area.
     * @return array|null With oldid, oldhash, changes and file.
     */
    public static function get(int $itemid): ?array {
        $known = \cache::make('local_docmender', 'mended')->get($itemid);
        $file = $known ? workbench::uploaded($itemid) : null;
        return $file && $file->get_contenthash() === $known['newhash'] ? $known + ['file' => $file] : null;
    }

    /**
     * Replaces the chosen files.
     *
     * @param array $decision Result of get().
     * @param int $courseid The course of the page.
     * @param int[] $copies Other places with the same file.
     * @return array Numbers of the changes, and names of the places where it was not possible with the reasons.
     * @throws refused_exception When the first file could not be replaced. Then nothing has changed.
     */
    public static function carry_out(array $decision, int $courseid, array $copies): array {
        $place = place::of(get_file_storage()->get_file_by_id($decision['oldid']));
        if (!$place || (int) $place->course->id !== $courseid) {
            throw new refused_exception('gone');
        }
        // Asked before the first change: afterwards the contents differ and nobody is a copy any more.
        $others = array_intersect_key($place->copies(), array_flip($copies));
        $done = [self::replace($decision, $decision['oldid'])];
        $failed = [];
        foreach ($others as $fileid => $other) {
            try {
                $done[] = self::replace($decision, $fileid);
            } catch (refused_exception $e) {
                $failed[] = $other->name() . ': ' . $e->getMessage();
            }
        }
        replacer::look_at($decision['file']);
        return [$done, $failed];
    }

    /**
     * Replaces one file.
     *
     * @param array $decision Result of get().
     * @param int $fileid The file.
     * @return int Number of the change.
     */
    private static function replace(array $decision, int $fileid): int {
        return replacer::replace($fileid, $decision['oldhash'], $decision['file'], $decision['changes']);
    }
}
