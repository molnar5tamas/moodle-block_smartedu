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
 * Generates the AI content of a resource in the background and stores it in the AI cache.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/blocks/smartedu_m2/lib.php');

/**
 * Runs the same prompts as results.php, so results.php later finds every answer in the cache.
 */
class background_generator {
    /**
     * Generates (and caches) all the parts requested by the options.
     *
     * @param \stdClass $cm Course module record.
     * @param string $resourcetype 'resource' or 'url'.
     * @param array $opts Options from block_smartedu_m2_get_options().
     * @return void
     * @throws \Exception When the text cannot be read or the AI returns nothing.
     */
    public static function generate(\stdClass $cm, string $resourcetype, array $opts): void {
        $source = content_source::get_text($cm, $resourcetype);
        $content = $source->content;

        $cg = new content_generator(
            get_config('block_smartedu_m2', 'aiprovider'),
            get_config('block_smartedu_m2', 'aimodel'),
            get_config('block_smartedu_m2', 'apiurl'),
            get_config('block_smartedu_m2', 'apikey'),
            true // The cache must be on: the result is stored there.
        );

        // The prompts (and the json flag) are exactly the ones of results.php.
        if ($opts['summarytype'] !== 'none') {
            $promptkey = ($opts['summarytype'] === 'detailed') ? 'detailedsummary' : 'simplesummary';
            self::run($cg, block_smartedu_m2_get_prompt($promptkey, ['{$a}' => $content]), false);
        }

        if (!empty($opts['generatestudyguide'])) {
            self::run($cg, block_smartedu_m2_get_prompt('studyscript', ['{$a}' => $content]), false);
        }

        if (!empty($opts['generatemindmap'])) {
            self::run($cg, block_smartedu_m2_get_prompt('mindmap', ['{$a}' => $content]), true);
        }

        if ((int)$opts['nquestions'] > 0) {
            $prompt = block_smartedu_m2_get_prompt('quizz', [
                '{$a->numquestions}' => (int)$opts['nquestions'],
                '{$a->classcontent}' => $content,
            ]);
            self::run($cg, $prompt, true);
        }
    }

    /**
     * Sends one prompt (the answer is cached by the content generator).
     *
     * @param content_generator $cg
     * @param string $prompt
     * @param bool $json
     * @return void
     * @throws \Exception When the answer is empty.
     */
    private static function run(content_generator $cg, string $prompt, bool $json): void {
        $response = $cg->block_smartedu_m2_generate($prompt, $json);
        if (trim((string)$response) === '') {
            throw new \Exception('Empty answer from the AI provider');
        }
    }
}
