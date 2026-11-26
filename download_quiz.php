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
 * Download quiz questions and answers as a text file.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_smartedu_m2\text_extractor;
use block_smartedu_m2\content_generator;
use block_smartedu_m2\resource_reader;

require_once(__DIR__ . '/../../config.php');

\require_login();

$resourceid       = required_param('resourceid',        PARAM_INT);
$resourcetype     = required_param('resourcetype',      PARAM_TEXT);
$questions_number = required_param('nquestions',        PARAM_INT);

if ($resourcetype !== 'resource' && $resourcetype !== 'url') {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
}

if (!$cm = get_coursemodule_from_id($resourcetype, $resourceid)) {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
}

$context = context_module::instance($cm->id);
$course  = get_course($cm->course);
$PAGE->set_context(context_course::instance($course->id));

require_login($course, true, $cm);
require_capability('mod/resource:view', $context);

// ── Read the resource and extract text ───────────────────────────────────────

$class_title = '';

if ($resourcetype === 'resource') {
    $res      = resource_reader::block_smartedu_m2_read($resourceid);
    $filename = $res->file->get_filename();
    $tempdir  = make_request_directory('block_smartedu_m2');
    $fullpath = $tempdir . '/' . $filename;
    $res->file->copy_content_to($fullpath);
    $class_title = $res->name;
} else {
    $url          = $DB->get_record('url', ['id' => $cm->instance], '*', MUST_EXIST);
    $external_url = $url->externalurl;
    $class_title  = $url->name;

    if (preg_match('#^(https://docs\.google\.com/[^/]+/d/[^/]+)#', $external_url, $matches)) {
        $external_url = $matches[1];
    }

    $pdf_content = file_get_contents("$external_url/export/pdf");
    if ($pdf_content === false) {
        throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
    }

    $tempdir  = make_request_directory('block_smartedu_m2');
    $filename = 'file_' . time() . '.pdf';
    $fullpath = $tempdir . '/' . $filename;
    file_put_contents($fullpath, $pdf_content);
}

$content = text_extractor::block_smartedu_m2_convert_to_text($fullpath);

if ($content === '') {
    throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
}

// ── Generate questions via AI ─────────────────────────────────────────────────

$api_key     = get_config('block_smartedu_m2', 'apikey');
$ai_provider = get_config('block_smartedu_m2', 'aiprovider');
$ai_model    = get_config('block_smartedu_m2', 'aimodel');
$api_url     = get_config('block_smartedu_m2', 'apiurl');
$enablecache = get_config('block_smartedu_m2', 'enablecache');

$cg = new content_generator($ai_provider, $ai_model, $api_url, $api_key, $enablecache);

$params   = ['numquestions' => $questions_number, 'classcontent' => $content];
$prompt   = get_string('prompt:quizz', 'block_smartedu_m2', $params);
$response = $cg->block_smartedu_m2_generate($prompt, true);

$data = json_decode((string)($response ?? ''));

if (json_last_error() !== JSON_ERROR_NONE || empty($data->questions) || !is_array($data->questions)) {
    throw new \Exception('Could not generate quiz questions.');
}

// ── Build the plain-text output ───────────────────────────────────────────────

$option_labels = ['A', 'B', 'C', 'D'];

$lines = [];

foreach ($data->questions as $index => $question) {
    if (empty($question->question) || empty($question->options) ||
        empty($question->feedbacks) || empty($question->correct_option)) {
        continue;
    }

    $num     = $index + 1;
    $lines[] = "Question $num: " . $question->question;

    foreach ($option_labels as $label) {
        $option_text = $question->options->$label ?? '';
        $lines[]     = "$label) $option_text";
    }

    $lines[] = 'ANSWER: ' . $question->correct_option;
    $lines[] = '';
}

$output = implode("\n", $lines);

// ── Send as a downloadable text file ─────────────────────────────────────────

$safe_title = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $class_title);
$filename   = 'quiz_' . $safe_title . '_' . date('Ymd') . '.txt';

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($output));
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

echo $output;
exit;
