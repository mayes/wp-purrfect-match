# Spec: Pawlytics as the Listing source: Pet posts, Pet pages, and live site numbers

**Status:** resolved (still open: a check against a live key, see Further Notes)

Roadmap step 2 (`.scratch/roadmap.md`). Decisions: ADR 0008 (one Listing source per site; Pawlytics data copied through an allow-list), ADR 0009 (Pets become WordPress posts), ADR 0010 (the Widget is served from Pet posts). Research: `docs/research/pawlytics-api.md`. Glossary: **Listing source**, **Pet page**, **Success story**, **Adopted gallery**, **Adoption pending**, **Sync**, **Site number**, **Needs a decision**.

## Problem Statement

A rescue that keeps its records in Pawlytics still has to copy every cat into Petfinder by hand to show it on its own website, and the website can only link out to Petfinder's pages, so Petfinder gets the search traffic and the rescue's own site has no page for any cat. The facts the site prints (cats adopted, cats needing a foster, typical fee) are typed by hand and go stale. Good-with flags, real ages and full photo sets that Pawlytics already holds never reach visitors. When a cat dies in care or comes back after an adoption, nothing on the site notices.

## Solution

A site can choose Pawlytics as its **Listing source**. WordPress then reads the rescue's Pawlytics records server-side with the rescue's own API key (Pawlytics refuses browsers), copies only an explicit allow-list of public fields into **Pet** posts, and keeps them current through Pawlytics' change feed. Each Pet gets a **Pet page** on the rescue's own site with structured data for search engines; the **Widget** shows the same Cards from those posts with real ages and Good-with and Sex filters; adopted Pets become **Success stories** in an **Adopted gallery**; and **Site numbers** (adopted this year, cats needing a foster, typical fee) come from Pawlytics instead of hand-typed copy. Outcomes other than adoption are handled carefully: a Pet that died in care leaves quietly and its open Applications are flagged to staff; a Pet returned to the rescue is listed again.

## User Stories

1. As a site admin, I want to choose Pawlytics as my Listing source and paste my key, so that the site reads my own records.
2. As a site admin, I want the key stored where it can never be seen again, with a wp-config option, so that it can't leak from the page, an export or the browser.
3. As a site admin, I want a "Test connection" button that names my organization, so that I know the key works before anything is copied.
4. As a site admin, I want to leave the source on Petfinder and see no change at all, so that existing sites are safe.
5. As a site admin, I want a "Sync now" button and a "last synced" time in settings, so that I can see the site is current.
6. As a site admin, I want the sync to keep itself current through Pawlytics' change feed, so that I never touch it.
7. As a site admin, I want a Pawlytics outage to leave my site showing the last-synced Pets, so that visitors never see an error.
8. As a site admin, I want to choose the address base of Pet pages, so that they fit my site's structure.
9. As a visitor, I want each Pet to have its own page on the rescue's site, so that I can read its Story and see all its photos.
10. As a visitor, I want Pet pages to show good-with flags, sex, real age, fee and a clear Apply button, so that I can decide without leaving.
11. As a visitor, I want to filter by Good with (dogs, cats, children) and by Sex, so that I can narrow to cats that fit my home.
12. As a visitor, I want ages shown as real ages ("2 years, 3 months"), so that I know what Adult means.
13. As a visitor, I want a photo gallery on the Pet page and a good first photo on the Card, so that I see the Pet properly.
14. As a visitor sharing a Pet on social media, I want a good preview image and title, so that the link looks right.
15. As a search engine, I want every Pet page linked in plain HTML with structured data, so that Pets can be found without running JavaScript.
16. As a visitor, I want a Pet that has an approved application to say "Adoption pending", so that I know before I apply (already built in the Applications step).
17. As a visitor, I want adopted Pets to move to an Adopted gallery with their Success story, so that I can see happy endings.
18. As a visitor on a Pet page, I want a "Recently adopted" strip, so that I see the rescue's results.
19. As a rescue, I want a Pet that died in care to leave the site quietly, with no public notice, so that nothing painful or wrong is shown.
20. As a rescue, I want a memorial to be an opt-in staff choice, never automatic, so that I decide what to share.
21. As a staff member, I want open Applications for a Pet that died in care flagged to me, so that I contact those applicants myself, with care.
22. As a rescue, I want a Pet that comes back to the rescue after adoption to be listed again automatically, with its old Success story held back as a draft, so that nothing awkward stays public.
23. As a staff member, I want any Pet whose outcome the plugin can't classify to be unpublished and listed for my decision, so that nothing wrong is shown publicly.
24. As a site admin, I want a Pet removed from Pawlytics without an outcome to be unpublished, never deleted, so that I can recover from mistakes.
25. As staff, I want to edit a Pet page's text and the sync not to overwrite my edit, so that I can improve a Story on the site.
26. As a site admin, I want Site numbers (adopted since a date, needing a foster, typical fee, taken in since a date) from Pawlytics via a shortcode, so that pages stop going stale.
27. As an editor, I want a Site number to show my fallback text when Pawlytics can't supply it, so that a page never shows 0 or an error.
28. As an editor, I want an Organization details shortcode (name, about, mission, contact, address, logo), so that those facts follow Pawlytics.
29. As a visitor, I want a Featured Pets strip that picks the newest, longest-waiting or needs-foster Pets, so that every page shows current cats instead of a fixed list.
30. As a site admin, I want a switch of Listing source to be safe, so that a visitor's saved picks from the old source can't point at the wrong Pets.
31. As a developer, I want the allow-list mapper to be one pure function, so that a test can prove no sensitive field survives.
32. As a site admin, I want the plugin's uninstall, privacy tools and release ZIP to cover Pet posts and the key, so that nothing is left behind.

