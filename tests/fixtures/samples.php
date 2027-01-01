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

// The parts of the files are easier to compare with the standards when they are not broken into short lines.
// phpcs:disable moodle.Files.LineLength

namespace local_docmender;

/**
 * Builds small Office, OpenDocument and PDF files that hold one barrier of each kind.
 *
 * They are made by code and not stored as files, so that a test shows what is in them.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class samples {
    /** @var string Namespaces of a Word part. */
    private const WORD = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
        . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';

    /** @var string Namespaces of a slide. */
    private const SLIDE = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"'
        . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

    /** @var string First part of the type of a relation. */
    private const TYPE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

    /** @var string German text, long enough to be recognised. */
    public const GERMAN = 'Die Zellen werden in der Vorlesung mit dem Mikroskop untersucht und die Ergebnisse sind nach der'
        . ' Übung auf der Seite für das Labor zu finden. Das ist nicht schwer, und die Gruppe wird bei der Auswertung von'
        . ' einer Assistentin begleitet, die auch die Fragen zu dem Bericht beantwortet.';

    /**
     * Writes an archive.
     *
     * @param string $path Full path of the new file.
     * @param string[] $parts Content by name.
     */
    public static function archive(string $path, array $parts): void {
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
            // Always the same time, else two equal samples differ when a second passes in between.
            $zip->setMtimeName($name, 1767225600);
        }
        $zip->close();
    }

    /**
     * A small red picture.
     *
     * @return string
     */
    public static function png(): string {
        $image = imagecreatetruecolor(60, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, 190, 40, 40));
        ob_start();
        imagepng($image);
        return ob_get_clean();
    }

    /**
     * The list of types and the first relations of an Office file.
     *
     * @param string $main Name of the main part.
     * @param string $maintype Its content type.
     * @param string[] $overrides Content types of other parts by name.
     * @return string[]
     */
    private static function frame(string $main, string $maintype, array $overrides): array {
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>';
        foreach ([$main => $maintype] + $overrides as $name => $type) {
            $types .= '<Override PartName="/' . $name . '" ContentType="application/vnd.openxmlformats-officedocument.'
                . $type . '+xml"/>';
        }
        return ['[Content_Types].xml' => $types . '</Types>', '_rels/.rels' => self::relations(['rId1' => ['officeDocument', $main]])];
    }

    /**
     * A part with relations.
     *
     * @param array[] $relations Type and target by id.
     * @return string
     */
    private static function relations(array $relations): string {
        $xml = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($relations as $id => [$type, $target]) {
            $outside = str_starts_with($target, 'http') ? ' TargetMode="External"' : '';
            $xml .= '<Relationship Id="' . $id . '" Type="' . self::TYPE . $type . '" Target="' . $target . '"' . $outside . '/>';
        }
        return $xml . '</Relationships>';
    }

    /**
     * A picture in a Word paragraph.
     *
     * @param int $id Number of the picture.
     * @param string $alt Attribute with the description, or nothing.
     * @return string
     */
    private static function word_picture(int $id, string $alt = ''): string {
        return '<w:p><w:r><w:drawing><wp:inline><wp:extent cx="1800000" cy="1200000"/><wp:docPr id="' . $id . '" name="Picture ' . $id
            . '"' . $alt . '/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            . '<pic:nvPicPr><pic:cNvPr id="' . $id . '" name="p.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip'
            . ' r:embed="rId5"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext'
            . ' cx="1800000" cy="1200000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
            . '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }

    /**
     * A Word file: German text marked as English, two pictures without and one with a useless description, a bold line
     * instead of a heading, a left out level, a table without header row and a link "hier".
     *
     * @param string $path Full path of the new file.
     */
    public static function word(string $path): void {
        $text = static fn(string $words, string $style = '', string $run = ''): string =>
            '<w:p>' . ($style === '' ? '' : '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>') . '<w:r>' . $run . '<w:t>'
            . htmlspecialchars($words, ENT_XML1) . '</w:t></w:r></w:p>';
        $cell = static fn(string $words): string => '<w:tc><w:tcPr><w:tcW w:w="3000" w:type="dxa"/></w:tcPr>' . $text($words) . '</w:tc>';
        $body = $text('Praktikum Zellbiologie', 'Heading1') . $text(self::GERMAN)
            . $text('Auswertung & Bericht', '', '<w:rPr><w:b/></w:rPr>') . $text(self::GERMAN)
            . $text('Einzelne Schritte', 'Heading3')
            . $text('The results of the first group have been published in the journal and will be discussed with you.')
            . self::word_picture(1) . self::word_picture(2) . self::word_picture(3, ' descr="Bild 3"')
            . self::word_picture(4, ' descr="Mikroskop mit Objektträger"')
            . '<w:tbl><w:tblPr><w:tblW w:w="6000" w:type="dxa"/></w:tblPr><w:tblGrid><w:gridCol w:w="3000"/><w:gridCol w:w="3000"/>'
            . '</w:tblGrid><w:tr>' . $cell('Probe') . $cell('Wert') . '</w:tr><w:tr>' . $cell('A') . $cell('p<0.05') . '</w:tr></w:tbl>'
            . '<w:p><w:r><w:t xml:space="preserve">Die Anleitung ist </w:t></w:r><w:hyperlink r:id="rId6"><w:r><w:t>hier</w:t></w:r>'
            . '</w:hyperlink></w:p><w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr>';
        $styles = '<w:docDefaults><w:rPrDefault><w:rPr><w:sz w:val="22"/><w:lang w:val="en-US"/></w:rPr></w:rPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>';
        foreach ([1, 3] as $level) {
            $styles .= '<w:style w:type="paragraph" w:styleId="Heading' . $level . '"><w:name w:val="heading ' . $level . '"/>'
                . '<w:basedOn w:val="Normal"/><w:pPr><w:outlineLvl w:val="' . ($level - 1) . '"/></w:pPr><w:rPr><w:b/><w:sz w:val="32"/>'
                . '</w:rPr></w:style>';
        }
        self::archive($path, self::frame(
            'word/document.xml',
            'wordprocessingml.document.main',
            ['word/styles.xml' => 'wordprocessingml.styles']
        ) + [
            'word/document.xml' => '<w:document ' . self::WORD . '><w:body>' . $body . '</w:body></w:document>',
            'word/styles.xml' => '<w:styles ' . self::WORD . '>' . $styles . '</w:styles>',
            'word/media/image1.png' => self::png(),
            'word/_rels/document.xml.rels' => self::relations(['rId1' => ['styles', 'styles.xml'],
                'rId5' => ['image', 'media/image1.png'], 'rId6' => ['hyperlink', 'https://example.org/']]),
            ]);
    }

    /**
     * A PowerPoint file with three slides, whose names do not follow their order. The first has a title, the second only
     * a text box, a picture and a table, the third an empty title and the same picture.
     *
     * @param string $path Full path of the new file.
     */
    public static function slides(string $path): void {
        $shape = static fn(int $id, string $holder, string $words, int $y): string => '<p:sp><p:nvSpPr><p:cNvPr id="' . $id
            . '" name="Box ' . $id . '"/><p:cNvSpPr/><p:nvPr>' . $holder . '</p:nvPr></p:nvSpPr><p:spPr><a:xfrm><a:off x="600000" y="'
            . $y . '"/><a:ext cx="7000000" cy="800000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr><p:txBody>'
            . '<a:bodyPr/><a:lstStyle/><a:p>'
            . ($words === '' ? '' : '<a:r><a:rPr lang="en-US"/><a:t>' . htmlspecialchars($words, ENT_XML1) . '</a:t></a:r>')
            . '</a:p></p:txBody></p:sp>';
        $picture = '<p:pic><p:nvPicPr><p:cNvPr id="9" name="Picture 9"/><p:cNvPicPr/><p:nvPr/></p:nvPicPr><p:blipFill><a:blip'
            . ' r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></p:blipFill><p:spPr><a:xfrm><a:off x="600000" y="3000000"/><a:ext'
            . ' cx="1800000" cy="1200000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
        $cell = static fn(string $words): string => '<a:tc><a:txBody><a:bodyPr/><a:p><a:r><a:rPr lang="en-US"/><a:t>' . $words
            . '</a:t></a:r></a:p></a:txBody><a:tcPr/></a:tc>';
        $table = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="7" name="Table 7"/><p:cNvGraphicFramePr/><p:nvPr/>'
            . '</p:nvGraphicFramePr><p:xfrm><a:off x="3000000" y="3000000"/><a:ext cx="4000000" cy="800000"/></p:xfrm><a:graphic>'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table"><a:tbl><a:tblPr/><a:tblGrid>'
            . '<a:gridCol w="2000000"/><a:gridCol w="2000000"/></a:tblGrid><a:tr h="400000">' . $cell('Year') . $cell('Yield')
            . '</a:tr><a:tr h="400000">' . $cell('2026') . $cell('12 %') . '</a:tr></a:tbl></a:graphicData></a:graphic></p:graphicFrame>';
        $slide = static fn(string $shapes): string => '<p:sld ' . self::SLIDE . '><p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/>'
            . '<p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/>' . $shapes . '</p:spTree></p:cSld></p:sld>';
        $layout = ['slideLayout', '../slideLayouts/slideLayout1.xml'];
        $group = '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr/>';
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $line = '<a:ln>' . $fill . '</a:ln>';
        $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';
        $font = '<a:latin typeface="Arial"/><a:ea typeface=""/><a:cs typeface=""/>';
        $colours = '';
        foreach (
            ['dk1' => '000000', 'lt1' => 'FFFFFF', 'dk2' => '333333', 'lt2' => 'EEEEEE', 'accent1' => '336699', 'accent2' => '993333',
                'accent3' => '669933', 'accent4' => '996633', 'accent5' => '339999', 'accent6' => '663399', 'hlink' => '0000FF',
                'folHlink' => '800080'] as $name => $value
        ) {
            $colours .= '<a:' . $name . '><a:srgbClr val="' . $value . '"/></a:' . $name . '>';
        }
        $p = 'presentationml.';
        self::archive($path, self::frame('ppt/presentation.xml', $p . 'presentation.main', ['ppt/slides/slide1.xml' => $p . 'slide',
            'ppt/slides/slide2.xml' => $p . 'slide', 'ppt/slides/slide3.xml' => $p . 'slide',
            'ppt/slideLayouts/slideLayout1.xml' => $p . 'slideLayout', 'ppt/slideMasters/slideMaster1.xml' => $p . 'slideMaster',
            'ppt/theme/theme1.xml' => 'theme']) + [
            'ppt/presentation.xml' => '<p:presentation ' . self::SLIDE . '><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId4"/>'
                . '</p:sldMasterIdLst><p:sldIdLst><p:sldId id="256" r:id="rId3"/><p:sldId id="257" r:id="rId1"/><p:sldId id="258"'
                . ' r:id="rId2"/></p:sldIdLst><p:sldSz cx="9144000" cy="6858000"/><p:notesSz cx="6858000" cy="9144000"/></p:presentation>',
            'ppt/_rels/presentation.xml.rels' => self::relations(['rId1' => ['slide', 'slides/slide1.xml'],
                'rId2' => ['slide', 'slides/slide2.xml'], 'rId3' => ['slide', 'slides/slide3.xml'],
                'rId4' => ['slideMaster', 'slideMasters/slideMaster1.xml']]),
            'ppt/slides/slide3.xml' => $slide($shape(2, '<p:ph type="title"/>', 'Harvest & weather', 400000)),
            'ppt/slides/slide1.xml' => $slide($shape(2, '', 'A long explanation below the headline of the slide', 1800000)
                . $shape(3, '', 'Yield per year', 400000) . $picture . $table),
            'ppt/slides/slide2.xml' => $slide($shape(2, '<p:ph type="title"/>', '', 400000) . $picture),
            'ppt/slides/_rels/slide1.xml.rels' => self::relations(['rId1' => $layout, 'rId2' => ['image', '../media/image1.png']]),
            'ppt/slides/_rels/slide2.xml.rels' => self::relations(['rId1' => $layout, 'rId2' => ['image', '../media/image1.png']]),
            'ppt/slides/_rels/slide3.xml.rels' => self::relations(['rId1' => $layout]),
            'ppt/media/image1.png' => self::png(),
            'ppt/slideLayouts/slideLayout1.xml' => '<p:sldLayout ' . self::SLIDE . '><p:cSld name="Title"><p:spTree>' . $group
                . $shape(2, '<p:ph type="title"/>', '', 400000) . '</p:spTree></p:cSld></p:sldLayout>',
            'ppt/slideLayouts/_rels/slideLayout1.xml.rels' => self::relations(['rId1' => ['slideMaster',
                '../slideMasters/slideMaster1.xml']]),
            'ppt/slideMasters/slideMaster1.xml' => '<p:sldMaster ' . self::SLIDE . '><p:cSld><p:spTree>' . $group
                . $shape(2, '<p:ph type="title"/>', '', 400000) . '</p:spTree></p:cSld><p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2"'
                . ' accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6"'
                . ' hlink="hlink" folHlink="folHlink"/><p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
                . '</p:sldMaster>',
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => self::relations(['rId1' => ['slideLayout',
                '../slideLayouts/slideLayout1.xml'], 'rId2' => ['theme', '../theme/theme1.xml']]),
            'ppt/theme/theme1.xml' => '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Plain"><a:themeElements>'
                . '<a:clrScheme name="Plain">' . $colours . '</a:clrScheme><a:fontScheme name="Plain"><a:majorFont>' . $font
                . '</a:majorFont><a:minorFont>' . $font . '</a:minorFont></a:fontScheme><a:fmtScheme name="Plain"><a:fillStyleLst>'
                . str_repeat($fill, 3) . '</a:fillStyleLst><a:lnStyleLst>' . str_repeat($line, 3) . '</a:lnStyleLst><a:effectStyleLst>'
                . str_repeat($effect, 3) . '</a:effectStyleLst><a:bgFillStyleLst>' . str_repeat($fill, 3)
                . '</a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>',
        ]);
    }

    /**
     * An Excel file with two sheets that kept their first names, and a picture on the second one.
     *
     * @param string $path Full path of the new file.
     */
    public static function sheet(string $path): void {
        $s = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $data = '<sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Probe</t></is></c></row></sheetData>';
        $place = static fn(string $name, int $at): string => '<xdr:' . $name . '><xdr:col>' . $at . '</xdr:col><xdr:colOff>0</xdr:colOff>'
            . '<xdr:row>' . $at . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:' . $name . '>';
        self::archive($path, self::frame('xl/workbook.xml', 'spreadsheetml.sheet.main', ['xl/worksheets/sheet1.xml' =>
            'spreadsheetml.worksheet', 'xl/worksheets/sheet2.xml' => 'spreadsheetml.worksheet', 'xl/drawings/drawing1.xml' => 'drawing']) + [
            'xl/workbook.xml' => '<workbook ' . $s . '><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/><sheet name="Messwerte"'
                . ' sheetId="2" r:id="rId2"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => self::relations(['rId1' => ['worksheet', 'worksheets/sheet1.xml'],
                'rId2' => ['worksheet', '/xl/worksheets/sheet2.xml']]),
            'xl/worksheets/sheet1.xml' => '<worksheet ' . $s . '>' . $data . '</worksheet>',
            'xl/worksheets/sheet2.xml' => '<worksheet ' . $s . '>' . $data . '<drawing r:id="rId1"/></worksheet>',
            'xl/worksheets/_rels/sheet2.xml.rels' => self::relations(['rId1' => ['drawing', '../drawings/drawing1.xml']]),
            'xl/drawings/drawing1.xml' => '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"'
                . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><xdr:twoCellAnchor>' . $place('from', 1) . $place('to', 4)
                . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Picture 1"/><xdr:cNvPicPr/></xdr:nvPicPr><xdr:blipFill><a:blip'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rId1"/><a:stretch><a:fillRect/>'
                . '</a:stretch></xdr:blipFill><xdr:spPr><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic>'
                . '<xdr:clientData/></xdr:twoCellAnchor></xdr:wsDr>',
            'xl/drawings/_rels/drawing1.xml.rels' => self::relations(['rId1' => ['image', '../media/image1.png']]),
            'xl/media/image1.png' => self::png(),
        ]);
    }

    /**
     * An OpenDocument text: German marked as English, a picture without description, a table without header row.
     *
     * @param string $path Full path of the new file.
     */
    public static function open_text(string $path): void {
        $ns = '';
        foreach (['office', 'text', 'table', 'style', 'meta', 'manifest'] as $name) {
            $ns .= ' xmlns:' . $name . '="urn:oasis:names:tc:opendocument:xmlns:' . $name . ':1.0"';
        }
        $ns .= ' xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0" xmlns:xlink="http://www.w3.org/1999/xlink"'
            . ' xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0" office:version="1.3"';
        $cell = static fn(string $words): string => '<table:table-cell office:value-type="string"><text:p>' . $words
            . '</text:p></table:table-cell>';
        $type = 'application/vnd.oasis.opendocument.text';
        self::archive($path, [
            'mimetype' => $type,
            'content.xml' => '<office:document-content' . $ns . '><office:body><office:text><text:h text:outline-level="1">Praktikum</text:h>'
                . '<text:p>' . self::GERMAN . '</text:p><text:p><draw:frame draw:name="Bild1" text:anchor-type="as-char" svg:width="3cm"'
                . ' svg:height="2cm"><draw:image xlink:href="Pictures/a.png" xlink:type="simple"/></draw:frame></text:p><table:table'
                . ' table:name="T1"><table:table-column table:number-columns-repeated="2"/><table:table-row>' . $cell('Probe') . $cell('Wert')
                . '</table:table-row><table:table-row>' . $cell('A') . $cell('1') . '</table:table-row></table:table></office:text>'
                . '</office:body></office:document-content>',
            'styles.xml' => '<office:document-styles' . $ns . '><office:styles><style:default-style style:family="paragraph">'
                . '<style:text-properties fo:language="en" fo:country="US"/></style:default-style></office:styles></office:document-styles>',
            'meta.xml' => '<office:document-meta' . $ns . '><office:meta><dc:title>Dokument1</dc:title></office:meta></office:document-meta>',
            'Pictures/a.png' => self::png(),
            'META-INF/manifest.xml' => '<manifest:manifest' . $ns . '><manifest:file-entry manifest:full-path="/" manifest:media-type="'
                . $type . '"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/><manifest:file-entry'
                . ' manifest:full-path="styles.xml" manifest:media-type="text/xml"/><manifest:file-entry manifest:full-path="meta.xml"'
                . ' manifest:media-type="text/xml"/><manifest:file-entry manifest:full-path="Pictures/a.png"'
                . ' manifest:media-type="image/png"/></manifest:manifest>',
        ]);
    }

    /**
     * A PDF file with one page and no title, language or tags.
     *
     * @param string $path Full path of the new file.
     * @param string $catalog More entries for the catalogue.
     * @param string $trailer More entries for the trailer.
     * @param string $extra Object number 6.
     */
    public static function pdf(string $path, string $catalog = '', string $trailer = '', string $extra = 'null'): void {
        $text = 'BT /F1 24 Tf 72 700 Td (Lab course) Tj ET';
        $objects = [1 => '<</Type/Catalog/Pages 2 0 R' . $catalog . '>>', 2 => '<</Type/Pages/Kids[3 0 R]/Count 1>>',
            3 => '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
            4 => '<</Length ' . strlen($text) . ">>\nstream\n" . $text . "\nendstream",
            5 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>', 6 => $extra];
        $data = "%PDF-1.4\n";
        $table = "xref\n0 7\n0000000000 65535 f \n";
        foreach ($objects as $number => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($data));
            $data .= $number . " 0 obj\n" . $object . "\nendobj\n";
        }
        $start = strlen($data);
        file_put_contents($path, $data . $table . 'trailer<</Size 7/Root 1 0 R' . $trailer . ">>\nstartxref\n" . $start . "\n%%EOF\n");
    }

    /**
     * One of the other samples with other words in all its paragraphs.
     *
     * @param string $path Full path of the new file.
     * @param string $kind Kind of sample.
     * @param string $text The words.
     */
    public static function translated(string $path, string $kind, string $text): void {
        self::$kind($path);
        $zip = new \ZipArchive();
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('~(document|slide\d+|content)\.xml$~', $name)) {
                $xml = $zip->getFromName($name);
                $new = preg_replace('~(<(?:w:t|a:t|text:p|text:h)\b[^>/]*>)[^<]+~', '${1}' . $text, $xml);
                $zip->addFromString($name, $new);
            }
        }
        $zip->close();
    }

    /**
     * A page of HTML: no title, no language, a picture without description, a table without headings, a link "hier".
     *
     * @param string $path Full path of the new file.
     */
    public static function web(string $path): void {
        file_put_contents($path, "<!DOCTYPE html>\r\n<HTML><head><meta name=viewport content='user-scalable=no'>\n"
            . '<script>if (a < b) document.write("<img src=x>");</script><!-- <img src="old.png"> --></head><body class="a>b">'
            . '<h1>Zellen &amp; Gewebe</h1><h3>Die Zelle</h3><p>' . self::german() . '</p>'
            . "<img src='zelle.png?v=2'><img src=\"linie.png\" alt=\"\"><img alt=\"IMG_2034.JPG\" src=b.jpg>"
            . '<table><tr><td>Jahr<td class="x">Ertrag</td></tr><tr><td>2025</td><td>12</td></tr></table>'
            . '<a href="https://example.org/">hier</a><video src="a.mp4"></video></body></HTML>');
    }

    /**
     * Some German sentences, enough to recognise the language.
     *
     * @return string
     */
    private static function german(): string {
        return str_repeat('Die Zelle ist der kleinste Teil des Lebens und wird von einer Membran umgeben. ', 8);
    }

    /**
     * An electronic book with two chapters.
     *
     * @param string $path Full path of the new file.
     * @param string[] $more More parts by name.
     */
    public static function book(string $path, array $more = []): void {
        $page = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml"><head><title>x</title>'
            . '</head><body>';
        self::archive($path, $more + [
            'mimetype' => 'application/epub+zip',
            'META-INF/container.xml' => '<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles>'
                . '<rootfile full-path="OEBPS/book.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
            'OEBPS/book.opf' => '<package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata '
                . 'xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Untitled</dc:title></metadata><manifest>'
                . '<item id="a" href="text/one.xhtml" media-type="application/xhtml+xml"/>'
                . '<item id="b" href="text/two%20b.xhtml" media-type="application/xhtml+xml"/></manifest>'
                . '<spine><itemref idref="a"/><itemref idref="b"/></spine></package>',
            'OEBPS/text/one.xhtml' => $page . '<h1>Zellen</h1><p>A&nbsp;B ' . self::german() . '</p>'
                . '<img src="../images/p.png"/></body></html>',
            'OEBPS/text/two b.xhtml' => $page . '<p>Ende</p><img src="../images/p.png"/><table><tr><td>a</td><td>b</td></tr>'
                . '<tr><td>1</td><td>2</td></tr></table></body></html>',
            'OEBPS/images/p.png' => self::png(),
        ]);
    }

    /**
     * The beginning of an MP4 file with the given tracks.
     *
     * @param string $path Full path of the new file.
     * @param string[] $tracks Kinds of tracks as four letters.
     */
    public static function film(string $path, array $tracks = ['vide', 'soun']): void {
        $box = static fn(string $type, string $content): string => pack('N', strlen($content) + 8) . $type . $content;
        $moov = $box('mvhd', str_repeat("\0", 100));
        foreach ($tracks as $track) {
            $moov .= $box('trak', $box('tkhd', str_repeat("\0", 84)) . $box('mdia', $box('hdlr', "\0\0\0\0\0\0\0\0" . $track)));
        }
        // The large part comes first, with a size of 64 bits, as cameras write it.
        $data = pack('N', 1) . 'mdat' . pack('J', 1016) . str_repeat("\xAA", 1000);
        file_put_contents($path, $box('ftyp', 'isom') . $data . $box('moov', $moov));
    }

    /**
     * Adds a file resource with one of the samples to a course, as the current person.
     *
     * @param \testing_data_generator $generator The generator.
     * @param int $courseid The course.
     * @param string $kind Kind of sample, the name of one of the functions above.
     * @param string $name Name of the file.
     * @return \stored_file
     */
    public static function resource(
        \testing_data_generator $generator,
        int $courseid,
        string $kind,
        string $name
    ): \stored_file {
        global $USER;
        $path = make_request_directory() . '/sample';
        self::$kind($path);
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draft,
            'filepath' => '/',
            'filename' => $name,
        ], $path);
        $module = $generator->create_module('resource', ['course' => $courseid, 'name' => $name, 'files' => $draft]);
        $context = \context_module::instance($module->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        return reset($files);
    }
}
