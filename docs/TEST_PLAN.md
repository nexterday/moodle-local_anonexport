# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______

## Setup

- Moodle 4.5 or later with cron
- A second, empty Moodle site of the same version, to restore the files
- `unzip`, `tar` and `grep` to look into the files

A backup of Moodle is a `tar.gz` archive with the ending `.mbz`:

```bash
mkdir look && tar -xzf clean_quiz.mbz -C look
grep -rli "castellanos" look
```

The second command must print nothing.

## Test data

| What | Value |
|---|---|
| Quiz "Final exam" | password, network restriction, one override with a password of its own |
| Questions | multiple choice, true/false, short answer, numerical with unit, essay with a file, matching, Cloze, calculated |
| Numerical question | decimal comma and thousands separator, for example in a German course |
| Students | 20 or more, one with the surname "Castellanos-Østergård", which appears nowhere else |
| Typed answers | one contains a name, one an email address, one a telephone number |
| Teacher | a comment and a changed mark in one attempt |

## Automatic tests

| What | Command from the Moodle root |
|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_anonexport_testsuite` |
| Browser tests | `vendor/bin/behat --config <behat.yml of the site> --tags @local_anonexport` |

## Short round

- [ ] TP-01 As a manager, open the quiz and choose **Export anonymized backup (.mbz)** in its menu.
- [ ] TP-02 **Start Background Anonymized Export**. The page says that the export waits for the background task.
- [ ] TP-03 After cron, the notification leads to the file.
- [ ] TP-04 The rare surname, the email address and the telephone number are not in the file.
- [ ] TP-05 The password of the quiz, that of the override and the network address are not in it either.
- [ ] TP-06 Restore it on the second site, with users. No error.
- [ ] TP-07 The number of attempts, all marks and all times agree with the original.
- [ ] TP-08 Open five attempts as a teacher. Every question shows, the question texts are dummy text.
- [ ] TP-09 The original quiz is unchanged.

## Content of the file

- [ ] TP-20 The numerical question: marks agree after the restore, and **Regrade** does not change them, also with decimal comma.
- [ ] TP-21 The essay: no file of a student in the archive, a placeholder instead of the text.
- [ ] TP-22 The comment of the teacher is replaced, the changed mark is kept.
- [ ] TP-23 A STACK or LaTeX question keeps its formulas.
- [ ] TP-24 Exclude question 4 from text masking: only its text is readable, the answers of students to it are not.
- [ ] TP-25 Exclude multiple choice from scrambling: the order of the options is the original one.
- [ ] TP-26 A question type of another plugin: unknown fields are empty, the restore still works.
- [ ] TP-27 Restore the same file twice on one site.

## Permissions

- [ ] TP-30 A teacher without `moodle/backup:userinfo` sees no link and is refused by address.
- [ ] TP-31 A second manager opens the download address of the first one. Refused.
- [ ] TP-32 Take the right away between asking and cron. No file is made.
- [ ] TP-33 After 24 hours and the scheduled task *Delete old anonymized exports*, the file is gone.

## Command line

- [ ] TP-40 `--cmid=<id> --output=/tmp/clean_quiz.mbz` writes the file.
- [ ] TP-41 `--cmid` of an assignment stops with a message, without a file.
- [ ] TP-42 `--async --userid=<id>` puts the task into the queue.

## Real test

1. Take a finished exam with at least 50 students and 30 questions of different types, on a copy of your site.
2. Collect all names, email addresses and typed answers of these students from the database.
3. Export, then search the unpacked file for each of them.
4. Restore on another site and compare marks, times and states of all attempts.
5. Pass: no hit except for single letters, short numbers and words that are part of the program settings of a question. No difference in
   marks.

## Figures

| Version | Exam | Export | Search | Restore |
|---|---|---|---|---|
| 1.3.2 | 58 students, 30 questions, Moodle 5.3, PostgreSQL | 6 to 7 seconds | none of 151 personal texts found | all marks equal |

## Tracing a problem

- The export stops with *could not be processed*: the message names the file of the backup. Run the export on the command line with
  developer debugging.
- No notification: look at the ad hoc tasks and at the notification settings of the person.
- Marks differ after the restore: find the question type, and compare the steps of one attempt on both sites.
- Never attach an export to a public report, not even an anonymized one. Describe the question type and its settings.
