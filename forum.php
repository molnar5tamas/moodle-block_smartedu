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
 * Quizz page for the block_smartedu_m2 plugin.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_smartedu_m2\content_generator;
use block_smartedu_m2\ai_cache;
use block_smartedu_m2\forum_reader;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

\require_login();

$forumid = required_param('forumid', PARAM_INT);
$forumtype = required_param('forumtype', PARAM_TEXT);
$summarytype = required_param('summarytype', PARAM_TEXT);

$validsummarytypes = ['simple', 'detailed', 'none'];
if (!in_array($summarytype, $validsummarytypes, true)) {
    $summarytype = 'simple';
}

try {
    $datatemplate = [
        'has_error' => false,
        'discussions' => [],
        'no_content_generated' => false,
    ];

    // Retrieve the course module for the given resource ID.
    if (!$cm = get_coursemodule_from_id('forum', $forumid)) {
        throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
    }

    $context = context_module::instance($cm->id);
    $PAGE->set_context($context);
        $course = get_course($cm->course);

    require_login($course, true, $cm);

    $PAGE->set_url(new moodle_url('/blocks/smartedu_m2/forum.php', [
        'forumid' => $forumid,
        'forumtype' => $forumtype,
        'summarytype' => $summarytype,
    ]));

    $PAGE->set_title(get_string('pluginname', 'block_smartedu_m2'));
    $PAGE->set_heading($course->fullname);

    $discussions = forum_reader::block_smartedu_m2_read($forumid, $forumtype);
    $jsondiscussions = json_encode($discussions->discussions, JSON_UNESCAPED_UNICODE);

    // Retrieve API key and AI provider configuration.
    $apikey = get_config('block_smartedu_m2', 'apikey');
    $aiprovider = get_config('block_smartedu_m2', 'aiprovider');
    $aimodel = get_config('block_smartedu_m2', 'aimodel');
    $apiurl = get_config('block_smartedu_m2', 'apiurl');
    $enablecache = get_config('block_smartedu_m2', 'enablecache');

    if ($summarytype !== 'none') {
        $cg = new content_generator($aiprovider, $aimodel, $apiurl, $apikey, $enablecache);

        $prompt = block_smartedu_m2_get_prompt('forum', ['{$a}' => $jsondiscussions]);
        $response = $cg->block_smartedu_m2_generate($prompt, true);

        $data = json_decode((string)($response ?? ''));

        if (json_last_error() === JSON_ERROR_NONE && !empty($data->summaries) && is_array($data->summaries)) {
            foreach ($data->summaries as $item) {
                $name = trim((string)($item->name ?? ''));
                $content = trim((string)($item->content ?? ''));

                if ($name === '' || $content === '') {
                    continue;
                }

                $datatemplate['discussions'][] = [
                    'name' => $name,
                    'content' => $content,
                ];
            }
        }
    }

    if (empty($datatemplate['discussions'])) {
        $datatemplate['no_content_generated'] = true;
        $datatemplate['no_content_message'] = get_string('nocontentgenerated', 'block_smartedu_m2');
    }
} catch (Exception $e) {
    $haserror = true;
    $errormessage = $e->getMessage();
    $datatemplate['haserror'] = true;
    $datatemplate['errormessage'] = $errormessage;
}

// Output the page.
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_smartedu_m2/forum', $datatemplate);
echo $OUTPUT->footer();
