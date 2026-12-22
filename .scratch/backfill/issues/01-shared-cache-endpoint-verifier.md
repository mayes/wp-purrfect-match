# 01: Verify the Shared cache endpoint at its WordPress seam

**What to build:** a standalone verifier that drives the **Shared cache** REST callbacks (read, write, permission) the way WordPress does, with stubbed WordPress functions, and pins down today's behaviour: only **Refreshers** may write; stored **Pet** text is plain text that survives unchanged ("She loves cuddles <3"); control characters and invalid UTF-8 are removed; fields are length-capped; unknown fields are dropped; links are stored only as safe URLs; malformed writes are rejected; a missing entry reads back as "no data".

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] One command runs it and prints a single PASSED line; exits non-zero on any failure
- [x] Every behaviour above is asserted through the read/write/permission callbacks, with no reflection into private helpers
- [x] Reverting the 1.8.2 plain-text fix (HTML sanitizers) turns it red
- [x] Listed with the other verifiers in CLAUDE.md and tools/README.md

## Comments

- Implemented as `tools/verify-shared-cache.php`. Mutation-checked: HTML-escaping text, letting `edit_posts` write, changing the Story cap, and restoring the pre-1.8.2 endpoint each turn it red. Two-axis review applied (CONTRIBUTING list, ps1 note, nonce wording, mid-value control characters, stub fidelity). Known limit: WordPress functions are stand-ins, so URL safety is checked against an http/https-only `esc_url_raw` stub.
