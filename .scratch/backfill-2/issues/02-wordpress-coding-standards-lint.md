# 02: Enforce WordPress Coding Standards on shipped PHP

**What to build:** dev-only PHPCS with the WordPress Coding Standards over shipped PHP, run in CI, starting from a baseline so only new violations fail. (Moved from round-1 ticket 07.)

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Dev-only tooling, export-ignored, no runtime dependency (ADR 0005)
- [ ] CI step; existing violations baselined, not mass-reformatted
- [ ] A new violation in a shipped file turns it red
