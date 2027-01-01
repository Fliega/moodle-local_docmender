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
 * Excel files. Cells are not read, they can be millions.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sheet_document extends ooxml_document {
    /** @var string Pictures and charts. */
    private const DRAWINGS = '/descendant::xdr:pic/xdr:nvPicPr/xdr:cNvPr | '
        . '/descendant::xdr:graphicFrame/xdr:nvGraphicFramePr/xdr:cNvPr';

    #[\Override]
    public function inspect(): report {
        $report = new report('sheet', true, $this->is_signed());
        $main = $this->main();
        $pictures = 0;
        $seen = [];
        $sheets = $this->query($main)->query('/s:workbook/s:sheets/s:sheet');
        foreach ($sheets as $index => $sheet) {
            $name = $sheet->getAttribute('name');
            if ($sheets->length > 1 && preg_match('/^(sheet|tabelle|feuil|hoja|foglio|planilha|blad|table)[ _]?\d+$/iu', $name)) {
                $report->add(new finding('sheetname', finding::HINT, '', '', wording::excerpt($name), '', $index + 1));
            }
            $part = $this->relations($main)[$sheet->getAttributeNS(self::NS['r'], 'id')]['target'] ?? '';
            // Each sheet and each drawing occurs once. A file can claim something else, a thousand times.
            $drawing = $part === '' || isset($seen[$part]) ? '' : $this->related($part, '/drawing');
            $seen[$part] = true;
            if ($drawing !== '' && !isset($seen[$drawing])) {
                $seen[$drawing] = true;
                $pictures += $this->check_pictures($report, $drawing, $index + 1);
            }
        }
        self::check_title($report, $this->title(), '');
        $report->set_fact('sheets', $sheets->length);
        $report->set_fact('pictures', $pictures);
        return $report;
    }

    #[\Override]
    protected function apply(repair $repair): bool {
        return match ($repair->code) {
            repair::TITLE => $this->set_title($repair->value),
            repair::PICTURE => $this->set_alt($repair),
            default => false,
        };
    }

    /**
     * Looks at the descriptions of pictures and charts.
     *
     * @param report $report The report.
     * @param string $part Name of the part.
     * @param int $position Number of the sheet.
     * @return int Number of pictures.
     * @throws unreadable_exception
     */
    private function check_pictures(report $report, string $part, int $position): int {
        $xpath = $this->query($part);
        $nodes = $xpath->query(self::DRAWINGS);
        foreach ($nodes as $index => $properties) {
            if (!self::is_decorative($xpath, $properties)) {
                $image = $this->image_of($xpath, $part, $properties->parentNode->parentNode);
                $name = wording::excerpt($properties->getAttribute('name'));
                self::check_alt($report, $properties->getAttribute('descr'), $part . '#' . $index, $name, $position, $image);
            }
        }
        return $nodes->length;
    }

    /**
     * Describes a picture or chart.
     *
     * @param repair $repair The order.
     * @return bool
     * @throws unreadable_exception
     */
    private function set_alt(repair $repair): bool {
        [$part, $number] = self::locate($repair->locator);
        if (!in_array($part, $this->package->names('~^xl/drawings/[^/]+\.xml$~'), true)) {
            return false;
        }
        $xpath = $this->query($part);
        $properties = $xpath->query(self::DRAWINGS)->item($number);
        if (!$properties) {
            return false;
        }
        self::describe($xpath, $properties, $repair->value);
        $this->package->touch($part);
        return true;
    }
}
