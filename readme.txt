=== Purrfect Match ===
Contributors: andrewmayes
Tags: petfinder, adoption, pets, animal shelter, rescue
Requires at least: 5.6
Tested up to: 6.8
Requires PHP: 7.0
Stable tag: 1.10.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your shelter's adoptable Petfinder pets in a beautiful, filterable grid. No API key required.

== Description ==

Purrfect Match displays your organization's adoptable animals from Petfinder
in a clean, branded, filterable grid — "Find your purr-fect match."

It loads listings **live in the visitor's browser** using the same public
data source as Petfinder's own pet-scroller widget, so with Petfinder there is
**no API key to request and nothing to configure on a server**. Just enter your Petfinder
organization ID and drop in the shortcode.

**Features**

* Responsive grid of adoptable pets with photos, names, breed, size, age, and location.
* Instant client-side filtering by breed, size, and age, with removable filter chips.
* Shuffle and Reset controls, result count, loading skeletons, and a "Load more" button.
* Optional "Apply to adopt" button linking each pet to your adoption form, prefilled with its name and ID.
* Fully brandable accent color and copy; 2–4 column layouts.
* Accessible: labelled controls, `aria-live` updates, managed keyboard focus, RTL-aware controls, and reduced-motion support.
* With Petfinder, no API key or cron; listings load on demand and are cached on your site (on by default) and briefly in the browser.
* SEO-friendly: emits Schema.org structured data (AnimalShelter + a pet ItemList).
* Card display toggles (location, story, breed, badge) and a flip-to-read pet story.
* Settings screen with a live style preview and built-in Help, plus a Petfinder Explorer tool (Tools → Petfinder Explorer).

**Pawlytics as the Listing source (optional)**

If your rescue keeps its records in Pawlytics, choose Pawlytics as the Listing
source and add your Pawlytics API key. Your site's server then copies only the
public details of your adoptable and in-foster pets into its own Pet pages and
keeps them current; visitors' browsers never contact Pawlytics for listings.
You get a page per pet (photos, story, details, Apply, structured data), Sex
and Good with filters and real ages, an Adopted gallery of Success stories,
a Featured pets strip, your organization's details, and live figures such as
"adopted this year". Petfinder stays the default and is unchanged.

== Installation ==

1. Upload the `purrfect-match` folder to `/wp-content/plugins/`, or install the ZIP via Plugins → Add New → Upload.
2. Activate **Purrfect Match** through the Plugins screen.
3. Go to **Settings → Purrfect Match** and enter your Petfinder organization ID (for example, `XY1234`).
4. Add the shortcode `[purrfect_match]` to any page or post.

== Usage ==

Basic (uses your saved settings):

`[purrfect_match]`

Override settings per shortcode:

`[purrfect_match organization="XY1234" type="cat" status="adoptable" limit="24" columns="3" title="Find your purr-fect match" brand="#e93396" hide_breed="false"]`

Compact four-card teaser ordered by Petfinder publication time:

`[purrfect_match limit="4" per_page="4" columns="4" sort="newest"]`

**Shortcode attributes**

