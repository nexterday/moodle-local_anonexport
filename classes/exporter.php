<?php
// This file is part of Moodle - http://moodle.org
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
// along with Moodle.  If not, see <http://gnu.org>.

/**
 * Backup controller wrapper for generating anonymized .mbz archives.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */

namespace local_anonexport;

use backup;
use backup_controller;
use DirectoryIterator;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

/**
 * Exporter class that runs Moodle's backup engine and applies anonymization.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */
class exporter {
    /**
     * Generate an anonymized .mbz file and return the full path to the archive.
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

        $excludedquestionids = self::resolve_slots_to_questionids((int)$cm->instance, $excludedslots);
        $excludedmaskquestionids = self::resolve_slots_to_questionids((int)$cm->instance, $excludedmaskslots);

        $bc = new backup_controller(
            backup::TYPE_1ACTIVITY,
            $cmid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $userid
        );

        $plan = $bc->get_plan();
        $plan->get_setting('users')->set_value(true);
        $plan->get_setting('anonymize')->set_value(false);

        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $results = $bc->get_results();
        $bc->destroy();

        $tempdir = make_backup_temp_directory($backupid);
        /** @var \stored_file $file */
        $file = $results['backup_destination'];

        $packer = get_file_packer('application/vnd.moodle.backup');
        $extractdir = $tempdir . '_anon';
        check_dir_exists($extractdir);
        $file->extract_to_pathname($packer, $extractdir);
        $file->delete();

        $anonymizer = new anonymizer(
            $excludedqtypes,
            $excludedquestionids,
            $maskquestions,
            $excludedmaskqtypes,
            $excludedmaskquestionids
        );
        $anonymizer->process_backup_dir($extractdir, $cmid);

        $outpath = make_request_directory() . '/anon_quiz_' . $cm->instance . '_' . date('Ymd_His') . '.mbz';
        $files = [];
        foreach (new DirectoryIterator($extractdir) as $item) {
            if (!$item->isDot()) {
                $files[$item->getFilename()] = $item->getPathname();
            }
        }
        $packer->archive_to_pathname($files, $outpath);

        remove_dir($extractdir);
        remove_dir($tempdir);

        return $outpath;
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
