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
use block_smartedu_m2\content_too_long_exception;
use block_smartedu_m2\content_source;
use block_smartedu_m2\queue_manager;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

\require_login();


// Set up the page URL and title.
$resourceid = required_param('resourceid', PARAM_INT);
$resourcetype = required_param('resourcetype', PARAM_TEXT);
$summarytype = required_param('summarytype', PARAM_TEXT);
$questionsnumber = required_param('nquestions', PARAM_INT);
$generatestudyguide = required_param('generatestudyguide', PARAM_INT);
$generatemindmap = required_param('generatemindmap', PARAM_INT);

$validsummarytypes = ['simple', 'detailed', 'none'];
if (!in_array($summarytype, $validsummarytypes, true)) {
    $summarytype = 'simple';
}

if ($resourcetype != 'resource' && $resourcetype != 'url') {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
}

if (!$cm = get_coursemodule_from_id($resourcetype, $resourceid)) {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
}

// Retrieve the resource record from the database.
$context = context_module::instance($cm->id);
$course = get_course($cm->course);

// Set the course on the page BEFORE require_login(). Building the course modinfo cache (which
// require_login triggers, e.g. right after "Purge all caches") can call third-party plugins
// (such as mod_moochat) that initialise the theme; if the page course is still the site course at that
// point, the later $PAGE->set_course() throws "theme already set" (codingerror).
$PAGE->set_course($course);
$PAGE->set_context(context_course::instance($course->id)); // Define o contexto como o curso.

require_login($course, true, $cm);

// Ensure the user has the capability to view the resource.
require_capability('mod/resource:view', $context);
$PAGE->requires->js_call_amd('block_smartedu_m2/results', 'init');

$PAGE->set_url(new moodle_url('/blocks/smartedu_m2/results.php', [
    'resourceid' => $resourceid,
    'resourcetype' => $resourcetype,
    'summarytype' => $summarytype,
    'nquestions' => $questionsnumber,
    'generatestudyguide' => $generatestudyguide,
    'generatemindmap' => $generatemindmap,
]));

$PAGE->set_title(get_string('pluginname', 'block_smartedu_m2'));
$PAGE->set_heading($course->fullname); // Define o título do cabeçalho como o nome do curso.


$haserror = false;
$errormessage = '';
$datatemplate = [
    'has_summary' => false,
    'summary' => '',
    'has_studyguide' => false,
    'study_script' => '',
    'has_mindmap' => false,
    'has_questions' => false,
    'questions' => [],
];