* `organization` — Petfinder display ID(s) or UUID(s), comma-separated.
* `type` — cat, dog, rabbit, small-furry, bird, horse, barnyard, scales-fins-other; with Pawlytics, also any.
* `status` — adoptable, adopted, found.
* `sort` — `default` preserves the established order; `newest` puts the most recently published pets first (with Pawlytics, the most recently taken in). Invalid values use `default`.
* `limit` — maximum pets to load (`0` = all; up to 1000).
* `per_page` — pets revealed in each visible batch (`0` = show all; up to 100).
* `columns` — desktop columns (2–4).
* `hide_breed` — true/false; hides the breed name and the breed filter.
* `adoption_form_url` — link each pet to your application form (adds an "Apply to adopt" button, prefilled with the pet's name and ID).
* `title`, `eyebrow`, `subtitle` — heading copy.
* `brand` — accent color as a hex value (e.g. `#e93396`).
* `org_name`, `org_website` — shown in the banner.
* `show_credit` — true/false; shows the small plugin credit in the footer.
* `adoptapet_url`, `petfinder_member_url` — fallback links shown if the live listings can't load.
* `api_base`, `s3_url`, `petfinder_url` — advanced endpoint overrides; these match Petfinder's public widget and rarely need changing.

Values for `type`, `status`, and `sort` are case-insensitive.

**With Pawlytics as the Listing source**

1. Ask Pawlytics to turn on API access for your organization and create a key.
2. In **Settings → Purrfect Match → Listing**, choose **Pawlytics**, paste the
   key (or define `PURRFECT_MATCH_PAWLYTICS_KEY` in `wp-config.php`), save, and
   press **Test connection**, then **Sync now**.
3. Pets sync every 15 minutes through Pawlytics' change feed, with a full read
   daily. Each gets a Pet page under the **Pet page address** (default `pets`).
4. With the Built-in Adoption form, choose your main list's page under
   **Applications → Listing page**. **Apply to adopt** on a Pet page then opens
   the form there with that pet picked. The list must include that kind of pet.

Extra shortcodes and attributes (Pawlytics only):

* `[purrfect_match featured="newest"]` — a strip of pets: `newest`, `longest`
  (waiting longest), `foster` (needing a foster) or `staff` (ticked **Feature
  this Pet** on the pet's screen); `limit` sets how many (default 4, at most 12).
* `[purrfect_match_adopted]` — the Adopted gallery of Success stories (`limit`,
  `title`, `fallback`); `show="memorial"` lists only memorials staff publish.
  It fills as pets are adopted. To start it off, press **Add recent adoptions**,
  by Sync now: it publishes a page for each pet adopted in the last 90 days.
* `[purrfect_match_org]` — your organization's details from Pawlytics (`show`
  picks fields: logo, name, about, mission, phone, email, website, address;
  `fallback`).
* `[purrfect_match_stat show="adopted" year="2026"]` — one figure: `adopted`,
  `taken_in` (with `year` or `since="2025-01-01"`), `available`,
  `needing_foster` or `fee` (add `cents="1"` if Pawlytics gives fees in cents);
  `round="100"` shows "500+"; `fallback` text shows whenever a figure isn't
  available, never 0.

Staff tools: a **Needs a decision** list on the Pets screen for pets that left
Pawlytics in a way the plugin can't classify (they are unpublished until you
decide), a **Success story** box on each pet, and a flag on open applications
that name a pet no longer available. Pets that died in care are unpublished
quietly; a memorial is only ever published by you.

**Foster applications**

With Applications on, **Settings → Purrfect Match → Applications** has a Foster
form with its own mode (Off, Link to a hosted form, Built-in), hosted form URL,
prefill field, paused message, question wording and email recipients. A Foster
application names one pet or none (a general offer to foster). Staff review it
in the same Applications list, filtered by type, with the same statuses, notes,
emails, CSV export, retention and privacy tools as adoption applications.

* `[purrfect_match_form type="foster"]` — the Foster form on its own, without
  a grid (Off: the paused message; Link: a button to your hosted form).
  `type="adoption"` shows the Adoption form for the visitor's Shortlist.
* `[purrfect_match needs_foster="1"]` (Pawlytics only) — the Foster listing:
  only the pets that need a foster, each with **Apply to foster**, which names
  that pet. With none, it offers a general **Offer to foster** (when the Foster
  form is Built-in or Link). It never offers
  the Shortlist or Apply to adopt. The `[purrfect_match_stat
  show="needing_foster"]` figure counts every species; the listing follows the
  Animal type.

Settings also include toggles for **Show pet stories** (flip to read), **Show location**, **Show age & size badge**, and **Show plugin credit**, plus **SEO structured data**, **Shared cache**, and **Cache lifetime** under Performance.

Cached results may lag behind Petfinder by the configured cache lifetime,
including when `sort="newest"` is used. The newest ordering is applied before
`limit`, so the teaser receives the first four pets from the available result.

== Frequently Asked Questions ==

= Do I need a Petfinder API key? =

