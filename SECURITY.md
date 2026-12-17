# Security Policy

## Purpose & Threat Model

`local_anonexport` scrubs Personally Identifiable Information (PII), confidential exam content, and binary attachments from Moodle quiz backups (`.mbz`) before they are shared for debugging or testing.

## Supported Versions

| Version | Moodle Compatibility | Supported |
| :--- | :--- | :--- |
| `1.2.x` | Moodle 4.5 LTS - 5.x | Yes |
| `< 1.2.0` | Earlier releases | No |

## Reporting a Vulnerability

**Please do NOT report security vulnerabilities or anonymization bypasses through public GitHub issues.**

1. Navigate to the **Security** tab of `https://github.com` and click **Report a vulnerability**.
2. Or contact [Nexterday](https://github.com) privately via GitHub with details of the Moodle version, plugin version, question type(s), and sample XML demonstrating the issue.

## Operational Security Best Practices

- **Inspect First Export:** When exporting a quiz containing a newly installed 3rd-party question plugin for the first time, restore the `.mbz` on an isolated local instance to verify all custom XML tags were properly masked.
- **Restrict Capabilities:** Grant `moodle/backup:backupactivity` only to trusted teachers, managers, or support staff.
- **Cron Cleanup:** Ensure Moodle's cron runs regularly so temporary `.mbz` archives in the `local_anonexport` file area are purged automatically after 24 hours.
