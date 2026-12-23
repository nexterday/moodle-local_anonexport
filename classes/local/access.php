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
 * Permission rules of the export.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\local;

use context_module;

/**
 * The one place that decides who may create and download exports.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Whether a user may export this quiz.
     *
     * An export holds the attempts of all students. The names are gone, but the user IDs are real, so it needs the same
     * permissions as a normal backup with user data. Core checks the second one in the course as well.
     *
     * @param context_module $context Context of the quiz.
     * @param int|null $userid User to check, null for the current user.
     * @return bool
     */
    public static function can_export(context_module $context, ?int $userid = null): bool {
        $coursecontext = $context->get_course_context(false);
        return $coursecontext
            && has_capability('moodle/backup:backupactivity', $context, $userid)
            && has_capability('moodle/backup:userinfo', $coursecontext, $userid);
    }

    /**
     * Stop with the normal "no permission" error if the current user may not export this quiz.
     *
     * @param context_module $context Context of the quiz.
     * @return void
     */
    public static function require_export(context_module $context): void {
        require_capability('moodle/backup:backupactivity', $context);
        require_capability('moodle/backup:userinfo', $context->get_course_context());
    }
}
