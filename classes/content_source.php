<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Reads the text of a course resource (shared by results.php and the scheduled tasks).
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2;

/**
 * Extracts the lesson text of a file resource or of a Google Slides URL resource.
 */
class content_source {
    /** @var int Context length (tokens) assumed when the setting was never saved. */
    const DEFAULT_CONTEXT_LENGTH = 65536;

    /**
     * Approximate number of characters per token. Deliberately low (conservative): English text has
     * about 4 characters per token, but accented languages such as Hungarian need more tokens.
     * (65536 tokens ~ 160,000 characters.)
     */
    const CHARS_PER_TOKEN = 2.5;

    /** @var int Tokens kept free for the prompt instructions and for the answer of the AI. */
    const RESERVED_TOKENS = 2000;

    /**
     * Maximum number of characters a document text may have, estimated from the context length
     * (in tokens) set in the plugin settings. 0 means "no limit" (setting 0).
     *
     * @return int
     */
    public static function get_max_chars(): int {
        $value = get_config('block_smartedu_m2', 'contextlength');
        $tokens = ($value === false || $value === null || $value === '') ? self::DEFAULT_CONTEXT_LENGTH : (int)$value;
        if ($tokens <= 0) {
            return 0;
        }

        $usable = max(500, $tokens - self::RESERVED_TOKENS);
        return (int)floor($usable * self::CHARS_PER_TOKEN);
    }

    /**
     * Cheap hash that changes when the source changes (no text extraction).
     *
     * Must stay identical to the hash the block uses for the link status.
     *
     * @param \stdClass $cm Course module record (needs id and instance).
     * @param string $resourcetype 'resource' or 'url'.
     * @return string
     */
    public static function get_source_hash(\stdClass $cm, string $resourcetype): string {
        global $DB;

        if ($resourcetype === 'resource') {
            $res = resource_reader::block_smartedu_m2_read($cm->id);
            return (string)$res->file->get_contenthash();
        }

        $url = $DB->get_record('url', ['id' => $cm->instance], '*', MUST_EXIST);
        return sha1($url->externalurl . '|' . $url->timemodified);
    }

    /**
     * Reads the resource and returns its title and extracted text.
     *
     * @param \stdClass $cm Course module record (needs id and instance).
     * @param string $resourcetype 'resource' or 'url'.
     * @return \stdClass Properties: title, content.
     * @throws \Exception When the resource cannot be read or has no text.
     */
    public static function get_text(\stdClass $cm, string $resourcetype): \stdClass {
        global $DB;

        $tempdir = make_request_directory();

        if ($resourcetype === 'resource') {
            $res = resource_reader::block_smartedu_m2_read($cm->id);
            $filename = $res->file->get_filename();

            // Safe ASCII name in the temporary directory (the original name may contain
            // accents/spaces, which are problematic for external programs).
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $fullpath = $tempdir . '/source.' . $extension;
            $res->file->copy_content_to($fullpath);
            $title = $res->name;
        } else {
            $url = $DB->get_record('url', ['id' => $cm->instance], '*', MUST_EXIST);
            $externalurl = $url->externalurl;
            $title = $url->name;

            if (preg_match('#^(https://docs\.google\.com/[^/]+/d/[^/]+)#', $externalurl, $matches)) {
                $externalurl = $matches[1];
            }

            $pdfcontent = file_get_contents("$externalurl/export/pdf");
            if ($pdfcontent === false) {
                throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
            }

            $fullpath = $tempdir . '/file_' . uniqid() . '.pdf';
            file_put_contents($fullpath, $pdfcontent);
        }

        try {
            // The PDF engine (pdftotext/poppler or the PHP parser) is chosen in the plugin settings,
            // see text_extractor.
            $content = text_extractor::block_smartedu_m2_convert_to_text($fullpath);
        } finally {
            if (file_exists($fullpath)) {
                @unlink($fullpath);
            }
        }

        if ($content == '') {
            throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
        }

        // A huge document (e.g. 1000 pages) would exceed the context of the AI model and cost a lot:
        // compare its real length with the limit estimated from the context length.
        $maxchars = self::get_max_chars();
        if ($maxchars > 0) {
            $length = \core_text::strlen($content);
            if ($length > $maxchars) {
                throw new content_too_long_exception($length, $maxchars);
            }
        }

        return (object)['title' => $title, 'content' => $content];
    }
}
