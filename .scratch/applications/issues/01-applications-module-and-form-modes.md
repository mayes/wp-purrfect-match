# 01: Applications module and Adoption form modes

**What to build:** a site admin turns on the Applications module and picks the Adoption form's mode (Off, Link to a hosted form, Built-in), the most **Pets** per **Application** (default 3), and the paused message. With the module off, nothing changes for existing sites. With the mode Off, every **Widget** says applications are paused (the admin's message) and shows no Apply buttons.

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Settings save through the sanitize callback with allow-listed modes, a clamped cap, and a plain-text message
- [ ] Module off: Widget config and output unchanged
- [ ] Mode Off: paused message shown once per Widget, no Apply buttons
- [ ] Verified test-first at the settings and Widget seams; mutation-checked
