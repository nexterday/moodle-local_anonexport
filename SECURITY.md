# Security Policy

## Purpose & Threat Model

`local_anonexport` scrubs Personally Identifiable Information (PII), confidential exam content, and binary attachments from Moodle quiz backups (`.mbz`) before they are shared for debugging or testing.

## Supported Versions

| Version | Moodle Compatibility | Supported |
| :--- | :--- | :--- |
| `1.3.x` | Moodle 4.5 LTS - 5.x | Yes |
| `< 1.3.0` | Exports contain personal data, do not use | No |

## Reporting a Vulnerability

**Please do NOT report security vulnerabilities or anonymization bypasses through public GitHub issues.**

1. Navigate to the [Security tab](https://github.com/nexterday/moodle-local_anonexport/security) of this repository and click **Report a vulnerability**.
2. Or contact [Nexterday](https://github.com/nexterday) privately via GitHub with details of the Moodle version, plugin version, question type(s), and sample XML demonstrating the issue.

## Operational Security Best Practices

- **Inspect First Export:** When exporting a quiz containing a newly installed 3rd-party question plugin for the first time, restore the `.mbz` on an isolated local instance to verify all custom XML tags were properly masked.
- **Restrict Capabilities:** An export needs `moodle/backup:backupactivity` and `moodle/backup:userinfo`. Grant the second one only to managers or support staff; it also allows normal backups with user data.
- **Cron Cleanup:** Ensure Moodle's cron runs regularly so temporary `.mbz` archives in the `local_anonexport` file area are deleted after 24 hours. Older files are not served, even if cron does not run.
- **Treat Exports as Personal Data:** User IDs, times and grades stay real, so people with access to the site can link an export to students.
