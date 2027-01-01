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
 * A drawing in the format SVG. Its title is its description.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vector_document extends plain_document {
    #[\Override]
    public function inspect(): report {
        $markup = new markup($this->content);
        $report = new report('picture');
        [$root, $title] = self::parts($markup);
        if (!$root) {
            throw new unreadable_exception('damaged', 'no svg element');
        }
        $text = $title ? $markup->text($title) : (string) $markup->attribute($root, 'aria-label');
        $report->title = $text;
        if (trim($text) === '' || wording::empty_alt($text)) {
            $missing = trim($text) === '';
            $report->add(new finding(
                $missing ? 'picturenoalt' : 'picturebadalt',
                $missing ? finding::BARRIER : finding::HURDLE,
                repair::PICTURE,
                '#0',
                wording::excerpt($text)
            ));
        }
        return $report;
    }

    /**
     * The drawing and its own title. Titles further inside belong to single shapes.
     *
     * @param markup $markup The drawing.
     * @return array The tags, or null.
     */
    private static function parts(markup $markup): array {
        $tags = $markup->tags('svg', 'title');
        $root = ($tags[0]->name ?? '') === 'svg' ? $tags[0] : null;
        $title = $root && ($tags[1]->name ?? '') === 'title' ? $tags[1] : null;
        // Only blanks, or a description, may be between the two.
        $own = $title && $markup->is_first_child($root, $title);
        return [$root, $own ? $title : null];
    }

    #[\Override]
    protected function change(array $repairs): array {
        $markup = new markup($this->content);
        [$root, $title] = self::parts($markup);
        $applied = 0;
        foreach ($repairs as $repair) {
            if (!$root || $applied || $repair->code !== repair::PICTURE || $repair->value === '') {
                continue;
            }
            if ($title) {
                $markup->set_title($repair->value);
            } else {
                $markup->insert_after($root, 'title', $repair->value);
            }
            if ($markup->attribute($root, 'role') === null) {
                $markup->set_attribute($root, 'role', 'img');
            }
            $applied++;
        }
        return [$markup->result(), $applied];
    }

    #[\Override]
    protected function essence(string $content): string {
        return (new markup($content))->all_text();
    }
}
