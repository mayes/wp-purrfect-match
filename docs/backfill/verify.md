# Verify (step 9)

Re-run 2026-12-03 on `chore/backfill` at `19a5059`, same commands as `baseline.md` plus the new verifiers.

## Build — bash bin/build.sh
```
Built dist/purrfect-match.zip (version 1.8.3)
exit=0 (re-run without the `head` pipe; 141 was SIGPIPE from the measurement)
zip entries: 20
```
## Lint
```
php -l: 12 files, failures=0
node --check: 4 files, failures=0
bash -n: ok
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
BRAND CONTRAST OK
$ php tools/verify-shared-cache.php  (exit=0)
SHARED CACHE VERIFICATION PASSED
$ php tools/verify-settings-sanitize.php  (exit=0)
SETTINGS SANITIZE VERIFICATION PASSED
$ php tools/verify-release-archive.php  (exit=0)
RELEASE ARCHIVE VERIFICATION PASSED (14 files, version 1.8.3)
```

## Diff against the baseline

| Loop | Baseline (`725240d`) | Now |
| --- | --- | --- |
| Build | passes, 20-entry ZIP | passes, same 20-entry ZIP (new dev paths are export-ignored) |
| Syntax lint | 9 PHP + 4 JS + 1 shell, all pass | 12 PHP + 4 JS + 1 shell, all pass (3 new verifiers) |
| Verifiers | 4 commands pass | 7 commands pass: + Shared cache endpoint, settings save path, release ZIP contents |
| Release-ZIP check | PowerShell only (not runnable here) | also `php tools/verify-release-archive.php`, runnable anywhere |
| CI | none | `.github/workflows/checks.yml`: all of the above on every PR and push to `main`, plus PHP 7.0 syntax lint of shipped files (first run on the draft PR) |
| Style/static lint | missing | still missing (ticket 07) |

Shipped-code change: only ticket 02 (the Shared cache endpoint honours the Shared cache setting): `includes/class-rest.php`, plus `Purrfect_Match_Settings::shared_cache_enabled()` used by the endpoint and the widget config. No other runtime behaviour changed.
