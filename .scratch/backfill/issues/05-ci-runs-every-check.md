# 05: CI runs every check on pushes and pull requests

**What to build:** a GitHub Actions workflow that, on every push and pull request, runs syntax lint over all PHP/JS/shell files, every verifier (including tickets 01, 03 and 04), the build, and the ZIP contents check, each as a separately named step so a red run names the failing check.

**Blocked by:** 01, 03, 04

**Status:** resolved

- [x] The workflow runs exactly the commands CLAUDE.md lists, plus the build and ZIP check
- [x] Runs the plugin's PHP syntax lint on PHP 7.0-compatible settings where feasible, and the verifiers on a current PHP/Node
- [x] Passes locally when its steps are run by hand (the `checks` job; the PHP 7.0 job first runs in CI)

## Comments

- `.github/workflows/checks.yml`: job `checks` (Ubuntu 24.04, Node 22, PHP 8.3 with mbstring + zip) runs syntax lint, all six verifier commands, the build, and the ZIP check as separately named steps; job `php70-syntax` lints shipped PHP on PHP 7.0. Actions pinned to commit SHAs; `contents: read` only.
- Every `checks` step was run by hand in a clean worktree of HEAD and passed. The PHP 7.0 job could not run here (no container daemon); its first run is in CI.
- Review fixes: every check step runs even after an earlier failure; shell lint and the PHP 7.0 file list come from git; push runs only on `main` (PRs cover branches); `persist-credentials: false`; job timeouts. Action SHAs were read from each action's git tags.
