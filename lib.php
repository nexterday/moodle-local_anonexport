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
 * Library callbacks for local_anonexport.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday (https://github.com)
 * @license    http://gnu.org GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Extend the quiz module settings navigation with the anonymized export link.
 *
 * @param settings_navigation $settingsnav The settings navigation object.
 * @param context $context The current context.
 * @return void
 */
function local_anonexport_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    if ($context->contextlevel !== CONTEXT_MODULE) {
        return;
    }

    $cm = get_coursemodule_from_id('quiz', $context->instanceid);
    if (!$cm || !has_capability('moodle/backup:backupactivity', $context)) {
        return;
    }

    $quiznode = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    if ($quiznode) {
        $url = new moodle_url('/local/anonexport/export.php', ['cmid' => $cm->id]);
        $quiznode->add(
            get_string('exportlink', 'local_anonexport'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'local_anonexport',
            new pix_icon('i/export', '')
        );
    }
}

/**
 * Serve generated anonymized .mbz files to authorized users.
 *
 * @param stdClass $course The course object.
 * @param stdClass $cm The course module object.
 * @param context $context The context object.
 * @param string $filearea The file area name.
 * @param array $args Extra arguments.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options affecting the file serving.
 * @return bool|void
 */
function local_anonexport_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
) {
    global $USER;

    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== 'exports') {
        return false;
    }

    require_login($course, false, $cm);
    require_capability('moodle/backup:backupactivity', $context);

    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'local_anonexport', 'exports', $itemid, $filepath, $filename);

    if (!$file || $file->is_directory()) {
        return false;
    }

    if ((int)$file->get_userid() !== (int)$USER->id && !is_siteadmin()) {
        return false;
    }

    send_stored_file($file, 0, 0, true, $options);
}
