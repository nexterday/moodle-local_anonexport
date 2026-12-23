<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Upgrading

Install the new version over the old one and run the Moodle upgrade.

## To 1.3.0

- Delete all files that were exported with an earlier version, also copies that you shared. They contain personal data.
- Teachers no longer see the export. To allow it for a role, give it `moodle/backup:userinfo` in the course. This also allows normal backups with user data.
