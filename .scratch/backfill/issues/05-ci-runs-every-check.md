# 05: CI runs every check on pushes and pull requests

**What to build:** a GitHub Actions workflow that, on every push and pull request, runs syntax lint over all PHP/JS/shell files, every verifier (including tickets 01, 03 and 04), the build, and the ZIP contents check, each as a separately named step so a red run names the failing check.

**Blocked by:** 01, 03, 04

**Status:** ready-for-agent

- [ ] The workflow runs exactly the commands CLAUDE.md lists, plus the build and ZIP check
- [ ] Runs the plugin's PHP syntax lint on PHP 7.0-compatible settings where feasible, and the verifiers on a current PHP/Node
- [ ] Passes locally when its steps are run by hand
