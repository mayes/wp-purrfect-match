# 04: Keep the posts current: change feed, schedule, lock, 429

**What to build:** A scheduled run (and Sync now) uses `GET /rest/changes`: it reads the starting cursor before the full read so nothing is missed, then re-reads only changed Pets, a few pages per run, saving the cursor between runs. A transient lock stops overlapping runs. On a 429 the run stops and reschedules using Retry-After. Settings show "last synced" and the last error. A Pawlytics outage leaves the posts as they are and never falls back to Petfinder.

**Blocked by:** 02

**Status:** resolved (pending review)

- [ ] Cursor taken before the full read; a change made mid-sync is picked up next run
- [ ] Two overlapping runs: the second does nothing; a 429 stops the run and sets the next run from Retry-After
- [ ] A failing run leaves posts untouched and records the error

## Comments

- **Runs.** Sync now is always a full read (and the only kind that may unpublish a Pet that has gone). The 15-minute scheduled run reads up to five pages of `/changes` from the saved cursor, fetches only the Pets named (up to 25, else one full read), applies them, then moves the cursor. With no cursor, or a day after the last full read, it does a full read instead.
- **Cursor.** Taken from `/changes` (no cursor) before the full read and saved only after the read is applied. A feed that gives no usable cursor just means no cursor: the Pets still sync and the next scheduled run is a full one.
- **Never unpublish on doubt.** In a change run only a fetched record whose status is no longer adoptable or in-foster takes a post down. A 404 skips the id, any other failure changes nothing and keeps the cursor.
- **Lock** is now `add_option` (atomic) with a ten-minute stale takeover, released in `finally`. **429** stops the run, clamps Retry-After to 1–60 minutes, sets a wait and a one-off event; scheduled runs inside the wait make no request.
- Cron is cleared on deactivation, on a source switch, when the key is removed, and on uninstall. The rest of uninstall (Pet posts and their meta) is ticket 12.
- **Needs a live key** (same list as the spec): the `/changes` response shape (assumed `{data:[{resource,id}], has_more, next_cursor}`; a starting `cursor` key is also accepted), the resource name for Pets (matched as containing "pet"), and whether the feed's id is the record id or the animal's own id (both are matched to posts; fetches use the record id from the list). If the feed turns out not to work, runs degrade to a daily full read.
- Review fixes: the lock carries a per-run token and a run releases only its own; Sync now also waits out a rate limit; Retry-After may be seconds or an HTTP date; a record with no usable status never takes a Pet down; switching away from Pawlytics forgets the cursor and wait; the settings page keeps the last good sync beside a later failure (`purrfect_match_pawlytics_last_ok`).
- Known limits: the stale-lock takeover re-check is best effort and untested (needs two real processes); if the feed's resource name for Pets isn't matched by `/pet/i`, changes are ignored until the daily full read.
