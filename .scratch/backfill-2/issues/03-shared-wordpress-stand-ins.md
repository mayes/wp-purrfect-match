# 03: One shared set of WordPress stand-ins for the PHP verifiers

**What to build:** the WordPress functions the PHP verifiers stub live in one test-support file that every PHP verifier includes, so the stand-ins can't drift. Each verifier keeps only its own scenario state.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Every PHP verifier passes unchanged in what it asserts
- [x] No WordPress function is defined in more than one tools file

## Comments

2026-12-27 (audit finding 31): every PHP verifier that needs WordPress now uses `tools/wp-stubs.php`, and `tools/report.php` makes those report every failure, up to 25. The checks still run in order in one script each; splitting them into named cases, which the finding also suggested, was not done.
