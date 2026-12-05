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
 * Finds the resources of a course for which AI content can be generated.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2;

/**
 * Same filters as the block (file type, Google Slides URL, hide tag), but without a logged in user.
 */
class resource_scanner {
    /**
     * Returns the supported resources of a course (forums are not included).
     *
     * @param int $courseid Course id.
     * @return array List of objects with: id (course module id), type ('resource'|'url'), sourcehash.
     */
    public static function get_candidates(int $courseid): array {
        global $DB;

        $allowedextensions = text_extractor::block_smartedu_m2_get_valid_file_types();
        $courseinfo = get_fast_modinfo($courseid);
        $result = [];

        foreach ($courseinfo->cms as $item) {
            // Only resources that are visible and not being deleted.
            if (!$item->visible || !empty($item->deletioninprogress)) {
                continue;
            }
            if ($item->modname !== 'resource' && $item->modname !== 'url') {
                continue;
            }

            // Exclude resources with the hide tag.
            $exclude = false;
            foreach (\core_tag_tag::get_item_tags('core', 'course_modules', $item->id) as $tag) {
                if ($tag->name === constants::TAG_HIDE) {
                    $exclude = true;
                    break;
                }
            }
            if ($exclude) {
                continue;
            }

            if ($item->modname === 'resource') {
                $res = resource_reader::block_smartedu_m2_read($item->id);
                if (!$res || empty($res->file)) {
                    continue;
                }
                $extension = strtolower(pathinfo($res->file->get_filename(), PATHINFO_EXTENSION));
                if (!in_array($extension, $allowedextensions)) {
                    continue;
                }
                $sourcehash = (string)$res->file->get_contenthash();
            } else {
                $url = $DB->get_record('url', ['id' => $item->instance], '*', IGNORE_MISSING);
                if (!$url) {
                    continue;
                }
                // Only Google Slides presentations are supported.
                if (!preg_match('/https:\/\/docs\.google\.com\/presentation\/d\/[^\/]+/i', $url->externalurl)) {
                    continue;
                }
                $sourcehash = sha1($url->externalurl . '|' . $url->timemodified);
            }

            $result[] = (object)[
                'id' => (int)$item->id,
                'type' => $item->modname,
                'sourcehash' => $sourcehash,
            ];
        }

        return $result;
    }
}
