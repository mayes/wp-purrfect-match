# 03: Check the release ZIP's contents on Linux

**What to build:** a cross-platform verifier that inspects the ZIP the build produces and fails unless it contains exactly the shipped set (git's tracked files minus export-ignored paths, under one `purrfect-match/` folder), and the readme, plugin header and version constant inside the archive agree.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Passes on a ZIP freshly built from HEAD (20 entries: 14 files plus 6 folders; the verifier counts files) and prints a single PASSED line. A ZIP built before later commits correctly fails as stale.
- [x] Fails if a dev-only file is shipped or a shipped file is missing (checked by building from a throwaway commit or a doctored ZIP)
- [x] Runs without PowerShell; the Windows gate is left in place
- [x] Listed with the other verifiers

## Comments

- `tools/verify-release-archive.php`: approved shipped set as path patterns (LICENSE, readme, bootstrap, uninstall, includes/*.php, templates/*.php, assets/css/*.css, assets/js/*.js), so a new dev file can't ship just because its export-ignore rule was forgotten. Every committed file matching the set must be archived; every archived file must match HEAD byte-for-byte; versions inside the archive must agree.
- Mutation-checked with doctored ZIPs: dev file added, runtime file removed, content tampered, readme version changed, entry outside the folder. Each fails with its own message.
- Deviation from the ticket wording, kept on purpose: the shipped set is an approved pattern list, cross-checked against export-ignore, rather than derived from export-ignore alone, so a forgotten export-ignore rule can't ship a dev file. Unlike the PowerShell gate it checks that versions agree rather than taking an expected version.
- Review fix: HEAD copies are read as raw bytes; only CRLF vs LF is ignored.
