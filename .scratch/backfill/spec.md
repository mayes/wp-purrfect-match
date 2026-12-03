# Spec: restore feedback loops around the Shared cache, settings, and release

**Status:** ready-for-agent

## Problem Statement

Changes to Purrfect Match are checked only when someone remembers to run four scripts by hand, and the riskiest code has no test at all. The **Shared cache** endpoint stores data that every visitor sees, yet nothing verifies who may write it or what it stores. Settings sanitizing has no test. The release ZIP's contents are only checked by a PowerShell script that can't run on Linux or in CI. Each recent release shipped a regression found only in the following review, and the **Shared cache** endpoint keeps working even when the site owner has turned the Shared cache off.

## Solution

Put the existing checks on rails and cover the untested risky seams. Every push and pull request runs syntax lint, every verifier, the build, and a release-ZIP contents check, on Linux. New verifiers pin down the **Shared cache** endpoint's behaviour and the settings save path, so later refactors (the deepening candidates in `docs/backfill/inventory.md`) can land safely. With the endpoint under test, make it honour the Shared cache setting.

## User Stories

1. As a maintainer, I want every push and pull request to run lint, all verifiers and the build automatically, so that a regression is caught before it is merged rather than in the next review.
2. As a maintainer, I want a red CI result to name the failing check, so that I can fix it without rerunning everything locally.
3. As a maintainer, I want the release-ZIP contents check to run on Linux, so that it runs in CI and in agent sessions, not only on one Windows machine.
4. As a maintainer, I want the build to fail if the ZIP gains or loses a shipped file, so that dev files never reach a site and no shipped file goes missing.
5. As a maintainer, I want the ZIP check to confirm the readme, header and constant versions inside the archive agree, so that the archive matches the release it claims to be.
6. As a site owner, I want the **Shared cache** to store a **Pet**'s name and **Story** exactly as Petfinder sent it (as plain text), so that visitors see the same text a **Refresher** sees.
7. As a site owner, I want text such as "<3" or "a < b" to survive the **Shared cache** unchanged, so that **Stories** aren't corrupted.
8. As a site owner, I want control characters and invalid UTF-8 removed from stored data, so that a bad listing can't break the page.
9. As a site owner, I want stored fields length-capped, so that one listing can't bloat the cache.
10. As a site owner, I want only **Refreshers** to be able to write the **Shared cache**, so that lower-trust users and anonymous visitors can't change what everyone sees.
11. As a site owner, I want malformed write requests rejected, so that the cache never stores garbage.
12. As a site owner, I want unknown fields in a submitted **Pet** dropped, so that the cache holds only the fields the **Widget** renders.
13. As a site owner, I want photo and profile links stored only as safe URLs, so that a stored link can't run script.
14. As a site owner, I want a read of a missing or expired cache entry to return "no data" rather than an error, so that the **Widget** falls back to a live load.
15. As a site owner, when I turn the **Shared cache** off, I want the endpoint to stop storing and serving data, so that the setting means what it says.
16. As a site owner, I want saved settings clamped to their allowed ranges (pets to load, **Batch** size, columns, cache lifetime), so that a typo can't break the **Widget**.
17. As a site owner, I want an unknown **Animal type** or adoption status replaced by the default, so that the **Widget** always queries something valid.
18. As a site owner, I want an invalid **Brand color** replaced by the default, so that buttons stay readable.
19. As a site owner, I want a list of **Organization** IDs cleaned of stray characters and blanks, so that a pasted list still works.
20. As a site owner, I want empty endpoint URLs reset to Petfinder's defaults, so that clearing a field can't disconnect the **Widget**.
21. As a maintainer, I want each new verifier documented with the others, so that agents and contributors run them.
22. As an agent working in this repo, I want CLAUDE.md's check list to match what CI runs, so that local and CI results agree.

## Implementation Decisions

- **Seams (highest available, existing preferred):**
  - The **Shared cache** endpoint at its WordPress interface: the read, write and permission callbacks the REST route registers, driven with a small fake request and stubbed WordPress functions (options, transients, capability checks). No reflection into private cleaning helpers.
  - The settings save path: the public sanitizing callback WordPress calls with the submitted option array.
  - The built release archive: the ZIP produced by the build, compared against the shipped set derived from git's tracked files and the export-ignore rules.
  - CI: a workflow that runs the same commands CLAUDE.md lists. No new runtime seam.
- New verifiers follow the existing pattern: standalone PHP or Node scripts in `tools/`, exit non-zero on failure, print a single PASSED line. No test framework, no package manifest (ADR 0005).
- The ZIP contents check replaces the PowerShell gate's role on Linux; the PowerShell gate stays for Windows users.
- Honouring the **Shared cache** setting: when it is off, writes are refused (as forbidden or not found, matching how WordPress reports a disabled feature) and reads return "no data". The **Widget** already skips the endpoint when the setting is off, so visitors see no change.
- CI targets the PHP and Node versions the plugin claims (PHP 7.0+ for runtime code; verifiers on the CI image's PHP 8.x and Node 20+).

## Testing Decisions

- A good test drives a seam the way its real caller does and asserts on observable results (the HTTP response, the stored value read back through the endpoint, the saved option array, the archive's file list), never on private helpers.
- Expected values come from literals and worked examples ("She loves cuddles <3" stays exactly that), not recomputed with the code's own logic.
- Modules tested: the **Shared cache** endpoint, settings sanitizing, the release archive.
- Prior art: `tools/verify-shortcode-sort.php` (PHP verifier with WordPress stubs), `tools/verify-brand-contrast.php`, and the PowerShell archive gate's expectations (`tools/verify-release-archive.ps1`).
- Each new verifier is mutation-checked: reverting the behaviour it guards must turn it red.

## Out of Scope

- The deepening refactors (Shared cache module, Pet loading module, option definitions table, Brand color module, pure Card rendering).
- Style or static lint (PHPCS/WordPress Coding Standards, ESLint, Stylelint): needs new dev tooling; tracked as a later ticket.
- The **Story** length mismatch between the Shared cache and live paths: needs a product decision.
- Bounding the number of cache keys a **Refresher** can create.
- Browser-level UI tests.

## Further Notes

Source: `docs/backfill/inventory.md` items S1, 1, 2, 4, 5. Respects ADRs 0002 (only Refreshers write) and 0004 (plain-text storage).
