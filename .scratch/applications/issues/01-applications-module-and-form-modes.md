# 01: Applications module and Adoption form modes

**What to build:** a site admin turns on the Applications module and picks the Adoption form's mode (Off, Link to a hosted form, Built-in), the most **Pets** per **Application** (default 3), and the paused message. With the module off, nothing changes for existing sites. With the mode Off, every **Widget** says applications are paused (the admin's message) and shows no Apply buttons.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Settings save through the sanitize callback with allow-listed modes, a clamped cap, and a plain-text message
- [x] Module off: Widget config and output unchanged
- [x] Mode Off: paused message shown once per Widget, no Apply buttons
- [x] Verified test-first at the settings and Widget seams; mutation-checked

## Comments

- Test-first in `tools/verify-applications.php` (new shared `tools/wp-stubs.php`): red on the missing settings, then green. Mutation-checked: keeping Apply while Off, dropping the paused message, accepting any mode, and stray whitespace before the grid each turn it red.
- Review fixes: the template reads the mode and message from `$config` (it no longer queries settings); mode constants and clearer config keys (`adoptionFormMode`, `shortlistCap`, `pausedMessage`); per-key number bounds; guarded stand-ins; assertions that tested stand-ins removed; Link mode now proven to render byte-identical markup to module-off; two Widgets each show the message; previews gained the Applications nav and a `?paused=1` fixture.
- Built-in is not offered yet (it would silently behave like Link); ticket 04 adds it to the allowed modes and the settings choices. Settings copy describes only what exists today.
