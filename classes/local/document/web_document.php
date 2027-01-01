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
 * A page of HTML.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class web_document extends plain_document implements readable {
    #[\Override]
    public function inspect(): report {
        $markup = new markup($this->content);
        $rules = new markup_rules($markup, '');
        $report = new report('web', true);
        $heading = $markup->tags('h1', 'h2')[0] ?? null;
        $title = $markup->tags('title')[0] ?? null;
        $report->title = $title ? $markup->text($title) : '';
        zip_document::check_title($report, $report->title, $heading ? $markup->text($heading) : '');
        $html = $markup->tags('html')[0] ?? null;
        zip_document::check_language($report, $html ? (string) $markup->attribute($html, 'lang') : '', $markup->sample());
        $rules->check($report);
        $report->set_fact('words', $rules->words);
        $report->set_fact('headings', $rules->headings);
        $report->set_fact('pictures', count($markup->tags('img')));
        $report->set_fact('tables', count($markup->tags('table')));
        return $report;
    }

    #[\Override]
    public function read(reading $reading): void {
        (new markup_reader($reading))->read((new markup($this->content))->source());
    }

    #[\Override]
    protected function change(array $repairs): array {
        $markup = new markup($this->content);
        $rules = new markup_rules($markup, '');
        $applied = 0;
        foreach ($repairs as $repair) {
            $applied += match ($repair->code) {
                repair::TITLE => $repair->value !== '' && $markup->set_title($repair->value),
                repair::LANGUAGE => self::set_language($markup, language::tag($repair->value)),
                default => $rules->apply($repair, zip_document::locate($repair->locator)[1]),
            } ? 1 : 0;
        }
        return [$markup->result(), $applied];
    }

    /**
     * Notes the language of the page.
     *
     * @param markup $markup The page.
     * @param string $tag Language tag.
     * @return bool
     */
    private static function set_language(markup $markup, string $tag): bool {
        $html = $markup->tags('html')[0] ?? null;
        if (!$html || $tag === '') {
            return false;
        }
        $markup->set_attribute($html, 'lang', $tag);
        return true;
    }

    #[\Override]
    protected function essence(string $content): string {
        return (new markup($content))->all_text();
    }
}
