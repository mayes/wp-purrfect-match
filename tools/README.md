# Developer tools

Utilities for working on the Purrfect Match plugin. **Nothing here ships with
the plugin** or runs at request time. The verifiers also run in CI on every
pull request (`.github/workflows/checks.yml`).

## Verifiers

The larger PHP verifiers share their WordPress stand-ins (`wp-stubs.php`) and report
every failure, not only the first (`report.php`). The brand-contrast and release-ZIP
checks need neither and stop at the first.

Run these from the repository root before committing (PHP 7.0+ with the mbstring and zip extensions, and Node 18+):

| Command | Checks |
| --- | --- |
| `node tools/verify-newest-sort.mjs` | Front-end runtime contracts: request shapes, sort fallback, caching rules, dedupe, focus handling. |
| `node tools/verify-css.mjs` | Front-end stylesheet: every selector is scoped under `.pm-wrap`, no `rem` outside `--pm-unit` and `@media`, filled buttons lock their background with their text color, braces balance. |
| `node tools/verify-public-contracts.mjs` | Names other sites' CSS and scripts may use, design rules (no rule for the grid or a Card hides it, no gradients or pure black, motion only on transform, opacity and visibility, a reduced-motion style), and `.distignore` agrees with `.gitattributes`. |
| `php tools/verify-shortcode-sort.php` | Shortcode `sort` allow-list and config output. |
| `php tools/verify-shortcode-sort.php --docs` | Version numbers agree across the plugin header, constant, readme, README, and previews. |
| `php tools/verify-brand-contrast.php` | Brand-color foreground contrast across arbitrary colors. |
| `php tools/verify-shared-cache.php` | Shared cache REST endpoint: honours the Shared cache setting, write capability (page editors only; the REST nonce is checked by WordPress core, not here), plain-text round trip, unsafe-input removal, length caps, rejected writes. |
| `php tools/verify-settings-sanitize.php` | Settings save path: numeric clamps, Animal type/status and Brand color fallbacks, Display ID cleaning, endpoint resets, checkboxes. |
| `php tools/verify-applications.php` | Applications module. Covers the settings save, Adoption form modes and what the Widget renders for each. It also covers the question set, the built-in submission route (validation, spam checks, stored record, failure paths), the staff and applicant emails, staff review, privacy (retention job, personal-data export and erase, policy text), question wording in settings, Adoption pending, hosted-form prefill, and CSV export (capability, list columns and filters, the single view, status and notes). Uses the shared `tools/wp-stubs.php`. |
| `php tools/verify-pawlytics.php` | Pawlytics Listing source: the source setting, API key handling (never printed back, kept when blank, removable, wp-config override), Test connection (one request to one endpoint, every failure a fixed sentence), the allow-list mapper, the sync (create, update, no-op, staff edits kept, unpublish only after a complete read, rate limit, lock, page cap), the Pet post type and Sync now, the change-feed schedule (cursor first and saved last, a few pages a run, never unpublishing on doubt, 429 wait, atomic lock, cron on and off), the outcome table (adopted, died in care, returned, unknown, removed), the Needs a decision list and the staff flag on Applications, structured data on Pet pages (shape, escaping, only on published pages), real ages, the Sex and Good with filters, the Pet page gallery, organization details and `[purrfect_match_org]`, Site numbers and `[purrfect_match_stat]`, the Featured strip, the Adopted gallery and Success stories, the Widget served from Pet posts (Cards, plain Pet links, no Petfinder data on a Pawlytics site, the Pet page panel, Applications links). The JS contract in `verify-newest-sort.mjs` covers the Pawlytics branch and the per-source Shortlist. HTTP is stood in; every Pet, organization and key is invented. Uses the shared `tools/wp-stubs.php`. |
| `php tools/verify-release-archive.php` | After `bash bin/build.sh`: the ZIP holds exactly the runtime files under `purrfect-match/`, each identical to HEAD, with agreeing versions. |
| `bash tools/coding-standards/run.sh` | Shipped PHP against the WordPress Coding Standards, less a few layout rules named in `ruleset.xml`. Needs Composer, and downloads the checker into its own folder at the locked versions. |

`tools/smoke/run.sh` is CI's test on a real WordPress site, in a real browser: it
installs the release ZIP and uses it as staff and visitors do (`checks.yml`, the
WordPress jobs). Pawlytics is stood in and nothing outside the site is contacted.
It wipes the database it is given, so don't point it at a site you keep.

`verify-newest-sort.ps1` (Windows PowerShell) runs the sort checks above, finding
`php` and `node` via `PM_PHP` / `PM_NODE`, a bundled toolchain, or `PATH`. It covers
nothing else.

## `petfinder-graphql-explorer.html`

A standalone, dependency-free GraphQL playground for Petfinder's public widget
endpoint (`psl.petfinder.com/graphql`). Open it in a browser and run queries
live.

**Why a browser tool?** The endpoint sits behind Akamai bot protection that
returns `403 Access Denied` to server-side / scripted requests (curl, PHP,
CI). Real browsers pass, and the endpoint allows cross-origin requests, so
exploration has to happen client-side — exactly like the widget itself.

### Usage

1. Open `petfinder-graphql-explorer.html` in your browser.
2. Pick a preset (or write your own query) and press **Run** (`⌘/Ctrl+Enter`).
3. To scope `SearchAnimal` to a shelter, run **GetOrganization** first and copy
   the returned `organizationId` (UUID) into the SearchAnimal variables under
   `filters.organization_id`.

Preset groups:

- **Known operations** — `GetOrganization`, `SearchAnimal`, `AllAnimalAttributes`
  (the same operations the public widget uses).
- **Schema introspection** — root query fields, all types, one type's fields.
  Production servers often disable introspection; if so you'll get an
  "introspection is not allowed" error.
- **Field probes** — the fallback when introspection is off. Add candidate
  fields and read the `errors` array: `Cannot query field "sex" on type …`
  means the field does **not** exist; no error means it does. This is how to
  confirm whether a per-animal `sex`/`gender` field exists (and therefore
  whether the Gender filter can be added back to the plugin).

### CORS / fallback

If opening via `file://` triggers a CORS or network error, either serve the
file from a local web server, or paste the query into the DevTools console
while on a `petfinder.com` page (same trusted origin, no CORS concerns).