## Implementation Decisions

- **Source setting.** `listing_source`: `petfinder` (default) or `pawlytics`; Managed in WordPress arrives in roadmap step 6. With Petfinder every byte of output, config and request is unchanged (parity test, like the module-off test in the Applications step).
- **The key.**
  - Saved in the settings option, entered in a password field that never prints the value back (it shows the last four characters). A `PURRFECT_MATCH_PAWLYTICS_KEY` constant in wp-config overrides the option.
  - Admin-only. Never in the Widget config, the Shared cache, the REST API, the export, logs or error messages. Uninstall deletes it.
  - "Test connection" calls only `GET /rest/organization` and reports the organization's name, or a friendly reason (key rejected, rate limited, unreachable).
- **Allow-list mapper.** One pure function, `map_pet( array $record ): array`, is the only place Pawlytics fields become plugin data. It keeps: id, name, description (the **Story**), species, breed list, mixed flag, gender, estimated birth date, images (url_256/640/1080), good_with_dogs/cats/children, housetrained, youtube_video_url, adoption_fee, status, needs_foster, and (later tickets) altered, special needs, needs experienced adopter, color, siblings (ids only). It drops everything else; see `docs/research/pawlytics-api.md`. New Pawlytics fields stay out until deliberately added (ADR 0008).
- **Pet posts.** Post type `pm_pet`, public, with an archive off; Pet page address base is a setting (default `pets`); the slug is the name plus a short id suffix so two Pets named alike never collide. Upserted by Pawlytics id kept in post meta. Pet photos, flags and other allow-listed fields are post meta; the Story is `post_content`.
- **Field ownership (ADR 0009).** The sync owns the title, its own meta keys and the post status. It writes `post_content` only if staff haven't changed it since the last sync (the sync keeps a hash of what it last wrote). Staff-added fields, categories and SEO-plugin settings are never touched.
- **Sync.**
  - Take a lock (a transient) so two runs never overlap.
  - Read the change feed's starting cursor before the full read, so nothing that changes during the sync is missed.
  - Work a few pages per run, saving the cursor between runs.
  - On a 429, stop and reschedule using Retry-After.
  - A scheduled run (cron) plus a "Sync now" button; settings show "last synced" and any error. Only adoptable, in-foster and recently adopted Pets are copied in full; others are tracked by id. Pets adopted before the site used Pawlytics (the last 90 days) are added only when staff press "Add recent adoptions", because each gets a public page.
  - Pawlytics down: leave the last-synced posts as they are. Never fall back to Petfinder.
