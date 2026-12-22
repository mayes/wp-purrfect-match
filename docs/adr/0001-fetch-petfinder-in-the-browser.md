# Fetch Petfinder listings in the visitor's browser

_Status: backfilled (recorded 2026-12-03 from code and history; in place since 1.0)._

Pets come from the GraphQL endpoint behind Petfinder's public pet-scroller widget, called from the visitor's browser, not from Petfinder's official API through PHP. The official API needs each site to register for a key. The public endpoint needs none, but Akamai bot protection rejects server-side requests to it while letting browsers through. So all listing data, paging, and **Filters** live in client-side JavaScript, and PHP never talks to Petfinder.

## Consequences

- Anything that needs listing data on the site (the **Shared cache**, the Schema.org pet list) has to come from a browser (see ADR 0002).
- The plugin depends on an undocumented endpoint and query shape; see ADR 0003 for how changes to it are made.
