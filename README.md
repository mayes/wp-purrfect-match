<p align="center">
  <img src=".github/banner.svg" alt="Purrfect Match banner: Find your purr-fect match" width="820">
</p>

<h1 align="center">Purrfect Match</h1>

<p align="center">
  A WordPress plugin for shelters and rescues that shows their adoptable Petfinder pets in a filterable grid.<br>
  No API key and no cron: listings load in the visitor's browser and are cached on your site and in the browser.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/version-1.8.3-e93396?style=flat-square&logo=wordpress&logoColor=white" alt="Version 1.8.3">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-2563EB?style=flat-square&logo=gnu&logoColor=white" alt="License GPL-2.0-or-later"></a>
  <img src="https://img.shields.io/badge/WordPress-5.6%2B-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress 5.6+">
  <img src="https://img.shields.io/badge/PHP-7.0%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 7.0+">
  <img src="https://img.shields.io/badge/JavaScript-ES5%2C_no_build-CA8A04?style=flat-square&logo=javascript&logoColor=white" alt="JavaScript ES5, no build step">
  <img src="https://img.shields.io/badge/Petfinder-no_API_key-2EA44F?style=flat-square&logoColor=white" alt="No API key required">
  <img src="https://img.shields.io/badge/status-stable-22C55E?style=flat-square&logoColor=white" alt="Status stable">
  <a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-welcome-f59e0b?style=flat-square&logo=github&logoColor=white" alt="PRs welcome"></a>
</p>

---

## ✦ Highlights

- 🐾 **Live Petfinder listings.** Real adoptable pets with photos, names, breed, size, age and location, straight from Petfinder's public widget data with no API key to request.
- 🔎 **Instant filtering.** Breed, size and age filters run in the browser against the loaded set, with removable chips.
- 📖 **Pet stories on a flip card.** Flip a card to read the pet's description. It is an accessible disclosure with keyboard focus handling and Escape to close, auto-detected with a safe fallback.
- 💌 **Apply to adopt, then load more.** An optional button links each pet to your application form, prefilled with its name and ID. The grid shows a batch of pets at a time (`per_page`), with a "Load more pets" button for the rest.
- 🎨 **Your brand, any screen.** Set your accent color, your copy and a 2 to 4 column layout, and show or hide location, story, breed and the age/size badge per site. The grid is mobile first, from phone to desktop.
- ⚡ **Fast and respectful.** A shared site cache (on by default) and a short browser cache cut repeat Petfinder calls. The plugin has no analytics.
- ♿ **Accessible.** Labelled controls, `aria-live` updates, managed keyboard focus, theme-proof contrast, RTL-aware controls and reduced-motion support.
- 🧰 **Admin tools.** A settings screen with a live style preview and built-in Help, plus a Petfinder Explorer for checking what data is available.

| Adoption grid (desktop) | Phone | Settings screen |
| --- | --- | --- |
| ![The adoptable-pets grid with filters and four cards](preview/screenshots/public-newest-desktop.png) | ![The grid as a single column on a phone](preview/screenshots/public-newest-mobile.png) | ![Settings → Purrfect Match with the live style preview](preview/screenshots/admin-settings.png) |

## ✦ Stack

| Layer | Tech |
| --- | --- |
| Platform | WordPress 5.6+, PHP 7.0+ |
| Server side | PHP classes in `includes/`: settings, shortcode and assets, optional REST cache |
| Front end | Dependency-free ES5 JavaScript and hand-written CSS (`.pm-` namespace), no build step |
| Data source | Petfinder's public widget GraphQL endpoint and photo CDN |
| Tooling | Node 18+ and PHP verifiers in `tools/`, PowerShell gates, `git archive` release build |

## ✦ Architecture

```mermaid
flowchart LR
  visitor["Visitor browser"] --> widget["[purrfect_match] widget: templates/widget.php"]
  widget --> js["assets/js/purrfect-match.js"]
  js --> local["Visitor cache: localStorage, 10 min"]
  js --> rest["Shared cache REST route purrfect-match/v1/pets"]
  js --> gql["Petfinder public widget GraphQL"]
  js --> cdn["Petfinder photo CDN"]
  js --> schema["Schema.org JSON-LD"]
  rest --> options["WordPress site storage"]
  admin["Site admin"] --> settings["Settings → Purrfect Match"]
  settings --> options
  admin --> explorer["Tools → Petfinder Explorer"]
  explorer --> gql
```

Purrfect Match reproduces the data layer of Petfinder's own public *pet-scroller* widget, all on the client:

- A Petfinder **organization display ID** (e.g. `XY1234`) is resolved to a UUID with the `GetOrganization` GraphQL query. Configured UUIDs are used directly.
- The `SearchAnimal` query returns that organization's animals: name, photo, breed, size, age, location, an optional description and a detail-page link.
- Results render into the grid, and the breed, size and age filters run instantly in the browser against the loaded set.
- Requests go straight from the visitor's browser to Petfinder's public widget endpoint, so there is **no API key to request and no server-side request from your site**. An optional shared cache serves a copy from your own site to cut repeat calls.
- The page also gets Schema.org JSON-LD (an AnimalShelter plus a pet ItemList) for search engines and AI crawlers.

