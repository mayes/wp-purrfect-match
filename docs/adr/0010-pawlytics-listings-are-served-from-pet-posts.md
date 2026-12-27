# With Pawlytics as the Listing source, the Widget is served from Pet posts

_Status: accepted 2026-12-16._

ADR 0001 has visitors' browsers fetch Petfinder directly, because Petfinder refuses server-side requests and the data needs no key. ADR 0008 says Pawlytics is the opposite: it needs a secret key and refuses browsers, so WordPress fetches it server-side. This ADR says what the Widget then reads.

A scheduled **sync** copies allow-listed public fields (ADR 0008) from Pawlytics into **Pet** posts (ADR 0009). The Widget never calls Pawlytics, and visitors never cause a Pawlytics request. WordPress prints the Widget's data from those posts in the same **Card** shape the **Shared cache** already uses, so the Widget script only gains fields; it does not learn a second data path. The Widget also prints plain server-rendered links to every Pet page, so search engines find them without running JavaScript.

With Petfinder as the Listing source nothing changes: the browser fetch, the **Visitor cache** and the **Shared cache** (ADRs 0001–0004) are untouched, and the output is byte-identical to the previous release.

## Considered Options

- **Query Pawlytics live on each page view, caching the response:** rejected; every cache miss would put a visitor's page load behind a third party's rate limit (about 120 requests a minute), and the key would be used on public requests.
- **Have browsers of logged-in staff relay Pawlytics data, as for Petfinder:** impossible; the key is server-side only and browsers are refused.
- **Keep a separate cache table or option instead of posts:** rejected in ADR 0009; posts are what SEO plugins, sitemaps and themes understand.

## Consequences

- A Pawlytics outage never breaks the site: the last-synced posts keep serving. Settings show when the sync last succeeded. The plugin never falls back to Petfinder (ADR 0008).
- Data is as fresh as the sync, not the visitor's request: a change feed plus a scheduled run, and a "Sync now" button.
- Switching **Listing source** changes every Pet's id. The **Shortlist** storage key is bumped on a switch so a visitor's saved picks from the old source are dropped rather than matched against the wrong ids.
- The sync is the only code that writes Pawlytics data to Pet posts. Staff-edited fields are left alone (see the spec's field-ownership rules). Two server jobs keep derived copies alongside it, never visitor-triggered: the organization's details (refreshed with each full sync) and the Site numbers (a daily job, counts only).
  - *Amended 2026-12-27 (audit finding 42):* each successful sync also recounts the two Site numbers the Pet posts already answer, available and needing a foster, so they agree with the lists.
