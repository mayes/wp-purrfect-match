# 12: Uninstall, privacy and the release ZIP cover Pet posts and the key

**What to build:** Uninstall deletes Pet posts, their meta, the key and the sync state. The release ZIP's approved-file list covers any new shipped files, and `.gitattributes` and `.distignore` cover new dev-only paths. The readme's privacy and External services text describes the Pawlytics connection (a key, server-side requests to Pawlytics' API, what is copied and what is not).

**Blocked by:** 02

**Status:** ready-for-agent

- [ ] Uninstall leaves no Pet post, meta, option or transient behind
- [ ] `php tools/verify-release-archive.php` passes with the new files; readme statements are accurate

## Notes from earlier tickets

- `readme.txt` has nothing on Pawlytics yet: add the External services entry (api.pawlytics.com, what is sent: the API key; what is kept: the allow-listed fields), the Privacy note, the Pet pages, the change-feed schedule, `[purrfect_match_org]` and the Needs a decision list.
- uninstall already removes the sync options, cursor, wait, lock, last result, organization copy and rewrite state, and clears the schedule; Pet posts and their meta and `purrfect_match_died_pets` are still to do.
