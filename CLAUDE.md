# Purrfect Match

WordPress plugin: the `[purrfect_match]` shortcode renders a **Widget** of an **Organization**'s **Pets**, fetched from Petfinder in the visitor's browser. Use the vocabulary in `GLOSSARY.md`; read the ADRs in `docs/adr/` before changing fetching, caching, the GraphQL query, or the build.

## Check before committing

```bash
node tools/verify-newest-sort.mjs           # front-end runtime contracts (fake DOM + fetch)
node tools/verify-css.mjs                   # stylesheet scoped under .pm-wrap, sized from --pm-unit
node tools/verify-public-contracts.mjs      # public names, design rules, export lists agree
php tools/verify-shortcode-sort.php         # shortcode attribute handling
php tools/verify-shortcode-sort.php --docs  # version strings agree everywhere
php tools/verify-brand-contrast.php         # On-brand color + settings-preview parity
php tools/verify-shared-cache.php           # Shared cache REST endpoint: setting, write capability, plain text, caps
php tools/verify-settings-sanitize.php      # settings save path: clamps, allow-lists, defaults
php tools/verify-applications.php           # Applications module: settings, form modes, Widget output, submission, emails, staff review, privacy, CSV export
php tools/verify-pawlytics.php              # Pawlytics Listing source: source setting, API key handling, Test connection
bash tools/coding-standards/run.sh          # WordPress Coding Standards on shipped PHP (needs Composer)
php -l <file.php>; node --check <file.js>
```

All must pass. CI runs them on every pull request; `.github/workflows/checks.yml` is the authoritative list. `bash bin/build.sh` builds the release ZIP (refuses a dirty tree); then `php tools/verify-release-archive.php` checks what it shipped. `tools/verify-newest-sort.ps1` needs PowerShell; it is not runnable in Linux sessions.

## Layout

Shipped: `purrfect-match.php`, `uninstall.php`, `includes/` (shortcode, settings, REST), `templates/widget.php`, `assets/`, `readme.txt`, `LICENSE`. Everything else is export-ignored in `.gitattributes`; add new dev-only paths there and to `.distignore`. A new shipped path also needs a pattern in `tools/verify-release-archive.php`'s approved list.

## Conventions

Reviewers' judgement rules are in `CODING_STANDARDS.md`; read `DESIGN.md` before changing how anything looks.

- Front-end JS is ES5 with no dependencies or build step (ADR 0005); the JS verifier enforces it.
- CSS selectors live under `.pm-wrap`; host themes style bare elements, so widget states need wrapper-scoped rules. Size from `--pm-unit`, never `rem`.
- Escape every value where it is rendered; **Shared cache** data is plain text (ADR 0004).
- Petfinder blocks server-side and scripted requests: verify GraphQL changes against `tools/verify-newest-sort.mjs` fixtures, never by probing the live endpoint (ADRs 0001, 0003).
- `preview/public.php` renders the real template and script with made-up pets; give a new visitor-facing state a view there. `preview/admin.html` is a static copy of the settings page.
- Version bumps touch several files; follow CONTRIBUTING.md → Versioning.

## Workflow

Coding work uses the skills below, in this order. Small fixes can start at `/implement`, but still get `/code-review`.

`/grill-with-docs` → `/to-spec` → `/to-tickets` → `/implement` → `/code-review` → `/retro`

## Agent skills

The AI Hero skills (mattpocock/skills) are vendored in `.claude/skills/`; see its README before updating or editing one.

### Issue tracker

Local markdown files under `.scratch/<feature>/`. See `docs/agents/issue-tracker.md`.

### Triage labels

The five default roles (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`), recorded as a `Status:` line. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` at the root and ADRs in `docs/adr/`. See `docs/agents/domain.md`.
