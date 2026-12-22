# Survey (step 2)

Read-only survey by a subagent, 2026-12-03. Conclusions only.

## Feedback loops

| Loop | Status | Evidence |
| --- | --- | --- |
| Types | n/a | Plain PHP 7.0+ and ES5 JS; no PHPStan/TypeScript |
| Syntax lint | exists, manual | `php -l`, `node --check`, `bash -n` pass |
| Style/static lint | missing | CONTRIBUTING claims WordPress Coding Standards; no phpcs/eslint/stylelint config or tooling |
| Tests | exists, manual | 4 node/php verifiers pass; 3 PowerShell gates not runnable without pwsh |
| CI | missing | no `.github/workflows` |
| Pre-commit | missing | sample hooks only |
| Release-archive check | not runnable here | `verify-release-archive.ps1` is pwsh-only with a hard-coded entry list; `bin/build.sh` version/clean-tree guards work |

## Untested shipped code

- No test at all: the shared-cache REST endpoint (`class-rest.php`: sanitizing, permissions, transient keys), `uninstall.php`, `explorer.js`, `admin.css`, `explorer.css`.
- Partial: settings sanitizing and Help (only brand tokens tested); shortcode handling beyond `sort` (type/status matching, JSON-LD, notices); `admin.js` beyond contrast; widget template and public CSS (only regexes in the pwsh gates).

## History signal

57 commits. Hot spots: readme.txt, purrfect-match.php, class-settings.php, README.md, purrfect-match.js, purrfect-match.css, class-purrfect-match.php. Most releases were followed by a review-fix release, several of them fixing regressions (story crossfade lost in 1.7.0, story focus broken in 1.8.1, 1.8.0 default query verified only against mocks, shared-cache entity corruption found only in 1.8.2). Tests at the REST seam, browser-level UI checks, and CI running the verifiers on every PR would have caught several earlier.

## Stale or inconsistent docs

- `tools/README.md` and CONTRIBUTING say the verifiers need "PHP 7.0+ and Node 18+"; they are only known to pass on PHP 8.3 / Node 22 (ESM, `node:assert/strict`).
- CONTRIBUTING claims WordPress Coding Standards with nothing enforcing them.
- GATES.md is a frozen 1.8.0 record (labelled as such); its commands are Windows-only.
- README, readme.txt and examples agree with the code on versions and cache lifetimes.
