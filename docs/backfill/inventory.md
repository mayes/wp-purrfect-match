# Cleanup inventory (step 5)

Ranked most severe first; security findings on top. Sources: the improve-codebase-architecture scan (subagent), the step 2 survey, and direct checks.

## Security

Checked: no secrets in tracked files or anywhere in git history (key, token and private-key patterns), no `.env` or key files tracked, no dependencies (no composer/npm manifests), so no known-vulnerable packages. The **Shared cache** write path requires the page-editor capability plus WordPress's REST nonce.

| # | Severity | Finding |
| --- | --- | --- |
| S1 | low | The **Shared cache** REST route keeps accepting writes and serving reads when the Shared cache setting is turned off. The widget never calls it then, but direct requests still read and write stored data. |
| S2 | low | A **Refresher** can create any number of cache keys (each up to 1000 **Pets**), growing the options table. Limited to trusted page editors. |

## Feedback loops, bugs, and design

| # | Severity | Finding | Kind |
| --- | --- | --- | --- |
| 1 | high | No CI or pre-commit guardrail: lint and the four verifiers run only by hand. History shows regressions that shipped and were fixed a release later (story crossfade, story focus, mocked-only default query, cache entity corruption). | missing loop |
| 2 | high | The **Shared cache** REST seam (permission, plain-text cleaning, caps, round-trip) has no test, yet it writes data served to every visitor. Its cleaning is reachable only through WordPress or reflection. | untested risk |
| 3 | medium | Bug: the **Story** is cut to 600 characters only on the **Shared cache** path; live and **Visitor cache** copies keep the full text, so visitors can see a shorter Story than a **Refresher** (contradicts the intent of ADR 0004). | bug |
| 4 | medium | The release-ZIP contents check exists only as a PowerShell gate (not runnable on Linux or in CI); `bin/build.sh` never checks what it shipped. | broken loop |
| 5 | medium | Settings `sanitize()` (clamps, URL handling, allow-lists) is untested; option rules are spread across defaults, sanitize, field rendering, and shortcode resolving, and have already drifted (case handling). | untested risk / design |
| 6 | medium | No style or static lint, although CONTRIBUTING says the PHP follows WordPress Coding Standards. | missing loop |
| 7 | low | `uninstall.php` is untested and repeats the cache's transient prefix as its own strings. | untested / duplication |
| 8 | low | Loading rules (visitor → shared → live order, never caching fallback or partial results) live inside the `initWidget` view closure; tests reach them only through a full fake DOM. | design |
| 9 | low | **Brand color** validation repeated five times; `Purrfect_Match::brand_tokens` is a pass-through kept only for a reflection test; the admin.js parity test extracts source by a tab-sensitive regex. | duplication |
| 10 | low | Unused: the `t` field in the Shared cache GET response (its only consumer reads `cats`); the argument passed to `searchSort()`, which takes none. Not removed: `isConsumer` in the query variables (part of the proven query, ADR 0003) and admin.js's fallback candidate list (cannot prove unused by grep). | dead code |
| 11 | low | Duplicated logic: Story tidying in JS and PHP; UUID detection in widget and Explorer JS; numeric clamps in three places; the **Animal type** list in three places; trailing-slash handling in three places; **Fallback links** markup in PHP and JS. | duplication |
| 12 | low | Docs: verifier requirements ("PHP 7.0+ and Node 18+") are unverified (known to pass on PHP 8.3 / Node 22; no PHP 7.1+ syntax found); GATES.md commands are Windows-only (it is labelled as a frozen 1.8.0 record). | docs |

No stale TODO/FIXME/XXX/HACK markers exist in the repo.

## Architecture candidates (improve-codebase-architecture)

1. **Shared cache module** owning the stored **Pet** record, cleaning rules, caps, key naming and lifetime; the REST class becomes a thin adapter. Strong. (Covers 2, 3, 7.)
2. **Pet loading module** split out of `initWidget`, with fetch and storage adapters. Strong. (Covers 8.)
3. **One table of option definitions** feeding settings sanitizing, shortcode resolving and field rendering. Strong. (Covers 5.)
4. **Brand color module** with one entry point. Worth exploring. (Covers 9.)
5. **Pure Card rendering** shared by the widget and previews. Speculative.

Top recommendation: candidate 1. But per the run's rule that restoring feedback loops comes before any refactor, step 6 specs the tests and guardrails first and leaves the deepening refactors as later tickets.
