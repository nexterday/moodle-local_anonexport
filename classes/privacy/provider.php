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
 * Privacy API of local_anonexport.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_anonexport\local\export_files;

/**
 * Finished exports belong to the user who asked for them and are kept for 24 hours.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored data.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        return $collection;
    }

    /**
     * Quizzes with an export of this user.
     *
     * @param int $userid User ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT contextid FROM {files}
              WHERE component = :component AND filearea = :filearea AND userid = :userid AND filename <> :folder",
            self::params() + ['userid' => $userid]
        );
        return $list;
    }

    /**
     * Users with an export of this quiz.
     *
     * @param userlist $userlist List to add to.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $userlist->add_from_sql(
            'userid',
            "SELECT userid FROM {files}
              WHERE component = :component AND filearea = :filearea AND contextid = :contextid AND filename <> :folder",
            self::params() + ['contextid' => $userlist->get_context()->id]
        );
    }

    /**
     * Export the files of a user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            $files = get_file_storage()->get_area_files(
                $context->id,
                export_files::COMPONENT,
                export_files::FILEAREA,
                false,
                'id',
                false
            );
            foreach ($files as $file) {
                if ((int)$file->get_userid() === (int)$contextlist->get_user()->id) {
                    writer::with_context($context)->export_file([get_string('pluginname', 'local_anonexport')], $file);
                }
            }
        }
    }

    /**
     * Delete all exports of a quiz.
     *
     * @param context $context Context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        if ($context instanceof context_module) {
            get_file_storage()->delete_area_files($context->id, export_files::COMPONENT, export_files::FILEAREA);
        }
    }

    /**
     * Delete the exports of a user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contextids() as $contextid) {
            self::delete_exports((int)$contextid, (int)$contextlist->get_user()->id);
        }
    }

    /**
     * Delete the exports of several users.
     *
     * @param approved_userlist $userlist Approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        foreach ($userlist->get_userids() as $userid) {
            self::delete_exports((int)$userlist->get_context()->id, (int)$userid);
        }
    }

    /**
     * Delete the exports of one user in one quiz.
     *
     * @param int $contextid Context ID.
     * @param int $userid User ID.
     * @return void
     */
    protected static function delete_exports(int $contextid, int $userid): void {
        export_files::delete_where('contextid = :contextid AND userid = :userid', ['contextid' => $contextid, 'userid' => $userid]);
    }

    /**
     * Common parameters of the queries.
     *
     * @return array
     */
    protected static function params(): array {
        return ['component' => export_files::COMPONENT, 'filearea' => export_files::FILEAREA, 'folder' => '.'];
    }
}