No. Listings load in the visitor's browser from Petfinder's public widget
endpoint, exactly like Petfinder's own embeddable pet-scroller. There is no
key to request and no server-side request to Petfinder. (Pawlytics, if you
choose it as the Listing source, does need its own API key.)

= Where do I find my organization ID? =

It's the short code in your Petfinder shelter URL (for example, `XY1234`).
You can also paste your organization UUID if you have it.

= Can I show dogs instead of cats? =

Yes — set the **Animal type** in Settings, or use `type="dog"` on the shortcode.

= Can I put more than one grid on a page? =

Yes. Each `[purrfect_match]` shortcode renders an independent widget.

= A pet I just added on Petfinder isn't showing. Why? =

Listings are cached: in the visitor's browser for 10 minutes, and in the shared
site cache for the **Cache lifetime** setting (120 minutes by default). New pets
appear once those expire. Lower the cache lifetime, or turn the shared cache
off, if you need faster updates.

= How is the shared cache refreshed? =

When a logged-in user who can edit pages views a page with the widget, their
browser loads fresh listings from Petfinder and saves a copy on your site.
Visitors only read that copy; they can't write to it.

= What happens if Petfinder is unavailable? =

The widget shows a friendly message with a Try again button. If you set the
Adopt-a-Pet and Petfinder links under **Fallback links**, they appear there too
(and in the no-JavaScript message).

= Can I check what data Petfinder has for my organization? =

Yes. **Tools → Petfinder Explorer** runs live queries from your browser and can
probe for optional fields such as descriptions.

= I'm moving my site. Do applications move with it? =

Not with **Tools → Export**: that file can be downloaded without the "review
applications" permission, so applications are left out of it on purpose. A full
database copy (most migration plugins and hosts) does include them, and
**Applications → Export these as CSV** gives you a copy to keep.

= People say they can't apply because of "several applications from your connection". =

The built-in form takes 10 applications an hour from one address. Behind
Cloudflare or another proxy, every visitor can look like one address. Choose your
proxy under **Applications → Site is behind a proxy**. Leave it on "No proxy" if
you don't use one, as visitors could otherwise fake an address.

= I deleted a pet and want it back. =

With Pawlytics, a pet you delete for good stays off your site even while
Pawlytics lists it. **Bring back** under **Settings → Purrfect Match → Listing**
returns every deleted pet that is still listed. To hide a pet for a while, set its
page to Draft instead.

= What does uninstalling remove? =

Deleting the plugin removes its settings and shared-cache data on every site,
including multisite networks. It also deletes every stored application and
the "review applications" capability, so export any applications you need to
keep first (**Applications → Export these as CSV**, or Tools → Export Personal
Data for one applicant). With Pawlytics it
also deletes every Pet page (with its Success story), the saved key and all
sync state; your records in Pawlytics are untouched.

== Privacy ==

This plugin does not add form, account, or tracking data to Petfinder requests,
and it includes no plugin analytics. When listing data or photos load directly
in a visitor's browser, Petfinder and its photo CDN receive ordinary connection
metadata such as the visitor's IP address, user agent, and request headers.

Applications are off by default. With them on, a visitor's selected pets (the
Shortlist) are kept in their own browser and hold only public pet details
(name, photo link, breed, age), never anything about the visitor. In Built-in
mode, a submitted application is stored on your site as a private Application.
It holds the visitor's answers (name, email, phone, city, home, household and
daily-routine details, and optionally their vet clinic) and the pets they
chose. It is never sent to Petfinder or any other service. Staff are emailed
the applicant's name, email address (as the reply address) and chosen pets, with
a link to review it; the other answers stay on your site. The applicant gets a
confirmation email, at most three a day to one address. To limit spam and
repeats, the plugin counts submissions per connection for an hour and
confirmations per address for a day, and remembers for a day that a form was
sent. These are one-way hashes, never the IP address, email or answers. A Foster application holds the
same contact details, home and household answers, the kinds of foster the
visitor can take, how long, whether they can bring a foster to vet visits, their
experience, and the one pet it names, if any. Approved, declined
and withdrawn applications of every type are deleted automatically after a set
number of days (180 by default). Applications are included in WordPress's personal-data export
and erase tools (by applicant email), and suggested privacy-policy wording is
added to Settings → Privacy. Staff with the review capability can download an
application, or a filtered list, as a CSV file; treat downloaded files as
personal data.

