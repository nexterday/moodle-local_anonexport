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
 * Creation of the anonymized archive.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport;

use backup;
use backup_controller;
use backup_plan;
use base_setting;
use context_module;
use DirectoryIterator;
use local_anonexport\event\export_created;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

/**
 * Exporter class that runs Moodle's backup engine and applies anonymization.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exporter {
    /** @var string[] Parts of a backup that an export never needs. They are not even written to the disk. */
    protected const UNUSEDPARTS = [
        'files', 'logs', 'comments', 'blocks', 'filters', 'badges', 'calendarevents', 'grade_histories', 'competencies',
        'customfield', 'contentbankcontent', 'xapistate', 'legacyfiles',
    ];

    /**
     * Generate an anonymized .mbz file and return the full path to the archive.
     *
     * The backup engine checks the permissions of the user again and refuses without them.
     *
     * @param int $cmid Course module ID of the quiz.
     * @param int $userid User ID executing the backup.
     * @param array $excludedqtypes Question type names excluded from scrambling.
     * @param array $excludedslots Quiz slot numbers excluded from scrambling.
     * @param bool $maskquestions Whether to mask question/answer prose globally.
     * @param array $excludedmaskqtypes Question type names excluded from text masking.
     * @param array $excludedmaskslots Quiz slot numbers excluded from text masking.
     * @return string Path to the generated .mbz file.
     */
    public static function create_anonymized_mbz(
        int $cmid,
        int $userid,
        array $excludedqtypes = [],
        array $excludedslots = [],
        bool $maskquestions = true,
        array $excludedmaskqtypes = [],
        array $excludedmaskslots = []
    ): string {
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        raise_memory_limit(MEMORY_HUGE);

        $anonymizer = new anonymizer(
            $excludedqtypes,
            self::resolve_slots_to_questionids((int)$cm->instance, $excludedslots),
            $maskquestions,
            $excludedmaskqtypes,
            self::resolve_slots_to_questionids((int)$cm->instance, $excludedmaskslots)
        );

        // Request folders are deleted at the end of the process, also after an error.
        $extractdir = make_request_directory();
        self::extract_backup($cmid, $userid, $extractdir);
        $anonymizer->process_backup_dir($extractdir, $cmid);

        $outpath = make_request_directory() . '/anon_quiz_' . $cm->instance . '_' . date('Ymd_His') . '.mbz';
        $files = [];
        foreach (new DirectoryIterator($extractdir) as $item) {
            if (!$item->isDot()) {
                $files[$item->getFilename()] = $item->getPathname();
            }
        }
        $packer = get_file_packer('application/vnd.moodle.backup');
        if (!$packer->archive_to_pathname($files, $outpath)) {
            throw new moodle_exception('errorarchive', 'local_anonexport');
        }
        remove_dir($extractdir);

        export_created::create([
            'context'  => context_module::instance($cmid),
            'objectid' => $cm->instance,
            'userid'   => $userid,
            'other'    => ['maskquestions' => $maskquestions],
        ])->trigger();

        return $outpath;
    }

    /**
     * Create a normal backup with user data, extract it and delete the original at once.
     *
     * @param int $cmid Course module ID of the quiz.
     * @param int $userid User ID executing the backup.
     * @param string $extractdir Folder for the extracted files.
     * @return void
     */
    protected static function extract_backup(int $cmid, int $userid, string $extractdir): void {
        $bc = new backup_controller(
            backup::TYPE_1ACTIVITY,
            $cmid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $userid
        );
        $tempdir = make_backup_temp_directory($bc->get_backupid());
        $file = null;
        try {
            self::apply_settings($bc->get_plan());
            $bc->execute_plan();
            $file = $bc->get_results()['backup_destination'] ?? null;
            $packer = get_file_packer('application/vnd.moodle.backup');
            if (!$file || !$file->extract_to_pathname($packer, $extractdir)) {
                throw new moodle_exception('errorarchive', 'local_anonexport');
            }
        } finally {
            // This backup holds the real names. It must not stay in the backup area of the quiz or in the temp folder.
            if ($file) {
                $file->delete();
            }
            $bc->destroy();
            remove_dir($tempdir);
        }
    }

    /**
     * Include the attempts and leave out what an export never needs.
     *
     * @param backup_plan $plan Plan of the backup.
     * @return void
     */
    protected static function apply_settings(backup_plan $plan): void {
        // A locked setting with another value stops the export: without users there are no attempts.
        if (!$plan->get_setting('users')->get_value()) {
            $plan->get_setting('users')->set_value(true);
        }
        $anonymize = $plan->get_setting('anonymize');
        if ($anonymize->get_value()) {
            $anonymize->set_value(false);
        }
        foreach (self::UNUSEDPARTS as $name) {
            if (!$plan->setting_exists($name)) {
                continue;
            }
            // If the site locks one of these, the anonymizer empties it later.
            $setting = $plan->get_setting($name);
            if ($setting->get_value() && $setting->get_status() === base_setting::NOT_LOCKED) {
                $setting->set_value(false);
            }
        }
    }

    /**
     * Resolve quiz slot numbers to their underlying question IDs (Moodle 4.5+ / 5.x schema).
     *
     * @param int $quizid Quiz instance ID.
     * @param array $slots Array of integer slot numbers.
     * @return array Array of integer question IDs.
     */
    protected static function resolve_slots_to_questionids(int $quizid, array $slots): array {
        global $DB;

        if (empty($slots)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($slots, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        $sql = "SELECT qv.questionid
                  FROM {quiz_slots} qs
                  JOIN {question_references} qr ON qr.itemid = qs.id
                       AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'
                  JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
                 WHERE qs.quizid = :quizid AND qs.slot $insql";

        return array_map('intval', $DB->get_fieldset_sql($sql, $params));
    }
}
