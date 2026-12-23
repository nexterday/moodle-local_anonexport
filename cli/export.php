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
 * CLI script to export an anonymized Moodle quiz backup (.mbz).
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use core\task\manager;
use local_anonexport\exporter;
use local_anonexport\local\access;
use local_anonexport\task\export_task;

[$options, $unrecognized] = cli_get_params([
    'cmid'                => null,
    'userid'              => null,
    'output'              => null,
    'exclude-qtypes'      => 'stack,multianswer,ddwtos,ddimageortext,gapselect,coderunner,formulas',
    'exclude-slots'       => '',
    'exclude-mask-qtypes' => '',
    'exclude-mask-slots'  => '',
    'no-mask'             => false,
    'async'               => false,
    'help'                => false,
], [
    'h' => 'help',
]);

if (!empty($unrecognized)) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if ($options['help'] || empty($options['cmid'])) {
    $help = <<<EOT
Export an anonymized Moodle quiz backup (.mbz).

Options:
  --cmid=INT                   Course module ID of the quiz (required)
  --userid=INT                 User ID to notify when using --async (defaults to primary admin)
  --output=PATH                Destination path for synchronous export
  --exclude-qtypes=LIST        Comma-separated qtypes to skip answer scrambling
  --exclude-slots=LIST         Comma-separated question slot numbers to skip answer scrambling
  --exclude-mask-qtypes=LIST   Comma-separated qtypes to skip text masking
  --exclude-mask-slots=LIST    Comma-separated question slot numbers to skip text masking
  --no-mask                    Keep all original question/answer text (scrub user PII only)
  --async                      Queue as a background ad-hoc task and email/notify user
  -h, --help                   Print this help

EOT;
    echo $help;
    exit(0);
}

$targetuser = !empty($options['userid']) ? core_user::get_user((int)$options['userid'], '*', MUST_EXIST) : get_admin();
$cmid = (int)$options['cmid'];
if (!get_coursemodule_from_id('quiz', $cmid)) {
    cli_error("There is no quiz with the course module ID {$cmid}.");
}
if (!access::can_export(context_module::instance($cmid), (int)$targetuser->id)) {
    cli_error("User {$targetuser->username} has no permission to export this quiz.");
}
$excludedqtypes = array_filter(array_map('trim', explode(',', $options['exclude-qtypes'])));
$excludedslots = array_filter(array_map('intval', explode(',', $options['exclude-slots'])));
$excludedmaskqtypes = array_filter(array_map('trim', explode(',', $options['exclude-mask-qtypes'])));
$excludedmaskslots = array_filter(array_map('intval', explode(',', $options['exclude-mask-slots'])));

if ($options['async']) {
    $task = new export_task();
    $task->set_userid($targetuser->id);
    $task->set_custom_data([
        'cmid'               => $cmid,
        'userid'             => $targetuser->id,
        'excludedqtypes'     => $excludedqtypes,
        'excludedslots'      => $excludedslots,
        'maskquestions'      => !$options['no-mask'],
        'excludedmaskqtypes' => $excludedmaskqtypes,
        'excludedmaskslots'  => $excludedmaskslots,
    ]);
    manager::queue_adhoc_task($task, true);
    cli_writeln("Queued background export task for CMID {$cmid}. User {$targetuser->username} will be notified.");
    exit(0);
}

cli_heading("Generating anonymized backup for Quiz CMID: {$cmid}");
$tempmbz = exporter::create_anonymized_mbz(
    $cmid,
    $targetuser->id,
    $excludedqtypes,
    $excludedslots,
    !$options['no-mask'],
    $excludedmaskqtypes,
    $excludedmaskslots
);

$dest = $options['output'] ?: getcwd() . '/' . basename($tempmbz);
if (is_dir($dest)) {
    $dest = rtrim($dest, '/') . '/' . basename($tempmbz);
}
// Only the account that runs the script may read the file.
umask(0077);
if (!copy($tempmbz, $dest)) {
    cli_error("Could not write to: {$dest}");
}
unlink($tempmbz);
cli_writeln("Anonymized backup written to: {$dest}");
cli_writeln(get_string('exportwarning', 'local_anonexport'));