```mermaid
sequenceDiagram
  participant V as Visitor browser
  participant WP as Your WordPress site
  participant PF as Petfinder GraphQL
  V->>V: check localStorage visitor cache
  alt fresh visitor cache
    V->>V: render grid
  else no visitor cache
    V->>WP: GET purrfect-match/v1/pets
    alt shared cache hit
      WP-->>V: cached public listings
    else empty or expired
      V->>PF: GetOrganization for a display ID
      V->>PF: SearchAnimal
      PF-->>V: animals
      Note over V,WP: a logged-in editor's visit POSTs the result back to the shared cache
    end
    V->>V: render grid, filters, JSON-LD
  end
```

## ✦ Getting started

You need WordPress 5.6+ and PHP 7.0+. Visitors need JavaScript enabled to see listings. Without it, the widget shows a short message and your fallback links.

1. Copy this folder into `wp-content/plugins/purrfect-match/`, or build a ZIP (see [Building a release ZIP](#-building-a-release-zip)) and upload it via **Plugins → Add New → Upload**.
2. Activate **Purrfect Match**.
3. Open **Settings → Purrfect Match** and set your Petfinder **organization ID** (required, e.g. `XY1234`), plus any branding and copy you like.
4. Drop the shortcode on any page or post:

```text
[purrfect_match]
```

A complete real-world configuration is in [`examples/example-rescue.md`](examples/example-rescue.md).

## ✦ Shortcode

With per-instance overrides:

```text
[purrfect_match organization="XY1234" type="cat" status="adoptable"
                limit="24" columns="3" brand="#e93396" hide_breed="false"
                title="Find your purr-fect match"]
```

For a compact four-card teaser ordered by Petfinder publication time:

```text
[purrfect_match limit="4" per_page="4" columns="4" sort="newest"]
```

| Attribute      | Default                      | Description                                              |
| -------------- | ---------------------------- | ------------------------------------------------------- |
| `organization` | *(none, required)*           | Petfinder display ID(s) or UUID(s), comma-separated.    |
| `type`         | `cat`                        | `cat`, `dog`, `rabbit`, `small-furry`, `bird`, `horse`, `barnyard`, `scales-fins-other`. |
| `status`       | `adoptable`                  | `adoptable`, `adopted`, `found`.                        |
| `sort`         | `default`                    | `default` keeps the established order; `newest` asks for recently published pets first. |
| `limit`        | `0`                          | Max pets to load (`0` = all; up to 1000).               |
| `per_page`     | `24`                         | Pets revealed in each visible batch (`0` = show all).   |
| `columns`      | `3`                          | Desktop columns (2 to 4).                               |
| `hide_breed`   | `false`                      | Hide the breed name and the breed filter.              |
| `adoption_form_url` | *(empty)*               | Link each pet to your application form ("Apply to adopt"). |
| `title`        | `Find your purr-fect match`  | Main heading.                                           |
| `eyebrow`      | `Adoptable Pets`             | Small label above the heading.                          |
| `subtitle`     | `Filter by breed, size, and age.` | Subheading.                                        |
| `brand`        | `#e93396`                    | Accent color (hex).                                     |
| `org_name`     | *(empty)*                    | Shown in the banner and as a location fallback.         |
| `org_website`  | *(empty)*                    | "Visit" link in the banner.                             |
| `show_credit`  | `true`                       | Show the small plugin credit in the footer.             |
| `adoptapet_url`, `petfinder_member_url` | *(empty)* | Fallback links shown if the live listings can't load. |
| `api_base`, `s3_url`, `petfinder_url` | Petfinder defaults | Advanced endpoint overrides (rarely needed). |

Values for `type`, `status` and `sort` are case-insensitive. An unrecognized value falls back to the saved setting (or `default` for `sort`).

## ✦ Settings and admin tools

- **Settings → Purrfect Match** holds every option, grouped into Listing, Appearance & copy, Fallback links, Performance and Advanced. A live style preview shows your brand color, heading and button text color as you type. Card toggles cover **Show pet stories** (flip to read), **Show location**, **Show age & size badge** and **Show plugin credit**. **SEO structured data** and the **Shared cache** live under Performance.
- **Help** (the top-right tab on the settings screen) has a quick start, every shortcode attribute, a settings reference and troubleshooting tips.
- **Tools → Petfinder Explorer** runs live GraphQL queries from your browser so you can see which fields Petfinder returns for your organization.
- Until an organization ID is saved, administrators see a setup notice in wp-admin.

The Advanced settings (`api_base`, `s3_url`, `petfinder_url`) match the public Petfinder widget and rarely need changing.

## ✦ Caching

| Layer | Where | Lifetime | Who writes it |
| ----- | ----- | -------- | ------------- |
| Visitor cache | The visitor's browser (`localStorage`) | 10 minutes | Each visitor's own browser |
| Shared cache (on by default) | Your site, via the REST route `purrfect-match/v1/pets` | **Cache lifetime** setting (default 120 minutes) | Logged-in users who can edit pages, when they view a page with the widget |

Visitors only ever read the shared cache. When it's empty or expired, their browser loads listings from Petfinder directly. Results that don't match the request are shown but not cached: a `newest` request that fell back to the default order, or a multi-organization list missing one whose lookup failed.

Because of caching, a newly published pet can take up to the cache lifetime to appear, and that includes `sort="newest"`. Lower **Cache lifetime**, or turn the shared cache off, if freshness matters more than speed.

## ✦ Privacy and external services

Purrfect Match adds no form, account or tracking data to Petfinder requests and includes no plugin analytics. To show pets, listing data and photos may load **in the visitor's browser** from Petfinder's public widget data source (`psl.petfinder.com/graphql`) and photo CDN. Those services receive ordinary connection metadata such as IP address, user agent and request headers. The shared cache stores only public listing data (names, breeds, photos, stories, links) on your own site. The [readme](readme.txt) "External services" section has the details.

> [!NOTE]
> Purrfect Match is **not affiliated with, endorsed by, or sponsored by Petfinder**. "Petfinder" is a trademark of its respective owner. Your use of Petfinder data is subject to Petfinder's terms and policies.

## ✦ Uninstall

Deleting the plugin from **Plugins** removes its saved settings and shared-cache data on every site, multisite included. Visitor-cache entries in browsers expire on their own.

## ✦ Development

This is a standard WordPress plugin with **no build step**: edit the PHP, CSS and JS directly. [CONTRIBUTING.md](CONTRIBUTING.md) has the conventions and the release checklist, and [tools/README.md](tools/README.md) covers the verification scripts (PHP 7.0+ and Node 18+):

| Command | Action |
| --- | --- |
| `node tools/verify-newest-sort.mjs` | Front-end runtime contracts |
| `php tools/verify-shortcode-sort.php` | Shortcode handling |
| `php tools/verify-shortcode-sort.php --docs` | Version numbers agree |
| `php tools/verify-brand-contrast.php` | Brand-color contrast and preview parity |
| `php tools/verify-shared-cache.php` | Shared cache endpoint |
| `php tools/verify-settings-sanitize.php` | Settings save path |
| `bash bin/build.sh` | Build the release ZIP |

`preview/` holds static design-review pages. Run `php -S 127.0.0.1:8765` from the repo root, then open `/preview/public.php?state=ready`. The states are `ready`, `loading`, `empty`, `error` and `story`.

## ✦ Building a release ZIP

```bash
bash bin/build.sh
```

This produces `dist/purrfect-match.zip` from the committed `HEAD`, with only the files that ship. Developer tools, examples and docs are left out through the `export-ignore` rules in `.gitattributes`. The script refuses to build with uncommitted changes, or when the readme, header and constant versions disagree.

## ✦ Project map

```text
purrfect-match.php                 Plugin bootstrap: constants, includes, init.
includes/class-settings.php        Options, defaults, and the Settings screen.
includes/class-purrfect-match.php  Assets, shortcode, and per-instance config.
includes/class-rest.php            Optional shared-cache REST endpoint.
templates/widget.php               Front-end markup (one instance per shortcode).
assets/css/purrfect-match.css      Namespaced widget styles (brand + columns via CSS vars).
assets/js/purrfect-match.js        Client-side GraphQL data layer + filter UI.
assets/css/admin.css               Settings screen styles.
assets/js/admin.js                 Settings screen live preview and copy buttons.
assets/css/explorer.css            Tools → Petfinder Explorer styles.
assets/js/explorer.js              Tools → Petfinder Explorer query runner.
uninstall.php                      Removes saved options and cache on delete.
readme.txt                         WordPress.org-style readme and changelog.

Development only (not in the release ZIP):
bin/build.sh                       Builds dist/purrfect-match.zip.
tools/                             Verification scripts and a GraphQL playground.
preview/                           Static design-review pages and screenshots.
examples/example-rescue.md         A complete real-world configuration.
GATES.md                           Quality-gate audit record for 1.8.0.
CLAUDE.md, docs/agents/, .agents/  Agent workflow and skills setup.
```

## ✦ CI and deploy

GitHub Actions runs the verifiers above, builds the release ZIP and checks its contents on every pull request and every push to `main` (`.github/workflows/checks.yml`). You can run the same checks locally (the Windows `tools/*.ps1` gates wrap the same checks plus design-pattern assertions). Releases are built with `bash bin/build.sh` and uploaded as a plugin ZIP.

## ✦ Status

Stable at version 1.8.3. `GATES.md` records the quality gates for the 1.8.0 release, and later releases are checked with the cross-platform verifiers in `tools/`.

## ✦ Working on this repo

Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Agent-assisted work follows Matt Pocock's skills, in order: `/grill-with-docs` → `/to-spec` → `/to-tickets` → `/implement` → `/code-review` → `/retro`. See [`CLAUDE.md`](CLAUDE.md) and [`docs/agents/`](docs/agents/) for the issue tracker and domain-doc setup.

## ✦ License

[GPL-2.0-or-later](LICENSE). Plugin by [Andrew Mayes](https://www.andrewmayes.com/).
