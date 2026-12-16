# 12: Uninstall, privacy and the release ZIP cover Pet posts and the key

**What to build:** Uninstall deletes Pet posts, their meta, the key and the sync state. The release ZIP's approved-file list covers any new shipped files, and `.gitattributes` and `.distignore` cover new dev-only paths. The readme's privacy and External services text describes the Pawlytics connection (a key, server-side requests to Pawlytics' API, what is copied and what is not).

**Blocked by:** 02

**Status:** ready-for-agent

- [ ] Uninstall leaves no Pet post, meta, option or transient behind
- [ ] `php tools/verify-release-archive.php` passes with the new files; readme statements are accurate
