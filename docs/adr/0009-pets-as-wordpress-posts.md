# Pets become WordPress posts when the Listing source allows

_Status: accepted 2026-12-04._

With Pawlytics or Managed in WordPress as the **Listing source**, every **Pet** is a WordPress post of a "Pet" post type. The Pawlytics sync creates and updates these posts from the allow-listed public fields only (ADR 0008); with Managed in WordPress, staff edit the same posts directly. Posts give each Pet a server-rendered **Pet page** that the site's theme, page builder, sitemap and SEO plugins already understand, which is what makes pet SEO and share previews possible. Adopted Pets stay as **Success stories**.

## Considered Options

- **Pages generated on the fly from the cache, no posts:** lighter, but invisible to SEO plugins, page builders and the sitemap, so most of the SEO value is lost.
- **Linking to Petfinder's profile pages (today):** Petfinder, not the Organization, gets the search traffic. Still the behaviour with Petfinder as the source, where no server-side data exists (ADR 0001).

## Consequences

- The sync must be idempotent and leave staff-only post fields alone; a Pet removed from Pawlytics without an adoption is unpublished, not deleted.
- The **Widget** links Cards to Pet pages and prints plain links to them in the server-rendered HTML, so search engines find every Pet without running JavaScript.
- The release ZIP, uninstall routine and privacy tools must cover the new post type.
