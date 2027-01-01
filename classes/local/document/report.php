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
 * What was found in one file.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var int Findings of one kind that are listed. The rest is only counted, a file can hold thousands. */
    public const MAXPERCODE = 200;

    /** @var finding[] The findings in the order of the file. */
    private array $findings = [];

    /** @var int[] Number of findings by kind, also those that are not listed. */
    private array $counts = [];

    /** @var int[] Number of findings by severity. */
    private array $severities = [];

    /** @var int Number of findings that can be mended. */
    private int $mendable = 0;

    /** @var string Title noted in the file. */
    public string $title = '';

    /** @var string Language noted in the file. */
    public string $language = '';

    /** @var array Figures about the file, for example the number of pictures. */
    private array $facts = [];

    /**
     * Constructor.
     *
     * @param string $format Family of the file: word, slides, sheet, pdf, book, web, text, captions, media, picture or archive.
     * @param bool $decoration Whether pictures can be marked as decoration.
     * @param bool $signed Whether the file is signed, so that each change would break the signature.
     */
    public function __construct(
        /** @var string Family of the file. */
        public readonly string $format,
        /** @var bool Whether pictures can be marked as decoration. */
        public readonly bool $decoration = false,
        /** @var bool Whether the file is signed. */
        public readonly bool $signed = false
    ) {
    }

    /**
     * Adds a finding.
     *
     * @param finding $finding The finding.
     */
    public function add(finding $finding): void {
        patience::check();
        $this->counts[$finding->code] = ($this->counts[$finding->code] ?? 0) + 1;
        $this->severities[$finding->severity] = ($this->severities[$finding->severity] ?? 0) + 1;
        $this->mendable += $finding->repair === '' ? 0 : 1;
        if ($this->counts[$finding->code] <= self::MAXPERCODE) {
            $this->findings[] = $finding;
        }
    }

    /**
     * Notes a figure about the file.
     *
     * @param string $name Name of the figure.
     * @param int|string $value The value.
     */
    public function set_fact(string $name, int|string $value): void {
        $this->facts[$name] = $value;
    }

    /**
     * The findings, the worst first, else in the order of the file.
     *
     * @return finding[]
     */
    public function findings(): array {
        $sorted = $this->findings;
        usort($sorted, static fn(finding $a, finding $b): int => $b->severity <=> $a->severity);
        return $sorted;
    }

    /**
     * Number of findings by kind, the worst kind first.
     *
     * @return int[]
     */
    public function counts(): array {
        $counts = [];
        foreach ($this->findings() as $finding) {
            $counts[$finding->code] = $this->counts[$finding->code];
        }
        return $counts;
    }

    /**
     * Number of findings by severity.
     *
     * @return int[]
     */
    public function severities(): array {
        return $this->severities;
    }

    /**
     * Number of findings that can be mended.
     *
     * @return int
     */
    public function mendable(): int {
        return $this->mendable;
    }

    /**
     * Number of all findings.
     *
     * @return int
     */
    public function total(): int {
        return array_sum($this->counts);
    }

    /**
     * Figures about the file.
     *
     * @return array
     */
    public function facts(): array {
        return $this->facts;
    }
}