try {
    $enablecache = get_config('block_smartedu_m2', 'enablecache');
    $backgroundmode = block_smartedu_m2_background_enabled();
    $resourcetypeval = $resourcetype;

    // Key of this resource + these block settings (the block builds the very same key for the link colour).
    $opts = [
        'summarytype' => $summarytype,
        'nquestions' => (int)$questionsnumber,
        'generatestudyguide' => (int)$generatestudyguide,
        'generatemindmap' => (int)$generatemindmap,
    ];
    $sourcehash = content_source::get_source_hash($cm, $resourcetypeval);
    $statuskey = block_smartedu_m2_status_key(
        (int)$cm->id,
        $sourcehash,
        $summarytype,
        (int)$questionsnumber,
        (int)$generatestudyguide,
        (int)$generatemindmap
    );

    // Scheduled generation mode: when the content is not generated yet, the AI is NOT called here.
    // The resource is queued with a higher priority and the user gets a "being prepared" message,
    // so many simultaneous clicks cost only a few cheap database queries.
    $notready = $backgroundmode && !$DB->record_exists('block_smartedu_m2_status', ['keyhash' => $statuskey]);

    if ($notready) {
        // The scheduled task found the document too long: say so, there is nothing to wait for.
        $toolong = queue_manager::get_toolong_message($statuskey);
        if ($toolong === null) {
            queue_manager::enqueue(
                (int)$course->id,
                (int)$cm->id,
                $resourcetypeval,
                $sourcehash,
                $opts,
                queue_manager::PRIORITY_CLICK
            );
        }

        $datatemplate['no_content_generated'] = true;
        $datatemplate['no_content_message'] = $toolong ?? get_string('contentpreparing', 'block_smartedu_m2');
        $classtitle = format_string($cm->name);
    } else {
        $source = content_source::get_text($cm, $resourcetypeval);
        $content = $source->content;
        $classtitle = $source->title;

        // Retrieve API key and AI provider configuration.
        $apikey = get_config('block_smartedu_m2', 'apikey');
        $aiprovider = get_config('block_smartedu_m2', 'aiprovider');
        $aimodel = get_config('block_smartedu_m2', 'aimodel');
        $apiurl = get_config('block_smartedu_m2', 'apiurl');

        $cg = new content_generator($aiprovider, $aimodel, $apiurl, $apikey, $enablecache);
        if ($backgroundmode) {
            // Scheduled generation mode: this page only reads the cache, the AI is called by the scheduled task.
            $cg->set_cache_only(true);
        }
        $tgenerate = microtime(true);

        // Generate summary when enabled by summary type.
        if ($summarytype !== 'none') {
            if ($summarytype == 'detailed') {
                $prompt = block_smartedu_m2_get_prompt('detailedsummary', ['{$a}' => $content]);
            } else {
                $prompt = block_smartedu_m2_get_prompt('simplesummary', ['{$a}' => $content]);
            }

            $response = $cg->block_smartedu_m2_generate($prompt);
            $summary = trim((string)($response ?? ''));
            if ($summary !== '') {
                $datatemplate['summary'] = $summary;
                $datatemplate['has_summary'] = true;
            }
        }

        // Generate study script.
        if ($generatestudyguide) {
            $prompt = block_smartedu_m2_get_prompt('studyscript', ['{$a}' => $content]);
            $response = $cg->block_smartedu_m2_generate($prompt);
            $response = preg_replace('/```html\s*(.*?)\s*```/s', '$1', (string)($response ?? ''));
            $response = trim($response);
            if ($response !== '') {
                $datatemplate['study_script_title'] = get_string('studyscript:title', 'block_smartedu_m2');
                $datatemplate['study_script'] = $response;
                $datatemplate['has_studyguide'] = true;
            }
        }

        if ($generatemindmap) {
            $prompt = block_smartedu_m2_get_prompt('mindmap', ['{$a}' => $content]);
            $response = $cg->block_smartedu_m2_generate($prompt, true);

            $mindmapdata = trim((string)($response ?? ''));
            if ($mindmapdata !== '') {
                $datatemplate['mind_map_title'] = get_string('mindmap:title', 'block_smartedu_m2');
                $datatemplate['has_mindmap'] = true;
                $PAGE->requires->js_call_amd('block_smartedu_m2/mindmap', 'init', [
                    'mindMapData' => $mindmapdata,
                ]);
            }
        }

        if ($questionsnumber > 0) {
            $params = [
                'numquestions' => $questionsnumber,
                'classcontent' => $content,
            ];

            $prompt = block_smartedu_m2_get_prompt('quizz', [
                '{$a->numquestions}' => $params['numquestions'],
                '{$a->classcontent}' => $params['classcontent'],
            ]);
            $response = $cg->block_smartedu_m2_generate($prompt, true);

            $data = json_decode((string)($response ?? ''));

            if (json_last_error() === JSON_ERROR_NONE && !empty($data->questions) && is_array($data->questions)) {
                foreach ($data->questions as $index => $question) {
                    if (
                        empty($question->question) ||
                        empty($question->options) ||
                        empty($question->feedbacks) ||
                        empty($question->correct_option)
                    ) {
                        continue;
                    }

                    $datatemplate['questions'][] = [
                        'question_number' => $index + 1,
                        'question_text' => $question->question,
                        'option_a' => $question->options->A ?? '',
                        'option_b' => $question->options->B ?? '',
                        'option_c' => $question->options->C ?? '',
                        'option_d' => $question->options->D ?? '',
                        'feedback_a' => $question->feedbacks->A ?? '',
                        'feedback_b' => $question->feedbacks->B ?? '',
                        'feedback_c' => $question->feedbacks->C ?? '',
                        'feedback_d' => $question->feedbacks->D ?? '',
                        'correct_option' => $question->correct_option,
                    ];
                }

                if (!empty($datatemplate['questions'])) {
                    $datatemplate['has_questions'] = true;
                }
            }
        }

        if (debugging('', DEBUG_DEVELOPER)) {
            debugging(sprintf('SmartEdu generate (AI or cache): %.2fs', microtime(true) - $tgenerate));
        }

        $hasanycontent = $datatemplate['has_summary']
            || $datatemplate['has_studyguide']
            || $datatemplate['has_mindmap']
            || $datatemplate['has_questions'];

        if (!$hasanycontent) {
            $datatemplate['no_content_generated'] = true;
            $datatemplate['no_content_message'] = get_string('nocontentgenerated', 'block_smartedu_m2');
        } else if ($enablecache) {
            // Remember that the content of this resource (with these block settings) is generated,
            // so the block can show its link differently ($statuskey is built above, like in the block).
            // The status is only a visual extra: a failure here (e.g. the plugin was not upgraded yet,
            // or two requests insert the same key at once) must not turn a successful generation into an error page.
            try {
                if (
                    $DB->get_manager()->table_exists('block_smartedu_m2_status')
                    && !$DB->record_exists('block_smartedu_m2_status', ['keyhash' => $statuskey])
                ) {
                    $DB->insert_record('block_smartedu_m2_status', (object)[
                        'courseid' => $course->id,
                        'cmid' => $cm->id,
                        'keyhash' => $statuskey,
                        'timecreated' => time(),
                    ]);
                }
            } catch (\Throwable $statuserror) {
                debugging('SmartEdu status write failed: ' . $statuserror->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    // Content generation finished.
    $datatemplate['has_error'] = false;
    $datatemplate['resource_name'] = $classtitle;


    $datatemplate['send_responses_label'] = get_string('quizz:sendresponses', 'block_smartedu_m2');
    $datatemplate['correct_answer_label'] = get_string('quizz:correct', 'block_smartedu_m2');
    $datatemplate['wrong_answer_label'] = get_string('quizz:wrong', 'block_smartedu_m2');
    $datatemplate['response_label'] = get_string('quizz:showresponse', 'block_smartedu_m2');
} catch (content_too_long_exception $e) {
    // The document is longer than the AI model can take: nothing is sent to the AI, and the user gets
    // a "no content generated" type message (not an error box).
    $datatemplate['has_error'] = false;
    $datatemplate['no_content_generated'] = true;
    $datatemplate['no_content_message'] = $e->getMessage();
    $datatemplate['resource_name'] = format_string($cm->name);
} catch (Exception $e) {
    $haserror = true;
    $errormessage = $e->getMessage();
    $datatemplate['has_error'] = true;
    $datatemplate['error_message'] = $errormessage;
}

// Output the page.
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_smartedu_m2/results', $datatemplate);
echo $OUTPUT->footer();
