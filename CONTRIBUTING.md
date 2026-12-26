# Contributing to Anonymized Quiz Export (`local_anonexport`)

Thank you for contributing to `local_anonexport`!

## Coding Standards & CI Requirements

All pull requests are tested via GitHub Actions using `moodlehq/moodle-plugin-ci` and must pass with zero errors or warnings:

- **Moodle Coding Style (`phpcs`):** Follow Moodle's Coding Style.
- **PHPDoc (`phpdoc`):** Every file, class, method, and property must include complete PHPDoc blocks with `@package local_anonexport`, `@author`, `@copyright`, and `@license`.
- **Alphabetical Language Strings:** Keep keys in `lang/en/local_anonexport.php` sorted alphabetically.
- **Privacy API:** Keep `classes/privacy/provider.php` up to date with the stored files.
- **No Leaks:** New data in the export needs a test in `tests/exporter_test.php` that shows that it holds nothing personal.

### Running Checks Locally

```bash
moodle-plugin-ci phplint
moodle-plugin-ci phpcs --max-warnings 0
moodle-plugin-ci phpdoc --max-warnings 0
moodle-plugin-ci validate
moodle-plugin-ci phpunit --fail-on-warning
moodle-plugin-ci behat --profile chrome
```

What to try by hand is in the [test plan](docs/TEST_PLAN.md). Every fixed bug adds or changes a case there.
