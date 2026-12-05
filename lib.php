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
 * Lib file for the block_smartedu_m2 plugin.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('BLOCK_SMARTEDU_M2_TAG_HIDE', 'smartedu-hide');

/**
 * Detects the language of a text with a simple stop-word count.
 *
 * It is used to tell the AI explicitly which language to answer in,
 * because small models tend to answer in the language of the prompt (English).
 *
 * @param string $text The text to analyse.
 * @return string The language name to be used inside a prompt, or a generic
 *                phrase when the language cannot be determined reliably.
 */
function block_smartedu_m2_detect_language(string $text): string {
    $fallback = 'the same language as the lesson content';

    $sample = \core_text::strtolower(\core_text::substr($text, 0, 20000));

    // Letters that exist only in Hungarian.
    if (preg_match_all('/[őű]/u', $sample) >= 3) {
        return 'Hungarian (magyar)';
    }

    $stopwords = [
        'Hungarian (magyar)' => [
            'a', 'az', 'és', 'hogy', 'nem', 'egy', 'van', 'volt', 'meg', 'ez', 'azt', 'mint',
            'vagy', 'csak', 'már', 'még', 'kell', 'lehet', 'között', 'által', 'szerint', 'ami',
            'amely', 'amelyek', 'akkor', 'valamint', 'pedig', 'sem', 'így', 'után', 'előtt',
            'két', 'lesz', 'ezt', 'ebben', 'azonban',
        ],
        'English' => [
            'the', 'and', 'of', 'to', 'in', 'is', 'that', 'it', 'for', 'with', 'was', 'on', 'are',
            'by', 'this', 'be', 'or', 'from', 'at', 'which', 'have', 'has', 'not', 'an', 'but',
        ],
        'German (Deutsch)' => [
            'der', 'die', 'das', 'und', 'ist', 'nicht', 'ein', 'eine', 'zu', 'mit', 'von', 'den',
            'dem', 'für', 'auf', 'sich', 'auch', 'im', 'des', 'sind',
        ],
        'Portuguese (português)' => [
            'o', 'de', 'que', 'e', 'do', 'da', 'em', 'um', 'uma', 'para', 'com', 'não', 'os', 'as',
            'se', 'por', 'mais', 'como', 'dos', 'das', 'no', 'na', 'são', 'ao',
        ],
        'Spanish (español)' => [
            'el', 'la', 'que', 'y', 'en', 'los', 'las', 'un', 'una', 'por', 'con', 'para', 'es',
            'del', 'se', 'no', 'al', 'como', 'más', 'su',
        ],
        'French (français)' => [
            'le', 'la', 'les', 'des', 'et', 'est', 'un', 'une', 'du', 'que', 'pour', 'dans', 'pas',
            'qui', 'sur', 'au', 'ce', 'sont',
        ],
    ];

    preg_match_all('/\p{L}+/u', $sample, $matches);
    $counts = array_count_values($matches[0]);

    $scores = [];
    foreach ($stopwords as $language => $words) {
        $score = 0;
        foreach ($words as $word) {
            $score += $counts[$word] ?? 0;
        }
        $scores[$language] = $score;
    }

    arsort($scores);
    $languages = array_keys($scores);
    $best = $scores[$languages[0]];
    $second = $scores[$languages[1]] ?? 0;

    // Not enough evidence, or two languages are too close: let the model decide.
    if ($best < 5 || $best < $second * 1.3) {
        return $fallback;
    }

    return $languages[0];
}

/**
 * Returns the prompt (admin override or lang default) with placeholders replaced.
 *
 * The admin can edit the prompts in the plugin settings (config name: prompt_<key>).
 * If the stored value is empty, the default from the language file is used.
 *
 * Besides the given replacements, the optional {$language} placeholder is replaced
 * with the language detected in the lesson content.
 *
 * @param string $key          Prompt key, e.g. 'simplesummary', 'detailedsummary',
 *                             'studyscript', 'mindmap', 'quizz', 'forum'.
 * @param array  $replacements Placeholder => value pairs, e.g. ['{$a}' => $content].
 * @return string The prompt with the placeholders replaced.
 */