With Pawlytics as the Listing source, your site's server (never a visitor's
browser) reads your records with your key and keeps only public pet details:
Pawlytics' ids for the pet, name, story, species, breed and mixed-breed flag,
sex, estimated birth date, photo links, good-with flags, house-training, a
YouTube link, fee, status, needs-foster, and the dates (only) of intake and
adoption events. It also keeps your organization's public details (name,
about, mission, phone, email, website, address and logo). Foster carers',
adopters' and surrenderers' details, medical and behaviour notes, documents,
microchip and licence numbers are never copied. Site numbers are stored as
counts only.
Visitors' browsers load pet photos from Pawlytics' image host, which receives
ordinary connection metadata. Suggested privacy-policy wording is added.

== External services ==

To show your adoptable pets, this plugin loads listing data and photos **in the
visitor's browser** from Petfinder's public widget data source:

* Petfinder GraphQL endpoint — `psl.petfinder.com/graphql` — queried with your
  organization ID and chosen filters (animal type, status). The plugin does not
  append form, account, or tracking data to these requests.
* Petfinder photo CDN — pet images load directly from Petfinder's image host,
  which receives the ordinary connection metadata described above.

With the **Shared cache** setting (on by default), a logged-in editor/admin's
browser refreshes a copy of the public listing data stored on your own site,
which visitors then read instead of each calling Petfinder. It contains no
visitor data and can be turned off under Performance.

With **Applications** in Built-in mode, application emails to staff and the
applicant are sent by your site's own mailer (WordPress's `wp_mail`, or
whatever mail plugin you use). The plugin itself contacts no email service.

With an **Adoption form URL** set, "Apply to adopt" opens your hosted form (for
example Airtable or Google Forms) with the pet's name and ID in the link
(`pet`, `pet_id`). With Applications in Link mode and a prefill field set, Apply
also writes the selected pets' names and IDs into that field. A Foster form in
Link mode does the same with your Foster form URL and its prefill field, naming
the one pet (or none). These are public
pet details, never anything about the visitor; your form provider receives
them when the visitor opens the form.

With **Pawlytics** as the Listing source (off by default), your **site's
server** calls Pawlytics' API at `api.pawlytics.com/rest`, sending only your
API key (in an Authorization header) and the query that request needs (a pet
status, a page size and a paging cursor, or a change-feed cursor). It calls
`/organization` (Test connection, and with each full sync), `/changes` (every
15 minutes, and at the start of each full sync), `/pets` (each full sync: Sync
now and daily; for Site numbers, daily and after Sync now; and when you press
Add recent adoptions) and
`/pets/{id}` (for pets that changed or left the listing). No visitor data is
sent. Pet photos load in visitors' browsers from the image links Pawlytics
provides. Use of Pawlytics is subject to your agreement with Pawlytics (see
pawlytics.com).

This plugin is **not affiliated with, endorsed by, or sponsored by Petfinder**.
"Petfinder" is a trademark of its respective owner. Your use of Petfinder data is
subject to Petfinder's terms and policies:

* Terms of Service — https://www.petfinder.com/terms-of-service/
* Privacy Policy — https://www.petfinder.com/privacy-policy/

== Changelog ==

= 1.10.0 =
* Improvement: on phones, the filters fold behind a **Filters** button that says how many are in use, so the first pet shows higher up.
* Improvement: a shorter settings page. Application settings show only while Applications is on, and the question wording boxes are folded away. Your saved settings are kept.
* New with Pawlytics: **Add recent adoptions**, by Sync now, publishes a page for each pet adopted in the last 90 days, so the Adopted gallery doesn't start empty. Nothing is published unless you press it.
* Improvement: with Pawlytics, lists of many pets load faster. The list shows the first 600 characters of a long story, and the pet's page has all of it.
* Fix: with Pawlytics, **Animal type** groups such as small and furry now match your pets, and the settings say when the type you chose hides every pet.
* Fix: with Pawlytics, figures count past 5,000 adoptions and agree with your lists after each sync. The settings say when they can't be refreshed.
* Fix: with Pawlytics, a pet's description can no longer run WordPress shortcodes.
* Fix: with Pawlytics, a password on a pet's page now hides its details everywhere, not only the story.
* Fix: a canceled application form no longer reopens after another form over it is closed.
* Fix: the needs-foster form shows its messages in your site's language.
* Fix: WordPress 6.7 and later no longer log a notice about translations loading too early.
* Clear your page cache after updating, so visitors get the new layout.

