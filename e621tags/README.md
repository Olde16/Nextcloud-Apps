# e621 Tags

A Nextcloud app that automatically applies tags to files based on e621 and Floofgens (formerly e6AI) post metadata.

## What it does

The app looks for post IDs in filenames and processes files below the `Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB` (e621) and `Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_AI_DB` (Floofgens) directories. New files outside these source directories are ignored.

Numeric filenames (including copy suffixes such as `1028849(3).png`) and filenames with an explicit `ID` prefix may contain short post IDs. In other descriptive filenames, the app only considers numeric sequences of at least five digits, to avoid reading short numbers in artist or character names as post IDs. Files with rejected filenames inside the source folders (including previously processed files) and confirmed HTTP 404 responses are recorded once per file in the administration page. The full Nextcloud node path and file ID appear in the list and in the initial Info log entry. A shared file only has one entry, even if multiple users see it. Successful processing or a successful stored-post refresh resolves the relevant issues.

API metadata is stored locally in the app database, including the available API tag groups. This allows stored post data to be reused without requesting the API again for every file operation.

A background update job checks up to 100 distinct stored posts per run, subject to a time budget between requests. Changed posts update all linked files. Obsolete API tags are removed, while unrelated system tags are preserved. Failed checks are rotated through the schedule rather than blocking later posts.

## Background jobs

- `ScanSourceFolders` finds unprocessed files in the configured source folders and checks existing marker tags in batches.
- `TagFromE621` and `TagFromFloofgens` apply post tags to individual files.
- `RefreshStoredPosts` checks stored API metadata.
- `RefreshFileTags` applies updated metadata to linked files.

Upgrading from an earlier version transfers pending jobs to the new class names with their original arguments. Nextcloud may show older job names in historical monitoring records.

## Supported sources

### e621

The app requests the current extended API format (`mode=extended`) to retain categorised tags and also accepts the legacy wrapped post response.

The app can import the following tag groups:

- General
- Artist
- Character
- Copyright
- Species
- Invalid
- Lore
- Meta
- Rating

### Floofgens (formerly e6AI)

Existing `e6ai` database source IDs, configuration keys and the `TWS_AI_DB` folder are intentionally retained. The app uses the documented [Floofgens API](https://floofgens.net/help/api) with an exact post-ID search and HTTP Basic Auth. Create and use a Floofgens API key; the former e6AI login data is not automatically transferred.

The app can import the following tag groups:

- General
- Director
- Character
- Franchise (Copyright alias)
- Species
- Invalid
- Lore
- Meta
- Rating

## Configuration

The app provides an administration page for enabling or disabling e621 and Floofgens processing, configuring API credentials, selecting tag groups, and setting the scan batch size. Existing API tokens are not returned in the settings form; leave the token field empty to retain it, or select the clear option to remove it.

## Files requiring attention

The admin page lists files without a recognizable post ID in the filename and files associated with HTTP 404 responses as they are detected by the existing listener and background jobs. Existing historical log entries are not imported. Select individual files or use **Select all**, then confirm the move to trash.

The action requires the enabled Nextcloud trash bin and delete permission through the signed-in administrator's own source-folder mounts. The app checks that the issue and file path still match, and rechecks HTTP 404 before moving a file. It uses Nextcloud's registered trash backend, never a permanent-delete fallback. Other API failures, inaccessible or changed files, and unsuccessful trash moves keep the file. The cache's file association is removed only after a successful move; other files and stored post metadata remain intact.

## Marker tag

Processed files receive the marker tag `Tagged by e621TagSystem`.

## Disclaimer

This app is provided as open-source software and is used at your own risk. I do not provide any guarantee that it will work correctly in every environment or for every use case.

I am not responsible for data loss, data corruption, service interruptions, security issues, or other damages resulting from the use, modification, configuration, or misuse of this app, to the extent permitted by applicable law.

Please review changes, test new releases in your environment, and keep appropriate backups before using the app in production.

## License

This app is licensed under the **GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)**.

See the repository [LICENSE](../LICENSE) file for the full license text.

## AI assistance

AI tools may be used during development of this app and its documentation. Before anything is published, I personally review and test the code. Particular attention is given to code quality, security, and reliable operation.

### Rechecking reported files

In the administration page, select one or more issues and use **Recheck selected**. The app validates the existing selection, resolves the file through the signed-in administrator's own mount, and permits a corrected filename inside the original source folder. Valid IDs are queued for fresh API verification through the existing Nextcloud background jobs, even when a file was already tagged or a cached post exists. The issue stays listed until successful processing; refresh the list after cron runs. This action never moves or deletes files. Only obsolete API tags and stale app-owned links for the selected file are corrected. If a file is inaccessible, moved outside the source, or still has an invalid filename, it is retained.

### Scheduled work

The scan checks processed markers in bounded batches and deduplicates visible files across shared mounts within each run. Different mounts are still enumerated so distinct permissions do not hide files. Stored posts are checked oldest-first, with a minimum interval of one hour between automatic checks; a manual recheck can run immediately through the normal job queue. No additional database table or periodic job is needed.
