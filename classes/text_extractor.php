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
 * Text extractor class for the block_smartedu_m2 plugin.
 *
 * @package    block_smartedu_m2
 * @copyright  2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_smartedu_m2;

use moodle_exception;
use Smalot\PdfParser\Parser;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../vendor/autoload.php');

/**
 * Extracts plain text from supported file types.
 *
 * @package    block_smartedu_m2
 * @copyright  2025, Paulo Júnior <pauloa.junior@ufla.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_extractor {
    /**
     * Extracts text from a PDF file with the engine chosen in the plugin settings.
     *
     * 'poppler' (default): the pdftotext program; when it is not available or fails, the PHP parser is used.
     * 'smalot': the PHP PDF parser only.
     *
     * @param string $pathtofile The path to the PDF file.
     * @return string The extracted text.
     * @throws \Exception If the PDF cannot be parsed.
     */
    protected static function block_smartedu_m2_pdf_to_text($pathtofile) {
        $engine = get_config('block_smartedu_m2', 'pdfengine');

        if ($engine !== 'smalot') {
            $text = self::block_smartedu_m2_pdf_to_text_poppler($pathtofile);
            if ($text !== null && trim($text) !== '') {
                return $text;
            }
            debugging('SmartEdu: pdftotext is not available or found no text, trying the PHP PDF parser.', DEBUG_DEVELOPER);
        }

        try {
            $parser = new Parser();
            $pdf      = $parser->parseFile($pathtofile);
            $response = $pdf->getText();
        } catch (\Exception $e) {
            debugging('Error while parsing PDF file: ' . $e->getMessage());
            throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
        }
        return $response;
    }

    /**
     * Extracts the text of a PDF file with poppler's pdftotext.
     *
     * The binary path is read from the plugin setting 'pathtopdftotext' (default: /usr/bin/pdftotext).
     *
     * @param string $pdfpath Full path of the PDF file (ASCII path expected).
     * @return string|null The extracted text (it can be empty, e.g. scanned PDFs),
     *                     or null when pdftotext could not be used (missing, exec disabled, error).
     */
    private static function block_smartedu_m2_pdf_to_text_poppler(string $pdfpath): ?string {
        if (!function_exists('exec')) {
            return null;
        }

        $bin = trim((string) get_config('block_smartedu_m2', 'pathtopdftotext'));
        if ($bin === '') {
            $bin = '/usr/bin/pdftotext';
        }

        // Is_executable()/file_exists() are NOT used on purpose: with open_basedir the program directory.
        // E (e.g. /usr/bin) is hidden from PHP file functions, but exec() can still run the program.
        $outpath = $pdfpath . '.txt';
        $args = ' -enc UTF-8 -nopgbrk -q ' . escapeshellarg($pdfpath) . ' ' . escapeshellarg($outpath) . ' 2>&1';

        $output = [];
        $returncode = 127;
        // The "timeout" program protects the request from a hanging pdftotext.
        exec('/usr/bin/timeout 120 ' . escapeshellarg($bin) . $args, $output, $returncode);
        if ($returncode === 126 || $returncode === 127) {
            // Timeout is missing: run pdftotext directly.
            $output = [];
            exec(escapeshellarg($bin) . $args, $output, $returncode);
        }
        if ($returncode === 126 || $returncode === 127) {
            // Pdftotext itself is not found / not executable for the web server user.
            return null;
        }

        $text = null;
        if ($returncode === 0 && is_readable($outpath)) {
            $text = (string) file_get_contents($outpath);
        } else {
            debugging('SmartEdu pdftotext failed (rc=' . $returncode . '): ' . implode(' ', array_slice($output, 0, 3)));
        }

        if (file_exists($outpath)) {
            @unlink($outpath);
        }

        if ($text === null) {
            return null;
        }

        // Clean-up: no NUL / form feed, valid UTF-8, no long runs of blank lines.
        $text = str_replace(["\0", "\f"], ['', "\n"], $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $text = preg_replace("/[ \t]+\n/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * Extracts text from a DOCX file.
     *
     * @param string $pathtofile The path to the DOCX file.
     * @return string|bool The extracted text or false if an error occurs.
     */
    protected static function block_smartedu_m2_docx_to_text($pathtofile) {
        $response = '';
        $zip = new \ZipArchive();

        if ($zip->open($pathtofile) === true) {
            $index = $zip->locateName('word/document.xml');
            if ($index !== false) {
                $content = $zip->getFromIndex($index);
                $response = strip_tags($content);
            }
            $zip->close();
        } else {
            debugging('Error while opening DOCX file');
            throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
        }
        return $response;
    }

    /**
     * Extracts text from a PPTX file.
     *
     * @param string $pathtofile The path to the PPTX file.
     * @return string The extracted text.
     */
    protected static function block_smartedu_m2_pptx_to_text($pathtofile) {
        $response   = '';
        $ziphandle = new \ZipArchive();

        if (true === $ziphandle->open($pathtofile)) {
            $slidenumber = 1; // Loop through slide files.
            $doc = new \DOMDocument();

            while (($xmlindex = $ziphandle->locateName('ppt/slides/slide' . $slidenumber . '.xml')) !== false) {
                $xmldata   = $ziphandle->getFromIndex($xmlindex);

                $doc->loadXML($xmldata, LIBXML_NOENT | LIBXML_XINCLUDE | LIBXML_NOERROR | LIBXML_NOWARNING);
                $response  .= strip_tags($doc->saveXML());

                $slidenumber++;
            }

            $ziphandle->close();
        } else {
            debugging('Error while opening PPTX file');
            throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu_m2'));
        }

        return $response;
    }

    /**
     * Extracts text from a TXT file.
     *
     * @param string $pathtofile The path to the TXT file.
     * @return string The extracted text.
     */
    protected static function block_smartedu_m2_txt_to_text($pathtofile) {
        $response   = file_get_contents($pathtofile);
        return $response;
    }

    /**
     * Retrieves the list of valid file types for text extraction.
     *
     * @return array List of valid file extensions.
     */
    public static function block_smartedu_m2_get_valid_file_types() {
        return [
            'docx',
            'pptx',
            'pdf',
            'txt',
        ];
    }

    /**
     * Converts a file to text based on its type.
     *
     * @param string $pathtofile The path to the file.
     * @return string The extracted text.
     * @throws Exception If the file type is invalid or the file does not exist.
     */
    public static function block_smartedu_m2_convert_to_text($pathtofile) {
        if (isset($pathtofile) && file_exists($pathtofile)) {
            $validextensions = self::block_smartedu_m2_get_valid_file_types();

            $fileinfo = pathinfo($pathtofile);
            $fileext  = strtolower($fileinfo['extension']);

            if (in_array($fileext, $validextensions)) {
                $method   = 'block_smartedu_m2_' . $fileext . '_to_text';
                $response = self::$method($pathtofile);
            } else {
                debugging('Error invalid file type');
                throw new \Exception(get_string('invalidtypefile', 'block_smartedu_m2'));
            }
        } else {
            debugging('Error file does not exist');
            throw new \Exception(get_string('resourcenotfound', 'block_smartedu_m2'));
        }
        return $response;
    }
}
