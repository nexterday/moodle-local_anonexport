# Anonymized Quiz Export

A copy of a Moodle quiz with all its attempts, without the names of the students.

Sometimes a real exam is needed outside of the real site: to find a fault, to test a new version, or to study results. A normal Moodle
backup contains names, email addresses and everything the students wrote. This plugin makes a backup file in which these are
replaced. The attempts, times and marks stay as they were, so the quiz can be restored and examined on another site.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. One answer before and after the export. Replaced: the first name Zoé, the question text and the typed answer. Kept: the user id 4711, the time and the mark."></picture>

*Figure 1. Names and texts are replaced; numbers that hold the attempt together are kept. The data are an example.*

> [!WARNING]
> The file is not fully anonymous. The user ids are real, so somebody with access to your site can link them to students. Check each
> file before you share it, and share it only with people you trust.

**Upgrade from versions before 1.3.0:** their exports still contain typed answers and other personal data. Delete those files. See
[CHANGELOG.md](CHANGELOG.md).

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/table-design-dark.svg"><img src="docs/images/table-design-light.svg" width="100%" alt="Change the backup, not the database: The real quiz is never touched. Cost: Each export needs a full backup first. Keep ids, times and marks: The attempts still work after a restore. Cost: The file is not fully anonymous. Empty every field that is not known: A new field cannot leak by accident. Cost: Some data of other plugins is lost. Use a new secret key for each export: Nobody can test guesses against masked words. Cost: Two exports cannot be compared word by word."></picture>

## Scope

- Question texts are masked as well. Single questions or question types can be left readable.
- The order of answers is mixed in multiple choice, true/false and matrix questions. This can be switched off.
- Pictures, uploaded files, comments of teachers and quiz passwords are left out.
- The names of the quiz, the course and the site stay readable, and so do numbers and formulas in questions.

The reference lists [what stays in the file](docs/reference.md#what-stays-in-the-export).

## Evidence

Version 1.3.2 passes 47 unit tests and 2 browser scenarios on Moodle 4.5, 5.0 and 5.3. In a trial, an exam with 58 students and 30
questions was exported. None of 151 personal texts was found in the file, and all marks were equal after the restore.

Question types of other plugins were not part of the trial. The [test plan](docs/TEST_PLAN.md) says how to repeat it.

## Operation

Install a [release](https://github.com/nexterday/moodle-local_anonexport/releases) under *Site administration > Plugins > Install
plugins*. Then:

1. Open the quiz and choose **Export anonymized backup (.mbz)** in its menu.
2. Choose what stays readable, and start the export.
3. Moodle sends a notification when the file is ready. It is deleted after 24 hours.

By default only managers can do this, because the right to back up user data is needed. There is also a
[command for administrators](docs/reference.md#cli).

Further reading: [reference](docs/reference.md), [support](SUPPORT.md), [contributing](CONTRIBUTING.md),
[security policy](SECURITY.md).

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-local_anonexport/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_anonexport/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_anonexport?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_anonexport/releases) | 4.5 or later | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty. Use at your own risk.