= 1.9.3 =
* Fix: the Back button now closes an application form opened from a pet, instead of leaving the page. The answers are still there if the visitor opens it again.
* Fix: the browser asks before a page with unsent answers is closed, reloaded or left, unless the visitor pressed Cancel. Safari on iPhone doesn't show this question. Answers are never saved in the browser.
* Fix: Cancel and Back return the visitor to where they were in the list.
* Fix: an application can't be changed while it is being sent, and Cancel stops it from being sent again.
* Fix: on a page with both an adoption list and a needs-foster list, opening one form no longer closes the other.
* Fix: with Pawlytics, a shared link to a pet's page now carries the pet's first photo. Turn off **SEO structured data** if an SEO plugin already handles this.

= 1.9.2 =
* Important for Pawlytics sites: **Maximum pets to load** now takes effect. Set it to 0 to show every pet.
* Fix: "Load more" no longer disappears after closing an application form that opened before the pets had loaded.
* Fix: an application form left open too long now sends itself again after a few seconds, instead of needing several tries.
* Fix: keyboard focus stays in place after Clear and while an application is being sent.
* Fix: with Pawlytics, `limit` and `sort="newest"` now work on the main list.
* Fix: with Pawlytics, the default subtitle no longer mentions a size filter, the footer has no stray dot, and the API key box matches the other settings.
* Improvement: an application form on its own page says which form it is.

= 1.9.1 =
* Improvement: with Applications on, the pets a visitor picks and the Apply button stay at the bottom of the screen while they browse, instead of scrolling out of view. In themes that don't allow it, they show above the pets as before.
* Clear your page cache after updating, so visitors get the new layout.

= 1.9.0 =
* Important: if your site has its own CSS for this plugin, a rule like `.pm-title { … }` now needs the wrapper in front: `.pm-wrap .pm-title { … }`.
* Important: with Applications or Pawlytics in use, deleting the plugin also deletes every stored application and Pet page. Export the applications you need first.
* New: Applications (off by default). Visitors select several pets and apply in a built-in step-by-step form, or in your own hosted form. Staff review applications in wp-admin with statuses, private notes, emails and CSV export.
* New: foster applications, with their own questions, recipients and mode, and `[purrfect_match_form type="foster"]` for a form on its own page.
* New: an "Adoption pending" badge on pets with an approved application, and a way to pause applications with your own message.
* New: Pawlytics as an optional Listing source. Each pet gets a page on your site, with Sex and Good with filters, real ages and photo galleries.
* New with Pawlytics: a Featured strip, a needs-foster list, the Adopted gallery with Success stories, your organization's details and live figures such as "adopted this year".
* New: personal-data export and erase, automatic deletion of closed applications, and suggested privacy-policy wording.
* Fix: themes can no longer restyle the widget's headings, buttons and text by accident, or shrink its text on sites with a small root font size.
* Fix: listings that never answer now give up after 20 seconds and show your fallback links, instead of loading forever.
* Fix: with the Shared cache setting off, its endpoint no longer stores or serves pets.
* Dev: automated checks now run on every pull request, with new verifiers for the stylesheet, settings, shared cache, applications, Pawlytics and release ZIP.

= 1.8.3 =
* Fix: the settings screen preview and the Petfinder Explorer now pick the same readable text color on your brand color as the live widget (one shared calculation instead of three).
* Dev: the brand-contrast verifier checks the settings preview against the widget for 4,096 colors.

