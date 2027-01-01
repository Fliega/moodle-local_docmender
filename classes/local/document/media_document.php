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
 * Films, sound and photos. Only the list of tracks is read, so a film of two gigabytes takes no longer than a short one.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class media_document implements document {
    /** @var int Largest list of tracks of an MP4 file. */
    private const MAXTRACKS = 33554432;

    /** @var int Most boxes that are looked at. */
    private const MAXBOXES = 10000;

    /** @var string[] Boxes of an MP4 file that hold other boxes on the way to the kind of a track. */
    private const CONTAINERS = ['trak', 'mdia'];

    /** @var bool[] Kinds of tracks: video, audio and text. */
    private array $tracks = [];

    /** @var bool Whether it is a photo. */
    private bool $isphoto = false;

    /**
     * Reads the list of tracks.
     *
     * @param resource $handle The opened file.
     * @throws unreadable_exception
     */
    public function __construct($handle) {
        $start = (string) fread($handle, 4096);
        $this->isphoto = self::is_photo($start);
        if ($this->isphoto) {
            return;
        }
        if (substr($start, 4, 4) === 'ftyp' || in_array(substr($start, 4, 4), ['moov', 'mdat', 'wide', 'free'], true)) {
            $this->read_boxes($handle);
        } else if (str_starts_with($start, "\x1A\x45\xDF\xA3")) {
            // Matroska and WebM name the format of each track near the beginning.
            $start .= (string) stream_get_contents($handle, 2097152);
            $this->tracks = array_filter([
                'video' => preg_match('/V_(VP\d|AV1|MPEG)/', $start),
                'audio' => preg_match('/A_(OPUS|VORBIS|AAC|MPEG|FLAC|PCM)/', $start),
                'text' => preg_match('/S_(TEXT|VOBSUB|HDMV|DVBSUB)|D_WEBVTT/', $start),
            ]);
        } else if (str_starts_with($start, 'OggS')) {
            $this->tracks[str_contains($start, "\x80theora") ? 'video' : 'audio'] = true;
        } else if (
            str_starts_with($start, 'ID3') || str_starts_with($start, 'fLaC') || preg_match('/^\xFF[\xE0-\xFF]/', $start)
            || preg_match('/^RIFF.{4}WAVE/s', $start)
        ) {
            $this->tracks['audio'] = true;
        }
        if (!$this->tracks) {
            throw new unreadable_exception('unsupported', 'unknown film or sound');
        }
    }

    /**
     * Whether a file begins like a photo.
     *
     * @param string $start First bytes.
     * @return bool
     */
    private static function is_photo(string $start): bool {
        return str_starts_with($start, "\x89PNG") || str_starts_with($start, "\xFF\xD8\xFF") || str_starts_with($start, 'GIF8')
            || preg_match('/^RIFF.{4}WEBP/s', $start);
    }

    /**
     * Goes through the outer boxes of an MP4 file until the list of tracks.
     *
     * @param resource $handle The opened file.
     * @throws unreadable_exception
     */
    private function read_boxes($handle): void {
        $at = 0;
        for ($i = 0; $i < self::MAXBOXES && fseek($handle, $at) === 0; $i++) {
            $header = (string) fread($handle, 16);
            if (strlen($header) < 8) {
                break;
            }
            $size = unpack('N', $header)[1];
            $head = 8;
            if ($size === 1 && strlen($header) === 16) {
                $size = unpack('J', substr($header, 8))[1];
                $head = 16;
            }
            if (substr($header, 4, 4) === 'moov') {
                if ($size > self::MAXTRACKS) {
                    throw new unreadable_exception('toolarge', 'list of tracks');
                }
                fseek($handle, $at + $head);
                $this->read_tracks((string) stream_get_contents($handle, max(0, $size - $head)));
                return;
            }
            if ($size < $head) {
                // Zero means "until the end of the file".
                break;
            }
            $at += $size;
        }
    }

    /**
     * Looks for the kinds of tracks.
     *
     * @param string $boxes Content of a box.
     * @param int $depth How deep it is.
     */
    private function read_tracks(string $boxes, int $depth = 0): void {
        $kinds = ['vide' => 'video', 'soun' => 'audio', 'text' => 'text', 'sbtl' => 'text', 'subt' => 'text', 'clcp' => 'text'];
        $at = 0;
        while ($at + 8 <= strlen($boxes)) {
            $size = unpack('N', $boxes, $at)[1];
            $type = substr($boxes, $at + 4, 4);
            if ($size < 8) {
                return;
            }
            if ($type === 'hdlr' && isset($kinds[substr($boxes, $at + 16, 4)])) {
                $this->tracks[$kinds[substr($boxes, $at + 16, 4)]] = true;
            } else if ($depth < 3 && in_array($type, self::CONTAINERS, true)) {
                $this->read_tracks(substr($boxes, $at + 8, $size - 8), $depth + 1);
            }
            $at += $size;
        }
    }

    #[\Override]
    public function inspect(): report {
        $report = new report($this->isphoto ? 'picture' : 'media');
        if ($this->isphoto) {
            $report->add(new finding('pictureasfile', finding::HINT));
        } else if (empty($this->tracks['text'])) {
            $isfilm = !empty($this->tracks['video']);
            $report->add(new finding($isfilm ? 'medianocaptions' : 'audionotext', $isfilm ? finding::HURDLE : finding::HINT));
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
