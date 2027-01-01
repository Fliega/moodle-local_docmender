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
 * Recognition of languages and of texts that say nothing.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_docmender\local\document\language
 * @covers     \local_docmender\local\document\wording
 */
final class wording_test extends \basic_testcase {
    /**
     * Texts with their language.
     *
     * @return array[]
     */
    public static function texts_provider(): array {
        return [
            ['en', 'The cells are seen with the microscope and the results of the group have to be in the report that is due on '
                . 'Friday.'],
            ['de', 'Die Zellen werden mit dem Mikroskop untersucht, und die Ergebnisse sind für den Bericht bis zum Freitag '
                . 'nicht zu lang.'],
            ['fr', 'Les cellules sont vues dans le microscope et les résultats du groupe sont pour le rapport que vous avez sur '
                . 'la table.'],
            ['es', 'Las células se ven con el microscopio y los resultados del grupo son para el informe que es una parte del '
                . 'curso.'],
            ['it', 'Le cellule sono viste con il microscopio e i risultati del gruppo sono per la relazione che è una parte del '
                . 'corso.'],
            ['pt', 'As células são vistas com o microscópio e os resultados do grupo são para um relatório que não é uma parte '
                . 'do curso.'],
            ['nl', 'De cellen zijn met de microscoop te zien en het resultaat van de groep is voor het verslag dat op vrijdag '
                . 'wordt verwacht.'],
            ['', 'Mitochondrium Ribosom Zellkern 1 2 3'],
            ['', ''],
            ['ja', '細胞は顕微鏡で観察されます。'],
        ];
    }

    /**
     * Languages are recognised, and unclear texts get no answer.
     *
     * @dataProvider texts_provider
     * @param string $language Expected language.
     * @param string $text The text.
     */
    public function test_detect(string $language, string $text): void {
        $this->assertSame($language, language::detect($text, 5));
    }

    /**
     * Only real language tags are accepted.
     */
    public function test_tag(): void {
        $this->assertSame('de-DE', language::tag('de'));
        $this->assertSame('de-CH', language::tag('de_CH'));
        $this->assertSame('tr-TR', language::tag('tr'));
        $this->assertSame('zh-Hant-TW', language::tag('zh-Hant-TW'));
        foreach (['', 'german', 'de-', 'x"y', 'de-de', '<b>'] as $wrong) {
            $this->assertSame('', language::tag($wrong));
        }
        $this->assertSame('de', language::base('de-CH'));
        $this->assertSame('', language::base(''));
    }

    /**
     * Texts that say nothing are told from real ones.
     */
    public function test_empty_texts(): void {
        foreach (
            ['', 'PowerPoint Presentation', 'PowerPoint-Präsentation', 'Dokument1', 'report.docx', 'Microsoft Word - '
            . 'a.doc'] as $title
        ) {
            $this->assertTrue(wording::empty_title($title), $title);
        }
        foreach (['image1.png', 'Bild 3', 'Picture', 'IMG_2041', 'https://example.org/a', '...'] as $alt) {
            $this->assertTrue(wording::empty_alt($alt), $alt);
        }
        foreach (['hier', 'Click here!', 'mehr', 'https://example.org/a/very/long/address/with/many/parts.html'] as $link) {
            $this->assertTrue(wording::empty_link($link), $link);
        }
        $this->assertFalse(wording::empty_title('Word order in German'));
        $this->assertFalse(wording::empty_title('Presentation skills'));
        $this->assertFalse(wording::empty_alt('Picture of a cell with a nucleus'));
        $this->assertFalse(wording::empty_link('How to apply here'));
        $this->assertFalse(wording::empty_link('www.example.org'));
    }

    /**
     * Long texts are cut at letters, not at bytes, and broken ones do not stop anything.
     */
    public function test_excerpt(): void {
        $this->assertSame('üüü…', wording::excerpt(str_repeat('ü', 10), 4));
        $this->assertSame('a b', wording::excerpt(" a \n\t b "));
        $this->assertStringContainsString('a', wording::excerpt("a\xFF"));
    }
}
