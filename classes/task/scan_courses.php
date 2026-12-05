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
 * Scheduled task: queues the resources that have no generated content yet.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2\task;

use block_smartedu_m2\queue_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/blocks/smartedu_m2/lib.php');

/**
 * Looks through the courses that have the block and queues the new/changed resources.
 */
class scan_courses extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:scancourses', 'block_smartedu_m2');
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute() {
        if (!block_smartedu_m2_background_enabled()) {
            mtrace('SmartEdu: scheduled generation is off (or the AI cache is off), nothing to do.');
            return;
        }

        queue_manager::scan();
    }
}
