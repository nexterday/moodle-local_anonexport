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
 * Ad-hoc background task to generate anonymized backups and notify users.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\task;

use context_module;
use core\message\message;
use core\task\adhoc_task;
use core_user;
use local_anonexport\exporter;
use local_anonexport\local\access;
use local_anonexport\local\export_files;
use moodle_url;
use stdClass;
use stored_file;

/**
 * Ad-hoc task for generating anonymized quiz backups asynchronously.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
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
        $data = $this->get_custom_data();
        $cm = get_coursemodule_from_id('quiz', (int)$data->cmid);
        $user = core_user::get_user((int)$data->userid);
        if (!$cm || !$user || $user->deleted || $user->suspended) {
            mtrace('Export skipped: the quiz or the user is no longer available.');
            return;
        }
        $context = context_module::instance($cm->id);
        if (!access::can_export($context, (int)$user->id)) {
            // The permission can be gone since the export was requested.
            mtrace('Export skipped: the user has no permission to export this quiz.');
            return;
        }

        $path = exporter::create_anonymized_mbz(
            (int)$cm->id,
            (int)$user->id,
            (array)($data->excludedqtypes ?? []),
            (array)($data->excludedslots ?? []),
            (bool)($data->maskquestions ?? true),
            (array)($data->excludedmaskqtypes ?? []),
            (array)($data->excludedmaskslots ?? [])
        );
        $file = export_files::store($context, (int)$user->id, $path);
        unlink($path);
        export_files::delete_expired();

        $this->notify($user, $file, format_string($cm->name, true, ['context' => $context, 'escape' => false]));
    }

    /**
     * Tell the user that the export is ready.
     *
     * @param stdClass $user Owner of the export.
     * @param stored_file $file Stored export.
     * @param string $quizname Name of the quiz as plain text.
     * @return void
     */
    protected function notify(stdClass $user, stored_file $file, string $quizname): void {
        $url = moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename(),
            true
        )->out(false);
        $subject = get_string('notifysubject', 'local_anonexport', $quizname);

        $message = new message();
        $message->component         = 'local_anonexport';
        $message->name              = 'exportready';
        $message->userfrom          = core_user::get_noreply_user();
        $message->userto            = $user;
        $message->subject           = $subject;
        $message->fullmessage       = get_string('notifybody', 'local_anonexport', ['quizname' => $quizname, 'url' => $url]);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml   = get_string(
            'notifybodyhtml',
            'local_anonexport',
            ['quizname' => s($quizname), 'url' => s($url)]
        );
        $message->smallmessage      = $subject;
        $message->notification      = 1;
        $message->contexturl        = $url;
        $message->contexturlname    = get_string('exportlink', 'local_anonexport');
        message_send($message);
    }
}
