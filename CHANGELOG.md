<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Changelog

## 1.3.2 - 2026-12-26

- Numerical questions keep the decimal separator of an attempt. Without it, the restored quiz showed PHP warnings on every review page with a numerical question, also inside of Cloze questions.

## 1.3.1 - 2026-12-25

- A second export can be restored on the same site. The restore stopped before, because the anonymous accounts of the first one existed already. The accounts are now called `anon<id>`, as in Moodle's own anonymous backups, and are used again.

## 1.3.0

Security release. **Exports made with earlier versions are not anonymous.** They contain the typed answers of students and other personal data. Delete those files, and ask everybody who received one to do the same.

Personal data that earlier versions left in the export:

- Typed answers of students, such as essays, and the comments of teachers on them.
- Middle, alternative and phonetic names, picture descriptions, countries, custom profile fields, interests and user preferences, and password hashes if the site includes them in backups.
- Logs, comments, grade history and grade feedback, if the site includes them in backups.

Secrets and exam content that earlier versions left in the export:

- Quiz passwords, passwords of overrides, network restrictions, enrolment keys of groups and data of access rules.
- Grader information, response templates, hints, combined feedback, matching pairs, drag and drop labels, tags, ID numbers, category names, comments on questions and answers inside of Cloze questions.
- Words next to digits or underscores, and texts in HTML attributes and comments.
- Masked words could be found by testing guesses. They now depend on a random key that is thrown away after the export.

Permissions and storage:

- Exports need the permission to back up user data (`moodle/backup:userinfo`), which only managers have by default. Teachers saw the page before, but their exports always failed.
- The permission is checked again when the background task runs and when the file is downloaded.
- Expired files are no longer served, and a scheduled task deletes them every hour. Before, they stayed until the next export.
- The raw backup is deleted even if the export fails.
- Files that cannot be read stop the export instead of passing unchanged.
- Each export is recorded in the Moodle log.
- The privacy API reports, exports and deletes the stored files.
- The command line script works; it stopped with an error in 1.2.0. It also checks permissions, reports write errors and creates files that only its own account can read.

## 1.2.0

First public version.
