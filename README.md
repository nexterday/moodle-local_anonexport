# Anonymized Quiz Export (`local_anonexport`)

A Moodle local plugin (Moodle 4.5 LTS through 5.x) that exports a single quiz activity—including real user attempts, step histories, timestamps, and relational IDs—into a clean, ready-to-restore `.mbz` backup archive with **all student personal data scrubbed** and **question/answer content masked and scrambled**.

## Features

- **Zero Production Database Modification:** Runs Moodle's native backup engine into temporary storage and rewrites the extracted XML files before packaging `.mbz`.
- **100% Relational Mapping Integrity:** Preserves exact `userid`, `questionid`, `answerid`, `attemptid`, and `sequencecheck` mappings.
- **Comprehensive Student PII Scrubbing:** Replaces usernames, names, emails, ID numbers, phone numbers, addresses, institutions, and IP addresses with deterministic placeholders (`anon_user_<id>`).
- **Smart Text Masking with Custom Exceptions:** Masks human-readable prose while preserving HTML, LaTeX, Cloze syntax, and STACK Maxima CAS tags (`{@...@}`, `[[input:...]]`). Supports excluding specific question types or quiz slot numbers.
- **Answer Order Scrambling with Custom Exceptions:** Shuffles answer/row XML nodes for Multiple Choice, True/False, and ETH Zurich matrix types (`kprime`, `sc`, `mtf`) while keeping grading weights and IDs intact.
- **Media & Attachment Stripping:** Removes binary user uploads and embedded question media from `/files/` and `files.xml`.
- **Asynchronous Background Processing & Notifications:** Queues exports as Moodle ad-hoc tasks and notifies the requester via Moodle's notification bell and email once ready (auto-purged after 24 hours).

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

- **Author:** [Nexterday](https://github.com)
- **Copyright:** 2026 Nexterday (https://github.com)
- **License:** GNU General Public License v3.0 or later
