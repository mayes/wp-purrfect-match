# 08: Organization details from Pawlytics

**What to build:** A shortcode (and later a block) prints the organization's name, about, mission, phone, email, website, address and logo from `/rest/organization`, cached with a visible "last updated". The Organization's details also feed the structured data's publisher.

**Blocked by:** 01

**Status:** resolved (pending review)

- [x] Every value escaped; missing values print nothing
- [x] A Pawlytics outage keeps the last good copy

## Comments

- `includes/class-pawlytics-org.php`: `map()` keeps name, about, mission, phone, email, website, address and logo (allow-list; everything else in the answer is dropped). Each full sync refreshes it once after the Pets are written; any failure or an answer without a name keeps the last good copy and never fails the Pet sync. Settings show "Organization details updated … ago".
- `[purrfect_match_org show="logo,name,about,mission,phone,email,website,address" fallback="…"]` prints the fields asked for, in that order, each only when Pawlytics has it; nothing kept (or a Petfinder site) prints the fallback. Every value is escaped; about/mission keep their line breaks. A block can wrap this shortcode later.
- The Pet pages' structured-data publisher now uses these details (name, website, logo, phone, email, PostalAddress), falling back to the Organization settings.
- **Needs a live key:** the `primary_address` and `logo` shapes. Common key names are accepted (address1/line1/street, city/locality, state/region, postal_code/zip, country; logo as a URL or `{url}`).
- Review fixes: a failed refresh is recorded and shown on the settings page (cleared by the next good one); an older or partial copy fills in missing fields; a phone with no digits prints as text; ADR 0008 lists the organization allow-list.
- Known: "last updated" is shown to staff on the settings page, not to visitors; the address prints in US order (street; city, region postal; country); the details refresh on full syncs (daily and Sync now), not on change-feed runs.
