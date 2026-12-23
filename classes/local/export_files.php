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
 * Storage of finished exports.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\local;

use context_module;
use stored_file;

/**
 * Stores finished exports and deletes them when their time is over.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_files {
    /** @var string Component that owns the files. */
    public const COMPONENT = 'local_anonexport';

    /** @var string File area of finished exports. */
    public const FILEAREA = 'exports';

    /** @var int Seconds until an export is no longer served and gets deleted. */
    public const LIFETIME = DAYSECS;

    /**
     * Store an export for the user who asked for it.
     *
     * @param context_module $context Context of the quiz.
     * @param int $userid Owner of the export.
     * @param string $path Path of the archive.
     * @return stored_file
     */
    public static function store(context_module $context, int $userid, string $path): stored_file {
        $record = [
            'contextid' => $context->id,
            'component' => self::COMPONENT,
            'filearea'  => self::FILEAREA,
            'itemid'    => (int)(time() . random_int(100, 999)),
            'filepath'  => '/',
            'filename'  => basename($path),
            'userid'    => $userid,
        ];
        return get_file_storage()->create_file_from_pathname($record, $path);
    }

    /**
     * Whether the time of an export is over.
     *
     * @param stored_file $file Stored export.
     * @return bool
     */
    public static function is_expired(stored_file $file): bool {
        return $file->get_timecreated() < time() - self::LIFETIME;
    }

    /**
     * Delete all exports whose time is over.
     *
     * @return int Number of deleted exports.
     */
    public static function delete_expired(): int {
        return self::delete_where('timecreated < :cutoff', ['cutoff' => time() - self::LIFETIME]);
    }

    /**
     * Delete the exports that match a condition on the files table, with their folder records.
     *
     * @param string $where Fixed SQL condition with placeholders.
     * @param array $params Values of the placeholders.
     * @return int Number of deleted exports.
     */
    public static function delete_where(string $where, array $params): int {
        global $DB;

        $select = "component = :component AND filearea = :filearea AND filename <> :folder AND $where";
        $params += ['component' => self::COMPONENT, 'filearea' => self::FILEAREA, 'folder' => '.'];
        $files = $DB->get_records_select('files', $select, $params, 'id', 'id, contextid, itemid');
        foreach ($files as $file) {
            get_file_storage()->delete_area_files($file->contextid, self::COMPONENT, self::FILEAREA, $file->itemid);
        }
        return count($files);
    }
}
