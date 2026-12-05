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
 * Block definition class for the block_smartedu_m2 plugin.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use block_smartedu_m2\text_extractor;
use block_smartedu_m2\resource_reader;
use block_smartedu_m2\constants;

require_once(__DIR__ . '/lib.php');

/**
 * Class block_smartedu_m2
 *
 * Defines the block_smartedu_m2 plugin functionality.
 */
class block_smartedu_m2 extends block_base {
    /**
     * Initialises the block.
     *
     * @return void
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_smartedu_m2');
    }

    /**
     * Gets the block contents.
     *
     * @return string The block HTML.
     */
    public function get_content() {
        global $OUTPUT, $COURSE, $DB;

        if ($this->content !== null) {
            return $this->content;
        }

        $termsofuse = get_string('termsofuse', 'block_smartedu_m2');
        $noresources = get_string('noresources', 'block_smartedu_m2');

        $resources = $this->get_resources_list();
        $data = [
            'resources' => [],
            'termsofuse' => $termsofuse,
            'noresources' => $noresources,
        ];

        // Block settings. $this->config is null until the block configuration is saved for the first
        // time; the helper returns the defaults then (the scheduled tasks use the very same helper).
        $options = block_smartedu_m2_get_options($this->config);
        $summarytype = $options['summarytype'];
        $nquestions = $options['nquestions'];
        $generatestudyguide = $options['generatestudyguide'];
        $generatemindmapp = $options['generatemindmap'];

        // Generation status of the links (green/grey). This is only a visual extra, so it must never
        // break the course page: when the cache is off, the helper function or the status table is
        // missing (plugin not upgraded yet) or the query fails, the links are shown as before.
        $generated = [];
        $statusavailable = false;
        if (get_config('block_smartedu_m2', 'enablecache') && function_exists('block_smartedu_m2_status_key')) {
            try {
                if ($DB->get_manager()->table_exists('block_smartedu_m2_status')) {
                    $generated = array_flip($DB->get_fieldset_select(
                        'block_smartedu_m2_status',
                        'keyhash',
                        'courseid = ?',
                        [$COURSE->id]
                    ));
                    $statusavailable = true;
                }
            } catch (\Throwable $e) {
                debugging('SmartEdu status lookup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        // Scheduled generation mode: links without generated content are "being prepared" (queued),
        // unless the generation failed for good.
        $backgroundmode = $statusavailable && block_smartedu_m2_background_enabled();
        $queuestatus = [];
        if ($backgroundmode) {
            try {
                if ($DB->get_manager()->table_exists('block_smartedu_m2_queue')) {
                    $queuestatus = $DB->get_records_menu(
                        'block_smartedu_m2_queue',
                        ['courseid' => $COURSE->id],
                        '',
                        'keyhash, status'
                    );
                }
            } catch (\Throwable $e) {
                debugging('SmartEdu queue lookup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $backgroundmode = false;
            }
        }

        foreach ($resources as $item) {
            if (strpos($item->type, 'forum_') === 0) {
                $url = new moodle_url('/blocks/smartedu_m2/forum.php', [
                    'forumid' => $item->id,
                    'forumtype' => $item->type,
                    'summarytype' => $summarytype,
                ]);
            } else if ($item->type === 'resource') {
                $url = new moodle_url('/blocks/smartedu_m2/results.php', [
                    'resourceid' => $item->id,
                    'resourcetype' => 'resource',
                    'summarytype' => $summarytype,
                    'nquestions' => $nquestions,
                    'generatestudyguide' => $generatestudyguide,
                    'generatemindmap' => $generatemindmapp,
                ]);
            } else if ($item->type === 'url') {
                $url = new moodle_url('/blocks/smartedu_m2/results.php', [
                    'resourceid' => $item->id,
                    'resourcetype' => 'url',
                    'summarytype' => $summarytype,
                    'nquestions' => $nquestions,
                    'generatestudyguide' => $generatestudyguide,
                    'generatemindmap' => $generatemindmapp,
                ]);
            }

            // Forums use a different flow (forum.php), so they are never marked.
            $showstatus = $statusavailable && ($item->type === 'resource' || $item->type === 'url');
            $isgenerated = false;
            $isqueued = false;
            $statusstring = 'status:notgenerated';
            if ($showstatus) {
                $key = block_smartedu_m2_status_key(
                    (int)$item->id,
                    (string)$item->sourcehash,
                    $summarytype,
                    (int)$nquestions,
                    (int)$generatestudyguide,
                    (int)$generatemindmapp
                );
                $isgenerated = isset($generated[$key]);
                $rowstatus = $queuestatus[$key] ?? '';
                $isqueued = $backgroundmode && !$isgenerated && !in_array($rowstatus, ['failed', 'toolong'], true);
                if ($isgenerated) {
                    $statusstring = 'status:generated';
                } else if ($isqueued) {
                    $statusstring = 'status:queued';
                } else if ($rowstatus === 'toolong') {
                    $statusstring = 'status:toolong';
                }
            }

            $data['resources'][] = [
                'name' => $item->name,
                'type' => $item->type,
                'icon_url' => $item->icon_url,
                'url' => $url->out(false),
                'showstatus' => $showstatus,
                'generated' => $isgenerated,
                'queued' => $isqueued,
                'statustitle' => $showstatus ? get_string($statusstring, 'block_smartedu_m2') : '',
            ];
        }

        $this->content = new \stdClass();
        $this->content->text = $OUTPUT->render_from_template('block_smartedu_m2/block_smartedu_m2', $data);
        $this->content->footer = '';

        return $this->content;
    }

    /**
     * Retrieves the list of resources for the current course.
     *
     * @return array List of resources as objects with id, name, and icon_url.
     */
    private function get_resources_list() {
        global $COURSE, $DB;

        $allowedextensions = text_extractor::block_smartedu_m2_get_valid_file_types();
        $courseinfo = get_fast_modinfo($COURSE->id);
        $resourses = [];

        foreach ($courseinfo->cms as $key => $item) {
            // Exclude resources invisible for users.
            if (!$item->uservisible) {
                continue;
            }

            // Exclude resources with tag 'smartedu_hide'.
            $exclude = false;
            $tags = \core_tag_tag::get_item_tags('core', 'course_modules', $item->id);
            foreach ($tags as $tag) {
                if ($tag->name === constants::TAG_HIDE) {
                    $exclude = true;
                    break;
                }
            }
            if ($exclude) {
                continue;
            }

            if ($item->modname != 'resource' && $item->modname != 'forum' && $item->modname != 'url') {
                continue;
            }

            $type = $item->modname;
            $sourcehash = '';

            if ($type == 'forum') {
                // Exlude foruns of the type 'news'.
                if (!$cm = get_coursemodule_from_id('forum', $item->id)) {
                    continue;
                }

                $forum = $DB->get_record('forum', ['id' => $cm->instance], '*', IGNORE_MISSING);
                if (!$forum || $forum->type === 'blog' || $forum->type === 'news') {
                    continue;
                }

                $type = 'forum_' . $forum->type;
            } else if ($type == 'resource') {
                $res = resource_reader::block_smartedu_m2_read($item->id);
                $filename = $res->file->get_filename();
                $fileextension = substr(strrchr($filename, '.'), 1);

                if (!in_array(strtolower($fileextension), $allowedextensions)) {
                    continue;
                }

                $sourcehash = $res->file->get_contenthash();
            } else if ($type == 'url') {
                $url = $DB->get_record('url', ['id' => $item->instance], '*', IGNORE_MISSING);
                if (!$url) {
                    continue;
                }

                $externalurl = $url->externalurl;
                $pattern = '/https:\/\/docs\.google\.com\/presentation\/d\/[^\/]+/i';
                $isgoogleslides = preg_match($pattern, $externalurl);

                if (!$isgoogleslides) {
                    continue;
                }

                $type = 'url';
                $sourcehash = sha1($url->externalurl . '|' . $url->timemodified);
            }

            $obj = new stdClass();
            $obj->id = $item->id;
            $obj->name = $item->name;
            $obj->type = $type;
            $obj->icon_url = $item->get_icon_url();
            $obj->sourcehash = $sourcehash;

            if (!$item->visible) {
                $obj->name .= get_string('studentinvisible', 'block_smartedu_m2');
            }

            $resourses[] = $obj;
        }

        return $resourses;
    }

    /**
     * Defines in which pages this block can be added.
     *
     * @return array of the pages where the block can be added.
     */
    public function applicable_formats() {
        return [
            'course-view' => true,
        ];
    }

    /**
     * Indicates if the block has a global configuration page.
     *
     * @return bool True if the block has a configuration page, false otherwise.
     */
    public function has_config() {
        return true;
    }
}
