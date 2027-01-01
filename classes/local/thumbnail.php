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
 * Small copies of pictures, sent inside of the page. The picture itself never reaches the browser, because it comes
 * from a file nobody has looked into.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thumbnail {
    /** @var int Longest side in pixels. */
    private const SIDE = 240;

    /** @var int Most pixels of the original. Each needs at least four bytes of memory. */
    private const MAXPIXELS = 20000000;

    /**
     * Address with the small copy in it.
     *
     * @param string $content Content of the picture.
     * @return string Empty for drawings and broken pictures.
     */
    public static function address(string $content): string {
        $size = $content === '' ? false : @getimagesizefromstring($content);
        $types = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP];
        if (!$size || !in_array($size[2], $types, true) || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAXPIXELS) {
            return '';
        }
        $image = @imagecreatefromstring($content);
        if (!$image) {
            return '';
        }
        $scale = min(1, self::SIDE / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        ob_start();
        imagepng($small);
        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }
}
