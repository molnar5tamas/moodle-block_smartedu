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
 * Queue of the resources waiting for the scheduled AI generation.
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
 * Fills the queue (scan) and works it off in small batches (process).
 */
class queue_manager {
    /** @var string Queue table. */
    const TABLE = 'block_smartedu_m2_queue';

    /** @var string Waiting for the scheduled task. */
    const PENDING = 'pending';

    /** @var string Being generated right now. */
    const RUNNING = 'running';

    /** @var string Gave up after too many attempts. */
    const FAILED = 'failed';

    /** @var string The document text is longer than the allowed number of characters. */
    const TOOLONG = 'toolong';

    /** @var int Priority of an item somebody clicked on (scanned items have 0). */
    const PRIORITY_CLICK = 10;

    /** @var int Failed items are tried again after this many seconds. */
    const RETRY_FAILED_AFTER = DAYSECS;

    /** @var int A "running" item older than this was left behind by a crashed run. */
    const STUCK_AFTER = 1800;

    /**
     * Builds the status key of a queue item (the same key the block and results.php use).
     *
     * @param int $cmid
     * @param string $sourcehash
     * @param array $opts
     * @return string
     */
    private static function key(int $cmid, string $sourcehash, array $opts): string {
        return block_smartedu_m2_status_key(
            $cmid,
            $sourcehash,
            $opts['summarytype'],
            (int)$opts['nquestions'],
            (int)$opts['generatestudyguide'],
            (int)$opts['generatemindmap']
        );
    }

