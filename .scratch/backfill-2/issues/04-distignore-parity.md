# 04: CI fails when .distignore and .gitattributes disagree

**What to build:** a check that every path `.gitattributes` export-ignores is also in `.distignore` (and vice versa, apart from local clutter `.gitignore` already covers), run in CI.

**Blocked by:** 01 (lands as part of the cross-platform contracts verifier).

**Status:** ready-for-agent

- [ ] Passes today; removing one entry from either file turns it red
