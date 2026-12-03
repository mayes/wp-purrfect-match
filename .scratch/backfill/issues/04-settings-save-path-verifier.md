# 04: Verify the settings save path

**What to build:** a verifier that feeds submitted option arrays to the settings sanitizing callback and checks the saved result: numeric options clamped to their ranges (pets to load, **Batch** size, columns, cache lifetime); unknown **Animal type** or status replaced by defaults; invalid **Brand color** replaced; **Organization** ID lists cleaned; empty endpoint URLs reset to defaults; checkboxes saved as 0/1.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Expected values are literals from worked examples, not recomputed with the code's logic
- [x] Breaking one clamp turns it red
- [x] Listed with the other verifiers

## Comments

- `tools/verify-settings-sanitize.php` drives `Purrfect_Match_Settings::sanitize()` with worked examples. Mutation-checked: widening the cache-lifetime or columns clamp, removing the Animal type allow-list, and dropping the endpoint reset (including the photo CDN) each turn it red.
- Review fixes: assertions that only exercised the WordPress stand-ins (tag stripping, unsafe-URL rejection) were removed; the callback's own rules are what's asserted.
