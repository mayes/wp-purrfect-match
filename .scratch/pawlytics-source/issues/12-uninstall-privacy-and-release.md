# 12: Uninstall, privacy and the release ZIP cover Pet posts and the key

**What to build:** Uninstall deletes Pet posts, their meta, the key and the sync state. The release ZIP's approved-file list covers any new shipped files, and `.gitattributes` and `.distignore` cover new dev-only paths. The readme's privacy and External services text describes the Pawlytics connection (a key, server-side requests to Pawlytics' API, what is copied and what is not).

**Blocked by:** 02

**Status:** resolved (pending review)

- [x] Uninstall leaves no Pet post, meta, option or transient behind
- [x] `php tools/verify-release-archive.php` passes with the new files; readme statements are accurate

## Notes from earlier tickets

- `readme.txt` has nothing on Pawlytics yet: add the External services entry (api.pawlytics.com, what is sent: the API key; what is kept: the allow-listed fields), the Privacy note, the Pet pages, the change-feed schedule, `[purrfect_match_org]` and the Needs a decision list.
- uninstall already removes the sync options, cursor, wait, lock, last result, organization copy and rewrite state, and clears the schedule; Pet posts and their meta and `purrfect_match_died_pets` are still to do.

## Comments

- `uninstall.php` now deletes every `pm_pet` post in any status (with its meta: sync fields, Success story, staff pick) in batches, and `purrfect_match_died_pets`; the earlier tickets added the rest. A test runs `uninstall.php` against seeded state and checks every option name the code defines (taken from the classes' constants, so a new option without an uninstall line fails), the schedules, the transient prefixes, and that other posts and options are left alone.
- Suggested privacy-policy wording is added on Pawlytics sites (what the server reads; photos load from Pawlytics' image host).
- `readme.txt`: a Pawlytics section in the Description, setup steps and the extra shortcodes in Usage, uninstall, Privacy and External services entries. No version bump: that follows CONTRIBUTING → Versioning at release.
- New shipped files are all `includes/*.php`, already on the release archive's approved list; no new dev-only paths. `bash bin/build.sh` and `php tools/verify-release-archive.php` pass.
- **To check before release:** the readme points to pawlytics.com for Pawlytics' terms; link the exact terms and privacy pages once confirmed (WordPress.org asks for them).
