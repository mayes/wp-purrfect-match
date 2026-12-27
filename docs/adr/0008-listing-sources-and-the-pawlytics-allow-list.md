# One Listing source per site; Pawlytics data is copied through an allow-list

_Status: accepted 2026-12-04._

Each site picks one **Listing source**: Petfinder (fetched in the visitor's browser, ADR 0001), Pawlytics, or Managed in WordPress. Pawlytics needs a secret per-organization API key and refuses browser requests, so WordPress fetches it server-side and serves visitors from **Pet** posts on the site (ADR 0009, ADR 0010; not the **Shared cache**, which holds only Petfinder's Pets), refreshing through Pawlytics' change feed instead of re-reading every Pet. Managed in WordPress is a light pet list for organizations with neither system, not shelter management: no intake, medical, or foster-carer records.

A Pawlytics Pet record also holds medical history, behaviour assessments, bite history, microchip and licence numbers, internal notes, documents, and the foster carer's name, email and phone. The plugin copies only an explicit allow-list of public fields (name, **Story**, species, breed, sex, estimated age, photos, compatibility flags, house-trained, mixed breed, YouTube video link, fee, status, needs-foster, plus the animal's own id so the change feed can be matched) and never stores, caches, or renders anything else.

## Considered Options

- **Mixing sources on one site:** rejected; the same Pet would appear twice and need de-duplication across systems.
- **Copying the full record and filtering at render time:** rejected; sensitive data would sit in caches and backups.
- **Pushing WordPress-managed Pets to Petfinder:** not possible; Petfinder's API is read-only.

## Consequences

- The organization's details follow the same rule: only its name, about, mission statement, phone, email, website, primary address and logo are copied (`Purrfect_Match_Pawlytics_Org::map()`); locations, people and the rest are not.
- The Pet mapper also keeps `since`: the date of the latest intake event (its type and date only), for the Featured strip's newest and longest-waiting picks, and `adopted_on`: the date of the latest adoption event, for a Success story's "Adopted in" month.
- Site numbers also read each Pet's `status`, `needs_foster`, `adoption_fee` and the `type` and `date` of its events (never the people inside events), and keep only counts, per-day tallies and a currency code (`Purrfect_Match_Site_Numbers`).
- New Pawlytics fields stay out until deliberately added to the allow-list (the API adds fields without versioning).
- A Pawlytics key is a stored secret: admin-only, never sent to the browser or the REST cache.
