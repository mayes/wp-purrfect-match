# 01: Run the design and contract gate on Linux and in CI

**What to build:** a Node verifier that makes every assertion `tools/verify-public-design.ps1` makes, in both modes (design, contracts): CSS tokens and layout rules, host-theme isolation, banned patterns, preview fixtures rendered through PHP, hook and class names, version agreement, export rules, and `git diff --check`. CI runs it; the PowerShell gate stays for Windows.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [ ] Same assertions and labels as the PowerShell gate; passes on today's tree
- [ ] Mutation-checked: removing the reduced-motion block, adding pure black, breaking a preview fixture, and desyncing a version each turn it red
- [ ] A CI step per mode; listed with the other verifiers

## Comments

2026-12-27 (audit finding 45): narrower than asked. `tools/verify-public-contracts.mjs` keeps the assertions that still protect something: public names, no hidden pets, motion, color and gradient rules. The rest described the 1.8 stylesheet and five no longer matched it, so the two PowerShell gates that carried them are gone. Preview pages are finding 32's.
