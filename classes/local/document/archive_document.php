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
 * An archive with documents. They are checked, but mending them is left to the person who packed the archive.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class archive_document implements document {
    /** @var int Documents that are checked. */
    private const MAXFILES = 50;

    /** @var int Largest document that is unpacked. */
    private const MAXSIZE = 33554432;

    /** @var int All unpacked documents together. */
    private const MAXTOTAL = 167772160;

    /**
     * Constructor.
     *
     * @param package $package The archive.
     */
    public function __construct(
        /** @var package The archive. */
        private readonly package $package
    ) {
    }

    #[\Override]
    public function inspect(): report {
        $report = new report('archive');
        $types = implode('|', ['docx', 'pptx', 'xlsx', 'odt', 'odp', 'ods', 'pdf', 'epub', 'html?']);
        // Files that macOS and other programs add by themselves are no documents.
        $names = $this->package->names('~^(?!__MACOSX/|.*/\.)[^.].*\.(' . $types . ')$~iu');
        $report->set_fact('documents', count($names));
        $path = make_request_directory() . '/entry';
        $read = 0;
        foreach (array_slice($names, 0, self::MAXFILES) as $name) {
            try {
                $content = $this->package->content($name, self::MAXSIZE);
                $read += strlen($content);
                if ($read > self::MAXTOTAL) {
                    break;
                }
                file_put_contents($path, $content);
                unset($content);
                $severities = factory::open($path, false)->inspect()->severities();
            } catch (unreadable_exception $e) {
                // When the time is over, it is over for the whole archive.
                patience::check();
                $context = wording::excerpt($name);
                $report->add(new finding('archiveunread', finding::HINT, '', '', $context));
                continue;
            }
            if (!empty($severities[finding::BARRIER]) || !empty($severities[finding::HURDLE])) {
                $isbarrier = !empty($severities[finding::BARRIER]);
                $code = $isbarrier ? 'archivebarrier' : 'archivehurdle';
                $report->add(new finding($code, $isbarrier ? finding::BARRIER : finding::HURDLE, '', '', wording::excerpt($name)));
            }
        }
        if (count($names) > self::MAXFILES) {
            $report->add(new finding('archivemore', finding::HINT, '', '', self::MAXFILES . ' / ' . count($names)));
        }
        return $report;
    }

    #[\Override]
    public function mend(array $repairs, string $target): receipt {
        throw new unreadable_exception('unsupported', 'nothing to mend');
    }

    #[\Override]
    public function picture(string $name): string {
        return '';
    }

    #[\Override]
    public function picture_mark(string $name): string {
        return '';
    }
}
