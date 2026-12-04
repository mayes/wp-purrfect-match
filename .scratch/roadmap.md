# Roadmap: Purrfect Match as an adoption, foster, rehoming and volunteer platform

Decided in grilling rounds 1–6 (2026-12-04). Each step gets its own spec in `.scratch/<step>/spec.md`, tickets, and draft PR. Site-specific settings stay in WordPress, never in this repo.

| # | Step | Spec folder | Status |
| --- | --- | --- | --- |
| 1 | Applications engine: Adoption Application type, Shortlist, form modes (Off / Link to a hosted form / Built-in), staff review, privacy tools | `.scratch/applications/` | tickets 01–08 published; implementing 01, 02, 04 on `feature/applications` |
| 2 | Pawlytics Listing source: Pet posts and Pet pages, pet SEO, Good-with and Sex filters, real ages, photo galleries, organization details, change-feed refresh, and the Adopted gallery (adopted Pets linking to their Success stories; "Recently adopted" strip on Pet pages) | `.scratch/pawlytics-source/` | planned |
| — | Design and accessibility audit (WCAG 2.2 AA) on the real staging site, after steps 1–2, before go-live | — | planned |
| 3 | Foster: needs-foster listing + Foster Application type | | planned |
| 4 | Rehoming Application type (photos, private) | | planned |
| 5 | Volunteer Application type | | planned |
| 6 | Managed in WordPress Listing source (staff edit the same Pet posts) | | planned |

Follow-ups after step 2: siblings on Pet pages, optional fee / video / Partners.

UI direction (user's pick, 2026-12-04): prototype variant C — "Select" on each Card, a selection strip with Apply, and a full-width four-step application in place of the grid. Prototype: branch `prototype/shortlist`.
