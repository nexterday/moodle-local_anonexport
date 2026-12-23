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
 * UI page for queuing an anonymized quiz backup.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use core\task\manager;
use local_anonexport\form\export_form;
use local_anonexport\local\access;
use local_anonexport\task\export_task;

$cmid = required_param('cmid', PARAM_INT);
$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

$PAGE->set_url('/local/anonexport/export.php', ['cmid' => $cmid]);

require_login($course, false, $cm);
access::require_export($context);

$PAGE->set_title(get_string('exportheading', 'local_anonexport'));
$PAGE->set_heading($course->fullname);

$mform = new export_form(null, ['cmid' => $cmid]);

if ($mform->is_cancelled()) {
    redirect(new moodle_url('/mod/quiz/view.php', ['id' => $cmid]));
} else if ($data = $mform->get_data()) {
    $slots = array_filter(array_map('intval', explode(',', $data->excludeslots ?? '')));
    $excludedqtypes = $data->excludeqtypes ?? [];
    $maskslots = array_filter(array_map('intval', explode(',', $data->excludemaskslots ?? '')));
    $excludedmaskqtypes = $data->excludemaskqtypes ?? [];

    $task = new export_task();
    $task->set_userid($USER->id);
    $task->set_custom_data([
        'cmid'               => $cmid,
        'userid'             => $USER->id,
        'excludedqtypes'     => $excludedqtypes,
        'excludedslots'      => $slots,
        'maskquestions'      => (bool)$data->maskquestions,
        'excludedmaskqtypes' => $excludedmaskqtypes,
        'excludedmaskslots'  => $maskslots,
    ]);
    manager::queue_adhoc_task($task, true);

    redirect(
        new moodle_url('/mod/quiz/view.php', ['id' => $cmid]),
        get_string('exportqueued', 'local_anonexport'),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('exportheading', 'local_anonexport'));
echo $OUTPUT->box(get_string('exportdesc', 'local_anonexport'));
echo $OUTPUT->notification(get_string('exportwarning', 'local_anonexport'), notification::NOTIFY_WARNING, false);
$mform->display();
echo $OUTPUT->footer();
