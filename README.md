# Purrfect Match

A WordPress plugin for shelters and rescues that shows their adoptable Petfinder pets in a filterable grid, with no API key and no cron.

<p>
  <img src="https://img.shields.io/badge/version-1.8.3-e93396" alt="Version 1.8.3">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License GPL-2.0-or-later">
  <img src="https://img.shields.io/badge/WordPress-5.6%2B-21759b?logo=wordpress&logoColor=white" alt="WordPress 5.6+">
  <img src="https://img.shields.io/badge/PHP-7.0%2B-777bb4?logo=php&logoColor=white" alt="PHP 7.0+">
  <img src="https://img.shields.io/badge/JavaScript-ES5%2C_no_build-f7df1e?logo=javascript&logoColor=black" alt="JavaScript ES5, no build step">
  <img src="https://img.shields.io/badge/Petfinder-no%20API%20key-2ea44f" alt="No API key required">
  <img src="https://img.shields.io/badge/status-stable-brightgreen" alt="Status stable">
  <img src="https://img.shields.io/badge/PRs-welcome-brightgreen" alt="PRs welcome">
</p>

Listings load on demand in the visitor's browser and are cached on your site and in the browser.

## At a glance

<p align="center">
  <img src=".github/banner.svg" alt="Purrfect Match — Find your purr-fect match" width="100%">
</p>

| Adoption grid (desktop) | Phone | Settings screen |
| --- | --- | --- |
| ![The adoptable-pets grid with filters and four cards](preview/screenshots/public-newest-desktop.png) | ![The grid as a single column on a phone](preview/screenshots/public-newest-mobile.png) | ![Settings → Purrfect Match with the live style preview](preview/screenshots/admin-settings.png) |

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

## How it works

Purrfect Match reproduces the data layer of Petfinder's own public *pet-scroller* widget, entirely client-side:

- A Petfinder **organization display ID** (e.g. `FL1629`) is resolved to a UUID with the `GetOrganization` GraphQL query; configured UUIDs are used directly.
- The `SearchAnimal` query returns that organization's animals: name, photo, breed, size, age, location, optional description and a detail-page link.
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

### Features

| | |
| --- | --- |
| 🐾 **Live Petfinder listings** | Real adoptable pets with photos, names, breed, size, age and location. |
| 🔎 **Instant filtering** | Filter by breed, size and age in the browser, with removable chips. |
| 📖 **Pet stories (flip card)** | Flip a card to read the pet's description: an accessible disclosure with keyboard focus handling and Escape to close; auto-detected with safe fallback. |
| 🎚️ **Card display toggles** | Show or hide location, story, breed and the age/size badge per site. |
| 💌 **Apply to adopt** | Optional button linking each pet to your application form, prefilled with its name and ID. |
| 📄 **Load more** | Shows a batch of pets at a time (`per_page`), with a "Load more pets" button for the rest. |
| 🎨 **Fully brandable** | Your accent color, your copy, 2–4 column layouts. |
| 📱 **Responsive** | Mobile-first grid from phone to desktop. |
| ⚡ **Fast and respectful** | A shared site cache (on by default) and a short browser cache cut repeat Petfinder calls; no plugin analytics. |
| 🔎 **SEO and AI ready** | Emits Schema.org JSON-LD (AnimalShelter + pet ItemList). |
| ♿ **Accessible** | Labelled controls, `aria-live` updates, managed keyboard focus, theme-proof contrast, RTL-aware controls and reduced-motion support. |
| 🧰 **Admin tools** | A settings screen with a live style preview and built-in Help, plus a Petfinder Explorer for checking what data is available. |

### Caching

| Layer | Where | Lifetime | Who writes it |
| ----- | ----- | -------- | ------------- |
| Visitor cache | The visitor's browser (`localStorage`) | 10 minutes | Each visitor's own browser |
| Shared cache (on by default) | Your site, via the REST route `purrfect-match/v1/pets` | **Cache lifetime** setting (default 120 minutes) | Logged-in users who can edit pages, when they view a page with the widget |

Visitors only ever read the shared cache. When it's empty or expired, their browser loads listings from Petfinder directly. Results that aren't what was asked for are shown but not cached: a `newest` request that fell back to the default order, or a multi-organization list missing one whose lookup failed.

Because of caching, a newly published pet can take up to the cache lifetime to appear; this also applies to `sort="newest"`. Lower **Cache lifetime**, or turn the shared cache off, if freshness matters more than speed.

### Uninstall

Deleting the plugin from **Plugins** removes its saved settings and shared-cache data on every site (multisite included). Visitor-cache entries in browsers expire on their own.

### Privacy and external services

Purrfect Match does not add form, account or tracking data to Petfinder requests and includes no plugin analytics. To show pets, listing data and photos may load **in the visitor's browser** from Petfinder's public widget data source (`psl.petfinder.com/graphql`) and photo CDN. Those services receive ordinary connection metadata such as IP address, user agent and request headers. The shared cache stores only public listing data (names, breeds, photos, stories, links) on your own site. See the [readme](readme.txt) "External services" section for details.

> [!NOTE]
> Purrfect Match is **not affiliated with, endorsed by, or sponsored by Petfinder**. "Petfinder" is a trademark of its respective owner. Your use of Petfinder data is subject to Petfinder's terms and policies.

## Tech stack

