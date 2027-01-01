# Tests

This directory contains standalone test scripts for the e621Tags app.

Each test can be run on its own. The `run.php` script is the master test runner and executes the selected standalone tests in separate PHP processes.

## Master test runner

From the app directory:

```bash
php tests/run.php
```

The master runner executes the deterministic parser/rate-limit tests, the configuration and queue tests, tag selection and tag application tests, and the database integration/validation tests.

You can also select specific tests through the master runner:

```bash
php tests/run.php filename_parser_test.php queue_test.php
```

The live e621 API test is intentionally not part of the master run because it performs an external API request.

## Individual tests

- `source_paths_test.php` — exact source folders, nested files, and ignoring unrelated folders
- `filename_parser_test.php` — filename/post-ID extraction, including regression cases such as `DateinameID10293-(1).png`
- `e621_tag_parser_test.php` — e621 tag groups and rating parsing
- `e6ai_tag_parser_test.php` — e6AI tag groups, franchise mapping, contributor handling, and rating parsing
- `scan_source_folders_test.php` — report invalid filenames even when already tagged, deduplicate shared files and preserve queue behavior
- `post_tag_job_test.php` — cached posts, new posts, processed markers, Info-level issue logging, and source/filename validation during refresh and manual recovery of previously processed files
- `api_update_job_test.php` — updates all linked files and rotates failed posts
- `api_client_test.php` — HTTP request options, retries, e621 extended and legacy formats, exact Floofgens search results, grouped tags, expected post ID, and invalid responses, with no external requests
- `file_tag_service_test.php` — preserving unrelated tags, removing only obsolete API tags, protected tags, and marker lookups
- `api_rate_limiter_test.php` — shared rate-limit state, backoff, cap, and recovery
- `settings_controller_test.php` — keep, replace, and explicitly clear saved tokens
- `config_test.php` — configuration getters and batch-size limits
- `queue_test.php` — queue behavior for enabled/disabled sources, duplicate prevention, and file tag updates
- `job_rename_test.php` — migration of old job names, preserving arguments and preventing duplicates
- `issue_recheck_test.php` — admin selection validation, safe source and permission checks, corrected filenames, and duplicate jobs without depending on the trash bin
- `issue_trash_test.php` — unchanged selections, permissions, source scope, trash-only behavior, and confirmation of HTTP 404 before moving files, final revalidation, and transactional cleanup
- `issue_db_test.php` — real Nextcloud database integration for issue deduplication, selection revisions and resolved posts
- `file_tag_update_test.php` — shared tag selection, configuration filtering, rating handling, and e6AI group mapping
- `db_test.php` — basic database write/read integration test
- `db_refresh_test.php` — `refreshPost()` tag replacement and `markChecked()` behavior
- `db_validation_test.php` — invalid arguments and unsupported-source handling
- `e621_api_test.php` — direct e621 API fetch and parser smoke test

## Database tests

The configuration and database integration tests must be run only in a dedicated Nextcloud test installation with the app installed and its database tables available. They temporarily write configuration and test records. The GitHub Actions workflow runs only standalone tests that do not access Nextcloud or external APIs.

## e621 API test

`e621_api_test.php` performs a real request to e621 and passes the returned metadata through the e621 tag parser. Run it with a post ID as an argument, using the PHP environment of a dedicated Nextcloud test installation: `php tests/e621_api_test.php <post-id>`. It uses the installation's saved e621 credentials.
