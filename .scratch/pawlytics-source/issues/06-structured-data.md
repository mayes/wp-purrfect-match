# 06: Structured data on Pet pages

**What to build:** JSON-LD on Pet pages: a `WebPage` whose `about` is a `Thing` (name, description, images, `additionalType` for the species, an `identifier`), a `BreadcrumbList`, and the Organization as publisher. An adopted or gone Pet's markup goes with the page. Escaped as JSON, plain text only.

**Blocked by:** 03

**Status:** resolved (pending review)

- [x] JSON-LD validated against fixtures: required properties present, valid JSON, escaped
- [x] No markup on unpublished pages; no sensitive field in any markup

## Comments

- `Purrfect_Match_Pet_Pages::structured_data()` builds one `@graph`: a `WebPage` (url, name, description, publisher) about a `Thing` (name, description, up to ten photos, `additionalType` = species, `identifier` = Pawlytics id), and a two-step `BreadcrumbList` (home, Pet page; there is no Pets archive page). Printed in `wp_head` on published Pet pages only, while the SEO setting is on.
- Plain text: the name as stored (as on the Card), the description from a staff summary if there is one, else the Story, cut to 300 characters on one line. Every markup character is hex-escaped in the JSON.
- An adopted Pet's page is still published (a Success story) and keeps its markup; an unpublished page has none.
- `additionalType` is a URL: Wikidata's "house cat" (Q146) or "dog" (Q144); other species are left out rather than written as a bare word.
- Review fixes: no markup on password-protected pages; no empty identifier; the WebPage points to its BreadcrumbList; the publisher name is plain text; nothing prints if encoding fails.
- Known: SEO plugins may print their own WebPage for the same address (search engines merge by `@id`); an AnimalShelter without an address draws a validator warning (organization details are ticket 08).
