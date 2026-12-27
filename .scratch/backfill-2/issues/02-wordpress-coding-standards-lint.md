# 02: Enforce WordPress Coding Standards on shipped PHP

**What to build:** dev-only PHPCS with the WordPress Coding Standards over shipped PHP, run in CI, starting from a baseline so only new violations fail. (Moved from round-1 ticket 07.)

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Dev-only tooling, export-ignored, no runtime dependency (ADR 0005)
- [x] CI step; existing violations baselined, not mass-reformatted
- [x] A new violation in a shipped file turns it red

## Comments

`tools/coding-standards/`: 339 violations at the start. Seven layout rules this code never followed (320 of them) are left out by name in `ruleset.xml`; the other 19 were fixed or explained in place, so there is no baseline file.
