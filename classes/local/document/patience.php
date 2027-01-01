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

namespace local_docmender\local\document;

/**
 * Ends the work on a file that would keep the computer busy for hours.
 *
 * A file of a few kilobytes can be built so that reading it takes very long. The time of the processor is counted, not that of the
 * clock: an honest file on a busy server must not be refused.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class patience {
    /** @var int Seconds for one file. The largest honest files need less than ten. */
    public const SECONDS = 60;

    /** @var int Asking for the time is not free, so only each of so many calls does it. */
    private const EACH = 50;

    /** @var float Time of the processor at which the work ends. */
    private static float $end = INF;

    /** @var int Calls until now. */
    private static int $calls = 0;

    /**
     * Begins with a new file.
     *
     * @param float $seconds Seconds of the processor.
     */
    public static function start(float $seconds = self::SECONDS): void {
        self::$end = self::used() + $seconds;
        self::$calls = 0;
    }

    /**
     * Called in everything that is repeated for each part of a file.
     *
     * @throws unreadable_exception When the time is over.
     */
    public static function check(): void {
        if (++self::$calls % self::EACH === 0 && self::used() > self::$end) {
            throw new unreadable_exception('toolarge', 'takes too long');
        }
    }

    /**
     * Time this process has used.
     *
     * @return float
     */
    private static function used(): float {
        $usage = getrusage();
        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1000000;
    }
}