= 1.8.2 =
* Fix: if one of several organizations can't be looked up (a network hiccup), the partial list is shown but no longer cached for everyone under the full set's key.
* Fix: names and stories served from the shared cache are stored as plain text, so "<3" or "a < b" no longer show up as "&lt;3" or go missing; story paragraph breaks are kept.
* Fix: opening a pet story moves keyboard focus to its close button again (1.8.1's crossfade left the button hidden for that instant, so focus fell to the page).
* Fix: keyboard focus stays in the widget after Reset, Clear filters, Try again, and the final Load more.
* Fix: the redundant photo link is out of the tab order, the pet-name link announces that it opens a new tab, and pet names are now level-4 headings under the results heading.
* Fix: widget buttons and headings keep their colors when a theme styles `button:hover`/`:focus` or headings.
* Fix: an adoption form URL with a `#fragment` now receives the pet name and ID.
* Fix: `type` and `status` shortcode values are matched case-insensitively, like `sort`.
* Fix: the Explorer re-enables its buttons after a non-JSON org lookup.
* Improvement: large organizations load later pages four at a time with one retry on network errors, instead of all at once.
* Improvement: expired and old-format visitor-cache entries are removed from browser storage.
* Improvement: a no-JavaScript message (with your fallback links) and RTL-aware filter selects.
* Improvement: default heading copy and the "Mix" breed suffix are translatable; the settings Help lists every shortcode attribute.
* Dev: build script refuses untracked files and mismatched versions; PowerShell gates find `php`/`node`/`git` on any machine; dead CSS removed.

= 1.8.1 =
* Fix: the default (non-newest) request is back to the exact production-proven Petfinder query; only `sort="newest"` uses the newer sort variable, and it still falls back safely.
* Fix: if a newest-first request fails and falls back to the default order, that list is no longer cached as "newest" (locally or in the shared cache), so the next view retries the requested order.
* Fix: pets that shift across a page boundary while results load are no longer shown twice.
* Fix: the story panel crossfades again when opening and closing (restores the 1.6.4 behavior lost in the 1.7.0 redesign); a repeated "Read story" key press can no longer close it.
* Fix: a single filtered result no longer stretches across the whole row.
* Fix: the widget no longer collapses to zero width inside block-editor rows and other shrink-to-fit layouts.
* Fix: the "View profile" link keeps its underline, theme link colours no longer recolour pet names and fallback links, and the footer text meets WCAG AA contrast.
* Accessibility: focus rings are visible on the photo link and the story text; the photo zoom no longer sticks on touch devices.
* Admin: the settings-saved notice no longer appears twice; translator notes added for runtime placeholders; preview fallbacks are translatable; the Explorer reports non-JSON responses clearly.
* Hardening: the AnimalShelter JSON-LD name is sanitized and tag-escaped.

= 1.8.0 =
* New: shortcode instances can use `sort="newest"` to request recently published pets first, including compact homepage teasers.
* Compatibility: absent, `default`, and invalid sort values preserve the established Petfinder ordering.
* Reliability: newest-sort or publication-metadata failures fall back to the proven query instead of failing the widget.
* Cache: default and newest modes use separate visitor and shared-cache keys.

= 1.7.1 =
* Improved: host themes can no longer replace the widget's typography, tracking, or adoption-button text colors.
* Improved: filters stay balanced at medium embed widths, including an even two-column layout when Breed is hidden, while phones retain a compact single-column deck.
* Improved: organization links are omitted when they only point back to the same site's homepage.
* Fix: adoption-button hover styling no longer reduces the contrast of its label.

= 1.7.0 =
* New: a calmer, editorial front-end design with a dedicated filter deck, container-aware card layout, consistent 4:3 images, aligned actions, and a responsive two-to-four-column grid.
* New: contrast-safe brand buttons automatically choose a readable foreground color, including in the live settings preview.
* Improved: semantic pet articles and headings, one concise results announcement, labelled story disclosures, stronger focus indicators, explicit Load more behavior, and fewer duplicate profile links.
* Improved: all browser-rendered public-widget copy is translatable through WordPress.
* Improved: settings now include section navigation, connection status, accessible toggles and color controls, a sticky save action, and a live style preview. The Petfinder Explorer has a focused workbench layout and accessible request status.
* Refactor: delegated widget actions, reusable state rendering, versioned payload caches, multisite-safe option caching, stricter shortcode validation, and saved-endpoint propagation to Explorer.
* Fix: failed organization lookups are no longer cached permanently, and bio-enabled widgets no longer reuse story-less cached payloads.
* Fix: the public stylesheet is detected and loaded early on shortcode pages, with a late-render fallback for dynamic widgets and builders.

= 1.6.4 =
* Fix: opening a story now crossfades (the card no longer flashes white while the panel fades in).
* Fix: keyboard/screen-reader focus is kept in place — opening a story focuses its Close button, closing returns focus to “Read story”, and Escape closes the panel.
* Fix: during the story’s closing fade, clicks no longer pass through the still-visible panel to the links underneath.
* Fix: the card hover “lift” works again (the entrance animation was permanently overriding it).
* Fix: the keyboard focus ring is no longer replaced by the hover shadow when the pointer rests on a focused card.

= 1.6.3 =
* Fix: reworked the pet-story “flip” to a reliable opaque panel that fades in over the card (instead of a CSS 3D flip). Fixes themes where the front could show through, card height jumps, cramped/clipped long stories, and spacing issues. Theme-independent and respects reduced motion.

= 1.6.2 =
* Fix: the per-visitor cache is no longer stamped with the shared cache's older write time, which could make it expire instantly and re-request on every page view — it now uses local time for a full client-side lifetime.
* Fix: hardened the URL scheme allow-list against control-character scheme bypasses (e.g. an embedded tab in javascript:) and protocol-relative URLs.
* Fix: the pet-bio length cap now measures characters consistently (it previously mixed bytes and characters).
* Fix: the small-phone hero-photo height now actually applies (CSS specificity).
* Minor: cache-lifetime fallback aligned to the 120-minute default.

= 1.6.1 =
* New: built-in Help & Documentation in the admin — a collapsible guide on the Settings screen plus native WordPress Help tabs (quick start, shortcode & attributes, settings reference, Petfinder Explorer, troubleshooting).
* Change: the shared cache ships enabled with a longer 120-minute (2-hour) default lifetime — faster loads and fewer calls to Petfinder out of the box.

= 1.6.0 =
* New: card display toggles — show or hide the location, pet story, breed, and the age • size badge.
* New: pet stories now flip — a "Read story" button flips the card to reveal the description on the back (keyboard-accessible, respects reduced-motion; the text stays in the page for SEO and screen readers).

= 1.5.0 =
* New: SEO / structured data — outputs Schema.org JSON-LD (your shelter as an AnimalShelter, plus a pet ItemList) so search engines and AI assistants can understand your listings. Toggle in Settings.
* New: Settings toggle to show or hide the "Plugin by …" credit in the widget footer.
* Security: the shared cache can now only be refreshed by editors/admins (not lower-trust roles); pet bios are length-capped; URL outputs pass a scheme allow-list.
* Maintenance: added a release build script and dev-file export rules, cache data is now removed on uninstall, small-screen (phone) layout polish, and an External services disclosure.

= 1.4.0 =
* New: pet stories — each card can show the pet's description/bio from Petfinder (toggle in Settings, on by default). The widget auto-detects whether the field is available and safely falls back if not.

= 1.3.1 =
* Tweak: pet cards now show “Apply to adopt” and “View details” as two buttons side by side on one row.

= 1.3.0 =
* New: optional shared server-side cache — visitors read a cached copy from your site (fewer calls to Petfinder, faster loads); refreshed by logged-in editors/admins viewing the page. Cache lifetime is configurable.
* New: Petfinder Explorer tool (Tools → Petfinder Explorer) to run live queries from your site and "Discover extra fields" the API exposes.

= 1.2.0 =
* New: optional adoption-form integration — add an "Apply to adopt" button to each pet that links to your application form with the pet's name and ID (?pet=Name&pet_id=…) so the form can prefill which animal.

= 1.1.0 =
* New: loads every matching pet (paged) so filters cover the whole set, then shows them in batches with a "Load more" button (auto-loads on scroll). New "Pets per page" setting.
* New: graceful fallback — if the live listings can't load, the widget can link to your Adopt-a-Pet and Petfinder pages instead of a dead end (new Fallback links settings).
* New: visual flair — staggered card entrance, drifting banner accents, eyebrow heartbeat, richer card hover, and a branded bouncing-paw loading indicator.
* Improved: custom-styled dropdowns; removed theme link underlines inside the widget.
* Added a small "Plugin by Andrew Mayes" credit in the footer.

= 1.0.1 =
* Fix: pet card images now stay cropped to a fixed frame so themes that force `img { height: auto }` can no longer make photos overflow and cover the card body. Cards are equal height and content is always visible.

= 1.0.0 =
* Initial release: shortcode, settings page, client-side Petfinder GraphQL data layer, and the filterable "Find your purr-fect match" grid.

== Upgrade Notice ==

= 1.10.0 =
Pets show higher up on phones, the settings page is shorter, and Pawlytics sites get safety and speed fixes. Clear your page cache after updating.

= 1.9.3 =
Visitors no longer lose a part-filled application by pressing Back, and shared pet pages (Pawlytics) carry the pet's photo.

= 1.9.2 =
Fixes "Load more" and expired application forms. Pawlytics sites: Maximum pets to load now takes effect, so set it to 0 to show every pet.

= 1.9.1 =
Picked pets and the Apply button now stay in view while visitors browse. Only affects sites with Applications on.

= 1.9.0 =
Adds optional applications, foster forms and a Pawlytics source, all off by default, and stops themes restyling the widget. If you wrote your own CSS for this plugin, put .pm-wrap in front of each rule.

= 1.8.3 =
The settings preview now shows exactly the button text color your visitors will see.

= 1.8.2 =
Fixes from a full code review: no cached partial listings, plain-text shared cache, better keyboard focus, theme-proof buttons, and gentler loading for large organizations.

= 1.8.1 =
Fixes from a full code review of 1.7–1.8: safer default Petfinder request, no mis-cached newest fallback, restored story crossfade, and several layout and accessibility fixes.

= 1.8.0 =
Adds an opt-in `sort="newest"` shortcode mode for recently published pets while preserving existing shortcode order by default.

= 1.7.1 =
Refines the live-site responsive layout and prevents host themes from reducing widget typography and button contrast.

= 1.7.0 =
Design and accessibility refresh for the public grid and admin tools, plus fixes for stylesheet timing, retryable organization lookups, and story-aware caching.

= 1.6.4 =
Polish for the story panel: crossfade open, proper keyboard focus + Escape, no click-through during the close fade, and the hover lift restored.

= 1.6.3 =
Makes the pet-story reveal reliable across themes (no more front showing through, height jumps, or clipped stories).

= 1.6.2 =
Fixes a per-visitor cache regression (re-requesting every page view), hardens URL sanitization, and corrects the small-phone photo height.

= 1.6.1 =
Adds built-in Help & Documentation (Settings panel + WordPress Help tabs).

= 1.6.0 =
Adds card display toggles (location, story, breed, badge) and a flip-to-read pet story.

= 1.5.0 =
Adds SEO structured data (Schema.org), a plugin-credit toggle, security hardening, a build script, and small-screen polish.

= 1.4.0 =
Pet cards can now show each pet's story/description (auto-detected; toggle in Settings).

= 1.3.1 =
Pet cards show Apply and View as two buttons on one row.

= 1.3.0 =
Adds an optional shared cache (fewer Petfinder calls) and a Petfinder Explorer tool.

= 1.2.0 =
Adds optional "Apply to adopt" buttons linking each pet to your adoption form.

= 1.1.0 =
Adds full pagination (Load more), a down-for-maintenance fallback to your other adoption pages, and visual polish.

= 1.0.1 =
Layout fix for themes that override image sizing; cards now render consistently.

= 1.0.0 =
Initial release.
