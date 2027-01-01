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
 * Captions in the formats WebVTT and SubRip.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class captions_document extends plain_document {
    /** @var int Letters in a second that most people can read. */
    private const FAST = 25;

    /** @var string First line of a caption: from and to. */
    private const TIMES = '/^((?:\d+:)?\d\d:\d\d[.,]\d{3})[ \t]+-->[ \t]+((?:\d+:)?\d\d:\d\d[.,]\d{3})/';

    #[\Override]
    public function inspect(): report {
        $report = new report('captions');
        $isutf = mb_check_encoding($this->content, 'UTF-8');
        $text = $isutf ? $this->content : mb_convert_encoding($this->content, 'UTF-8', 'Windows-1252');
        if (!$isutf) {
            preg_match('/^.*[^\x00-\x7F].*$/mu', $text, $line);
            $report->add(new finding('badencoding', finding::HURDLE, repair::ENCODING, '#0', wording::excerpt($line[0] ?? '')));
        }
        if (!preg_match('/^(\xEF\xBB\xBF)?WEBVTT/', $this->content)) {
            $report->add(new finding('captionsformat', finding::HURDLE));
        }
        $last = 0.0;
        $number = 0;
        foreach (preg_split('/\R[ \t]*\R/u', $text) ?: [] as $block) {
            $lines = preg_split('/\R/u', trim($block)) ?: [];
            while ($lines && !preg_match(self::TIMES, $lines[0], $match)) {
                array_shift($lines);
            }
            if (!$lines) {
                continue;
            }
            $number++;
            $words = trim(strip_tags(implode(' ', array_slice($lines, 1))));
            [$from, $to] = [self::seconds($match[1]), self::seconds($match[2])];
            if ($to <= $from || $from < $last) {
                $report->add(new finding('captionstime', finding::HURDLE, '', '', wording::excerpt($match[0] . ' ' . $words)));
            } else if (mb_strlen($words) > self::FAST * max(0.5, $to - $from)) {
                $report->add(new finding('captionsfast', finding::HINT, '', '', wording::excerpt($match[0] . ' ' . $words)));
            }
            $last = $from;
        }
        if ($number === 0) {
            $report->add(new finding('captionsempty', finding::BARRIER));
        }
        $report->set_fact('captions', $number);
        return $report;
    }

    /**
     * Time in seconds.
     *
     * @param string $time For example 01:02:03.500.
     * @return float
     */
    private static function seconds(string $time): float {
        $seconds = 0.0;
        foreach (explode(':', str_replace(',', '.', $time)) as $part) {
            $seconds = 60 * $seconds + (float) $part;
        }
        return $seconds;
    }

    #[\Override]
    protected function change(array $repairs): array {
        $wanted = array_filter($repairs, static fn(repair $repair): bool => $repair->code === repair::ENCODING);
        if (!$wanted || mb_check_encoding($this->content, 'UTF-8')) {
            return [$this->content, 0];
        }
        return [mb_convert_encoding($this->content, 'UTF-8', 'Windows-1252'), 1];
    }

    #[\Override]
    protected function essence(string $content): string {
        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
}