- **Widget data path (ADR 0010).** With Pawlytics as the source, the server prints the Widget's data from Pet posts in the Card shape the Shared cache already uses, plus new fields (Good-with flags, Sex, real age, gallery, Pet page link). The Widget script only gains fields. WordPress also prints plain server-rendered links to every Pet page. Cards link to Pet pages instead of Petfinder. Applications' staff screens link a Pet to its Pet page instead of a Petfinder listing.
- **Pet pages.** A `the_content` filter adds a details panel (good-with flags, sex, age, fee, gallery, Apply button, Adoption pending badge) so it works in classic and block themes without template files. Title, share image and meta description come from the post, so SEO plugins and share previews just work.
- **Structured data.** JSON-LD on Pet pages: schema.org has no Pet type, so the page is a `WebPage` whose `about` is a `Thing` with the Pet's name, description and images, `additionalType` for the species and an `identifier`; plus a `BreadcrumbList` and the Organization as publisher. An adopted or gone Pet's markup goes with the page. Validated against fixtures, never by probing live search tools.
- **Outcomes.** What Pawlytics tells us about a Pet's end of stay decides what the site does. The table below is the rule; anything not in it is treated as unknown. Event type names are confirmed with a live key before release, and the mapping is one table in code, so a wrong guess is a one-line fix.

  | What Pawlytics says | The site does |
  | --- | --- |
  | Adopted | Pet leaves the listing; its page stays as a **Success story**; it joins the **Adopted gallery** |
  | Died in care | Page unpublished quietly; no public notice; open Applications naming the Pet flagged to staff; staff may publish a memorial by choice |
  | Returned to the rescue after adoption | Listed again automatically, with its Story; it leaves the Adopted gallery; its Success story is kept as a draft; staff see the history |
  | Transferred, returned to owner, return to field, or anything unknown | Page unpublished; shown to staff on a **Needs a decision** list; nothing public is guessed |
  | Removed from Pawlytics with no outcome | Page unpublished, never deleted |

- **Site numbers.** The sync (and a daily job) recomputes totals from Pet statuses and from event `type` and `date` only, never the people in events, and saves just the numbers. A `[purrfect_match_stat]` shortcode names a figure (adopted in a year or since a date, taken in since a date, available now, needing a foster, typical fee), with rounding ("500+") and fallback text. Settings show "last updated".
- **Switching source.** The Shortlist storage key includes the Listing source, so a switch starts everyone's picks empty rather than matching old ids to new Pets. Pending badges and open Applications keep their stored Pet names.
- **Photos.** Copied to the Media Library or loaded from Pawlytics' own URLs: decided after the image-URL probe (see Further Notes).

## Testing Decisions

- Test through public seams with literal worked examples, with HTTP stood in (a `wp_remote_get` stand-in returning canned responses): **mapper** (a fixture whose sensitive fields hold sentinel strings; assert none appear in posts, meta, cache or output), **sync** (upsert, idempotence, field ownership, removal, cursor, lock, 429), **outcomes** (every row of the table, and unknown), **Widget** (fake DOM, as in `tools/verify-newest-sort.mjs`), **settings** (key handling, source switch), **structured data** (JSON-LD against fixtures), **Site numbers**.
- A new `tools/verify-pawlytics.php`, added to `checks.yml`, CLAUDE.md, CONTRIBUTING and `tools/README.md`.
- Fixtures are built from the published OpenAPI schema with invented Pets: no real names, no real responses in the repo.
- Parity: with Petfinder as the source the Widget's HTML and config are byte-identical to the release before this step.
- Every verifier is mutation-checked.

## Out of Scope

- Managed in WordPress as a Listing source (roadmap step 6).
- Foster, Rehoming and Volunteer (roadmap steps 3–5), except that Foster reuses the needs-foster data this step copies.
- Writing anything back to Pawlytics (its API is read-only); Pawlytics partners, people and documents; medical, behaviour and microchip data; foster carers' details.
- Pushing Pets to Petfinder (its API is read-only).
- Mixing two Listing sources on one site.

## Further Notes

- **Needs a live key (not blocking):** with the rescue's key, confirm the distinct `status` values, the distinct `events[].type` values, whether image URLs are public and stable, and the change feed's response shape. Probe with projections only: the records include foster carers' names, emails and phones, which must never be printed or saved. Nothing from a live response goes into the repo.
- **Two decisions for the user:** the Pet page address base (recommend `pets`, configurable), and photo handling (decide after the probe: if URLs expire they must be copied to the Media Library).
- The WCAG 2.2 AA audit follows this step, before go-live (roadmap).
