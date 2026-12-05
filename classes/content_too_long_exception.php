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
 * Thrown when the text of a document is longer than the allowed number of characters.
 *
 * @package   block_smartedu_m2
 * @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2;

/**
 * The document is too long for the AI: retrying makes no sense until the document or the limit changes.
 */
class content_too_long_exception extends \Exception {
    /** @var int Number of characters of the document text. */
    public $length;

    /** @var int Allowed number of characters. */
    public $limit;

    /**
     * Builds the exception with a ready-to-show message.
     *
     * @param int $length Number of characters of the document text.
     * @param int $limit Allowed number of characters.
     */
    public function __construct(int $length, int $limit) {
        $this->length = $length;
        $this->limit = $limit;
        parent::__construct(get_string('contenttoolong', 'block_smartedu_m2', (object)[
            'length' => number_format($length, 0, '', ' '),
            'limit' => number_format($limit, 0, '', ' '),
        ]));
    }
}