    /**
     * Adds one resource to the queue (nothing happens when it is generated or queued already).
     *
     * Never throws: queueing is an extra and must not break the page that calls it.
     *
     * @param int $courseid
     * @param int $cmid
     * @param string $resourcetype 'resource' or 'url'.
     * @param string $sourcehash
     * @param array $opts Options from block_smartedu_m2_get_options().
     * @param int $priority
     * @return void
     */
    public static function enqueue(
        int $courseid,
        int $cmid,
        string $resourcetype,
        string $sourcehash,
        array $opts,
        int $priority = 0
    ): void {
        global $DB;

        try {
            $key = self::key($cmid, $sourcehash, $opts);
            if ($DB->record_exists('block_smartedu_m2_status', ['keyhash' => $key])) {
                return;
            }

            $row = $DB->get_record(self::TABLE, ['keyhash' => $key]);
            if ($row) {
                if ($row->status === self::TOOLONG) {
                    // Too long: nothing changes until the document or the limit changes.
                    return;
                }
                $changed = false;
                if ($row->status === self::FAILED) {
                    $row->status = self::PENDING;
                    $row->attempts = 0;
                    $row->timenextattempt = 0;
                    $changed = true;
                }
                if ($priority > (int)$row->priority) {
                    $row->priority = $priority;
                    $changed = true;
                }
                if ($changed) {
                    $row->timemodified = time();
                    $DB->update_record(self::TABLE, $row);
                }
                return;
            }

            self::insert_row($courseid, $cmid, $resourcetype, $key, $opts, $priority);
        } catch (\Throwable $e) {
            debugging('SmartEdu enqueue failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Returns the "too long" message of a queue item, or null when the item is not marked as too long.
     *
     * @param string $key Status key.
     * @return string|null
     */
    public static function get_toolong_message(string $key): ?string {
        global $DB;

        try {
            $row = $DB->get_record(self::TABLE, ['keyhash' => $key], 'id, status, lasterror');
        } catch (\Throwable $e) {
            return null;
        }
        return ($row && $row->status === self::TOOLONG) ? (string)$row->lasterror : null;
    }

    /**
     * Inserts a new pending row.
     *
     * @param int $courseid
     * @param int $cmid
     * @param string $resourcetype
     * @param string $key
     * @param array $opts
     * @param int $priority
     * @return void
     */
    private static function insert_row(
        int $courseid,
        int $cmid,
        string $resourcetype,
        string $key,
        array $opts,
        int $priority
    ): void {
        global $DB;

        $now = time();
        $DB->insert_record(self::TABLE, (object)[
            'courseid' => $courseid,
            'cmid' => $cmid,
            'resourcetype' => $resourcetype,
            'keyhash' => $key,
            'summarytype' => $opts['summarytype'],
            'nquestions' => (int)$opts['nquestions'],
            'generatestudyguide' => (int)$opts['generatestudyguide'],
            'generatemindmap' => (int)$opts['generatemindmap'],
            'status' => self::PENDING,
            'priority' => $priority,
            'attempts' => 0,
            'lasterror' => null,
            'timecreated' => $now,
            'timemodified' => $now,
            'timenextattempt' => 0,
        ]);
    }

    /**
     * Returns the options of every course that has the block (courseid => options).
     *
     * Only blocks added to a course page are considered.
     *
     * @return array
     */
    public static function get_course_options(): array {
        global $DB;

        $map = [];
        foreach ($DB->get_records('block_instances', ['blockname' => 'smartedu_m2']) as $instance) {
            $context = \context::instance_by_id($instance->parentcontextid, IGNORE_MISSING);
            if (!$context || $context->contextlevel != CONTEXT_COURSE) {
                continue;
            }

            $config = null;
            if (!empty($instance->configdata)) {
                $config = unserialize_object(base64_decode($instance->configdata));
            }
            $map[(int)$context->instanceid] = block_smartedu_m2_get_options($config);
        }

        return $map;
    }

    /**
     * Looks through all the courses that have the block and queues what is not generated yet.
     *
     * @return void
     */
    public static function scan(): void {
        foreach (self::get_course_options() as $courseid => $opts) {
            try {
                self::scan_course($courseid, $opts);
            } catch (\Throwable $e) {
                mtrace('SmartEdu scan: course ' . $courseid . ' skipped: ' . $e->getMessage());
            }
        }
    }

    /**
     * Queues the not yet generated resources of one course and removes obsolete queue rows.
     *
     * @param int $courseid
     * @param array $opts
     * @return void
     */
    public static function scan_course(int $courseid, array $opts): void {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid], 'id, visible');
        if (!$course || !$course->visible) {
            return;
        }

        $done = array_flip($DB->get_fieldset_select('block_smartedu_m2_status', 'keyhash', 'courseid = ?', [$courseid]));
        $rows = $DB->get_records(self::TABLE, ['courseid' => $courseid], '', 'keyhash, id, status, timemodified');

        $now = time();
        $expected = [];

        foreach (resource_scanner::get_candidates($courseid) as $item) {
            $key = self::key($item->id, $item->sourcehash, $opts);
            $expected[$key] = true;

            if (isset($done[$key])) {
                continue;
            }

            if (isset($rows[$key])) {
                // A failed item gets another chance after a while.
                $retry = in_array($rows[$key]->status, [self::FAILED, self::TOOLONG], true);
                if ($retry && (int)$rows[$key]->timemodified < $now - self::RETRY_FAILED_AFTER) {
                    $DB->update_record(self::TABLE, (object)[
                        'id' => $rows[$key]->id,
                        'status' => self::PENDING,
                        'attempts' => 0,
                        'timenextattempt' => 0,
                        'timemodified' => $now,
                    ]);
                }
                continue;
            }

            self::insert_row($courseid, $item->id, $item->type, $key, $opts, 0);
        }

        // Rows of files/options/prompts that changed meanwhile are obsolete.
        foreach ($rows as $key => $row) {
            if (!isset($expected[$key]) && $row->status !== self::RUNNING) {
                $DB->delete_records(self::TABLE, ['id' => $row->id]);
            }
        }
    }

    /**
     * Generates the next queue items (highest priority first, then oldest first).
     *
     * @param int $limit Maximum number of items in this run.
     * @param int $deadline Unix time after which no new item is started.
     * @return int Number of items handled.
     */
    public static function process(int $limit, int $deadline): int {
        global $DB;

        $now = time();

        // Recover the items a crashed run left in "running".
        $DB->execute(
            'UPDATE {' . self::TABLE . '} SET status = ?, timemodified = ? WHERE status = ? AND timemodified < ?',
            [self::PENDING, $now, self::RUNNING, $now - self::STUCK_AFTER]
        );

        $maxattempts = (int)get_config('block_smartedu_m2', 'maxattempts');
        if ($maxattempts < 1) {
            $maxattempts = 3;
        }

        $items = $DB->get_records_select(
            self::TABLE,
            'status = ? AND timenextattempt <= ?',
            [self::PENDING, $now],
            'priority DESC, timecreated ASC, id ASC',
            '*',
            0,
            $limit
        );

        $handled = 0;
        foreach ($items as $item) {
            if (time() >= $deadline) {
                mtrace('SmartEdu: time budget used up, the rest waits for the next run.');
                break;
            }
            self::process_item($item, $maxattempts);
            $handled++;
        }

        return $handled;
    }

    /**
     * Generates one queue item.
     *
     * @param \stdClass $item Queue row.
     * @param int $maxattempts
     * @return void
     */
    private static function process_item(\stdClass $item, int $maxattempts): void {
        global $DB;

        $item->status = self::RUNNING;
        $item->timemodified = time();
        $DB->update_record(self::TABLE, $item);

        mtrace('SmartEdu: generating course module ' . $item->cmid . ' (' . $item->resourcetype . ')');

        try {
            $cm = get_coursemodule_from_id($item->resourcetype, $item->cmid, 0, false, IGNORE_MISSING);
            if (!$cm) {
                // The resource was deleted.
                $DB->delete_records(self::TABLE, ['id' => $item->id]);
                return;
            }

            $opts = [
                'summarytype' => $item->summarytype,
                'nquestions' => (int)$item->nquestions,
                'generatestudyguide' => (int)$item->generatestudyguide,
                'generatemindmap' => (int)$item->generatemindmap,
            ];

            // The file, the block settings or the prompts may have changed since it was queued.
            $sourcehash = content_source::get_source_hash($cm, $item->resourcetype);
            if (self::key((int)$item->cmid, $sourcehash, $opts) !== $item->keyhash) {
                $DB->delete_records(self::TABLE, ['id' => $item->id]);
                return;
            }

            background_generator::generate($cm, $item->resourcetype, $opts);

            // Done: the block shows the link as generated, and the queue row is not needed any more.
            if (!$DB->record_exists('block_smartedu_m2_status', ['keyhash' => $item->keyhash])) {
                $DB->insert_record('block_smartedu_m2_status', (object)[
                    'courseid' => $item->courseid,
                    'cmid' => $item->cmid,
                    'keyhash' => $item->keyhash,
                    'timecreated' => time(),
                ]);
            }
            $DB->delete_records(self::TABLE, ['id' => $item->id]);
        } catch (content_too_long_exception $e) {
            // Permanent for this document and limit: no retries, the message is shown to the user.
            $item->status = self::TOOLONG;
            $item->lasterror = \core_text::substr($e->getMessage(), 0, 1000);
            $item->timemodified = time();
            $DB->update_record(self::TABLE, $item);
            mtrace('SmartEdu: ' . $e->getMessage());
        } catch (\Throwable $e) {
            $item->attempts = (int)$item->attempts + 1;
            $item->lasterror = \core_text::substr($e->getMessage(), 0, 1000);
            $item->timemodified = time();
            if ($item->attempts >= $maxattempts) {
                $item->status = self::FAILED;
            } else {
                $item->status = self::PENDING;
                // Waits a little longer after every failure.
                $item->timenextattempt = time() + 300 * $item->attempts;
            }
            $DB->update_record(self::TABLE, $item);
            mtrace('SmartEdu: failed (' . $item->attempts . '/' . $maxattempts . '): ' . $e->getMessage());
        }
    }
}
