# Baseline (step 0)

Captured 2026-12-03 on `chore/backfill` at `725240d` (v1.8.3), before any backfill changes. The repo has no package manifest, so "build, lint, tests" means the commands below (from CONTRIBUTING.md and tools/README.md).

## Environment
```
PHP 8.3.6 (cli) (built: Nov 18 2026 23:42:07) (NTS)
v22.23.5
GNU bash, version 5.2.21(1)-release (x86_64-pc-linux-gnu)
git version 2.43.0
pwsh: not installed
/usr/local/bin/composer
phpcs: not installed
npm 10.9.9
```
## Build — bash bin/build.sh
```
Built dist/purrfect-match.zip (version 1.8.3)
--- contents ---
purrfect-match/
exit=0
zip entries: 20
```
## Lint
```
php -l: 9 files, failures=0
node --check: 4 files, failures=0
bash -n bin/build.sh: ok
phpcs / eslint / stylelint: no config or tooling in repo (not run)
```
## Tests
```
$ node tools/verify-newest-sort.mjs  (exit=0)
JAVASCRIPT SORT CONTRACT VERIFICATION PASSED
$ php tools/verify-shortcode-sort.php  (exit=0)
PHP SORT CONTRACT VERIFICATION PASSED
$ php tools/verify-shortcode-sort.php --docs  (exit=0)
NEWEST SORT DOCUMENTATION VERIFICATION PASSED
$ php tools/verify-brand-contrast.php  (exit=0)
ADMIN PREVIEW CONTRAST PARITY OK
BRAND CONTRAST OK
tools/*.ps1 (3 gates): not run — pwsh unavailable
```
## CI
```
no .github/workflows — no CI
```

## Summary

| Loop | Status |
| --- | --- |
| Build (`bin/build.sh`) | passes, 20-file ZIP |
| Syntax lint (`php -l`, `node --check`, `bash -n`) | passes |
| Style/static lint (PHPCS/WPCS, ESLint, Stylelint) | missing |
| Tests (4 verifier scripts) | pass |
| PowerShell gates (3) | not runnable here |
| CI | missing |
| Type checking | n/a (plain PHP/ES5) |
