# Anonymized Quiz Export (`local_anonexport`)

[![Moodle Plugin CI](https://github.com/nexterday/moodle-local_anonexport/actions/workflows/ci.yml/badge.svg)](https://github.com/nexterday/moodle-local_anonexport/actions/workflows/ci.yml)

A Moodle local plugin (Moodle 4.5 LTS through 5.x) that exports a single quiz activity—including real user attempts, step histories, timestamps, and relational IDs—into a clean, ready-to-restore `.mbz` backup archive **without names, contact data and typed answers of students** and with **masked question text**.

> **Upgrade from versions before 1.3.0:** their exports still contain typed answers and other personal data. Delete those files. See [CHANGELOG.md](CHANGELOG.md).

## Features

- **Zero Production Database Modification:** Runs Moodle's native backup engine into temporary storage and rewrites the extracted XML files before packaging `.mbz`.
- **100% Relational Mapping Integrity:** Preserves exact `userid`, `questionid`, `answerid`, `attemptid`, and `sequencecheck` mappings.
- **Scrubbing of Personal Data:** Replaces names and email addresses with placeholders (`anon<id>`) and empties all other profile data. Typed answers, response summaries and comments of teachers are replaced. Logs, comments, grade history and files are left out.
- **Removal of Secrets:** Empties quiz passwords, network restrictions, enrolment keys and data of access rules.
- **Safe by Default:** Files and profile fields that the plugin does not know are emptied, not copied.
- **Smart Text Masking with Custom Exceptions:** Masks human-readable prose while preserving HTML, LaTeX, Cloze syntax, and STACK Maxima CAS tags (`{@...@}`, `[[input:...]]`). The dummy words come from a random key per export, so nobody can test guesses. Supports excluding specific question types or quiz slot numbers.
- **Answer Order Scrambling with Custom Exceptions:** Shuffles answer/row XML nodes for Multiple Choice, True/False, and ETH Zurich matrix types (`kprime`, `sc`, `mtf`) while keeping grading weights and IDs intact.
- **Media & Attachment Stripping:** Removes binary user uploads and embedded question media from `/files/` and `files.xml`.
- **Asynchronous Background Processing & Notifications:** Queues exports as Moodle ad-hoc tasks and notifies the requester via Moodle's notification bell and email once ready (deleted after 24 hours).

## What Stays in the Export

The export is pseudonymous, not fully anonymous. Check it before you share it, and share it only with people you trust.

- User IDs, times, grades, positions of choices and short numeric answers are the real ones. Somebody with access to your site can link them to students.
- The names of the quiz, the course and the site, and the numbers in question texts stay readable.
- Formulas and program settings of question types stay, because the question would not work without them.
- Everything you exclude from text masking stays readable, except for the answers of students.

## Permissions

Creating and downloading an export needs both `moodle/backup:backupactivity` in the quiz and `moodle/backup:userinfo` in the course. By default, only managers have both. A file can be downloaded only by the person who asked for it and by site administrators.

## Quality

| What | How much (version 1.3.2) |
| --- | --- |
| Unit tests | 47 tests with 149 checks, on Moodle 4.5 with MariaDB, 5.0 and 5.3 with PostgreSQL |
| Browser tests | 2 scenarios with 29 steps in Chrome, on Moodle 4.5, 5.0 and 5.3 |
| Trial with a whole exam | 58 students and 30 questions: none of 151 personal texts in the file, all marks equal after the restore |

Question types of other plugins were not part of the trial. Look into every file before you share it. These numbers do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Installation

1. Upload `anonexport.zip` via **Site administration > Plugins > Install plugins** (select **Local plugin (`local`)**), or extract into `/path/to/moodle/local/anonexport`.
2. Run **Site administration > Notifications** or `php admin/cli/upgrade.php`.

## Usage

### Moodle UI
1. Open the target **Quiz** > **Settings / More** > **Export anonymized backup (.mbz)**.
2. Configure **Text Masking & Exceptions** (`maskquestions`, `excludemaskqtypes`, `excludemaskslots`) and **Answer Scrambling & Exceptions** (`excludeqtypes`, `excludeslots`).
3. Click **Start Background Anonymized Export**. Download the `.mbz` from your Moodle notification bell or email once cron completes.

### CLI
```bash
# Synchronous export
php local/anonexport/cli/export.php --cmid=1234 --output=/tmp/clean_quiz.mbz

# Custom exceptions for scrambling and text masking
php local/anonexport/cli/export.php \
  --cmid=1234 \
  --exclude-qtypes=stack,multianswer,coderunner \
  --exclude-slots=4,9 \
  --exclude-mask-qtypes=coderunner \
  --exclude-mask-slots=1,4 \
  --output=/tmp/clean_quiz.mbz

# Asynchronous background export with notification
php local/anonexport/cli/export.php --cmid=1234 --userid=2 --async
```

## Author & License

- **Author:** [Nexterday](https://github.com/nexterday)
- **Copyright:** 2026 Nexterday (https://github.com/nexterday)
- **License:** GNU General Public License v3.0 or later

Use at your own risk.
