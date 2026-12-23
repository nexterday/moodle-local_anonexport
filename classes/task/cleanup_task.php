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
 * Scheduled task that deletes old exports.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_anonexport\task;

use core\task\scheduled_task;
use local_anonexport\local\export_files;

/**
 * Deletes exports after 24 hours, also when nobody creates a new one.
 *
 * @package    local_anonexport
 * @author     Nexterday
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_task extends scheduled_task {
    /**
     * Name of the task on the administration pages.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('cleanuptask', 'local_anonexport');
    }

    /**
     * Delete the exports whose time is over.
     *
     * @return void
     */
    public function execute(): void {
        mtrace('Deleted exports: ' . export_files::delete_expired());
    }
}
