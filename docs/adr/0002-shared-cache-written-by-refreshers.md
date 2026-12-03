# The Shared cache is written by Refreshers' browsers

_Status: backfilled (recorded 2026-12-03 from code and history; added in 1.3.0, write access narrowed to page editors in 1.5.0)._

Because PHP can't reach Petfinder (ADR 0001), the site can't fill its own cache on a schedule. Instead, when a **Refresher** (a logged-in user who can edit pages) views a **Widget**, their browser loads **Pets** live and POSTs them to the plugin's REST route; everyone else only reads that copy. Write access is limited to Refreshers with a REST nonce, because anything stored is served to all visitors.

## Consequences

- The **Shared cache** only refreshes when a Refresher views a page with the **Widget**; between visits it serves the last copy until it expires (default 120 minutes).
- Results that aren't what the cache key promises (a **Newest sort** that fell back, or an **Organization** whose lookup failed) are shown but never written.
- Stored values are plain text and escaped only when rendered (ADR 0004).
- While the site owner has the Shared cache setting off, the endpoint neither stores nor serves anything (since the backfill, ticket 02).
