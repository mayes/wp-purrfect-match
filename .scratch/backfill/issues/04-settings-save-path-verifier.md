# 04: Verify the settings save path

**What to build:** a verifier that feeds submitted option arrays to the settings sanitizing callback and checks the saved result: numeric options clamped to their ranges (pets to load, **Batch** size, columns, cache lifetime); unknown **Animal type** or status replaced by defaults; invalid **Brand color** replaced; **Organization** ID lists cleaned; empty endpoint URLs reset to defaults; checkboxes saved as 0/1.

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Expected values are literals from worked examples, not recomputed with the code's logic
- [ ] Breaking one clamp turns it red
- [ ] Listed with the other verifiers
