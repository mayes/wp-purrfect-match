# 03: Check the release ZIP's contents on Linux

**What to build:** a cross-platform verifier that inspects the ZIP the build produces and fails unless it contains exactly the shipped set (git's tracked files minus export-ignored paths, under one `purrfect-match/` folder), and the readme, plugin header and version constant inside the archive agree.

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Passes on today's ZIP (20 entries) and prints a single PASSED line
- [ ] Fails if a dev-only file is shipped or a shipped file is missing (checked by building from a throwaway commit or a doctored ZIP)
- [ ] Runs without PowerShell; the Windows gate is left in place
- [ ] Listed with the other verifiers
