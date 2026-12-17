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
 * Ad-hoc background task to generate anonymized backups and notify users.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */

namespace local_anonexport\task;

use context_module;
use core\message\message;
use core\task\adhoc_task;
use core_user;
use file_storage;
use local_anonexport\exporter;
use moodle_url;

/**
 * Ad-hoc task for generating anonymized quiz backups asynchronously.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */
class export_task extends adhoc_task {
    /**
     * Return the component name owning this task.
     *
     * @return string
     */
    public function get_component(): string {
        return 'local_anonexport';
    }

    /**
     * Execute the background export and send notification/email.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        $cmid = (int)$data->cmid;
        $userid = (int)$data->userid;
        $excludedqtypes = (array)($data->excludedqtypes ?? []);
        $excludedslots = (array)($data->excludedslots ?? []);
        $maskquestions = (bool)($data->maskquestions ?? true);
        $excludedmaskqtypes = (array)($data->excludedmaskqtypes ?? []);
        $excludedmaskslots = (array)($data->excludedmaskslots ?? []);

        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $user = core_user::get_user($userid, '*', MUST_EXIST);
        $context = context_module::instance($cmid);

        $mbzpath = exporter::create_anonymized_mbz(
            $cmid,
            $userid,
            $excludedqtypes,
            $excludedslots,
            $maskquestions,
            $excludedmaskqtypes,
            $excludedmaskslots
        );

        $fs = get_file_storage();
        $itemid = (int)(time() . random_int(100, 999));
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'local_anonexport',
            'filearea'  => 'exports',
            'itemid'    => $itemid,
            'filepath'  => '/',
            'filename'  => basename($mbzpath),
            'userid'    => $userid,
        ];
        $storedfile = $fs->create_file_from_pathname($filerecord, $mbzpath);
        if (file_exists($mbzpath)) {
            unlink($mbzpath);
        }

        $this->cleanup_old_exports($fs);

        $downloadurl = moodle_url::make_pluginfile_url(
            $storedfile->get_contextid(),
            $storedfile->get_component(),
            $storedfile->get_filearea(),
            $storedfile->get_itemid(),
            $storedfile->get_filepath(),
            $storedfile->get_filename(),
            true
        );

        $quizname = format_string($quiz->name);
        $params = (object)[
            'quizname' => $quizname,
            'url'      => $downloadurl->out(false),
        ];

        $message = new message();
        $message->component         = 'local_anonexport';
        $message->name              = 'exportready';
        $message->userfrom          = core_user::get_noreply_user();
        $message->userto            = $user;
        $message->subject           = get_string('notifysubject', 'local_anonexport', $quizname);
        $message->fullmessage       = get_string('notifybody', 'local_anonexport', $params);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml   = get_string('notifybodyhtml', 'local_anonexport', $params);
        $message->smallmessage      = get_string('notifysubject', 'local_anonexport', $quizname);
        $message->notification      = 1;
        $message->contexturl        = $downloadurl;
        $message->contexturlname    = get_string('exportlink', 'local_anonexport');

        message_send($message);
    }

    /**
     * Delete generated export files older than 24 hours.
     *
     * @param file_storage $fs File storage instance.
     * @return void
     */
    protected function cleanup_old_exports(file_storage $fs): void {
        global $DB;

        $cutoff = time() - DAYSECS;
        $select = "component = 'local_anonexport' AND filearea = 'exports' AND timecreated < :cutoff AND filename <> '.'";
        $oldfiles = $DB->get_records_select('files', $select, ['cutoff' => $cutoff]);
        foreach ($oldfiles as $f) {
            $sf = $fs->get_file_by_id($f->id);
            if ($sf) {
                $sf->delete();
            }
        }
    }
}
