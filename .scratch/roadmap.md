# Roadmap: Purrfect Match as an adoption, foster, rehoming and volunteer platform

Decided in grilling rounds 1–6 (2026-12-04). Each step gets its own spec in `.scratch/<step>/spec.md`, tickets, and draft PR. Site-specific settings stay in WordPress, never in this repo.

| # | Step | Spec folder | Status |
| --- | --- | --- | --- |
| 1 | Applications engine: Adoption Application type, Shortlist, form modes (Off / Link to a hosted form / Built-in), staff review, privacy tools | `.scratch/applications/` | 01–10 all done on `feature/applications` (PR #24): shippable after a staging smoke test |
| 2 | Pawlytics Listing source: Pet posts and Pet pages, pet SEO, Good-with and Sex filters, real ages, photo galleries, organization details, change-feed refresh, and the Adopted gallery (adopted Pets linking to their Success stories; "Recently adopted" strip on Pet pages) | `.scratch/pawlytics-source/` | tickets 01–12 built on `feature/pawlytics-source` (PR #25); needs a live-key check (outcome and event names, change-feed shape, fee unit, photo URLs) and a staging run-through |
| — | Design and accessibility audit (WCAG 2.2 AA) on the real staging site, after steps 1–2, before go-live | — | planned |
| 3 | Foster: needs-foster listing + Foster Application type | `.scratch/foster/` | built on `feature/foster` (tickets 01–05), waiting for maintainer review (PR #26) |
| 4 | Rehoming Application type (photos, private) | | planned |
| 5 | Volunteer Application type | | planned |
| 6 | Managed in WordPress Listing source (staff edit the same Pet posts) | | planned |

## Site numbers (asked 2026-12-04): Pawlytics as the source of truth

The aim is that the figures a rescue's pages state come from Pawlytics, not hand-typed copy. Typical figures are rescued since founding, adopted all-time, adopted last year, typical fee and typical time in foster. Part of step 2, built on the same server-side sync.

- **Computed on the server, stored only as totals.** The sync reads `status`, `needs_foster`, `adoption_fee`, and only `type` and `date` from `events[]`. It saves numbers in an option and never saves the events or any person (ADR 0008 allow-list, widened by an amendment).
- **Figures we can source:**
  - Pets available now (`status=adoptable`) and Pets in foster (`in-foster`).
  - Pets needing a foster (`needs_foster`).
  - Adopted all-time, adopted in a year, and adopted since a date (adoption events by `date`).
  - Taken in since a date (intake events).
  - Typical adoption fee (median `adoption_fee` of adoptable Pets).
- **Maybe later:** typical time from intake to adoption (event dates only). Time in foster needs `location_history`, which carries foster PII, so it stays out unless a date-only reading is agreed.
- **Stay hand-typed:** costs (vet care per Pet), founding year, review promises, and anything Pawlytics doesn't hold.
- **Display:** a `[purrfect_match_stat]` shortcode (and later a block) named by figure, with options for a since-date or year, rounding ("500+", round down to a step), and a fallback.
  - When there's no key, the figure is stale, or the source isn't Pawlytics, it shows the fallback text the editor typed. Pages never show 0 or an error.
- **Refresh:** recomputed by the change-feed sync and on a daily schedule. Settings show "last updated".
- **Verify with a live key first:** the `events[].type` values for intake and adoption, and whether returned, transferred and died outcomes are distinct events (ties to the outcome decisions below).

## More a rescue site could draw from Pawlytics (asked 2026-12-04)

These come from surveying a real rescue site's pages; its details stay out of this repo. Most of what a rescue site hand-types today could follow Pawlytics instead. Each item names the step it belongs to.

| Hand-typed today | Powered instead by | Step |
| --- | --- | --- |
| A fixed row of featured Pets repeated on every page | A **Featured Pets** strip (a Widget variant): newest, longest-waiting, needs-foster, or staff-picked, falling back to the newest. Adopted or gone Pets drop out on their own. | 2 |
| Adoption fee in page copy | Fee on each Pet page (`adoption_fee`), plus a "typical fee" Site number | 2 |
| Pet details only on Petfinder | Pet pages with more allow-listed facts: spayed/neutered (`altered`), special needs, "best with an experienced adopter", colour, declawed (shown only when true) | 2 (ADR 0008 amendment) |
| Bonded pairs explained in the bio | "Adopt together" from `siblings` / `mother`: linked Pet pages, and Select adds both to the Shortlist | 2 follow-up |
| Contact block, phone, address, mission, about | An **Organization details** shortcode or block from `/rest/organization` (name, about, mission, phone, email, website, address, logo, 501(c)(3)). Also used for Organization structured data on every page. | 2 |
| Partner or sponsor logos | A Partners grid from `/rest/partners`: name, logo and type only (never persons, notes or documents; inactive ones archived) | follow-up |
| "Foster homes are the limit" copy | A live **Needs foster** list and count on the Foster page, with Apply to foster | 3 |
| Embedded third-party adoption and foster forms | Applications (Adoption now, Foster in step 3), Built-in or Link | 1, 3 |
| A review-time promise ("reviewed within N hours") | Measured from Application status changes and shown to staff. It's public only if the rescue opts in. | 1 (ticket 05 records the times) |
| Impact page figures | Site numbers, plus the Adopted gallery and Success stories | 2 |
| Resident or lounge Pets named in the footer | Pets with a "resident" status shown in their own strip, if the rescue uses such a status (confirm with a live key) | later |

Never from Pawlytics: donations and costs, board and staff names, legal identifiers. Those stay as site content.

## Decisions on Pet outcomes and pages (user, 2026-12-04)

- **Died in care (Q41: yes):** the Pet page is unpublished quietly, with no public notice and no "deceased" label. A memorial is opt-in: staff can publish a short tribute in the Adopted gallery's memorial section, never automatically. Open Applications naming the Pet are flagged to staff, and the applicant is never told automatically. The Shortlist notice stays neutral ("is no longer available").
- **Return with care (Q42: returned to the rescue):** an adopted Pet comes back and is listed again automatically.
  - The Pet page is republished with its story, and the Pet leaves the Adopted gallery.
  - Its Success story is kept as a draft, so staff decide what happens to it.
  - No public "returned" label, to avoid stigma; staff see the history.
  - Earlier Applications for the Pet stay with it, for staff to compare.
- **Outcomes we can't map (Q43):** unpublish, as for died in care, and show them to staff in a "needs a decision" list. Never guess publicly.
- **Pet schema (structured data):** Pet pages emit JSON-LD.
  - Schema.org has no Pet type, so a page is a `WebPage` whose `about` is a `Thing` with the Pet's name, description and images, plus `additionalType` for the species and an `identifier`.
  - Also emitted: a `BreadcrumbList` (Adopt → Pet), the rescue as the `Organization` publisher (from Organization details), and the share image.
  - When a Pet is adopted or gone, its structured data goes with the page, or the page is marked no-index.
  - Validated against Google's Rich Results / Schema Markup Validator fixtures, not live probing.
- **Adoption pending (yes):** see `.scratch/applications/issues/10-adoption-pending-badge.md`.
- **Question lists (recommended by us):** `.scratch/applications/question-sets.md`. The Adoption set is now the plugin's default; Foster, Rehoming and Volunteer arrive with steps 3–5. Sites change wording in settings (ticket 09).

Follow-ups after step 2: siblings on Pet pages, optional fee / video / Partners.

UI direction (user's pick, 2026-12-04): prototype variant C — "Select" on each Card, a selection strip with Apply, and a full-width four-step application in place of the grid. Prototype: branch `prototype/shortlist`.

## For the WCAG audit

Known items to check on staging, found while building:

- **Fixed on `feature/foster`:** built-in forms in a Widget sent announcements to a hidden region. The live region now sits outside the filters; check it with a screen reader on staging.
- *Was:* **Built-in forms in a Widget: announcements go to a hidden region.** Opening the form hides `.pm-controls`, which holds the Widget's only live region (`data-pm-status`). Step, error and "Thank you" announcements are therefore made where nothing reads them. Focus does move to each step's title. This affects the Adoption form (since step 1) and the Foster listing.
- **The standalone `[purrfect_match_form]`** has no `preview/` page or axe run yet.