| Layer | Tech |
| --- | --- |
| Platform | WordPress 5.6+, PHP 7.0+ |
| Server side | PHP classes in `includes/`: settings, shortcode and assets, optional REST cache |
| Front end | Dependency-free ES5 JavaScript and hand-written CSS (`.pm-` namespace), no build step |
| Data source | Petfinder's public widget GraphQL endpoint and photo CDN |
| Tooling | Node 18+ and PHP verifiers in `tools/`, PowerShell gates, `git archive` release build |

## Getting started

**Requirements:** WordPress 5.6+ and PHP 7.0+. Visitors need JavaScript enabled to see listings (without it, the widget shows a short message and your fallback links).

1. Copy this folder into `wp-content/plugins/purrfect-match/`, or build a ZIP (see [Building a release ZIP](#building-a-release-zip)) and upload it via **Plugins → Add New → Upload**.
2. Activate **Purrfect Match**.
3. Open **Settings → Purrfect Match** and set your Petfinder **organization ID** (required, e.g. `FL1629`), plus any branding and copy you like.
4. Drop the shortcode on any page or post:

```text
[purrfect_match]
```

A complete real-world configuration is in [`examples/cjpaws.md`](examples/cjpaws.md).

### Shortcode

With per-instance overrides:

```text
[purrfect_match organization="FL1629" type="cat" status="adoptable"
                limit="24" columns="3" brand="#e93396" hide_breed="false"
                title="Find your purr-fect match"]
```

For a compact four-card teaser ordered by Petfinder publication time:

```text
[purrfect_match limit="4" per_page="4" columns="4" sort="newest"]
```

| Attribute      | Default                      | Description                                              |
| -------------- | ---------------------------- | ------------------------------------------------------- |
| `organization` | *(none — required)*          | Petfinder display ID(s) or UUID(s), comma-separated.    |
| `type`         | `cat`                        | `cat`, `dog`, `rabbit`, `small-furry`, `bird`, `horse`, `barnyard`, `scales-fins-other`. |
| `status`       | `adoptable`                  | `adoptable`, `adopted`, `found`.                        |
| `sort`         | `default`                    | `default` preserves the established order; `newest` requests recently published pets first. |
| `limit`        | `0`                          | Max pets to load (`0` = all; up to 1000).               |
| `per_page`     | `24`                         | Pets revealed in each visible batch (`0` = show all).   |
| `columns`      | `3`                          | Desktop columns (2–4).                                  |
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

Attribute values for `type`, `status` and `sort` are case-insensitive; an unrecognized value falls back to the saved setting (or `default` for `sort`).

### Settings and admin tools

- **Settings → Purrfect Match** holds every option, grouped into Listing, Appearance & copy, Fallback links, Performance and Advanced. A live style preview shows your brand color, heading and button text color as you type. Card toggles cover **Show pet stories** (flip to read), **Show location**, **Show age & size badge** and **Show plugin credit**; **SEO structured data** and the **Shared cache** live under Performance.
- **Help** (top-right tab on the settings screen) has a quick start, every shortcode attribute, a settings reference and troubleshooting tips.
- **Tools → Petfinder Explorer** runs live GraphQL queries from your browser so you can see which fields Petfinder returns for your organization.
- Until an organization ID is saved, administrators see a setup notice in wp-admin.

Advanced settings (`api_base`, `s3_url`, `petfinder_url`) match the public Petfinder widget and rarely need changing.

### Development

This is a standard WordPress plugin with **no build step**: edit the PHP, CSS and JS directly. See [CONTRIBUTING.md](CONTRIBUTING.md) for conventions and the release checklist, and [tools/README.md](tools/README.md) for the verification scripts (PHP 7.0+ and Node 18+):

```bash
node tools/verify-newest-sort.mjs          # front-end runtime contracts
php tools/verify-shortcode-sort.php        # shortcode handling
php tools/verify-shortcode-sort.php --docs # version numbers agree
php tools/verify-brand-contrast.php        # brand-color contrast + preview parity
```

`preview/` holds static design-review pages: run `php -S 127.0.0.1:8765` from the repo root, then open `/preview/public.php?state=ready`; states are `ready`, `loading`, `empty`, `error` and `story`.

### Building a release ZIP

```bash
bash bin/build.sh
```

Produces `dist/purrfect-match.zip` from the committed `HEAD`, containing only the files that ship. Developer tools, examples and docs are left out through the `export-ignore` rules in `.gitattributes`. The script refuses to build with uncommitted changes or when the readme, header and constant versions disagree.

## Project structure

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
examples/cjpaws.md                 A complete real-world configuration.
GATES.md                           Quality-gate audit record for 1.8.0.
CLAUDE.md, docs/agents/, .agents/  Agent workflow and skills setup.
```

## CI and deploy

There are no GitHub Actions workflows in this repo. Checks run locally with the verifiers above (the Windows `tools/*.ps1` gates wrap the same checks plus design-pattern assertions), and releases are built with `bash bin/build.sh` and uploaded as a plugin ZIP.

## Status

Stable at version 1.8.3. `GATES.md` records the quality gates for the 1.8.0 release; later releases are checked with the cross-platform verifiers in `tools/`.

## Working on this repo

Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Agent-assisted work follows Matt Pocock's skills in order: grill-with-docs → to-spec → to-tickets → implement → code-review → retro. See [`CLAUDE.md`](CLAUDE.md) and [`docs/agents/`](docs/agents/) for the issue tracker and domain-doc setup.

## License

[GPL-2.0-or-later](LICENSE). Plugin by [Andrew Mayes](https://www.andrewmayes.com/).
