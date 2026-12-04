# 07: Enforce the documented coding standards

**What to build:** CONTRIBUTING says the PHP follows WordPress Coding Standards, but nothing checks it. Add dev-only style/static lint (PHPCS with WordPress Coding Standards; optionally ESLint for ES5 and Stylelint) and run it in CI, starting from a baseline so existing code doesn't block merges.

**Blocked by:** 05

**Status:** wontfix (moved to `.scratch/backfill-2/issues/02-wordpress-coding-standards-lint.md`)

- [ ] Dev-only tooling, export-ignored, no runtime dependency (ADR 0005)
- [ ] CI step added; existing violations baselined, not mass-reformatted
