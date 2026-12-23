<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English language strings for local_anonexport.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cleanuptask'] = 'Delete old anonymized exports';
$string['errorarchive'] = 'The backup of the quiz could not be created.';
$string['errorxml'] = 'The export was stopped because the file {$a} of the backup could not be processed.';
$string['eventexportcreated'] = 'Anonymized quiz export created';
$string['excludemaskqtypes'] = 'Exclude question types from text masking';
$string['excludemaskqtypes_help'] = 'Selected question types will keep their original unmasked question and answer text (useful for debugging specific 3rd-party plugins).';
$string['excludemaskslots'] = 'Exclude specific question slot numbers from text masking';
$string['excludemaskslots_help'] = 'Comma-separated list of quiz question numbers (e.g., 1, 4) to keep unmasked so you can inspect the exact question wording while debugging.';
$string['excludeqtypes'] = 'Exclude question types from answer scrambling';
$string['excludeqtypes_help'] = 'Selected question types will keep their original option order (recommended for STACK, Cloze, and Drag-and-Drop). Kprime, SC, MTF, and Multiple Choice are safely scrambled by default.';
$string['excludeslots'] = 'Exclude specific question slot numbers from scrambling';
$string['excludeslots_help'] = 'Comma-separated list of quiz question numbers (e.g., 2, 5, 14) to skip scrambling.';
$string['exportdesc'] = 'Queues a background job to build a clean Moodle backup (.mbz) with the real structure of the attempts, but without names, contact data and typed answers of students, and with masked question text. You will receive an email and notification when it is ready to download.';
$string['exportheading'] = 'Export Anonymized Quiz for Debugging';
$string['exportlink'] = 'Export anonymized backup (.mbz)';
$string['exportqueued'] = 'Your anonymized backup has been queued in the background. You will receive a Moodle notification and email with a download link once complete.';
$string['exportwarning'] = 'Check the file before you share it. User IDs, times, grades and short numeric answers are still the real ones, and the name of the quiz, the course and the site stay readable. Everything you exclude from text masking stays readable too.';
$string['maskingsection'] = 'Text Masking & Exceptions';
$string['maskquestions'] = 'Mask question and answer text';
$string['maskquestions_help'] = 'Replaces readable prose with dummy text while preserving HTML, LaTeX, Cloze syntax, and STACK Maxima CAS tags ({@...@}, [[input:...]]).';
$string['messageprovider:exportready'] = 'Anonymized quiz backup ready notification';
$string['notifybody'] = 'Your anonymized backup for quiz "{$a->quizname}" is ready for download.

Download link (valid for 24 hours): {$a->url}';
$string['notifybodyhtml'] = '<p>Your anonymized backup for quiz <strong>{$a->quizname}</strong> is ready for download.</p><p><a href="{$a->url}">Download Anonymized .mbz File</a> (available for 24 hours).</p>';
$string['notifysubject'] = 'Anonymized Quiz Backup Ready: {$a}';
$string['pluginname'] = 'Anonymized Quiz Export';
$string['privacy:metadata:core_files'] = 'Finished exports are stored for 24 hours for the user who asked for them.';
$string['queuebtn'] = 'Start Background Anonymized Export';
$string['scramblingsection'] = 'Answer Scrambling & Exceptions';
