# 02: The Foster Application type and its settings

**What to build:** `TYPE_FOSTER` with the drafted question set, its own form mode (Off, Link, Built-in), hosted form URL and prefill field, paused message, email recipients and question wording. Staff list filter by type; Foster applications go through the same review, notes, statuses, emails, retention and privacy tools.

**Blocked by:** 01

**Status:** ready-for-human (built on `feature/foster`; waiting for maintainer review)

- [x] Adoption-only sites: Widget output and settings behaviour unchanged (parity)
- [x] Each Foster setting saves through the sanitize callback with the same allow-lists and clamps as Adoption's
- [x] A Foster submission with no Pets is accepted; staff see it, filter by type, and receive it at the Foster recipients

## Notes from the build

- **Server and staff side only.** Visitors can't reach the Foster form yet: the standalone form comes in ticket 03 and "Apply to foster" on Cards in ticket 04. Until then the Foster settings save and the route accepts Foster submissions, but nothing in the Widget changes.
- **Defaults.** The Foster form defaults to Link with no URL, like Adoption, so nothing appears until a site sets it up.
- **Pets.** A Foster application names 0 or 1 Pets. Two or more are refused, and a pet entry that can't be read is refused rather than saved as a general offer. The "Adoption pending" lock doesn't apply to Foster.
- **Adoption pending.** Only approved Adoption applications make a Pet "Adoption pending". Before this change any approved Application did, which would have caught Foster.
- **Emails.** Foster emails use their own wording, with or without a pet named, and go to the Foster recipients. With none set, they go to the site admin.
- **Staff list.** A type dropdown sits beside the status filter, and "Export these as CSV" keeps the type. A Foster CSV has the Foster questions as columns.
- **Adoption-only sites.** Widget output (default, Built-in, Link and Pawlytics) and the Adoption settings fields are byte-identical to before. The staff list gains the type dropdown.
- **Settings.** A form mode sent as a list now saves the default without a PHP warning. This also applies to Adoption.
- **Submission order.** The order of checks is unchanged for Adoption: paused (no type Built-in), then token, honeypot, fill time and rate limit, then the type and its own mode.
- **CSV with both types.** A question both types word the same shares one column. One worded differently gets its own column, headed "Foster: …", so a Foster answer never sits under an Adoption question.
