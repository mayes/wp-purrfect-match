# 04: Keep the posts current: change feed, schedule, lock, 429

**What to build:** A scheduled run (and Sync now) uses `GET /rest/changes`: it reads the starting cursor before the full read so nothing is missed, then re-reads only changed Pets, a few pages per run, saving the cursor between runs. A transient lock stops overlapping runs. On a 429 the run stops and reschedules using Retry-After. Settings show "last synced" and the last error. A Pawlytics outage leaves the posts as they are and never falls back to Petfinder.

**Blocked by:** 02

**Status:** ready-for-agent

- [ ] Cursor taken before the full read; a change made mid-sync is picked up next run
- [ ] Two overlapping runs: the second does nothing; a 429 stops the run and sets the next run from Retry-After
- [ ] A failing run leaves posts untouched and records the error