function block_smartedu_m2_get_prompt(string $key, array $replacements): string {
    $prompt = get_config('block_smartedu_m2', 'prompt_' . $key);
    if ($prompt === false || trim($prompt) === '') {
        $prompt = get_string('prompt:' . $key, 'block_smartedu_m2');
    }

    if (strpos($prompt, '{$language}') !== false && !isset($replacements['{$language}'])) {
        $source = (string)($replacements['{$a}'] ?? $replacements['{$a->classcontent}'] ?? '');
        $replacements['{$language}'] = block_smartedu_m2_detect_language($source);
    }

    // A single-pass replacement, so placeholders inside the lesson content are left untouched.
    return strtr($prompt, $replacements);
}

/**
 * Returns a short hash of the prompts currently in use (admin override or lang default).
 *
 * The AI cache is keyed by the full prompt, so when an admin edits a prompt in the plugin
 * settings, the cached answers no longer match and the content has to be generated again.
 * The hash is part of the status key, so the link in the block turns back to "not generated".
 *
 * @return string
 */
function block_smartedu_m2_prompts_hash(): string {
    static $hash = null;
    if ($hash !== null) {
        return $hash;
    }

    $parts = [];
    foreach (['simplesummary', 'detailedsummary', 'studyscript', 'mindmap', 'quizz'] as $key) {
        $prompt = get_config('block_smartedu_m2', 'prompt_' . $key);
        if ($prompt === false || trim($prompt) === '') {
            $prompt = get_string('prompt:' . $key, 'block_smartedu_m2');
        }
        $parts[] = $key . '=' . $prompt;
    }

    $hash = substr(sha1(implode("\n", $parts)), 0, 12);
    return $hash;
}

/**
 * Builds the key that identifies one generated content set.
 *
 * The key changes when the source file changes, when the block settings change
 * or when the AI prompts are edited, i.e. whenever the AI cache would miss.
 *
 * @param int    $cmid        Course module id.
 * @param string $sourcehash  Hash that changes when the source changes.
 * @param string $summarytype Summary type.
 * @param int    $nquestions  Number of questions.
 * @param int    $studyguide  1/0.
 * @param int    $mindmap     1/0.
 * @return string
 */
function block_smartedu_m2_status_key(
    int $cmid,
    string $sourcehash,
    string $summarytype,
    int $nquestions,
    int $studyguide,
    int $mindmap
): string {
    return sha1(implode('|', [
        $cmid,
        $sourcehash,
        $summarytype,
        $nquestions,
        $studyguide,
        $mindmap,
        block_smartedu_m2_prompts_hash(),
    ]));
}

/**
 * Normalises the block instance configuration (defaults for every missing value).
 *
 * It is used by the block, and by the scheduled tasks that have to know which options
 * (summary type, number of questions...) every course uses, so both always agree.
 *
 * @param object|null $config The block instance config (can be null before the first save).
 * @return array Keys: summarytype, nquestions, generatestudyguide, generatemindmap.
 */
function block_smartedu_m2_get_options($config): array {
    if (!is_object($config)) {
        $config = new \stdClass();
    }

    $summarytype = (isset($config->summarytype) && $config->summarytype !== '') ? $config->summarytype : 'simple';
    if (!in_array($summarytype, ['simple', 'detailed', 'none'], true)) {
        $summarytype = 'simple';
    }

    return [
        'summarytype' => $summarytype,
        'nquestions' => (isset($config->nquestions) && $config->nquestions !== '') ? (int)$config->nquestions : 5,
        'generatestudyguide' => (isset($config->generatestudyguide) && $config->generatestudyguide !== '')
            ? (int)$config->generatestudyguide
            : 1,
        'generatemindmap' => (isset($config->generatemindmap) && $config->generatemindmap !== '')
            ? (int)$config->generatemindmap
            : 1,
    ];
}

/**
 * Tells whether the scheduled (background) generation mode is on.
 *
 * The background mode reads the generated content from the AI cache, so it needs the cache too.
 *
 * @return bool
 */
function block_smartedu_m2_background_enabled(): bool {
    return !empty(get_config('block_smartedu_m2', 'enablecache'))
        && !empty(get_config('block_smartedu_m2', 'backgroundmode'));
}
