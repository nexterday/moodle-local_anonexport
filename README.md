# Anonymized Quiz Export

A copy of a Moodle quiz with all its attempts, without the names of the students.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="One attempt in two files. A usual backup holds the name Zoé Martin, the address zoe@example.org, the typed answer and the mark 4.50. In the anonymized export the name is anonfirstname4711, the address is anon4711@doesntexist.invalid, the typed answer is replaced, and the mark is still 4.50."></picture>

Sometimes a real exam is needed outside of the real site: to find a fault, to test a new version, or to study results. Managers create the
file from the menu of the quiz. It is a Moodle backup, so the quiz can be restored and examined on another site. The attempts, times and
marks stay as they were.

> [!WARNING]
> The file is not fully anonymous. The user ids are real, so somebody with access to your site can link them to students. Check each
> file before you share it, and share it only with people you trust.

**Upgrade from versions before 1.3.0:** their exports still contain typed answers and other personal data. Delete those files. See
[CHANGELOG.md](CHANGELOG.md).

## Before a file leaves your site: what happens when ...

Four cases, drawn as sheets of paper. A filled block is a text that was replaced. Names and numbers are examples.

### ... a student typed a name or a telephone number?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-1-dark.svg"><img src="docs/images/scene-1-light.svg" width="100%" alt="Three steps. In the quiz, students typed the number 3,14, the name Zoé Martin and a telephone number. In the file the number is kept, and the name and the telephone number are replaced. After the restore on another site, the marks are 1.00, 0.00 and 0.00 as before."></picture>

**You:** nothing to do. Typed text is always replaced, also in questions that you leave readable. Short numbers and simple formulas stay,
because they are needed to check the marks.

### ... the exact wording of a question is needed?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-2-dark.svg"><img src="docs/images/scene-2-light.svg" width="100%" alt="Three steps. Question 4 shows a fault, and its exact wording is needed. The person who exports enters 4 as a question that is not masked. In the file only question 4 is readable. The answers of students to it are still replaced."></picture>

**You:** enter the numbers of these questions before the export. Whole question types, or all questions, can stay readable
too.

### ... somebody compares the file with the real site?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-3-dark.svg"><img src="docs/images/scene-3-light.svg" width="100%" alt="Three steps. The file says user id 4711 and the name anonfirstname4711. On the real site, the same id 4711 belongs to Zoé Martin. So somebody with access to both can find the student. Give the file only to people you trust."></picture>

**You:** look into the file before you share it. The reference lists [what stays in the file](docs/reference.md#what-stays-in-the-export).

### ... the link is passed on, or forgotten?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-4-dark.svg"><img src="docs/images/scene-4-light.svg" width="100%" alt="Three steps. You asked for the export and download the file. A colleague gets the same link and is refused. After 24 hours the link no longer works and the file is deleted."></picture>

**You:** download the file within 24 hours. Site administrators can open it too. After the download, looking after your copy is up to you.

## Scope

- The names of the quiz, the course and the site stay readable, and so do numbers and formulas in questions.
- Pictures, uploaded files, comments of teachers and quiz passwords are left out.
- The order of answers is mixed in multiple choice, true/false and matrix questions. This can be switched off.
- Data of other plugins is left out or emptied, if this plugin does not know it.

## Evidence

Version 1.3.2 passes 47 unit tests and 2 browser scenarios on Moodle 4.5, 5.0 and 5.3. In a trial, an exam with 58 students and 30
questions was exported. None of 151 personal texts was found in the file, and all marks were equal after the restore.

Question types of other plugins were not part of the trial. The [test plan](docs/TEST_PLAN.md) says how to repeat it.

## Operation

Install a [release](https://github.com/nexterday/moodle-local_anonexport/releases) under *Site administration > Plugins > Install
plugins*. Then:

1. Open the quiz and choose **Export anonymized backup (.mbz)** in its menu.
2. Choose what stays readable, and start the export. The real quiz is not changed.
3. Moodle sends a notification when the file is ready. It is deleted after 24 hours.
4. Check the file, then restore it on the other site like any backup.

By default only managers can do this, because the right to back up user data is needed.

| You want to | Page |
|:--|:--|
| Know exactly what is replaced and what stays | [Features](docs/reference.md#features), [what stays](docs/reference.md#what-stays-in-the-export) |
| Let somebody else create exports | [Permissions](docs/reference.md#permissions) |
| Export from the command line | [Command for administrators](docs/reference.md#cli) |
| Know why it is built this way | [Design decisions](docs/reference.md#design-decisions) |
| Repeat the tests | [Test plan](docs/TEST_PLAN.md) |

See also [support](SUPPORT.md), [contributing](CONTRIBUTING.md) and the [security policy](SECURITY.md).

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-local_anonexport/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_anonexport/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_anonexport?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_anonexport/releases) | 4.5 or later | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty. Use at your own risk.
